<?php
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Gallery Service
 *
 * Provides gallery-specific functionality:
 * - Loans (incoming/outgoing)
 * - Valuations
 * - Artists
 * - Venues/Spaces (for gallery use)
 *
 * Note: Exhibition functionality moved to standalone ahgExhibitionPlugin
 */
class GalleryService
{
    // =========================================================================
    // LOANS
    // =========================================================================

    public function getLoans(array $filters = []): array
    {
        $query = DB::table('gallery_loan');
        if (!empty($filters['type'])) $query->where('loan_type', $filters['type']);
        if (!empty($filters['status'])) $query->where('status', $filters['status']);
        return $query->orderBy('created_at', 'desc')->get()->toArray();
    }

    public function getLoan(int $id): ?object
    {
        $loan = DB::table('gallery_loan')->where('id', $id)->first();
        if ($loan) {
            $loan->objects = DB::table('gallery_loan_object as lo')
                ->leftJoin('information_object_i18n as i18n', function($j) {
                    $j->on('lo.object_id', '=', 'i18n.id')->where('i18n.culture', '=', 'en');
                })
                ->leftJoin('slug', 'lo.object_id', '=', 'slug.object_id')
                ->where('lo.loan_id', $id)
                ->select('lo.*', 'i18n.title as object_title', 'slug.slug')
                ->get()->toArray();
            $loan->facility_report = DB::table('gallery_facility_report')->where('loan_id', $id)->first();
        }
        return $loan;
    }

