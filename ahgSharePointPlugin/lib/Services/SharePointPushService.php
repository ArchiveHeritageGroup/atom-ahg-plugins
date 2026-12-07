<?php

namespace AtomExtensions\SharePoint\Services;

use AtomExtensions\SharePoint\Repositories\SharePointDriveRepository;

require_once __DIR__.'/SharePointWorkDir.php';
require_once __DIR__.'/SharePointPushException.php';
require_once __DIR__.'/GraphRequestException.php';

/**
 * SharePointPushService - manual push from the SPFx command set.
 *
 * Security model:
 *   - The caller (push action) has validated the delegated AAD token, bound
 *     the request to ONE tenant row and mapped the user to an active AtoM user.
 *   - Every Graph read (library, item, fields, file content) uses the user's
 *     on-behalf-of token. If the OBO exchange or any delegated call fails the
 *     push is refused. There is no fallback to the app-only token.
 *   - The drive is resolved on the server from the SharePoint site + list the
 *     user is in, and must be registered, ingest-enabled and owned by that
 *     tenant. Every item must be a file in that drive.
 *   - Destination: the drive's default repository is binding when set; the
 *     parent must exist, sit in that repository, and the AtoM user must hold
 *     "create" on it (checked by the action's ACL callback).
 *   - Metadata from the dialog is limited to the ingest target fields for the
 *     standard; server fields (provenance, disposition) are set here.
 *   - Files are downloaded to a private staging folder with unique names
 *     before anything is created. Any failure removes the staging folder;
 *     a failure after the ingest session exists marks it failed and removes
 *     its files. No partial push is left looking successful.
 *
 * Ingest is reached only through the framework's IngestGateway and the audit
 * trail only through AuditHook.
 *
 * @phase 2.B
 */
class SharePointPushService
{
    public const MAX_ITEMS = 50;
    public const MAX_ITEM_BYTES = 100 * 1024 * 1024;
    public const MAX_BATCH_BYTES = 500 * 1024 * 1024;
    private const MAX_VALUE_LENGTH = 65535;
    private const STANDARD = 'isadg';

    /** Delegated Graph permissions the AtoM API app needs (OBO), not the SPFx package. */
    private const GRAPH_DELEGATED_SCOPE = 'https://graph.microsoft.com/Files.Read.All https://graph.microsoft.com/Sites.Read.All';

    private const SITE_ID = '/^[A-Za-z0-9.-]{1,253},[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12},[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';
    private const GUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';
    private const GRAPH_ID = '/^[A-Za-z0-9!_-]{1,200}$/';

    public function __construct(
        private GraphClientService $graph,
        private SharePointDriveRepository $drives,
        private SharePointMappingService $mapping,
        private SharePointRetentionMapper $retention,
    ) {
    }

    /**
     * Project metadata for the dialog WITHOUT committing anything.
     *
     * @param array $body {site_id, list_id, items:[{list_item_id}]}
     * @param array $ctx  {tenant_pk, claims, atom_user_id}
     */
    public function project(array $body, array $ctx): array
    {
        [$drive, , $resolved] = $this->resolve($body, $ctx);
        $allowed = $this->editableFields();

        $items = [];
        foreach ($resolved as $r) {
            $projected = $this->mapping->project((int) $drive->id, $r['driveItem'], $r['fields']);
            $items[] = [
                'list_item_id' => $r['list_item_id'],
                'sp_item_id' => (string) $r['driveItem']['id'],
                'etag' => $r['driveItem']['eTag'] ?? null,
                'name' => $r['driveItem']['name'] ?? null,
                'mimeType' => $r['driveItem']['file']['mimeType'] ?? null,
                'size' => isset($r['driveItem']['size']) ? (int) $r['driveItem']['size'] : null,
                'metadata' => array_intersect_key($projected, array_flip($allowed)),
                'disposition' => $this->retention->resolve($r['fields']),
            ];
        }

        return [
            'drive' => ['name' => $drive->drive_name ?? null, 'site' => $drive->site_title ?? null],
            'destination' => [
                'repository_id' => $drive->default_repository_id ? (int) $drive->default_repository_id : null,
                'repository_fixed' => !empty($drive->default_repository_id),
                'parent_id' => $drive->default_parent_id ? (int) $drive->default_parent_id : null,
            ],
            'editable_fields' => $allowed,
            'limits' => ['max_items' => self::MAX_ITEMS, 'max_item_bytes' => self::MAX_ITEM_BYTES, 'max_batch_bytes' => self::MAX_BATCH_BYTES],
            'items' => $items,
        ];
    }

