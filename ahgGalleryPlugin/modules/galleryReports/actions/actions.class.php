<?php

use AtomFramework\Http\Controllers\AhgController;
/**
 * Gallery Reports Module
 * Reports for exhibitions, artists, loans, valuations, and facilities
 */

use Illuminate\Database\Capsule\Manager as DB;

class galleryReportsActions extends AhgController
{
    protected function checkAccess()
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->forward('admin', 'secure');
        }
    }

    protected function galleryService(): GalleryService
    {
        require_once sfConfig::get('sf_plugins_dir') . '/ahgGalleryPlugin/lib/Services/GalleryService.php';

        return new GalleryService();
    }

    public function executeIndex($request)
    {
        $this->checkAccess();
        
        // Dashboard stats - using unified exhibition table from ahgExhibitionPlugin
        $this->stats = [
            'exhibitions' => [
                'total' => DB::table('exhibition')->count(),
                'open' => DB::table('exhibition')->where('status', 'open')->count(),
                'planning' => DB::table('exhibition')->where('status', 'planning')->count(),
                'upcoming' => DB::table('exhibition')
                    ->where('opening_date', '>', date('Y-m-d'))
                    ->whereNotIn('status', ['cancelled', 'canceled'])
                    ->count(),
            ],
            'artists' => [
                'total' => DB::table('gallery_artist')->count(),
                'represented' => DB::table('gallery_artist')->where('represented', 1)->count(),
                'active' => DB::table('gallery_artist')->where('is_active', 1)->count(),
            ],
            // Real loans live in ahgLoanPlugin (ahg_loan / ahg_loan_object).
            'loans' => $this->galleryService()->getLoanStats(),
            'valuations' => [
                'total' => DB::table('gallery_valuation')->count(),
                'current' => DB::table('gallery_valuation')->where('is_current', 1)->count(),
                'totalValue' => DB::table('gallery_valuation')->where('is_current', 1)->sum('value_amount'),
                'expiringSoon' => DB::table('gallery_valuation')
                    ->where('is_current', 1)
                    ->where('valid_until', '<=', date('Y-m-d', strtotime('+90 days')))
                    ->where('valid_until', '>=', date('Y-m-d'))
                    ->count(),
            ],
        ];
        // Item count, total current value (latest valuation per object) and last valuation date
        $this->valueSummary = $this->galleryService()->getValueSummary();
    }

    public function executeExhibitions($request)
    {
        $this->checkAccess();

        $status = $request->getParameter('status');
        $type = $request->getParameter('type');
        $year = $request->getParameter('year');
        $dateFrom = $request->getParameter('date_from');
        $dateTo = $request->getParameter('date_to');

        // Use unified exhibition table from ahgExhibitionPlugin
        $query = DB::table('exhibition as e')
            ->leftJoin('exhibition_venue as v', 'e.venue_id', '=', 'v.id')
            ->select(
                'e.*',
                // Most exhibitions carry a free-text venue_name and no venue_id; selecting
                // v.name alone overwrote it with NULL and the report showed "-".
                DB::raw('COALESCE(v.name, e.venue_name) as venue_name'),
                DB::raw('(SELECT COUNT(*) FROM exhibition_object WHERE exhibition_id = e.id) as object_count')
            );

        if ($status) {
            $query->where('e.status', $status);
        }
        if ($type) {
            $query->where('e.exhibition_type', $type);
        }
        if ($year) {
            $query->whereYear('e.opening_date', $year);
        }
        if ($dateFrom) {
            $query->where('e.opening_date', '>=', $dateFrom);
        }
        if ($dateTo) {
            $query->where('e.closing_date', '<=', $dateTo);
        }

        $this->exhibitions = $query->orderBy('e.opening_date', 'desc')->get()->toArray();

        $this->filters = compact('status', 'type', 'year', 'dateFrom', 'dateTo');
        $this->statuses = ['concept', 'planning', 'preparation', 'installation', 'open', 'closing', 'closed', 'archived', 'canceled'];
        $this->types = ['permanent', 'temporary', 'traveling', 'online', 'pop_up'];
        $this->years = DB::table('exhibition')
            ->selectRaw('DISTINCT YEAR(opening_date) as year')
            ->whereNotNull('opening_date')
            ->orderBy('year', 'desc')
            ->pluck('year')
            ->toArray();
    }

    public function executeArtists($request)
    {
        $this->checkAccess();
        
        $represented = $request->getParameter('represented');
        $nationality = $request->getParameter('nationality');
        $artistType = $request->getParameter('artist_type');
        $active = $request->getParameter('active');
        
        $query = DB::table('gallery_artist as a')
            ->select(
                'a.*',
                DB::raw('(SELECT COUNT(*) FROM gallery_artist_exhibition_history WHERE artist_id = a.id) as exhibition_count')
            );
        
        if ($represented !== null && $represented !== '') {
            $query->where('a.represented', (int)$represented);
        }
        if ($nationality) {
            $query->where('a.nationality', $nationality);
        }
        if ($artistType) {
            $query->where('a.artist_type', $artistType);
        }
        if ($active !== null && $active !== '') {
            $query->where('a.is_active', (int)$active);
        }
        
        $this->artists = $query->orderBy('a.display_name')->get()->toArray();
        
        $this->filters = compact('represented', 'nationality', 'artistType', 'active');
        $this->nationalities = DB::table('gallery_artist')
            ->whereNotNull('nationality')
            ->distinct()
            ->orderBy('nationality')
            ->pluck('nationality')
            ->toArray();
        $this->artistTypes = ['individual', 'collective', 'studio', 'anonymous'];
    }

    public function executeLoans($request)
    {
        $this->checkAccess();

        $loanType = $request->getParameter('loan_type');
        $status = $request->getParameter('status');
        $year = $request->getParameter('year');
        $overdue = $request->getParameter('overdue');

        $this->loanTypes = ['in', 'out'];
        $this->statuses = [];
        $this->years = [];
        $this->loans = [];
        $this->summary = ['totalInsuranceValue' => 0, 'totalLoanFees' => 0, 'overdueCount' => 0];
        $this->filters = compact('loanType', 'status', 'year', 'overdue');

        $service = $this->galleryService();
        if (!GalleryService::hasTable('ahg_loan') || !GalleryService::hasTable('ahg_loan_object')) {
            return;
        }
        $finished = GalleryService::LOAN_FINISHED_STATUSES;
        $pending = GalleryService::LOAN_PENDING_STATUSES;
        $overdueScope = function ($q) use ($finished, $pending) {
            return $q->where('l.end_date', '<', date('Y-m-d'))
                ->whereNotIn('l.status', $finished)
                ->whereNotIn('l.status', $pending);
        };

        // Loans from ahgLoanPlugin that are gallery-sector or include a gallery item
        $query = $service->galleryLoansQuery()
            ->select(
                'l.*',
                DB::raw('(SELECT COUNT(*) FROM ahg_loan_object WHERE loan_id = l.id) as object_count'),
                DB::raw('DATEDIFF(l.end_date, CURDATE()) as days_remaining')
            );
        if ($loanType) {
            $query->where('l.loan_type', $loanType);
        }
        if ($status) {
            $query->where('l.status', $status);
        }
        if ($year) {
            $query->whereYear('l.start_date', (int) $year);
        }
        if ($overdue) {
            $overdueScope($query);
        }

        $this->loans = array_map(function ($l) use ($finished, $pending) {
            $l->is_active = !in_array($l->status, $finished, true) && !in_array($l->status, $pending, true);

            return $l;
        }, $query->orderBy('l.start_date', 'desc')->orderBy('l.id', 'desc')->get()->all());

        $this->statuses = $service->galleryLoansQuery()->distinct()->orderBy('l.status')->pluck('l.status')->all();
        $this->years = $service->galleryLoansQuery()
            ->selectRaw('DISTINCT YEAR(l.start_date) as year')
            ->whereNotNull('l.start_date')
            ->orderBy('year', 'desc')
            ->pluck('year')
            ->all();

        $this->summary = [
            'totalInsuranceValue' => $service->galleryLoansQuery()->sum('l.insurance_value'),
            'totalLoanFees' => $service->galleryLoansQuery()->sum('l.loan_fee'),
            'overdueCount' => $overdueScope($service->galleryLoansQuery())->count(),
        ];
    }

    public function executeValuations($request)
    {
        $this->checkAccess();
        
        $valuationType = $request->getParameter('valuation_type');
        $current = $request->getParameter('current');
        $expiring = $request->getParameter('expiring');
        $minValue = $request->getParameter('min_value');
        $maxValue = $request->getParameter('max_value');
        
        $query = DB::table('gallery_valuation as v')
            ->leftJoin('information_object_i18n as ioi', function($join) {
                $join->on('v.object_id', '=', 'ioi.id')->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->select('v.*', 'ioi.title as object_title');
        
        if ($valuationType) {
            $query->where('v.valuation_type', $valuationType);
        }
        if ($current !== null && $current !== '') {
            $query->where('v.is_current', (int)$current);
        }
        if ($expiring) {
            $query->where('v.valid_until', '<=', date('Y-m-d', strtotime('+90 days')))
                  ->where('v.valid_until', '>=', date('Y-m-d'))
                  ->where('v.is_current', 1);
        }
        if ($minValue) {
            $query->where('v.value_amount', '>=', $minValue);
        }
        if ($maxValue) {
            $query->where('v.value_amount', '<=', $maxValue);
        }
        
        $this->valuations = $query->orderBy('v.valuation_date', 'desc')->get()->toArray();
        
        $this->filters = compact('valuationType', 'current', 'expiring', 'minValue', 'maxValue');
        $this->valuationTypes = ['insurance', 'market', 'replacement', 'auction_estimate', 'probate', 'donation'];
        
        // Latest valuation per object: drives the total current value and the "Latest" marker
        $service = $this->galleryService();
        $this->valueSummary = $service->getValueSummary();
        $this->latestIds = array_map(function ($v) {
            return (int) $v->id;
        }, array_values($service->getLatestValuations()));

        // Summary
        $this->summary = [
            'totalCurrentValue' => DB::table('gallery_valuation')->where('is_current', 1)->sum('value_amount'),
            'avgValue' => DB::table('gallery_valuation')->where('is_current', 1)->avg('value_amount'),
            'byType' => DB::table('gallery_valuation')
                ->where('is_current', 1)
                ->select('valuation_type', DB::raw('COUNT(*) as count'), DB::raw('SUM(value_amount) as total'))
                ->groupBy('valuation_type')
                ->get()
                ->toArray(),
        ];
    }

    public function executeFacilityReports($request)
    {
        $this->checkAccess();
        
        $approved = $request->getParameter('approved');
        $reportType = $request->getParameter('report_type');
        
        $query = DB::table('gallery_facility_report as f')
            ->leftJoin('gallery_loan as l', 'f.loan_id', '=', 'l.id')
            ->select('f.*', 'l.loan_number', 'l.institution_name as loan_institution');
        
        if ($approved !== null && $approved !== '') {
            $query->where('f.approved', (int)$approved);
        }
        if ($reportType) {
            $query->where('f.report_type', $reportType);
        }
        
        $this->reports = $query->orderBy('f.created_at', 'desc')->get()->toArray();
        
        $this->filters = compact('approved', 'reportType');
        
        // Compliance summary
        $this->compliance = [
            'withFireDetection' => DB::table('gallery_facility_report')->where('fire_detection', 1)->count(),
            'withClimateControl' => DB::table('gallery_facility_report')->where('climate_controlled', 1)->count(),
            'with24hrSecurity' => DB::table('gallery_facility_report')->where('security_24hr', 1)->count(),
            'withTrainedHandlers' => DB::table('gallery_facility_report')->where('trained_handlers', 1)->count(),
        ];
    }

    public function executeSpaces($request)
    {
        $this->checkAccess();
        
        $this->spaces = DB::table('gallery_space as s')
            ->leftJoin('gallery_venue as v', 's.venue_id', '=', 'v.id')
            ->select('s.*', 'v.name as venue_name')
            ->where('s.is_active', 1)
            ->orderBy('v.name')
            ->orderBy('s.name')
            ->get()
            ->toArray();
        
        $this->summary = [
            'totalSpaces' => count($this->spaces),
            'totalArea' => DB::table('gallery_space')->where('is_active', 1)->sum('area_sqm'),
            'totalWallLength' => DB::table('gallery_space')->where('is_active', 1)->sum('wall_length_m'),
            'climateControlled' => DB::table('gallery_space')->where('is_active', 1)->where('climate_controlled', 1)->count(),
        ];
    }

    public function executeExportCsv($request)
    {
        $this->checkAccess();
        
        $report = $request->getParameter('report');
        $data = [];
        $filename = 'gallery_report_' . date('Y-m-d') . '.csv';
        
        switch ($report) {
            case 'exhibitions':
                // Use unified exhibition table from ahgExhibitionPlugin
                $data = DB::table('exhibition')->get()->toArray();
                $filename = 'exhibitions_' . date('Y-m-d') . '.csv';
                break;
            case 'artists':
                $data = DB::table('gallery_artist')->get()->toArray();
                $filename = 'gallery_artists_' . date('Y-m-d') . '.csv';
                break;
            case 'loans':
                // The real loans (ahgLoanPlugin), gallery scope
                $data = GalleryService::hasTable('ahg_loan') && GalleryService::hasTable('ahg_loan_object')
                    ? $this->galleryService()->galleryLoansQuery()
                        ->select('l.*', DB::raw('(SELECT COUNT(*) FROM ahg_loan_object WHERE loan_id = l.id) as object_count'))
                        ->orderBy('l.start_date', 'desc')->orderBy('l.id', 'desc')
                        ->get()->toArray()
                    : [];
                $filename = 'gallery_loans_' . date('Y-m-d') . '.csv';
                break;
            case 'valuations':
                $data = DB::table('gallery_valuation')->get()->toArray();
                $filename = 'gallery_valuations_' . date('Y-m-d') . '.csv';
                break;
        }
        
        $this->getResponse()->setContentType('text/csv');
        $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="' . $filename . '"');
        
        $output = fopen('php://output', 'w');
        
        if (!empty($data)) {
            // Headers
            fputcsv($output, array_keys((array)$data[0]));
            // Data
            foreach ($data as $row) {
                // Zero dates (0000-00-00) are written blank, like NULL
                $row = array_map(function ($v) {
                    return (is_string($v) && 0 === strpos($v, '0000-00-00')) ? '' : $v;
                }, (array) $row);
                fputcsv($output, $row);
            }
        }
        
        fclose($output);
        
        return sfView::NONE;
    }

    /**
     * Gallery items as an Excel workbook: object number, title, artist, date,
     * work type, medium, dimensions, location, current value and last valuation date.
     */
    public function executeExportItemsXlsx($request)
    {
        $this->checkAccess();

        if (!class_exists('PhpOffice\PhpSpreadsheet\Spreadsheet')) {
            $root = sfConfig::get('sf_root_dir');
            foreach ([$root . '/atom-framework/vendor/autoload.php', $root . '/vendor/autoload.php'] as $autoload) {
                if (file_exists($autoload)) {
                    require_once $autoload;
                }
                if (class_exists('PhpOffice\PhpSpreadsheet\Spreadsheet')) {
                    break;
                }
            }
        }
        if (!class_exists('PhpOffice\PhpSpreadsheet\Spreadsheet')) {
            $this->getUser()->setFlash('error', 'Excel export needs the PhpSpreadsheet library.');
            $this->redirect(['module' => 'galleryReports', 'action' => 'index']);
        }

        $rows = $this->galleryService()->getItemExportRows();

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Gallery items');
        $sheet->fromArray(GalleryService::ITEM_EXPORT_COLUMNS, null, 'A1');
        $r = 2;
        foreach ($rows as $row) {
            foreach ($row as $c => $value) {
                $cell = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c + 1) . $r;
                if (is_float($value)) {
                    $sheet->setCellValue($cell, $value);
                } elseif (null !== $value && '' !== $value) {
                    // Explicit strings: object numbers and dates stay as typed, and
                    // text starting with "=" is never read as a formula.
                    $sheet->setCellValueExplicit($cell, (string) $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                }
            }
            ++$r;
        }
        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count(GalleryService::ITEM_EXPORT_COLUMNS));
        $sheet->getStyle('A1:' . $lastCol . '1')->getFont()->setBold(true);
        $sheet->getStyle('I2:I' . max(2, $r - 1))->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:' . $lastCol . max(1, $r - 1));
        foreach (range(1, count(GalleryService::ITEM_EXPORT_COLUMNS)) as $c) {
            $sheet->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c))->setAutoSize(true);
        }

        $filename = 'gallery_items_' . date('Y-m-d') . '.xlsx';
        $tmp = tempnam(sys_get_temp_dir(), 'gxl');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save($tmp);
        $body = file_get_contents($tmp);
        @unlink($tmp);

        $response = $this->getResponse();
        $response->setContentType('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->setHttpHeader('Content-Disposition', 'attachment; filename="' . $filename . '"');
        $response->setHttpHeader('Content-Length', (string) strlen($body));
        $response->setContent($body);

        return sfView::NONE;
    }
}
