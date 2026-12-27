<?php

use AtomFramework\Http\Controllers\AhgController;

class functionManageActions extends AhgController
{
    public function executeBrowse($request)
    {
        $culture = $this->culture();

        $this->response->setTitle(__('Browse functions') . ' - ' . $this->response->getTitle());

        // Sort options
        $this->sortOptions = [
            'alphabetic' => __('Name'),
            'lastUpdated' => __('Date modified'),
            'identifier' => __('Identifier'),
        ];

        // Sort defaults
        if ($this->getUser()->isAuthenticated()) {
            $sortSetting = $this->config('app_sort_browser_user', 'lastUpdated');
        } else {
            $sortSetting = $this->config('app_sort_browser_anonymous', 'lastUpdated');
        }

        $sort = $request->getParameter('sort', $sortSetting);
        $sortDir = 'asc';
        if ('lastUpdated' == $sort) {
            $sortDir = 'desc';
        }
        if ($request->sortDir && in_array($request->sortDir, ['asc', 'desc'])) {
            $sortDir = $request->sortDir;
        }

        $limit = (int) ($request->limit ?: $this->config('app_hits_per_page', 30));
        $page = (int) ($request->page ?: 1);

        // Handle global search redirect: ?query=X -> subquery=X
        $subquery = $request->getParameter('subquery', '');
        if (empty($subquery) && !empty($request->getParameter('query'))) {
            $subquery = $request->getParameter('query');
        }

        $service = new \AhgFunctionManage\Services\FunctionBrowseService($culture);

        $browseResult = $service->browse([
            'page' => $page,
            'limit' => $limit,
            'sort' => $sort,
            'sortDir' => $sortDir,
            'subquery' => $subquery,
        ]);

        $this->pager = new \AhgFunctionManage\SimplePager(
            $browseResult['hits'],
            $browseResult['total'],
            $browseResult['page'],
            $browseResult['limit']
        );

        // ACL for add button visibility
        $user = $this->getUser();
        $this->canCreate = $user->isAuthenticated()
            && ($user->hasGroup(\AtomExtensions\Constants\AclConstants::ADMINISTRATOR_ID)
                || $user->hasGroup(\AtomExtensions\Constants\AclConstants::EDITOR_ID));
    }

    /**
     * View a function record.
     */
    public function executeView($request)
    {
        $culture = $this->culture();
        $slug = $request->getParameter('slug');

        $this->func = \AhgFunctionManage\Services\FunctionCrudService::getBySlug($slug, $culture);
        if (!$this->func) {
            $this->forward404();
        }

        $title = $this->func['authorizedFormOfName'] ?: __('Untitled');
        $this->response->setTitle("{$title} - {$this->response->getTitle()}");

        // ACL
        $user = $this->getUser();
        $isAdmin = $user->isAuthenticated()
            && ($user->hasGroup(\AtomExtensions\Constants\AclConstants::ADMINISTRATOR_ID)
                || $user->hasGroup(\AtomExtensions\Constants\AclConstants::EDITOR_ID));

        $this->canEdit = $isAdmin;
        $this->canDelete = $isAdmin;
        $this->canCreate = $isAdmin;

        // #258: records, file plan position, retention rule and mandates.
        $ctx = new \AhgFunctionManage\Services\FunctionContextService($culture);
        $this->records = $ctx->recordsForFunction((int) $this->func['id'], $this->readableFilter());
        $this->positions = $ctx->filePlanPositions((int) $this->func['id']);
        $this->mandates = $ctx->mandates((int) $this->func['id']);
        $this->showRetention = $user->isAuthenticated();
    }

    /**
     * The records the current user may read. Uses the framework's one access
     * rule; without it, visitors see published records only.
     */
    protected function readableFilter(): callable
    {
        if (class_exists('\AtomExtensions\Services\RecordAccess')) {
            return static fn (array $ids) => \AtomExtensions\Services\RecordAccess::readableRecordIds($ids);
        }
        $signedIn = $this->getUser()->isAuthenticated();

        return static function (array $ids) use ($signedIn) {
            if ($signedIn || !$ids) {
                return $ids;
            }

            return \Illuminate\Database\Capsule\Manager::table('status')->whereIn('object_id', $ids)
                ->where('type_id', 158)->where('status_id', 160)->pluck('object_id')->map('intval')->all();
        };
    }