    /**
     * Commit a manual push. Returns the ingest job and session ids.
     *
     * @param array    $body          {site_id, list_id, repository_id?, parent_id?, items:[{list_item_id, etag?, metadata}]}
     * @param array    $ctx           {tenant_pk, claims, atom_user_id}
     * @param callable $canCreateUnder fn(int $userId, ?int $parentId, ?int $repositoryId): bool
     *
     * @return array{ingest_job_id:int, ingest_session_id:int, replayed:bool}
     */
    public function commit(array $body, array $ctx, callable $canCreateUnder, ?string $idempotencyKey = null): array
    {
        if (null === $idempotencyKey) {
            return $this->doCommit($body, $ctx, $canCreateUnder, null);
        }

        // Same key from the same user and tenant returns the first job instead
        // of ingesting twice (client retry after a dropped response).
        if (!preg_match('/^[A-Za-z0-9-]{8,64}$/', $idempotencyKey)) {
            throw new SharePointPushException(400, 'invalid_idempotency_key', 'The request id is not valid.');
        }
        $file = SharePointWorkDir::path('sharepoint/push/idempotency').'/'.hash('sha256', $ctx['tenant_pk'].'|'.$ctx['claims']['oid'].'|'.$idempotencyKey).'.json';
        $fh = fopen($file, 'c+');
        if (false === $fh || !flock($fh, LOCK_EX)) {
            throw new \RuntimeException('Cannot lock the idempotency record');
        }

        try {
            $seen = json_decode((string) stream_get_contents($fh), true);
            if (is_array($seen) && !empty($seen['ingest_job_id'])) {
                return ['ingest_job_id' => (int) $seen['ingest_job_id'], 'ingest_session_id' => (int) $seen['ingest_session_id'], 'replayed' => true];
            }
            $result = $this->doCommit($body, $ctx, $canCreateUnder, $idempotencyKey);
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, json_encode($result + ['at' => date('c')]));

            return $result;
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    private function doCommit(array $body, array $ctx, callable $canCreateUnder, ?string $idempotencyKey): array
    {
        $userId = (int) $ctx['atom_user_id'];
        // Fails with a clear message, before any Graph call, when ingest is off.
        $ingest = \AtomFramework\Services\IngestGateway::get();

        [$drive, $obo, $resolved] = $this->resolve($body, $ctx);
        [$repositoryId, $parentId] = $this->destination($body, $drive);
        if (!$canCreateUnder($userId, $parentId, $repositoryId)) {
            throw new SharePointPushException(403, 'destination_not_allowed', 'You may not add descriptions at the chosen place in the archive.');
        }

        // Pair dialog metadata with resolved items by list_item_id, never by position.
        $submitted = [];
        foreach ($body['items'] as $item) {
            $submitted[(int) $item['list_item_id']] = $item;
        }
        $allowed = array_flip($this->editableFields());

        $total = 0;
        foreach ($resolved as &$r) {
            $item = $submitted[$r['list_item_id']];
            $etag = isset($item['etag']) ? (string) $item['etag'] : '';
            if ('' !== $etag && $etag !== (string) ($r['driveItem']['eTag'] ?? '')) {
                throw new SharePointPushException(409, 'item_changed', 'A selected document changed in SharePoint after you opened the dialog. Open it again.');
            }
            $r['metadata'] = $this->cleanMetadata($item['metadata'] ?? [], $allowed);
            $size = (int) ($r['driveItem']['size'] ?? 0);
            if ($size > self::MAX_ITEM_BYTES) {
                throw new SharePointPushException(413, 'item_too_large', 'A selected document is larger than '.(self::MAX_ITEM_BYTES >> 20).' MB.');
            }
            $total += $size;
        }
        unset($r);
        if ($total > self::MAX_BATCH_BYTES) {
            throw new SharePointPushException(413, 'batch_too_large', 'The selected documents together are larger than '.(self::MAX_BATCH_BYTES >> 20).' MB.');
        }

        // 1. Download everything as the user into private staging. Nothing is created yet.
        $staging = SharePointWorkDir::path('sharepoint/push/'.date('Ymd').'-'.bin2hex(random_bytes(8)));
        try {
            foreach ($resolved as $i => &$r) {
                $itemId = (string) $r['driveItem']['id'];
                $clean = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) ($r['driveItem']['name'] ?? 'item')), '._') ?: 'item';
                // Index + item-id hash keep names unique even when two files share a name.
                $r['path'] = sprintf('%s/%02d-%s-%s', $staging, $i, substr(hash('sha256', $itemId), 0, 12), substr($clean, 0, 150));
                $this->delegated(fn () => $this->graph->downloadDriveItemAsUser(
                    (int) $ctx['tenant_pk'], $obo, (string) $drive->drive_id, $itemId, $r['path'], self::MAX_ITEM_BYTES,
                ));
                $r['sha256'] = hash_file('sha256', $r['path']);
            }
            unset($r);
        } catch (\Throwable $e) {
            $this->removeDir($staging);
            $this->auditFailure($ctx, $drive, $resolved, $e);
            throw $e;
        }

        // 2. Create the session and hand over the files.
        $sessionId = 0;
        try {
            $sessionId = $ingest->createSession($userId, [
                'title' => 'SharePoint push by user '.$userId,
                'sector' => $drive->sector,
                'standard' => self::STANDARD,
                'repository_id' => $repositoryId,
                'parent_id' => $parentId,
                'parent_placement' => $parentId ? 'existing' : 'top_level',
                'output_create_records' => 1,
                'derivative_thumbnails' => 1,
                'derivative_reference' => 1,
                'process_virus_scan' => 1,
                'source' => 'sharepoint_push',
                'source_metadata' => $this->sessionMeta($ctx, $drive, 'staging', $idempotencyKey),
            ]);

            foreach ($resolved as $r) {
                $itemId = (string) $r['driveItem']['id'];
                $rowData = $r['metadata'];
                $rowData['_sharepoint_drive_id'] = (int) $drive->id;
                $rowData['_sharepoint_item_id'] = $itemId;
                $rowData['_pushed_by_user_id'] = $userId;
                $rowData['_pushed_by_aad_oid'] = $ctx['claims']['oid'];
                $ingest->addFile($sessionId, [
                    'file_type' => 'sharepoint',
                    'path' => $r['path'],
                    'original_name' => (string) ($r['driveItem']['name'] ?? $itemId),
                    'mime_type' => (string) ($r['driveItem']['file']['mimeType'] ?? 'application/octet-stream'),
                    'size' => filesize($r['path']),
                    'sidecar' => [
                        'sp_drive_id' => (int) $drive->id,
                        'sp_drive_graph_id' => (string) $drive->drive_id,
                        'sp_item_id' => $itemId,
                        'sp_list_item_id' => $r['list_item_id'],
                        'sp_etag' => $r['driveItem']['eTag'] ?? null,
                        'sp_web_url' => $r['driveItem']['webUrl'] ?? null,
                        'sha256' => $r['sha256'],
                        'disposition' => $this->retention->resolve($r['fields']),
                        'sp_list_item_fields' => $rowData,
                    ],
                ]);
            }

            $rows = $ingest->parseRows($sessionId);
            if ($rows !== count($resolved)) {
                throw new \RuntimeException("Ingest parsed {$rows} rows for ".count($resolved).' files');
            }
            $jobId = $ingest->startJob($sessionId);
            $ingest->updateSession($sessionId, ['source_metadata' => json_encode($this->sessionMeta($ctx, $drive, 'queued', $idempotencyKey) + ['ingest_job_id' => $jobId])]);
        } catch (\Throwable $e) {
            if ($sessionId > 0) {
                try {
                    $ingest->updateSession($sessionId, ['source_metadata' => json_encode($this->sessionMeta($ctx, $drive, 'failed', $idempotencyKey))]);
                } catch (\Throwable $ignored) {
                    error_log('[ahgSharePointPlugin] could not mark push session '.$sessionId.' failed: '.$ignored->getMessage());
                }
            }
            $this->removeDir($staging);
            $this->auditFailure($ctx, $drive, $resolved, $e);
            throw $e;
        }

        foreach ($resolved as $r) {
            \AtomFramework\Services\AuditHook::record('import', 'SharePointItem', null, [
                'title' => (string) ($r['driveItem']['name'] ?? ''),
                'module' => 'sharepoint',
                'action_name' => 'push',
                'user_id' => $userId,
                'metadata' => [
                    'sp_drive_id' => (int) $drive->id,
                    'sp_item_id' => (string) $r['driveItem']['id'],
                    'sha256' => $r['sha256'],
                    'aad_oid' => $ctx['claims']['oid'],
                    'ingest_session_id' => $sessionId,
                    'ingest_job_id' => $jobId,
                ],
            ]);
        }

        return ['ingest_job_id' => $jobId, 'ingest_session_id' => $sessionId, 'replayed' => false];
    }

    /**
     * Validate the request shape, get the OBO token, resolve the library to a
     * registered drive and every list item to a file in it - all as the user.
     *
     * @return array{0: \stdClass, 1: string, 2: array<int, array>}
     */
    private function resolve(array $body, array $ctx): array
    {
        $tenantPk = (int) $ctx['tenant_pk'];
        $siteId = (string) ($body['site_id'] ?? '');
        $listId = strtolower((string) ($body['list_id'] ?? ''));
        if (!preg_match(self::SITE_ID, $siteId) || !preg_match(self::GUID, $listId)) {
            throw new SharePointPushException(422, 'invalid_location', 'The SharePoint site or library id is missing or not valid.');
        }
        $items = $body['items'] ?? null;
        if (!is_array($items) || [] === $items || count($items) > self::MAX_ITEMS) {
            throw new SharePointPushException(422, 'invalid_items', 'Select between 1 and '.self::MAX_ITEMS.' documents.');
        }
        $ids = [];
        foreach ($items as $item) {
            $id = is_array($item) ? ($item['list_item_id'] ?? null) : null;
            if (!(is_int($id) || (is_string($id) && ctype_digit($id))) || (int) $id <= 0 || isset($ids[(int) $id])) {
                throw new SharePointPushException(422, 'invalid_items', 'Each document needs a unique, positive list item id.');
            }
            $ids[(int) $id] = true;
        }

        $obo = $this->delegatedToken($tenantPk, $ctx['claims']);

        $listDrive = $this->delegated(fn () => $this->graph->getAsUser($tenantPk, $obo, "/sites/{$siteId}/lists/{$listId}/drive?\$select=id"));
        $graphDriveId = (string) ($listDrive['id'] ?? '');
        $drive = preg_match(self::GRAPH_ID, $graphDriveId) ? $this->drives->findEnabledForTenant($tenantPk, $siteId, $graphDriveId) : null;
        if (null === $drive) {
            throw new SharePointPushException(403, 'drive_not_enabled', 'This library is not registered for archiving, or archiving is switched off for it.');
        }

        $resolved = [];
        foreach (array_keys($ids) as $listItemId) {
            $driveItem = $this->delegated(fn () => $this->graph->getAsUser(
                $tenantPk, $obo,
                "/sites/{$siteId}/lists/{$listId}/items/{$listItemId}/driveItem?\$select=id,name,size,file,folder,eTag,webUrl,parentReference",
            ));
            $itemId = (string) ($driveItem['id'] ?? '');
            if (!preg_match(self::GRAPH_ID, $itemId) || (string) ($driveItem['parentReference']['driveId'] ?? '') !== (string) $drive->drive_id) {
                throw new SharePointPushException(403, 'item_outside_drive', 'A selected item does not belong to this library.');
            }
            if (empty($driveItem['file']) || !empty($driveItem['folder'])) {
                throw new SharePointPushException(422, 'not_a_file', 'Only files can be sent to the archive, not folders.');
            }
            $listItem = $this->delegated(fn () => $this->graph->getAsUser(
                $tenantPk, $obo, "/drives/{$drive->drive_id}/items/{$itemId}/listItem?\$expand=fields",
            ));
            $resolved[] = [
                'list_item_id' => $listItemId,
                'driveItem' => $driveItem,
                'fields' => is_array($listItem['fields'] ?? null) ? $listItem['fields'] : [],
            ];
        }

        return [$drive, $obo, $resolved];
    }

    /** @return array{0: ?int, 1: ?int} repository id, parent id */
    private function destination(array $body, \stdClass $drive): array
    {
        $repositoryId = $this->optionalId($body, 'repository_id');
        $parentId = $this->optionalId($body, 'parent_id');
        $fixed = !empty($drive->default_repository_id) ? (int) $drive->default_repository_id : null;
        if (null !== $fixed && null !== $repositoryId && $repositoryId !== $fixed) {
            throw new SharePointPushException(403, 'destination_not_allowed', 'This library archives into a fixed repository; another one cannot be chosen.');
        }

        return [$repositoryId ?? $fixed, $parentId ?? (!empty($drive->default_parent_id) ? (int) $drive->default_parent_id : null)];
    }

    private function optionalId(array $body, string $key): ?int
    {
        if (!isset($body[$key]) || '' === $body[$key]) {
            return null;
        }
        $v = $body[$key];
        if (!(is_int($v) || (is_string($v) && ctype_digit($v))) || (int) $v <= 0) {
            throw new SharePointPushException(422, 'invalid_'.$key, 'The '.str_replace('_', ' ', $key).' must be a positive whole number.');
        }

        return (int) $v;
    }

    /** Only ingest target fields, scalar values, bounded length. */
    private function cleanMetadata(mixed $metadata, array $allowed): array
    {
        if (!is_array($metadata)) {
            throw new SharePointPushException(422, 'invalid_metadata', 'Metadata must be a set of field values.');
        }
        $out = [];
        foreach ($metadata as $key => $value) {
            if (!is_string($key) || !isset($allowed[$key])) {
                throw new SharePointPushException(422, 'invalid_metadata', 'The field "'.mb_substr((string) $key, 0, 64).'" cannot be set from SharePoint.');
            }
            if (null === $value) {
                continue;
            }
            if (!is_scalar($value)) {
                throw new SharePointPushException(422, 'invalid_metadata', 'The field "'.$key.'" must be text.');
            }
            $value = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
            if (mb_strlen($value) > self::MAX_VALUE_LENGTH) {
                throw new SharePointPushException(422, 'invalid_metadata', 'The field "'.$key.'" is too long.');
            }
            $out[$key] = $value;
        }

        return $out;
    }

    /** @return string[] */
    private function editableFields(): array
    {
        $fields = \AtomFramework\Services\IngestGateway::available()
            ? \AtomFramework\Services\IngestGateway::get()->targetFields(self::STANDARD)
            : [];

        return array_values(array_filter($fields, static fn ($f) => is_string($f) && '' !== $f && '_' !== $f[0]));
    }

    private function delegatedToken(int $tenantPk, array $claims): string
    {
        try {
            return $this->graph->acquireOboToken($tenantPk, (string) ($claims['_raw'] ?? ''), self::GRAPH_DELEGATED_SCOPE);
        } catch (\Throwable $e) {
            error_log('[ahgSharePointPlugin] OBO exchange failed: '.$e->getMessage());

            throw new SharePointPushException(403, 'delegated_access_unavailable', 'AtoM could not act on your behalf in SharePoint, so nothing was archived. An administrator should check consent for the AtoM API app.', $e);
        }
    }

    /** Run a delegated Graph call and turn its failure into a client-safe refusal. */
    private function delegated(callable $call): mixed
    {
        try {
            return $call();
        } catch (GraphRequestException $e) {
            error_log('[ahgSharePointPlugin] delegated Graph call failed: '.$e->getMessage());
            [$status, $code, $msg] = match (true) {
                in_array($e->getCode(), [401, 403], true) => [403, 'sharepoint_access_denied', 'You do not have access to a selected document in SharePoint.'],
                404 === $e->getCode() => [404, 'sharepoint_item_not_found', 'A selected document or library was not found in SharePoint.'],
                413 === $e->getCode() => [413, 'item_too_large', 'A selected document is too large.'],
                429 === $e->getCode() => [429, 'sharepoint_throttled', 'SharePoint is busy. Try again in a minute.'],
                default => [502, 'sharepoint_unavailable', 'SharePoint could not be reached. Try again later.'],
            };

            throw new SharePointPushException($status, $code, $msg, $e);
        }
    }

    private function sessionMeta(array $ctx, \stdClass $drive, string $state, ?string $idempotencyKey): array
    {
        return [
            'tenant_pk' => (int) $ctx['tenant_pk'],
            'sp_drive_pk' => (int) $drive->id,
            'sp_drive_id' => (string) $drive->drive_id,
            'aad_oid' => (string) $ctx['claims']['oid'],
            'atom_user_id' => (int) $ctx['atom_user_id'],
            'idempotency_key' => $idempotencyKey,
            'push_state' => $state,
        ];
    }

    private function auditFailure(array $ctx, \stdClass $drive, array $resolved, \Throwable $e): void
    {
        \AtomFramework\Services\AuditHook::record('import', 'SharePointItem', null, [
            'title' => 'SharePoint push refused or failed',
            'module' => 'sharepoint',
            'action_name' => 'push_failed',
            'user_id' => (int) $ctx['atom_user_id'],
            'metadata' => [
                'sp_drive_id' => (int) $drive->id,
                'sp_item_ids' => array_map(static fn ($r) => (string) ($r['driveItem']['id'] ?? ''), $resolved),
                'aad_oid' => $ctx['claims']['oid'] ?? null,
                'reason' => $e instanceof SharePointPushException ? $e->errorCode() : 'internal_error',
            ],
        ]);
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (glob($dir.'/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);
    }
}
