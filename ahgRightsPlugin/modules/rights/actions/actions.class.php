<?php

declare(strict_types=1);

use AtomFramework\Http\Controllers\AhgController;
use Plugins\ahgRightsPlugin\Services\RightsService;

/**
 * Rights module actions
 *
 * @package    ahgRightsPlugin
 * @subpackage actions
 */
class rightsActions extends AhgController
{
    protected RightsService $service;

    public function boot(): void
    {
        if (!class_exists(RightsService::class)) {
            require_once dirname(__DIR__, 3).'/lib/Services/RightsService.php';
        }

        $this->service = RightsService::getInstance();
    }

    /**
     * View rights for an object
     */
    public function executeIndex($request): void
    {
        $this->resource = $this->getRoute()->resource;

        if (!isset($this->resource)) {
            $this->forward404();
        }

        $this->rights = $this->service->getRightsForObject($this->resource->id);
        $this->embargo = $this->service->getEmbargo($this->resource->id);
        $this->tkLabels = $this->service->getTkLabelsForObject($this->resource->id);
        $this->orphanWork = $this->service->getOrphanWork($this->resource->id);
        $this->accessCheck = $this->service->checkAccess(
            $this->resource->id,
            $this->currentUserId()
        );
        $this->canEdit = ($this->getUser()->isAdministrator() || $this->getUser()->hasCredential('editor'));
    }

    /**
     * Add new rights record
     */
    public function executeAdd($request): void
    {
        $this->resource = $this->getRoute()->resource;

        if (!isset($this->resource)) {
            $this->forward404();
        }

        if (!($this->getUser()->isAdministrator() || $this->getUser()->hasCredential('editor'))) {
            $this->forward("admin", "secure");
        }

        $this->formOptions = $this->service->getFormOptions();
        $this->isNew = true;
        $this->right = null;

        if ($request->isMethod('post')) {
            $this->processForm($request);
        }

        $this->setTemplate('edit');
    }

    /**
     * Edit existing rights record
     */
    public function executeEdit($request): void
    {
        $this->resource = $this->getRoute()->resource;
        $rightId = (int) $request->getParameter('id');

        if (!isset($this->resource) || !$rightId) {
            $this->forward404();
        }

        if (!($this->getUser()->isAdministrator() || $this->getUser()->hasCredential('editor'))) {
            $this->forward("admin", "secure");
        }

        $this->right = $this->service->getRightsRecordAsArray($rightId);

        if (!$this->right || (int) $this->right['object_id'] !== (int) $this->resource->id) {
            $this->forward404();
        }

        $this->formOptions = $this->service->getFormOptions();
        $this->isNew = false;

        if ($request->isMethod('post')) {
            $this->processForm($request, $rightId);
        }
    }

    /**
     * Process rights form submission
     */
    protected function processForm(sfWebRequest $request, ?int $rightId = null): void
    {
        // CSRF is enforced framework-wide by AhgController::enforceCsrf() (M12 /
        // CsrfService). The previous inline check here was a no-op - an operator-
        // precedence bug (`!$a === $b`) AND a session `_csrf_token` attribute that
        // was never set - so it never protected anything. Removed in favour of the
        // real framework enforcement rather than a check that gives false assurance.

        $fields = [
            'basis', 'rights_statement_id', 'copyright_status', 'copyright_jurisdiction',
            'copyright_status_date', 'copyright_holder', 'copyright_note',
            'cc_license_id', 'license_identifier', 'license_terms', 'license_note',
            'statute_jurisdiction', 'statute_citation', 'statute_determination_date', 'statute_note',
            'donor_name', 'policy_identifier', 'start_date', 'end_date', 'end_date_open', 'rights_note',
        ];

        $data = ['id' => $rightId, 'object_id' => $this->resource->id];
        foreach ($fields as $f) {
            $data[$f] = $request->getParameter($f);
        }

        $data['granted_rights'] = RightsService::grantsFromForm(
            $request->getParameter('acts', []),
            $request->getParameter('restrictions', []),
            $request->getParameter('restriction_reasons', [])
        );

        try {
            $this->service->saveRightsRecord($data, $this->currentUserId());
            $this->getUser()->setFlash('notice', $this->context->i18n->__('Rights record saved.'));
            $this->redirect([$this->resource, 'module' => 'informationobject']);
        } catch (sfStopException $e) {
            throw $e;
        } catch (Exception $e) {
            $this->getUser()->setFlash('error', $e->getMessage());
        }
    }

