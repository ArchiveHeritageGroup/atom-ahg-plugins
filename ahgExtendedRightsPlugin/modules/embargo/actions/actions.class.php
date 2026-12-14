<?php

use AtomFramework\Http\Controllers\AhgController;
use Illuminate\Database\Capsule\Manager as DB;

class embargoActions extends AhgController
{
    protected function getService(): \ahgExtendedRightsPlugin\Services\EmbargoService
    {

        require_once dirname(__FILE__) . '/../../../lib/Services/EmbargoService.php';
        return new \ahgExtendedRightsPlugin\Services\EmbargoService();
    }

    protected function getResource(int $objectId)
    {

        require_once dirname(__FILE__) . '/../../../lib/Services/EmbargoService.php';
        return DB::table('information_object as io')
            ->leftJoin('information_object_i18n as ioi', function ($join) {
                $join->on('io.id', '=', 'ioi.id')
                    ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->leftJoin('slug', 'io.id', '=', 'slug.object_id')
            ->where('io.id', $objectId)
            ->select(['io.id', 'io.lft', 'io.rgt', 'io.parent_id', 'ioi.title', 'slug.slug'])
            ->first();
    }

    public function executeIndex($request)
    {
        $service = $this->getService();
        $this->activeEmbargoes = $service->getActiveEmbargoes();
        $this->expiringEmbargoes = $service->getExpiringEmbargoes(30);
        $this->reasonLabels = (new \ahgCorePlugin\Services\AhgTaxonomyService())->getEmbargoReasons(false);
    }

    public function executeView($request)
    {
        $embargoId = $request->getParameter('id');
        $service = $this->getService();
        $this->embargo = $service->getEmbargo((int)$embargoId);
        if (!$this->embargo) {
            $this->forward404();
        }

        // The template read the old `embargo` table shape (an array with
        // translations, exceptions and audit_log) and crashed on the object
        // the service returns; give it the record, its exceptions and its log.
        $this->resource = $this->getResource((int) $this->embargo->object_id);
        $this->exceptions = DB::table('embargo_exception')
            ->where('embargo_id', (int) $embargoId)
            ->orderBy('id')
            ->get();
        $this->auditLog = DB::table('rights_embargo_log as l')
            ->leftJoin('user as u', 'u.id', '=', 'l.performed_by')
            ->where('l.embargo_id', (int) $embargoId)
            ->orderByDesc('l.performed_at')
            ->select(['l.*', 'u.username'])
            ->get();
        $taxonomy = new \ahgCorePlugin\Services\AhgTaxonomyService();
        $this->typeLabels = $taxonomy->getEmbargoTypes(false);
        $this->reasonLabels = $taxonomy->getEmbargoReasons(false);
    }

    /** Remove one access exception from an embargo (the bin button on the embargo page). */
    public function executeRemoveException($request)
    {
        if (!$request->isMethod('post')) {
            $this->forward404();
        }
        $embargoId = (int) $request->getParameter('embargo_id');
        DB::table('embargo_exception')
            ->where('id', (int) $request->getParameter('id'))
            ->where('embargo_id', $embargoId)
            ->delete();

        $this->redirect(['module' => 'embargo', 'action' => 'view', 'id' => $embargoId]);
    }

    public function executeAdd($request)
    {
        $objectId = $request->getParameter('objectId');
        if (!$objectId) {
            $this->forward404('Object ID required');
        }

        $this->resource = $this->getResource((int)$objectId);
        if (!$this->resource) {
            $this->forward404('Object not found');
        }

        $this->objectId = $objectId;

        if ($request->isMethod('post')) {
            // false: the dates were refused and the form is shown again with what was typed
            if (false !== $this->processAddForm($request, (int)$objectId)) {
                return sfView::NONE;
            }
        }
    }

    /** An end date before the start date was saved as-is, giving an embargo that never applies. */
    protected function datesOutOfOrder(array $data): bool
    {
        return empty($data['is_perpetual']) && !empty($data['end_date']) && !empty($data['start_date'])
            && $data['end_date'] < $data['start_date'];
    }

    protected function processAddForm(sfWebRequest $request, int $objectId)
    {
        $service = $this->getService();
        $userId = $this->getUser()->getAttribute('user_id');

        $data = [
            'embargo_type' => $request->getParameter('embargo_type', 'full'),
            'start_date' => $request->getParameter('start_date', date('Y-m-d')),
            'end_date' => $request->getParameter('end_date') ?: null,
            'is_perpetual' => (bool)$request->getParameter('is_perpetual', false),
            'notify_on_expiry' => (bool)$request->getParameter('notify_on_expiry', true),
            'notify_days_before' => (int)$request->getParameter('notify_days_before', 30),
            'reason' => $request->getParameter('reason'),
            'notes' => $request->getParameter('notes'),
            'public_message' => $request->getParameter('public_message'),
        ];

        if ($this->datesOutOfOrder($data)) {
            $this->dateError = 'The end date is before the start date.';
            $this->old = $data;

            return false;
        }

        // Check if propagation to children is requested
        $applyToChildren = (bool)$request->getParameter('apply_to_children', false);
        
        if ($applyToChildren) {
            $results = $service->createEmbargoWithPropagation($objectId, $data, $userId, true);
            // Flash message with results
            $this->getUser()->setFlash('notice', sprintf(
                'Embargo created for %d records (%d failed)',
                $results['created'],
                $results['failed']
            ));
        } else {
            $service->createEmbargo($objectId, $data, $userId);
            $this->getUser()->setFlash('notice', 'Embargo created successfully');
        }

        $resource = $this->getResource($objectId);
        // Use direct slug URL to avoid routing conflicts
        $this->redirect('/' . $resource->slug);
    }

    public function executeEdit($request)
    {
        $embargoId = $request->getParameter('id');
        $objectId = $request->getParameter('objectId');

        $service = $this->getService();

        if ($embargoId) {
            $this->embargo = $service->getEmbargo((int)$embargoId);
            if (!$this->embargo) {
                $this->forward404('Embargo not found');
            }
            $this->resource = $this->getResource($this->embargo->object_id);
            $this->objectId = $this->embargo->object_id;
        } elseif ($objectId) {
            $this->redirect(['module' => 'embargo', 'action' => 'add', 'objectId' => $objectId]);
            return sfView::NONE;
        } else {
            $this->forward404('Embargo ID or Object ID required');
        }

        if ($request->isMethod('post')) {
            if (false !== $this->processEditForm($request, (int)$embargoId)) {
                return sfView::NONE;
            }
        }
    }

    protected function processEditForm(sfWebRequest $request, int $embargoId)
    {
        $service = $this->getService();
        $userId = $this->getUser()->getAttribute('user_id');

        $data = [
            'embargo_type' => $request->getParameter('embargo_type'),
            'start_date' => $request->getParameter('start_date'),
            'end_date' => $request->getParameter('end_date') ?: null,
            'is_perpetual' => (bool)$request->getParameter('is_perpetual', false),
            'notify_on_expiry' => (bool)$request->getParameter('notify_on_expiry', true),
            'notify_days_before' => (int)$request->getParameter('notify_days_before', 30),
            'reason' => $request->getParameter('reason'),
            'notes' => $request->getParameter('notes'),
            'public_message' => $request->getParameter('public_message'),
        ];

        if ($this->datesOutOfOrder($data)) {
            $this->dateError = 'The end date is before the start date.';
            $this->embargo = (object) array_merge((array) $this->embargo, $data);

            return false;
        }

        $service->updateEmbargo($embargoId, $data, $userId);

        $embargo = $service->getEmbargo($embargoId);
        $resource = $this->getResource($embargo->object_id);
        // Use direct slug URL to avoid routing conflicts
        $this->redirect('/' . $resource->slug);
    }

    public function executeLift($request)
    {
        $embargoId = $request->getParameter('id');

        if (!$embargoId) {
            $this->forward404();
        }

        $service = $this->getService();
        $embargo = $service->getEmbargo((int)$embargoId);

        if (!$embargo) {
            $this->forward404();
        }

        if ($request->isMethod('post')) {
            $reason = $request->getParameter('lift_reason');
            $userId = $this->getUser()->getAttribute('user_id');
            $service->liftEmbargo((int)$embargoId, $reason, $userId);

            $resource = $this->getResource($embargo->object_id);
            // Use direct slug URL to avoid routing conflicts
            $this->redirect('/' . $resource->slug);
        }

        $this->embargo = $embargo;
        $this->resource = $this->getResource($embargo->object_id);
    }

    public function executeAddException($request)
    {
        $embargoId = $request->getParameter('embargo_id');

        $service = $this->getService();
        $this->embargo = $service->getEmbargo((int)$embargoId);

        if (!$this->embargo) {
            $this->forward404();
        }

        if ($request->isMethod('post')) {
            $this->processAddExceptionForm($request, (int)$embargoId);
            return sfView::NONE;
        }
    }

    protected function processAddExceptionForm(sfWebRequest $request, int $embargoId)
    {

        require_once dirname(__FILE__) . '/../../../lib/Services/EmbargoService.php';
        $now = date('Y-m-d H:i:s');

        DB::table('embargo_exception')->insert([
            'embargo_id' => $embargoId,
            'exception_type' => $request->getParameter('exception_type'),
            'exception_id' => $request->getParameter('exception_id'),
            'ip_range_start' => $request->getParameter('ip_range_start'),
            'ip_range_end' => $request->getParameter('ip_range_end'),
            'valid_from' => $request->getParameter('valid_from') ?: null,
            'valid_until' => $request->getParameter('valid_until') ?: null,
            'created_at' => $now,
        ]);

        $this->redirect(['module' => 'embargo', 'action' => 'view', 'id' => $embargoId]);
    }
}