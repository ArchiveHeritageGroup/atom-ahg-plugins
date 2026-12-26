<?php

use AhgMandate\Services\MandateService;
use AtomFramework\Http\Controllers\AhgController;

/**
 * Mandates (#261). Browse, view and the RiC-O export are public: a mandate is
 * public reference information, and every agent and function it lists is a
 * public authority record. Adding, editing, linking and importing are for
 * editors and administrators; deleting for administrators.
 *
 * AhgController::preExecute() enforces the framework CSRF token on every POST.
 */
class mandateActions extends AhgController
{
    private MandateService $service;

    public function boot(): void
    {
        $this->service = new MandateService($this->culture());
    }

    private function canEdit(): bool
    {
        $u = $this->getUser();

        return $u->isAuthenticated() && $u->hasCredential(['editor', 'administrator'], false);
    }

    private function requireEditor(): void
    {
        if (!$this->canEdit()) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }
    }

    private function userIdOrNull(): ?int
    {
        return (int) $this->getUser()->getAttribute('user_id') ?: null;
    }

    public function executeBrowse($request)
    {
        $this->q = (string) $request->getParameter('q', '');
        $this->type = (string) $request->getParameter('type', '');
        $this->mandates = $this->service->browse($this->q, $this->type);
        $this->types = MandateService::TYPES;
        $this->canEdit = $this->canEdit();
        $this->response->setTitle(__('Mandates').' - '.$this->response->getTitle());
    }

    public function executeView($request)
    {
        $this->mandate = $this->service->find((int) $request->getParameter('id'));
        if (!$this->mandate) {
            $this->forward404();
        }
        $this->links = $this->service->linksForMandate((int) $this->mandate->id);
        $this->canEdit = $this->canEdit();
        $this->canDelete = $this->getUser()->hasCredential('administrator');
        $this->response->setTitle($this->mandate->title.' - '.$this->response->getTitle());
    }

    public function executeEdit($request)
    {
        $this->requireEditor();
        $id = (int) $request->getParameter('id') ?: null;
        $this->mandate = $id ? $this->service->find($id) : null;
        if ($id && !$this->mandate) {
            $this->forward404();
        }
        $this->types = MandateService::TYPES;
        $this->errors = [];
        $this->values = $this->mandate ? (array) $this->mandate : ['mandate_type' => 'legislation', 'title' => (string) $request->getParameter('title', '')];

        if ($request->isMethod('post')) {
            $errors = [];
            $saved = $this->service->save($request->getPostParameters(), $id, $this->userIdOrNull(), $errors);
            if ($saved) {
                $this->getUser()->setFlash('notice', __('Mandate saved.'));
                $this->redirect('@mandate_view?id='.$saved);
            }
            $this->errors = $errors;
            $this->values = array_merge($this->values, $request->getPostParameters());
        }
    }

    public function executeDelete($request)
    {
        if (!$this->getUser()->hasCredential('administrator')) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }
        $this->service->delete((int) $request->getParameter('id'));
        $this->getUser()->setFlash('notice', __('Mandate deleted.'));
        $this->redirect('@mandate_browse');
    }

    /**
     * Link a mandate to an agent or a function, with dates. Reached from the
     * mandate page, the function page, or a mention in an agent's ISAAR
     * mandates text (which can also create the mandate in the same step).
     */
    public function executeLink($request)
    {
        $this->requireEditor();
        $this->objectId = (int) $request->getParameter('object_id');
        $this->targetType = $this->objectId ? $this->service->targetType($this->objectId) : null;
        $this->targetName = null;
        if ($this->targetType) {
            $this->targetName = \Illuminate\Database\Capsule\Manager::table('function' === $this->targetType ? 'function_object_i18n' : 'actor_i18n')
                ->where('id', $this->objectId)->value('authorized_form_of_name');
        }
        $this->mention = (string) $request->getParameter('mention', '');
        $this->mandateId = (int) $request->getParameter('mandate_id');
        $this->options = $this->service->options();
        $this->types = MandateService::TYPES;
        $this->errors = [];

        if ($request->isMethod('post')) {
            $objectId = $this->objectId ?: (int) $this->service->resolveTarget((string) $request->getParameter('target', ''));
            $mandateId = $this->mandateId;
            if (!$objectId || !$this->service->targetType($objectId)) {
                $this->errors[] = __('Choose an authority record or function: use its slug or its exact authorised form of name.');
            }
            if (!$mandateId && !$this->errors) {
                $errors = [];
                $mandateId = (int) $this->service->save([
                    'title' => $request->getParameter('new_title'),
                    'mandate_type' => $request->getParameter('new_type'),
                    'identifier' => $request->getParameter('new_identifier'),
                    'jurisdiction' => $request->getParameter('new_jurisdiction'),
                ], null, $this->userIdOrNull(), $errors);
                $this->errors = array_merge($this->errors, array_map('__', $errors));
            }
            if (!$this->errors) {
                $linkId = $this->service->link($mandateId, $objectId, $request->getParameter('start_date'), $request->getParameter('end_date'),
                    $request->getParameter('note'), $this->mention, $this->userIdOrNull());
                if ($linkId) {
                    $this->getUser()->setFlash('notice', __('Mandate linked.'));
                    $slug = \AhgCore\Services\ObjectService::getSlug($objectId);
                    $this->redirect($this->objectId && $slug ? $request->getScriptName().'/'.$slug : '@mandate_view?id='.$mandateId);
                }
                $this->errors[] = __('Could not save the link.');
            }
        }
    }

    public function executeUnlink($request)
    {
        $this->requireEditor();
        $row = $this->service->unlink((int) $request->getParameter('link_id'));
        $this->getUser()->setFlash('notice', __('Link removed.'));
        $this->redirect($row ? '@mandate_view?id='.(int) $row->mandate_id : '@mandate_browse');
    }

    /** Import a starter list shipped by a country module, or an uploaded CSV. */
    public function executeImport($request)
    {
        $this->requireEditor();
        $enabled = null;
        try {
            $enabled = \Illuminate\Database\Capsule\Manager::table('atom_plugin')->where('is_enabled', 1)->pluck('name')->all();
        } catch (\Throwable $e) {
            $enabled = null;
        }
        $this->lists = $this->service->starterLists((string) sfConfig::get('sf_plugins_dir'), $enabled);
        $this->columns = MandateService::CSV_COLUMNS;
        $this->result = null;

        if ($request->isMethod('post')) {
            $list = (string) $request->getParameter('list', '');
            $file = $request->getFiles('csv');
            if ('' !== $list && isset($this->lists[$list])) {
                $this->result = $this->service->importCsv($this->lists[$list], $list, $this->userIdOrNull());
            } elseif (!empty($file['tmp_name']) && is_uploaded_file($file['tmp_name'])) {
                $this->result = $this->service->importCsv($file['tmp_name'], 'upload: '.basename((string) $file['name']), $this->userIdOrNull());
            } else {
                $this->result = ['created' => 0, 'skipped' => 0, 'errors' => [__('Choose a starter list or a CSV file.')]];
            }
        }
    }

    public function executeRic($request)
    {
        $id = (int) $request->getParameter('id');
        if (!$this->service->find($id)) {
            $this->forward404();
        }
        $base = (string) $this->config('app_siteBaseUrl', '') ?: $request->getUriPrefix().$request->getRelativeUrlRoot();
        $this->getResponse()->setContentType('application/ld+json; charset=utf-8');

        return $this->renderText(json_encode($this->service->exportRicO($id, $base), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    }
}
