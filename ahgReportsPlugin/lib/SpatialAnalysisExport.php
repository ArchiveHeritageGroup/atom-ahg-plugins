<?php

namespace AhgReports;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Spatial Analysis Export Service
 *
 * Exports site records with GPS coordinates for GIS/spatial analysis.
 * Supports filtering by place access points and subject access points,
 * with configurable coordinate sources and tradition classification.
 *
 * Generic implementation usable across any AtoM installation.
 */
class SpatialAnalysisExport
{
    /** Term ids of the row most recently passed to getSubjectTerms(). */
    protected array $lastTermIds = [];

    /**
     * Taxonomies searched for access points.
     *
     * 35 Subjects and 78 Genre both carry technique terms on RARI, and Genre
     * carries most of them. Kept as a property so an instance that files
     * technique elsewhere can add its taxonomy without editing the query.
     */
    protected array $accessPointTaxonomies = [35, 78];

    /**
     * Default painted tradition terms.
     *
     * FULL term names, not fragments: these are resolved against the vocabulary
     * rather than matched as substrings, so 'paint' would resolve to nothing and
     * - more to the point - can no longer catch a site called Paintshop Shelter.
     * "Painted engraving" is deliberately in both lists; it is genuinely both.
     */
    protected array $paintedTerms = [
        'Rock Painting',
        'Rock painting',
        'Painting',
        'Paintings',
        'Brush painted',
        'Finger painted',
        'Painted engraving',
    ];

    /**
     * Default engraved tradition terms - FULL names, see $paintedTerms.
     *
     * 'Khoekhoen', 'Khoi' and 'geometric' were in this list and are not techniques:
     * one is a people and one is a design description. Under substring matching
     * they silently classified records as engraved on cultural attribution.
     */
    protected array $engravedTerms = [
        'Rock Engraving',
        'Rock engraving',
        'Engraving',
        'Engravings',
        'Pecking',
        'Pecked',
        'Incision',
        'Incising',
        'Painted engraving',
    ];

    /**
     * Coordinate source configuration
     */
    protected string $coordinateSource = 'property'; // property, site_record, nmmz_site, dam_metadata, contact_info

    /**
     * Property names for coordinates (when using property source)
     */
    protected string $latitudePropertyName = 'latitude';
    protected string $longitudePropertyName = 'longitude';

    /**
     * Culture for i18n queries
     */
    protected string $culture = 'en';

    /**
     * Set painted tradition terms
     */
    public function setPaintedTerms(array $terms): self
    {
        $this->paintedTerms = $terms;
        return $this;
    }

    /**
     * Set engraved tradition terms
     */
    public function setEngravedTerms(array $terms): self
    {
        $this->engravedTerms = $terms;
        return $this;
    }

    /**
     * Set coordinate source
     * @param string $source One of: property, site_record, nmmz_site, dam_metadata, contact_info, scope_field
     */
    public function setCoordinateSource(string $source): self
    {
        $this->coordinateSource = $source;
        return $this;
    }

    /**
     * Set property names for latitude/longitude
     */
    public function setCoordinatePropertyNames(string $latitude, string $longitude): self
    {
        $this->latitudePropertyName = $latitude;
        $this->longitudePropertyName = $longitude;
        return $this;
    }

    /**
     * Set culture for i18n
     */
    public function setCulture(string $culture): self
    {
        $this->culture = $culture;
        return $this;
    }

