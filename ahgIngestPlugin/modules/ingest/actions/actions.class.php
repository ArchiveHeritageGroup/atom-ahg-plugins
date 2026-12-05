<?php

class ingestActions extends sfActions
{
    protected function loadServices(): void
    {
        static $loaded = false;
        if (!$loaded) {
            $pluginDir = sfConfig::get('sf_plugins_dir') . '/ahgIngestPlugin';
            require_once $pluginDir . '/lib/Services/IngestService.php';
            require_once $pluginDir . '/lib/Services/IngestCommitService.php';
            require_once $pluginDir . '/lib/Services/XlsxConverter.php';
            $loaded = true;
        }
    }

    protected function getIngestService(): \AhgIngestPlugin\Services\IngestService
    {
        $this->loadServices();

        return new \AhgIngestPlugin\Services\IngestService();
    }

    protected function getCommitService(): \AhgIngestPlugin\Services\IngestCommitService
    {
        $this->loadServices();

        return new \AhgIngestPlugin\Services\IngestCommitService();
    }

    protected function requireAuth(): void
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect(['module' => 'user', 'action' => 'login']);
        }
    }

    /**
     * A SIP/AIP/DIP output folder: administrators only, and only inside the
     * permitted file roots. Anything else falls back to the ingest work folder ('').
     * The value came straight from the form, so any user could write packages to
     * any folder the server can write to, and rollback deleted folders there.
     */
    protected function outputPath($path): string
    {
        $path = trim((string) $path);
        if ('' === $path || !$this->getUser()->isAdministrator()) {
            return '';
        }
        $roots = \AtomExtensions\Services\PathGuard::defaultRoots();

        return (string) \AtomExtensions\Services\PathGuard::withinForWrite($path, $roots);
    }

    /**
     * Once a session has a commit job, its rows hold the ids of the records it
     * created; re-configuring, re-uploading or re-mapping re-parses the file and
     * deletes those rows, after which Rollback cannot find the records (audit, Dec 2026).
     */
    protected function refuseIfCommitted(object $session): void
    {
        if ($this->getCommitService()->getJobBySession((int) $session->id)) {
            $this->getUser()->setFlash('error', 'This ingest has been committed. Roll it back or start a new ingest to change it.');
            $this->redirect(['module' => 'ingest', 'action' => 'commit', 'id' => $session->id]);
        }
    }

    protected function requireSessionOwner(object $session): void
    {
        if ((int) $session->user_id !== (int) $this->getUser()->getAttribute('user_id')) {
            if (!$this->getUser()->isAdministrator()) {
                $this->forward('admin', 'secure');
            }
        }
    }

    // ─── Dashboard ──────────────────────────────────────────────────────

    public function executeIndex(sfWebRequest $request)
    {
        $this->requireAuth();
        $svc = $this->getIngestService();

        $userId = $this->getUser()->getAttribute('user_id');

        // Admins see all sessions, others see only their own
        if ($this->getUser()->isAdministrator()) {
            $this->sessions = \Illuminate\Database\Capsule\Manager::table('ingest_session')
                ->leftJoin('user', 'ingest_session.user_id', '=', 'user.id')
                ->leftJoin('actor_i18n', 'user.id', '=', 'actor_i18n.id')
                ->select('ingest_session.*', 'actor_i18n.authorized_form_of_name as user_name')
                ->orderByDesc('ingest_session.updated_at')
                ->get()
                ->toArray();
        } else {
            $this->sessions = $svc->getSessions($userId);
        }
    }

    // ─── Step 1: Configure ──────────────────────────────────────────────

    public function executeConfigure(sfWebRequest $request)
    {
        $this->requireAuth();
        $svc = $this->getIngestService();

        $id = $request->getParameter('id');

        if ($id) {
            $this->session = $svc->getSession((int) $id);
            if (!$this->session) {
                $this->forward404();
            }
            $this->requireSessionOwner($this->session);
        }

        if ($request->isMethod('post')) {
            if (!empty($this->session)) {
                $this->refuseIfCommitted($this->session);
            }
            $config = [
                'title' => $request->getParameter('title', ''),
                'entity_type' => $request->getParameter('entity_type', 'description'),
                // Plain identifiers only: these are shown on the dashboard (audit, Dec 2026).
                'sector' => preg_match('/^[a-z_]{1,30}$/', (string) $request->getParameter('sector', 'archive')) ? $request->getParameter('sector', 'archive') : 'archive',
                'standard' => preg_match('/^[a-z0-9_]{1,30}$/', (string) $request->getParameter('standard', 'isadg')) ? $request->getParameter('standard', 'isadg') : 'isadg',
                'repository_id' => $request->getParameter('repository_id') ?: null,
                'parent_id' => $request->getParameter('parent_id') ?: null,
                'parent_placement' => $request->getParameter('parent_placement', 'top_level'),
                'new_parent_title' => $request->getParameter('new_parent_title', ''),
                'new_parent_level' => $request->getParameter('new_parent_level', ''),
                'output_create_records' => $request->getParameter('output_create_records', 1),
                'output_generate_sip' => $request->getParameter('output_generate_sip', 0),
                'output_generate_aip' => $request->getParameter('output_generate_aip', 0),
                'output_generate_dip' => $request->getParameter('output_generate_dip', 0),
                'output_sip_path' => $this->outputPath($request->getParameter('output_sip_path', '')),
                'output_aip_path' => $this->outputPath($request->getParameter('output_aip_path', '')),
                'output_dip_path' => $this->outputPath($request->getParameter('output_dip_path', '')),
                'derivative_thumbnails' => $request->getParameter('derivative_thumbnails', 1),
                'derivative_reference' => $request->getParameter('derivative_reference', 1),
                'derivative_normalize_format' => $request->getParameter('derivative_normalize_format', ''),
                'security_classification_id' => $request->getParameter('security_classification_id') ?: null,
                'process_ner' => $request->getParameter('process_ner', 0),
                'process_ocr' => $request->getParameter('process_ocr', 0),
                'process_virus_scan' => $request->getParameter('process_virus_scan', 1),
                'process_summarize' => $request->getParameter('process_summarize', 0),
                'process_spellcheck' => $request->getParameter('process_spellcheck', 0),
                'process_translate' => $request->getParameter('process_translate', 0),
                'process_translate_lang' => $request->getParameter('process_translate_lang') ?: null,
                'process_format_id' => $request->getParameter('process_format_id', 0),
                'process_face_detect' => $request->getParameter('process_face_detect', 0),
            ];

            $userId = $this->getUser()->getAttribute('user_id');

            // Options with no column of their own live in the config JSON.
            $options = [
                'update_existing' => $request->getParameter('update_existing') ? 1 : 0,
                'keymap_source' => trim((string) $request->getParameter('keymap_source', '')),
            ];

            if ($id) {
                $svc->updateSession((int) $id, $config + ['config' => json_encode($config + $options)]);
                $svc->updateSessionStatus((int) $id, 'upload');
                $sessionId = (int) $id;
            } else {
                $sessionId = $svc->createSession($userId, $config + $options);
                $svc->updateSessionStatus($sessionId, 'upload');
            }

            $this->redirect(['module' => 'ingest', 'action' => 'upload', 'id' => $sessionId]);
        }

        // Load data for dropdowns
        $this->repositories = \Illuminate\Database\Capsule\Manager::table('repository')
            ->join('actor_i18n', 'repository.id', '=', 'actor_i18n.id')
            ->select('repository.id', 'actor_i18n.authorized_form_of_name as name')
            ->orderBy('actor_i18n.authorized_form_of_name')
            ->get()
            ->toArray();

        $this->classifications = [];
        if (class_exists('\AtomExtensions\Services\SecurityClearanceService')) {
            try {
                $this->classifications = \AtomExtensions\Services\SecurityClearanceService::getAllClassifications();
            } catch (\Exception $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                // Plugin not installed
            }
        }

        // Load ingest defaults from ahg_settings (if no existing session)
        $this->defaults = [];
        if (!$id) {
            try {
                $rows = \Illuminate\Database\Capsule\Manager::table('ahg_settings')
                    ->where('setting_group', 'ingest')
                    ->get(['setting_key', 'setting_value']);
                foreach ($rows as $row) {
                    $this->defaults[$row->setting_key] = $row->setting_value;
                }
            } catch (\Exception $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                // Table may not exist
            }
        }
    }

    // ─── Step 2: Upload ─────────────────────────────────────────────────

    public function executeUpload(sfWebRequest $request)
    {
        $this->requireAuth();
        $svc = $this->getIngestService();

        $id = (int) $request->getParameter('id');
        $this->session = $svc->getSession($id);
        if (!$this->session) {
            $this->forward404();
        }
        $this->requireSessionOwner($this->session);

        $pendingKey = 'ingest_xlsx_pending_' . $id;

        if ($request->isMethod('post')) {
            if (!empty($this->session)) {
                $this->refuseIfCommitted($this->session);
            }
            // Second step of an Excel upload with several worksheets: the
            // workbook is already on disk, the user has now picked a sheet.
            $formAction = $request->getParameter('form_action');
            if ('xlsx_sheet' === $formAction || 'xlsx_cancel' === $formAction) {
                $pending = $this->getUser()->getAttribute($pendingKey);
                $this->getUser()->getAttributeHolder()->remove($pendingKey);
                if (!is_array($pending) || empty($pending['stored_path'])) {
                    $this->redirect(['module' => 'ingest', 'action' => 'upload', 'id' => $id]);
                }
                if ('xlsx_cancel' === $formAction) {
                    @unlink($pending['stored_path']);
                    $this->redirect(['module' => 'ingest', 'action' => 'upload', 'id' => $id]);
                }
                $sheet = (int) $request->getParameter('xlsx_sheet', 0);
                if (!in_array($sheet, array_column($pending['sheets'] ?? [], 'index'), true)) {
                    $sheet = 0;
                }
                unset($pending['sheets']);
                $this->registerSpreadsheet($svc, $id, $pending, $sheet);
                $svc->parseRows($id);
                $svc->updateSessionStatus($id, 'map');
                $this->redirect(['module' => 'ingest', 'action' => 'map', 'id' => $id]);
            }

            $uploadDir = \AhgIngestPlugin\Services\IngestService::workDir((string) $id);

            $file = $request->getFiles('ingest_file');
            $folder = $request->getFiles('ingest_folder');
            $dirPath = $request->getParameter('directory_path');

            $folderNames = (is_array($folder) && isset($folder['name']) && is_array($folder['name']))
                ? array_filter($folder['name'], static function ($n) { return $n !== null && $n !== ''; })
                : [];

            if (!empty($folderNames)) {
                // Browser folder upload (webkitdirectory): land every file in a
                // per-batch subdir and register it as a directory-type source so it
                // flows through the same pipeline as a server directory. Files come
                // from the user's machine (not an arbitrary server path), so this is
                // NOT admin-gated like the server-directory branch below.
                $batchDir = $uploadDir . '/folder_' . uniqid();
                if (!is_dir($batchDir)) {
                    mkdir($batchDir, 0755, true);
                }
                $saved = 0;
                foreach ($folder['name'] as $i => $origName) {
                    if (($folder['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                        continue;
                    }
                    $dest = $batchDir . '/' . basename((string) $origName);
                    if (file_exists($dest)) {
                        $dest = $batchDir . '/' . uniqid() . '_' . basename((string) $origName);
                    }
                    if (move_uploaded_file($folder['tmp_name'][$i], $dest)) {
                        ++$saved;
                    }
                }
                if (0 === $saved) {
                    $this->getUser()->setFlash('error', 'No files could be saved from the selected folder.');

                    return;
                }
                $svc->processUpload($id, [
                    'original_name' => 'Uploaded folder (' . $saved . ' files)',
                    'stored_path' => $batchDir,
                    'file_size' => 0,
                    'mime_type' => 'directory',
                ]);
            } elseif ($file && $file['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                // Only the formats the wizard reads (audit, Dec 2026: any file was kept).
                if (!in_array($ext, ['csv', 'txt', 'tsv', 'zip', 'xml', 'xlsx', 'xls'], true)) {
                    $this->getUser()->setFlash('error', 'Upload a CSV, Excel, ZIP or ONIX XML file.');

                    return;
                }
                // EAD has no importer here: XML is read only when it is ONIX.
                if ('xml' === $ext && false === stripos((string) file_get_contents($file['tmp_name'], false, null, 0, 4096), '<ONIXMessage')) {
                    $this->getUser()->setFlash('error', 'EAD XML is not imported by Data Ingest. Use Import > XML for EAD.');

                    return;
                }
                $storedName = uniqid('ingest_') . '.' . $ext;
                $storedPath = $uploadDir . '/' . $storedName;

                if (move_uploaded_file($file['tmp_name'], $storedPath)) {
                    $info = [
                        'original_name' => $file['name'],
                        'stored_path' => $storedPath,
                        'file_size' => $file['size'],
                        'mime_type' => $file['type'],
                    ];
                    // A fresh upload replaces any workbook still waiting for a sheet choice.
                    $stale = $this->getUser()->getAttribute($pendingKey);
                    if (is_array($stale) && !empty($stale['stored_path'])) {
                        @unlink($stale['stored_path']);
                    }
                    $this->getUser()->getAttributeHolder()->remove($pendingKey);

                    if (\AhgIngestPlugin\Services\XlsxConverter::isSpreadsheet((string) $file['name'])) {
                        $this->registerSpreadsheet($svc, $id, $info, null);
                    } else {
                        $svc->processUpload($id, $info);
                    }
                } else {
                    $this->getUser()->setFlash('error', 'Failed to save uploaded file');
                    return;
                }
            } elseif (!empty($dirPath)) {
                // Server-directory ingest reads an arbitrary server path, so it is
                // restricted to administrators. Session ownership alone is NOT
                // enough: any logged-in user can create their own session, so
                // without this gate a non-admin could ingest /etc, /root, etc.
                // (security audit 2026-06-15 — arbitrary directory read).
                if (!$this->getUser()->isAdministrator()) {
                    $this->getUser()->setFlash('error', 'Server directory ingest requires administrator access.');
                    return;
                }
                // #246: administrator is not the same as "may read any path on
                // the host". Resolve and constrain to the configured roots -
                // realpath() collapses `..`, resolves symlinks, and returns
                // false for anything that does not exist.
                $roots = \AtomExtensions\Services\PathGuard::defaultRoots();
                $dirPath = \AtomExtensions\Services\PathGuard::within((string) $dirPath, $roots);
                if (null === $dirPath || !is_dir($dirPath)) {
                    $this->getUser()->setFlash('error', 'Directory not found, or outside the permitted roots ('
                        . \AtomExtensions\Services\PathGuard::describeRoots($roots)
                        . '). Add another root via file_access_roots in AHG Settings if needed.');

                    return;
                }
                // Server directory path — register as directory type
                $svc->processUpload($id, [
                    'original_name' => basename($dirPath),
                    'stored_path' => $dirPath,
                    'file_size' => 0,
                    'mime_type' => 'directory',
                ]);
            } else {
                $this->getUser()->setFlash('error', 'Please select a file or enter a directory path');
                return;
            }

            // Parse rows from CSV
            $svc->parseRows($id);
            $svc->updateSessionStatus($id, 'map');

            $this->redirect(['module' => 'ingest', 'action' => 'map', 'id' => $id]);
        }

        $this->files = $svc->getFiles($id);
        $this->xlsxPending = $this->getUser()->getAttribute($pendingKey);

        // SharePoint picker — populate tenants + drives if plugin is enabled
        $this->sp_tenants = [];
        $this->sp_drives = [];
        if (file_exists(sfConfig::get('sf_plugins_dir') . '/ahgSharePointPlugin')) {
            try {
                $this->sp_tenants = \Illuminate\Database\Capsule\Manager::table('sharepoint_tenant')
                    ->where('status', '!=', 'disabled')
                    ->orderBy('name')
                    ->get()
                    ->all();
                $this->sp_drives = \Illuminate\Database\Capsule\Manager::table('sharepoint_drive')
                    ->orderBy('site_title')
                    ->get()
                    ->all();
            } catch (\Throwable $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                // Plugin not installed yet — leave empty
            }
        }
    }

    /**
     * Register an uploaded Excel workbook (issue #208). With one worksheet
     * holding data, or with $sheet given, it is converted and registered at
     * once. With several, the workbook is parked in the user session and the
     * upload page asks which sheet to use. An unreadable workbook is removed
     * and reported back on the upload page.
     */
    protected function registerSpreadsheet(\AhgIngestPlugin\Services\IngestService $svc, int $id, array $info, ?int $sheet): void
    {
        try {
            if (null === $sheet) {
                $sheets = \AhgIngestPlugin\Services\XlsxConverter::listSheets($info['stored_path']);
                // A sheet needs a header row plus at least one record.
                $withData = array_values(array_filter($sheets, static function ($s) {
                    return $s['rows'] > 1;
                }));
                $choices = $withData ?: $sheets;
                if (count($choices) > 1) {
                    $this->getUser()->setAttribute('ingest_xlsx_pending_' . $id, $info + ['sheets' => $choices]);
                    $this->redirect(['module' => 'ingest', 'action' => 'upload', 'id' => $id]);
                }
                $sheet = (int) ($choices[0]['index'] ?? 0);
            }
            $svc->processUpload($id, $info + ['sheet' => $sheet]);
        } catch (\sfStopException $e) {
            throw $e;
        } catch (\Throwable $e) {
            @unlink($info['stored_path']);
            $this->getUser()->setFlash('error', 'The spreadsheet could not be read: ' . $e->getMessage());
            $this->redirect(['module' => 'ingest', 'action' => 'upload', 'id' => $id]);
        }
    }

    /**
     * Register a server directory as a watched (hot) folder. New files dropped
     * into it are auto-ingested by `php symfony ingest:watch` (cron) using THIS
     * session's configuration as the template. Reads a server path and creates
     * unattended records, so it is administrator-only (same gate as the
     * server-directory ingest branch in executeUpload).
     */
    public function executeSetWatchFolder(sfWebRequest $request)
    {
        $this->requireAuth();
        $svc = $this->getIngestService();

        $id = (int) $request->getParameter('id');
        $this->session = $svc->getSession($id);
        if (!$this->session) {
            $this->forward404();
        }
        $this->requireSessionOwner($this->session);

        if (!$this->getUser()->isAdministrator()) {
            $this->getUser()->setFlash('error', 'Setting a watched folder requires administrator access.');
            $this->redirect(['module' => 'ingest', 'action' => 'upload', 'id' => $id]);
        }

        // #246: same constraint as the server-directory branch - a watched
        // folder is read repeatedly by the ingest worker, so an unscoped path
        // here is a standing arbitrary read rather than a one-off.
        $roots = \AtomExtensions\Services\PathGuard::defaultRoots();
        $path = \AtomExtensions\Services\PathGuard::within(
            rtrim((string) $request->getParameter('directory_path'), '/'),
            $roots
        );
        if (null === $path || !is_dir($path)) {
            $this->getUser()->setFlash('error', 'Enter a valid server directory inside the permitted roots ('
                . \AtomExtensions\Services\PathGuard::describeRoots($roots)
                . '), then click "Set as watched folder".');
            $this->redirect(['module' => 'ingest', 'action' => 'upload', 'id' => $id]);
        }

        $s = $this->session;
        $config = [
            'entity_type' => $s->entity_type ?? 'description',
            'sector' => $s->sector ?? 'archive',
            'standard' => $s->standard ?? 'isadg',
            'repository_id' => $s->repository_id ?? null,
            'parent_id' => $s->parent_id ?? null,
            'parent_placement' => $s->parent_placement ?? 'top_level',
            'new_parent_title' => $s->new_parent_title ?? null,
            'new_parent_level' => $s->new_parent_level ?? null,
            'output_create_records' => $s->output_create_records ?? 1,
            'output_generate_sip' => $s->output_generate_sip ?? 0,
            'output_generate_aip' => $s->output_generate_aip ?? 0,
            'output_generate_dip' => $s->output_generate_dip ?? 0,
            'output_sip_path' => $s->output_sip_path ?? null,
            'output_aip_path' => $s->output_aip_path ?? null,
            'output_dip_path' => $s->output_dip_path ?? null,
            'derivative_thumbnails' => $s->derivative_thumbnails ?? 1,
            'derivative_reference' => $s->derivative_reference ?? 1,
            'derivative_normalize_format' => $s->derivative_normalize_format ?? null,
            'security_classification_id' => $s->security_classification_id ?? null,
            'process_ner' => $s->process_ner ?? 0,
            'process_ocr' => $s->process_ocr ?? 0,
            'process_virus_scan' => $s->process_virus_scan ?? 1,
            'process_summarize' => $s->process_summarize ?? 0,
            'process_spellcheck' => $s->process_spellcheck ?? 0,
            'process_translate' => $s->process_translate ?? 0,
            'process_translate_lang' => $s->process_translate_lang ?? null,
            'process_format_id' => $s->process_format_id ?? 0,
            'process_face_detect' => $s->process_face_detect ?? 0,
        ];

        $now = date('Y-m-d H:i:s');
        $db = '\Illuminate\Database\Capsule\Manager';
        $existing = $db::table('ingest_watch_folder')->where('watch_path', $path)->first();
        $row = [
            'watch_path' => $path,
            'label' => $s->title ?: basename($path),
            'config' => json_encode($config),
            'user_id' => (int) ($s->user_id ?? 0) ?: null,
            'is_enabled' => 1,
            'updated_at' => $now,
        ];
        if ($existing) {
            $db::table('ingest_watch_folder')->where('id', $existing->id)->update($row);
        } else {
            $row['created_at'] = $now;
            $db::table('ingest_watch_folder')->insert($row);
        }

        $this->getUser()->setFlash('notice', 'Watched folder set: ' . $path . ' — new files dropped here will be auto-ingested once the ingest:watch cron is active.');
        $this->redirect(['module' => 'ingest', 'action' => 'upload', 'id' => $id]);
    }

    // ─── SharePoint browse + import (v2 ingest plan, step D) ────────────

    public function executeBrowseSharePoint(sfWebRequest $request)
    {
        $this->requireAuth();
        // Lists sites, drives and files with the tenant's app credentials.
        if (!$this->getUser()->isAdministrator()) {
            $this->forward('admin', 'secure');
        }
        $this->loadSharePointServices();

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

    public function executeImportFromSharePoint(sfWebRequest $request)
    {
        $this->requireAuth();
        $this->loadSharePointServices();
        $svc = $this->getIngestService();

        $id = (int) $request->getParameter('id');
        $session = $svc->getSession($id);
        if (!$session) {
            $this->forward404();
        }
        $this->requireSessionOwner($session);

        if (!$request->isMethod('post')) {
            $this->redirect(['module' => 'ingest', 'action' => 'upload', 'id' => $id]);
        }

        $tenantId = (int) $request->getParameter('sp_tenant_id');
        $driveGraphId = (string) $request->getParameter('sp_drive_id');
        $driveName = (string) $request->getParameter('sp_drive_name');
        $siteId = (string) $request->getParameter('sp_site_id');
        $itemIds = (array) ($request->getParameter('sp_item_ids') ?: []);

        if ($tenantId <= 0 || $driveGraphId === '' || empty($itemIds)) {
            $this->getUser()->setFlash('error', 'SharePoint import requires tenant, drive, and at least one item.');
            $this->redirect(['module' => 'ingest', 'action' => 'upload', 'id' => $id]);
        }

        // Resolve sharepoint_drive PK; register the drive on the fly if it isn't tracked yet.
        $drivePk = (int) \Illuminate\Database\Capsule\Manager::table('sharepoint_drive')
            ->where('drive_id', $driveGraphId)
            ->value('id');
        if (!$drivePk) {
            $drivePk = (int) \Illuminate\Database\Capsule\Manager::table('sharepoint_drive')->insertGetId([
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
        $uploadDir = \AhgIngestPlugin\Services\IngestService::workDir((string) $id);

        $imported = 0;
        $errors = [];
        foreach ($itemIds as $itemId) {
            try {
                $meta = $browser->getMetadata($tenantId, $driveGraphId, $itemId, true);
                $name = $meta['name'] ?: $itemId;
                $itemDir = $uploadDir . '/' . $itemId;
                if (!is_dir($itemDir)) {
                    mkdir($itemDir, 0775, true);
                }
                $safeName = preg_replace('#[^A-Za-z0-9._ \-]#', '_', $name);
                $destPath = $itemDir . '/' . $safeName;
                $browser->downloadItem($tenantId, $driveGraphId, $itemId, $destPath);

                $checksum = is_file($destPath) ? hash_file('sha256', $destPath) : null;
                $listFields = $meta['_raw']['listItem']['fields'] ?? [];

                \Illuminate\Database\Capsule\Manager::table('ingest_file')->insert([
                    'session_id' => $id,
                    'file_type' => 'sharepoint',
                    'original_name' => $name,
                    'stored_path' => $destPath,
                    'file_size' => $meta['size'] ?? (filesize($destPath) ?: 0),
                    'mime_type' => $meta['mimeType'] ?? null,
                    'status' => 'pending',
                    'source_hash' => $checksum,
                    'sidecar_json' => json_encode([
                        'sp_drive_id' => $drivePk,
                        'sp_drive_graph_id' => $driveGraphId,
                        'sp_item_id' => $itemId,
                        'sp_etag' => $meta['etag'] ?? null,
                        'sp_web_url' => $meta['webUrl'] ?? null,
                        'sp_list_item_fields' => $listFields,
                        'sp_last_modified' => $meta['lastModifiedDateTime'] ?? null,
                        'sp_created' => $meta['createdDateTime'] ?? null,
                    ]),
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
                ++$imported;
            } catch (\Throwable $e) {
                $errors[] = "{$itemId}: " . $e->getMessage();
            }
        }

        // Mark session as sourced from SharePoint manual flow
        $svc->updateSession($id, [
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
            $this->redirect(['module' => 'ingest', 'action' => 'upload', 'id' => $id]);
        }

        $svc->parseRows($id);
        $svc->updateSessionStatus($id, 'map');
        if (!empty($errors)) {
            $this->getUser()->setFlash('notice', sprintf('Imported %d of %d items (%d errors).', $imported, count($itemIds), count($errors)));
        }
        $this->redirect(['module' => 'ingest', 'action' => 'map', 'id' => $id]);
    }

    /**
     * Persist current session's ingest_mapping rows as the default
     * sharepoint_mapping template for the session's source drive.
     * Truncates existing template rows for the drive.
     */
    private function saveSharePointMappingTemplate(int $sessionId, object $session): void
    {
        $meta = $session->source_metadata ? @json_decode((string) $session->source_metadata, true) : [];
        $drivePk = (int) ($meta['sp_drive_pk'] ?? 0);
        if ($drivePk <= 0 && !empty($meta['sp_drive_id'])) {
            $drivePk = (int) \Illuminate\Database\Capsule\Manager::table('sharepoint_drive')
                ->where('drive_id', $meta['sp_drive_id'])
                ->value('id');
        }
        if ($drivePk <= 0) {
            $this->getUser()->setFlash('error', 'Could not resolve SharePoint drive; mapping template NOT saved.');
            return;
        }
        \Illuminate\Database\Capsule\Manager::table('sharepoint_mapping')
            ->where('drive_id', $drivePk)
            ->delete();
        $rows = \Illuminate\Database\Capsule\Manager::table('ingest_mapping')
            ->where('session_id', $sessionId)
            ->where('is_ignored', 0)
            ->get();
        foreach ($rows as $i => $r) {
            \Illuminate\Database\Capsule\Manager::table('sharepoint_mapping')->insert([
                'drive_id' => $drivePk,
                'content_type_id' => null,
                'source_field' => $r->source_column,
                'target_field' => $r->target_field,
                'target_standard' => $session->standard ?? 'isadg',
                'transform' => $r->transform,
                'default_value' => $r->default_value,
                'is_required' => 0,
                'sort_order' => (int) ($r->sort_order ?? $i),
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    private function loadSharePointServices(): void
    {
        $base = sfConfig::get('sf_plugins_dir') . '/ahgSharePointPlugin/lib/Services';
        if (!is_dir($base)) {
            throw new sfException('ahgSharePointPlugin is not installed.');
        }
        require_once $base . '/GraphTokenCache.php';
        require_once $base . '/GraphClientService.php';
        require_once $base . '/SharePointBrowserService.php';
        require_once dirname($base) . '/Repositories/SharePointTenantRepository.php';
        require_once dirname($base) . '/Repositories/SharePointDriveRepository.php';
    }

    // ─── Step 3: Map & Enrich ───────────────────────────────────────────

    public function executeMap(sfWebRequest $request)
    {
        $this->requireAuth();
        $svc = $this->getIngestService();

        $id = (int) $request->getParameter('id');
        $this->session = $svc->getSession($id);
        if (!$this->session) {
            $this->forward404();
        }
        $this->requireSessionOwner($this->session);

        // Detect directory import (no CSV file)
        $this->isDirectoryImport = \Illuminate\Database\Capsule\Manager::table('ingest_file')
            ->where('session_id', $id)
            ->where('file_type', 'directory')
            ->exists();

        if ($this->isDirectoryImport) {
            // Directory import: metadata entry mode
            if ($request->isMethod('post')) {
            if (!empty($this->session)) {
                $this->refuseIfCommitted($this->session);
            }
                $metadata = $request->getParameter('metadata', []);
                $svc->applyMetadataToRows($id, $metadata);
                $svc->updateSessionStatus($id, 'validate');
                $this->redirect(['module' => 'ingest', 'action' => 'validate', 'id' => $id]);
            }

            $isAccession = (($this->session->entity_type ?? 'description') === 'accession');
            if ($isAccession) {
                $this->fieldGroups = \AhgIngestPlugin\Services\IngestService::getMetadataFieldGroups('accession');
                $this->vocabularies = \AhgIngestPlugin\Services\IngestService::getControlledVocabularies('accession');
                $this->requiredFields = \AhgIngestPlugin\Services\IngestService::getAccessionRequiredFields();
            } else {
                $this->fieldGroups = \AhgIngestPlugin\Services\IngestService::getMetadataFieldGroups($this->session->standard);
                $this->vocabularies = \AhgIngestPlugin\Services\IngestService::getControlledVocabularies($this->session->standard);
                $this->requiredFields = \AhgIngestPlugin\Services\IngestService::getRequiredFields($this->session->standard);
            }
            $this->sampleRows = \Illuminate\Database\Capsule\Manager::table('ingest_row')
                ->where('session_id', $id)
                ->orderBy('row_number')
                ->limit(10)
                ->get()
                ->toArray();
            $this->rowCount = \Illuminate\Database\Capsule\Manager::table('ingest_row')
                ->where('session_id', $id)
                ->count();
            return;
        }

        // CSV import: column mapping mode
        $existingMappings = $svc->getMappings($id);
        if (empty($existingMappings)) {
            $svc->autoMapColumns($id, $this->session->standard);
        }

        if ($request->isMethod('post')) {
            $this->refuseIfCommitted($this->session);
            $action = $request->getParameter('form_action', 'save');

            if ($action === 'load_profile') {
                $profileId = (int) $request->getParameter('mapping_profile_id');
                if ($profileId) {
                    $svc->loadMappingProfile($id, $profileId);
                }
                $this->redirect(['module' => 'ingest', 'action' => 'map', 'id' => $id]);
            }

            // Save manual mapping changes
            $targets = $request->getParameter('target_field', []);
            $ignored = $request->getParameter('is_ignored', []);
            $defaults = $request->getParameter('default_value', []);
            $transforms = $request->getParameter('transform', []);

            $mappings = [];
            foreach ($targets as $mapId => $target) {
                $mappings[] = [
                    'id' => (int) $mapId,
                    'target_field' => $target ?: null,
                    'is_ignored' => isset($ignored[$mapId]) ? 1 : 0,
                    'default_value' => $defaults[$mapId] ?? null,
                    'transform' => $transforms[$mapId] ?? null,
                ];
            }
            $svc->saveMappings($id, $mappings);

            // If user opted in, persist this mapping as the default for the SP drive
            // it came from (sharepoint_manual sessions only).
            if ($request->getParameter('save_as_template') && $this->session->source === 'sharepoint_manual') {
                $this->saveSharePointMappingTemplate($id, $this->session);
            }

            // Enrich rows with new mappings
            $svc->enrichRows($id);

            // Extract file metadata
            $svc->extractFileMetadata($id);

            // Match digital objects if ZIP was uploaded
            $doStrategy = $request->getParameter('do_match_strategy', 'filename');
            $svc->matchDigitalObjects($id, $doStrategy);

            $svc->updateSessionStatus($id, 'validate');
            $this->redirect(['module' => 'ingest', 'action' => 'validate', 'id' => $id]);
        }

        $this->mappings = $svc->getMappings($id);
        $isAccession = (($this->session->entity_type ?? 'description') === 'accession');
        $this->targetFields = $isAccession
            ? \AhgIngestPlugin\Services\IngestService::getAccessionTargetFields()
            : \AhgIngestPlugin\Services\IngestService::getTargetFields($this->session->standard);
        $this->savedProfiles = $svc->getSavedMappingProfiles();

        // Get sample data for preview
        $this->sampleRows = \Illuminate\Database\Capsule\Manager::table('ingest_row')
            ->where('session_id', $id)
            ->orderBy('row_number')
            ->limit(5)
            ->get()
            ->toArray();
    }

    // ─── Step 4: Validate ───────────────────────────────────────────────

    public function executeValidate(sfWebRequest $request)
    {
        $this->requireAuth();
        $svc = $this->getIngestService();

        $id = (int) $request->getParameter('id');
        $this->session = $svc->getSession($id);
        if (!$this->session) {
            $this->forward404();
        }
        $this->requireSessionOwner($this->session);

        if ($request->isMethod('post')) {
            if (!empty($this->session)) {
                $this->refuseIfCommitted($this->session);
            }
            $action = $request->getParameter('form_action', 'validate');

            if ($action === 'exclude') {
                $rowNum = (int) $request->getParameter('row_number');
                $svc->excludeRow($id, $rowNum, true);
                $this->redirect(['module' => 'ingest', 'action' => 'validate', 'id' => $id]);
            }

            if ($action === 'include') {
                $rowNum = (int) $request->getParameter('row_number');
                $svc->excludeRow($id, $rowNum, false);
                $this->redirect(['module' => 'ingest', 'action' => 'validate', 'id' => $id]);
            }

            if ($action === 'fix') {
                $rowNum = (int) $request->getParameter('row_number');
                $field = $request->getParameter('field_name');
                $value = $request->getParameter('field_value');
                $svc->fixRow($id, $rowNum, $field, $value);
                $this->redirect(['module' => 'ingest', 'action' => 'validate', 'id' => $id]);
            }

            if ($action === 'proceed') {
                $svc->updateSessionStatus($id, 'preview');
                $this->redirect(['module' => 'ingest', 'action' => 'preview', 'id' => $id]);
            }

            if ($action === 'commit') {
                $svc->updateSessionStatus($id, 'commit');
                $this->redirect(['module' => 'ingest', 'action' => 'commit', 'id' => $id]);
            }
        }

        // Run validation
        $this->stats = $svc->validateSession($id);
        $this->errors = $svc->getValidationErrors($id);
        $this->rowCount = $svc->getRowCount($id);
    }

    // ─── Step 5: Preview ────────────────────────────────────────────────

    public function executePreview(sfWebRequest $request)
    {
        $this->requireAuth();
        $svc = $this->getIngestService();

        $id = (int) $request->getParameter('id');
        $this->session = $svc->getSession($id);
        if (!$this->session) {
            $this->forward404();
        }
        $this->requireSessionOwner($this->session);

        if ($request->isMethod('post')) {
            $action = $request->getParameter('form_action');

            if ($action === 'approve') {
                $svc->updateSessionStatus($id, 'commit');
                $this->redirect(['module' => 'ingest', 'action' => 'commit', 'id' => $id]);
            }

            if ($action === 'back') {
                $svc->updateSessionStatus($id, 'validate');
                $this->redirect(['module' => 'ingest', 'action' => 'validate', 'id' => $id]);
            }
        }

        $this->tree = $svc->buildHierarchyTree($id);
        $this->rowCount = $svc->getRowCount($id);

        $doCount = \Illuminate\Database\Capsule\Manager::table('ingest_row')
            ->where('session_id', $id)
            ->where('is_excluded', 0)
            ->where('digital_object_matched', 1)
            ->count();
        $this->doCount = $doCount;
    }

    // ─── Step 6: Commit ─────────────────────────────────────────────────

    public function executeCommit(sfWebRequest $request)
    {
        $this->requireAuth();
        $svc = $this->getIngestService();
        $commitSvc = $this->getCommitService();

        $id = (int) $request->getParameter('id');
        $this->session = $svc->getSession($id);
        if (!$this->session) {
            $this->forward404();
        }
        $this->requireSessionOwner($this->session);

        // Check if job already exists
        $this->job = $commitSvc->getJobBySession($id);

        if ($request->isMethod('post') && !$this->job) {
            // Start the commit job. startJob() returns the existing job when a second
            // click or tab got there first; only a new job is launched.
            $existing = $commitSvc->getJobBySession($id);
            $jobId = $commitSvc->startJob($id);
            if ($existing || $commitSvc->jobWasExisting) {
                $this->job = $commitSvc->getJobStatus($jobId);

                return;
            }

            // ponytail: launched with nohup only. The queue attempt that stood here
            // called a method this class does not have, so it always failed and fell
            // through to nohup; it was removed rather than switched on untested (audit,
            // Dec 2026). To use the queue, dispatch ingest:commit with the user id from
            // getAttribute('user_id') and keep this as the fallback.
            $dispatched = false;

            if (!$dispatched) {
                // Fallback: legacy nohup launch
                $atomRoot = sfConfig::get('sf_root_dir');
                $logFile = \AhgIngestPlugin\Services\IngestService::workDir() . '/job_' . $jobId . '.log';

                // CliTask: `php symfony` has no ingest tasks on a stock ProjectConfiguration.
                $cli = class_exists('\AtomFramework\Services\CliTask')
                    ? \AtomFramework\Services\CliTask::command($atomRoot)
                    : 'php '.escapeshellarg($atomRoot.'/symfony');
                $cmd = sprintf(
                    'nohup %s ingest:commit --job-id=%d > %s 2>&1 &',
                    $cli,
                    $jobId,
                    escapeshellarg($logFile)
                );
                exec($cmd);
            }

            $this->job = $commitSvc->getJobStatus($jobId);
        }
    }

    // ─── AJAX Endpoints ─────────────────────────────────────────────────

    public function executeSearchParent(sfWebRequest $request)
    {
        $this->requireAuth();

        $query = $request->getParameter('q', '');
        $results = [];

        if (strlen($query) >= 2) {
            $results = \Illuminate\Database\Capsule\Manager::table('information_object')
                ->join('information_object_i18n', 'information_object.id', '=', 'information_object_i18n.id')
                ->join('slug', 'information_object.id', '=', 'slug.object_id')
                ->where('information_object_i18n.title', 'LIKE', '%' . $query . '%')
                ->where('information_object.id', '!=', 1)
                ->select(
                    'information_object.id',
                    'information_object_i18n.title',
                    'slug.slug',
                    'information_object.identifier'
                )
                ->limit(20)
                ->get()
                ->toArray();
        }

        $this->getResponse()->setContentType('application/json');
        echo json_encode($results);

        return sfView::NONE;
    }

    public function executeAutoMap(sfWebRequest $request)
    {
        $this->requireAuth();
        $svc = $this->getIngestService();

        $id = (int) $request->getParameter('session_id');
        $session = $svc->getSession($id);
        if (!$session) {
            echo json_encode(['error' => 'Session not found']);
            return sfView::NONE;
        }
        $this->requireSessionOwner($session);

        $mappings = $svc->autoMapColumns($id, $session->standard);

        $this->getResponse()->setContentType('application/json');
        echo json_encode(['mappings' => $mappings]);

        return sfView::NONE;
    }

    public function executeExtractMetadata(sfWebRequest $request)
    {
        $this->requireAuth();
        $svc = $this->getIngestService();

        $id = (int) $request->getParameter('session_id');
        $session = $svc->getSession($id);
        $this->forward404Unless($session);
        $this->requireSessionOwner($session);
        $svc->extractFileMetadata($id);

        $this->getResponse()->setContentType('application/json');
        echo json_encode(['success' => true]);

        return sfView::NONE;
    }

    public function executeJobStatus(sfWebRequest $request)
    {
        $this->requireAuth();
        $commitSvc = $this->getCommitService();

        $jobId = (int) $request->getParameter('job_id');
        $job = $commitSvc->getJobStatus($jobId);
        if ($job) {
            $owner = $this->getIngestService()->getSession((int) $job->session_id);
            $this->forward404Unless($owner);
            $this->requireSessionOwner($owner);
        }

        // Detect stale/orphaned jobs: running but background process died
        if ($job && $job->status === 'running' && $job->started_at) {
            $elapsed = time() - strtotime($job->started_at);
            $allProcessed = $job->processed_rows >= $job->total_rows;

            // The job touches its log after every row and stage (heartbeat), so a log
            // left untouched for 10 minutes means the process died. Elapsed time alone
            // marked long jobs failed while they ran (audit, Dec 2026).
            $logFile = \AhgIngestPlugin\Services\IngestService::workDir() . '/job_' . $jobId . '.log';
            if (file_exists($logFile)) {
                $processAlive = (time() - filemtime($logFile)) < 600;

                if (!$processAlive) {
                    $finalStatus = $allProcessed ? (0 == $job->error_count ? 'completed' : 'completed_with_errors') : 'failed';
                    \Illuminate\Database\Capsule\Manager::table('ingest_job')
                        ->where('id', $jobId)
                        ->update([
                            'status' => $finalStatus,
                            'completed_at' => date('Y-m-d H:i:s'),
                        ]);
                    $job->status = $finalStatus;
                    $job->completed_at = date('Y-m-d H:i:s');
                }
            }
        }

        $this->getResponse()->setContentType('application/json');
        echo json_encode($job ?: ['error' => 'Job not found']);

        return sfView::NONE;
    }

    public function executePreviewTree(sfWebRequest $request)
    {
        $this->requireAuth();
        $svc = $this->getIngestService();

        $id = (int) $request->getParameter('session_id');
        $session = $svc->getSession($id);
        $this->forward404Unless($session);
        $this->requireSessionOwner($session);
        $tree = $svc->buildHierarchyTree($id);

        $this->getResponse()->setContentType('application/json');
        echo json_encode($tree);

        return sfView::NONE;
    }

    // ─── Management ─────────────────────────────────────────────────────

    public function executeCancel(sfWebRequest $request)
    {
        $this->requireAuth();
        $svc = $this->getIngestService();

        $id = (int) $request->getParameter('id');
        $session = $svc->getSession($id);
        if (!$session) {
            $this->forward404();
        }
        $this->requireSessionOwner($session);

        $svc->updateSessionStatus($id, 'cancelled');
        $this->getUser()->setFlash('notice', 'Ingest session cancelled');
        $this->redirect(['module' => 'ingest', 'action' => 'index']);
    }

    public function executeRollback(sfWebRequest $request)
    {
        $this->requireAuth();
        $commitSvc = $this->getCommitService();
        $svc = $this->getIngestService();

        $id = (int) $request->getParameter('id');
        $session = $svc->getSession($id);
        if (!$session) {
            $this->forward404();
        }
        $this->requireSessionOwner($session);

        $job = $commitSvc->getJobBySession($id);
        if ($job) {
            $count = $commitSvc->rollback($job->id);
            $this->getUser()->setFlash('notice', $commitSvc->rollbackErrors
                ? "Rollback incomplete: {$count} records deleted. Fix the cause below and run Rollback again."
                : "Rollback complete: {$count} records deleted");
            if ($commitSvc->rollbackErrors) {
                $this->getUser()->setFlash('error', 'Some records could not be deleted: '.implode('; ', array_map(
                    fn ($e) => "row {$e['row']}: {$e['error']}", array_slice($commitSvc->rollbackErrors, 0, 5))));
            }
        }

        $this->redirect(['module' => 'ingest', 'action' => 'index']);
    }

    /** Dry-run report (CSV): what a commit would do, without writing anything. */
    public function executeDryRun(sfWebRequest $request)
    {
        $this->requireAuth();
        $svc = $this->getIngestService();
        $session = $svc->getSession((int) $request->getParameter('id'));
        $this->forward404Unless($session);
        $this->requireSessionOwner($session);
        $this->getCommitService(); // loads the commit service class

        $rows = \AhgIngestPlugin\Services\IngestCommitService::dryRun($session);
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF"); // UTF-8 mark, so Excel shows accents
        fputcsv($out, ['order', 'row', 'legacyId', 'parentId', 'title', 'level', 'action', 'record', 'placed under']);
        foreach ($rows as $r) {
            fputcsv($out, \AhgIngestPlugin\Services\IngestService::csvSafe(array_values($r)));
        }
        rewind($out);

        $this->getResponse()->setContentType('text/csv; charset=utf-8');
        $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="ingest-'.$session->id.'-dry-run.csv"');

        return $this->renderText(stream_get_contents($out));
    }

    public function executeDownloadManifest(sfWebRequest $request)
    {
        $this->requireAuth();
        $commitSvc = $this->getCommitService();
        $svc = $this->getIngestService();

        $id = (int) $request->getParameter('id');
        $session = $svc->getSession($id);
        if (!$session) {
            $this->forward404();
        }

        // SECURITY: only the session owner may download its manifest (record data
        // + stored file paths). Cancel/Rollback/Commit/Preview already enforce
        // this; downloadManifest previously did not.
        $this->requireSessionOwner($session);

        $job = $commitSvc->getJobBySession($id);
        if (!$job || !$job->manifest_path || !file_exists($job->manifest_path)) {
            $this->forward404();
        }

        $response = $this->getResponse();
        $response->clearHttpHeaders();
        $response->setContentType('text/csv');
        $response->setHttpHeader('Content-Disposition', 'attachment; filename="ingest_manifest_' . $id . '.csv"');
        $response->setContent(file_get_contents($job->manifest_path));
        $response->send();

        return sfView::NONE;
    }

    public function executeDownloadTemplate(sfWebRequest $request)
    {
        $this->requireAuth();
        $svc = $this->getIngestService();

        $sector = $request->getParameter('sector', 'archive');
        $standard = $request->getParameter('standard', 'isadg');

        $csv = $svc->generateCsvTemplate($sector, $standard);

        $response = $this->getResponse();
        $response->clearHttpHeaders();
        $response->setContentType('text/csv');
        $response->setHttpHeader('Content-Disposition', 'attachment; filename="ingest_template_' . preg_replace('/[^a-z0-9_-]/i', '', (string) $sector) . '.csv"');
        $response->setContent($csv);
        $response->send();

        return sfView::NONE;
    }
}
