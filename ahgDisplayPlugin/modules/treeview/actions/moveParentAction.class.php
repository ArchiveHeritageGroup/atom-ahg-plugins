<?php

require_once sfConfig::get('sf_plugins_dir').'/ahgDisplayPlugin/lib/TreeviewMoveRules.php';

use AtomExtensions\Services\AclService;
use AtomFramework\Http\Controllers\AhgController;

/**
 * Archival tree drag and drop to a new parent (#290).
 *
 * POST /:slug/treeViewMoveParent with parent=<path of the new parent's tree node>.
 * The move itself is base AtoM's own: the same arObjectMoveJob the Move form
 * (DefaultMoveAction) starts, which changes parentId, saves (nested set) and
 * updates the search index. This action only adds the checks the drag needs:
 * edit rights on the unit and on both parents, and no move into a descendant.
 */
class treeviewMoveParentAction extends AhgController
{
    public function execute($request)
    {
        $this->getResponse()->setContentType('application/json');

        if (!$request->isMethod('post')) {
            return $this->reply(405, ['error' => 'POST only.']);
        }
        if (!\AtomFramework\Services\CsrfService::validateToken((string) \AtomFramework\Services\CsrfService::getTokenFromRequest())) {
            return $this->reply(403, ['error' => 'The page has expired. Reload it and try again.']);
        }
        if (!$this->getUser()->isAuthenticated()) {
            return $this->reply(403, ['error' => 'Sign in to move units.']);
        }

        $resource = $this->getRoute()->resource;
        if (!$resource instanceof QubitInformationObject) {
            return $this->reply(404, ['error' => 'Not found.']);
        }

        $params = $this->context->routing->parse(Qubit::pathInfo((string) $request->getParameter('parent', '')));
        $target = isset($params['_sf_route']) ? $params['_sf_route']->resource : null;
        if (!$target instanceof QubitInformationObject) {
            return $this->reply(400, ['error' => 'Drop the unit on another unit of description.']);
        }

        $oldParent = $resource->parent;
        $refusal = TreeviewMoveRules::refusal(
            ['id' => $resource->id, 'lft' => $resource->lft, 'rgt' => $resource->rgt, 'parentId' => $resource->parentId],
            ['id' => $target->id, 'lft' => $target->lft, 'rgt' => $target->rgt],
            AclService::check($resource, 'update'),
            // A top-level unit leaves the root: that takes the right to create top-level units.
            null === $oldParent ? false
                : (TreeviewMoveRules::ROOT_ID == $oldParent->id ? AclService::check($oldParent, 'create') : AclService::check($oldParent, 'update')),
            AclService::check($target, 'update')
        );
        if (null !== $refusal) {
            return $this->reply(in_array($refusal, ['rights_node', 'rights_old_parent', 'rights_new_parent'], true) ? 403 : 400, [
                'error' => $this->context->i18n->__(TreeviewMoveRules::message($refusal)),
                'reason' => $refusal,
            ]);
        }

        // Same server-side path as the Move form.
        QubitJob::runJob('arObjectMoveJob', ['objectId' => $resource->id, 'parentId' => $target->id]);

        $this->context->getConfiguration()->loadHelpers(['Url']);

        return $this->reply(200, [
            'success' => $this->context->i18n->__('Move started. The tree shows the new place once the move job has finished.'),
            'jobsUrl' => url_for(['module' => 'jobs', 'action' => 'browse']),
            'targetUrl' => url_for([$target, 'module' => 'informationobject']),
        ]);
    }

    private function reply(int $status, array $body)
    {
        $this->getResponse()->setStatusCode($status);

        return $this->renderText(json_encode($body));
    }
}
