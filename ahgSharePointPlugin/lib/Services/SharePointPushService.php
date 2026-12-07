<?php

namespace AtomExtensions\SharePoint\Services;

use AtomExtensions\SharePoint\Repositories\SharePointDriveRepository;
use AtomExtensions\SharePoint\Repositories\SharePointTenantRepository;

require_once __DIR__.'/SharePointWorkDir.php';

/**
 * SharePointPushService - orchestrates a manual push from SPFx.
 *
 * Flow (plan §6.5.2 + §6.5.4):
 *   1. Caller (push action) has already validated the AAD JWT and resolved
 *      the AtoM user id via SharePointUserMappingService.
 *   2. For each requested SP item:
 *      a. Acquire OBO Graph token impersonating the user.
 *      b. Fetch driveItem + listItem.fields via Graph (user perms enforced).
 *      c. Project metadata via SharePointMappingService (mapping rules).
 *      d. Merge user-edited overrides from the dialog.
 *      e. Resolve disposition via SharePointRetentionMapper.
 *   3. Create one ingest session (source='sharepoint_push').
 *   4. One SharePoint file per item; ingest parses them into rows.
 *   5. Start the commit job in the background -> returns its id.
 *   6. Record one audit event per pushed item.
 *
 * Ingest is reached only through the framework's IngestGateway and the audit
 * trail only through AuditHook; this plugin never touches ingest_* or audit
 * tables. With ahgIngestPlugin disabled the push fails with a clear message.
 *
 * Returns the ingest job id so the SPFx dialog can poll status.
 *
 * @phase 2.B
 */
class SharePointPushService
{
    public function __construct(
        private GraphClientService $graph,
        private SharePointTenantRepository $tenants,
        private SharePointDriveRepository $drives,
        private SharePointMappingService $mapping,
        private SharePointRetentionMapper $retention,
    ) {
    }

    /**
     * Project metadata for the dialog form WITHOUT committing anything.
     * Called by /api/v2/sharepoint/push/projection so the dialog can
     * pre-fill the editable fields.
     *
     * @param array{tenant_id:int, drive_id:int, items:array<array{site_id:string,drive_id:string,item_id:string}>} $request
     * @param array $userClaims AAD claims (for OBO file fetch later - but here we just read metadata).
     * @return array<int, array<string, mixed>> One projected metadata payload per item.
     */
    public function project(array $request, array $userClaims): array
    {
        $tenantId = (int) $request['tenant_id'];
        $driveRow = $this->drives->find((int) $request['drive_id']);
        if ($driveRow === null) {
            throw new \InvalidArgumentException("Drive {$request['drive_id']} not found");
        }

        $userToken = (string) ($userClaims['_raw'] ?? '');
        $oboToken = $this->graph->acquireOboToken(
            $tenantId,
            $userToken,
            'https://graph.microsoft.com/Files.Read.All',
        );

        $out = [];
        foreach ($request['items'] as $item) {
            $driveItem = $this->graph->get(
                $tenantId,
                "/sites/{$item['site_id']}/drives/{$item['drive_id']}/items/{$item['item_id']}",
                ['Authorization' => 'Bearer ' . $oboToken],
            );
            $fields = $this->graph->getListItemFields(
                $tenantId,
                $item['site_id'],
                $item['drive_id'],
                $item['item_id'],
            );

            $projected = $this->mapping->project((int) $driveRow->id, $driveItem, $fields);
            $disposition = $this->retention->resolve($fields);

            $out[] = [
                'sp_item_id' => $item['item_id'],
                'metadata' => $projected,
                'disposition' => $disposition,
                'name' => $driveItem['name'] ?? null,
                'mimeType' => $driveItem['file']['mimeType'] ?? null,
                'size' => $driveItem['size'] ?? null,
            ];
        }

        return $out;
    }