    /**
     * Export sites matching criteria to CSV
     *
     * @param array $options Export options:
     *   - placeTerms: array of place names to filter by (e.g., ['South Africa', 'Lesotho'])
     *   - subjectTerms: array of subject terms that must be present (any match)
     *   - levelOfDescription: level name to filter by (e.g., 'Site', 'Collection')
     *   - topLevelOnly: bool - only include top-level records (parent_id = 1)
     *   - requireCoordinates: bool - exclude records without coordinates
     *   - limit: int - max records to export (0 = no limit)
     * @return array ['headers' => [...], 'rows' => [...], 'count' => int]
     */
    public function export(array $options = []): array
    {
        \AhgCore\Core\AhgDb::init();

        $placeTerms = $options['placeTerms'] ?? [];
        $subjectTerms = $options['subjectTerms'] ?? [];
        $levelOfDescription = $options['levelOfDescription'] ?? null;
        $topLevelOnly = $options['topLevelOnly'] ?? true;
        $requireCoordinates = $options['requireCoordinates'] ?? true;
        $limit = $options['limit'] ?? 0;

        // Build base query
        $query = DB::table('information_object as io')
            ->join('information_object_i18n as ioi', function ($join) {
                $join->on('io.id', '=', 'ioi.id')
                    ->where('ioi.culture', '=', $this->culture);
            })
            ->leftJoin('term as lod', 'io.level_of_description_id', '=', 'lod.id')
            ->leftJoin('term_i18n as lodi', function ($join) {
                $join->on('lod.id', '=', 'lodi.id')
                    ->where('lodi.culture', '=', $this->culture);
            })
            ->where('io.id', '!=', 1) // Exclude root
            ->select([
                'io.id',
                'io.identifier as reference_code',
                'ioi.title as site_name',
                'lodi.name as level_of_description',
            ]);

        // Filter by top-level only
        if ($topLevelOnly) {
            $query->where('io.parent_id', '=', 1);
        }

        // Filter by level of description
        if ($levelOfDescription) {
            $query->where('lodi.name', '=', $levelOfDescription);
        }

        // Filter by place access points
        if (!empty($placeTerms)) {
            $query->whereExists(function ($subquery) use ($placeTerms) {
                $subquery->select(DB::raw(1))
                    ->from('object_term_relation as otr_place')
                    ->join('term as t_place', 'otr_place.term_id', '=', 't_place.id')
                    ->join('term_i18n as ti_place', function ($join) {
                        $join->on('t_place.id', '=', 'ti_place.id')
                            ->where('ti_place.culture', '=', $this->culture);
                    })
                    ->whereRaw('otr_place.object_id = io.id')
                    ->where('t_place.taxonomy_id', '=', 42) // Places taxonomy
                    ->where(function ($q) use ($placeTerms) {
                        foreach ($placeTerms as $term) {
                            $q->orWhere('ti_place.name', 'LIKE', '%' . $term . '%');
                        }
                    });
            });
        }

        // Filter by subject access points (require at least one match)
        if (!empty($subjectTerms)) {
            $query->whereExists(function ($subquery) use ($subjectTerms) {
                $subquery->select(DB::raw(1))
                    ->from('object_term_relation as otr_subj')
                    ->join('term as t_subj', 'otr_subj.term_id', '=', 't_subj.id')
                    ->join('term_i18n as ti_subj', function ($join) {
                        $join->on('t_subj.id', '=', 'ti_subj.id')
                            ->where('ti_subj.culture', '=', $this->culture);
                    })
                    ->whereRaw('otr_subj.object_id = io.id')
                    ->where('t_subj.taxonomy_id', '=', 35) // Subjects taxonomy
                    ->where(function ($q) use ($subjectTerms) {
                        foreach ($subjectTerms as $term) {
                            $q->orWhere('ti_subj.name', 'LIKE', '%' . $term . '%');
                        }
                    });
            });
        }

        // Add coordinate columns based on source
        $this->addCoordinateColumns($query);

        // Filter by coordinates if required
        if ($requireCoordinates) {
            $this->addCoordinateFilter($query);
        }

        // Apply limit
        if ($limit > 0) {
            $query->limit($limit);
        }

        // Order by reference code
        $query->orderBy('io.identifier');

        // Execute query
        $results = $query->get();

        // Post-process results to add computed fields
        $rows = [];
        // Resolved once, not per row.
        $paintedIds = $this->resolveTermIds($this->paintedTerms);
        $engravedIds = $this->resolveTermIds($this->engravedTerms);

        foreach ($results as $row) {
            $rowArray = (array) $row;

            // Get all subject terms for this record
            $subjects = $this->getSubjectTerms($row->id);
            $rowArray['subjects_concatenated'] = implode('; ', $subjects);

            // Get place access points
            $places = $this->getPlaceTerms($row->id);
            $rowArray['place_country'] = $this->extractCountry($places, $placeTerms);

            // Classify by term id, not by spelling.
            $termIds = $this->lastTermIds;
            $rowArray['is_painted'] = array_intersect($termIds, $paintedIds) ? 'TRUE' : 'FALSE';
            $rowArray['is_engraved'] = array_intersect($termIds, $engravedIds) ? 'TRUE' : 'FALSE';

            // An export must not be a way around the locality rule.
            //
            // Site record coordinates are gated: LocalityVisibilityService decides who
            // sees an exact position, and everyone else gets a coarsened one with the
            // map sheet withheld. A CSV that joined ahg_site_record directly would hand
            // out exact positions of archaeological sites to anyone who could reach the
            // report - which is the single thing that gating exists to prevent.
            //
            // So the same service that governs the record view governs the export. If
            // the plugin is absent there is nothing to gate and the row passes through.
            if ('site_record' === $this->coordinateSource) {
                $rowArray = $this->applyLocalityVisibility($rowArray);
            }


                if ('map_sheet' === $this->coordinateSource) {
                    $rowArray = $this->applyMapSheetCell($rowArray);
                }

            $rows[] = $rowArray;
        }

        // Define output headers
        $headers = [
            'reference_code' => 'Site Reference Code',
            'site_name' => 'Site Name',
            'latitude' => 'Latitude',
            'longitude' => 'Longitude',
            'place_country' => 'Country',
            'is_painted' => 'Is Painted',
            'is_engraved' => 'Is Engraved',
            'subjects_concatenated' => 'Subject Access Points',
        ];

            // A sheet-derived area is not a point, and the columns have to say so or
            // the centroid gets read as a position.
            if ('map_sheet' === $this->coordinateSource) {
                $headers['map_sheet'] = 'Map Sheet';
                $headers['coordinate_precision'] = 'Precision';
                $headers['cell_size_km'] = 'Cell Size (km)';
                $headers['cell_north'] = 'Cell North';
                $headers['cell_south'] = 'Cell South';
                $headers['cell_west'] = 'Cell West';
                $headers['cell_east'] = 'Cell East';
            } elseif ('site_record' === $this->coordinateSource) {
                $headers['map_sheet'] = 'Map Sheet';
                $headers['coordinate_precision'] = 'Precision';
            }


        return [
            'headers' => $headers,
            'rows' => $rows,
            'count' => count($rows),
        ];
    }

