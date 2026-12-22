<?php

use AhgPortableExportPlugin\Services\Release\Deposit\ZenodoDepositDriver;
use AhgPortableExportPlugin\Services\Release\PortableReleaseService;
use AhgPortableExportPlugin\Services\Release\ReleaseException;
use AhgPortableExportPlugin\Services\Release\ReleaseGate;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Versioned, DOI-registered releases of a Portable Export (catalogue#322).
 * Staff workflow under /portable-export/releases, public citation pages under
 * /portable-release/<key>.
 */
class portableReleaseActions extends sfActions
{
    /** @var PortableReleaseService */
    private $releases;

    public function preExecute()
    {
        require_once dirname(__DIR__, 3).'/lib/Services/Release/PortableReleaseService.php';
        $this->releases = PortableReleaseService::boot();
        $v = DB::table('ahg_settings')->where('setting_key', 'portable_export_enabled')->value('setting_value');
        if (null !== $v && '' !== $v && !in_array(strtolower((string) $v), ['1', 'true', 'yes', 'on'], true)) {
            $this->forward404();
        }
        // Every POST here changes state and some register permanent DOIs, so the
        // form token is checked, not only the same-site check the core plugin runs.
        if ($this->getRequest()->isMethod('post') && class_exists('\\AtomFramework\\Services\\CsrfService')
            && !\AtomFramework\Services\CsrfService::validateToken((string) $this->getRequest()->getParameter('_ahg_csrf_token'))) {
            $this->getResponse()->setStatusCode(403);
            $this->getResponse()->setContent('Request refused: the form has expired. Reload the page and try again.');
            $this->getResponse()->send();

            throw new sfStopException();
        }
    }

    // ─── Staff pages (administrators only) ───────────────────────────

    public function executeIndex(sfWebRequest $request)
    {
        if (!$this->getUser()->isAdministrator()) {
            $this->forward('admin', 'secure');
        }
        $this->series = DB::table('portable_release_series as s')
            ->leftJoin('portable_release as r', 'r.series_id', '=', 's.id')
            ->groupBy('s.id', 's.title', 's.concept_doi', 's.scope_type', 's.created_at')
            ->orderByDesc('s.created_at')
            ->select('s.id', 's.title', 's.concept_doi', 's.scope_type', 's.created_at', DB::raw('COUNT(r.id) as versions'), DB::raw('MAX(r.version_number) as newest'))
            ->get()->all();
        $this->exports = $this->releasableExports();
        $this->targets = DB::table('portable_release_target')->orderBy('name')
            ->get(['id', 'name', 'target_type', 'base_url', 'community', 'repository_id', 'is_active'])->all();
        $this->repositories = DB::table('repository as r')->join('actor_i18n as a', 'a.id', '=', 'r.id')
            ->where('a.culture', 'en')->orderBy('a.authorized_form_of_name')->pluck('a.authorized_form_of_name', 'r.id')->all();
        $this->defaultPublisher = (string) DB::table('ahg_doi_config')->whereNull('repository_id')->value('default_publisher');
        $this->flash();
    }

    public function executeSeriesStore(sfWebRequest $request)
    {
        if (!$this->getUser()->isAdministrator()) {
            $this->forward('admin', 'secure');
        }
        $this->forward404Unless($request->isMethod('post'));
        $exportId = (int) $request->getParameter('export_id');
        $license = trim((string) $request->getParameter('license'));
        $data = [
            'title' => $this->text($request, 'title', 500),
            'description' => $this->text($request, 'description', 10000),
            'creator_name' => $this->text($request, 'creator_name', 500),
            'publisher' => $this->text($request, 'publisher', 500),
            'license' => '' === $license ? null : $license,
        ];
        $errors = [];
        if (!in_array($exportId, array_map(function ($e) { return (int) $e->id; }, $this->releasableExports()), true)) {
            $errors[] = 'Choose a completed read-only export built without masters.';
        }
        foreach (['title' => 'A title', 'creator_name' => 'A creator', 'publisher' => 'A publisher'] as $k => $label) {
            if ('' === (string) $data[$k]) {
                $errors[] = $label.' is required.';
            }
        }
        if (null !== $data['license'] && (strlen($data['license']) > 64 || !preg_match('/^[A-Za-z0-9][A-Za-z0-9.+-]*$/', $data['license']))) {
            $errors[] = 'Give the licence as a short identifier, for example CC-BY-4.0.';
        }
        if ($errors) {
            return $this->back('@portable_release_index', 'Release series not created.', $errors);
        }
        $id = $this->releases->createSeries($exportId, $data, $this->userId());
        $this->getUser()->setFlash('notice', $this->context->getI18N()->__('Release series created.'));

        $this->redirect('@portable_release_series?id='.$id);
    }

    public function executeSeries(sfWebRequest $request)
    {
        if (!$this->getUser()->isAdministrator()) {
            $this->forward('admin', 'secure');
        }
        $id = (int) $request->getParameter('id');
        $this->seriesRow = DB::table('portable_release_series')->where('id', $id)->first();
        $this->forward404Unless($this->seriesRow);
        $this->versions = DB::table('portable_release as r')
            ->leftJoin('portable_release_deposit as d', 'd.release_id', '=', 'r.id')
            ->leftJoin('portable_release_target as t', 't.id', '=', 'd.target_id')
            ->leftJoin('portable_release_abandonment as ab', 'ab.release_id', '=', 'r.id')
            ->where('r.series_id', $id)->orderByDesc('r.version_number')
            ->select('r.*', 'd.status as deposit_status', 'd.external_url', 'd.last_error as deposit_error', 't.name as target_name', 'ab.reason as abandon_reason', 'ab.abandoned_at')
            ->get()->all();
        $this->freezes = DB::table('portable_release_freeze_request')->where('series_id', $id)->orderByDesc('id')->limit(5)->get()->all();
        $this->pending = DB::table('portable_release_correction')->where('series_id', $id)->whereNull('release_id')->orderBy('id')->get()->all();
        $this->exports = $this->releasableExports();
        $repo = $this->seriesRow->repository_id;
        $this->targets = DB::table('portable_release_target')->where('is_active', 1)
            ->where(function ($q) use ($repo) { $q->whereNull('repository_id')->orWhere('repository_id', $repo); })
            ->orderBy('name')->get(['id', 'name', 'target_type'])->all();
        $this->flash();
    }

    public function executeFreeze(sfWebRequest $request)
    {
        if (!$this->getUser()->isAdministrator()) {
            $this->forward('admin', 'secure');
        }
        $this->forward404Unless($request->isMethod('post'));
        $id = (int) $request->getParameter('id');
        $this->forward404Unless(DB::table('portable_release_series')->where('id', $id)->exists());
        try {
            $requestId = $this->releases->requestFreeze($id, (int) $request->getParameter('export_id'), $this->userId(), $this->text($request, 'release_notes', 10000) ?: null);
        } catch (ReleaseException $e) {
            return $this->back('@portable_release_series?id='.$id, $e->getMessage(), $e->failures);
        }
        $this->launch('--freeze='.$requestId);

        return $this->back('@portable_release_series?id='.$id, null, [], 'Freeze started. Reload this page for the result; the version stays private until approved.');
    }

    public function executeCorrection(sfWebRequest $request)
    {
        if (!$this->getUser()->isAdministrator()) {
            $this->forward('admin', 'secure');
        }
        $this->forward404Unless($request->isMethod('post'));
        $id = (int) $request->getParameter('id');
        $this->forward404Unless(DB::table('portable_release_series')->where('id', $id)->exists());
        $data = [
            'correction_type' => (string) $request->getParameter('correction_type'),
            'record_ref' => $this->text($request, 'record_ref', 255) ?: null,
            'field_name' => $this->text($request, 'field_name', 255) ?: null,
            'old_value' => $this->text($request, 'old_value', 5000) ?: null,
            'new_value' => $this->text($request, 'new_value', 5000) ?: null,
            'reason' => $this->text($request, 'reason', 5000),
        ];
        if (!isset(PortableReleaseService::CORRECTION_TYPES[$data['correction_type']]) || '' === $data['reason']) {
            return $this->back('@portable_release_series?id='.$id, 'Correction not logged.', ['Choose a type and give a reason.']);
        }
        $this->releases->addCorrection($id, $data, $this->userId());

        return $this->back('@portable_release_series?id='.$id, null, [], 'Correction logged for the next version.');
    }

    public function executeApprove(sfWebRequest $request)
    {
        if (!$this->getUser()->isAdministrator()) {
            $this->forward('admin', 'secure');
        }
        $this->forward404Unless($request->isMethod('post'));
        $release = DB::table('portable_release')->where('id', (int) $request->getParameter('id'))->first();
        $this->forward404Unless($release);
        $back = '@portable_release_series?id='.$release->series_id;
        if (!$request->getParameter('confirm')) {
            return $this->back($back, 'Approval refused.', ['Tick the box to confirm the approval.']);
        }
        try {
            $this->releases->approve((int) $release->id, (int) $request->getParameter('target_id'), $this->userId());
        } catch (ReleaseException $e) {
            return $this->back($back, $e->getMessage(), $e->failures);
        }
        $this->launch('--publish='.(int) $release->id);

        return $this->back($back, null, [], 'Approved. Publishing has started; reload this page for the result.');
    }

    public function executeRetry(sfWebRequest $request)
    {
        if (!$this->getUser()->isAdministrator()) {
            $this->forward('admin', 'secure');
        }
        $this->forward404Unless($request->isMethod('post'));
        $release = DB::table('portable_release')->where('id', (int) $request->getParameter('id'))->first();
        $this->forward404Unless($release);
        $back = '@portable_release_series?id='.$release->series_id;
        if (PortableReleaseService::APPROVED !== $release->status) {
            return $this->back($back, 'Only an approved version that has not finished publishing can be retried.');
        }
        $this->launch('--publish='.(int) $release->id);

        return $this->back($back, null, [], 'Publishing restarted.');
    }

    public function executeAbandon(sfWebRequest $request)
    {
        if (!$this->getUser()->isAdministrator()) {
            $this->forward('admin', 'secure');
        }
        $this->forward404Unless($request->isMethod('post'));
        $release = DB::table('portable_release')->where('id', (int) $request->getParameter('id'))->first();
        $this->forward404Unless($release);
        $back = '@portable_release_series?id='.$release->series_id;
        $reason = $this->text($request, 'reason', 2000);
        if ('' === $reason || !$request->getParameter('confirm_abandon')) {
            return $this->back($back, 'Abandon refused.', ['Give a reason and tick the box.']);
        }
        try {
            $this->releases->abandon((int) $release->id, $reason, $this->userId());
        } catch (ReleaseException $e) {
            return $this->back($back, $e->getMessage(), $e->failures);
        }

        return $this->back($back, null, [], 'Version abandoned. Its number will not be reused and its corrections are pending again.');
    }

    public function executeTargetStore(sfWebRequest $request)
    {
        if (!$this->getUser()->isAdministrator()) {
            $this->forward('admin', 'secure');
        }
        $this->forward404Unless($request->isMethod('post'));
        $type = (string) $request->getParameter('target_type');
        $isZenodo = 'zenodo' === $type;
        $name = $this->text($request, 'name', 255);
        $baseUrl = rtrim(trim((string) $request->getParameter('base_url')), '/');
        $token = trim((string) $request->getParameter('api_token'));
        $community = trim((string) $request->getParameter('community'));
        $repo = (int) $request->getParameter('repository_id') ?: null;
        $errors = [];
        if ('' === $name || !isset(PortableReleaseService::TARGET_TYPES[$type])) {
            $errors[] = 'Give a name and a target type.';
        }
        if ($isZenodo && !ZenodoDepositDriver::isAllowedUrl($baseUrl)) {
            $errors[] = 'Use https://zenodo.org or https://sandbox.zenodo.org.';
        }
        if ($isZenodo && ('' === $token || strlen($token) > 500)) {
            $errors[] = 'A Zenodo target needs its API token.';
        }
        if ('' !== $community && !preg_match('/^[a-z0-9_-]{1,100}$/', $community)) {
            $errors[] = 'The community is its short identifier: lower-case letters, digits, - and _.';
        }
        if (null !== $repo && !DB::table('repository')->where('id', $repo)->exists()) {
            $errors[] = 'That repository does not exist.';
        }
        if ($errors) {
            return $this->back('@portable_release_index', 'Deposit target not added.', $errors);
        }
        DB::table('portable_release_target')->insert([
            'name' => $name,
            'target_type' => $type,
            'base_url' => $isZenodo ? $baseUrl : null,
            'api_token' => $isZenodo ? \AtomFramework\Core\Security\EncryptionService::encrypt($token) : null,
            'community' => $isZenodo && '' !== $community ? $community : null,
            'repository_id' => $repo,
            'is_active' => 1,
            'created_by' => $this->userId(),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        return $this->back('@portable_release_index', null, [], 'Deposit target added.');
    }

    public function executeTargetToggle(sfWebRequest $request)
    {
        if (!$this->getUser()->isAdministrator()) {
            $this->forward('admin', 'secure');
        }
        $this->forward404Unless($request->isMethod('post'));
        $target = DB::table('portable_release_target')->where('id', (int) $request->getParameter('id'))->first();
        $this->forward404Unless($target);
        DB::table('portable_release_target')->where('id', $target->id)->update(['is_active' => (int) !$target->is_active, 'updated_at' => date('Y-m-d H:i:s')]);

        return $this->back('@portable_release_index', null, [], 'Deposit target updated.');
    }

    // ─── Public citation pages ───────────────────────────────────────

    /** The concept DOI's landing address: always the newest released version. */
    public function executeConcept(sfWebRequest $request)
    {
        $series = $this->publicSeries($request);
        $newest = DB::table('portable_release')->where('series_id', $series->id)->where('status', PortableReleaseService::RELEASED)->max('version_number');
        $this->forward404Unless($newest);

        $this->redirect('@portable_release_landing?key='.$series->series_key.'&version=v'.(int) $newest);
    }

    public function executeLanding(sfWebRequest $request)
    {
        $this->seriesRow = $this->publicSeries($request);
        $this->release = $this->publicRelease($this->seriesRow, $request);
        // A version stopped after its DOI went public keeps its page, never its files.
        $this->withheld = PortableReleaseService::RELEASED !== $this->release->status || [] !== $this->releases->recheck($this->release);
        // The change list names records, so it is held back with the package.
        $this->changes = $this->withheld ? null : $this->releases->publicChanges($this->release);
        $this->versions = DB::table('portable_release')->where('series_id', $this->seriesRow->id)
            ->where('status', PortableReleaseService::RELEASED)->orderByDesc('version_number')
            ->get(['version_number', 'version_doi', 'released_at'])->all();
        $this->newest = (int) ($this->versions[0]->version_number ?? $this->release->version_number);
        $this->getResponse()->setTitle($this->seriesRow->title.' - v'.$this->release->version_number);
    }

    public function executeFile(sfWebRequest $request)
    {
        $series = $this->publicSeries($request);
        $release = $this->publicRelease($series, $request);
        $file = (string) $request->getParameter('file');
        $map = [
            'package' => ['package.zip', 'portable-'.$series->series_key.'-v'.$release->version_number.'.zip', 'application/zip'],
            'manifest' => ['release-manifest.json', 'release-manifest-v'.$release->version_number.'.json', 'application/json'],
            'changelog' => ['CHANGELOG.md', 'CHANGELOG-v'.$release->version_number.'.md', 'text/markdown; charset=UTF-8'],
        ];
        $this->forward404Unless(isset($map[$file]));
        if (PortableReleaseService::RELEASED !== $release->status || [] !== $this->releases->recheck($release)
            || ('changelog' === $file && !$this->releases->publicChanges($release)['changelog_available'])) {
            return $this->plain(403, 'This version is withheld pending review.');
        }
        [$name, $as, $type] = $map[$file];
        $path = $release->frozen_path.'/'.$name;
        // A size check only: hashing a large package on every public request would
        // be a cheap way to load the server. Full hashes run at approval and publish,
        // and the published SHA-256 lets a reader verify.
        if (!is_file($path) || ('package' === $file && filesize($path) !== (int) $release->package_bytes)) {
            return $this->plain(503, 'This version failed its integrity check.');
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: '.$type);
        header('Content-Length: '.filesize($path));
        header('Content-Disposition: attachment; filename="'.$as.'"');
        header('X-Content-Type-Options: nosniff');
        readfile($path);

        exit;
    }

    // ─── Helpers ─────────────────────────────────────────────────────

    private function publicSeries(sfWebRequest $request): object
    {
        $key = (string) $request->getParameter('key');
        $series = preg_match('/^[0-9a-f]{12}$/', $key) ? DB::table('portable_release_series')->where('series_key', $key)->first() : null;
        $this->forward404Unless($series);

        return $series;
    }

    private function publicRelease(object $series, sfWebRequest $request): object
    {
        $version = (int) ltrim((string) $request->getParameter('version'), 'v');
        $release = DB::table('portable_release')->where('series_id', $series->id)->where('version_number', $version)
            ->where(function ($q) {
                $q->where('status', PortableReleaseService::RELEASED)
                    ->orWhere(function ($s) { $s->where('status', PortableReleaseService::APPROVED)->where('doi_state', 'findable'); });
            })->first();
        $this->forward404Unless($release);

        return $release;
    }

    /** Completed, read-only, no masters: the only exports a release may come from. */
    private function releasableExports(): array
    {
        return ReleaseGate::whereReleasable(DB::table('portable_export'))->orderByDesc('id')->limit(50)
            ->get(['id', 'title', 'scope_type', 'total_descriptions', 'completed_at'])->all();
    }

    /** Detached run of the background half; the cron entry picks up anything this misses. */
    private function launch(string $arg): void
    {
        $root = sfConfig::get('sf_root_dir');
        // bin/atom runs the framework commands; ahg-cli.php (CliTask) runs only Symfony tasks.
        $cli = 'php '.escapeshellarg($root.'/atom-framework/bin/atom');
        $log = PortableReleaseService::storageRoot();
        @mkdir($log, 0775, true);
        exec(sprintf('nohup %s portable:release-run %s >> %s 2>&1 &', $cli, escapeshellarg($arg), escapeshellarg($log.'/release-run.log')));
    }

    private function back(string $route, ?string $error, array $failures = [], ?string $notice = null)
    {
        $i18n = $this->context->getI18N();
        if (null !== $error) {
            $this->getUser()->setFlash('error', $i18n->__($error));
            $this->getUser()->setFlash('release_failures', json_encode(array_slice(array_values($failures), 0, 50)));
        }
        if (null !== $notice) {
            $this->getUser()->setFlash('notice', $i18n->__($notice));
        }

        $this->redirect($route);
    }

    private function flash(): void
    {
        $u = $this->getUser();
        $this->flashNotice = $u->getFlash('notice');
        $this->flashError = $u->getFlash('error');
        $this->flashFailures = (array) json_decode((string) $u->getFlash('release_failures'), true);
    }

    private function text(sfWebRequest $request, string $name, int $max): string
    {
        return mb_substr(trim((string) $request->getParameter($name)), 0, $max);
    }

    private function userId(): int
    {
        return (int) $this->getUser()->getAttribute('user_id');
    }

    private function plain(int $status, string $message)
    {
        $this->getResponse()->setStatusCode($status);
        $this->getResponse()->setContentType('text/plain; charset=UTF-8');

        return $this->renderText($message);
    }
}
