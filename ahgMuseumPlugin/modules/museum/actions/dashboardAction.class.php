<?php

use AtomFramework\Http\Controllers\AhgController;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Museum Dashboard Action
 *
 * Displays museum collection statistics and quick actions.
 *
 * @author Johan Pieterse <johan@theahg.co.za>
 */
class museumDashboardAction extends AhgController
{
    public function execute($request)
    {
        // #184: staff overview (recent items incl. drafts + stats); had no auth.
        if (!$this->getUser()->isAuthenticated()) {
            $this->forward('admin', 'secure');
        }

        if (\AtomExtensions\Database\DatabaseBootstrap::getCapsule() === null) {
            \AtomExtensions\Database\DatabaseBootstrap::initializeFromAtom();
        }

        $museumTermId = \AtomFramework\Helpers\DisplayStandardHelper::getTermIdByCode('museum');

        // Get museum items count
        $this->totalItems = DB::table('information_object')
            ->where('display_standard_id', $museumTermId)
            ->count();

        // Get recent museum items
        $this->recentItems = DB::table('information_object as io')
            ->join('information_object_i18n as ioi', function ($j) {
                $j->on('io.id', '=', 'ioi.id')->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->join('slug as s', 'io.id', '=', 's.object_id')
            ->leftJoin('digital_object as do', 'io.id', '=', 'do.object_id')
            ->where('io.display_standard_id', $museumTermId)
            ->orderBy('io.id', 'desc')
            ->limit(10)
            ->select('io.id', 'io.identifier', 'ioi.title', 's.slug', 'do.id as digital_object_id')
            ->get()
            ->all();

        // Count items with digital objects
        $this->itemsWithMedia = DB::table('information_object as io')
            ->join('digital_object as do', 'io.id', '=', 'do.object_id')
            ->where('io.display_standard_id', $museumTermId)
            ->count();

        // Get condition statistics (handle missing table gracefully)
        $this->itemsWithCondition = 0;
        try {
            // spectrum_procedure never existed; the condition is recorded on
            // museum_metadata (this plugin's table).
            if (DB::schema()->hasTable('museum_metadata')) {
                $this->itemsWithCondition = DB::table('museum_metadata as mm')
                    ->join('information_object as io', 'mm.object_id', '=', 'io.id')
                    ->where('io.display_standard_id', $museumTermId)
                    ->where(function ($q) {
                        $q->where('mm.condition_term', '!=', '')
                            ->orWhereNotNull('mm.condition_date');
                    })
                    ->count();
            }
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // Table doesn't exist, keep default 0
        }

        // Get work type statistics (handle missing table gracefully)
        $this->workTypeStats = [];
        try {
            // museum_metadata (this plugin's table) keeps the work type as text.
            if (DB::schema()->hasTable('museum_metadata')) {
                $this->workTypeStats = DB::table('museum_metadata as mo')
                    ->join('information_object as io', 'mo.object_id', '=', 'io.id')
                    ->where('io.display_standard_id', $museumTermId)
                    ->whereNotNull('mo.work_type')
                    ->where('mo.work_type', '!=', '')
                    ->groupBy('mo.work_type')
                    ->select('mo.work_type as work_type', DB::raw('COUNT(*) as count'))
                    ->orderByDesc('count')
                    ->limit(5)
                    ->get()
                    ->all();
            }
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // Table doesn't exist, keep default empty
        }

        // Get provenance count (handle missing table gracefully)
        $this->itemsWithProvenance = 0;
        try {
            // cco_provenance never existed; provenance is kept on museum_metadata.
            if (DB::schema()->hasTable('museum_metadata')) {
                $this->itemsWithProvenance = DB::table('museum_metadata as mm')
                    ->join('information_object as io', 'mm.object_id', '=', 'io.id')
                    ->where('io.display_standard_id', $museumTermId)
                    ->where(function ($q) {
                        $q->where('mm.provenance', '!=', '')
                            ->orWhere('mm.provenance_text', '!=', '');
                    })
                    ->distinct()
                    ->count('mm.object_id');
            }
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // Table doesn't exist, keep default 0
        }
    }
}
