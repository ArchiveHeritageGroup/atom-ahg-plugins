<?php

use AtomFramework\Http\Controllers\AhgController;
use AtomFramework\Services\Pagination\PaginationService;

class storageManageActions extends AhgController
{
    public function executeBrowse($request)
    {
        $culture = $this->culture();

        $label = $this->config('app_ui_label_physicalobject', 'Physical storage');
        $this->response->setTitle(__('Browse %1%', ['%1%' => $label]) . ' - ' . $this->response->getTitle());

        // Institutional scoping
        if ($this->config('app_enable_institutional_scoping')) {
            $this->getUser()->removeAttribute('search-realm');
        }

        $sort = $request->getParameter('sort', 'nameUp');
        $limit = (int) ($request->limit ?: $this->config('app_hits_per_page', 30));
        $page = (int) ($request->page ?: 1);

        // Handle global search redirect: ?query=X -> subquery=X
        $subquery = $request->getParameter('subquery', '');
        if (empty($subquery) && !empty($request->getParameter('query'))) {
            $subquery = $request->getParameter('query');
        }

        $service = new \AhgStorageManage\Services\StorageBrowseService($culture);

        $browseResult = $service->browse([
            'page' => $page,
            'limit' => $limit,
            'sort' => $sort,
            'subquery' => $subquery,
        ]);

        $this->pager = new \AhgStorageManage\SimplePager(
            $browseResult['hits'],
            $browseResult['total'],
            $browseResult['page'],
            $browseResult['limit']
        );
    }

    public function executeAutocomplete($request)
    {
        if (!isset($request->limit)) {
            $request->limit = $this->config('app_hits_per_page');
        }

        if (class_exists('QubitPager')) {
            // === Propel mode (existing code, unchanged) ===
            $criteria = new Criteria();
            $criteria->addJoin(QubitPhysicalObject::ID, QubitPhysicalObjectI18n::ID);
            $criteria->add(QubitPhysicalObjectI18n::CULTURE, $this->culture());

            if ($this->config('app_markdown_enabled', true)) {
                $criteria->add(QubitPhysicalObjectI18n::NAME, "%{$request->query}%", Criteria::LIKE);
            } else {
                $criteria->add(QubitPhysicalObjectI18n::NAME, "{$request->query}%", Criteria::LIKE);
            }

            $criteria->addAscendingOrderByColumn(QubitPhysicalObjectI18n::NAME);

            $this->pager = new QubitPager('QubitPhysicalObject');
            $this->pager->setCriteria($criteria);
            $this->pager->setMaxPerPage($request->limit);
            $this->pager->setPage(1);
        } else {
            // === Standalone mode - PaginationService ===
            $this->pager = PaginationService::paginatePhysicalObjects($this->culture(), $request->query, 'name_asc', 1, $request->limit);
        }

        $this->physicalObjects = $this->pager->getResults();
    }

    public function executeBoxList($request)
    {
        if (!isset($request->limit)) {
            $request->limit = $this->config('app_hits_per_page');
        }

        // This module registers /physicalobject/boxList as a plain sfRoute, which -
        // unlike base AtoM's QubitResourceRoute - never populates ->resource. Without
        // a resource the template fatals on $resource->getLabel(), so degrade to a
        // clean 404 the way the other actions in this plugin do.
        $this->resource = $this->getRoute()->resource ?? null;

        if (!isset($this->resource)) {
            $this->forward404();
        }

        if (class_exists('Criteria')) {
            $criteria = new Criteria();
            $criteria->add(QubitRelation::SUBJECT_ID, $this->resource->id);
            $criteria->add(QubitRelation::TYPE_ID, QubitTerm::HAS_PHYSICAL_OBJECT_ID);
            $criteria->addJoin(QubitRelation::OBJECT_ID, QubitInformationObject::ID);

            $this->informationObjects = QubitInformationObject::get($criteria);

            $c2 = clone $criteria;
            $this->foundcount = BasePeer::doCount($c2)->fetchColumn(0);
        } else {
            $query = \Illuminate\Database\Capsule\Manager::table('relation')
                ->join('information_object', 'relation.object_id', '=', 'information_object.id')
                ->where('relation.subject_id', $this->resource->id)
                ->where('relation.type_id', QubitTerm::HAS_PHYSICAL_OBJECT_ID);

            $this->foundcount = $query->count();
            $this->informationObjects = $query->select('information_object.*')->get();
        }
    }