    /**
     * Add coordinate columns to query based on configured source
     */
    protected function addCoordinateColumns($query): void
    {
        switch ($this->coordinateSource) {
            case 'property':
                // The value is in property_i18n, not property.
                //
                // AtoM's `property` table carries object_id, scope, name and culture
                // only - the value is a translated column in `property_i18n`. Selecting
                // prop_lat.value made the default coordinate source fail outright with
                // "Unknown column 'prop_lat.value'", so this report could never run in
                // its own default mode (found 2026-08-18).
                $query->leftJoin('property as prop_lat', function ($join) {
                    $join->on('io.id', '=', 'prop_lat.object_id')
                        ->where('prop_lat.name', '=', $this->latitudePropertyName);
                });
                $query->leftJoin('property_i18n as prop_lat_i18n', function ($join) {
                    $join->on('prop_lat.id', '=', 'prop_lat_i18n.id')
                        ->where('prop_lat_i18n.culture', '=', $this->culture);
                });
                $query->leftJoin('property as prop_lng', function ($join) {
                    $join->on('io.id', '=', 'prop_lng.object_id')
                        ->where('prop_lng.name', '=', $this->longitudePropertyName);
                });
                $query->leftJoin('property_i18n as prop_lng_i18n', function ($join) {
                    $join->on('prop_lng.id', '=', 'prop_lng_i18n.id')
                        ->where('prop_lng_i18n.culture', '=', $this->culture);
                });
                $query->addSelect([
                    'prop_lat_i18n.value as latitude',
                    'prop_lng_i18n.value as longitude',
                ]);
                break;

            case 'site_record':
                // Coordinates held by ahgSiteRecordPlugin.
                //
                // A site record extends the AUTHORITY RECORD (ahg_site_record.actor_id),
                // not the description, so the link runs through the description's
                // creator event: information_object -> event.actor_id -> ahg_site_record.
                //
                // Added 2026-08-18: before this the report had no way to reach site
                // record coordinates at all, which is where RARI and archaeology now
                // keep them.
                $query->leftJoin('event as sr_event', function ($join) {
                    $join->on('io.id', '=', 'sr_event.object_id')
                        ->whereNotNull('sr_event.actor_id');
                });
                $query->leftJoin('ahg_site_record as sr', 'sr_event.actor_id', '=', 'sr.actor_id');
                $query->addSelect([
                    'sr.latitude as latitude',
                    'sr.longitude as longitude',
                    'sr.map_sheet as map_sheet',
                    'sr.locality_sensitive as locality_sensitive',
                ]);
                break;

            case 'map_sheet':
                // Derive an area from the 1:50,000 map sheet reference.
                //
                // RARI holds no coordinates for most sites but does hold a sheet
                // reference for 5,457 of them. A sheet is not a point: 3027AC names a
                // 15-minute cell of roughly 25km. That is COARSER than the ~11km the
                // locality rule already permits for a coarsened point, which is what
                // makes this mode possible at all.
                $query->leftJoin('event as ms_event', function ($join) {
                    $join->on('io.id', '=', 'ms_event.object_id')
                        ->whereNotNull('ms_event.actor_id');
                });
                $query->leftJoin('ahg_site_record as msr', 'ms_event.actor_id', '=', 'msr.actor_id');
                $query->addSelect([
                    'msr.map_sheet as map_sheet',
                    'msr.locality_sensitive as locality_sensitive',
                ]);
                break;

            case 'nmmz_site':
                $query->leftJoin('nmmz_archaeological_site as nmmz', 'io.id', '=', 'nmmz.information_object_id');
                $query->addSelect([
                    'nmmz.gps_latitude as latitude',
                    'nmmz.gps_longitude as longitude',
                ]);
                break;

            case 'dam_metadata':
                // dam_iptc_metadata is keyed by object_id (the information object);
                // it has no digital_object_id column.
                $query->leftJoin('dam_iptc_metadata as dim', 'io.id', '=', 'dim.object_id');
                $query->addSelect([
                    'dim.gps_latitude as latitude',
                    'dim.gps_longitude as longitude',
                ]);
                break;

            case 'contact_info':
                // For repository-level coordinates
                $query->leftJoin('contact_information as ci', 'io.repository_id', '=', 'ci.actor_id');
                $query->addSelect([
                    'ci.latitude',
                    'ci.longitude',
                ]);
                break;

            case 'scope_field':
                // Coordinates stored in scope_and_content - will need post-processing
                $query->addSelect([
                    'ioi.scope_and_content as raw_scope',
                    DB::raw('NULL as latitude'),
                    DB::raw('NULL as longitude'),
                ]);
                break;

            default:
                $query->addSelect([
                    DB::raw('NULL as latitude'),
                    DB::raw('NULL as longitude'),
                ]);
        }
    }

