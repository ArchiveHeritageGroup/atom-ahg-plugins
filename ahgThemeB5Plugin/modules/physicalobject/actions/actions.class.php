<?php

use AtomFramework\Http\Controllers\AhgController;
use AtomFramework\Services\Write\WriteServiceFactory;
// Include parent actions
require_once sfConfig::get('sf_root_dir') . '/apps/qubit/modules/physicalobject/actions/editAction.class.php';
require_once sfConfig::get('sf_root_dir') . '/apps/qubit/modules/physicalobject/actions/indexAction.class.php';
require_once sfConfig::get('sf_root_dir') . '/apps/qubit/modules/physicalobject/actions/browseAction.class.php';
require_once sfConfig::get('sf_root_dir') . '/apps/qubit/modules/physicalobject/actions/deleteAction.class.php';
require_once sfConfig::get('sf_root_dir') . '/apps/qubit/modules/physicalobject/actions/boxListAction.class.php';
require_once sfConfig::get('sf_root_dir') . '/apps/qubit/modules/physicalobject/actions/holdingsReportExportAction.class.php';
require_once sfConfig::get('sf_root_dir') . '/apps/qubit/modules/physicalobject/actions/autocompleteAction.class.php';

/**
 * Extended Physical Object Actions
 */
class physicalobjectActions extends AhgController
{
    public function executeIndex($request)
    {
        // Load framework for extended data
        require_once $this->config('sf_root_dir') . '/atom-framework/src/Repositories/PhysicalObjectExtendedRepository.php';

        // Get resource from route
        $this->resource = $this->getRoute()->resource;

        // Load extended data
        $this->extendedData = [];
        if ($this->resource && $this->resource->id) {
            $repo = new \AtomFramework\Repositories\PhysicalObjectExtendedRepository();
            $this->extendedData = $repo->getExtendedData($this->resource->id) ?? [];
        }
    }

    public function executeEdit($request)
    {
        // Load framework
        require_once $this->config('sf_root_dir') . '/atom-framework/src/Repositories/PhysicalObjectExtendedRepository.php';

        // Set up resource
        $this->resource = WriteServiceFactory::physicalObject()->newPhysicalObject();
        if (isset($this->getRoute()->resource)) {
            $this->resource = $this->getRoute()->resource;
        }

        // Set page title
        $title = $this->context->i18n->__('Add new physical storage');
        if (isset($this->getRoute()->resource)) {
            if (1 > strlen($title = $this->resource->getName(['cultureFallback' => true]))) {
                $title = $this->context->i18n->__('Untitled');
            }
            $title = $this->context->i18n->__('Edit %1%', ['%1%' => $title]);
        }
        $this->response->setTitle("{$title} - {$this->response->getTitle()}");

        // Load extended data
        $this->extendedData = [];
        if ($this->resource && $this->resource->id) {
            $repo = new \AtomFramework\Repositories\PhysicalObjectExtendedRepository();
            $this->extendedData = $repo->getExtendedData($this->resource->id) ?? [];
        }

        // Building ... Shelf from the storage location tree when the box is placed
        // there (ahgStorageManagePlugin), so a move made elsewhere is not undone
        // by the next save of this form.
        $this->storageLevels = null;
        if ($this->resource->id && class_exists('\\AhgStorageManage\\Services\\StoragePlacementService')) {
            $this->storageLevels = \AhgStorageManage\Services\StoragePlacementService::prefill((int) $this->resource->id);
        }

        // Load type choices for dropdown. Indent with a real U+00A0: the template
        // escapes the option labels, so the '&nbsp;' entity showed literally.
        $this->typeChoices = QubitTerm::getIndentedChildTree(QubitTerm::CONTAINER_ID, "\u{00A0}", ['returnObjectInstances' => true]);

        // Handle POST
        if ($request->isMethod('post')) {
            // Save basic fields directly
            $this->resource->name = $request->getParameter('name');
            $this->resource->location = $request->getParameter('location');
            
            // Handle type
            $typeValue = $request->getParameter('type');
            if ($typeValue) {
                unset($this->resource->type);
                $params = $this->context->routing->parse(Qubit::pathInfo($typeValue));
                $this->resource->type = $params['_sf_route']->resource;
            }
            
            // Dual-mode: Propel save (works via PropelBridge in both modes)
            if (class_exists('\\AtomFramework\\Services\\Write\\WriteServiceFactory')) {
                $this->resource->save(); // PropelBridge still available; Phase 4 will replace
            } else {
                $this->resource->save();
            }

            // Save extended data
            $repo = new \AtomFramework\Repositories\PhysicalObjectExtendedRepository();
            $extendedData = [
                'building' => $request->getParameter('building'),
                'floor' => $request->getParameter('floor'),
                'room' => $request->getParameter('room'),
                'aisle' => $request->getParameter('aisle'),
                'bay' => $request->getParameter('bay'),
                'rack' => $request->getParameter('rack'),
                'shelf' => $request->getParameter('shelf'),
                'position' => $request->getParameter('position'),
                'barcode' => $request->getParameter('barcode'),
                'reference_code' => $request->getParameter('reference_code'),
                'width' => $request->getParameter('width') ?: null,
                'height' => $request->getParameter('height') ?: null,
                'depth' => $request->getParameter('depth') ?: null,
                'total_capacity' => $request->getParameter('total_capacity') ?: null,
                'used_capacity' => $request->getParameter('used_capacity') ?: 0,
                'capacity_unit' => $request->getParameter('capacity_unit'),
                'total_linear_metres' => $request->getParameter('total_linear_metres') ?: null,
                'used_linear_metres' => $request->getParameter('used_linear_metres') ?: 0,
                'climate_controlled' => $request->getParameter('climate_controlled') ? 1 : 0,
                'temperature_min' => $request->getParameter('temperature_min') ?: null,
                'temperature_max' => $request->getParameter('temperature_max') ?: null,
                'humidity_min' => $request->getParameter('humidity_min') ?: null,
                'humidity_max' => $request->getParameter('humidity_max') ?: null,
                'security_level' => $request->getParameter('security_level'),
                'access_restrictions' => $request->getParameter('access_restrictions'),
                'status' => $request->getParameter('status') ?: 'active',
                'notes' => $request->getParameter('notes'),
            ];
            $repo->saveExtendedData($this->resource->id, $extendedData);

            // Place the box in the storage location tree (ahgStorageManagePlugin).
            if (class_exists('\\AhgStorageManage\\Services\\StoragePlacementService')) {
                $message = \AhgStorageManage\Services\StoragePlacementService::fromEditForm((int) $this->resource->id, $extendedData, $this->getUser());
                if ($message) {
                    $this->getUser()->setFlash($message[0], $this->context->i18n->__($message[1], ['%1%' => $message[2]]));
                }
            }

            // Only a path on this site: never a full or protocol-relative address.
            $next = (string) $request->getParameter('next');
            if ('' !== $next && '/' === $next[0] && !str_starts_with($next, '//') && !str_contains($next, '\\')) {
                $this->redirect($next);
            }

            $this->redirect([$this->resource, 'module' => 'physicalobject']);
        }
    }

