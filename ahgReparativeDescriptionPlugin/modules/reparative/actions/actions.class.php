<?php

use AhgReparative\Services\ReparativeService;
use AtomExtensions\Constants\AclConstants;
use AtomFramework\Http\Controllers\AhgController;
use AtomFramework\Services\CsrfService;

/**
 * Review queue, match review, applying a revision, and the term list.
 *
 * Editors and administrators only (security.yml). Every record action also
 * needs AtoM "update" on that record and the record must be readable to the
 * user under the AHG access rules (draft, classification, embargo). The term
 * list and the AI setting are administrator only.
 */
class reparativeActions extends AhgController
{
    private function start($request): ReparativeService
    {
        $user = $this->getUser();
        if (!$user->isAuthenticated()
            || !($user->hasGroup(AclConstants::ADMINISTRATOR_ID) || $user->hasGroup(AclConstants::EDITOR_ID))) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }
        if ($request->isMethod('post') && !CsrfService::validateToken((string) CsrfService::getTokenFromRequest())) {
            $user->setFlash('error', 'Your session has expired. Please try again.');
            $this->redirect('@reparative_index');
        }
        $this->token = CsrfService::generateToken();
        $this->isAdmin = $user->hasGroup(AclConstants::ADMINISTRATOR_ID);
        require_once dirname(__DIR__, 3).'/lib/TermScanner.php';
        require_once dirname(__DIR__, 3).'/lib/Services/ReparativeService.php';