    public function executeHoldingsReportExport($request)
    {
        $this->form = new sfForm();
        $this->form->getValidatorSchema()->setOption('allow_extra_fields', true);

        if ($request->isMethod('post')) {
            $this->form->bind($request->getPostParameters());

            if ($this->form->isValid()) {
                if (empty($request->includeEmpty) && empty($request->includeDescriptions) && empty($request->includeAccessions)) {
                    $message = $this->context->i18n->__('Please check one or more of the export options.');
                    $this->getUser()->setFlash('error', $message);

                    $this->redirect(['module' => 'physicalobject', 'action' => 'holdingsReportExport']);
                } else {
                    $this->doBackgroundExport($request);

                    $this->redirect(['module' => 'physicalobject', 'action' => 'browse']);
                }
            }
        }
    }

    protected function doBackgroundExport($request)
    {
        $options = ['suppressEmpty' => empty($request->includeEmpty)];

        if (!empty($request->includeAccessions) && empty($request->includeDescriptions)) {
            $options['holdingType'] = 'QubitAccession';
        }

        if (empty($request->includeAccessions) && !empty($request->includeDescriptions)) {
            $options['holdingType'] = 'QubitInformationObject';
        }

        if (empty($request->includeAccessions) && empty($request->includeDescriptions)) {
            $options['holdingType'] = 'none';
        }

        $job = QubitJob::runJob('arPhysicalObjectCsvHoldingsReportJob', $options);

        $jobAdminUrl = $this->context->routing->generate(null, ['module' => 'jobs', 'action' => 'browse']);
        $messageParams = [
            '%1%' => '<strong>',
            '%2%' => '</strong>',
            '%3%' => sprintf('<a class="alert-link" href="%s">', $jobAdminUrl),
            '%4%' => '</a>',
        ];

        $message = $this->context->i18n->__(
            '%1%Export initiated.%2% Check %3%job management%4% page to download the results when it has completed.',
            $messageParams
        );

        $this->getUser()->setFlash('notice', $message);
    }

    /**
     * Delete a physical object (the route /<slug>/physicalobject/delete). Same screen and rules as base
     * AtoM's delete, but through the framework's delete service, so the plugin's own rows
     * (physical_object_extended) go with it. Editors and administrators only (security.yml).
     */
    public function executeDelete($request)
    {
        $slug = (string) $request->getParameter('slug');
        $id = (int) \Illuminate\Database\Capsule\Manager::table('slug')
            ->join('object', 'object.id', '=', 'slug.object_id')
            ->where('slug.slug', $slug)->where('object.class_name', 'QubitPhysicalObject')
            ->value('slug.object_id');
        $this->resource = $id ? \QubitPhysicalObject::getById($id) : null;
        if (null === $this->resource) {
            $this->forward404();
        }

        $this->form = new sfForm();
        $this->form->setValidator('next', new sfValidatorString());
        $this->form->setWidget('next', new sfWidgetFormInputHidden());

        $criteria = new Criteria();
        $criteria->add(QubitRelation::SUBJECT_ID, $this->resource->id);
        $criteria->addJoin(QubitRelation::OBJECT_ID, QubitInformationObject::ID);
        $this->informationObjects = QubitInformationObject::get($criteria);

        if ($request->isMethod('delete')) {
            $this->form->bind($request->getPostParameters());
            if ($this->form->isValid()) {
                \AtomFramework\Services\Delete\EntityDeleteService::delete($this->resource->id);

                // Only a path on this site: never a full or protocol-relative address.
                $next = (string) $this->form->getValue('next');
                if ('' !== $next && '/' === $next[0] && !str_starts_with($next, '//') && !str_contains($next, '\\')) {
                    $this->redirect($next);
                }
                $this->redirect(['module' => 'storageManage', 'action' => 'browse']);
            }
        }
    }
}
