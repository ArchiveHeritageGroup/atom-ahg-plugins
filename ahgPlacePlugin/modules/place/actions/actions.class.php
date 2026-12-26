<?php

use AhgPlacePlugin\Services\PlaceService;
use AtomFramework\Http\Controllers\AhgController;

/**
 * Names, authority link, position and dated hierarchy of one place.
 *
 * Access: config/security.yml (editors and administrators for edit; the RiC-O
 * view is public, like the place page). The ACL check below adds base AtoM's
 * own rule for editing that term. CSRF is enforced by AhgController.
 */
class placeActions extends AhgController
{
    public function executeEdit($request)
    {
        $service = new PlaceService($this->culture());
        $place = $service->placeBySlug((string) $request->getParameter('slug'));
        if (!$place) {
            $this->forward404('Not a place.');
        }
        $term = QubitTerm::getById((int) $place->id);
        if (!$term || !\AtomExtensions\Services\AclService::check($term, 'update')) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }

        $this->candidates = null;
        $this->lookupNotes = [];
        $this->lookupQuery = (string) $place->name;
        $this->error = null;

        if ($request->isMethod('post')) {
            $termId = (int) $place->id;
            $userId = $this->userId();
            $p = $request->getPostParameters();
            // 'language' and 'parent' are read by base AtoM itself, so the form uses other names.
            $p['language'] = $p['name_language'] ?? '';
            $renamed = false;
            $reindex = false;
            $notice = null;

            try {
                switch ((string) ($p['form_action'] ?? '')) {
                    case 'save_name':
                        $other = '' === (string) ($p['other_name_id'] ?? '') ? null : (int) $p['other_name_id'];
                        $renamed = $service->saveName($termId, $other, $p, $userId);
                        $reindex = true;
                        $notice = 'Name saved.';

                        break;

                    case 'delete_name':
                        $service->deleteName($termId, (int) ($p['other_name_id'] ?? 0));
                        $reindex = true;
                        $notice = 'Name removed.';

                        break;

                    case 'make_preferred':
                        $renamed = $service->makePreferred($termId, (int) ($p['other_name_id'] ?? 0), $userId);
                        $reindex = true;
                        $notice = 'Preferred name changed.';

                        break;

                    case 'save_authority':
                        $service->saveAuthority($termId, $p, $userId);
                        $notice = 'Authority link and position saved.';

                        break;

                    case 'lookup':
                        // Shows the matches; nothing is stored until one is accepted.
                        $this->lookupQuery = trim((string) ($p['query'] ?? '')) ?: (string) $place->name;
                        $found = $service->candidates($this->lookupQuery);
                        $this->candidates = $found['candidates'];
                        $this->lookupNotes = $found['notes'];

                        break;

                    case 'accept':
                        $chosen = $service->acceptCandidate(
                            $termId,
                            (string) ($p['query'] ?? ''),
                            (string) ($p['source'] ?? ''),
                            (string) ($p['candidate_id'] ?? ''),
                            $userId
                        );
                        $notice = 'Match accepted: '.$chosen['label'].'.';

                        break;

                    case 'add_parent':
                        $service->addParent($termId, (string) ($p['parent_place'] ?? ''), $p);
                        $notice = 'Dated parent added.';

                        break;

                    case 'delete_parent':
                        $service->deleteParent($termId, (int) ($p['row_id'] ?? 0));
                        $notice = 'Dated parent removed.';

                        break;
                }
            } catch (\InvalidArgumentException $e) {
                $this->error = $e->getMessage();
            }

            if (null === $this->error && null !== $notice) {
                if ($reindex) {
                    $service->reindex($termId, $renamed);
                }
                $this->getUser()->setFlash('notice', $notice);
                $this->redirect('/index.php/place/'.$place->slug.'/names');
            }
        }

        $this->place = $service->place((int) $place->id);
        $this->names = $service->names((int) $place->id);
        $this->authority = $service->authority((int) $place->id);
        $this->hierarchy = $service->hierarchy((int) $place->id);
        $this->types = PlaceService::TYPES;
        $this->response->setTitle('Place names - '.$this->place->name.' - '.$this->response->getTitle());
    }

    public function executeRico($request)
    {
        $service = new PlaceService($this->culture());
        $place = $service->placeBySlug((string) $request->getParameter('slug'));
        if (!$place) {
            $this->forward404('Not a place.');
        }
        $base = (string) sfConfig::get('app_siteBaseUrl', '') ?: $request->getUriPrefix();
        $this->getResponse()->setContentType('application/ld+json');

        return $this->renderText(json_encode(
            $service->rico((int) $place->id, $base),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ));
    }
}
