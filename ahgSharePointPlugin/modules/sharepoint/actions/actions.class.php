<?php

/**
 * sharepoint module - admin UI + AJAX endpoints + (Phase 2) webhook receiver.
 *
 * Phase 1 actions: index, tenants, tenantEdit, tenantTest, drives, driveBrowse, mapping.
 * Phase 2 actions: subscriptions, events, eventDetail, webhook (returns 503 in Phase 1).
 * Phase 3 action: federatedSearch.
 *
 * @phase 1
 */
class sharepointActions extends sfActions
{
    public function executeIndex(sfWebRequest $request)
    {
        $this->checkAdmin();
        // TODO (Phase 1): aggregate tenant/drive/sync_state counts for the dashboard tile grid.
        return sfView::SUCCESS;
    }

    public function executeTenants(sfWebRequest $request)
    {
        $this->checkAdmin();
        require_once __DIR__ . '/../../../lib/Repositories/SharePointTenantRepository.php';
        $this->tenants = (new \AtomExtensions\SharePoint\Repositories\SharePointTenantRepository())->all();
        return sfView::SUCCESS;
    }

    /**
     * Add (id 0) or edit a tenant. The client secret is write-only: the form
     * never shows it, a blank field keeps the stored one, and a new value is
     * encrypted with the framework EncryptionService into ahg_settings by
     * SharePointTenantRepository::persistSecret(); the tenant row holds only
     * the reference.
     *
     * ponytail: a new secret replaces the old one at once. The table has
     * previous_secret_ref / previous_secret_until for a rotation overlap, but
     * nothing reads them yet; use them if a secret must keep working while
     * Azure propagates the new one.
     */
    public function executeTenantEdit(sfWebRequest $request)
    {
        $this->checkAdmin();
        require_once __DIR__ . '/../../../lib/Repositories/SharePointTenantRepository.php';
        $repo = new \AtomExtensions\SharePoint\Repositories\SharePointTenantRepository();

        $id = (int) $request->getParameter('id');
        $this->tenant = $id > 0 ? $repo->find($id) : null;
        if ($id > 0 && null === $this->tenant) {
            $this->forward404();
        }
        $this->errors = [];
        $this->values = [
            'name' => $this->tenant->name ?? '',
            'tenant_id' => $this->tenant->tenant_id ?? '',
            'client_id' => $this->tenant->client_id ?? '',
            'graph_endpoint' => $this->tenant->graph_endpoint ?? 'https://graph.microsoft.com/v1.0',
            'default_site_id' => $this->tenant->default_site_id ?? '',
            'status' => $this->tenant->status ?? 'active',
        ];

        if (!$request->isMethod('post')) {
            return sfView::SUCCESS;
        }

        foreach (array_keys($this->values) as $field) {
            $this->values[$field] = trim((string) $request->getParameter($field, ''));
        }
        $secret = (string) $request->getParameter('client_secret', '');
        $guid = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

        if ('' === $this->values['name']) {
            $this->errors['name'] = 'Enter a name.';
        }
        foreach (['tenant_id' => 'Tenant ID', 'client_id' => 'Client ID'] as $field => $label) {
            if (!preg_match($guid, $this->values[$field])) {
                $this->errors[$field] = $label . ' must be a GUID, for example 00000000-0000-0000-0000-000000000000.';
            }
        }
        if (!preg_match('#^https://[^\s]+$#', $this->values['graph_endpoint'])) {
            $this->errors['graph_endpoint'] = 'The Graph endpoint must be an https:// URL.';
        }
        if (!in_array($this->values['status'], ['active', 'disabled'], true)) {
            $this->values['status'] = 'active';
        }
        if (null === $this->tenant && '' === trim($secret)) {
            $this->errors['client_secret'] = 'A new tenant needs its client secret.';
        }
        if ($this->errors) {
            return sfView::SUCCESS;
        }

        $row = $this->values;
        $row['default_site_id'] = '' === $row['default_site_id'] ? null : $row['default_site_id'];

        try {
            \Illuminate\Database\Capsule\Manager::connection()->transaction(function () use ($repo, $row, $secret, &$id) {
                if ($id > 0) {
                    $repo->update($id, $row);
                } else {
                    $id = $repo->create($row + [
                        'client_secret_ref' => '',
                        'webhook_client_state' => bin2hex(random_bytes(16)),
                    ]);
                }
                if ('' !== trim($secret)) {
                    $repo->persistSecret($id, trim($secret));
                }
            });
        } catch (\Illuminate\Database\QueryException $e) {
            $this->errors['tenant_id'] = 23000 == $e->getCode()
                ? 'Another tenant already uses this tenant ID and client ID.'
                : 'The tenant could not be saved.';
            error_log('sharepoint.tenant_save_failed: ' . $e->getMessage());

            return sfView::SUCCESS;
        } catch (\Throwable $e) {
            // Most often: no readable encryption key (/etc/atom/encryption.key).
            $this->errors['client_secret'] = 'The secret could not be encrypted, so nothing was saved: ' . $e->getMessage();
            error_log('sharepoint.tenant_secret_failed: ' . $e->getMessage());

            return sfView::SUCCESS;
        }

        $this->getUser()->setFlash('notice', 'Tenant saved.');
        $this->redirect(['module' => 'sharepoint', 'action' => 'tenants']);
    }

    /**
     * Connection test for the tenant edit page: acquire a token and list up
     * to five sites, as `php symfony sharepoint:test-connection` does.
     */
    public function executeTenantTest(sfWebRequest $request)
    {
        $this->checkAdmin();
        require_once __DIR__ . '/../../../lib/Services/GraphTokenCache.php';
        require_once __DIR__ . '/../../../lib/Services/GraphClientService.php';
        require_once __DIR__ . '/../../../lib/Repositories/SharePointTenantRepository.php';
        $this->getResponse()->setContentType('application/json');

        $tenantId = (int) $request->getParameter('id');
        try {
            $graph = new \AtomExtensions\SharePoint\Services\GraphClientService();
            $graph->acquireToken($tenantId);
            $sites = $graph->get($tenantId, '/sites?search=*&$top=5');
            $result = ['status' => 'ok', 'sites' => array_map(fn ($site) => $site['displayName'] ?? '?', $sites['value'] ?? [])];
        } catch (\Throwable $e) {
            $result = ['status' => 'error', 'message' => mb_strimwidth($e->getMessage(), 0, 500, '...')];
        }

        return $this->renderText(json_encode($result));
    }

