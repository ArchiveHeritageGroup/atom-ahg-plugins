<?php

use AtomFramework\Http\Controllers\AhgController;
use Illuminate\Database\Capsule\Manager as DB;

class preservationActions extends AhgController
{
    private PreservationService $service;

    public function boot(): void
    {
        require_once $this->config('sf_plugins_dir') . '/ahgPreservationPlugin/lib/PreservationService.php';
        $this->service = new PreservationService();
    }

    /**
     * Check admin access
     */
    private function checkAdminAccess()
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }
    }

    // =========================================
    // DASHBOARD & UI ACTIONS
    // =========================================

    /**
     * Preservation dashboard.
     *
     * TEMPORARY: the dashboard is skipped and the request goes straight to the
     * package list. Its checksum, fixity and at-risk-format panels read tables
     * that no fixity or format-identification run has populated, so it reports
     * zeros across the board and reads as broken rather than as unexercised. The
     * package list is the part that has something to show.
     *
     * Remove this redirect to bring the dashboard back - the action below is
     * unchanged and still works.
     */
    public function executeIndex($request)
    {
        $this->checkAdminAccess();

        $objectId = (int) $request->getParameter('object_id');

        $this->redirect(array_merge(
            ['module' => 'preservation', 'action' => 'packages'],
            $objectId ? ['object_id' => $objectId] : []
        ));

        return;

        $this->stats = $this->service->getStatistics();
        $this->recentEvents = DB::table('preservation_event')
            ->orderBy('event_datetime', 'desc')
            ->limit(10)
            ->get()
            ->toArray();

        $this->recentFixityChecks = $this->service->getFixityLog(10);

        // Objects at risk (failed fixity or risky formats)
        $this->atRiskObjects = DB::table('preservation_fixity_check as fc')
            ->join('digital_object as do', 'fc.digital_object_id', '=', 'do.id')
            ->leftJoin('information_object as io', 'do.object_id', '=', 'io.id')
            ->leftJoin('information_object_i18n as io_i18n', function ($join) {
                $join->on('io.id', '=', 'io_i18n.id')
                     ->where('io_i18n.culture', '=', 'en');
            })
            ->where('fc.status', 'fail')
            ->where('fc.checked_at', '>=', date('Y-m-d', strtotime('-30 days')))
            ->select('do.id', 'do.name as filename', 'io_i18n.title', 'fc.checked_at', 'fc.error_message')
            ->orderBy('fc.checked_at', 'desc')
            ->limit(10)
            ->get()
            ->toArray();
    }

    /**
     * View preservation details for a single object
     */
    public function executeObject($request)
    {
        $this->checkAdminAccess();

        $id = $request->getParameter('id');

        $this->digitalObject = DB::table('digital_object as do')
            ->leftJoin('information_object as io', 'do.object_id', '=', 'io.id')
            ->leftJoin('information_object_i18n as io_i18n', function ($join) {
                $join->on('io.id', '=', 'io_i18n.id')
                     ->where('io_i18n.culture', '=', 'en');
            })
            ->leftJoin('slug', 'io.id', '=', 'slug.object_id')
            ->where('do.id', $id)
            ->select('do.*', 'io_i18n.title as object_title', 'slug.slug')
            ->first();

        if (!$this->digitalObject) {
            $this->forward404('Digital object not found');
        }

        $this->checksums = $this->service->getChecksums($id);
        $this->events = $this->service->getEvents($id, 20);
        $this->fixityHistory = DB::table('preservation_fixity_check')
            ->where('digital_object_id', $id)
            ->orderBy('checked_at', 'desc')
            ->limit(20)
            ->get()
            ->toArray();

        $this->formatInfo = DB::table('preservation_object_format as pof')
            ->leftJoin('preservation_format as pf', 'pof.format_id', '=', 'pf.id')
            ->where('pof.digital_object_id', $id)
            ->select('pof.*', 'pf.risk_level', 'pf.is_preservation_format', 'pf.preservation_action')
            ->first();
    }

    /**
     * Fixity check log
     */
    public function executeFixityLog($request)
    {
        $this->checkAdminAccess();

        $status = $request->getParameter('status');
        $this->currentStatus = $status;
        $this->checks = $this->service->getFixityLog(100, $status);

        $this->statusCounts = [
            'all' => DB::table('preservation_fixity_check')->count(),
            'pass' => DB::table('preservation_fixity_check')->where('status', 'pass')->count(),
            'fail' => DB::table('preservation_fixity_check')->where('status', 'fail')->count(),
            'error' => DB::table('preservation_fixity_check')->where('status', 'error')->count(),
            'failures' => $this->service->countCurrentFixityFailures(),
        ];
    }

    /**
     * Preservation events log
     */
    public function executeEvents($request)
    {
        $this->checkAdminAccess();

        $eventType = $request->getParameter('type');

        $query = DB::table('preservation_event as pe')
            ->leftJoin('digital_object as do', 'pe.digital_object_id', '=', 'do.id')
            ->leftJoin('information_object as io', 'pe.information_object_id', '=', 'io.id')
            ->leftJoin('information_object_i18n as io_i18n', function ($join) {
                $join->on('io.id', '=', 'io_i18n.id')
                     ->where('io_i18n.culture', '=', 'en');
            })
            ->select('pe.*', 'do.name as filename', 'io_i18n.title as object_title')
            ->orderBy('pe.event_datetime', 'desc')
            ->limit(200);

        if ($eventType) {
            $query->where('pe.event_type', $eventType);
        }

        $this->events = $query->get()->toArray();
        $this->currentType = $eventType;

        $this->eventTypes = DB::table('preservation_event')
            ->select('event_type', DB::raw('COUNT(*) as count'))
            ->groupBy('event_type')
            ->orderBy('count', 'desc')
            ->get()
            ->toArray();
    }

    /**
     * Format registry
     */
    public function executeFormats($request)
    {
        $this->checkAdminAccess();

        $this->formats = DB::table('preservation_format')
            // Most at risk first (a plain sort on the word put Medium before Critical).
            ->orderByRaw("FIELD(risk_level, 'critical', 'high', 'medium', 'low') = 0, FIELD(risk_level, 'critical', 'high', 'medium', 'low')")
            ->orderBy('format_name')
            ->get()
            ->toArray();

        // Get usage counts
        $this->formatCounts = DB::table('preservation_object_format')
            ->select('format_id', DB::raw('COUNT(*) as count'))
            ->groupBy('format_id')
            ->get()
            ->keyBy('format_id')
            ->toArray();
    }

    /**
     * Preservation policies
     */
    public function executePolicies($request)
    {
        $this->checkAdminAccess();

        $this->policies = DB::table('preservation_policy')
            ->orderBy('policy_type')
            ->orderBy('name')
            ->get()
            ->toArray();
    }

    /**
     * Preservation reports
     */
    public function executeReports($request)
    {
        $this->checkAdminAccess();

        $this->stats = $this->service->getStatistics();

        // Objects without checksums
        $this->objectsWithoutChecksums = DB::table('digital_object as do')
            ->leftJoin('preservation_checksum as pc', 'do.id', '=', 'pc.digital_object_id')
            ->whereNull('pc.id')
            ->select('do.id', 'do.name', 'do.byte_size')
            ->limit(50)
            ->get()
            ->toArray();

        // Objects with stale verification
        $this->staleVerification = DB::table('preservation_checksum as pc')
            ->join('digital_object as do', 'pc.digital_object_id', '=', 'do.id')
            ->where('pc.verified_at', '<', date('Y-m-d', strtotime('-30 days')))
            ->select('do.id', 'do.name', 'pc.algorithm', 'pc.verified_at')
            ->limit(50)
            ->get()
            ->toArray();

        // High risk formats
        $this->highRiskObjects = DB::table('preservation_object_format as pof')
            ->join('preservation_format as pf', 'pof.format_id', '=', 'pf.id')
            ->join('digital_object as do', 'pof.digital_object_id', '=', 'do.id')
            ->whereIn('pf.risk_level', ['high', 'critical'])
            ->select('do.id', 'do.name', 'pf.format_name', 'pf.risk_level')
            ->limit(50)
            ->get()
            ->toArray();
    }

    // =========================================
    // API ACTIONS
    // =========================================

    /**
     * API: Generate checksums for a digital object
     */
    public function executeApiGenerateChecksum($request)
    {
        $this->checkAdminAccess();

        $id = $request->getParameter('id');
        $algorithms = $request->getParameter('algorithms', 'sha256');
        $algorithms = is_array($algorithms) ? $algorithms : explode(',', $algorithms);

        try {
            $results = $this->service->generateChecksums($id, $algorithms);

            return $this->renderText(json_encode([
                'success' => true,
                'checksums' => $results,
            ]));
        } catch (\Throwable $e) {
            $this->getResponse()->setStatusCode(500);

            return $this->renderText(json_encode([
                'success' => false,
                'error' => $e->getMessage(),
            ]));
        }
    }

    /**
     * API: Verify fixity for a digital object
     */
    public function executeApiVerifyFixity($request)
    {
        $this->checkAdminAccess();

        $id = $request->getParameter('id');
        $algorithm = $request->getParameter('algorithm');
        $checkedBy = $this->getUser()->getAttribute('user_name', 'user');

        try {
            $results = $this->service->verifyFixity($id, $algorithm, $checkedBy);

            return $this->renderText(json_encode([
                'success' => true,
                'results' => $results,
            ]));
        } catch (\Throwable $e) {
            $this->getResponse()->setStatusCode(500);

            return $this->renderText(json_encode([
                'success' => false,
                'error' => $e->getMessage(),
            ]));
        }
    }

    /**
     * API: Get preservation statistics
     */
    public function executeApiStats($request)
    {
        try {
            $stats = $this->service->getStatistics();

            return $this->renderText(json_encode([
                'success' => true,
                'stats' => $stats,
            ]));
        } catch (\Throwable $e) {
            $this->getResponse()->setStatusCode(500);

            return $this->renderText(json_encode([
                'success' => false,
                'error' => $e->getMessage(),
            ]));
        }
    }

    // =========================================
    // VIRUS SCANNING
    // =========================================

    /**
     * Virus scan dashboard
     */
    public function executeVirusScan($request)
    {
        $this->checkAdminAccess();

        $this->clamAvAvailable = $this->service->isClamAvAvailable();
        $this->clamAvVersion = $this->clamAvAvailable ? $this->service->getClamAvVersion() : null;

        // Get scan statistics
        $this->scanStats = DB::table('preservation_virus_scan')
            ->select('status', DB::raw('COUNT(*) as count'))
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        // Recent scans
        $this->recentScans = DB::table('preservation_virus_scan as pvs')
            ->join('digital_object as do', 'pvs.digital_object_id', '=', 'do.id')
            ->select('pvs.*', 'do.name as filename')
            ->orderBy('pvs.scanned_at', 'desc')
            ->limit(20)
            ->get()
            ->toArray();

        // Objects never scanned
        $this->unscannedObjects = DB::table('digital_object as do')
            ->leftJoin('preservation_virus_scan as pvs', 'do.id', '=', 'pvs.digital_object_id')
            ->where('do.usage_id', 140)
            ->whereNull('pvs.id')
            ->count();
    }

    /**
     * API: Scan single object for virus
     */
    public function executeApiVirusScan($request)
    {
        $this->checkAdminAccess();

        $id = $request->getParameter('id');
        $quarantine = $request->getParameter('quarantine', true);
        $scannedBy = $this->getUser()->getAttribute('user_name', 'user');

        try {
            $result = $this->service->scanForVirus($id, $quarantine, $scannedBy);

            return $this->renderText(json_encode([
                'success' => true,
                'result' => $result,
            ]));
        } catch (\Throwable $e) {
            $this->getResponse()->setStatusCode(500);

            return $this->renderText(json_encode([
                'success' => false,
                'error' => $e->getMessage(),
            ]));
        }
    }

    // =========================================
    // FORMAT CONVERSION
    // =========================================

    /**
     * Format conversion dashboard
     */
    public function executeConversion($request)
    {
        $this->checkAdminAccess();

        $this->tools = $this->service->getConversionTools();

        // Conversion statistics
        $this->conversionStats = DB::table('preservation_format_conversion')
            ->select('status', DB::raw('COUNT(*) as count'))
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        // Recent conversions
        $this->recentConversions = DB::table('preservation_format_conversion as pfc')
            ->join('digital_object as do', 'pfc.digital_object_id', '=', 'do.id')
            ->select('pfc.*', 'do.name as filename')
            ->orderBy('pfc.created_at', 'desc')
            ->limit(20)
            ->get()
            ->toArray();

        // Objects needing conversion
        $this->pendingConversions = DB::table('digital_object as do')
            ->join('preservation_format as pf', 'do.mime_type', '=', 'pf.mime_type')
            ->leftJoin('preservation_format_conversion as pfc', function ($join) {
                $join->on('do.id', '=', 'pfc.digital_object_id')
                    ->where('pfc.status', '=', 'completed');
            })
            ->where('do.usage_id', 140)
            ->whereNotNull('pf.migration_target_id')
            ->whereNull('pfc.id')
            ->count();
    }

    /**
     * API: Convert single object format
     */
    public function executeApiConvert($request)
    {
        $this->checkAdminAccess();

        $id = $request->getParameter('id');
        $targetFormat = $request->getParameter('format');
        $quality = $request->getParameter('quality', 95);
        $createdBy = $this->getUser()->getAttribute('user_name', 'user');

        try {
            $result = $this->service->convertFormat($id, $targetFormat, ['quality' => $quality], $createdBy);

            return $this->renderText(json_encode([
                'success' => true,
                'result' => $result,
            ]));
        } catch (\Throwable $e) {
            $this->getResponse()->setStatusCode(500);

            return $this->renderText(json_encode([
                'success' => false,
                'error' => $e->getMessage(),
            ]));
        }
    }

    // =========================================
    // BACKUP & REPLICATION
    // =========================================

    /**
     * Backup verification dashboard
     */
    public function executeBackup($request)
    {
        $this->checkAdminAccess();

        // Verification statistics
        $this->verificationStats = DB::table('preservation_backup_verification')
            ->select('status', DB::raw('COUNT(*) as count'))
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        // Recent verifications
        $this->recentVerifications = DB::table('preservation_backup_verification')
            ->orderBy('verified_at', 'desc')
            ->limit(20)
            ->get()
            ->toArray();

        // Replication targets
        $this->replicationTargets = DB::table('preservation_replication_target')
            ->get()
            ->toArray();

        // Recent replication logs
        $this->recentReplications = DB::table('preservation_replication_log as prl')
            ->join('preservation_replication_target as prt', 'prl.target_id', '=', 'prt.id')
            ->select('prl.*', 'prt.name as target_name', 'prt.target_type')
            ->orderBy('prl.started_at', 'desc')
            ->limit(20)
            ->get()
            ->toArray();
    }

    /**
     * API: Verify specific backup
     */
    public function executeApiVerifyBackup($request)
    {
        $this->checkAdminAccess();

        // #246: verifyBackup calls file_exists(), filesize() and checksums the
        // target, so an unscoped path is an existence-and-size oracle for any
        // file on the host. Admin-only, but scope it to the permitted roots.
        $roots = \AtomExtensions\Services\PathGuard::defaultRoots();
        $path = \AtomExtensions\Services\PathGuard::within(
            (string) $request->getParameter('path'),
            $roots
        );

        if (null === $path) {
            $this->getResponse()->setStatusCode(400);

            return $this->renderText(json_encode([
                'success' => false,
                'error' => 'Path not found, or outside the permitted roots ('
                    . \AtomExtensions\Services\PathGuard::describeRoots($roots) . ').',
            ]));
        }

        $type = $request->getParameter('type', 'full');
        $checksum = $request->getParameter('checksum');
        $verifiedBy = $this->getUser()->getAttribute('user_name', 'user');

        try {
            $result = $this->service->verifyBackup($path, $type, $checksum, $verifiedBy);

            return $this->renderText(json_encode([
                'success' => true,
                'result' => $result,
            ]));
        } catch (\Throwable $e) {
            $this->getResponse()->setStatusCode(500);

            return $this->renderText(json_encode([
                'success' => false,
                'error' => $e->getMessage(),
            ]));
        }
    }

    /**
     * Extended dashboard with all new features
     */
    public function executeExtended($request)
    {
        $this->checkAdminAccess();

        $this->stats = $this->service->getExtendedStatistics();
        $this->clamAvAvailable = $this->service->isClamAvAvailable();
        $this->tools = $this->service->getConversionTools();
    }

    /**
     * Deleted files (#233): digital objects waiting in the trash, with Restore
     * and Delete now. Administrators only.
     */
    public function executeTrash($request)
    {
        $this->checkAdminAccess();
        if (!$this->getUser()->isAdministrator()) {
            $this->forward404();
        }
        $svc = \AtomExtensions\Services\DigitalObjectTrashService::class;
        $this->enabled = class_exists($svc) && $svc::enabled();
        $this->hasTable = class_exists($svc) && DB::schema()->hasTable($svc::TABLE);
        $this->retention = class_exists($svc) ? $svc::retentionDays() : 0;

        if ($request->isMethod('post') && 'settings' === $request->getParameter('form_action')) {
            $path = rtrim(trim((string) $request->getParameter('trash_path')), '/');
            $days = max(0, min(3650, (int) $request->getParameter('trash_retention_days', 90)));
            $why = '' === $path ? null : $this->trashFolderProblem($path);
            if (!$why && '' !== $path && $days > 0 && !$this->hasTable) {
                $why = 'the trash is not installed on this site (database table ahg_trash is missing). Ask your system administrator to run atom-framework/database/migrations/2026_12_18_trash.sql.';
            }
            if ($why) {
                $this->getUser()->setFlash('error', 'Not saved: '.$why);
            } else {
                \AtomExtensions\Services\AhgSettingsService::set('trash_path', $path, 'integrity');
                \AtomExtensions\Services\AhgSettingsService::set('trash_retention_days', (string) $days, 'integrity');
                $this->getUser()->setFlash('notice', '' === $path || 0 === $days ? 'Saved. The trash is off.' : 'Saved. Deleted files now go to the trash.');
            }
            $this->redirect(['module' => 'preservation', 'action' => 'trash']);
        }
        $this->trashPath = class_exists($svc) ? $svc::root() : '';

        if ($request->isMethod('post') && $this->hasTable) {
            $id = (int) $request->getParameter('trash_id');
            $userId = $this->getUser()->getUserID() ? (int) $this->getUser()->getUserID() : null;
            if ('restore' === $request->getParameter('form_action')) {
                $why = $svc::restore($id, $userId);
                $this->getUser()->setFlash($why ? 'error' : 'notice', $why ? 'Not restored: '.$why : 'Restored.');
            } elseif ('purge' === $request->getParameter('form_action')) {
                $ok = $svc::purge($id, $userId);
                $this->getUser()->setFlash($ok ? 'notice' : 'error', $ok ? 'Deleted for good.' : 'Not in the trash.');
            }
            $this->redirect(['module' => 'preservation', 'action' => 'trash']);
        }

        $this->items = [];
        if ($this->hasTable) {
            $culture = \AtomExtensions\Helpers\CultureHelper::getCulture();
            $this->items = DB::table('ahg_trash as t')
                ->leftJoin('slug as s', 's.object_id', '=', 't.information_object_id')
                ->leftJoin('information_object_i18n as ii', function ($j) use ($culture) {
                    $j->on('ii.id', '=', 't.information_object_id')->where('ii.culture', '=', $culture);
                })
                ->leftJoin('actor_i18n as ai', function ($j) use ($culture) {
                    $j->on('ai.id', '=', 't.information_object_id')->where('ai.culture', '=', $culture);
                })
                ->leftJoin('user as u', 'u.id', '=', 't.deleted_by')
                ->where('t.status', 'trashed')
                ->orderByDesc('t.deleted_at')
                ->limit(500)
                ->select('t.id', 't.name', 't.deleted_at', 't.purge_after', 't.files_json', 's.slug',
                    DB::raw('COALESCE(ii.title, ai.authorized_form_of_name) as record_title'), 'u.username')
                ->get()->all();
        }
    }

    /** Why a folder cannot hold the trash, or null when it can. */
    private function trashFolderProblem(string $path): ?string
    {
        if ('/' !== substr($path, 0, 1) || false !== strpos($path, '..')) {
            return 'give a full path, starting with /';
        }
        // Anything under the site folder can be served to the web (the uploads too).
        $root = rtrim((string) sfConfig::get('sf_root_dir'), '/');
        $real = realpath($path) ?: $path;
        $uploads = realpath((string) sfConfig::get('sf_upload_dir').'/r') ?: '';
        foreach (array_filter([$root, realpath($root) ?: '', $uploads]) as $inside) {
            if ($real === $inside || 0 === strpos($real.'/', $inside.'/')) {
                return 'the folder must be outside the site folder and outside uploads/r, where files can be served to the web';
            }
        }
        if (!is_dir($path) && !@mkdir($path, 0775, true)) {
            return 'the folder does not exist and could not be made (ask your system administrator to create it, owned by the web server user)';
        }
        $probe = $path.'/.write-test-'.getmypid();
        if (false === @file_put_contents($probe, 'x')) {
            return 'the web server cannot write to that folder';
        }
        @unlink($probe);

        return null;
    }

    // =========================================
    // FORMAT IDENTIFICATION (SIEGFRIED/PRONOM)
    // =========================================

    /**
     * Format identification dashboard
     */
    public function executeIdentification($request)
    {
        $this->checkAdminAccess();

        $this->stats = $this->service->getIdentificationStatistics();
        $this->siegfriedAvailable = $this->service->isSiegfriedAvailable();
        $this->siegfriedVersion = $this->service->getSiegfriedVersion();

        // Recent identifications
        $this->recentIdentifications = $this->service->getIdentificationLog(20);

        // Identifications with warnings
        $this->identificationsWithWarnings = DB::table('preservation_object_format as pof')
            ->join('digital_object as do', 'pof.digital_object_id', '=', 'do.id')
            ->whereNotNull('pof.warning')
            ->where('pof.warning', '!=', '')
            ->select('pof.*', 'do.name as object_name')
            ->orderByDesc('pof.identification_date')
            ->limit(10)
            ->get()
            ->toArray();

        // Top 10 formats
        $this->topFormats = DB::table('preservation_object_format')
            ->selectRaw('puid, format_name, COUNT(*) as count')
            ->groupBy('puid', 'format_name')
            ->orderByDesc('count')
            ->limit(10)
            ->get()
            ->toArray();

        // Format registry by risk level
        $this->formatsByRisk = DB::table('preservation_format')
            ->selectRaw('risk_level, COUNT(*) as count')
            ->groupBy('risk_level')
            ->pluck('count', 'risk_level')
            ->toArray();
    }

    /**
     * API: Identify a single object
     */
    public function executeApiIdentify($request)
    {
        $this->checkAdminAccess();

        $this->getResponse()->setContentType('application/json');

        $objectId = (int) $request->getParameter('object_id');
        $reidentify = $request->getParameter('reidentify') === 'true';

        if (!$objectId) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => 'object_id is required',
            ]));
        }

        try {
            if ($reidentify) {
                $result = $this->service->reidentifyFormat($objectId);
            } else {
                $result = $this->service->identifyFormat($objectId);
            }

            return $this->renderText(json_encode($result));
        } catch (\Throwable $e) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => $e->getMessage(),
            ]));
        }
    }

    // =========================================
    // WORKFLOW SCHEDULER UI
    // =========================================

    /**
     * Workflow Scheduler Dashboard
     */
    public function executeScheduler($request)
    {
        $this->checkAdminAccess();

        $this->schedules = $this->service->getWorkflowSchedules();
        $this->stats = $this->service->getSchedulerStatistics();
        $this->recentRuns = $this->service->getWorkflowRuns(null, 20);

        // Add workflow type info to each schedule
        foreach ($this->schedules as &$schedule) {
            $schedule->typeInfo = $this->service->getWorkflowTypeInfo($schedule->workflow_type);
            $schedule->scheduleDescription = $schedule->cron_expression
                ? $this->service->describeCronExpression($schedule->cron_expression)
                : 'Manual only';
        }
    }

    /**
     * View/Edit single schedule
     */
    public function executeScheduleEdit($request)
    {
        $this->checkAdminAccess();

        $id = (int) $request->getParameter('id');

        if ($id) {
            $this->schedule = $this->service->getWorkflowSchedule($id);
            if (!$this->schedule) {
                $this->forward404('Schedule not found');
            }
            $this->runs = $this->service->getWorkflowRuns($id, 10);
        } else {
            $this->schedule = null;
            $this->runs = [];
        }

        $this->workflowTypes = [
            'format_identification' => 'Format Identification (Siegfried/PRONOM)',
            'fixity_check' => 'Fixity Check (Checksums)',
            'virus_scan' => 'Virus Scan (ClamAV)',
            'format_conversion' => 'Format Conversion',
            'backup_verification' => 'Backup Verification',
            'replication' => 'Replication',
        ];

        // Handle form submission
        if ($request->isMethod('post')) {
            $data = [
                'name' => $request->getParameter('name'),
                'description' => $request->getParameter('description'),
                'workflow_type' => $request->getParameter('workflow_type'),
                'is_enabled' => $request->getParameter('is_enabled') ? 1 : 0,
                'schedule_type' => $request->getParameter('schedule_type', 'cron'),
                'cron_expression' => $request->getParameter('cron_expression'),
                'batch_limit' => (int) $request->getParameter('batch_limit', 100),
                'timeout_minutes' => (int) $request->getParameter('timeout_minutes', 60),
                'notify_on_failure' => $request->getParameter('notify_on_failure') ? 1 : 0,
                'notify_email' => $request->getParameter('notify_email'),
            ];

            try {
                if ($id) {
                    $this->service->updateWorkflowSchedule($id, $data);
                    $this->getUser()->setFlash('notice', 'Schedule updated successfully.');
                } else {
                    $data['created_by'] = $this->getUser()->getAttribute('user_name', 'admin');
                    $id = $this->service->createWorkflowSchedule($data);
                    $this->getUser()->setFlash('notice', 'Schedule created successfully.');
                }

                $this->redirect(['module' => 'preservation', 'action' => 'scheduler']);
            } catch (\Throwable $e) {
                if ($e instanceof sfStopException) {
                    throw $e;
                }
                $this->getUser()->setFlash('error', 'Error: '.$e->getMessage());
            }
        }
    }

    /**
     * API: Toggle schedule enabled/disabled
     */
    public function executeApiScheduleToggle($request)
    {
        $this->checkAdminAccess();

        $this->getResponse()->setContentType('application/json');

        $id = (int) $request->getParameter('id');

        if (!$id) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => 'Schedule ID is required',
            ]));
        }

        try {
            $result = $this->service->toggleWorkflowSchedule($id);
            $schedule = $this->service->getWorkflowSchedule($id);

            return $this->renderText(json_encode([
                'success' => $result,
                'is_enabled' => $schedule ? $schedule->is_enabled : null,
                'next_run_at' => $schedule ? $schedule->next_run_at : null,
            ]));
        } catch (\Throwable $e) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => $e->getMessage(),
            ]));
        }
    }

    /**
     * API: Run a schedule manually
     */
    public function executeApiScheduleRun($request)
    {
        $this->checkAdminAccess();

        $this->getResponse()->setContentType('application/json');

        $id = (int) $request->getParameter('id');

        if (!$id) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => 'Schedule ID is required',
            ]));
        }

        try {
            $userName = $this->getUser()->getAttribute('user_name', 'admin');
            $result = $this->service->executeWorkflow($id, 'manual', $userName);

            return $this->renderText(json_encode($result));
        } catch (\Throwable $e) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => $e->getMessage(),
            ]));
        }
    }

    /**
     * API: Delete a schedule
     */
    public function executeApiScheduleDelete($request)
    {
        $this->checkAdminAccess();

        $this->getResponse()->setContentType('application/json');

        $id = (int) $request->getParameter('id');

        if (!$id) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => 'Schedule ID is required',
            ]));
        }

        try {
            $result = $this->service->deleteWorkflowSchedule($id);

            return $this->renderText(json_encode([
                'success' => $result,
            ]));
        } catch (\Throwable $e) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => $e->getMessage(),
            ]));
        }
    }

    /**
     * View workflow run details
     */
    public function executeScheduleRunView($request)
    {
        $this->checkAdminAccess();

        $this->getResponse()->setContentType('application/json');

        $runId = (int) $request->getParameter('id');

        $run = DB::table('preservation_workflow_run as r')
            ->join('preservation_workflow_schedule as s', 'r.schedule_id', '=', 's.id')
            ->where('r.id', $runId)
            ->select('r.*', 's.name as schedule_name', 's.workflow_type')
            ->first();

        if (!$run) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => 'Run not found',
            ]));
        }

        $run->summary = $run->summary ? json_decode($run->summary, true) : null;

        return $this->renderText(json_encode([
            'success' => true,
            'run' => $run,
        ]));
    }

    // =========================================
    // OAIS PACKAGES (SIP/AIP/DIP)
    // =========================================

    /**
     * OAIS Packages Dashboard
     */
    /**
     * View preservation packages for a record by slug.
     * URL: /preservation/:slug (e.g. /preservation/egyptian-boat)
     */
    public function executePackagesBySlug($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $slug = $request->getParameter('slug');
        $objectId = DB::table('slug')->where('slug', $slug)->value('object_id');
        if (!$objectId) { $this->forward404('Record not found'); }

        // Redirect to the packages page with object_id filter
        $this->redirect('/admin/preservation/packages/?object_id=' . $objectId);
    }


    /**
     * A description's id plus every descendant, via the nested set.
     *
     * Falls back to the single id if the bounds cannot be read, so a malformed tree
     * narrows the result rather than losing the page.
     */
    protected function descriptionAndDescendantIds(int $objectId): array
    {
        try {
            $node = DB::table('information_object')
                ->where('id', $objectId)
                ->first(['lft', 'rgt']);

            if (!$node || null === $node->lft || null === $node->rgt) {
                return [$objectId];
            }

            $ids = DB::table('information_object')
                ->where('lft', '>=', $node->lft)
                ->where('rgt', '<=', $node->rgt)
                ->pluck('id')
                ->all();

            return $ids ?: [$objectId];
        } catch (\Throwable $e) {
            return [$objectId];
        }
    }

    public function executePackages($request)
    {
        $this->checkAdminAccess();

        $type = $request->getParameter('type');
        $status = $request->getParameter('status');
        $objectId = (int) $request->getParameter('object_id');

        if ($objectId) {
            // The record and everything beneath it. A description's packages are
            // rarely held only at the top level - a fonds is preserved through its
            // series and items - so filtering on the single id showed an empty list
            // for exactly the records people start from. Descendants come from the
            // nested set bounds rather than a recursive walk.
            $ids = $this->descriptionAndDescendantIds($objectId);

            $query = DB::table('preservation_package')
                ->whereIn('information_object_id', $ids)
                ->orderBy('created_at', 'desc');
            if ($type) { $query->where('package_type', $type); }
            if ($status) { $query->where('status', $status); }
            $this->packages = $query->limit(50)->get()->all();

            // Resolve the AD title
            $culture = \AtomExtensions\Helpers\CultureHelper::getCulture();
            $this->filterObject = DB::table('information_object_i18n')
                ->where('id', $objectId)->where('culture', $culture)->first();
            // Slug for the "Back to record" button.
            $this->filterObjectSlug = DB::table('slug')->where('object_id', $objectId)->value('slug');

            // Count what is on screen, not what is in the database. getStatistics()
            // is site-wide, so a record with no packages of its own still showed
            // 'Total Packages 3' above an empty list and read as a broken page
            // rather than an empty one. The type breakdown needs the same
            // treatment: three cards still reporting site-wide SIP/AIP/DIP totals
            // beside a filtered list of none is the same lie in smaller print.
            $this->filteredCount = count($this->packages);
            $this->filteredTypeCounts = ['sip' => 0, 'aip' => 0, 'dip' => 0];

            foreach ($this->packages as $package) {
                $type = strtolower((string) ($package->package_type ?? ''));

                if (isset($this->filteredTypeCounts[$type])) {
                    ++$this->filteredTypeCounts[$type];
                }
            }
        } else {
            $this->packages = $this->service->getPackages($type, $status, 50);
            $this->filterObject = null;
            $this->filterObjectSlug = null;
            $this->filteredCount = null;
            $this->filteredTypeCounts = null;
        }

        $this->stats = $this->service->getPackageStatistics();
        $this->currentType = $type;
        $this->currentStatus = $status;
        $this->currentObjectId = $objectId;
    }

    /**
     * View/Edit single package
     */
    public function executePackageEdit($request)
    {
        $this->checkAdminAccess();

        $id = (int) $request->getParameter('id');

        if ($id) {
            $this->package = $this->service->getPackage($id);
            if (!$this->package) {
                $this->forward404('Package not found');
            }
            $this->objects = $this->service->getPackageObjects($id);
            $this->events = $this->service->getPackageEvents($id, 20);
        } else {
            $this->package = null;
            $this->objects = [];
            $this->events = [];
        }

        // Existing packages selectable as a parent (exclude self), for the
        // parent/child hierarchy selector on the form.
        $this->allPackages = DB::table('preservation_package')
            ->when($id, function ($q) use ($id) {
                $q->where('id', '!=', $id);
            })
            ->orderBy('name')
            ->select('id', 'name', 'package_type', 'status')
            ->get();

        // Title of the currently-linked collection (archival description), if set,
        // so the lookup field can show it on load.
        // Creating from a record-filtered list carries the record through, so a
        // package built from a description is linked to it without the archivist
        // having to find it again in the lookup. Without this the Create Package
        // button dropped the filter, every package came out unlinked, and the
        // record's own package list stayed empty however many were made from it.
        $this->prefillObjectId = null;
        if (!$id && $prefill = (int) $request->getParameter('object_id')) {
            $this->prefillObjectId = $prefill;
        }

        $this->linkedDescription = null;
        if ($this->prefillObjectId) {
            $this->linkedDescription = DB::table('information_object as io')
                ->leftJoin('information_object_i18n as ioi', function ($j) {
                    $j->on('ioi.id', '=', 'io.id')->where('ioi.culture', '=', 'en');
                })
                ->where('io.id', $this->prefillObjectId)
                ->value('ioi.title');
        } elseif ($this->package && $this->package->information_object_id) {
            $this->linkedDescription = DB::table('information_object as io')
                ->leftJoin('information_object_i18n as ioi', function ($j) {
                    $j->on('ioi.id', '=', 'io.id')->where('ioi.culture', '=', 'en');
                })
                ->where('io.id', $this->package->information_object_id)
                ->value('ioi.title');
        }

        // Handle form submission
        if ($request->isMethod('post')) {
            $action = $request->getParameter('form_action');

            try {
                if ('create' === $action) {
                    $data = [
                        'name' => $request->getParameter('name'),
                        'description' => $request->getParameter('description'),
                        'package_type' => $request->getParameter('package_type'),
                        'package_format' => $request->getParameter('package_format', 'bagit'),
                        'manifest_algorithm' => $request->getParameter('manifest_algorithm', 'sha256'),
                        'originator' => $request->getParameter('originator'),
                        'submission_agreement' => $request->getParameter('submission_agreement'),
                        'retention_period' => $request->getParameter('retention_period'),
                        'parent_package_id' => ((int) $request->getParameter('parent_package_id')) ?: null,
                        'information_object_id' => ((int) $request->getParameter('information_object_id')) ?: null,
                        'created_by' => $this->getUser()->getAttribute('user_name', 'admin'),
                        // Someone creating a package against a description means
                        // that description's objects. See createPackage().
                        'populate_from_information_object' => true,
                    ];

                    $newId = $this->service->createPackage($data);
                    $this->getUser()->setFlash('notice', 'Package created successfully.');
                    $this->redirect(['module' => 'preservation', 'action' => 'packageEdit', 'id' => $newId]);
                } elseif ('update' === $action && $id) {
                    $data = [
                        'name' => $request->getParameter('name'),
                        'description' => $request->getParameter('description'),
                        'originator' => $request->getParameter('originator'),
                        'submission_agreement' => $request->getParameter('submission_agreement'),
                        'retention_period' => $request->getParameter('retention_period'),
                        'parent_package_id' => ((int) $request->getParameter('parent_package_id')) ?: null,
                        'information_object_id' => ((int) $request->getParameter('information_object_id')) ?: null,
                    ];

                    $this->service->updatePackage($id, $data);

                    // "Package on save": if the box is ticked and the package has
                    // objects, build + export it now so a download is immediately
                    // available - no separate build/validate/export clicks.
                    $notice = 'Package updated successfully.';
                    if ($request->getParameter('build_on_save') && (int) $this->package->object_count > 0) {
                        $result = $this->service->buildAndExportPackage($id, 'zip');
                        if (!empty($result['success'])) {
                            $notice .= ' Package built and exported - the download is ready.';
                        } else {
                            $this->getUser()->setFlash('error', 'Build & export failed: '.($result['error'] ?? 'unknown error'));
                        }
                    }

                    $this->getUser()->setFlash('notice', $notice);
                    $this->redirect(['module' => 'preservation', 'action' => 'packageEdit', 'id' => $id]);
                }
            } catch (\Throwable $e) {
                // $this->redirect() throws sfStopException to halt the action - it
                // must NOT be treated as an error (that produced a phantom empty
                // "Error:" flash alongside the success notice, and cancelled the
                // redirect). Let control-flow exceptions propagate.
                if ($e instanceof sfStopException) {
                    throw $e;
                }
                $this->getUser()->setFlash('error', 'Error: '.$e->getMessage());
            }
        }
    }

    /**
     * Package detail view
     */
    public function executePackageView($request)
    {
        $this->checkAdminAccess();

        $id = (int) $request->getParameter('id');

        $this->package = $this->service->getPackage($id);
        if (!$this->package) {
            $this->forward404('Package not found');
        }

        $this->objects = $this->service->getPackageObjects($id);
        $this->events = $this->service->getPackageEvents($id, 50);

        // Get parent/child packages
        $this->parentPackage = null;
        $this->childPackages = [];

        if ($this->package->parent_package_id) {
            $this->parentPackage = $this->service->getPackage($this->package->parent_package_id);
        }

        $this->childPackages = DB::table('preservation_package')
            ->where('parent_package_id', $id)
            ->orderBy('created_at', 'desc')
            ->get()
            ->all();
    }

    /**
     * API: Add object to package
     */
    /**
     * API: search master digital objects by description title or file name, for
     * the package "Add Digital Object" lookup. Returns [{id,title,filename,format}].
     */
    public function executeApiSearchObjects($request)
    {
        $this->checkAdminAccess();
        $this->getResponse()->setContentType('application/json');

        $q = trim((string) $request->getParameter('q', ''));
        if (mb_strlen($q) < 2) {
            return $this->renderText(json_encode(['results' => []]));
        }

        $rows = DB::table('digital_object as do')
            ->leftJoin('information_object as io', 'do.object_id', '=', 'io.id')
            ->leftJoin('information_object_i18n as ioi', function ($j) {
                $j->on('ioi.id', '=', 'io.id')->where('ioi.culture', '=', 'en');
            })
            ->leftJoin('preservation_object_format as pof', 'pof.digital_object_id', '=', 'do.id')
            ->leftJoin('preservation_format as pf', 'pf.id', '=', 'pof.format_id')
            ->where('do.usage_id', 140)
            ->where(function ($w) use ($q) {
                $w->where('ioi.title', 'like', '%' . $q . '%')
                  ->orWhere('do.name', 'like', '%' . $q . '%');
            })
            ->groupBy('do.id')
            ->select('do.id', 'ioi.title', 'do.name as filename', DB::raw('COALESCE(pof.format_name, pf.format_name) as format'))
            ->orderBy('ioi.title')
            ->limit(15)
            ->get();

        $results = [];
        foreach ($rows as $r) {
            $results[] = [
                'id' => (int) $r->id,
                'title' => (string) ($r->title ?: '(untitled)'),
                'filename' => (string) $r->filename,
                'format' => (string) ($r->format ?: '-'),
            ];
        }

        return $this->renderText(json_encode(['results' => $results]));
    }

    /**
     * API: search archival descriptions (collections) by title, for the package
     * "Linked Collection" lookup. Returns [{id,title,level,reference}].
     */
    public function executeApiSearchDescriptions($request)
    {
        $this->checkAdminAccess();
        $this->getResponse()->setContentType('application/json');

        $q = trim((string) $request->getParameter('q', ''));
        if (mb_strlen($q) < 2) {
            return $this->renderText(json_encode(['results' => []]));
        }

        $rows = DB::table('information_object as io')
            ->leftJoin('information_object_i18n as ioi', function ($j) {
                $j->on('ioi.id', '=', 'io.id')->where('ioi.culture', '=', 'en');
            })
            ->leftJoin('term_i18n as ti', function ($j) {
                $j->on('ti.id', '=', 'io.level_of_description_id')->where('ti.culture', '=', 'en');
            })
            ->where('io.id', '>', 1) // skip the root object
            ->where(function ($w) use ($q) {
                $w->where('ioi.title', 'like', '%' . $q . '%')
                  ->orWhere('io.identifier', 'like', '%' . $q . '%');
            })
            ->select('io.id', 'ioi.title', 'io.identifier as reference', 'ti.name as level')
            ->orderBy('ioi.title')
            ->limit(15)
            ->get();

        $results = [];
        foreach ($rows as $r) {
            $results[] = [
                'id' => (int) $r->id,
                'title' => (string) ($r->title ?: '(untitled)'),
                'reference' => (string) ($r->reference ?: ''),
                'level' => (string) ($r->level ?: ''),
            ];
        }

        return $this->renderText(json_encode(['results' => $results]));
    }

    /**
     * API: add every master digital object under a linked collection (archival
     * description + descendants) to a draft package in one call.
     */
    public function executeApiPackageAddCollection($request)
    {
        $this->checkAdminAccess();
        $this->getResponse()->setContentType('application/json');

        $packageId = (int) $request->getParameter('package_id');
        $ioId = (int) $request->getParameter('information_object_id');

        if (!$packageId || !$ioId) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => 'package_id and information_object_id are required',
            ]));
        }

        try {
            $result = $this->service->addObjectsFromCollection($packageId, $ioId);

            return $this->renderText(json_encode($result));
        } catch (\Throwable $e) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => $e->getMessage(),
            ]));
        }
    }

    /**
     * API: build (if needed) and export a package in one call, so the caller
     * lands with an immediately downloadable archive.
     */
    public function executeApiPackageBuildExport($request)
    {
        $this->checkAdminAccess();
        $this->getResponse()->setContentType('application/json');

        $packageId = (int) $request->getParameter('package_id');
        $format = $request->getParameter('format', 'zip');

        if (!$packageId) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => 'package_id is required',
            ]));
        }

        try {
            $result = $this->service->buildAndExportPackage($packageId, $format);

            return $this->renderText(json_encode($result));
        } catch (\Throwable $e) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => $e->getMessage(),
            ]));
        }
    }

    public function executeApiPackageAddObject($request)
    {
        $this->checkAdminAccess();

        $this->getResponse()->setContentType('application/json');

        $packageId = (int) $request->getParameter('package_id');
        $objectId = (int) $request->getParameter('object_id');

        if (!$packageId || !$objectId) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => 'package_id and object_id are required',
            ]));
        }

        try {
            $result = $this->service->addObjectToPackage($packageId, $objectId);

            return $this->renderText(json_encode([
                'success' => true,
                'id' => $result,
            ]));
        } catch (\Throwable $e) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => $e->getMessage(),
            ]));
        }
    }

    /**
     * API: Remove object from package
     */
    public function executeApiPackageRemoveObject($request)
    {
        $this->checkAdminAccess();

        $this->getResponse()->setContentType('application/json');

        $packageId = (int) $request->getParameter('package_id');
        $objectId = (int) $request->getParameter('object_id');

        if (!$packageId || !$objectId) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => 'package_id and object_id are required',
            ]));
        }

        try {
            $result = $this->service->removeObjectFromPackage($packageId, $objectId);

            return $this->renderText(json_encode([
                'success' => $result,
            ]));
        } catch (\Throwable $e) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => $e->getMessage(),
            ]));
        }
    }

    /**
     * API: Build package
     */
    public function executeApiPackageBuild($request)
    {
        $this->checkAdminAccess();

        $this->getResponse()->setContentType('application/json');

        $packageId = (int) $request->getParameter('package_id');

        if (!$packageId) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => 'package_id is required',
            ]));
        }

        try {
            $result = $this->service->buildBagItPackage($packageId);

            return $this->renderText(json_encode($result));
        } catch (\Throwable $e) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => $e->getMessage(),
            ]));
        }
    }

    /**
     * API: Validate package
     */
    public function executeApiPackageValidate($request)
    {
        $this->checkAdminAccess();

        $this->getResponse()->setContentType('application/json');

        $packageId = (int) $request->getParameter('package_id');

        if (!$packageId) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => 'package_id is required',
            ]));
        }

        try {
            $result = $this->service->validateBagItPackage($packageId);

            return $this->renderText(json_encode($result));
        } catch (\Throwable $e) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => $e->getMessage(),
            ]));
        }
    }

    /**
     * API: Export package
     */
    public function executeApiPackageExport($request)
    {
        $this->checkAdminAccess();

        $this->getResponse()->setContentType('application/json');

        $packageId = (int) $request->getParameter('package_id');
        $format = $request->getParameter('format', 'zip');

        if (!$packageId) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => 'package_id is required',
            ]));
        }

        try {
            $result = $this->service->exportPackage($packageId, $format);

            return $this->renderText(json_encode($result));
        } catch (\Throwable $e) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => $e->getMessage(),
            ]));
        }
    }

    /**
     * API: Delete package
     */
    public function executeApiPackageDelete($request)
    {
        $this->checkAdminAccess();

        $this->getResponse()->setContentType('application/json');

        $packageId = (int) $request->getParameter('package_id');

        if (!$packageId) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => 'package_id is required',
            ]));
        }

        try {
            $result = $this->service->deletePackage($packageId);

            return $this->renderText(json_encode([
                'success' => $result,
            ]));
        } catch (\Throwable $e) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => $e->getMessage(),
            ]));
        }
    }

    /**
     * API: Convert package (SIP->AIP or AIP->DIP)
     */
    public function executeApiPackageConvert($request)
    {
        $this->checkAdminAccess();

        $this->getResponse()->setContentType('application/json');

        $packageId = (int) $request->getParameter('package_id');
        $targetType = $request->getParameter('target_type');

        if (!$packageId || !$targetType) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => 'package_id and target_type are required',
            ]));
        }

        try {
            $package = $this->service->getPackage($packageId);

            if ('aip' === $targetType && 'sip' === $package->package_type) {
                $newId = $this->service->convertSipToAip($packageId, [
                    'created_by' => $this->getUser()->getAttribute('user_name', 'admin'),
                ]);
            } elseif ('dip' === $targetType && 'aip' === $package->package_type) {
                $newId = $this->service->createDipFromAip($packageId, [
                    'created_by' => $this->getUser()->getAttribute('user_name', 'admin'),
                ]);
            } else {
                return $this->renderText(json_encode([
                    'success' => false,
                    'error' => "Invalid conversion: {$package->package_type} -> {$targetType}",
                ]));
            }

            $newPackage = $this->service->getPackage($newId);

            return $this->renderText(json_encode([
                'success' => true,
                'new_package_id' => $newId,
                'new_package_uuid' => $newPackage->uuid,
            ]));
        } catch (\Throwable $e) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => $e->getMessage(),
            ]));
        }
    }

    /**
     * Download package export file
     */
    public function executePackageDownload($request)
    {
        $this->checkAdminAccess();

        $packageId = (int) $request->getParameter('id');
        $package = $this->service->getPackage($packageId);

        if (!$package) {
            $this->forward404('Package not found');
        }

        // The export archive is written once at export time and may later be
        // cleaned off disk (temp housekeeping, restore, etc.). When that happens
        // the package can still read as "exported", so a bare 404 leaves the user
        // with no idea why the download failed. Explain it and send them back to
        // the package where the Export button lets them regenerate it.
        if (!$package->export_path || !file_exists($package->export_path)) {
            $this->getUser()->setFlash('error', 'The export archive for this package is no longer available on disk. Please re-export the package to download it again.');
            $this->redirect(['module' => 'preservation', 'action' => 'packageView', 'id' => $packageId]);
        }

        // Name the download after the package title/description rather than the
        // internal UUID (e.g. "Annual_Reports_2024_SIP.zip" not "8298c33d-...zip").
        // Keep the archive's real extension; fall back to the UUID if the package
        // has no usable name.
        $ext = pathinfo($package->export_path, PATHINFO_EXTENSION) ?: 'zip';
        $label = trim((string) ($package->name ?: $package->description ?: ''));
        $safe = preg_replace('/[^A-Za-z0-9._-]+/', '_', $label);
        $safe = trim($safe, '_.-');
        if ('' === $safe) {
            $safe = basename($package->export_path, '.'.$ext);
        }
        $filename = $safe.'.'.$ext;

        $this->getResponse()->setHttpHeader('Content-Type', 'application/octet-stream');
        // Provide both an ASCII-safe filename and an RFC 5987 UTF-8 filename* so
        // titles with accents/non-Latin characters download with a readable name.
        $utf8 = rawurlencode($label !== '' ? $label.'.'.$ext : $filename);
        $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="'.$filename.'"; filename*=UTF-8\'\''.$utf8);
        $this->getResponse()->setHttpHeader('Content-Length', filesize($package->export_path));

        $this->getResponse()->sendHttpHeaders();
        readfile($package->export_path);

        return sfView::NONE;
    }
}
