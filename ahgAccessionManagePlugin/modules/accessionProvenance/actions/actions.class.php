<?php

use AtomFramework\Http\Controllers\AhgController;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Provenance review (#259): the archivist accepts, edits or declines the
 * ISAD(G) 3.2.3 and 3.2.4 proposals made from a description's accessions.
 *
 * A module base AtoM does not ship, so nothing of base is shadowed.
 */
class accessionProvenanceActions extends AhgController
{
    public function executeReview($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            \AtomExtensions\Services\AclService::forwardToLoginAction();

            return sfView::NONE;
        }

        $ioId = (int) DB::table('slug')
            ->join('information_object', 'information_object.id', '=', 'slug.object_id')
            ->where('slug.slug', (string) $request->getParameter('slug'))
            ->value('information_object.id');
        $this->resource = $ioId > 1 ? QubitInformationObject::getById($ioId) : null;
        if (null === $this->resource) {
            $this->forward404();
        }

        // Editors and administrators who may edit this description. Checked
        // here as well as in security.yml, so it holds before the config cache
        // picks that file up.
        if (!$this->getUser()->hasCredential(['editor', 'administrator'], false)
            || !\AtomExtensions\Services\AclService::check($this->resource, 'update')) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();

            return sfView::NONE;
        }

        require_once dirname(__DIR__, 3).'/lib/Services/ProvenanceProposalService.php';
        $service = new \AhgAccessionManage\Services\ProvenanceProposalService($this->getUser()->getCulture());

        if ($request->isMethod('post')) {
            $token = \AtomFramework\Services\CsrfService::getTokenFromRequest();
            if (null === $token || !\AtomFramework\Services\CsrfService::validateToken($token)) {
                \AtomExtensions\Services\AclService::forwardToSecureAction();

                return sfView::NONE;
            }

            $userId = (int) $this->getUser()->getUserID();
            try {
                $decision = $service->decide(
                    $ioId,
                    (string) $request->getParameter('field'),
                    (string) $request->getParameter('op'),
                    $request->getParameter('text'),
                    $userId ?: null,
                    DB::table('user')->where('id', $userId)->value('username')
                );
                $this->getUser()->setFlash('notice', $this->context->i18n->__('Proposal %1%.', ['%1%' => $this->context->i18n->__($decision)]));
            } catch (\InvalidArgumentException|\RuntimeException $e) {
                $this->getUser()->setFlash('error', $this->context->i18n->__($e->getMessage()));
            }

            $this->redirect('@accession_provenance_review?slug='.$this->resource->slug);
        }

        $this->installed = $service->installed();
        $this->proposals = $service->proposals($ioId);
        $this->history = $service->history($ioId);
    }
}
