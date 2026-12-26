<?php

use AhgAccessionManage\Services\AccessionOfferService;

/**
 * Offers and appraisal-out decisions (#262): browse, record, view, report,
 * accept into an accession, and RiC-O export.
 */
class accessionOfferActions extends sfActions
{
    public function preExecute()
    {
        // The service is new; do not rely on a warm autoload cache.
        require_once dirname(__DIR__, 3).'/lib/Services/AccessionOfferService.php';
        $this->service = new AccessionOfferService();
        if (!$this->service->installed()) {
            $this->forward404('accession_offer table not installed');
        }
    }

    public function executeBrowse(sfWebRequest $request)
    {
        $this->filters = [
            'record_type' => (string) $request->getParameter('record_type', ''),
            'outcome' => (string) $request->getParameter('outcome', ''),
            'reason_code' => (string) $request->getParameter('reason_code', ''),
            'donor' => (string) $request->getParameter('donor', ''),
            'date_from' => (string) $request->getParameter('date_from', ''),
            'date_to' => (string) $request->getParameter('date_to', ''),
            'due_by' => (string) $request->getParameter('due_by', ''),
            'accession_id' => (int) $request->getParameter('accession_id', 0) ?: '',
        ];
        $this->page = max(1, (int) $request->getParameter('page', 1));
        $this->limit = 25;
        $this->result = $this->service->search($this->filters, $this->page, $this->limit);
        $this->canEdit = $this->canEdit();
    }

    public function executeView(sfWebRequest $request)
    {
        $this->offer = $this->service->get((int) $request->getParameter('id'));
        if (!$this->offer) {
            $this->forward404();
        }
        $this->canEdit = $this->canEdit();
    }

    public function executeEdit(sfWebRequest $request)
    {
        $userId = $this->requireEditor();
        $id = (int) $request->getParameter('id', 0);
        $this->offer = $id ? $this->service->get($id) : null;
        if ($id && !$this->offer) {
            $this->forward404();
        }

        $this->errors = [];
        $type = $this->offer->record_type ?? (string) $request->getParameter('record_type', AccessionOfferService::TYPE_OFFER);
        $accessionId = (int) ($this->offer->accession_id ?? $request->getParameter('accession_id', 0));

        if ($request->isMethod('post')) {
            $this->requireToken();
            $fields = ['offeror_name', 'offer_date', 'description', 'extent', 'material_dates', 'outcome',
                'reason_code', 'reason_note', 'referred_to', 'decision_maker', 'decided_at',
                'appraisal_template_id', 'appraisal_criteria', 'retention_schedule_id', ];
            $data = ['record_type' => $type, 'accession_id' => $accessionId];
            foreach ($fields as $f) {
                $v = $request->getPostParameter($f);
                $data[$f] = is_string($v) ? $v : null;
            }

            try {
                $id = $this->service->save($data, $id ?: null, $userId);
                $this->getUser()->setFlash('notice', $this->context->getI18N()->__('Saved.'));
                $this->redirect('@accession_offer_view?id='.$id);
            } catch (InvalidArgumentException $e) {
                $this->errors = json_decode($e->getMessage(), true) ?: ['form' => $e->getMessage()];
                $this->offer = (object) array_merge((array) $this->offer, $data);
            }
        }

        if (!$this->offer) {
            $this->offer = (object) [
                'record_type' => $type,
                'accession_id' => $accessionId ?: null,
                'offer_date' => date('Y-m-d'),
                'outcome' => AccessionOfferService::TYPE_APPRAISAL_OUT === $type ? 'declined' : 'pending',
                'decision_maker' => $this->userName($userId),
            ];
        }
        if (empty($this->offer->decision_maker)) {
            $this->offer->decision_maker = $this->userName($userId);
        }

        $this->accessionIdentifier = $accessionId
            ? \Illuminate\Database\Capsule\Manager::table('accession')->where('id', $accessionId)->value('identifier')
            : null;
        if (AccessionOfferService::TYPE_APPRAISAL_OUT === $type && !$accessionId) {
            $this->forward404('An appraisal-out decision needs an accession');
        }
        $this->donorNames = $this->service->donorNames();
        $this->schedules = $this->service->retentionSchedules();
        $this->templates = $this->service->appraisalTemplates();
    }