    public function createLoan(array $data): int
    {
        $loanNumber = $data['loan_type'] === 'incoming' ? 'LI-' : 'LO-';
        $loanNumber .= date('Ymd') . '-' . strtoupper(substr(uniqid(), -4));
        return DB::table('gallery_loan')->insertGetId([
            'loan_number' => $loanNumber,
            'loan_type' => $data['loan_type'],
            'status' => 'inquiry',
            'purpose' => $data['purpose'] ?? null,
            'exhibition_id' => $data['exhibition_id'] ?? null,
            'institution_name' => $data['institution_name'],
            'institution_address' => $data['institution_address'] ?? null,
            'contact_name' => $data['contact_name'] ?? null,
            'contact_email' => $data['contact_email'] ?? null,
            'contact_phone' => $data['contact_phone'] ?? null,
            'request_date' => date('Y-m-d'),
            'loan_start_date' => $data['loan_start_date'] ?? null,
            'loan_end_date' => $data['loan_end_date'] ?? null,
            'created_by' => $data['created_by'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function updateLoan(int $id, array $data): bool
    {
        $data['updated_at'] = date('Y-m-d H:i:s');
        return DB::table('gallery_loan')->where('id', $id)->update($data) > 0;
    }

    public function addLoanObject(int $loanId, int $objectId, array $data = []): int
    {
        return DB::table('gallery_loan_object')->insertGetId([
            'loan_id' => $loanId,
            'object_id' => $objectId,
            'insurance_value' => $data['insurance_value'] ?? null,
            'packing_instructions' => $data['packing_instructions'] ?? null,
            'display_requirements' => $data['display_requirements'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function createFacilityReport(int $loanId, array $data): int
    {
        return DB::table('gallery_facility_report')->insertGetId(array_merge($data, [
            'loan_id' => $loanId,
            'created_at' => date('Y-m-d H:i:s'),
        ]));
    }

    // =========================================================================
    // VALUATIONS
    // =========================================================================

    public function getValuations(int $objectId): array
    {
        return DB::table('gallery_valuation')
            ->where('object_id', $objectId)
            ->orderBy('valuation_date', 'desc')->get()->toArray();
    }

    public function getCurrentValuation(int $objectId, string $type = 'insurance'): ?object
    {
        return DB::table('gallery_valuation')
            ->where('object_id', $objectId)
            ->where('valuation_type', $type)
            ->where('is_current', 1)
            ->first();
    }

    public function createValuation(array $data): int
    {
        // Mark previous valuations as not current
        if ($data['is_current'] ?? true) {
            DB::table('gallery_valuation')
                ->where('object_id', $data['object_id'])
                ->where('valuation_type', $data['valuation_type'])
                ->update(['is_current' => 0]);
        }
        return DB::table('gallery_valuation')->insertGetId([
            'object_id' => $data['object_id'],
            'valuation_type' => $data['valuation_type'] ?? 'insurance',
            'value_amount' => $data['value_amount'],
            'currency' => $data['currency'] ?? 'ZAR',
            'valuation_date' => $data['valuation_date'] ?? date('Y-m-d'),
            // An empty date field must store NULL; '' became 0000-00-00 and
            // showed as "30 Nov -0001".
            'valid_until' => self::dateOrNull($data['valid_until'] ?? null),
            'appraiser_name' => $data['appraiser_name'] ?? null,
            'appraiser_credentials' => $data['appraiser_credentials'] ?? null,
            'appraiser_organization' => $data['appraiser_organization'] ?? null,
            'methodology' => $data['methodology'] ?? null,
            'notes' => $data['notes'] ?? null,
            'is_current' => $data['is_current'] ?? 1,
            'created_by' => $data['created_by'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** A Y-m-d date, or NULL for an empty or invalid value. */
    public static function dateOrNull($value): ?string
    {
        $value = trim((string) $value);
        $d = \DateTime::createFromFormat('!Y-m-d', $value);

        return ($d && $d->format('Y-m-d') === $value) ? $value : null;
    }

    public function getInsurancePolicies(): array
    {
        return DB::table('gallery_insurance_policy')
            ->orderBy('end_date', 'desc')->get()->toArray();
    }

    // =========================================================================
    // ARTISTS
    // =========================================================================

    public function getArtists(array $filters = []): array
    {
        $query = DB::table('gallery_artist');
        if (!empty($filters['represented'])) $query->where('represented', 1);
        if (!empty($filters['search'])) {
            $query->where(function($q) use ($filters) {
                $q->where('display_name', 'LIKE', '%'.$filters['search'].'%')
                  ->orWhere('nationality', 'LIKE', '%'.$filters['search'].'%');
            });
        }
        return $query->orderBy('sort_name')->get()->toArray();
    }

    public function getArtist(int $id): ?object
    {
        $artist = DB::table('gallery_artist')->where('id', $id)->first();
        if ($artist) {
            $artist->bibliography = DB::table('gallery_artist_bibliography')
                ->where('artist_id', $id)->orderBy('publication_date', 'desc')->get()->toArray();
            $artist->exhibitions = DB::table('gallery_artist_exhibition_history')
                ->where('artist_id', $id)->orderBy('start_date', 'desc')->get()->toArray();
            // Get works from information_object if actor_id is linked
            if ($artist->actor_id) {
                $artist->works = DB::table('event as e')
                    ->join('information_object_i18n as i18n', function($j) {
                        $j->on('e.object_id', '=', 'i18n.id')->where('i18n.culture', '=', 'en');
                    })
                    ->leftJoin('slug', 'e.object_id', '=', 'slug.object_id')
                    ->where('e.actor_id', $artist->actor_id)
                    ->where('e.type_id', 111) // Creation
                    ->select('e.object_id', 'i18n.title', 'slug.slug')
                    ->limit(50)->get()->toArray();
            }
        }
        return $artist;
    }

    public function createArtist(array $data): int
    {
        return DB::table('gallery_artist')->insertGetId([
            'actor_id' => $data['actor_id'] ?? null,
            'display_name' => $data['display_name'],
            'sort_name' => $data['sort_name'] ?? $data['display_name'],
            'birth_date' => self::dateOrNull($data['birth_date'] ?? null),
            'birth_place' => $data['birth_place'] ?? null,
            'death_date' => self::dateOrNull($data['death_date'] ?? null),
            'nationality' => $data['nationality'] ?? null,
            'artist_type' => $data['artist_type'] ?? 'individual',
            'medium_specialty' => $data['medium_specialty'] ?? null,
            'biography' => $data['biography'] ?? null,
            'represented' => $data['represented'] ?? 0,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'website' => $data['website'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function updateArtist(int $id, array $data): bool
    {
        $data['updated_at'] = date('Y-m-d H:i:s');
        return DB::table('gallery_artist')->where('id', $id)->update($data) > 0;
    }

    public function addBibliography(int $artistId, array $data): int
    {
        return DB::table('gallery_artist_bibliography')->insertGetId([
            'artist_id' => $artistId,
            'entry_type' => $data['entry_type'] ?? 'article',
            'title' => $data['title'],
            'author' => $data['author'] ?? null,
            'publication' => $data['publication'] ?? null,
            'publisher' => $data['publisher'] ?? null,
            'publication_date' => $data['publication_date'] ?? null,
            'pages' => $data['pages'] ?? null,
            'url' => $data['url'] ?? null,
            'notes' => $data['notes'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function addExhibitionHistory(int $artistId, array $data): int
    {
        return DB::table('gallery_artist_exhibition_history')->insertGetId([
            'artist_id' => $artistId,
            'exhibition_type' => $data['exhibition_type'] ?? 'group',
            'title' => $data['title'],
            'venue' => $data['venue'] ?? null,
            'city' => $data['city'] ?? null,
            'country' => $data['country'] ?? null,
            'start_date' => $data['start_date'] ?? null,
            'end_date' => $data['end_date'] ?? null,
            'curator' => $data['curator'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    // =========================================================================
    // VALUE SUMMARY + ITEM EXPORT (read only)
    // =========================================================================

    /** Loan statuses (ahgLoanPlugin, both workflows) after which a loan is over. */
    public const LOAN_FINISHED_STATUSES = [
        'returned', 'return_condition_verified', 'returned_to_lender',
        'closed', 'cancelled', 'rejected', 'declined_by_lender',
    ];

    /** Loan statuses before anything has left or arrived (draft, request, preparation). */
    public const LOAN_PENDING_STATUSES = [
        'draft', 'submitted', 'request_received', 'under_review', 'request_submitted', 'awaiting_response',
        'approved', 'approved_by_lender', 'agreement_pending', 'agreement_drafting', 'agreement_review',
        'agreement_signed', 'insurance_pending', 'insurance_confirmed', 'insurance_arranged',
        'condition_check', 'condition_complete', 'facilities_report_pending', 'facilities_approved',
        'preparing', 'packing', 'packed', 'courier_arranged', 'transport_arranged',
    ];

    private static array $tableCache = [];

    /** True when a table exists (an owning plugin may not be installed). */
    public static function hasTable(string $table): bool
    {
        if (!array_key_exists($table, self::$tableCache)) {
            try {
                self::$tableCache[$table] = DB::schema()->hasTable($table);
            } catch (\Throwable $e) {
                self::$tableCache[$table] = false;
            }
        }

        return self::$tableCache[$table];
    }

    /**
     * An artist's life years for display: "1971 - 2020", "1971 -" while living,
     * "? - 2020" without a birth date, '' with neither. Zero dates count as empty.
     */
    public static function lifeYears($birth, $death): string
    {
        $b = self::cleanDate($birth);
        $d = self::cleanDate($death);
        if ('' === $b && '' === $d) {
            return '';
        }
        $year = fn ($v) => (string) (int) substr($v, 0, 4);

        return ('' === $b ? '?' : $year($b)).' -'.('' === $d ? '' : ' '.$year($d));
    }

    /** The first non-blank value as a trimmed string, or ''. */
    public static function firstFilled(array $values): string
    {
        foreach ($values as $v) {
            if ('' !== trim((string) $v)) {
                return trim((string) $v);
            }
        }

        return '';
    }

    /** A Y-m-d date for display/export, or '' for NULL and zero dates. */
    public static function cleanDate($value): string
    {
        $value = substr(trim((string) $value), 0, 10);

        return ('' === $value || 0 === strpos($value, '0000-00-00')) ? '' : $value;
    }

    public static function galleryStandardId(): ?int
    {
        return \AtomFramework\Helpers\DisplayStandardHelper::getTermIdByCode('gallery');
    }

    /**
     * The latest valuation of every object (by valuation date, then id),
     * keyed by object id. Objects that no longer exist are left out.
     */
    public function getLatestValuations(): array
    {
        if (!self::hasTable('gallery_valuation')) {
            return [];
        }

        return DB::table('gallery_valuation as v')
            ->join('information_object as io', 'io.id', '=', 'v.object_id')
            ->whereRaw('v.id = (SELECT v2.id FROM gallery_valuation v2 WHERE v2.object_id = v.object_id ORDER BY v2.valuation_date DESC, v2.id DESC LIMIT 1)')
            ->select('v.*')
            ->get()
            ->keyBy('object_id')
            ->all();
    }

    /**
     * Item count, total current value (latest valuation per object, summed per
     * currency) and the last valuation date.
     */
    public function getValueSummary(): array
    {
        $standardId = self::galleryStandardId();
        $items = $standardId ? DB::table('information_object')->where('display_standard_id', $standardId)->count() : 0;

        $latest = $this->getLatestValuations();
        $totals = [];
        $lastDate = '';
        foreach ($latest as $v) {
            $cur = $v->currency ?: 'ZAR';
            $totals[$cur] = ($totals[$cur] ?? 0) + (float) $v->value_amount;
            $d = self::cleanDate($v->valuation_date);
            if ($d > $lastDate) {
                $lastDate = $d;
            }
        }
        ksort($totals);

        return [
            'items' => $items,
            'valued' => count($latest),
            'totals' => $totals,
            'lastDate' => $lastDate,
        ];
    }

    /** "ZAR 227,500.00" (one line per currency), or "-" when nothing is valued. */
    public static function formatTotals(array $totals): string
    {
        if (empty($totals)) {
            return '-';
        }
        $parts = [];
        foreach ($totals as $cur => $sum) {
            $parts[] = $cur . ' ' . number_format($sum, 2);
        }

        return implode(' / ', $parts);
    }

    /**
     * Loans from ahgLoanPlugin that belong to the gallery: gallery-sector
     * loans, or any loan that includes a gallery item.
     */
    public function galleryLoansQuery()
    {
        $standardId = (int) self::galleryStandardId();

        return DB::table('ahg_loan as l')
            ->where(function ($q) use ($standardId) {
                $q->where('l.sector', 'gallery')
                    ->orWhereExists(function ($sub) use ($standardId) {
                        $sub->selectRaw('1')->from('ahg_loan_object as lo')
                            ->join('information_object as gio', 'gio.id', '=', 'lo.information_object_id')
                            ->whereColumn('lo.loan_id', 'l.id')
                            ->where('gio.display_standard_id', $standardId);
                    });
            });
    }

    /** Loan counts for the reports dashboard (ahg_loan, gallery scope). */
    public function getLoanStats(): array
    {
        $zero = ['total' => 0, 'active' => 0, 'incoming' => 0, 'outgoing' => 0, 'pending' => 0];
        if (!self::hasTable('ahg_loan') || !self::hasTable('ahg_loan_object')) {
            return $zero;
        }
        $active = function () {
            return $this->galleryLoansQuery()
                ->whereNotIn('l.status', self::LOAN_FINISHED_STATUSES)
                ->whereNotIn('l.status', self::LOAN_PENDING_STATUSES);
        };

        return [
            'total' => $this->galleryLoansQuery()->count(),
            'active' => $active()->count(),
            'incoming' => $active()->where('l.loan_type', 'in')->count(),
            'outgoing' => $active()->where('l.loan_type', 'out')->count(),
            'pending' => $this->galleryLoansQuery()->whereIn('l.status', self::LOAN_PENDING_STATUSES)->count(),
        ];
    }

    /** Column headings of the gallery items export, in order. */
    public const ITEM_EXPORT_COLUMNS = [
        'Object number', 'Title', 'Artist', 'Date', 'Work type', 'Medium / materials',
        'Dimensions', 'Location', 'Current value', 'Currency', 'Last valuation date',
    ];

    /** One row per gallery item for the Excel export, in ITEM_EXPORT_COLUMNS order. */
    public function getItemExportRows(): array
    {
        $standardId = self::galleryStandardId();
        if (!$standardId) {
            return [];
        }
        $culture = \AtomExtensions\Helpers\CultureHelper::getCulture();

        $items = DB::table('information_object as io')
            ->leftJoin('information_object_i18n as ioi', function ($j) use ($culture) {
                $j->on('io.id', '=', 'ioi.id')->where('ioi.culture', '=', $culture);
            })
            ->where('io.display_standard_id', $standardId)
            ->orderBy('io.identifier')
            ->orderBy('io.id')
            ->select('io.id', 'io.identifier', 'ioi.title')
            ->get();
        if ($items->isEmpty()) {
            return [];
        }
        $ids = $items->pluck('id')->all();

        $data = [];
        foreach (DB::table('property as p')
            ->join('property_i18n as pi', 'p.id', '=', 'pi.id')
            ->whereIn('p.object_id', $ids)
            ->where('p.name', 'galleryData')
            ->orderByRaw('pi.culture = ? DESC', [$culture])
            ->select('p.object_id', 'pi.value')
            ->get() as $row) {
            if (!isset($data[$row->object_id])) {
                $data[$row->object_id] = json_decode((string) $row->value, true) ?: [];
            }
        }

        $creators = [];
        foreach (DB::table('event as e')
            ->join('actor_i18n as ai', 'e.actor_id', '=', 'ai.id')
            ->whereIn('e.object_id', $ids)
            ->where('e.type_id', 111)
            ->orderByRaw('ai.culture = ? DESC', [$culture])
            ->select('e.object_id', 'ai.authorized_form_of_name')
            ->get() as $row) {
            if (!isset($creators[$row->object_id]) && '' !== (string) $row->authorized_form_of_name) {
                $creators[$row->object_id] = $row->authorized_form_of_name;
            }
        }

        // Physical storage (base relation "has physical object") as the location fallback.
        $storage = [];
        foreach (DB::table('relation as r')
            ->join('physical_object_i18n as poi', 'poi.id', '=', 'r.subject_id')
            ->whereIn('r.object_id', $ids)
            ->where('r.type_id', 147)
            ->where('poi.culture', $culture)
            ->select('r.object_id', 'poi.name', 'poi.location')
            ->get() as $row) {
            $storage[$row->object_id][] = trim($row->name . ($row->location ? ' (' . $row->location . ')' : ''));
        }

        // Item physical location (the record's Item Physical Location panel): container, then shelf/row/position/box.
        $itemLoc = [];
        if (self::hasTable('information_object_physical_location')) {
            foreach (DB::table('information_object_physical_location as l')
                ->leftJoin('physical_object_i18n as lpoi', function ($j) use ($culture) {
                    $j->on('lpoi.id', '=', 'l.physical_object_id')->where('lpoi.culture', '=', $culture);
                })
                ->whereIn('l.information_object_id', $ids)
                ->select('l.information_object_id', 'l.shelf', 'l.row', 'l.position', 'l.box_number', 'lpoi.name', 'lpoi.location')
                ->get() as $row) {
                $parts = [];
                if ('' !== trim((string) $row->name)) {
                    $parts[] = trim($row->name . ($row->location ? ' (' . $row->location . ')' : ''));
                }
                foreach (['shelf' => 'shelf', 'row' => 'row', 'position' => 'position', 'box_number' => 'box'] as $col => $label) {
                    if ('' !== trim((string) $row->{$col})) {
                        $parts[] = $label . ' ' . trim((string) $row->{$col});
                    }
                }
                if ($parts) {
                    $itemLoc[$row->information_object_id] = implode(', ', $parts);
                }
            }
        }

        // Repository name: the last fallback when no physical location is recorded.
        $repoNames = [];
        $repoOf = DB::table('information_object')->whereIn('id', $ids)->whereNotNull('repository_id')->pluck('repository_id', 'id')->all();
        $repoIds = array_values(array_unique($repoOf));
        if ($repoIds) {
            foreach (DB::table('actor_i18n')->whereIn('id', $repoIds)
                ->orderByRaw('culture = ? DESC', [$culture])
                ->select('id', 'authorized_form_of_name')->get() as $row) {
                if (!isset($repoNames[$row->id]) && '' !== (string) $row->authorized_form_of_name) {
                    $repoNames[$row->id] = $row->authorized_form_of_name;
                }
            }
        }

        $termNames = [];
        $workTypeIds = [];
        foreach ($data as $d) {
            if (isset($d['work_type']) && ctype_digit((string) $d['work_type'])) {
                $workTypeIds[] = (int) $d['work_type'];
            }
        }
        if ($workTypeIds) {
            $termNames = DB::table('term_i18n')->whereIn('id', array_unique($workTypeIds))
                ->where('culture', $culture)->pluck('name', 'id')->all();
        }

        $latest = $this->getLatestValuations();
        $rows = [];
        foreach ($items as $it) {
            $d = $data[$it->id] ?? [];
            $workType = (string) ($d['work_type'] ?? '');
            if (ctype_digit($workType)) {
                $workType = $termNames[(int) $workType] ?? $workType;
            }
            $v = $latest[$it->id] ?? null;
            $rows[] = [
                (string) ($it->identifier ?: ($d['object_number'] ?? '')),
                (string) ($it->title ?: ($d['title'] ?? '')),
                (string) (!empty($d['creator_display']) ? $d['creator_display'] : ($creators[$it->id] ?? '')),
                (string) ($d['creation_date_display'] ?? ''),
                $workType,
                (string) (!empty($d['materials_display']) ? $d['materials_display'] : ($d['materials'] ?? '')),
                (string) ($d['dimensions_display'] ?? ''),
                self::firstFilled([
                    $d['location_within_repository'] ?? '',
                    $itemLoc[$it->id] ?? '',
                    implode('; ', $storage[$it->id] ?? []),
                    isset($repoOf[$it->id]) ? ($repoNames[$repoOf[$it->id]] ?? '') : '',
                ]),
                $v ? (float) $v->value_amount : null,
                $v ? (string) ($v->currency ?: 'ZAR') : '',
                $v ? self::cleanDate($v->valuation_date) : '',
            ];
        }

        return $rows;
    }

    // =========================================================================
    // DASHBOARD
    // =========================================================================

    public function getDashboardStats(): array
    {
        // Use unified exhibition table from ahgExhibitionPlugin
        return [
            'exhibitions_open' => DB::table('exhibition')->where('status', 'open')->count(),
            'exhibitions_planning' => DB::table('exhibition')->where('status', 'planning')->count(),
            'loans_active' => DB::table('gallery_loan')->whereIn('status', ['on_loan', 'in_transit_out', 'in_transit_return'])->count(),
            'loans_pending' => DB::table('gallery_loan')->whereIn('status', ['inquiry', 'requested'])->count(),
            'artists_represented' => DB::table('gallery_artist')->where('represented', 1)->count(),
            'artists_total' => DB::table('gallery_artist')->count(),
            'upcoming_exhibitions' => DB::table('exhibition')
                ->where('opening_date', '>', date('Y-m-d'))
                ->whereNotIn('status', ['cancelled', 'canceled'])
                ->orderBy('opening_date')->limit(5)->get()->toArray(),
            'expiring_loans' => DB::table('gallery_loan')
                ->where('status', 'on_loan')
                ->where('loan_end_date', '<=', date('Y-m-d', strtotime('+30 days')))
                ->orderBy('loan_end_date')->limit(5)->get()->toArray(),
        ];
    }
}
