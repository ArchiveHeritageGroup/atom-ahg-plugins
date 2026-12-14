<?php

use AhgSiteRecordPlugin\Listeners\LocalityFieldRedactor;
use AhgSiteRecordPlugin\Listeners\SiteNameGuard;
use AhgSiteRecordPlugin\Services\LocalityVisibilityService;
use AhgSiteRecordPlugin\Services\SiteRecordService;
use AtomExtensions\Services\AhgSettingsService;
use AtomFramework\Http\Controllers\AhgController;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Site record CRUD.
 *
 * Access is declared in config/security.yml - browse and view for contributors
 * upward, edit for editors, delete for administrators only. CSRF is enforced by
 * AhgController::preExecute().
 *
 * Nothing here reads a coordinate. Actions call SiteRecordService::present*(),
 * which returns a record whose raw locality columns have been removed and
 * replaced with a resolved `locality` structure.
 */
class siteRecordActions extends AhgController
{
    private SiteRecordService $service;

    public function boot(): void
    {
        $this->service = new SiteRecordService();
    }

    public function executeBrowse($request)
    {
        $result = $this->service->repository()->browse(
            [
                'q' => trim((string) $request->getParameter('q', '')),
                'region' => $request->getParameter('region'),
                'sort' => $request->getParameter('sort'),
            ],
            (int) $request->getParameter('page', 1)
        );

        // Resolved before the template sees them, so a browse listing cannot leak
        // an exact position through a column nobody thought about.
        $this->records = $this->service->presentMany($result['rows']);
        $this->total = $result['total'];
        $this->page = $result['page'];
        $this->perPage = $result['perPage'];
        $this->q = $request->getParameter('q', '');
        $this->region = $request->getParameter('region');
        $this->regionChoices = $this->service->choices('site_region');
        $this->service_ = $this->service;
    }

    public function executeView($request)
    {
        $id = (int) $request->getParameter('id');
        $this->record = $this->service->findForDisplay($id);

        if (!$this->record) {
            $this->forward404('No such site record.');

            return;
        }

        $this->actor = $this->service->repository()->actor((int) $this->record->actor_id);
        $this->attributes = $this->service->attributesByTaxonomy($id);
        $this->recorders = $this->service->repository()->recorders($id);
        $this->service_ = $this->service;
    }

    public function executeEdit($request)
    {
        $id = $request->getParameter('id') ? (int) $request->getParameter('id') : null;

        if (null !== $id) {
            $raw = $this->service->repository()->find($id);
            if (!$raw) {
                $this->forward404('No such site record.');

                return;
            }
            $actorId = (int) $raw->actor_id;
        } else {
            $actorId = (int) $request->getParameter('actorId');
            $raw = $this->service->repository()->findByActor($actorId);

            // One site record per authority record. Arriving at "add" for an actor
            // that already has one is an edit, not a duplicate.
            if ($raw) {
                $this->redirect('/site-record/'.$raw->id.'/edit');

                return;
            }
        }

        $this->actor = $this->service->repository()->actor($actorId);

        if (!$this->actor) {
            $this->forward404('No such authority record.');

            return;
        }

        if ($request->isMethod('post')) {
            $savedId = $this->service->save(
                $id,
                $actorId,
                $request->getParameterHolder()->getAll(),
                $this->getUserId()
            );

            $this->redirect('/site-record/'.$savedId);

            return;
        }

        // The edit form is for editors, who hold clearance, so it shows the exact
        // values - but it is still resolved through the service rather than read
        // raw, so an editor who somehow lacks clearance sees the coarsened value
        // instead of the true one.
        $this->record = $this->service->present($raw);
        $this->attributes = $raw ? $this->service->attributesByTaxonomy((int) $raw->id) : [];
        $this->recorders = $raw ? $this->service->repository()->recorders((int) $raw->id) : [];
        $this->service_ = $this->service;
    }

    /**
     * Delete. POST only, administrator only, CSRF enforced.
     *
     * The legacy application deleted on a bare GET with no token and no auth, so
     * anything that followed the link - a crawler, a link checker, a prefetch -
     * destroyed field observations that cannot be recollected without revisiting
     * the site.
     */
    public function executeDelete($request)
    {
        if (!$request->isMethod('post')) {
            $this->forward404('Delete requires POST.');

            return;
        }

        $id = (int) $request->getParameter('id');
        $record = $this->service->repository()->find($id);

        if (!$record) {
            $this->forward404('No such site record.');

            return;
        }

        $actorId = (int) $record->actor_id;
        $this->service->repository()->delete($id);

        $this->redirect('/site-record?deleted='.$actorId);
    }

    /** Tick box for showing codes instead of site names, and the names that stay visible. */
    public function executeSettings($request)
    {
        if ($request->isMethod('post')) {
            $tick = static fn (string $name) => '1' === (string) $request->getParameter($name) ? '1' : '0';
            $list = static fn (string $name) => implode('; ', SiteNameGuard::names((string) $request->getParameter($name, '')));
            $ids = $missing = [];
            foreach (SiteNameGuard::names(str_replace(',', "\n", (string) $request->getParameter('readers', ''))) as $who) {
                $id = DB::table('user')->where('email', $who)->orWhere('username', $who)->value('id');
                $id ? $ids[] = (int) $id : $missing[] = $who;
            }
            $ok = SiteNameGuard::save([
                SiteNameGuard::SETTING => $tick('restricted'),
                SiteNameGuard::PUBLIC_SETTING => $list('names_public'),
                SiteNameGuard::SEARCH_SETTING => $tick('searchable'),
                SiteNameGuard::PLACES_HIDDEN_SETTING => $tick('places_restricted'),
                SiteNameGuard::PLACES_SETTING => $list('places_public'),
                LocalityFieldRedactor::SETTING => $tick('directions_hidden'),
                LocalityVisibilityService::READERS_SETTING => implode(',', array_unique($ids)),
            ]);
            $this->redirect('/site-record/settings?saved='.($ok ? 1 : 0).($missing ? '&missing='.urlencode(implode(', ', $missing)) : ''));

            return;
        }

        $this->saved = $request->getParameter('saved');
        $this->restricted = SiteNameGuard::enabled();
        $this->namesPublic = str_replace('; ', "\n", (string) AhgSettingsService::get(SiteNameGuard::PUBLIC_SETTING, ''));
        $this->missing = (string) $request->getParameter('missing', '');
        $this->searchable = '1' === SiteNameGuard::setting(SiteNameGuard::SEARCH_SETTING);
        $this->placesRestricted = '1' === SiteNameGuard::setting(SiteNameGuard::PLACES_HIDDEN_SETTING);
        $this->directionsHidden = LocalityFieldRedactor::enabled();
        $this->placesPublic = implode("\n", SiteNameGuard::publicPlaces());
        $ids = array_filter(explode(',', SiteNameGuard::setting(LocalityVisibilityService::READERS_SETTING)));
        $this->readers = implode("\n", DB::table('user')->whereIn('id', $ids)->orderBy('email')->selectRaw("COALESCE(NULLIF(email, ''), username) as who")->pluck('who')->all());
        [$this->siteCount, $this->uncoded] = SiteNameGuard::summary();
    }

    private function getUserId(): ?int
    {
        try {
            $user = $this->getUser();

            return $user && $user->isAuthenticated() ? (int) $user->getAttribute('user_id') : null;
        } catch (\Throwable $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            return null;
        }
    }
}