    public function executeCreateAccession(sfWebRequest $request)
    {
        $userId = $this->requireEditor();
        if (!$request->isMethod('post')) {
            $this->forward404();
        }
        $this->requireToken();

        $id = (int) $request->getParameter('id');

        try {
            $accessionId = $this->service->createAccession($id, $userId, $this->getUser()->getCulture());
        } catch (InvalidArgumentException $e) {
            $this->getUser()->setFlash('error', $e->getMessage());
            $this->redirect('@accession_offer_view?id='.$id);
        }

        // The accession was written directly, so put it in the search index
        // here or it would be missing from the accession browse.
        try {
            if (class_exists('QubitAccession') && class_exists('QubitSearch')
                && null !== $accession = QubitAccession::getById($accessionId)) {
                QubitSearch::getInstance()->update($accession);
            }
        } catch (Throwable $e) {
            error_log('ahgAccessionManagePlugin offer: indexing accession '.$accessionId.' failed: '.$e->getMessage());
        }

        $this->getUser()->setFlash('notice', $this->context->getI18N()->__('Accession created from the offer. Complete its identifier and details.'));
        $slug = \Illuminate\Database\Capsule\Manager::table('slug')->where('object_id', $accessionId)->value('slug');
        $this->redirect($slug ? '@accession_edit_override?slug='.$slug : '@accession_offer_view?id='.$id);
    }

    public function executeReport(sfWebRequest $request)
    {
        $this->from = (string) $request->getParameter('date_from', date('Y-01-01'));
        $this->to = (string) $request->getParameter('date_to', date('Y-m-d'));
        $this->type = (string) $request->getParameter('record_type', '');
        $this->rows = $this->service->outcomeReport($this->from, $this->to, $this->type ?: null);

        if ('csv' === $request->getParameter('format')) {
            $out = fopen('php://temp', 'r+');
            fputcsv($out, ['Record type', 'Outcome', 'Reason', 'Count']);
            foreach ($this->rows as $r) {
                fputcsv($out, [
                    $r->record_type,
                    AccessionOfferService::OUTCOMES[$r->outcome] ?? $r->outcome,
                    $r->reason_code ? (AccessionOfferService::REASONS[$r->reason_code] ?? $r->reason_code) : '',
                    $r->total,
                ]);
            }
            rewind($out);
            $this->getResponse()->setContentType('text/csv; charset=utf-8');
            $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="offer-outcomes.csv"');

            return $this->renderText(stream_get_contents($out));
        }
    }

    public function executeRico(sfWebRequest $request)
    {
        $offer = $this->service->get((int) $request->getParameter('id'));
        if (!$offer) {
            $this->forward404();
        }
        $base = $request->getUriPrefix().$request->getRelativeUrlRoot().'/index.php';
        $this->getResponse()->setContentType('application/ld+json; charset=utf-8');

        return $this->renderText(json_encode(
            $this->service->toRico($offer, $base),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ));
    }

    protected function canEdit(): bool
    {
        $user = $this->getUser();

        return $user->isAuthenticated() && ($user->hasCredential('editor') || $user->isAdministrator());
    }

    protected function requireEditor(): int
    {
        if (!$this->canEdit()) {
            $this->forward('admin', 'secure');
        }

        return (int) $this->getUser()->getAttribute('user_id');
    }

    /** The signed-in user's name, as the default decision-maker. */
    protected function userName(int $userId): string
    {
        return (string) \Illuminate\Database\Capsule\Manager::table('user')->where('id', $userId)->value('username');
    }

    protected function requireToken(): void
    {
        $token = class_exists('\AtomFramework\Services\CsrfService')
            ? \AtomFramework\Services\CsrfService::getTokenFromRequest() : null;
        if (null === $token || !\AtomFramework\Services\CsrfService::validateToken($token)) {
            $this->forward('admin', 'secure');
        }
    }
}