    /**
     * Delete rights record
     */
    public function executeDelete($request): void
    {
        $this->resource = $this->getRoute()->resource;
        $rightId = (int) $request->getParameter('id');

        if (!isset($this->resource) || !$rightId) {
            $this->forward404();
        }

        if (!$this->getUser()->isAdministrator()) {
            $this->forward("admin", "secure");
        }

        if ($request->isMethod('post')) {
            $this->service->deleteRightsRecord($rightId);
            $this->getUser()->setFlash('notice', $this->context->i18n->__('Rights record deleted.'));
        }

        $this->redirect([$this->resource, 'module' => 'informationobject']);
    }

    /**
     * Edit embargo
     */
    public function executeEditEmbargo($request): void
    {
        $this->resource = $this->getRoute()->resource;

        if (!isset($this->resource)) {
            $this->forward404();
        }

        if (!($this->getUser()->isAdministrator() || $this->getUser()->hasCredential('editor'))) {
            $this->forward("admin", "secure");
        }

        $embargo = $this->service->getEmbargo($this->resource->id);
        $this->embargo = $embargo ? (array) $embargo : null;

        // No template of its own: the GET screen is rightsAdmin/embargoEdit.
        // The POST save below stays for any form that still posts here.
        $adminTarget = $this->embargo
            ? ['module' => 'rightsAdmin', 'action' => 'embargoEdit', 'id' => $this->embargo['id']]
            : ['module' => 'rightsAdmin', 'action' => 'embargoEdit', 'object_id' => $this->resource->id];

        if ($request->isMethod('post')) {
            // reason_detail / access_note / release_notification_days are the
            // former form names; rights_embargo stores them as reason_note,
            // internal_note and notify_before_days.
            $data = [
                'object_id' => $this->resource->id,
                'embargo_type' => $request->getParameter('embargo_type') ?: 'full',
                'reason' => $request->getParameter('reason'),
                'start_date' => $request->getParameter('start_date') ?: date('Y-m-d'),
                'end_date' => $request->getParameter('end_date') ?: null,
                'auto_release' => $request->getParameter('auto_release') ? 1 : 0,
                'notify_before_days' => (int) $request->getParameter('notify_before_days', $request->getParameter('release_notification_days', 30)),
                'reason_note' => $request->getParameter('reason_note', $request->getParameter('reason_detail')),
                'internal_note' => $request->getParameter('internal_note', $request->getParameter('access_note')),
                'created_by' => $this->currentUserId(),
            ];

            try {
                if ($this->embargo) {
                    $this->service->updateEmbargo((int) $this->embargo['id'], $data, $this->currentUserId());
                } else {
                    $this->service->createEmbargo($data);
                }
                $this->getUser()->setFlash('notice', $this->context->i18n->__('Embargo saved.'));
                $this->redirect([$this->resource, 'module' => 'informationobject']);
            } catch (sfStopException $e) {
                throw $e;
            } catch (Exception $e) {
                $this->getUser()->setFlash('error', $e->getMessage());
            }
        }

        $this->redirectToAdminScreen($adminTarget);
    }

    /**
     * Release embargo
     */
    public function executeReleaseEmbargo($request): void
    {
        $this->resource = $this->getRoute()->resource;
        $embargoId = (int) $request->getParameter('id');

        if (!isset($this->resource) || !$embargoId) {
            $this->forward404();
        }

        if (!($this->getUser()->isAdministrator() || $this->getUser()->hasCredential('editor'))) {
            $this->forward("admin", "secure");
        }

        if ($request->isMethod('post')) {
            $this->service->liftEmbargo($embargoId, null, $this->currentUserId());
            $this->getUser()->setFlash('notice', $this->context->i18n->__('Embargo released.'));
        }

        $this->redirect([$this->resource, 'module' => 'informationobject']);
    }

    /**
     * Manage TK Labels
     */
    public function executeTkLabels($request): void
    {
        $this->resource = $this->getRoute()->resource;

        if (!isset($this->resource)) {
            $this->forward404();
        }

        if (!($this->getUser()->isAdministrator() || $this->getUser()->hasCredential('editor'))) {
            $this->forward("admin", "secure");
        }

        // No template of its own: the GET screen is rightsAdmin/tkLabels.
        // The POST save below stays for any form that still posts here.
        $adminTarget = ['module' => 'rightsAdmin', 'action' => 'tkLabels', 'object_id' => $this->resource->id];

        if ($request->isMethod('post')) {
            $labelId = (int) $request->getParameter('tk_label_id');
            // rights_object_tk_label has one free-text column (custom_text);
            // the former cultural_note field is stored there.
            $data = [
                'community_name' => $request->getParameter('community_name'),
                'community_contact' => $request->getParameter('community_contact'),
                'custom_text' => $request->getParameter('custom_text', $request->getParameter('cultural_note')),
                'created_by' => $this->currentUserId(),
            ];

            try {
                $this->service->assignTkLabel($this->resource->id, $labelId, $data);
                $this->getUser()->setFlash('notice', $this->context->i18n->__('TK Label assigned.'));
                $this->redirect([$this->resource, 'module' => 'informationobject']);
            } catch (sfStopException $e) {
                throw $e;
            } catch (Exception $e) {
                $this->getUser()->setFlash('error', $e->getMessage());
            }
        }

        $this->redirectToAdminScreen($adminTarget);
    }