        return new ReparativeService();
    }

    /** May the current user review (and change) this description? Fails closed. */
    private function mayReview(int $objectId): bool
    {
        try {
            $resource = QubitInformationObject::getById($objectId);

            return null !== $resource
                && QubitAcl::check($resource, 'update')
                && class_exists('\AtomExtensions\Services\RecordAccess')
                && \AtomExtensions\Services\RecordAccess::canReadRecord($objectId);
        } catch (\Throwable $e) {
            error_log('reparative.access_check_failed: '.$e->getMessage());

            return false;
        }
    }

    private function userIdInt(): int
    {
        return (int) $this->getUser()->getAttribute('user_id');
    }

    private function fail(\Throwable $e): void
    {
        if (!$e instanceof \InvalidArgumentException) {
            error_log('reparative: '.$e->getMessage());
        }
        $this->getUser()->setFlash('error', $e instanceof \InvalidArgumentException ? $e->getMessage() : 'That did not work. See the PHP error log.');
    }

    /** The queue: open matches, filtered to records the user may work on. */
    public function executeIndex($request)
    {
        $svc = $this->start($request);
        $statuses = ['open', 'deferred', 'kept', 'dismissed', 'addressed', 'gone'];
        $this->filters = [
            'status' => in_array($request->getParameter('status'), $statuses, true) ? $request->getParameter('status') : 'open',
            'severity' => (string) $request->getParameter('severity', ''),
            'category' => (string) $request->getParameter('category', ''),
        ];
        $this->statuses = $statuses;
        $this->categories = $svc->categories();
        $this->page = max(1, (int) $request->getParameter('page', 1));
        $result = $svc->queue($this->filters, 50, ($this->page - 1) * 50);
        $this->total = $result['total'];

        // Rows for records the user may not open are left out of the page. The
        // total is the queue's; the count of hidden rows is shown with it.
        $allowed = [];
        foreach (array_unique(array_map(static fn ($r) => (int) $r->object_id, $result['rows'])) as $id) {
            $allowed[$id] = $this->mayReview($id);
        }
        $this->rows = array_values(array_filter($result['rows'], static fn ($r) => $allowed[(int) $r->object_id]));
        $this->hidden = count($result['rows']) - count($this->rows);
    }

    /** One match in context, its field's review state and the record's decisions. */
    public function executeReview($request)
    {
        $svc = $this->start($request);
        $match = $svc->match((int) $request->getParameter('id'));
        if (!$match) {
            $this->forward404();
        }
        if (!$this->mayReview((int) $match->object_id)) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }

        if ($request->isMethod('post')) {
            try {
                $svc->decide((int) $match->id, (string) $request->getParameter('decision'), [
                    'reason' => $request->getParameter('reason'),
                    'content_note' => $request->getParameter('content_note'),
                    'note_public' => $request->getParameter('note_public'),
                    'revised_text' => $request->getParameter('revised_text'),
                ], $this->userIdInt());
                $this->getUser()->setFlash('notice', 'Decision recorded.');
            } catch (\Throwable $e) {
                $this->fail($e);
            }
            $this->redirect(['module' => 'reparative', 'action' => 'review', 'id' => $match->id]);
        }

        $this->match = $match;
        $this->resource = QubitInformationObject::getById((int) $match->object_id);
        $this->currentText = (string) $svc->currentText((int) $match->object_id, $match->field, $match->culture);
        $this->fieldReview = $svc->review((int) $match->object_id, $match->field, $match->culture);
        $this->fieldMatches = $svc->fieldMatches((int) $match->object_id, $match->field, $match->culture);
        $this->decisions = $svc->decisions((int) $match->object_id);
        $this->aiOn = $svc->aiEnabled()
            && !(class_exists('\AtomFramework\Services\AI\AiExclusionService') && \AtomFramework\Services\AI\AiExclusionService::isExcluded((int) $match->object_id));
    }

    /**
     * Write the reviewer's revision into the description, on explicit request.
     *
     * Saved through AtoM's own model so the search index and the record's
     * update time follow, the same as an edit in the description form.
     */
    public function executeApply($request)
    {
        $svc = $this->start($request);
        $matchId = (int) $request->getParameter('match_id');
        $match = $svc->match($matchId);
        if (!$match || !$this->mayReview((int) $match->object_id)) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }

        try {
            $svc->applyRevision((int) $match->object_id, $match->field, $match->culture, (string) $request->getParameter('reason'), $this->userIdInt(),
                static function (int $objectId, string $field, string $culture, string $text): void {
                    $resource = QubitInformationObject::getById($objectId);
                    $property = lcfirst(str_replace('_', '', ucwords($field, '_')));
                    $resource->__set($property, $text, ['culture' => $culture]);
                    $resource->save();
                });
            $this->getUser()->setFlash('notice', 'The revision is now in the description. The original text is kept in this review.');
        } catch (\Throwable $e) {
            $this->fail($e);
        }
        $this->redirect(['module' => 'reparative', 'action' => 'review', 'id' => $matchId]);
    }

    /**
     * Ask the model for a suggested revision. Off by default; only through the
     * AHG AI gateway client; never for a record excluded from AI use; the
     * suggestion is logged and shown, never applied.
     */
    public function executeSuggest($request)
    {
        $svc = $this->start($request);
        $match = $svc->match((int) $request->getParameter('id'));
        if (!$match || !$this->mayReview((int) $match->object_id)) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }
        $back = ['module' => 'reparative', 'action' => 'review', 'id' => $match->id];

        if (!$svc->aiEnabled()) {
            $this->getUser()->setFlash('error', 'AI suggestions are switched off.');
            $this->redirect($back);
        }
        if (class_exists('\AtomFramework\Services\AI\AiExclusionService') && \AtomFramework\Services\AI\AiExclusionService::isExcluded((int) $match->object_id)) {
            $this->getUser()->setFlash('error', 'This record is excluded from AI use.');
            $this->redirect($back);
        }

        try {
            $gateway = \AtomFramework\Services\AI\AiGatewayClient::fromSettings();
            if (!$gateway->isConfigured()) {
                throw new \InvalidArgumentException('The AI gateway is not configured.');
            }
            $text = (string) $svc->currentText((int) $match->object_id, $match->field, $match->culture);
            $result = $gateway->generate(
                "Term flagged: {$match->term}\nWhy: {$match->explanation}\nSuggested alternatives: {$match->alternatives}\n\nText:\n".mb_substr(strip_tags($text), 0, 4000),
                'You help archivists review harmful or outdated language in archival descriptions. Propose a revised version of the text that keeps every fact, name and date, keeps quotations and titles exactly as they are, and changes only the flagged wording. Reply with the revised text only.',
                ['temperature' => 0.2, 'max_tokens' => 1200, 'think' => false]
            );
            if (empty($result['success'])) {
                throw new \RuntimeException((string) ($result['error'] ?? 'No answer from the AI gateway'));
            }
            $svc->logSuggestion($match, trim($result['text']), (string) $result['model'], $this->userIdInt());
            $this->getUser()->setFlash('notice', 'Suggestion added to the history below. It has not been applied.');
        } catch (\Throwable $e) {
            $this->fail($e);
        }
        $this->redirect($back);
    }

    /** The term list and the AI setting. Administrators only. */
    public function executeTerms($request)
    {
        $svc = $this->start($request);
        if (!$this->isAdmin) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }

        if ($request->isMethod('post')) {
            try {
                switch ((string) $request->getParameter('do')) {
                    case 'save':
                        $svc->saveTerm($request->getParameterHolder()->getAll(), $this->userIdInt());
                        $this->getUser()->setFlash('notice', 'Term saved. Run the scan to update the queue.');

                        break;

                    case 'toggle':
                        $svc->setTermActive((int) $request->getParameter('id'), (bool) $request->getParameter('active'), $this->userIdInt());
                        $this->getUser()->setFlash('notice', 'Term updated. Run the scan to update the queue.');

                        break;

                    case 'ai':
                        $svc->setAiEnabled((bool) $request->getParameter('ai'), $this->userIdInt());
                        $this->getUser()->setFlash('notice', 'Setting saved.');

                        break;
                }
            } catch (\Throwable $e) {
                $this->fail($e);
            }
            $this->redirect('@reparative_terms');
        }

        $this->terms = $svc->terms();
        $this->edit = $request->getParameter('edit') ? $svc->term((int) $request->getParameter('edit')) : null;
        $this->aiOn = $svc->aiEnabled();
    }
}