    /**
     * Add coordinate filter to query
     */
    protected function addCoordinateFilter($query): void
    {
        switch ($this->coordinateSource) {
            case 'property':
                // Filter the i18n value, matching the join in addCoordinateColumns.
                $query->whereNotNull('prop_lat_i18n.value')
                    ->where('prop_lat_i18n.value', '!=', '')
                    ->where('prop_lat_i18n.value', '!=', '0');
                break;

            case 'site_record':
                $query->whereNotNull('sr.latitude')
                    ->where('sr.latitude', '!=', 0);
                break;

            case 'map_sheet':
                $query->whereNotNull('msr.map_sheet')
                    ->where('msr.map_sheet', '!=', '');
                break;

            case 'nmmz_site':
                $query->whereNotNull('nmmz.gps_latitude')
                    ->where('nmmz.gps_latitude', '!=', 0);
                break;

            case 'dam_metadata':
                $query->whereNotNull('dim.gps_latitude')
                    ->where('dim.gps_latitude', '!=', 0);
                break;

            case 'contact_info':
                $query->whereNotNull('ci.latitude')
                    ->where('ci.latitude', '!=', 0);
                break;
        }
    }

    /**
     * Resolve configured term NAMES to term ids, once per export.
     *
     * Substring matching is why this exists. Matching 'paint' against term names
     * caught the PLACE names "Paintshop Shelter I" (48 uses) and "Scrapfield I"
     * (245) and classified those sites as painted rock art on the strength of what
     * they are called - the same failure as matching 'RiC' inside 'ameRICan'.
     *
     * Names rather than hardcoded ids, because ids are per-instance: RARI's Rock
     * Painting is 111739 and no other installation will agree. Names are resolved
     * here, scoped to the access-point taxonomies, matched in FULL rather than as
     * fragments, and expanded to child terms so a narrower term still counts.
     */
    protected function resolveTermIds(array $names): array
    {
        $names = array_values(array_filter(array_map('trim', $names)));
        if (!$names) {
            return [];
        }

        $lower = array_map(function ($n) { return mb_strtolower($n); }, $names);

        $rows = DB::table('term as t')
            ->join('term_i18n as ti', function ($join) {
                $join->on('t.id', '=', 'ti.id')
                    ->where('ti.culture', '=', $this->culture);
            })
            ->whereIn('t.taxonomy_id', $this->accessPointTaxonomies)
            ->whereIn(DB::raw('LOWER(ti.name)'), $lower)
            ->select('t.id', 't.lft', 't.rgt', 't.taxonomy_id')
            ->get();

        $ids = [];
        foreach ($rows as $r) {
            $ids[] = (int) $r->id;

            // A term filed under Rock Painting is still rock painting.
            if (null !== $r->lft && null !== $r->rgt && $r->rgt > $r->lft + 1) {
                foreach (DB::table('term')
                    ->where('taxonomy_id', '=', $r->taxonomy_id)
                    ->where('lft', '>', $r->lft)
                    ->where('rgt', '<', $r->rgt)
                    ->pluck('id')->toArray() as $k) {
                    $ids[] = (int) $k;
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Get all subject terms for an information object
     */
    protected function getSubjectTerms(int $objectId): array
    {
        $rows = DB::table('object_term_relation as otr')
            ->join('term as t', 'otr.term_id', '=', 't.id')
            ->join('term_i18n as ti', function ($join) {
                $join->on('t.id', '=', 'ti.id')
                    ->where('ti.culture', '=', $this->culture);
            })
            ->where('otr.object_id', '=', $objectId)
            ->whereIn('t.taxonomy_id', $this->accessPointTaxonomies)
            ->whereNotNull('ti.name')
            ->where('ti.name', '!=', '')
            ->distinct()
            ->select('t.id', 'ti.name')
            ->get();

        // Ids travel with the names so classification can match on the term itself
        // rather than on how it happens to be spelled.
        $this->lastTermIds = [];
        $names = [];
        foreach ($rows as $r) {
            $this->lastTermIds[] = (int) $r->id;
            $names[] = $r->name;
        }

        return $names;
    }

    /**
     * Get all place terms for an information object
     */
    protected function getPlaceTerms(int $objectId): array
    {
        $terms = DB::table('object_term_relation as otr')
            ->join('term as t', 'otr.term_id', '=', 't.id')
            ->join('term_i18n as ti', function ($join) {
                $join->on('t.id', '=', 'ti.id')
                    ->where('ti.culture', '=', $this->culture);
            })
            ->where('otr.object_id', '=', $objectId)
            ->where('t.taxonomy_id', '=', 42) // Places taxonomy
            ->pluck('ti.name')
            ->toArray();

        return $terms;
    }

    /**
     * Extract country from place terms
     */
    protected function extractCountry(array $places, array $countryList): string
    {
        foreach ($places as $place) {
            foreach ($countryList as $country) {
                if (stripos($place, $country) !== false) {
                    return $country;
                }
            }
        }
        // No match means no country. Returning the first place instead emitted site
        // names - "Ha Baroana I", "Game Pass I 7240" - in a column labelled Country,
        // which is worse than an empty cell because it looks like an answer.
        return '';
    }

    /**
     * Check if any subjects match the given terms
     */
    protected function matchesTerms(array $subjects, array $terms): bool
    {
        foreach ($subjects as $subject) {
            foreach ($terms as $term) {
                if (stripos($subject, $term) !== false) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Generate CSV string from export results
     */
    public function toCsv(array $exportResult): string
    {
        $output = fopen('php://temp', 'r+');

        // Write headers
        fputcsv($output, array_values($exportResult['headers']));

        // Write rows
        foreach ($exportResult['rows'] as $row) {
            $csvRow = [];
            foreach (array_keys($exportResult['headers']) as $key) {
                $csvRow[] = $row[$key] ?? '';
            }
            fputcsv($output, $csvRow);
        }

        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);

        return $csv;
    }

    /**
     * Write CSV to file
     */
    public function writeCsv(array $exportResult, string $filePath): int
    {
        $csv = $this->toCsv($exportResult);
        return file_put_contents($filePath, $csv);
    }

    /** Override which taxonomies count as access points. */
    public function setAccessPointTaxonomies(array $ids): self
    {
        $this->accessPointTaxonomies = array_values(array_filter(array_map('intval', $ids)));

        return $this;
    }

    /**
     * Get available coordinate sources
     */
    public static function getAvailableSources(): array
    {
        return [
            'property' => 'Property Table (custom fields)',
            'nmmz_site' => 'NMMZ Archaeological Site Table',
            'dam_metadata' => 'DAM IPTC Metadata (from images)',
            'contact_info' => 'Repository Contact Information',
            'scope_field' => 'Scope and Content Field (requires parsing)',
        ];
    }

    /**
     * Get configurable tradition terms
     */
    public function getTraditionConfig(): array
    {
        return [
            'painted' => $this->paintedTerms,
            'engraved' => $this->engravedTerms,
        ];
    }

    /**
     * Coarsen or withhold coordinates unless the caller may see them exactly.
     *
     * Delegates to ahgSiteRecordPlugin's LocalityVisibilityService rather than
     * re-implementing the rule - a second copy of a disclosure rule is a second place
     * for it to drift, and the whole point of that service is that there is one path
     * to a coordinate.
     */
    protected function applyLocalityVisibility(array $row): array
    {
        $service = 'AhgSiteRecordPlugin\\Services\\LocalityVisibilityService';

        if (!class_exists($service)) {
            return $row;   // plugin not installed: nothing gated, nothing to enforce
        }

        try {
            $user = \sfContext::hasInstance() ? \sfContext::getInstance()->getUser() : null;
            $sensitive = !isset($row['locality_sensitive']) || (bool) $row['locality_sensitive'];

            if (!$sensitive) {
                return $row;
            }

            // The site-record plugin's own rule for exports (redactRow): exact for
            // editors and administrators, otherwise what site_locality_public allows
            // (default none), map sheet and altitude withheld. It used to be applied
            // by hand here, with canSeeExact's arguments swapped and coarsen()'s pair
            // read by name, so every export - staff's too - lost its coordinates.
            $record = (object) $row;
            $locality = $service::present($record, $user);
            $row = $service::redactRow($row, $record, $user);
            if (array_key_exists('map_sheet', $row) && null === $row['map_sheet'] && !$locality['exact']) {
                $row['map_sheet'] = '';
            }
            $row['coordinate_precision'] = $locality['exact'] ? 'exact' : (!empty($locality['withheld']) ? 'withheld' : 'coarsened');
        } catch (\Throwable $e) {
            // Never fail open on a disclosure rule: if the decision cannot be made,
            // withhold.
            $row['latitude'] = null;
            $row['longitude'] = null;
            $row['map_sheet'] = '';
            $row['coordinate_precision'] = 'withheld';
        }

        return $row;
    }

    /**
     * Turn a 1:50,000 map sheet reference into a bounding cell.
     *
     * The southern African sheet convention encodes position in the code itself:
     * 3027AC means the one-degree square whose north-west corner is 30 S, 27 E,
     * then each letter halves it - A/B/C/D as NW/NE/SW/SE - giving a 15-minute
     * cell. So the reference is not a label for a position, it IS the position,
     * at about 25km.
     *
     * Two things this must not become:
     *
     * - A point. A centroid rendered as a pin reads as "the site is here", which
     *   is exactly the claim a sheet reference does not support. The cell bounds
     *   are exported alongside the centroid and the precision column says so.
     * - A way around the locality rule. The map sheet is withheld from non-staff
     *   on the record view, so a report that printed sheet codes for everyone
     *   would quietly reverse that decision. Instead the cell degrades: staff get
     *   the 15-minute cell, everyone else gets the one-degree square (~111km) and
     *   a truncated reference. That is coarser than the coarsening already applied
     *   to real coordinates, so it cannot leak more than the existing rule allows.
     */
    protected function applyMapSheetCell(array $row): array
    {
        $sheet = trim((string) ($row['map_sheet'] ?? ''));
        $row['coordinate_precision'] = 'withheld';
        $row['latitude'] = null;
        $row['longitude'] = null;
        $row['cell_north'] = null;
        $row['cell_south'] = null;
        $row['cell_west'] = null;
        $row['cell_east'] = null;
        $row['cell_size_km'] = null;

        if (!preg_match('/^(\d{2})(\d{2})([A-D])([A-D])$/i', $sheet, $m)) {
            // Withheld means withheld: do not echo the raw reference back, or a sheet
            // this parser simply failed to read becomes a disclosure of the sheet.
            $row['map_sheet'] = '';

            return $row;
        }

        $service = 'AhgSiteRecordPlugin\\Services\\LocalityVisibilityService';
        $sensitive = !isset($row['locality_sensitive']) || (bool) $row['locality_sensitive'];
        $exact = !$sensitive;

        if ($sensitive) {
            // A record marked sensitive gets the exact cell only on a positive answer
            // from the service. An absent class, a renamed method or a thrown error all
            // mean the question could not be asked, and an unasked question is not a yes.
            //
            // The earlier shape of this granted the exact cell whenever the service could
            // not be consulted, which is a guard that fails towards disclosure - the one
            // direction a locality rule must never fail in.
            try {
                if (class_exists($service) && method_exists($service, 'canSeeExact')) {
                    $user = \sfContext::hasInstance() ? \sfContext::getInstance()->getUser() : null;
                    $exact = (bool) $service::canSeeExact((object) $row, $user);   // record first, then user
                }
            } catch (\Throwable $e) {
                $exact = false;   // undecidable means coarser, never finer
            }
        }

        // Not cleared, and the public may see no location (site_locality_public,
        // default none): not even the one-degree square or the sheet's first digits.
        if (!$exact) {
            try {
                $mode = (class_exists($service) && method_exists($service, 'publicMode')) ? $service::publicMode() : 'none';
            } catch (\Throwable $e) {
                $mode = 'none';
            }
            if ('none' === $mode) {
                $row['map_sheet'] = '';

                return $row;   // coordinate_precision stays 'withheld', all cells null
            }
        }

        $south = (float) $m[1];
        $west = (float) $m[2];
        $size = 1.0;

        if ($exact) {
            foreach ([strtoupper($m[3]), strtoupper($m[4])] as $q) {
                $size /= 2;
                if ('C' === $q || 'D' === $q) {
                    $south += $size;
                }
                if ('B' === $q || 'D' === $q) {
                    $west += $size;
                }
            }
        }

        // Latitude is south of the equator throughout this grid, hence negative.
        $row['cell_north'] = round(-$south, 6);
        $row['cell_south'] = round(-($south + $size), 6);
        $row['cell_west'] = round($west, 6);
        $row['cell_east'] = round($west + $size, 6);
        $row['latitude'] = round(-($south + $size / 2), 6);
        $row['longitude'] = round($west + $size / 2, 6);
        $row['cell_size_km'] = (int) round($size * 111);
        $row['map_sheet'] = $exact ? strtoupper($sheet) : substr($sheet, 0, 4);
        $row['coordinate_precision'] = $exact ? 'map_sheet_cell_15min' : 'degree_square';

        return $row;
    }
}