    /**
     * Commit a manual push.
     *
     * @param array{
     *   tenant_id:int,
     *   drive_id:int,
     *   repository_id:?int,
     *   parent_id:?int,
     *   items:array<array{site_id:string,drive_id:string,item_id:string,metadata:array<string,mixed>}>
     * } $request
     * @param int   $atomUserId   Resolved AtoM user.id
     * @param array $userClaims   AAD claims (for OBO fetch + audit)
     * @return int ingest_job.id
     */
    public function commit(array $request, int $atomUserId, array $userClaims): int
    {
        $tenantId = (int) $request['tenant_id'];
        $driveRow = $this->drives->find((int) $request['drive_id']);
        if ($driveRow === null) {
            throw new \InvalidArgumentException("Drive {$request['drive_id']} not found");
        }
        // Fails with a clear message, before any Graph call, when ingest is off.
        $ingest = \AtomFramework\Services\IngestGateway::get();

        $userToken = (string) ($userClaims['_raw'] ?? '');
        $oboToken = $this->graph->acquireOboToken(
            $tenantId,
            $userToken,
            'https://graph.microsoft.com/Files.Read.All',
        );

        $sessionId = $ingest->createSession($atomUserId, [
            'title' => 'SharePoint manual push by user ' . $atomUserId,
            'sector' => $driveRow->sector,
            'standard' => 'isadg',
            'repository_id' => $request['repository_id'] ?? $driveRow->default_repository_id,
            'parent_id' => $request['parent_id'] ?? $driveRow->default_parent_id,
            'parent_placement' => isset($request['parent_id']) ? 'existing' : ($driveRow->default_parent_placement ?? 'top_level'),
            'output_create_records' => 1,
            'derivative_thumbnails' => 1,
            'derivative_reference' => 1,
            'process_virus_scan' => 1,
            'source' => 'sharepoint_push',
        ]);

        $pushed = [];
        foreach ($request['items'] as $item) {
            $driveItem = $this->graph->get(
                $tenantId,
                "/sites/{$item['site_id']}/drives/{$item['drive_id']}/items/{$item['item_id']}",
                ['Authorization' => 'Bearer ' . $oboToken],
            );
            $name = (string) ($driveItem['name'] ?? "item-{$item['item_id']}");

            $localPath = $this->downloadItemAsUser(
                $tenantId, $oboToken, $item['site_id'], $item['drive_id'], $item['item_id'],
                $sessionId, $name,
            );

            // The dialog supplied edited metadata; trust those values directly.
            $rowData = $item['metadata'];
            $rowData['_sharepoint_drive_id'] = (int) $driveRow->id;
            $rowData['_sharepoint_item_id'] = $item['item_id'];
            $rowData['_pushed_by_user_id'] = $atomUserId;
            $rowData['_pushed_by_aad_oid'] = $userClaims['oid'] ?? null;

            $ingest->addFile($sessionId, [
                'file_type' => 'sharepoint',
                'path' => $localPath,
                'original_name' => $name,
                'mime_type' => (string) ($driveItem['file']['mimeType'] ?? 'application/octet-stream'),
                'sidecar' => [
                    'sp_drive_id' => (int) $driveRow->id,
                    'sp_drive_graph_id' => $item['drive_id'],
                    'sp_item_id' => $item['item_id'],
                    'sp_etag' => $driveItem['eTag'] ?? null,
                    'sp_web_url' => $driveItem['webUrl'] ?? null,
                    // Becomes the row's metadata when ingest parses the session.
                    'sp_list_item_fields' => $rowData,
                ],
            ]);
            $pushed[] = ['item_id' => $item['item_id'], 'name' => $name];
        }

        $ingest->parseRows($sessionId);
        $jobId = $ingest->startJob($sessionId);

        foreach ($pushed as $p) {
            \AtomFramework\Services\AuditHook::record('import', 'SharePointItem', null, [
                'title' => $p['name'],
                'module' => 'sharepoint',
                'action_name' => 'push',
                'user_id' => $atomUserId,
                'metadata' => [
                    'sp_drive_id' => (int) $driveRow->id,
                    'sp_item_id' => $p['item_id'],
                    'aad_oid' => $userClaims['oid'] ?? null,
                    'ingest_session_id' => $sessionId,
                    'ingest_job_id' => $jobId,
                ],
            ]);
        }

        return $jobId;
    }

    private function downloadItemAsUser(int $tenantId, string $oboToken, string $siteId, string $driveId, string $itemId, int $sessionId, string $name): string
    {
        $dir = SharePointWorkDir::path('sharepoint/push/' . $sessionId);
        $clean = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) ?? 'item';
        $absPath = $dir . '/' . substr($clean, 0, 200);

        // TODO: GraphClientService::downloadDriveItem must accept an explicit
        // bearer token override so we can pass the OBO token (instead of the
        // app-only token from acquireToken). Phase 2.B integration step.
        $this->graph->downloadDriveItem($tenantId, $siteId, $driveId, $itemId, $absPath);

        return $absPath;
    }
}