    /**
     * Orphan work management
     */
    public function executeOrphanWork($request): void
    {
        $this->resource = $this->getRoute()->resource;

        if (!isset($this->resource)) {
            $this->forward404();
        }

        if (!($this->getUser()->isAdministrator() || $this->getUser()->hasCredential('editor'))) {
            $this->forward("admin", "secure");
        }

        $orphanWork = $this->service->getOrphanWork($this->resource->id);
        $this->orphanWork = $orphanWork ? (array) $orphanWork : null;

        // No template of its own: the GET screen is rightsAdmin/orphanWorkEdit.
        // The POST save below stays for any form that still posts here.
        $adminTarget = $this->orphanWork
            ? ['module' => 'rightsAdmin', 'action' => 'orphanWorkEdit', 'id' => $this->orphanWork['id']]
            : ['module' => 'rightsAdmin', 'action' => 'orphanWorkEdit', 'object_id' => $this->resource->id];

        if ($request->isMethod('post')) {
            // jurisdiction / evidence_summary are the former form names of
            // search_jurisdiction / search_summary.
            $data = [
                'object_id' => $this->resource->id,
                'work_type' => $request->getParameter('work_type') ?: 'other',
                'search_started_date' => $request->getParameter('search_started_date') ?: null,
                'search_completed_date' => $request->getParameter('search_completed_date') ?: null,
                'search_jurisdiction' => $request->getParameter('search_jurisdiction', $request->getParameter('jurisdiction')) ?: 'ZA',
                'intended_use' => $request->getParameter('intended_use'),
                'notes' => $request->getParameter('notes'),
                'search_summary' => $request->getParameter('search_summary', $request->getParameter('evidence_summary')),
                'created_by' => $this->currentUserId(),
            ];
            if ($request->getParameter('status')) {
                $data['status'] = $request->getParameter('status');
            }

            try {
                if ($this->orphanWork) {
                    $this->service->updateOrphanWork((int) $this->orphanWork['id'], $data);
                } else {
                    $id = $this->service->createOrphanWork($data);
                    $this->service->updateOrphanWork($id, array_intersect_key($data, array_flip(['status', 'search_completed_date', 'search_summary'])));
                }
                $this->getUser()->setFlash('notice', $this->context->i18n->__('Orphan work record saved.'));
                $this->redirect([$this->resource, 'module' => 'informationobject']);
            } catch (sfStopException $e) {
                throw $e;
            } catch (Exception $e) {
                $this->getUser()->setFlash('error', $e->getMessage());
            }
        }

        $this->redirectToAdminScreen($adminTarget);
    }

    /**
     * API: Check access rights
     */
    public function executeApiCheck($request): sfView
    {
        $objectId = (int) $request->getParameter('id');

        $result = $this->service->checkAccess($objectId, $this->currentUserId());

        $this->getResponse()->setContentType('application/json');
        return $this->renderText(json_encode($result));
    }

    /**
     * API: Get embargo status
     */
    public function executeApiEmbargo($request): sfView
    {
        $objectId = (int) $request->getParameter('id');

        $embargo = $this->service->getEmbargo($objectId);

        $this->getResponse()->setContentType('application/json');
        return $this->renderText(json_encode([
            'embargoed' => $embargo !== null,
            'embargo' => $embargo,
        ]));
    }

    /**
     * Send a GET (or a failed POST) to the rightsAdmin screen that manages
     * this object. rightsAdmin is administrator-only, so an editor goes back
     * to the record with a notice instead of landing on the secure page.
     */
    protected function redirectToAdminScreen(array $target): void
    {
        if ($this->getUser()->isAdministrator()) {
            $this->redirect($target);
        }

        $this->getUser()->setFlash('notice', $this->context->i18n->__('Embargoes, TK labels and orphan works are managed by an administrator under Rights administration.'));
        $this->redirect([$this->resource, 'module' => 'informationobject']);
    }

    protected function currentUserId(): ?int
    {
        $id = $this->getUser()->getAttribute('user_id');

        return $id ? (int) $id : null;
    }
}
