<?php

namespace AtomExtensions\SharePoint\Services;

use AtomExtensions\SharePoint\Repositories\SharePointDriveRepository;
use AtomExtensions\SharePoint\Repositories\SharePointEventRepository;
use AtomExtensions\SharePoint\Repositories\SharePointTenantRepository;

require_once __DIR__.'/SharePointWorkDir.php';

/**
 * SharePointIngestAdapter - bridges a sharepoint_event row to the ingest
 * pipeline.
 *
 * Flow per plan §6.3 (auto/declare path) plus the §6.0 label-allowlist filter:
 *
 *   1. Load event row, mark processing.
 *   2. Idempotency check (drive_id, sp_item_id, sp_etag, status='completed').
 *   3. Resolve drive + tenant.
 *   4. GET driveItem from Graph.
 *   5. GET listItem.fields from Graph (for _ComplianceTag).
 *   6. Apply allowlist filter - drive.auto_ingest_labels must contain the tag.
 *   7. Project SP item via SharePointMappingService.
 *   8. Resolve disposition via SharePointRetentionMapper.
 *   9. Download driveItem content to the ingest work folder, sharepoint/{event_id}/.
 *  10. Create an ingest session (source='sharepoint_auto') holding the file,
 *      parse it into a row and run the commit job, all through the framework's
 *      IngestGateway (this plugin never touches ingest_* tables).
 *  11. Audit (framework AuditHook) + mark completed.
 *
 * @phase 2.A
 */
class SharePointIngestAdapter
{
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_SKIPPED_DUPLICATE = 'skipped_duplicate';
    public const STATUS_SKIPPED_NOT_ALLOWLISTED = 'skipped_not_allowlisted';

    public function __construct(
        private GraphClientService $graph,
        private SharePointTenantRepository $tenants,
        private SharePointDriveRepository $drives,
        private SharePointEventRepository $events,
        private SharePointMappingService $mapping,
        private SharePointRetentionMapper $retention,
    ) {
    }