    /**
     * POST /function/:slug/agents - link an agent with dates, or remove a link.
     */
    public function executeAgents($request)
    {
        $user = $this->getUser();
        if (!$user->isAuthenticated()
            || !($user->hasGroup(\AtomExtensions\Constants\AclConstants::ADMINISTRATOR_ID) || $user->hasGroup(\AtomExtensions\Constants\AclConstants::EDITOR_ID))
        ) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }
        $slug = $request->getParameter('slug');
        $functionId = (int) \AhgCore\Services\ObjectService::resolveSlug($slug);
        if (!$functionId || !\Illuminate\Database\Capsule\Manager::table('function_object')->where('id', $functionId)->exists()) {
            $this->forward404();
        }
        $ctx = new \AhgFunctionManage\Services\FunctionContextService($this->culture());
        if ('unlink' === $request->getParameter('do')) {
            $ok = $ctx->unlinkAgent($functionId, (int) $request->getParameter('relation_id'));
            $user->setFlash($ok ? 'notice' : 'error', $ok ? __('Agent link removed.') : __('Could not remove the link.'));
        } else {
            $actorId = $ctx->resolveActor((string) $request->getParameter('actor'));
            $relId = $actorId ? $ctx->linkAgent(
                $functionId,
                $actorId,
                $request->getParameter('start_date'),
                $request->getParameter('end_date'),
                (string) $request->getParameter('date_text', ''),
                (string) $request->getParameter('description', '')
            ) : null;
            $user->setFlash($relId ? 'notice' : 'error', $relId
                ? __('Agent linked.')
                : __('No single authority record has that name or slug. Use the exact authorised form of name or the slug.'));
        }
        $this->redirect('@function_view_override?slug='.$slug);
    }

    /**
     * GET /function/:slug/ric - RiC-O JSON-LD for the function.
     */
    public function executeRic($request)
    {
        $functionId = (int) \AhgCore\Services\ObjectService::resolveSlug($request->getParameter('slug'));
        if (!$functionId || !\Illuminate\Database\Capsule\Manager::table('function_object')->where('id', $functionId)->exists()) {
            $this->forward404();
        }
        $base = (string) $this->config('app_siteBaseUrl', '') ?: $request->getUriPrefix().$request->getRelativeUrlRoot();
        $doc = (new \AhgFunctionManage\Services\FunctionContextService($this->culture()))
            ->exportRicO($functionId, $base, $this->readableFilter());
        $this->getResponse()->setContentType('application/ld+json; charset=utf-8');

        return $this->renderText(json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    }

    /**
     * Edit or create a function record.
     */
    public function executeEdit($request)
    {
        $culture = $this->culture();
        $this->form = new sfForm();
        $this->form->getValidatorSchema()->setOption('allow_extra_fields', true);

        // ACL - require editor/admin
        $user = $this->getUser();
        if (!$user->isAuthenticated()
            || !($user->hasGroup(\AtomExtensions\Constants\AclConstants::ADMINISTRATOR_ID) || $user->hasGroup(\AtomExtensions\Constants\AclConstants::EDITOR_ID))
        ) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }

        $slug = $request->getParameter('slug');
        $this->isNew = empty($slug);

        // Load dropdown options
        $this->functionTypes = \AhgFunctionManage\Services\FunctionCrudService::getFunctionTypes($culture);
        $this->descriptionStatuses = \AhgFunctionManage\Services\FunctionCrudService::getDescriptionStatuses($culture);
        $this->descriptionDetails = \AhgFunctionManage\Services\FunctionCrudService::getDescriptionDetails($culture);
        $this->isdfRelationTypes = \AhgFunctionManage\Services\FunctionCrudService::getIsdfRelationTypes($culture);

        if (!$this->isNew) {
            $this->func = \AhgFunctionManage\Services\FunctionCrudService::getBySlug($slug, $culture);
            if (!$this->func) {
                $this->forward404();
            }

            $title = $this->func['authorizedFormOfName'] ?: __('Untitled');
            $this->response->setTitle(__('Edit %1%', ['%1%' => $title]) . ' - ' . $this->response->getTitle());
        } else {
            $this->func = [
                'id' => null,
                'slug' => null,
                'authorizedFormOfName' => '',
                'classification' => '',
                'dates' => '',
                'description' => '',
                'history' => '',
                'legislation' => '',
                'institutionIdentifier' => '',
                'revisionHistory' => '',
                'rules' => '',
                'sources' => '',
                'typeId' => null,
                'descriptionStatusId' => null,
                'descriptionDetailId' => null,
                'descriptionIdentifier' => '',
                'sourceStandard' => '',
                'serialNumber' => 0,
            ];

            $this->response->setTitle(__('Add new function') . ' - ' . $this->response->getTitle());
        }

        // Handle POST
        if ($request->isMethod('post')) {
            $this->errors = [];

            $authorizedFormOfName = trim($request->getParameter('authorizedFormOfName', ''));

            if (empty($authorizedFormOfName)) {
                $this->errors[] = __('Authorized form of name is required.');
            }

            if (empty($this->errors)) {
                $data = [
                    'authorizedFormOfName' => $authorizedFormOfName,
                    'classification' => trim($request->getParameter('classification', '')),
                    'dates' => trim($request->getParameter('dates', '')),
                    'description' => trim($request->getParameter('description', '')),
                    'history' => trim($request->getParameter('history', '')),
                    'legislation' => trim($request->getParameter('legislation', '')),
                    'institutionIdentifier' => trim($request->getParameter('institutionIdentifier', '')),
                    'revisionHistory' => trim($request->getParameter('revisionHistory', '')),
                    'rules' => trim($request->getParameter('rules', '')),
                    'sources' => trim($request->getParameter('sources', '')),
                    'typeId' => $request->getParameter('typeId', ''),
                    'descriptionStatusId' => $request->getParameter('descriptionStatusId', ''),
                    'descriptionDetailId' => $request->getParameter('descriptionDetailId', ''),
                    'descriptionIdentifier' => trim($request->getParameter('descriptionIdentifier', '')),
                    'sourceStandard' => trim($request->getParameter('sourceStandard', '')),
                    'parallelNames' => $request->getParameter('parallelNames', ''),
                    'otherNames' => $request->getParameter('otherNames', ''),
                    'maintenanceNotes' => trim($request->getParameter('maintenanceNotes', '')),
                ];

                if ($this->isNew) {
                    $newId = \AhgFunctionManage\Services\FunctionCrudService::create($data, $culture);
                    $newSlug = \AhgCore\Services\ObjectService::getSlug($newId);
                    $this->redirect('@function_view_override?slug=' . $newSlug);
                } else {
                    \AhgFunctionManage\Services\FunctionCrudService::update($this->func['id'], $data, $culture);
                    $this->redirect('@function_view_override?slug=' . $this->func['slug']);
                }
            }

            // If errors, update func with submitted values for re-display
            $this->func['authorizedFormOfName'] = $authorizedFormOfName;
            $this->func['classification'] = $request->getParameter('classification', '');
            $this->func['dates'] = $request->getParameter('dates', '');
            $this->func['description'] = $request->getParameter('description', '');
            $this->func['history'] = $request->getParameter('history', '');
            $this->func['legislation'] = $request->getParameter('legislation', '');
            $this->func['institutionIdentifier'] = $request->getParameter('institutionIdentifier', '');
            $this->func['revisionHistory'] = $request->getParameter('revisionHistory', '');
            $this->func['rules'] = $request->getParameter('rules', '');
            $this->func['sources'] = $request->getParameter('sources', '');
            $this->func['typeId'] = $request->getParameter('typeId', '');
            $this->func['descriptionStatusId'] = $request->getParameter('descriptionStatusId', '');
            $this->func['descriptionDetailId'] = $request->getParameter('descriptionDetailId', '');
            $this->func['descriptionIdentifier'] = $request->getParameter('descriptionIdentifier', '');
            $this->func['sourceStandard'] = $request->getParameter('sourceStandard', '');
            $this->func['parallelNames'] = self::splitParam($request->getParameter('parallelNames', ''));
            $this->func['otherNames'] = self::splitParam($request->getParameter('otherNames', ''));
            $this->func['maintenanceNotes'] = $request->getParameter('maintenanceNotes', '');
        }
    }

    /**
     * POST /function/:slug/relations - add, edit or delete a related function,
     * authority record or resource, as base AtoM's ISDF edit form does.
     *
     * The framework CSRF token is checked by AhgController before this runs
     * (the forms post _ahg_csrf_token and no base _csrf_token).
     */
    public function executeRelations($request)
    {
        $user = $this->getUser();
        if (!$user->isAuthenticated()
            || !($user->hasGroup(\AtomExtensions\Constants\AclConstants::ADMINISTRATOR_ID) || $user->hasGroup(\AtomExtensions\Constants\AclConstants::EDITOR_ID))
        ) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }
        if (!$request->isMethod('post')) {
            $this->forward404();
        }

        $slug = (string) $request->getParameter('slug');
        $functionId = (int) \AhgCore\Services\ObjectService::resolveSlug($slug);
        if (!$functionId || !\Illuminate\Database\Capsule\Manager::table('function_object')->where('id', $functionId)->exists()) {
            $this->forward404();
        }

        $kind = (string) $request->getParameter('kind');
        if (!in_array($kind, \AhgFunctionManage\Services\FunctionCrudService::RELATION_KINDS, true)) {
            $this->forward404();
        }
        $relationId = (int) $request->getParameter('relation_id', 0) ?: null;
        $back = '@function_edit_override?slug='.$slug;

        if ('delete' === $request->getParameter('do')) {
            $ok = $relationId && \AhgFunctionManage\Services\FunctionCrudService::deleteRelation($functionId, $kind, $relationId);
            $user->setFlash($ok ? 'success' : 'error', $ok ? __('Relationship deleted.') : __('Could not delete the relationship.'));
            $this->redirect($back);
        }

        $start = \AhgFunctionManage\Services\FunctionCrudService::normaliseRelationDate($request->getParameter('start_date'));
        $end = \AhgFunctionManage\Services\FunctionCrudService::normaliseRelationDate($request->getParameter('end_date'));
        if (false === $start || false === $end) {
            $user->setFlash('error', __('Start and end dates must be a year (YYYY), YYYY-MM or YYYY-MM-DD.'));
            $this->redirect($back);
        }

        $targetId = \AhgFunctionManage\Services\FunctionCrudService::resolveRelationTarget($kind, (string) $request->getParameter('target', ''));
        if (!$targetId || $targetId === $functionId) {
            $user->setFlash('error', __('No single matching record was found. Enter its slug, or its exact name or title.'));
            $this->redirect($back);
        }

        $savedId = \AhgFunctionManage\Services\FunctionCrudService::saveRelation($functionId, $kind, [
            'targetId' => $targetId,
            'typeId' => $request->getParameter('type_id'),
            'description' => (string) $request->getParameter('description', ''),
            'date' => (string) $request->getParameter('date', ''),
            'startDate' => $start,
            'endDate' => $end,
        ], $this->culture(), $relationId);

        $user->setFlash($savedId ? 'success' : 'error', $savedId ? __('Relationship saved.') : __('Could not save the relationship.'));
        $this->redirect($back);
    }

    /**
     * Split a textarea value into trimmed, non-empty lines for form re-display.
     */
    protected static function splitParam(string $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $value)), static fn ($v) => $v !== ''));
    }

    /**
     * Delete a function record.
     */
    public function executeDelete($request)
    {
        $this->form = new sfForm();
        $culture = $this->culture();

        // ACL
        $user = $this->getUser();
        if (!$user->isAuthenticated()
            || !($user->hasGroup(\AtomExtensions\Constants\AclConstants::ADMINISTRATOR_ID) || $user->hasGroup(\AtomExtensions\Constants\AclConstants::EDITOR_ID))
        ) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }

        $slug = $request->getParameter('slug');
        $this->func = \AhgFunctionManage\Services\FunctionCrudService::getBySlug($slug, $culture);
        if (!$this->func) {
            $this->forward404();
        }

        if ($request->isMethod('delete')) {
            $this->form->bind($request->getPostParameters());
            if ($this->form->isValid()) {
                \AhgFunctionManage\Services\FunctionCrudService::delete($this->func['id']);
                $this->redirect('@function_browse_override');
            }
        }
    }
}
