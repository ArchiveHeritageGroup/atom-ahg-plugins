<?php
use AtomFramework\Http\Controllers\AhgController;
use Illuminate\Database\Capsule\Manager as DB;

// Load AhgAccessGate for embargo checks
require_once sfConfig::get('sf_plugins_dir') . '/ahgCorePlugin/lib/Access/AhgAccessGate.php';

class galleryIndexAction extends AhgController
{
    public function execute($request)
    {
        if (\AtomExtensions\Database\DatabaseBootstrap::getCapsule() === null) {
            \AtomExtensions\Database\DatabaseBootstrap::initializeFromAtom();
        }

        $slug = $request->getParameter('slug');

        if (!$slug) {
            $this->forward404();
        }

        // Sector module has no XML/EAD/DC templates - bail on non-HTML format requests
        // (typically bot crawls of legacy AtoM-style ?sf_format=xml URLs)
        $format = $request->getParameter('sf_format');
        if (null !== $format && '' !== $format && 'html' !== $format) {
            $this->forward404();
        }

        // Load resource using Laravel
        $resourceQuery = DB::table('information_object as io')
            ->join('information_object_i18n as ioi', function($j) {
                $j->on('io.id', '=', 'ioi.id')->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->leftJoin('term as t', 'io.level_of_description_id', '=', 't.id')
            ->leftJoin('term_i18n as ti', function($j) {
                $j->on('t.id', '=', 'ti.id')->where('ti.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->join('slug as s', 'io.id', '=', 's.object_id')
            ->where('s.slug', $slug);

        // #184: an anonymous visitor must not view a DRAFT gallery record by slug.
        // Require published status (type 158 / status_id 160) for guests; staff
        // (any authed user) may view drafts.
        if (!$this->getUser()->isAuthenticated()) {
            $resourceQuery->whereExists(function ($sub) {
                $sub->selectRaw('1')->from('status')
                    ->whereColumn('status.object_id', 'io.id')
                    ->where('status.type_id', 158)
                    ->where('status.status_id', 160);
            });
        }

        $this->resource = $resourceQuery
            ->select(
                'io.id',
                'io.identifier',
                'io.parent_id',
                'io.repository_id',
                'io.level_of_description_id',
                'ioi.title',
                'ioi.scope_and_content',
                'ioi.extent_and_medium',
                'ti.name as level_name',
                's.slug'
            )
            ->first();

        if (!$this->resource) {
            $this->forward404();
        }

        if ($this->resource->id == 1) {
            $this->forward404();
        }
        // #252: a draft is for staff, not any signed-in account.
        if (!\AtomExtensions\Services\Search\SearchAccessFilterService::getInstance()->viewerMaySeeDraftState((int) $this->resource->id)) {
            $this->forward404();
        }

        // Load gallery data from property
        $prop = DB::table('property as p')
            ->join('property_i18n as pi', function($j) {
                $j->on('p.id', '=', 'pi.id')->where('pi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->where('p.object_id', $this->resource->id)
            ->where('p.name', 'galleryData')
            ->select('pi.value')
            ->first();

        $this->galleryData = $prop ? (json_decode($prop->value, true) ?: []) : [];

        // Look up work_type term name if it is an ID
        if (isset($this->galleryData['work_type']) && is_numeric($this->galleryData['work_type'])) {
            $workTypeTerm = DB::table('term_i18n')
                ->where('id', $this->galleryData['work_type'])
                ->where('culture', \AtomExtensions\Helpers\CultureHelper::getCulture())
                ->value('name');
            if ($workTypeTerm) {
                $this->galleryData['work_type_name'] = $workTypeTerm;
            }
        }
        $this->creatorName = null;
        $creator = DB::table('event as e')
            ->join('actor_i18n as ai', function($j) {
                $j->on('e.actor_id', '=', 'ai.id')->where('ai.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->where('e.object_id', $this->resource->id)
            ->where('e.type_id', 111)
            ->select('ai.authorized_form_of_name')
            ->first();
        if ($creator) {
            $this->creatorName = $creator->authorized_form_of_name;
        }

        // Check digital object
        $this->digitalObject = DB::table('digital_object')
            ->where('object_id', $this->resource->id)
            ->first();

        // Get derivatives
        $this->derivatives = [];
        if ($this->digitalObject) {
            $this->derivatives = DB::table('digital_object as d')
                ->leftJoin('term_i18n as ti', function($j) {
                    $j->on('d.usage_id', '=', 'ti.id')->where('ti.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
                })
                ->where('d.parent_id', $this->digitalObject->id)
                ->select('d.*', 'ti.name as usage_name')
                ->get()
                ->all();
        }

        // Check permissions
        $this->canEdit = $this->getUser()->isAuthenticated();
        
        // Resource already loaded via Laravel - use for ACL components
        $this->qubitResource = QubitInformationObject::getById($this->resource->id);
        
        // Check embargo access
        if (!\AhgCore\Access\AhgAccessGate::canView($this->resource->id, $this)) {
            return sfView::NONE;
        }

        // Load item physical location
        $locRepoPath = sfConfig::get('sf_root_dir') . '/atom-framework/src/Repositories/ItemPhysicalLocationRepository.php';
        if (file_exists($locRepoPath)) {
            require_once $locRepoPath;
        }
        $locRepo = new \AtomFramework\Repositories\ItemPhysicalLocationRepository();
        $this->itemLocation = $locRepo->getLocationWithContainer($this->resource->id) ?? [];

        $this->loadRelatedRecords((int) $this->resource->id);
    }

    /**
     * Read-only panels fed by other plugins: exhibitions, loans, accessions and
     * extended rights. Each is guarded by a table check, so a site without the
     * owning plugin simply shows nothing.
     */
    protected function loadRelatedRecords(int $id): void
    {
        require_once sfConfig::get('sf_plugins_dir') . '/ahgGalleryPlugin/lib/Services/GalleryService.php';

        $user = $this->getUser();
        $isAuthenticated = $user->isAuthenticated();
        $isStaff = $isAuthenticated && $user->hasCredential(['administrator', 'editor'], false);
        $culture = \AtomExtensions\Helpers\CultureHelper::getCulture();
        $plugins = sfProjectConfiguration::getActive()->getPlugins();

        // Exhibited in (ahgExhibitionPlugin). The exhibition module is staff-only,
        // so visitors get plain text and only exhibitions that have opened.
        $this->exhibitions = [];
        $this->exhibitionLinks = $isStaff && in_array('ahgExhibitionPlugin', $plugins);
        if (GalleryService::hasTable('exhibition') && GalleryService::hasTable('exhibition_object')) {
            $q = DB::table('exhibition_object as eo')
                ->join('exhibition as e', 'e.id', '=', 'eo.exhibition_id')
                ->where('eo.information_object_id', $id)
                ->select('e.id', 'e.title', 'e.slug', 'e.status', 'e.opening_date', 'e.closing_date',
                    'e.venue_name', 'eo.display_start_date', 'eo.display_end_date')
                ->orderByRaw('e.opening_date IS NULL, e.opening_date DESC')
                ->orderBy('e.id', 'desc');
            if (!$isStaff) {
                $q->whereIn('e.status', ['open', 'closing', 'closed', 'archived']);
            }
            $this->exhibitions = $q->get()->unique('id')->values()->all();
        }

        // Loans (ahgLoanPlugin) - loan details are staff information.
        $this->loans = [];
        $this->loanLinks = in_array('ahgLoanPlugin', $plugins);
        if ($isStaff && GalleryService::hasTable('ahg_loan') && GalleryService::hasTable('ahg_loan_object')) {
            $this->loans = DB::table('ahg_loan_object as lo')
                ->join('ahg_loan as l', 'l.id', '=', 'lo.loan_id')
                ->where('lo.information_object_id', $id)
                ->select('l.id', 'l.loan_number', 'l.loan_type', 'l.title', 'l.partner_institution',
                    'l.start_date', 'l.end_date', 'l.return_date', 'l.status')
                ->orderBy('l.start_date', 'desc')
                ->orderBy('l.id', 'desc')
                ->get()
                ->map(function ($l) {
                    // Current = the work has actually gone out or come in and
                    // is not back yet; a draft or a request is not a loan yet.
                    $l->is_current = '' !== (string) $l->status
                        && !in_array($l->status, GalleryService::LOAN_FINISHED_STATUSES, true)
                        && !in_array($l->status, GalleryService::LOAN_PENDING_STATUSES, true);

                    return $l;
                })
                ->sortByDesc('is_current')
                ->values()
                ->all();
        }

        // Accessions (base relation, same rule as the base accession area:
        // signed-in users only).
        $this->accessions = [];
        if ($isAuthenticated) {
            $this->accessions = DB::table('relation as r')
                ->join('accession as a', 'a.id', '=', 'r.object_id')
                ->leftJoin('accession_i18n as ai', function ($j) use ($culture) {
                    $j->on('ai.id', '=', 'a.id')->where('ai.culture', '=', $culture);
                })
                ->leftJoin('slug as s', 's.object_id', '=', 'a.id')
                ->where('r.subject_id', $id)
                ->where('r.type_id', QubitTerm::ACCESSION_ID)
                ->select('a.id', 'a.identifier', 'a.date', 'ai.title', 's.slug')
                ->orderBy('a.date')
                ->get()
                ->all();
        }

        // Extended rights (ahgExtendedRightsPlugin), the same sources as its
        // rightsDisplay component; public, as on the standard description page.
        $this->extRights = null;
        if (in_array('ahgExtendedRightsPlugin', $plugins)) {
            $rights = ['statement' => null, 'cc' => null, 'tk' => []];
            if (GalleryService::hasTable('object_rights_statement')) {
                $rights['statement'] = DB::table('object_rights_statement as ors')
                    ->join('rights_statement as rs', 'rs.id', '=', 'ors.rights_statement_id')
                    ->leftJoin('rights_statement_i18n as rsi', function ($j) use ($culture) {
                        $j->on('rsi.rights_statement_id', '=', 'rs.id')->whereIn('rsi.culture', [$culture, 'en']);
                    })
                    ->where('ors.object_id', $id)
                    ->orderByRaw('rsi.culture = ? DESC', [$culture])
                    ->select('rs.code', 'rs.uri', 'rs.icon_filename', 'rsi.name', 'rsi.definition')
                    ->first();
            }
            if (GalleryService::hasTable('extended_rights')) {
                $rights['cc'] = DB::table('extended_rights as er')
                    ->join('rights_cc_license as cc', 'cc.id', '=', 'er.creative_commons_license_id')
                    ->leftJoin('rights_cc_license_i18n as cci', function ($j) use ($culture) {
                        $j->on('cci.id', '=', 'cc.id')->whereIn('cci.culture', [$culture, 'en']);
                    })
                    ->where('er.object_id', $id)
                    ->orderByDesc('er.is_primary')
                    ->orderByDesc('er.id')
                    ->orderByRaw('cci.culture = ? DESC', [$culture])
                    ->select('cc.code', 'cc.uri', 'cci.name', 'er.rights_holder', 'er.rights_date', 'er.expiry_date')
                    ->first();
            }
            // TK Labels are shown by the ICIP plugin when it is enabled (same rule
            // as the extended rights display).
            if (GalleryService::hasTable('rights_object_tk_label') && !in_array('ahgICIPPlugin', $plugins)) {
                $rights['tk'] = DB::table('rights_object_tk_label as otk')
                    ->join('rights_tk_label as tk', 'tk.id', '=', 'otk.tk_label_id')
                    ->leftJoin('rights_tk_label_i18n as tki', function ($j) use ($culture) {
                        $j->on('tki.id', '=', 'tk.id')->where('tki.culture', '=', $culture);
                    })
                    ->where('otk.object_id', $id)
                    ->select('tk.code', 'tk.uri', 'tk.color', 'tk.category', 'tki.name', 'otk.community_name')
                    ->get()
                    ->unique('code')
                    ->values()
                    ->all();
            }
            if ($rights['statement'] || $rights['cc'] || $rights['tk']) {
                $this->extRights = $rights;
            }
        }
    }
}
