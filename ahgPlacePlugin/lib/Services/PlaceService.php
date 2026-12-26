<?php

namespace AhgPlacePlugin\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Places with a dated name history, an authority link and a position
 * (atom-ahg-plugins#260).
 *
 * The place is the base AtoM term in the Places taxonomy - there is no second
 * place store, and the RiC-O place is serialised from the same term. Name text
 * stays in base AtoM so base browse and search keep working unchanged:
 *   - the preferred name is the term's own name (term_i18n);
 *   - every other name is a base "use for" label (other_name, type 156).
 * ahg_place_name adds what base has no field for (type, language, dates),
 * keyed on the term and the other_name row, so a name is never typed twice.
 */
class PlaceService
{
    public const PLACE_TAXONOMY = 42;          // QubitTaxonomy::PLACE_ID
    public const ALTERNATIVE_LABEL = 156;      // QubitTerm::ALTERNATIVE_LABEL_ID
    public const CREATION_EVENT = 111;         // QubitTerm::CREATION_ID
    public const TYPES = ['official', 'former', 'local', 'colonial', 'indigenous', 'variant'];

    private string $culture;

    /** @var null|array<string, callable(string): array> source => lookup, for the check script */
    private ?array $lookups;

    public function __construct(string $culture = 'en', ?array $lookups = null)
    {
        $this->culture = $culture;
        $this->lookups = $lookups;
    }

    // ------------------------------------------------------------------
    // Pure helpers (no database) - covered by testing/place-check.php
    // ------------------------------------------------------------------

    /**
     * A date as typed: '', YYYY, YYYY-MM or YYYY-MM-DD. Returns null for empty.
     *
     * @throws \InvalidArgumentException
     */
    public static function normaliseDate(?string $value): ?string
    {
        $value = trim((string) $value);
        if ('' === $value) {
            return null;
        }
        if (!preg_match('/^(\d{4})(?:-(\d{2})(?:-(\d{2}))?)?$/', $value, $m)) {
            throw new \InvalidArgumentException('Dates are a year (1820), a year and month (1820-05) or a full date (1820-05-01).');
        }
        if (isset($m[3]) && !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw new \InvalidArgumentException("{$value} is not a calendar date.");
        }
        if (isset($m[2]) && !isset($m[3]) && ((int) $m[2] < 1 || (int) $m[2] > 12)) {
            throw new \InvalidArgumentException("{$value} has no such month.");
        }

        return $value;
    }

    /** A partial date widened to the first (or last) day it can mean. */
    public static function bound(?string $date, bool $end): ?string
    {
        if (null === $date || '' === $date) {
            return null;
        }
        $parts = explode('-', $date);
        $y = $parts[0];
        $m = $parts[1] ?? ($end ? '12' : '01');
        $d = $parts[2] ?? ($end ? (new \DateTime("{$y}-{$m}-01"))->format('t') : '01');

        return "{$y}-{$m}-{$d}";
    }

    /**
     * The name in use during a record's dates.
     *
     * Only dated names count: a name with no dates says nothing about when it
     * was used. A name whose period covers the record's start beats one that
     * only overlaps; then official beats other types; then the preferred name.
     *
     * @param array<int, array{name: string, name_type: string, date_from: ?string, date_to: ?string, preferred: bool}> $names
     */
    public static function nameAt(array $names, ?string $recordFrom, ?string $recordTo): ?array
    {
        $start = self::bound($recordFrom ?: $recordTo, false);
        $end = self::bound($recordTo ?: $recordFrom, true);
        if (null === $start) {
            return null;
        }

        $best = null;
        $bestScore = -1;
        foreach ($names as $n) {
            if (empty($n['date_from']) && empty($n['date_to'])) {
                continue;
            }
            $from = self::bound($n['date_from'] ?? null, false);
            $to = self::bound($n['date_to'] ?? null, true);
            if ((null !== $from && $from > $end) || (null !== $to && $to < $start)) {
                continue;   // no overlap
            }
            $covers = (null === $from || $from <= $start) && (null === $to || $to >= $start);
            $score = ($covers ? 4 : 0) + ('official' === $n['name_type'] ? 2 : 0) + (!empty($n['preferred']) ? 1 : 0);
            if ($score > $bestScore) {
                $best = $n;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * Checks one name as submitted. Returns the clean row.
     *
     * @throws \InvalidArgumentException
     */
    public static function cleanName(array $in): array
    {
        $name = trim((string) ($in['name'] ?? ''));
        if ('' === $name || mb_strlen($name) > 1024) {
            throw new \InvalidArgumentException('A name is required (at most 1024 characters).');
        }
        $type = (string) ($in['name_type'] ?? 'official');
        if (!in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException('Unknown name type.');
        }
        $language = strtolower(trim((string) ($in['language'] ?? '')));
        if ('' !== $language && !preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8})?$/', $language)) {
            throw new \InvalidArgumentException('Language is an ISO code such as en, af, xh or zu.');
        }
        $from = self::normaliseDate($in['date_from'] ?? null);
        $to = self::normaliseDate($in['date_to'] ?? null);
        if (null !== $from && null !== $to && self::bound($from, false) > self::bound($to, true)) {
            throw new \InvalidArgumentException('The start date is after the end date.');
        }

        return [
            'name' => $name,
            'name_type' => $type,
            'language' => '' === $language ? null : $language,
            'date_from' => $from,
            'date_to' => $to,
            'note' => mb_substr(trim((string) ($in['note'] ?? '')), 0, 1024) ?: null,
        ];
    }

    /**
     * Checks a hand-entered authority link and position.
     *
     * @throws \InvalidArgumentException
     */
    public static function cleanAuthority(array $in): array
    {
        $geo = trim((string) ($in['geonames_uri'] ?? ''));
        $geoId = null;
        if ('' !== $geo) {
            if (!preg_match('~^https?://(?:www\.|sws\.)?geonames\.org/(\d+)~', $geo, $m)) {
                throw new \InvalidArgumentException('A GeoNames link looks like https://www.geonames.org/964137/.');
            }
            $geoId = $m[1];
            $geo = 'https://www.geonames.org/'.$geoId.'/';
        }
        $wd = trim((string) ($in['wikidata_uri'] ?? ''));
        if ('' !== $wd) {
            if (!preg_match('~^https?://(?:www\.)?wikidata\.org/(?:wiki|entity)/(Q\d+)$~', $wd, $m)) {
                throw new \InvalidArgumentException('A Wikidata link looks like https://www.wikidata.org/wiki/Q81725.');
            }
            $wd = 'http://www.wikidata.org/entity/'.$m[1];
        }
        $lat = trim((string) ($in['latitude'] ?? ''));
        $lng = trim((string) ($in['longitude'] ?? ''));
        if (('' === $lat) !== ('' === $lng)) {
            throw new \InvalidArgumentException('Give both latitude and longitude, or neither.');
        }
        if ('' !== $lat) {
            if (!is_numeric($lat) || !is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
                throw new \InvalidArgumentException('Latitude is -90 to 90 and longitude -180 to 180, in decimal degrees.');
            }
        }
        $geometry = trim((string) ($in['geometry'] ?? ''));
        if ('' !== $geometry && !preg_match('/^(MULTI)?(POINT|LINESTRING|POLYGON)\s*\(\s*[-0-9.,()\s]+\)$/i', $geometry)) {
            throw new \InvalidArgumentException('The shape is WKT, for example POLYGON((25.5 -33.9, 25.7 -33.9, 25.7 -34.0, 25.5 -33.9)).');
        }

        return [
            'geonames_id' => $geoId,
            'geonames_uri' => '' === $geo ? null : $geo,
            'wikidata_uri' => '' === $wd ? null : $wd,
            'latitude' => '' === $lat ? null : round((float) $lat, 7),
            'longitude' => '' === $lng ? null : round((float) $lng, 7),
            'geometry' => '' === $geometry ? null : $geometry,
        ];
    }

    /**
     * Adapter output (ahgAuthorityResolutionPlugin lookup shape) as candidate rows.
     *
     * @return array<int, array{source: string, id: string, label: string, uri: string, lat: ?float, lng: ?float, detail: string}>
     */
    public static function normaliseCandidates(string $source, array $payload): array
    {
        $out = [];
        foreach ((array) ($payload['results'] ?? []) as $r) {
            $id = (string) ($r['id'] ?? '');
            $uri = (string) ($r['uri'] ?? '');
            if ('' === $id || '' === $uri) {
                continue;
            }
            $f = (array) ($r['fields'] ?? []);
            $out[] = [
                'source' => $source,
                'id' => $id,
                'label' => (string) ($r['display_name'] ?? $id),
                'uri' => $uri,
                'lat' => isset($f['lat']) ? (float) $f['lat'] : null,
                'lng' => isset($f['lng']) ? (float) $f['lng'] : null,
                'detail' => trim(implode(', ', array_filter([
                    (string) ($f['feature_class'] ?? ''),
                    (string) ($f['admin1'] ?? ''),
                    (string) ($f['history'] ?? ''),
                ]))),
            ];
        }

        return $out;
    }

    // ------------------------------------------------------------------
    // Reads
    // ------------------------------------------------------------------

    /** The place term (id, slug, name, source_culture, parent) or null. */
    public function place(int $termId): ?object
    {
        $t = DB::table('term')
            ->join('slug', 'slug.object_id', '=', 'term.id')
            ->where('term.id', $termId)
            ->where('term.taxonomy_id', self::PLACE_TAXONOMY)
            ->select('term.id', 'term.parent_id', 'term.source_culture', 'slug.slug')
            ->first();
        if (!$t) {
            return null;
        }
        $t->name = $this->termName((int) $t->id, (string) $t->source_culture);

        return $t;
    }

    public function placeBySlug(string $slug): ?object
    {
        $id = DB::table('slug')->where('slug', $slug)->value('object_id');

        return $id ? $this->place((int) $id) : null;
    }

    /**
     * All names of a place, preferred first. Base "use for" labels that were
     * added in the term form appear too, as variants without dates.
     *
     * @return array<int, array<string, mixed>>
     */
    public function names(int $termId): array
    {
        $place = $this->place($termId);
        if (!$place) {
            return [];
        }
        $meta = DB::table('ahg_place_name')->where('term_id', $termId)->get();
        $byOther = [];
        $preferredMeta = null;
        foreach ($meta as $m) {
            if (null === $m->other_name_id) {
                $preferredMeta = $preferredMeta ?: $m;
            } else {
                $byOther[(int) $m->other_name_id] = $m;
            }
        }

        $row = function (?object $m, string $name, ?int $otherId) {
            return [
                'id' => $m ? (int) $m->id : null,
                'other_name_id' => $otherId,
                'name' => $name,
                'name_type' => $m->name_type ?? ($otherId ? 'variant' : 'official'),
                'language' => $m->language ?? null,
                'date_from' => $m->date_from ?? null,
                'date_to' => $m->date_to ?? null,
                'note' => $m->note ?? null,
                'preferred' => null === $otherId,
            ];
        };

        $out = [$row($preferredMeta, (string) $place->name, null)];
        $others = DB::table('other_name as o')
            ->join('other_name_i18n as i', function ($j) {
                $j->on('i.id', '=', 'o.id')->on('i.culture', '=', 'o.source_culture');
            })
            ->where('o.object_id', $termId)
            ->where('o.type_id', self::ALTERNATIVE_LABEL)
            ->orderBy('o.id')
            ->select('o.id', 'i.name')
            ->get();
        foreach ($others as $o) {
            $out[] = $row($byOther[(int) $o->id] ?? null, (string) $o->name, (int) $o->id);
        }

        return $out;
    }

    public function authority(int $termId): ?object
    {
        return DB::table('ahg_place_authority')->where('term_id', $termId)->first();
    }

    /** Dated parents, plus the current base parent when it is a place. */
    public function hierarchy(int $termId): array
    {
        $rows = DB::table('ahg_place_hierarchy')->where('term_id', $termId)
            ->orderBy('date_from')->get();
        $out = [];
        foreach ($rows as $r) {
            $p = $this->place((int) $r->parent_term_id);
            $out[] = [
                'id' => (int) $r->id,
                'parent_id' => (int) $r->parent_term_id,
                'parent_name' => $p->name ?? ('#'.$r->parent_term_id),
                'parent_slug' => $p->slug ?? null,
                'date_from' => $r->date_from,
                'date_to' => $r->date_to,
                'note' => $r->note,
            ];
        }

        return $out;
    }

    /**
     * Places of a record, each with its name at the record's time and now.
     * Only places this plugin holds something for are returned.
     */
    public function forRecord(int $objectId): array
    {
        $termIds = DB::table('object_term_relation as r')
            ->join('term as t', 't.id', '=', 'r.term_id')
            ->where('r.object_id', $objectId)
            ->where('t.taxonomy_id', self::PLACE_TAXONOMY)
            ->pluck('t.id')->all();
        if (!$termIds) {
            return [];
        }
        $held = DB::table('ahg_place_name')->whereIn('term_id', $termIds)->pluck('term_id')
            ->merge(DB::table('ahg_place_authority')->whereIn('term_id', $termIds)->pluck('term_id'))
            ->unique()->all();
        if (!$held) {
            return [];
        }

        [$from, $to] = $this->recordDates($objectId);
        $out = [];
        foreach ($held as $termId) {
            $place = $this->place((int) $termId);
            if (!$place) {
                continue;
            }
            $names = $this->names((int) $termId);
            $out[] = [
                'place' => $place,
                'current' => $names[0],
                'at_time' => self::nameAt($names, $from, $to),
                'others' => array_slice($names, 1),
                'authority' => $this->authority((int) $termId),
            ];
        }

        return $out;
    }

    /** Earliest start and latest end of a record's dates (creation dates first). */
    public function recordDates(int $objectId): array
    {
        foreach ([[self::CREATION_EVENT], null] as $types) {
            $q = DB::table('event')->where('object_id', $objectId)
                ->where(function ($w) {
                    $w->whereNotNull('start_date')->orWhereNotNull('end_date');
                });
            if ($types) {
                $q->whereIn('type_id', $types);
            }
            $r = $q->selectRaw('MIN(start_date) AS f, MAX(COALESCE(end_date, start_date)) AS t')->first();
            if ($r && ($r->f || $r->t)) {
                // base stores unknown month/day as 00 or 01; keep the year when so
                $clean = fn ($d) => $d ? preg_replace('/-00(-00)?$/', '', substr((string) $d, 0, 10)) : null;

                return [$clean($r->f), $clean($r->t)];
            }
        }

        return [null, null];
    }

    // ------------------------------------------------------------------
    // Writes. Each returns true when the term's own name changed.
    // ------------------------------------------------------------------

    /**
     * Add (otherNameId = 0), or change a name. otherNameId null = the preferred
     * name, which is the term's own name: changing it renames the term.
     */
    public function saveName(int $termId, ?int $otherNameId, array $input, ?int $userId): bool
    {
        $place = $this->requirePlace($termId);
        $clean = self::cleanName($input);
        $renamed = false;

        DB::connection()->transaction(function () use ($place, $termId, &$otherNameId, $clean, $userId, &$renamed) {
            if (null === $otherNameId) {
                if ($clean['name'] !== $place->name) {
                    DB::table('term_i18n')->updateOrInsert(
                        ['id' => $termId, 'culture' => $place->source_culture],
                        ['name' => $clean['name']]
                    );
                    $renamed = true;
                }
            } elseif (0 === $otherNameId) {
                $otherNameId = (int) DB::table('other_name')->insertGetId([
                    'object_id' => $termId,
                    'type_id' => self::ALTERNATIVE_LABEL,
                    'source_culture' => $place->source_culture,
                    'serial_number' => 0,
                ]);
                DB::table('other_name_i18n')->insert([
                    'id' => $otherNameId, 'culture' => $place->source_culture, 'name' => $clean['name'],
                ]);
            } else {
                $this->requireOtherName($termId, $otherNameId);
                DB::table('other_name_i18n')->updateOrInsert(
                    ['id' => $otherNameId, 'culture' => $place->source_culture],
                    ['name' => $clean['name']]
                );
            }

            $values = [
                'name_type' => $clean['name_type'],
                'language' => $clean['language'],
                'date_from' => $clean['date_from'],
                'date_to' => $clean['date_to'],
                'note' => $clean['note'],
                'updated_by' => $userId,
                'updated_at' => date('Y-m-d H:i:s'),
            ];
            $existing = $this->metaRow($termId, $otherNameId);
            if ($existing) {
                DB::table('ahg_place_name')->where('id', $existing->id)->update($values);
            } else {
                DB::table('ahg_place_name')->insert($values + ['term_id' => $termId, 'other_name_id' => $otherNameId]);
            }
        });

        return $renamed;
    }

    public function deleteName(int $termId, int $otherNameId): void
    {
        $this->requirePlace($termId);
        $this->requireOtherName($termId, $otherNameId);
        DB::connection()->transaction(function () use ($otherNameId) {
            DB::table('ahg_place_name')->where('other_name_id', $otherNameId)->delete();
            DB::table('other_name_i18n')->where('id', $otherNameId)->delete();
            DB::table('other_name')->where('id', $otherNameId)->delete();
        });
    }

    /**
     * Makes another name the preferred one: the two texts change places, so the
     * term takes the chosen name and its old name becomes a "use for" label,
     * each keeping its own type, language and dates.
     */
    public function makePreferred(int $termId, int $otherNameId, ?int $userId): bool
    {
        $place = $this->requirePlace($termId);
        $this->requireOtherName($termId, $otherNameId);

        DB::connection()->transaction(function () use ($place, $termId, $otherNameId, $userId) {
            $now = date('Y-m-d H:i:s');
            foreach ([null, $otherNameId] as $o) {
                if (!$this->metaRow($termId, $o)) {
                    DB::table('ahg_place_name')->insert([
                        'term_id' => $termId, 'other_name_id' => $o,
                        'name_type' => null === $o ? 'official' : 'variant',
                        'updated_by' => $userId, 'updated_at' => $now,
                    ]);
                }
            }
            $pref = $this->metaRow($termId, null);
            $other = $this->metaRow($termId, $otherNameId);
            $otherText = (string) DB::table('other_name_i18n')
                ->where('id', $otherNameId)->where('culture', $place->source_culture)->value('name');

            DB::table('other_name_i18n')->updateOrInsert(
                ['id' => $otherNameId, 'culture' => $place->source_culture],
                ['name' => $place->name]
            );
            DB::table('term_i18n')->updateOrInsert(
                ['id' => $termId, 'culture' => $place->source_culture],
                ['name' => $otherText]
            );
            DB::table('ahg_place_name')->where('id', $other->id)->update(['other_name_id' => null, 'updated_by' => $userId, 'updated_at' => $now]);
            DB::table('ahg_place_name')->where('id', $pref->id)->update(['other_name_id' => $otherNameId, 'updated_by' => $userId, 'updated_at' => $now]);
        });

        return true;
    }

    public function saveAuthority(int $termId, array $input, ?int $userId): void
    {
        $this->requirePlace($termId);
        $clean = self::cleanAuthority($input);
        DB::table('ahg_place_authority')->updateOrInsert(['term_id' => $termId], $clean + [
            'source' => 'manual',
            'accepted_by' => $userId,
            'accepted_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Candidate matches for a name, from the lookups ahgAuthorityResolutionPlugin
     * already has (GeoNames, Wikidata, both cached) and the offline gazetteer
     * that ahgAIPlugin loads. Nothing here calls a web service itself.
     *
     * @return array{candidates: array, notes: string[]}
     */
    public function candidates(string $query): array
    {
        $query = trim($query);
        $candidates = [];
        $notes = [];
        if ('' === $query) {
            return ['candidates' => [], 'notes' => []];
        }
        foreach ($this->lookups() as $source => $lookup) {
            try {
                $payload = $lookup($query);
                if (!empty($payload['error'])) {
                    $notes[] = "{$source}: ".$payload['error'];
                }
                $candidates = array_merge($candidates, self::normaliseCandidates($source, $payload));
            } catch (\Throwable $e) {
                $notes[] = "{$source}: ".$e->getMessage();
            }
        }

        return ['candidates' => $candidates, 'notes' => $notes];
    }

    /**
     * Stores the match the archivist chose. The candidate is looked up again on
     * the server (a cache hit), so nothing posted by the browser is trusted.
     *
     * @throws \InvalidArgumentException
     */
    public function acceptCandidate(int $termId, string $query, string $source, string $id, ?int $userId): array
    {
        $this->requirePlace($termId);
        $chosen = null;
        foreach ($this->candidates($query)['candidates'] as $c) {
            if ($c['source'] === $source && $c['id'] === $id) {
                $chosen = $c;

                break;
            }
        }
        if (!$chosen) {
            throw new \InvalidArgumentException('That match is no longer offered. Search again.');
        }

        $values = ['updated_at' => date('Y-m-d H:i:s'), 'accepted_by' => $userId, 'accepted_at' => date('Y-m-d H:i:s')];
        if ('wikidata' === $source) {
            $values['wikidata_uri'] = $chosen['uri'];
        } else {
            $values['geonames_id'] = $chosen['id'];
            $values['geonames_uri'] = $chosen['uri'];
        }
        if (null !== $chosen['lat'] && null !== $chosen['lng']) {
            $values['latitude'] = round($chosen['lat'], 7);
            $values['longitude'] = round($chosen['lng'], 7);
            $values['source'] = $source;
        }
        DB::table('ahg_place_authority')->updateOrInsert(['term_id' => $termId], $values);

        return $chosen;
    }

    /** @throws \InvalidArgumentException */
    public function addParent(int $termId, string $parentRef, array $input): void
    {
        $this->requirePlace($termId);
        $parentRef = trim($parentRef);
        $parent = $this->placeBySlug($parentRef);
        if (!$parent) {
            $ids = DB::table('term_i18n as i')->join('term as t', 't.id', '=', 'i.id')
                ->where('t.taxonomy_id', self::PLACE_TAXONOMY)->where('i.name', $parentRef)
                ->distinct()->pluck('t.id')->all();
            if (1 !== count($ids)) {
                throw new \InvalidArgumentException(0 === count($ids)
                    ? 'No place has that name.'
                    : 'Several places have that name; give the place\'s URL name (slug) instead.');
            }
            $parent = $this->place((int) $ids[0]);
        }
        if ((int) $parent->id === $termId) {
            throw new \InvalidArgumentException('A place cannot be within itself.');
        }
        $from = self::normaliseDate($input['date_from'] ?? null);
        $to = self::normaliseDate($input['date_to'] ?? null);
        if (null !== $from && null !== $to && self::bound($from, false) > self::bound($to, true)) {
            throw new \InvalidArgumentException('The start date is after the end date.');
        }
        DB::table('ahg_place_hierarchy')->insert([
            'term_id' => $termId,
            'parent_term_id' => (int) $parent->id,
            'date_from' => $from,
            'date_to' => $to,
            'note' => mb_substr(trim((string) ($input['note'] ?? '')), 0, 1024) ?: null,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function deleteParent(int $termId, int $rowId): void
    {
        DB::table('ahg_place_hierarchy')->where('id', $rowId)->where('term_id', $termId)->delete();
    }

    // ------------------------------------------------------------------
    // RiC-O
    // ------------------------------------------------------------------

    /**
     * The place as a rico:Place in JSON-LD. The @id is the one ahgRicManagePlugin
     * gives the same term inside a record's export (site base URL + slug), so the
     * two join into one node.
     */
    public function rico(int $termId, string $baseUrl): array
    {
        $place = $this->requirePlace($termId);
        $baseUrl = rtrim($baseUrl, '/');
        $id = $baseUrl.'/'.$place->slug;
        $date = function (?string $d) {
            return [
                '@type' => 'rico:SingleDate',
                'rico:expressedDate' => $d,
                'rico:normalizedDateValue' => $d,
            ];
        };

        $node = [
            '@id' => $id,
            '@type' => 'rico:Place',
            'rico:name' => (string) $place->name,
            'rico:hasOrHadPlaceName' => [],
        ];
        foreach ($this->names($termId) as $i => $n) {
            $pn = [
                '@id' => $id.'#name-'.($n['other_name_id'] ?: 'preferred'),
                '@type' => 'rico:PlaceName',
                'rico:textualValue' => (string) $n['name'],
                'openricx:nameType' => $n['name_type'],
                'openricx:isPreferred' => (bool) $n['preferred'],
            ];
            if ($n['language']) {
                $pn['rico:hasOrHadLanguage'] = ['@type' => 'rico:Language', 'rico:name' => $n['language']];
            }
            if ($n['date_from']) {
                $pn['rico:hasBeginningDate'] = $date($n['date_from']);
            }
            if ($n['date_to']) {
                $pn['rico:hasEndDate'] = $date($n['date_to']);
            }
            $node['rico:hasOrHadPlaceName'][] = $pn;
        }

        $auth = $this->authority($termId);
        if ($auth) {
            $same = array_values(array_filter([$auth->geonames_uri, $auth->wikidata_uri]));
            if ($same) {
                $node['owl:sameAs'] = array_map(fn ($u) => ['@id' => $u], $same);
            }
            if (null !== $auth->latitude || $auth->geometry) {
                $loc = ['@id' => $id.'#location', '@type' => 'rico:PhysicalLocation'];
                if (null !== $auth->latitude) {
                    $loc['rico:latitude'] = ['@value' => (string) (float) $auth->latitude, '@type' => 'xsd:decimal'];
                    $loc['rico:longitude'] = ['@value' => (string) (float) $auth->longitude, '@type' => 'xsd:decimal'];
                }
                if ($auth->geometry) {
                    $loc['rico:geographicalCoordinates'] = (string) $auth->geometry;
                }
                $node['rico:hasOrHadPhysicalLocation'] = $loc;
            }
        }

        $graph = [];
        $parent = $place->parent_id ? $this->place((int) $place->parent_id) : null;
        if ($parent) {
            $node['rico:isOrWasPartOf'][] = ['@id' => $baseUrl.'/'.$parent->slug];
        }
        foreach ($this->hierarchy($termId) as $h) {
            if (!$h['parent_slug']) {
                continue;
            }
            $target = $baseUrl.'/'.$h['parent_slug'];
            $node['rico:isOrWasPartOf'][] = ['@id' => $target];
            // The dates belong to the relation, so it is stated as one as well.
            $rel = [
                '@id' => $id.'#within-'.$h['id'],
                '@type' => 'rico:Relation',
                'rico:relationHasSource' => ['@id' => $id],
                'rico:relationHasTarget' => ['@id' => $target],
            ];
            if ($h['date_from']) {
                $rel['rico:hasBeginningDate'] = $date($h['date_from']);
            }
            if ($h['date_to']) {
                $rel['rico:hasEndDate'] = $date($h['date_to']);
            }
            $graph[] = $rel;
        }

        return [
            '@context' => [
                'rico' => 'https://www.ica.org/standards/RiC/ontology#',
                'owl' => 'http://www.w3.org/2002/07/owl#',
                'xsd' => 'http://www.w3.org/2001/XMLSchema#',
                'openricx' => 'https://openric.org/ns/ext/v1#',
            ],
            '@graph' => array_merge([$node], $graph),
        ];
    }

    // ------------------------------------------------------------------
    // Search index
    // ------------------------------------------------------------------

    /**
     * Brings the term's search document up to date (its "use for" names are
     * what place browse searches). A renamed term also queues base AtoM's own
     * job that refreshes the descriptions using it, as base term edit does.
     */
    public function reindex(int $termId, bool $renamed): void
    {
        if (!class_exists('QubitSearch') || !class_exists('QubitTerm')) {
            return;
        }
        try {
            // Base AtoM wraps the request in a Propel transaction on its own
            // connection (QubitTransactionFilter). Its snapshot predates the
            // writes above, so the search document would be built from the old
            // names (VM test, 26 Dec 2026). A fresh transaction there sees them.
            if (class_exists('Propel')) {
                $conn = \Propel::getConnection();
                if (method_exists($conn, 'isInTransaction') ? $conn->isInTransaction() : $conn->inTransaction()) {
                    $conn->commit();
                    $conn->beginTransaction();
                }
            }
            if ($term = \QubitTerm::getById($termId)) {
                \QubitSearch::getInstance()->update($term);
            }
            if ($renamed && class_exists('QubitJob')) {
                $ioIds = DB::table('object_term_relation as r')
                    ->join('object as o', 'o.id', '=', 'r.object_id')
                    ->where('r.term_id', $termId)->where('o.class_name', 'QubitInformationObject')
                    ->pluck('r.object_id')->all();
                if ($ioIds) {
                    \QubitJob::runJob('arUpdateEsIoDocumentsJob', [
                        'ioIds' => $ioIds, 'updateIos' => true, 'updateDescendants' => false, 'objectId' => $termId,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            error_log('ahgPlacePlugin: search update failed for term '.$termId.': '.$e->getMessage());
        }
    }

    // ------------------------------------------------------------------

    private function termName(int $termId, string $sourceCulture): string
    {
        $names = DB::table('term_i18n')->where('id', $termId)
            ->whereIn('culture', array_unique([$this->culture, $sourceCulture]))
            ->pluck('name', 'culture');

        return (string) ($names[$this->culture] ?? $names[$sourceCulture] ?? '');
    }

    private function requirePlace(int $termId): object
    {
        $p = $this->place($termId);
        if (!$p) {
            throw new \InvalidArgumentException('Not a place.');
        }

        return $p;
    }

    private function requireOtherName(int $termId, int $otherNameId): void
    {
        $ok = DB::table('other_name')->where('id', $otherNameId)->where('object_id', $termId)
            ->where('type_id', self::ALTERNATIVE_LABEL)->exists();
        if (!$ok) {
            throw new \InvalidArgumentException('No such name on this place.');
        }
    }

    private function metaRow(int $termId, ?int $otherNameId): ?object
    {
        $q = DB::table('ahg_place_name')->where('term_id', $termId);
        null === $otherNameId ? $q->whereNull('other_name_id') : $q->where('other_name_id', $otherNameId);

        return $q->first();
    }

    /** @return array<string, callable(string): array> */
    private function lookups(): array
    {
        if (null !== $this->lookups) {
            return $this->lookups;
        }
        $lookups = [];
        $dir = rtrim((string) (class_exists('sfConfig') ? \sfConfig::get('sf_plugins_dir') : ''), '/')
            .'/ahgAuthorityResolutionPlugin/lib/Services/Lookup/Adapters/';
        foreach (['geonames' => 'GeoNamesAdapter', 'wikidata' => 'WikidataAdapter'] as $source => $class) {
            $fqcn = 'AtomFramework\\Services\\AuthorityResolution\\Lookup\\Adapters\\'.$class;
            if (!class_exists($fqcn, false) && is_file($dir.$class.'.php')) {
                require_once $dir.$class.'.php';
            }
            if (class_exists($fqcn, false)) {
                $adapter = new $fqcn();
                $lookups[$source] = fn (string $q) => $adapter->isEnabled()
                    ? $adapter->lookup('PLACE', $q)
                    : ['results' => [], 'error' => 'not switched on in Authority Resolution lookup settings'];
            }
        }
        if (DB::schema()->hasTable('ahg_gazetteer_place')) {
            $lookups['gazetteer'] = function (string $q) {
                $key = preg_replace("/[\\s\\-'\x{2019}.]+/u", '', mb_strtolower($q));
                $rows = DB::table('ahg_gazetteer_place')->where('name_key', $key)->limit(10)->get();
                $results = [];
                foreach ($rows as $r) {
                    $results[] = [
                        'id' => (string) $r->source_id,
                        'uri' => 'geonames' === $r->source ? 'https://www.geonames.org/'.$r->source_id.'/' : '',
                        'display_name' => $r->name.($r->country_code ? ', '.$r->country_code : ''),
                        'fields' => ['lat' => $r->latitude, 'lng' => $r->longitude, 'feature_class' => $r->feature_code],
                    ];
                }

                return ['results' => $results];
            };
        }

        return $lookups;
    }
}