    public function executeDrives(sfWebRequest $request)
    {
        $this->checkAdmin();
        $this->drives = \Illuminate\Database\Capsule\Manager::table('sharepoint_drive')
            ->leftJoin('sharepoint_tenant', 'sharepoint_tenant.id', '=', 'sharepoint_drive.tenant_id')
            ->select(
                'sharepoint_drive.*',
                'sharepoint_tenant.name AS tenant_name',
            )
            ->orderBy('sharepoint_drive.site_title')
            ->get();
        $this->tenants = \Illuminate\Database\Capsule\Manager::table('sharepoint_tenant')
            ->where('status', '!=', 'disabled')
            ->orderBy('name')
            ->get();
        return sfView::SUCCESS;
    }

    public function executeDriveBrowse(sfWebRequest $request)
    {
        $this->checkAdmin();
        $this->loadSharePointBrowser();
        $tenantId = (int) $request->getParameter('tenant_id');
        $op = (string) $request->getParameter('op');
        $browser = new \AtomExtensions\SharePoint\Services\SharePointBrowserService();
        $payload = ['op' => $op];
        try {
            if ($op === 'sites') {
                $payload['sites'] = $browser->listSites($tenantId, $request->getParameter('search'));
            } elseif ($op === 'drives') {
                $payload['drives'] = $browser->listDrives($tenantId, (string) $request->getParameter('site_id'));
            } elseif ($op === 'children') {
                // Used by the ingest wizard's SharePoint tab to walk a drive.
                $payload['items'] = $browser->listChildren(
                    $tenantId,
                    (string) $request->getParameter('drive_id'),
                    (string) ($request->getParameter('item_id') ?: 'root'),
                );
            } else {
                throw new \InvalidArgumentException('unknown op: ' . $op);
            }
        } catch (\Throwable $e) {
            $payload['error'] = $e->getMessage();
            $this->getResponse()->setStatusCode(500);
        }
        $this->getResponse()->setContentType('application/json');
        $this->renderText(json_encode($payload));
        return sfView::NONE;
    }

    /**
     * Ingest wizard, upload step: download the ticked SharePoint files into the
     * ingest session and move it on to mapping. Formerly an action of the ingest
     * module; ingest is reached through the framework's IngestGateway, so with
     * ahgIngestPlugin disabled this reports that instead of failing.
     */
    public function executeIngestImport(sfWebRequest $request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect(['module' => 'user', 'action' => 'login']);
        }
        $id = (int) $request->getParameter('id');
        $back = ['module' => 'ingest', 'action' => 'upload', 'id' => $id];

        try {
            $ingest = \AtomFramework\Services\IngestGateway::get();
        } catch (\RuntimeException $e) {
            $this->getUser()->setFlash('error', $e->getMessage());
            $this->redirect(['module' => 'sharepoint', 'action' => 'index']);
        }

        $session = $ingest->getSession($id);
        if (!$session) {
            $this->forward404();
        }
        if ((int) $session->user_id !== (int) $this->getUser()->getAttribute('user_id') && !$this->getUser()->isAdministrator()) {
            $this->forward('admin', 'secure');
        }
        if (!$request->isMethod('post')) {
            $this->redirect($back);
        }

        $tenantId = (int) $request->getParameter('sp_tenant_id');
        $driveGraphId = (string) $request->getParameter('sp_drive_id');
        $driveName = (string) $request->getParameter('sp_drive_name');
        $siteId = (string) $request->getParameter('sp_site_id');
        $itemIds = (array) ($request->getParameter('sp_item_ids') ?: []);

        if ($tenantId <= 0 || $driveGraphId === '' || empty($itemIds)) {
            $this->getUser()->setFlash('error', 'SharePoint import requires tenant, drive, and at least one item.');
            $this->redirect($back);
        }

        $this->loadSharePointBrowser();