    public function executeBrowse($request)
    {
        $action = new PhysicalObjectBrowseAction($this->context, 'physicalobject', 'browse');
        $action->execute($request);
        
        // Copy variables from action to this controller
        foreach (get_object_vars($action) as $key => $value) {
            $this->$key = $value;
        }
        
        return sfView::SUCCESS;
    }

    public function executeDelete($request)
    {
        // A physical object that no longer exists has no resource on the route,
        // and base dereferences it blind ($this->resource->id) two lines in. That
        // is a 500 for what is simply a gone record - and it is the ordinary case
        // here, because deleting one and then revisiting its confirmation URL is
        // exactly what a person (or a test run) does. Answer 404.
        $route = $this->getRoute();

        if (!$route || !isset($route->resource) || null === $route->resource) {
            $this->forward404('Physical object not found.');
        }

        // Must delegate, not just execute. Running the base action on its own
        // instance leaves form, resource and informationObjects in THAT object's
        // varHolder, while deleteSuccess.php renders from this one's - so the
        // template got a null $form and died on renderGlobalErrors(), 500ing every
        // delete-confirmation page. The siblings below already do this correctly.
        return $this->delegateToBaseAction(
            new PhysicalObjectDeleteAction($this->context, 'physicalobject', 'delete'),
            $request
        );
    }

    // AtoM resolves actions plugin-first (qubitConfiguration::getControllerDirs) and
    // sfController::controllerExists() stops at the FIRST directory holding an
    // actions.class.php - it returns false when the method is missing instead of
    // looking further. So every action this class omits is shadowed for the whole
    // module, base AtoM's own included, and 404s. boxList, holdingsReportExport and
    // autocomplete did exactly that. Delegate them the way executeBrowse() does.

    public function executeBoxList($request)
    {
        return $this->delegateToBaseAction(
            new PhysicalObjectBoxListAction($this->context, 'physicalobject', 'boxList'),
            $request
        );
    }

    public function executeHoldingsReportExport($request)
    {
        return $this->delegateToBaseAction(
            new PhysicalObjectHoldingsReportExportAction($this->context, 'physicalobject', 'holdingsReportExport'),
            $request
        );
    }

    public function executeAutocomplete($request)
    {
        return $this->delegateToBaseAction(
            new PhysicalObjectAutocompleteAction($this->context, 'physicalobject', 'autocomplete'),
            $request
        );
    }

    /**
     * Run a base AtoM action and copy its public template variables onto this
     * controller. get_object_vars() is called from outside the action's own class,
     * so only public properties are copied - the action's internal state is left
     * alone.
     */
    private function delegateToBaseAction($action, $request)
    {
        $result = $action->execute($request);

        foreach (get_object_vars($action) as $key => $value) {
            $this->{$key} = $value;
        }

        return $result;
    }
}