    /**
     * Process a single sharepoint_event row. Returns the terminal status string.
     */
    public function ingest(int $eventId): string
    {
        $event = $this->events->find($eventId);
        if ($event === null) {
            throw new \InvalidArgumentException("Event {$eventId} not found");
        }

        $this->events->markStatus($eventId, 'processing');
        $this->events->incrementAttempts($eventId);

        try {
            // Idempotency
            if ($this->events->isDuplicate(
                (int) $event->drive_id,
                $event->sp_item_id,
                $event->sp_etag,
                $eventId,
            )) {
                $this->events->markStatus($eventId, self::STATUS_SKIPPED_DUPLICATE);
                return self::STATUS_SKIPPED_DUPLICATE;
            }

            $drive = $this->drives->find((int) $event->drive_id);
            if ($drive === null) {
                throw new \RuntimeException("Drive {$event->drive_id} not found");
            }
            $tenant = $this->tenants->find((int) $drive->tenant_id);
            if ($tenant === null) {
                throw new \RuntimeException("Tenant {$drive->tenant_id} not found");
            }

            if ($event->sp_item_id === null) {
                throw new \RuntimeException("Event {$eventId} has no sp_item_id");
            }
            // Fails the event with a clear message when ahgIngestPlugin is off.
            $ingest = \AtomFramework\Services\IngestGateway::get();

            $driveItem = $this->graph->get(
                (int) $tenant->id,
                "/sites/{$drive->site_id}/drives/{$drive->drive_id}/items/{$event->sp_item_id}",
            );
            $listItemFields = $this->graph->getListItemFields(
                (int) $tenant->id,
                $drive->site_id,
                $drive->drive_id,
                $event->sp_item_id,
            );

            // Label allowlist filter - auto/declare mode only ingests items
            // whose _ComplianceTag is in the drive's configured allowlist.
            // NULL/empty allowlist = auto ingest disabled (manual push only).
            if (!$this->isAllowlisted($drive, $listItemFields)) {
                $this->events->markStatus($eventId, self::STATUS_SKIPPED_NOT_ALLOWLISTED);
                return self::STATUS_SKIPPED_NOT_ALLOWLISTED;
            }

            // Projection + disposition
            $projected = $this->mapping->project((int) $drive->id, $driveItem, $listItemFields);
            $disposition = $this->retention->resolve($listItemFields);
            $rowData = array_merge($projected, $this->dispositionToRowFields($disposition));

            // File download
            $uploadDir = $this->resolveUploadDir($eventId);
            $fileName = $this->safeFileName((string) ($driveItem['name'] ?? "item-{$event->sp_item_id}"));
            $localPath = $uploadDir . '/' . $fileName;
            $this->graph->downloadDriveItem(
                (int) $tenant->id,
                $drive->site_id,
                $drive->drive_id,
                $event->sp_item_id,
                $localPath,
            );

            // Hand off to ingest. Runs the commit in this process: the adapter is
            // run by the sharepoint:ingest-event task, and the created record id
            // is only known once the job has finished.
            $sessionId = $ingest->createSession(1, [ // service identity for auto mode
                'title' => 'SharePoint auto-ingest event ' . $eventId,
                'sector' => 'archive',
                'standard' => 'isadg',
                'parent_id' => $rowData['parentId'] ?? null,
                'parent_placement' => isset($rowData['parentId']) ? 'existing' : 'top_level',
                'output_create_records' => 1,
                'derivative_thumbnails' => 1,
                'derivative_reference' => 1,
                'process_virus_scan' => 1,
                'source' => 'sharepoint_auto',
                'source_id' => $eventId,
            ]);
            $ingest->addFile($sessionId, [
                'file_type' => 'sharepoint',
                'path' => $localPath,
                'original_name' => (string) ($driveItem['name'] ?? $fileName),
                'mime_type' => (string) ($driveItem['file']['mimeType'] ?? 'application/octet-stream'),
                'sidecar' => [
                    'sp_drive_id' => (int) $drive->id,
                    'sp_drive_graph_id' => $drive->drive_id,
                    'sp_item_id' => $event->sp_item_id,
                    'sp_etag' => $event->sp_etag,
                    'sp_web_url' => $driveItem['webUrl'] ?? null,
                    // Becomes the row's metadata when ingest parses the session.
                    'sp_list_item_fields' => $rowData,
                ],
            ]);
            $ingest->parseRows($sessionId);
            $jobId = $ingest->startJob($sessionId, true);

            $informationObjectId = $ingest->createdRecordIds($jobId)[0] ?? null;

            $this->events->update($eventId, [
                'ingest_job_id' => $jobId,
                'information_object_id' => $informationObjectId,
            ]);
            $this->events->markStatus($eventId, self::STATUS_COMPLETED);
            \AtomFramework\Services\AuditHook::record('import', 'QubitInformationObject', $informationObjectId, [
                'title' => (string) ($driveItem['name'] ?? $fileName),
                'module' => 'sharepoint',
                'action_name' => 'auto-ingest',
                'metadata' => [
                    'sharepoint_event_id' => $eventId,
                    'sp_drive_id' => (int) $drive->id,
                    'sp_item_id' => $event->sp_item_id,
                    'ingest_session_id' => $sessionId,
                    'ingest_job_id' => $jobId,
                ],
            ]);

            return self::STATUS_COMPLETED;
        } catch (\Throwable $e) {
            $this->events->markStatus($eventId, self::STATUS_FAILED, $e->getMessage());
            // Caller (queue handler) decides on retry via QueueService backoff.
            throw $e;
        }
    }

    // ---- private helpers ----

    private function isAllowlisted(\stdClass $drive, array $listItemFields): bool
    {
        $raw = $drive->auto_ingest_labels ?? null;
        if (empty($raw)) {
            return false; // no allowlist = auto ingest disabled
        }
        $allowed = json_decode($raw, true);
        if (!is_array($allowed) || count($allowed) === 0) {
            return false;
        }
        $tag = $listItemFields['_ComplianceTag'] ?? null;
        if ($tag === null || $tag === '') {
            return false;
        }
        return in_array($tag, $allowed, true);
    }

    /**
     * Convert resolved disposition fields into the keys ingest_row.data uses.
     * Keep this conversion small and explicit so the ingest pipeline shape
     * doesn't leak across this boundary.
     */
    private function dispositionToRowFields(array $disposition): array
    {
        $out = [];
        foreach ([
            'level_of_description_id' => 'levelOfDescriptionId',
            'parent_id' => 'parentId',
            'security_classification_id' => 'securityClassificationId',
            'embargo_until' => 'embargoUntil',
        ] as $src => $dst) {
            if (isset($disposition[$src])) {
                $out[$dst] = $disposition[$src];
            }
        }
        if (!empty($disposition['compliance_tag'])) {
            $out['_compliance_tag'] = $disposition['compliance_tag'];
        }
        if (!empty($disposition['is_record'])) {
            $out['_is_record'] = true;
        }
        return $out;
    }

    private function resolveUploadDir(int $eventId): string
    {
        return SharePointWorkDir::path('sharepoint/' . $eventId);
    }

    private function safeFileName(string $raw): string
    {
        $clean = preg_replace('/[^A-Za-z0-9._-]+/', '_', $raw) ?? 'item';
        return substr($clean, 0, 200);
    }
}