        // Resolve sharepoint_drive PK; register the drive on the fly if it isn't tracked yet.
        $db = \Illuminate\Database\Capsule\Manager::connection();
        $drivePk = (int) $db->table('sharepoint_drive')->where('drive_id', $driveGraphId)->value('id');
        if (!$drivePk) {
            $drivePk = (int) $db->table('sharepoint_drive')->insertGetId([
                'tenant_id' => $tenantId,
                'site_id' => $siteId,
                'site_url' => '',
                'site_title' => null,
                'drive_id' => $driveGraphId,
                'drive_name' => $driveName,
                'ingest_enabled' => 0,
                'sector' => $session->sector ?? 'archive',
                'default_parent_placement' => 'top_level',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }

        $browser = new \AtomExtensions\SharePoint\Services\SharePointBrowserService();
        $uploadDir = $ingest->workDir((string) $id);

        $imported = 0;
        $errors = [];
        foreach ($itemIds as $itemId) {
            try {
                $meta = $browser->getMetadata($tenantId, $driveGraphId, $itemId, true);
                $name = $meta['name'] ?: $itemId;
                $itemDir = $uploadDir . '/' . preg_replace('#[^A-Za-z0-9!_-]#', '_', (string) $itemId);
                if (!is_dir($itemDir)) {
                    mkdir($itemDir, 0775, true);
                }
                $destPath = $itemDir . '/' . preg_replace('#[^A-Za-z0-9._ \-]#', '_', $name);
                $browser->downloadItem($tenantId, $driveGraphId, $itemId, $destPath);

                $ingest->addFile($id, [
                    'file_type' => 'sharepoint',
                    'path' => $destPath,
                    'original_name' => $name,
                    'size' => $meta['size'] ?? null,
                    'mime_type' => $meta['mimeType'] ?? null,
                    'sidecar' => [
                        'sp_drive_id' => $drivePk,
                        'sp_drive_graph_id' => $driveGraphId,
                        'sp_item_id' => $itemId,
                        'sp_etag' => $meta['etag'] ?? null,
                        'sp_web_url' => $meta['webUrl'] ?? null,
                        'sp_list_item_fields' => $meta['_raw']['listItem']['fields'] ?? [],
                        'sp_last_modified' => $meta['lastModifiedDateTime'] ?? null,
                        'sp_created' => $meta['createdDateTime'] ?? null,
                    ],
                ]);
                ++$imported;
            } catch (\Throwable $e) {
                $errors[] = "{$itemId}: " . $e->getMessage();
            }
        }

        // Mark session as sourced from SharePoint manual flow
        $ingest->updateSession($id, [
            'source' => 'sharepoint_manual',
            'source_id' => $drivePk,
            'source_metadata' => json_encode([
                'sp_drive_id' => $driveGraphId,
                'sp_drive_pk' => $drivePk,
                'sp_drive_name' => $driveName,
                'sp_site_id' => $siteId,
                'sp_item_ids' => $itemIds,
                'imported_at' => date('c'),
            ]),
        ]);

        if ($imported === 0) {
            $msg = 'No SharePoint items could be imported.';
            if (!empty($errors)) {
                $msg .= ' ' . implode('; ', array_slice($errors, 0, 3));
            }
            $this->getUser()->setFlash('error', $msg);
            $this->redirect($back);
        }

        $ingest->parseRows($id);
        $ingest->setStatus($id, 'map');
        if (!empty($errors)) {
            $this->getUser()->setFlash('notice', sprintf('Imported %d of %d items (%d errors).', $imported, count($itemIds), count($errors)));
        }
        $this->redirect(['module' => 'ingest', 'action' => 'map', 'id' => $id]);
    }

    public function executeDriveRegister(sfWebRequest $request)
    {
        $this->checkAdmin();
        $this->tenants = \Illuminate\Database\Capsule\Manager::table('sharepoint_tenant')
            ->where('status', '!=', 'disabled')
            ->orderBy('name')
            ->get();
        return sfView::SUCCESS;
    }

    public function executeDriveSave(sfWebRequest $request)
    {
        $this->checkAdmin();
        if (!$request->isMethod('post')) {
            $this->redirect(['module' => 'sharepoint', 'action' => 'drives']);
        }
        $attrs = [
            'tenant_id' => (int) $request->getParameter('tenant_id'),
            'site_id' => (string) $request->getParameter('site_id'),
            'site_url' => (string) $request->getParameter('site_url'),
            'site_title' => $request->getParameter('site_title') ?: null,
            'drive_id' => (string) $request->getParameter('drive_id'),
            'drive_name' => $request->getParameter('drive_name') ?: null,
            'sector' => $request->getParameter('sector') ?: 'archive',
            'default_parent_placement' => $request->getParameter('default_parent_placement') ?: 'top_level',
            'ingest_enabled' => $request->getParameter('ingest_enabled') ? 1 : 0,
            'ai_processing_inherit' => 1,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        // Dedupe by (tenant_id, drive_id)
        $existing = \Illuminate\Database\Capsule\Manager::table('sharepoint_drive')
            ->where('tenant_id', $attrs['tenant_id'])
            ->where('drive_id', $attrs['drive_id'])
            ->first();
        if ($existing) {
            \Illuminate\Database\Capsule\Manager::table('sharepoint_drive')
                ->where('id', $existing->id)
                ->update([
                    'site_id' => $attrs['site_id'],
                    'site_url' => $attrs['site_url'],
                    'site_title' => $attrs['site_title'],
                    'drive_name' => $attrs['drive_name'],
                    'sector' => $attrs['sector'],
                    'default_parent_placement' => $attrs['default_parent_placement'],
                    'ingest_enabled' => $attrs['ingest_enabled'],
                    'updated_at' => $attrs['updated_at'],
                ]);
            $this->getUser()->setFlash('notice', 'Drive updated.');
        } else {
            \Illuminate\Database\Capsule\Manager::table('sharepoint_drive')->insert($attrs);
            $this->getUser()->setFlash('notice', 'Drive registered.');
        }
        $this->redirect(['module' => 'sharepoint', 'action' => 'drives']);
    }

    public function executeDriveDelete(sfWebRequest $request)
    {
        $this->checkAdmin();
        $id = (int) $request->getParameter('id');
        // Block delete when rules still reference it.
        $ruleCount = \Illuminate\Database\Capsule\Manager::table('sharepoint_ingest_rule')->where('drive_id', $id)->count();
        if ($ruleCount > 0) {
            $this->getUser()->setFlash('error', "Cannot delete drive: {$ruleCount} rule(s) still reference it.");
            $this->redirect(['module' => 'sharepoint', 'action' => 'drives']);
        }
        \Illuminate\Database\Capsule\Manager::table('sharepoint_mapping')->where('drive_id', $id)->delete();
        \Illuminate\Database\Capsule\Manager::table('sharepoint_drive')->where('id', $id)->delete();
        $this->getUser()->setFlash('notice', 'Drive deleted.');
        $this->redirect(['module' => 'sharepoint', 'action' => 'drives']);
    }

    public function executeColumns(sfWebRequest $request)
    {
        $this->checkAdmin();
        $this->loadSharePointBrowser();
        $driveId = (int) $request->getParameter('drive_id');
        $drive = \Illuminate\Database\Capsule\Manager::table('sharepoint_drive')->where('id', $driveId)->first();
        if (!$drive) {
            $this->getResponse()->setStatusCode(404);
            $this->renderText(json_encode(['error' => 'drive not found']));
            return sfView::NONE;
        }
        try {
            $browser = new \AtomExtensions\SharePoint\Services\SharePointBrowserService();
            $columns = $browser->listColumns((int) $drive->tenant_id, $drive->drive_id);
        } catch (\Throwable $e) {
            $this->getResponse()->setStatusCode(500);
            $this->renderText(json_encode(['error' => $e->getMessage()]));
            return sfView::NONE;
        }
        $this->getResponse()->setContentType('application/json');
        $this->renderText(json_encode(['columns' => $columns]));
        return sfView::NONE;
    }

    private function loadSharePointBrowser(): void
    {
        $base = __DIR__ . '/../../../lib/Services';
        require_once $base . '/GraphTokenCache.php';
        require_once $base . '/GraphClientService.php';
        require_once $base . '/SharePointBrowserService.php';
        require_once dirname($base) . '/Repositories/SharePointTenantRepository.php';
        require_once dirname($base) . '/Repositories/SharePointDriveRepository.php';
    }

    public function executeMapping(sfWebRequest $request)
    {
        $this->checkAdmin();
        // TODO: GET = render mapping editor (current rows + SP columns inferred via Graph).
        // POST = persist rows in sharepoint_mapping.
        return sfView::SUCCESS;
    }

    // ---- Phase 2 stubs ----

    public function executeSubscriptions(sfWebRequest $request)
    {
        $this->checkAdmin();
        require_once __DIR__ . '/../../../lib/Repositories/SharePointSubscriptionRepository.php';
        $repo = new \AtomExtensions\SharePoint\Repositories\SharePointSubscriptionRepository();
        // TODO render: list subs grouped by drive with countdown to expiry.
        $this->subscriptions = \Illuminate\Database\Capsule\Manager::table('sharepoint_subscription')
            ->orderBy('expires_at')
            ->get();
        return sfView::SUCCESS;
    }

    public function executeEvents(sfWebRequest $request)
    {
        $this->checkAdmin();
        $status = $request->getParameter('status');
        $query = \Illuminate\Database\Capsule\Manager::table('sharepoint_event')
            ->orderByDesc('received_at')
            ->limit(200);
        if ($status) {
            $query->where('status', $status);
        }
        $this->events = $query->get();
        $this->statusFilter = $status;
        return sfView::SUCCESS;
    }

    public function executeEventDetail(sfWebRequest $request)
    {
        $this->checkAdmin();
        $id = (int) $request->getParameter('id');
        $this->event = \Illuminate\Database\Capsule\Manager::table('sharepoint_event')
            ->where('id', $id)
            ->first();
        if ($this->event === null) {
            $this->forward404();
        }
        // POST = retry: re-dispatch the queue job for this event.
        if ($request->isMethod(sfRequest::POST) && $request->getParameter('form_action') === 'retry') {
            if (class_exists('\\AtomFramework\\Services\\QueueService')) {
                \AtomFramework\Services\QueueService::dispatch(
                    'sharepoint:ingest-event',
                    ['event_id' => $id],
                    'integrations',
                );
                \Illuminate\Database\Capsule\Manager::table('sharepoint_event')
                    ->where('id', $id)
                    ->update(['status' => 'queued', 'last_error' => null]);
            }
            $this->redirect(['module' => 'sharepoint', 'action' => 'eventDetail', 'id' => $id]);
        }
        return sfView::SUCCESS;
    }

    /**
     * PUBLIC, NO CSRF, NO AUTH. Graph webhook receiver.
     *
     * Two flows handled (Phase 2.A):
     *   1. Subscription validation handshake - Graph GETs ?validationToken=...
     *      We MUST echo it as text/plain 200 within 10s.
     *   2. Notification delivery - Graph POSTs JSON {value:[{...},{...}]}
     *      We validate clientState, INSERT sharepoint_event rows, enqueue
     *      sharepoint:ingest-event jobs, return 202.
     */
    public function executeWebhook(sfWebRequest $request)
    {
        $this->getResponse()->setContentType('text/plain');

        // Validation handshake - Graph echoes a token to confirm the URL works.
        $validationToken = $request->getParameter('validationToken');
        if ($validationToken !== null && $validationToken !== '') {
            $this->getResponse()->setStatusCode(200);
            $this->renderText($validationToken);
            return sfView::NONE;
        }

        // Reject anything that isn't POST.
        if (!$request->isMethod(sfRequest::POST)) {
            $this->getResponse()->setStatusCode(405);
            $this->renderText('Method not allowed');
            return sfView::NONE;
        }

        $rawBody = file_get_contents('php://input');
        $payload = json_decode($rawBody ?: '{}', true);
        if (!is_array($payload)) {
            $this->getResponse()->setStatusCode(400);
            $this->renderText('Invalid JSON');
            return sfView::NONE;
        }

        require_once __DIR__ . '/../../../lib/Services/SharePointWebhookHandler.php';
        require_once __DIR__ . '/../../../lib/Repositories/SharePointSubscriptionRepository.php';
        require_once __DIR__ . '/../../../lib/Repositories/SharePointEventRepository.php';

        $handler = new \AtomExtensions\SharePoint\Services\SharePointWebhookHandler(
            new \AtomExtensions\SharePoint\Repositories\SharePointSubscriptionRepository(),
            new \AtomExtensions\SharePoint\Repositories\SharePointEventRepository(),
        );

        $result = $handler->handleNotifications($payload);

        $this->getResponse()->setStatusCode(202);
        $this->getResponse()->setContentType('application/json');
        $this->renderText(json_encode([
            'accepted' => $result['accepted'],
            'dropped' => $result['dropped'],
        ]));
        return sfView::NONE;
    }

    // ---- Phase 2.B - User mapping admin ----

    public function executeUserMappings(sfWebRequest $request)
    {
        $this->checkAdmin();
        require_once __DIR__ . '/../../../lib/Repositories/SharePointUserMappingRepository.php';
        $repo = new \AtomExtensions\SharePoint\Repositories\SharePointUserMappingRepository();
        $this->mappings = $repo->all();
        return sfView::SUCCESS;
    }

    public function executeUserMappingEdit(sfWebRequest $request)
    {
        $this->checkAdmin();
        require_once __DIR__ . '/../../../lib/Repositories/SharePointUserMappingRepository.php';
        $repo = new \AtomExtensions\SharePoint\Repositories\SharePointUserMappingRepository();
        $id = (int) $request->getParameter('id');
        $this->mapping = $id > 0 ? \Illuminate\Database\Capsule\Manager::table('sharepoint_user_mapping')->where('id', $id)->first() : null;

        if ($request->isMethod(sfRequest::POST) && $request->getParameter('form_action') === 'delete' && $id > 0) {
            $repo->delete($id);
            $this->redirect(['module' => 'sharepoint', 'action' => 'userMappings']);
        }
        return sfView::SUCCESS;
    }

    // ---- Phase 2.B - Push endpoints (PUBLIC, AAD-bearer-authed, NO CSRF) ----
    //
    // Contract (all JSON; errors are {"error": code, "message": text}):
    //   POST /api/v2/sharepoint/push/projection  200 {drive, destination, editable_fields, limits, items[]}
    //   POST /api/v2/sharepoint/push             202 {ingest_job_id, ingest_session_id, status_url}
    //   GET  /api/v2/sharepoint/push/jobs/:id    200 {id, status, state, progress, error, primary_object_id}
    //   400 bad request/JSON, 401 token, 403 not allowed, 404 not found (also
    //   for another user's job), 405 method, 409 item changed, 413 too large,
    //   422 invalid input, 429 throttled, 502 SharePoint failed, 503 push off.
    //
    // Switched OFF unless setting sharepoint_push_enabled is on (see README).

    /**
     * POST /api/v2/sharepoint/push/projection
     * Body: { tenant_id, site_id, list_id, items: [{list_item_id}] }
     */
    public function executePushProjection(sfWebRequest $request)
    {
        return $this->handlePushAction($request, 'POST', function (array $body, array $ctx) {
            return [200, $this->pushService()->project($body, $ctx)];
        });
    }

    /**
     * POST /api/v2/sharepoint/push
     * Header: Idempotency-Key (optional, recommended)
     * Body: { tenant_id, site_id, list_id, repository_id?, parent_id?, items: [{list_item_id, etag?, metadata}] }
     */
    public function executePush(sfWebRequest $request)
    {
        return $this->handlePushAction($request, 'POST', function (array $body, array $ctx) use ($request) {
            $key = trim((string) $request->getHttpHeader('Idempotency-Key'));
            $result = $this->pushService()->commit(
                $body,
                $ctx,
                fn (int $userId, ?int $parentId, ?int $repositoryId) => $this->canCreateUnder($userId, $parentId, $repositoryId),
                '' === $key ? null : $key,
            );

            return [202, [
                'ingest_job_id' => $result['ingest_job_id'],
                'ingest_session_id' => $result['ingest_session_id'],
                'replayed' => $result['replayed'],
                'status_url' => '/api/v2/sharepoint/push/jobs/'.$result['ingest_job_id'].'?tenant_id='.$ctx['tenant_pk'],
            ]];
        });
    }

    /**
     * GET /api/v2/sharepoint/push/jobs/{id}?tenant_id=N - job status for the
     * user who started it (or an AtoM administrator) in the same tenant only.
     * Anything else is 404, so job ids cannot be probed.
     */
    public function executePushJob(sfWebRequest $request)
    {
        return $this->handlePushAction($request, 'GET', function (array $body, array $ctx) use ($request) {
            $notFound = new \AtomExtensions\SharePoint\Services\SharePointPushException(404, 'not_found', 'Job not found.');
            $ingest = \AtomFramework\Services\IngestGateway::get();
            $id = (int) $request->getParameter('id');
            $job = $id > 0 ? $ingest->getJob($id) : null;
            $session = null !== $job ? $ingest->getSession((int) $job->session_id) : null;
            if (null === $session || 'sharepoint_push' !== (string) ($session->source ?? '')) {
                throw $notFound;
            }
            $meta = json_decode((string) ($session->source_metadata ?? ''), true) ?: [];
            if ((int) ($meta['tenant_pk'] ?? 0) !== (int) $ctx['tenant_pk']) {
                throw $notFound;
            }
            $isOwner = (int) $session->user_id === (int) $ctx['atom_user_id']
                && (string) ($meta['aad_oid'] ?? '') === (string) $ctx['claims']['oid'];
            $user = $isOwner ? null : \QubitUser::getById((int) $ctx['atom_user_id']);
            if (!$isOwner && (null === $user || !$user->hasGroup(\QubitAclGroup::ADMINISTRATOR_ID))) {
                throw $notFound;
            }

            // ingest_job has no progress, error_message or primary_object_id
            // columns; the same keys are derived from what it does have.
            $created = $ingest->createdRecordIds($id);
            $total = (int) ($job->total_rows ?? 0);
            $errors = (int) ($job->error_count ?? 0);
            $status = (string) ($job->status ?? '');

            return [200, [
                'id' => (int) $job->id,
                'status' => $status,
                // pending | running | completed | failed - what the dialog acts on.
                'state' => in_array($status, ['completed', 'failed'], true) ? $status : ('running' === $status ? 'running' : 'pending'),
                'progress' => $total > 0 ? round(100 * (int) $job->processed_rows / $total) : null,
                'error' => $errors > 0 ? $errors.' row(s) failed' : null,
                'primary_object_id' => $created[0] ?? null,
            ]];
        });
    }

    // ---- Phase 3 stubs ----

    public function executeFederatedSearch(sfWebRequest $request)
    {
        return $this->phaseUnavailable(3);
    }

    private function pushService(): \AtomExtensions\SharePoint\Services\SharePointPushService
    {
        require_once __DIR__ . '/../../../lib/Services/SharePointMappingService.php';
        require_once __DIR__ . '/../../../lib/Services/SharePointRetentionMapper.php';
        require_once __DIR__ . '/../../../lib/Services/GraphClientService.php';
        require_once __DIR__ . '/../../../lib/Services/SharePointPushService.php';
        require_once __DIR__ . '/../../../lib/Repositories/SharePointDriveRepository.php';

        return new \AtomExtensions\SharePoint\Services\SharePointPushService(
            new \AtomExtensions\SharePoint\Services\GraphClientService(),
            new \AtomExtensions\SharePoint\Repositories\SharePointDriveRepository(),
            new \AtomExtensions\SharePoint\Services\SharePointMappingService(),
            new \AtomExtensions\SharePoint\Services\SharePointRetentionMapper(),
        );
    }

    /**
     * May this AtoM user create a description under $parentId (or at top
     * level), inside $repositoryId? Checked with base AtoM's ACL for that user.
     *
     * The ACL reads the request's sf user, so the mapped user is signed in for
     * the check only and signed out again (the same thing base AtoM's REST API
     * does for API-key requests). No session survives the request.
     */
    private function canCreateUnder(int $userId, ?int $parentId, ?int $repositoryId): bool
    {
        $user = \QubitUser::getById($userId);
        if (null === $user || !$user->active) {
            return false;
        }
        $parent = \QubitInformationObject::getById($parentId ?: \QubitInformationObject::ROOT_ID);
        if (null === $parent) {
            return false;
        }
        if (null !== $repositoryId) {
            if (null === \QubitRepository::getById($repositoryId)) {
                return false;
            }
            if (null !== $parentId) {
                $repo = $parent->getRepository(['inherit' => true]);
                if (null === $repo || (int) $repo->id !== $repositoryId) {
                    return false;
                }
            }
        }

        $sfUser = $this->getUser();
        if ($sfUser->isAuthenticated()) {
            // A cookie session rode along; do not swap identities under it.
            return false;
        }
        $sfUser->signIn($user);
        try {
            return (bool) \QubitAcl::check($parent, 'create');
        } finally {
            $sfUser->signOut();
        }
    }

    /**
     * Common flow for the push endpoints: feature switch, CORS, method, one
     * body read, tenant binding, token validation, user mapping, then the
     * closure, which returns [status, payload]. Errors never carry internal
     * exception text.
     */
    private function handlePushAction(sfWebRequest $request, string $method, callable $closure): string
    {
        $this->getResponse()->setContentType('application/json');
        $this->getResponse()->setHttpHeader('Cache-Control', 'no-store');

        require_once __DIR__ . '/../../../lib/Services/SharePointSettings.php';
        require_once __DIR__ . '/../../../lib/Services/SharePointPushException.php';

        try {
            if (!$this->applyCors($request)) {
                return $this->pushJson(403, ['error' => 'origin_not_allowed', 'message' => 'This site may not call the archive.']);
            }
            // sfWebRequest reports OPTIONS as GET, so read the raw method.
            $rawMethod = strtoupper((string) ($request->getPathInfoArray()['REQUEST_METHOD'] ?? 'GET'));
            if ('OPTIONS' === $rawMethod) {
                $this->getResponse()->setStatusCode(204);

                return sfView::NONE;
            }
            if (!\AtomExtensions\SharePoint\Services\SharePointSettings::bool('sharepoint_push_enabled')) {
                return $this->pushJson(503, ['error' => 'push_disabled', 'message' => 'Sending to the archive from SharePoint is switched off.']);
            }
            if ($rawMethod !== $method) {
                $this->getResponse()->setHttpHeader('Allow', $method . ', OPTIONS');

                return $this->pushJson(405, ['error' => 'method_not_allowed', 'message' => 'Method not allowed.']);
            }

            $body = [];
            if ('POST' === $method) {
                $body = json_decode((string) file_get_contents('php://input') ?: 'null', true);
                if (!is_array($body)) {
                    return $this->pushJson(400, ['error' => 'invalid_json', 'message' => 'The request body is not valid JSON.']);
                }
            }

            // One tenant per request: query and body must agree when both are given.
            $queryTenant = $request->getGetParameter('tenant_id');
            $bodyTenant = $body['tenant_id'] ?? null;
            if (null !== $queryTenant && null !== $bodyTenant && (int) $queryTenant !== (int) $bodyTenant) {
                return $this->pushJson(400, ['error' => 'tenant_mismatch', 'message' => 'Conflicting tenant ids.']);
            }
            $tenantPk = (int) ($queryTenant ?? $bodyTenant ?? 0);

            $claims = $this->validateBearer($request, $tenantPk);
            if (null === $claims) {
                $this->getResponse()->setHttpHeader('WWW-Authenticate', 'Bearer');

                return $this->pushJson(401, ['error' => 'unauthorized', 'message' => 'Your sign-in could not be verified.']);
            }

            require_once __DIR__ . '/../../../lib/Services/SharePointUserMappingService.php';
            require_once __DIR__ . '/../../../lib/Repositories/SharePointUserMappingRepository.php';
            $userId = (new \AtomExtensions\SharePoint\Services\SharePointUserMappingService(
                new \AtomExtensions\SharePoint\Repositories\SharePointUserMappingRepository(),
            ))->resolve($claims);
            if (null === $userId) {
                return $this->pushJson(403, ['error' => 'user_not_mapped', 'message' => 'Your account is not linked to an active archive user. Ask an archive administrator.']);
            }

            [$status, $payload] = $closure($body, ['tenant_pk' => $tenantPk, 'claims' => $claims, 'atom_user_id' => $userId]);

            return $this->pushJson($status, $payload);
        } catch (\AtomExtensions\SharePoint\Services\SharePointPushException $e) {
            return $this->pushJson($e->httpStatus(), ['error' => $e->errorCode(), 'message' => $e->getMessage()]);
        } catch (\Throwable $e) {
            error_log('[ahgSharePointPlugin] push endpoint error: ' . get_class($e) . ': ' . $e->getMessage());

            return $this->pushJson(500, ['error' => 'internal_error', 'message' => 'The archive could not complete the request.']);
        }
    }

    private function pushJson(int $status, array $payload): string
    {
        $this->getResponse()->setStatusCode($status);
        $this->renderText(json_encode($payload));

        return sfView::NONE;
    }

    /**
     * CORS for the SPFx client: only origins listed in setting
     * sharepoint_push_allowed_origins (the tenant's https://<name>.sharepoint.com),
     * no wildcard and no credentials (bearer only). Same-origin and non-browser
     * calls (no Origin header) pass without CORS headers.
     *
     * @return bool false when a cross-origin caller is not allowed
     */
    private function applyCors(sfWebRequest $request): bool
    {
        $origin = rtrim((string) $request->getHttpHeader('Origin'), '/');
        if ('' === $origin) {
            return true;
        }
        $self = ($request->isSecure() ? 'https://' : 'http://') . $request->getHost();
        if (0 === strcasecmp($origin, $self)) {
            return true;
        }
        $allowed = array_filter(
            array_map(static fn ($o) => rtrim(strtolower($o), '/'), \AtomExtensions\SharePoint\Services\SharePointSettings::list('sharepoint_push_allowed_origins')),
            static fn ($o) => (bool) preg_match('#^https://[a-z0-9.-]+$#', $o),
        );
        if (!in_array(strtolower($origin), $allowed, true)) {
            return false;
        }
        $resp = $this->getResponse();
        $resp->setHttpHeader('Access-Control-Allow-Origin', $origin);
        $resp->setHttpHeader('Vary', 'Origin');
        $resp->setHttpHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
        $resp->setHttpHeader('Access-Control-Allow-Headers', 'Authorization, Content-Type, Idempotency-Key');
        $resp->setHttpHeader('Access-Control-Max-Age', '600');

        return true;
    }

    /**
     * Validate the bearer token against ONE tenant row. Returns claims, or
     * null on any failure (construction included: it is inside the try, so a
     * broken validator refuses rather than letting the request through).
     */
    private function validateBearer(sfWebRequest $request, int $tenantId): ?array
    {
        $authHeader = (string) $request->getHttpHeader('Authorization');
        if ($tenantId <= 0 || 0 !== stripos($authHeader, 'Bearer ')) {
            return null;
        }
        $token = trim(substr($authHeader, 7));
        if ('' === $token) {
            return null;
        }

        try {
            require_once __DIR__ . '/../../../lib/Services/GraphTokenValidatorService.php';
            require_once __DIR__ . '/../../../lib/Repositories/SharePointTenantRepository.php';
            $validator = new \AtomExtensions\SharePoint\Services\GraphTokenValidatorService(
                new \AtomExtensions\SharePoint\Repositories\SharePointTenantRepository(),
            );

            return $validator->validate($token, $tenantId);
        } catch (\Throwable $e) {
            error_log('[ahgSharePointPlugin] bearer rejected: ' . $e->getMessage());

            return null;
        }
    }

    // ---- helpers ----

    private function checkAdmin(): void
    {
        if (!\sfContext::getInstance()->getUser()->hasGroup(\QubitAclGroup::ADMINISTRATOR_ID)) {
            $this->forward('admin', 'secure');
        }
    }

    // ─── Phase 2 (v2 ingest plan) - rules + mapping templates admin ─────

    public function executeRules(sfWebRequest $request)
    {
        $this->checkAdmin();
        $this->rules = \Illuminate\Database\Capsule\Manager::table('sharepoint_ingest_rule')
            ->leftJoin('sharepoint_drive', 'sharepoint_ingest_rule.drive_id', '=', 'sharepoint_drive.id')
            ->select(
                'sharepoint_ingest_rule.*',
                'sharepoint_drive.drive_name as drive_name',
                'sharepoint_drive.site_title as site_title',
            )
            ->orderBy('sharepoint_ingest_rule.name')
            ->get();
        $this->drives = \Illuminate\Database\Capsule\Manager::table('sharepoint_drive')
            ->orderBy('site_title')
            ->get();
        return sfView::SUCCESS;
    }

    public function executeRuleEdit(sfWebRequest $request)
    {
        $this->checkAdmin();
        $id = (int) $request->getParameter('id');
        $this->rule = $id > 0
            ? \Illuminate\Database\Capsule\Manager::table('sharepoint_ingest_rule')->where('id', $id)->first()
            : null;
        $this->drives = \Illuminate\Database\Capsule\Manager::table('sharepoint_drive')
            ->orderBy('site_title')
            ->get();
        $this->repositories = \Illuminate\Database\Capsule\Manager::table('repository')
            ->join('actor_i18n', function ($j) {
                $j->on('actor_i18n.id', '=', 'repository.id')
                  ->where('actor_i18n.culture', '=', 'en');
            })
            ->select('repository.id', 'repository.identifier', 'actor_i18n.authorized_form_of_name AS name')
            ->orderBy('actor_i18n.authorized_form_of_name')
            ->get();
        $this->parentLabel = null;
        if ($this->rule && !empty($this->rule->parent_id)) {
            $this->parentLabel = \Illuminate\Database\Capsule\Manager::table('information_object')
                ->join('information_object_i18n', 'information_object.id', '=', 'information_object_i18n.id')
                ->where('information_object.id', (int) $this->rule->parent_id)
                ->select('information_object.id', 'information_object.identifier', 'information_object_i18n.title')
                ->first();
        }
        $this->templatesByDrive = \Illuminate\Database\Capsule\Manager::table('sharepoint_mapping_template')
            ->orderBy('drive_id')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get()
            ->groupBy('drive_id');
        return sfView::SUCCESS;
    }

    public function executeRuleSave(sfWebRequest $request)
    {
        $this->checkAdmin();
        if (!$request->isMethod('post')) {
            $this->redirect(['module' => 'sharepoint', 'action' => 'rules']);
        }
        $id = (int) $request->getParameter('id');
        $processFlags = [];
        foreach (['virus_scan', 'ocr', 'ner', 'summarize', 'spellcheck', 'translate', 'format_id', 'face_detect'] as $f) {
            $processFlags[$f] = $request->getParameter('process_' . $f) ? 1 : 0;
        }
        $attrs = [
            'drive_id' => (int) $request->getParameter('drive_id'),
            'template_id' => $request->getParameter('template_id') ? (int) $request->getParameter('template_id') : null,
            'name' => (string) $request->getParameter('name'),
            'folder_path' => $request->getParameter('folder_path') ?: null,
            'file_pattern' => $request->getParameter('file_pattern') ?: null,
            'retention_label' => ($request->getParameter('retention_mode') === 'on')
                ? ($request->getParameter('retention_label') ?: null)
                : null,
            'sector' => $request->getParameter('sector') ?: 'archive',
            'standard' => $request->getParameter('standard') ?: 'isadg',
            'repository_id' => $request->getParameter('repository_id') ? (int) $request->getParameter('repository_id') : null,
            'parent_id' => $request->getParameter('parent_id') ? (int) $request->getParameter('parent_id') : null,
            'parent_placement' => $request->getParameter('parent_placement') ?: 'top_level',
            'process_flags' => json_encode($processFlags),
            'schedule_cron' => $request->getParameter('schedule_cron') ?: '*/15 * * * *',
            'is_enabled' => $request->getParameter('is_enabled') ? 1 : 0,
        ];
        if ($id > 0) {
            \Illuminate\Database\Capsule\Manager::table('sharepoint_ingest_rule')->where('id', $id)->update($attrs);
        } else {
            \Illuminate\Database\Capsule\Manager::table('sharepoint_ingest_rule')->insert($attrs);
        }
        $this->getUser()->setFlash('notice', 'Rule saved.');
        $this->redirect(['module' => 'sharepoint', 'action' => 'rules']);
    }

    public function executeRuleDelete(sfWebRequest $request)
    {
        $this->checkAdmin();
        $id = (int) $request->getParameter('id');
        \Illuminate\Database\Capsule\Manager::table('sharepoint_ingest_rule')->where('id', $id)->delete();
        $this->getUser()->setFlash('notice', 'Rule deleted.');
        $this->redirect(['module' => 'sharepoint', 'action' => 'rules']);
    }

    public function executeRuleRun(sfWebRequest $request)
    {
        $this->checkAdmin();
        $id = (int) $request->getParameter('id');
        // Fire the CLI task in the background so the request returns immediately.
        $atomRoot = sfConfig::get('sf_root_dir');
        $cmd = "cd " . escapeshellarg($atomRoot)
            . " && nohup php symfony sharepoint:auto-ingest --rule=" . (int) $id . " --force"
            . " >> /var/log/atom/sp-autoingest.log 2>&1 &";
        @exec($cmd);
        $this->getUser()->setFlash('notice', "Rule #{$id} scheduled to run in background.");
        $this->redirect(['module' => 'sharepoint', 'action' => 'rules']);
    }

    public function executeMappings(sfWebRequest $request)
    {
        $this->checkAdmin();
        // The template lists target fields through IngestGateway (empty when
        // ahgIngestPlugin is not enabled).
        $driveId = (int) $request->getParameter('drive_id');
        $templateRaw = (string) $request->getParameter('template_id', '');
        $isNew = ($templateRaw === 'new');
        $templateId = $isNew ? 0 : (int) $templateRaw;
        $this->drives = \Illuminate\Database\Capsule\Manager::table('sharepoint_drive')
            ->orderBy('site_title')
            ->get();
        $this->selectedDriveId = $driveId;
        $this->templates = collect();
        $this->selectedTemplate = null;
        $this->mappings = collect();
        if ($driveId > 0) {
            $this->templates = \Illuminate\Database\Capsule\Manager::table('sharepoint_mapping_template')
                ->where('drive_id', $driveId)
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get();
            if (!$isNew) {
                if ($templateId > 0) {
                    $this->selectedTemplate = $this->templates->firstWhere('id', $templateId);
                }
                if (!$this->selectedTemplate) {
                    $this->selectedTemplate = $this->templates->firstWhere('is_default', 1) ?: $this->templates->first();
                }
                if ($this->selectedTemplate) {
                    $this->mappings = \Illuminate\Database\Capsule\Manager::table('sharepoint_mapping')
                        ->where('template_id', $this->selectedTemplate->id)
                        ->orderBy('sort_order')
                        ->get();
                }
            }
        }
        return sfView::SUCCESS;
    }

    public function executeMappingsSave(sfWebRequest $request)
    {
        $this->checkAdmin();
        if (!$request->isMethod('post')) {
            $this->redirect(['module' => 'sharepoint', 'action' => 'mappings']);
        }
        $driveId = (int) $request->getParameter('drive_id');
        $templateId = (int) $request->getParameter('template_id');
        $name = trim((string) $request->getParameter('template_name', ''));
        $sector = (string) $request->getParameter('sector', 'archive');
        $standard = (string) $request->getParameter('standard', 'isadg');
        $isDefault = $request->getParameter('is_default') ? 1 : 0;

        if ($driveId <= 0) {
            $this->getUser()->setFlash('error', 'Drive id required.');
            $this->redirect(['module' => 'sharepoint', 'action' => 'mappings']);
        }
        if ($name === '') {
            $this->getUser()->setFlash('error', 'Template name is required.');
            $this->redirect(['module' => 'sharepoint', 'action' => 'mappings', 'drive_id' => $driveId, 'template_id' => $templateId]);
        }

        $db = \Illuminate\Database\Capsule\Manager::connection();
        $db->transaction(function () use ($db, &$templateId, $driveId, $name, $sector, $standard, $isDefault, $request) {
            $now = date('Y-m-d H:i:s');
            if ($templateId > 0) {
                $db->table('sharepoint_mapping_template')
                    ->where('id', $templateId)
                    ->where('drive_id', $driveId)
                    ->update([
                        'name' => $name,
                        'sector' => $sector,
                        'standard' => $standard,
                        'is_default' => $isDefault,
                        'updated_at' => $now,
                    ]);
            } else {
                $templateId = (int) $db->table('sharepoint_mapping_template')->insertGetId([
                    'drive_id' => $driveId,
                    'name' => $name,
                    'sector' => $sector,
                    'standard' => $standard,
                    'is_default' => $isDefault,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            if ($isDefault) {
                $db->table('sharepoint_mapping_template')
                    ->where('drive_id', $driveId)
                    ->where('id', '!=', $templateId)
                    ->update(['is_default' => 0, 'updated_at' => $now]);
            }
            $db->table('sharepoint_mapping')->where('template_id', $templateId)->delete();
            $sourceFields = (array) $request->getParameter('source_field', []);
            $targetFields = (array) $request->getParameter('target_field', []);
            $transforms = (array) $request->getParameter('transform', []);
            $defaults = (array) $request->getParameter('default_value', []);
            foreach ($sourceFields as $i => $src) {
                if (trim((string) $src) === '' || trim((string) ($targetFields[$i] ?? '')) === '') {
                    continue;
                }
                $db->table('sharepoint_mapping')->insert([
                    'drive_id' => $driveId,
                    'template_id' => $templateId,
                    'source_field' => $src,
                    'target_field' => $targetFields[$i],
                    'target_standard' => $standard,
                    'transform' => $transforms[$i] ?? null,
                    'default_value' => $defaults[$i] ?? null,
                    'sort_order' => $i,
                    'is_required' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });

        $this->getUser()->setFlash('notice', 'Mapping template saved.');
        $this->redirect(['module' => 'sharepoint', 'action' => 'mappings', 'drive_id' => $driveId, 'template_id' => $templateId]);
    }

    public function executeMappingTemplateDelete(sfWebRequest $request)
    {
        $this->checkAdmin();
        if (!$request->isMethod('post')) {
            $this->redirect(['module' => 'sharepoint', 'action' => 'mappings']);
        }
        $driveId = (int) $request->getParameter('drive_id');
        $templateId = (int) $request->getParameter('template_id');
        if ($templateId > 0 && $driveId > 0) {
            \Illuminate\Database\Capsule\Manager::table('sharepoint_mapping_template')
                ->where('id', $templateId)
                ->where('drive_id', $driveId)
                ->delete(); // FK cascade removes mapping rows
            $this->getUser()->setFlash('notice', 'Template deleted.');
        }
        $this->redirect(['module' => 'sharepoint', 'action' => 'mappings', 'drive_id' => $driveId]);
    }

    private function phaseUnavailable(int $phase): string
    {
        $this->getResponse()->setStatusCode(503);
        $this->renderText("Action belongs to Phase {$phase} of ahgSharePointPlugin (not yet shipped).");
        return sfView::NONE;
    }
}
