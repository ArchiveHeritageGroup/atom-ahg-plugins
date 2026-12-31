<?php

use AhgNARSSA\Services\DisposalService;
use AtomFramework\Http\Controllers\AhgController;
use AtomFramework\Services\CsrfService;
use Illuminate\Database\Capsule\Manager as DB;

/** NARSSA disposal: due list, manifests, reply, disposal and stubs. Administrators only, except the shared-storage owner's hand-off page. */
class narssaActions extends AhgController
{
    private function start($request, bool $adminOnly = true): DisposalService
    {
        $user = $this->getUser();
        if (!$user->isAuthenticated() || ($adminOnly && !$user->hasGroup(\AtomExtensions\Constants\AclConstants::ADMINISTRATOR_ID))) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }
        // Disposal cannot be undone, so the token is checked here whatever the site's CSRF mode is.
        if ($request->isMethod('post') && !CsrfService::validateToken((string) CsrfService::getTokenFromRequest())) {
            $this->getUser()->setFlash('error', 'Your session has expired. Please try again.');
            $this->redirect($adminOnly ? '@narssa_index' : '@narssa_handoff');
        }
        $this->token = CsrfService::generateToken();
        require_once dirname(__DIR__, 3).'/lib/Services/DisposalService.php';

        return new DisposalService();
    }

    /** Runs a step and returns to $route with the outcome. */
    private function step(callable $fn, string $ok, string $route): void
    {
        try {
            $r = $fn();
            $this->getUser()->setFlash('notice', is_string($r) ? $r : $ok);
        } catch (\Throwable $e) {
            error_log('narssa: '.$e->getMessage());
            $this->getUser()->setFlash('error', $e instanceof \RuntimeException || $e instanceof \InvalidArgumentException ? $e->getMessage() : 'The step failed. See the PHP error log.');
        }
        $this->redirect($route);
    }

    public function executeIndex($request)
    {
        $svc = $this->start($request);
        $this->manifests = $svc->manifests();
        $this->dueCount = count($svc->due());
        $this->shared = $svc->sharedStorage();
        $this->sharedAllowed = $svc->sharedAllowed();
        $this->sharedPaths = implode("\n", $svc->sharedPaths());
        $this->sharedMode = $svc->sharedMode();
        $this->sharedOwner = $svc->sharedOwner();
        $this->users = DB::table('user')->where('active', 1)->whereNotNull('username')->orderBy('username')->get(['id', 'username', 'email'])->all();
        if ($request->isMethod('post')) {
            $this->step(function () use ($request) {
                $mode = DisposalService::mode((string) $request->getParameter('shared_mode'));
                $owner = (int) $request->getParameter('shared_owner');
                if ($owner && !DB::table('user')->where('id', $owner)->where('active', 1)->exists()) {
                    throw new \InvalidArgumentException('Choose an active user as the shared-storage owner');
                }
                if ('handoff' === $mode && !$owner) {
                    throw new \InvalidArgumentException('Choose the shared-storage owner before switching to hand-off');
                }
                \AtomExtensions\Services\AhgSettingsService::set('narssa_shared_storage_mode', $mode, 'narssa');
                \AtomExtensions\Services\AhgSettingsService::set('narssa_shared_storage_owner', (string) $owner, 'narssa');
                \AtomExtensions\Services\AhgSettingsService::set('narssa_shared_storage_confirmed', $request->getParameter('confirmed') ? '1' : '0', 'narssa');
                \AtomExtensions\Services\AhgSettingsService::set('narssa_shared_storage_paths', implode("\n", DisposalService::parsePaths((string) $request->getParameter('shared_paths'))), 'narssa');
                \AtomExtensions\Services\AhgSettingsService::set('narssa_stub_visibility', 'public' === $request->getParameter('visibility') ? 'public' : 'staff', 'narssa');
            }, 'Settings saved', '@narssa_index');
        }
        $this->visibility = \AtomExtensions\Services\AhgSettingsService::get('narssa_stub_visibility', 'staff');
    }

    /** Give a record, and optionally everything below it, a retention schedule. */
    public function executeRetention($request)
    {
        $this->start($request);
        $this->schedules = DB::table('retention_schedule')->where('is_active', 1)->orderBy('code')->get()->all();
        if ($request->isMethod('post')) {
            $this->step(function () use ($request) {
                $slug = basename(trim((string) $request->getParameter('record')));
                $io = DB::table('slug as s')->join('information_object as io', 'io.id', '=', 's.object_id')->where('s.slug', $slug)->where('io.id', '>', 1)->first(['io.id', 'io.lft', 'io.rgt']);
                $s = DB::table('retention_schedule')->where('id', (int) $request->getParameter('schedule_id'))->where('is_active', 1)->first();
                $date = (string) $request->getParameter('trigger_date');
                $t = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
                if (!$io || !$s || !$t || $t->format('Y-m-d') !== $date) {
                    throw new \InvalidArgumentException('Enter an existing record, a schedule and a date');
                }
                $ids = $request->getParameter('children')
                    ? DB::table('information_object')->where('lft', '>=', $io->lft)->where('rgt', '<=', $io->rgt)->pluck('id')->all() : [$io->id];
                $row = ['retention_schedule_id' => $s->id, 'trigger_event_date' => $date, 'assigned_by' => (int) $this->getUser()->getAttribute('user_id'),
                    'calculated_disposal_due' => $t->modify('+'.((int) $s->active_period_years + (int) $s->dormant_period_years).' years')->format('Y-m-d')];
                DB::connection()->transaction(function () use ($ids, $row) {
                    foreach ($ids as $id) {
                        DB::table('retention_assignment')->updateOrInsert(['information_object_id' => $id], $row);
                    }
                });

                return count($ids).' record(s) assigned. Disposal due '.$row['calculated_disposal_due'];
            }, '', '@narssa_retention');
        }
    }

    public function executeDue($request)
    {
        $svc = $this->start($request);
        if ($request->isMethod('post')) {
            $id = 0;
            try {
                $id = $svc->createManifest((string) $request->getParameter('title'), (string) $request->getParameter('type'),
                    (array) $request->getParameter('ids', []), (int) $this->getUser()->getAttribute('user_id'), (bool) $request->getParameter('children'));
            } catch (\Throwable $e) {
                error_log('narssa: '.$e->getMessage());
                $this->getUser()->setFlash('error', $e->getMessage());
                $this->redirect('@narssa_due');
            }
            $this->redirect('@narssa_manifest?id='.$id);
        }
        $this->rows = $svc->due();
    }

    public function executeManifest($request)
    {
        $svc = $this->start($request);
        $id = (int) $request->getParameter('id');
        try {
            $m = $svc->manifest($id);
        } catch (\RuntimeException $e) {
            $this->forward404();
        }
        $back = '@narssa_manifest?id='.$id;
        $uid = (int) $this->getUser()->getAttribute('user_id');
        if ($request->isMethod('post')) {
            switch ($request->getParameter('do')) {
                case 'remove': $this->step(fn () => $svc->removeItem($id, (int) $request->getParameter('item'), $uid), 'Item removed', $back);
                    // no break: step() redirects
                case 'cancel': $this->step(fn () => $svc->cancel($id, $uid), 'Manifest cancelled', $back);
                    // no break
                case 'submit': $this->step(fn () => $svc->submit($id, $uid), 'Manifest locked and marked as submitted', $back);
                    // no break
                case 'reply': $this->step(fn () => $svc->recordReply($id, (string) $request->getParameter('authority_number'),
                    (string) $request->getParameter('authority_date'), (array) $request->getParameter('item', []), $uid, $this->letter($request, $id)), 'NARSSA\'s reply recorded', $back);
                    // no break
                case 'package':
                    $this->step(function () use ($svc, $id, $uid) {
                        set_time_limit(0);
                        $p = $svc->buildPackage($id, $uid);

                        return "Package {$p['reference']} built: {$p['item_count']} item(s), {$p['digital_objects']} file(s), SHA-256 {$p['package_sha256']}. Server path: {$p['package_path']}";
                    }, '', $back);
                    // no break
                case 'withhold': $this->step(fn () => $svc->withhold($id, (int) $request->getParameter('item'), (string) $request->getParameter('reason'), $uid), 'Item withheld: the record is kept', $back);
                    // no break
                case 'dispose':
                    $this->step(function () use ($svc, $id, $m, $request, $uid) {
                        if (trim((string) $request->getParameter('confirm')) !== $m->manifest_number) {
                            throw new \RuntimeException('Type the manifest number to confirm');
                        }
                        set_time_limit(0);
                        $r = $svc->dispose($id, $request->getPostParameters(), $uid);
                        $waiting = $r['awaiting'] ? ", {$r['awaiting']} waiting for the shared-storage owner to confirm" : '';
                        if ($r['failed']) {
                            throw new \RuntimeException("{$r['disposed']} disposed of{$waiting}, {$r['failed']} failed. See the reason next to each item, then run it again.");
                        }

                        return "{$r['disposed']} item(s) disposed of{$waiting}";
                    }, '', $back);
            }
        }
        $this->m = $m;
        $this->items = $svc->items($id);
        $this->blocked = $svc->blocked($m, $uid);
        $this->refusals = 'replied' === $m->status ? $svc->refusals($id) : [];
        $this->handoffMode = 'handoff' === $svc->sharedMode();
        $this->ownerName = (string) DB::table('user')->where('id', $svc->sharedOwner())->value('username');
        $this->visibility = \AtomExtensions\Services\AhgSettingsService::get('narssa_stub_visibility', 'staff');
    }

    /**
     * The shared-storage owner's page: items waiting for them, each file with its
     * real path, SHA-256 and size, and confirm or decline per item. Signed-in users
     * reach it; only the owner named in Settings may confirm or decline.
     */
    public function executeHandoff($request)
    {
        $svc = $this->start($request, false);
        $uid = (int) $this->getUser()->getAttribute('user_id');
        $this->isOwner = DisposalService::mayConfirm($uid, $svc->sharedOwner());
        if (!$this->isOwner) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }
        if ($request->isMethod('post')) {
            $hid = (int) $request->getParameter('handoff');
            if ('confirm' === $request->getParameter('do')) {
                $this->step(fn () => $svc->confirmHandoff($hid, (string) $request->getParameter('digest'), $uid), 'Confirmed. An administrator can now run disposal for this item; the files are checked again first', '@narssa_handoff');
            }
            if ('decline' === $request->getParameter('do')) {
                $this->step(fn () => $svc->declineHandoff($hid, (string) $request->getParameter('reason'), $uid), 'Declined: the item is withheld and the record is kept', '@narssa_handoff');
            }
            $this->redirect('@narssa_handoff');
        }
        $this->mode = $svc->sharedMode();
        $this->rows = [];
        foreach ($svc->handoffs() as $h) {
            $files = $svc->handoffFiles((int) $h->information_object_id);
            $this->rows[] = ['h' => $h, 'files' => $files, 'digest' => DisposalService::digest($files)];
        }
    }

    private function letter($request, int $id): ?array
    {
        $f = $request->getFiles('letter');
        if (empty($f['tmp_name']) || !is_uploaded_file($f['tmp_name'])) {
            return null;
        }
        if ('application/pdf' !== (new \finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name'])) {
            throw new \RuntimeException('The letter must be a PDF');
        }
        $to = DisposalService::privateDir().'/letter-'.$id.'-'.bin2hex(random_bytes(6)).'.pdf';
        if (!move_uploaded_file($f['tmp_name'], $to)) {
            throw new \RuntimeException('The letter could not be saved');
        }

        return ['path' => $to, 'sha256' => hash_file('sha256', $to)];
    }

    public function executeLetter($request)
    {
        $svc = $this->start($request);
        $m = $svc->manifest((int) $request->getParameter('id'));
        if (!$m->letter_path || !is_file($m->letter_path) || 0 !== strpos(realpath($m->letter_path), DisposalService::privateDir().'/')) {
            $this->forward404();
        }

        return $this->download(file_get_contents($m->letter_path), 'application/pdf', $m->manifest_number.'-letter.pdf');
    }

    /** The list for NARSSA (CSV or PDF), the files disposal would delete (CSV), or the disposal certificate (PDF). */
    public function executeExport($request)
    {
        $svc = $this->start($request);
        try {
            $m = $svc->manifest((int) $request->getParameter('id'));
        } catch (\RuntimeException $e) {
            $this->forward404();
        }
        if ('files' === $request->getParameter('format')) {
            return $this->download($this->csv(['No', 'Reference', 'Title', 'File', 'Real path', 'Checksum', 'Bytes', 'On shared storage'], $svc->deletionList((int) $m->id)),
                'text/csv; charset=utf-8', $m->manifest_number.'-files.csv');
        }
        if ('certificate' === $request->getParameter('format')) {
            try {
                $c = $svc->certificate((int) $m->id);
            } catch (\RuntimeException $e) {
                $this->getUser()->setFlash('error', $e->getMessage());
                $this->redirect('@narssa_manifest?id='.(int) $m->id);
            }

            return $this->download($this->pdf($this->certificateHtml($c), 'portrait'), 'application/pdf', $m->manifest_number.'-certificate.pdf');
        }
        $head = ['No', 'Reference', 'Title', 'Dates', 'Schedule', 'Disposal due', 'Files', 'Bytes', 'Decision', 'Reason'];
        $rows = [];
        foreach ($svc->items((int) $m->id) as $n => $i) {
            $rows[] = [$n + 1, $i->reference, $i->title, $i->dates, $i->schedule_code, $i->disposal_due, $i->file_count, $i->file_bytes, 'pending' === $i->decision ? '' : $i->decision, $i->decision_reason];
        }
        if ('pdf' !== $request->getParameter('format')) {
            return $this->download($this->csv($head, $rows), 'text/csv; charset=utf-8', $m->manifest_number.'.csv');
        }
        $h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $html = '<style>body{font-family:DejaVu Sans;font-size:9px}table{width:100%;border-collapse:collapse}td,th{border:1px solid #000;padding:3px}th{background:#10373E;color:#fff}</style>'
            .'<h1>Disposal manifest '.$h($m->manifest_number).'</h1><p>'.$h($m->title).'<br>Type: '.$h($m->action_type).'<br>Status: '.$h($m->status)
            .'<br>Submitted: '.$h($m->submitted_at).'<br>Disposal authority number: '.$h($m->authority_number ?: '____________________').'<br>List SHA-256: '.$h($m->list_sha256).'</p><table><tr>';
        foreach ($head as $c) {
            $html .= '<th>'.$h($c).'</th>';
        }
        foreach ($rows as $r) {
            $html .= '</tr><tr>';
            foreach ($r as $v) {
                $html .= '<td>'.$h($v).'</td>';
            }
        }
        $html .= '</tr></table><p>Approved by (NARSSA): ____________________  Signature: ____________________  Date: ____________</p>';

        return $this->download($this->pdf($html, 'landscape'), 'application/pdf', $m->manifest_number.'.pdf');
    }

    private function csv(array $head, array $rows): string
    {
        $fp = fopen('php://temp', 'r+');
        fputcsv($fp, $head);
        foreach ($rows as $r) {
            // A leading = + - @ would run as a formula in a spreadsheet.
            fputcsv($fp, array_map(fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : $v, $r));
        }
        rewind($fp);

        return stream_get_contents($fp);
    }

    private function pdf(string $html, string $orientation): string
    {
        $pdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false]);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', $orientation);
        $pdf->render();

        return $pdf->output();
    }

    /** Certificate of disposal: authority, method, witness, and each record with its stub hash. */
    private function certificateHtml(array $c): string
    {
        $h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $m = $c['m'];
        $transfer = 'transfer' === $m->action_type;
        $methods = array_unique(array_map(fn ($s) => str_replace('_', ' ', $s->method), $c['stubs']));
        $witnesses = array_unique(array_filter(array_map(fn ($s) => $s->witness, $c['stubs'])));
        $html = '<style>body{font-family:DejaVu Sans;font-size:10px}table{width:100%;border-collapse:collapse}td,th{border:1px solid #000;padding:3px;vertical-align:top}th{background:#10373E;color:#fff;font-weight:bold}h1{font-size:16px}</style>'
            .'<h1>'.($transfer ? 'Certificate of transfer to the National Archives' : 'Certificate of destruction').'</h1>'
            .'<p>'.$h(\sfConfig::get('app_siteTitle', '')).'</p><table>'
            .'<tr><th>Disposal manifest</th><td>'.$h($m->manifest_number.' - '.$m->title).'</td></tr>'
            .'<tr><th>Disposal authority number</th><td>'.$h($m->authority_number).'</td></tr>'
            .'<tr><th>Date of authority</th><td>'.$h($m->authority_date).'</td></tr>'
            .'<tr><th>Submitted</th><td>'.$h($m->submitted_at.' by '.$c['submitted_by']).'</td></tr>'
            .'<tr><th>Reply recorded</th><td>'.$h($m->replied_at.' by '.$c['replied_by']).'</td></tr>'
            .'<tr><th>Method</th><td>'.$h(implode(', ', $methods)).'</td></tr>'
            .'<tr><th>Witness</th><td>'.$h(implode(', ', $witnesses) ?: '-').'</td></tr>'
            .'<tr><th>List SHA-256 (as submitted)</th><td>'.$h($m->list_sha256).'</td></tr>'
            .'<tr><th>NARSSA letter SHA-256</th><td>'.$h($m->letter_sha256 ?: '-').'</td></tr>'
            .'</table><h2>Records '.($transfer ? 'transferred' : 'destroyed').'</h2><table><tr><th>No</th><th>Reference</th><th>Title</th><th>Dates</th><th>Files removed</th><th>Disposed</th><th>By</th><th>Shared storage confirmed by</th><th>Stub SHA-256</th></tr>';
        foreach ($c['stubs'] as $n => $s) {
            $owner = empty($s->handoff_by) ? '-' : $s->handoff_by.' '.$s->handoff_at;
            $html .= '<tr><td>'.($n + 1).'</td><td>'.$h($s->reference).'</td><td>'.$h($s->title).'</td><td>'.$h($s->dates).'</td><td>'
                .count(json_decode((string) $s->files, true) ?: []).'</td><td>'.$h($s->disposed_at).'</td><td>'.$h($s->username).'</td><td>'.$h($owner).'</td><td style="font-size:7px">'.$h($s->record_hash).'</td></tr>';
        }

        return $html.'</table><p>Certificate produced '.$h(date('Y-m-d H:i')).'. The records above were '.($transfer ? 'transferred' : 'destroyed')
            .' under the disposal authority named. Only a stub of each is kept.</p>'
            .'<p>Responsible officer: ____________________  Signature: ____________________  Date: ____________</p>'
            .'<p>Witness: ____________________  Signature: ____________________  Date: ____________</p>';
    }

    private function download(string $body, string $type, string $name)
    {
        $r = $this->getResponse();
        $r->setContentType($type);
        $r->setHttpHeader('Content-Disposition', 'attachment; filename="'.$name.'"');
        $r->setHttpHeader('X-Content-Type-Options', 'nosniff');
        $r->setContent($body);
        $this->setLayout(false);

        return sfView::NONE;
    }

    public function executeStubs($request)
    {
        $this->rows = $this->start($request)->stubs();
    }
}
