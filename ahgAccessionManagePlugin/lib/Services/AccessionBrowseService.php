<?php

namespace AhgAccessionManage\Services;

use Illuminate\Database\Capsule\Manager as DB;

class AccessionBrowseService
{
    protected string $culture;
    protected string $esHost;
    protected int $esPort;
    protected string $indexName;

    public function __construct(string $culture = 'en')
    {
        $this->culture = $culture;
        $this->esHost = \sfConfig::get('app_opensearch_host', 'localhost');
        $this->esPort = (int) \sfConfig::get('app_opensearch_port', 9200);

        $indexName = \sfConfig::get('app_opensearch_index_name', '');
        if (empty($indexName)) {
            try {
                $dbName = DB::connection()->getDatabaseName();
            } catch (\Exception $e) {
                $dbName = 'archive';
            }
            $indexName = $dbName;
        }
        $this->indexName = $indexName . '_qubitaccession';
    }

    /**
     * Browse facets, as upstream AtoM 2.11 adds them (artefactual/atom#2207,
     * catalog #317): request parameter => index field. The four term facets
     * resolve to term names, donor and creator to actor names.
     */
    public const AGGS = [
        'acquisitionType' => 'acquisitionType.id',
        'resourceType' => 'resourceType.id',
        'processingStatus' => 'processingStatus.id',
        'processingPriority' => 'processingPriority.id',
        'donor' => 'donors.id',
        'creator' => 'creators.id',
    ];

    public function browse(array $params): array
    {
        $page = max(1, (int) ($params['page'] ?? 1));
        $limit = max(1, min(100, (int) ($params['limit'] ?? \sfConfig::get('app_hits_per_page', 30))));
        $skip = ($page - 1) * $limit;

        $maxResultWindow = (int) \sfConfig::get('app_opensearch_max_result_window', 10000);
        if ($skip + $limit > $maxResultWindow) {
            $skip = max(0, $maxResultWindow - $limit);
            $page = (int) floor($skip / $limit) + 1;
        }

        $query = $this->buildQuery($params);
        if (null === $query) {
            return ['hits' => [], 'total' => 0, 'page' => $page, 'limit' => $limit, 'aggs' => [], 'filters' => []];
        }
        [$boolQuery, $filters] = $query;

        // Sort
        $sort = $this->buildSort(
            $params['sort'] ?? 'lastUpdated',
            $params['sortDir'] ?? 'desc'
        );

        // Source fields
        $source = [
            'slug',
            'identifier',
            'date',
            'updatedAt',
            'i18n',
        ];

        $body = [
            'size' => $limit,
            'from' => $skip,
            '_source' => $source,
            'query' => ['bool' => $boolQuery],
            'sort' => $sort,
            'aggs' => array_map(fn ($field) => ['terms' => ['field' => $field, 'size' => 10]], self::AGGS),
        ];

        $response = $this->esRequest($this->indexName, '/_search', $body);

        if (!$response) {
            return [
                'hits' => [],
                'total' => 0,
                'page' => $page,
                'limit' => $limit,
                'aggs' => [],
                'filters' => $filters,
            ];
        }

        $hits = [];
        foreach ($response['hits']['hits'] ?? [] as $hit) {
            $doc = $hit['_source'] ?? [];
            $doc['_id'] = $hit['_id'];
            $hits[] = $doc;
        }

        $total = $response['hits']['total']['value'] ?? 0;

        // Enrich with V2 data (status, priority, assigned) if available
        try {
            $ids = array_filter(array_map(fn($h) => $h['_id'] ?? null, $hits));
            if (!empty($ids)) {
                $v2Map = DB::table('accession_v2')
                    ->whereIn('accession_id', $ids)
                    ->get()
                    ->keyBy('accession_id');

                foreach ($hits as &$hit) {
                    $hid = $hit['_id'] ?? null;
                    if ($hid && isset($v2Map[$hid])) {
                        $v2 = $v2Map[$hid];
                        $hit['v2_status'] = $v2->status;
                        $hit['v2_priority'] = $v2->priority;
                        $hit['v2_assigned_to'] = $v2->assigned_to;
                    }
                }
                unset($hit);
            }
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // V2 tables may not exist yet
        }

        // CAAIS 1.1 repository name for the browse column (#203).
        try {
            $ids = array_filter(array_map(fn($h) => $h['_id'] ?? null, $hits));
            if (!empty($ids) && $this->caaisInstalled()) {
                $c = $this->culture;
                $names = DB::table('accession_caais')
                    ->join('actor', 'actor.id', '=', 'accession_caais.repository_id')
                    ->leftJoin('actor_i18n as cur', function ($j) use ($c) {
                        $j->on('cur.id', '=', 'actor.id')->where('cur.culture', '=', $c);
                    })
                    ->leftJoin('actor_i18n as src', function ($j) {
                        $j->on('src.id', '=', 'actor.id')->on('src.culture', '=', 'actor.source_culture');
                    })
                    ->whereIn('accession_caais.accession_id', $ids)
                    ->selectRaw('accession_caais.accession_id, COALESCE(cur.authorized_form_of_name, src.authorized_form_of_name) AS name')
                    ->pluck('name', 'accession_id')
                    ->all();

                foreach ($hits as &$hit) {
                    $hit['repository_name'] = $names[$hit['_id'] ?? 0] ?? null;
                }
                unset($hit);
            }
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
        }

        return [
            'hits' => $hits,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'aggs' => $this->populateAggs($response['aggregations'] ?? []),
            'filters' => $filters,
        ];
    }

    /**
     * The bool query and applied facet filters for a browse, shared by the
     * list and the CSV export so both select the same accessions: text
     * search, CAAIS repository, accessions hidden from this user, and the
     * selected facets. Null when the repository filter matches nothing.
     *
     * @return null|array{0: array, 1: array<string, int>}
     */
    public function buildQuery(array $params): ?array
    {
        $c = $this->culture;

        $must = [];

        // Text search
        $subquery = trim($params['subquery'] ?? '');
        if ('' !== $subquery) {
            $fields = [
                "identifier^10",
                "donors.i18n.{$c}.authorizedFormOfName^10",
                "i18n.{$c}.title^10",
                "i18n.{$c}.scopeAndContent^10",
                "i18n.{$c}.locationInformation^5",
                "i18n.{$c}.processingNotes^5",
                "i18n.{$c}.sourceOfAcquisition^5",
                "i18n.{$c}.archivalHistory^5",
                "i18n.{$c}.appraisal",
                "i18n.{$c}.physicalCharacteristics",
                "i18n.{$c}.receivedExtentUnits",
                "acquisitionType.i18n.{$c}.name",
                "processingPriority.i18n.{$c}.name",
                "processingStatus.i18n.{$c}.name",
                "resourceType.i18n.{$c}.name",
                "alternativeIdentifiers.i18n.{$c}.name",
                "creators.i18n.{$c}.authorizedFormOfName",
                "alternativeIdentifiers.i18n.{$c}.note",
                "alternativeIdentifiers.type.i18n.{$c}.name",
                "accessionEvents.i18n.{$c}.agent",
                "accessionEvents.type.i18n.{$c}.name",
                "accessionEvents.notes.i18n.{$c}.content",
                "donors.contactInformations.contactPerson",
                "accessionEvents.dateString",
            ];

            $must[] = [
                'query_string' => [
                    'query' => $subquery,
                    'fields' => $fields,
                    'default_operator' => 'AND',
                ],
            ];
        }

        // Build bool query
        $boolQuery = [];
        if (!empty($must)) {
            $boolQuery['must'] = $must;
        } else {
            $boolQuery['must'] = [['match_all' => new \stdClass()]];
        }

        // CAAIS 1.1 repository filter (#203). The repository lives in the
        // accession_caais side table, not in the search index, so the matching
        // accession ids are looked up here and handed to the search as a filter.
        $repositoryId = (int) ($params['repository'] ?? 0);
        if ($repositoryId > 0) {
            $repoIds = $this->accessionIdsForRepository($repositoryId);
            if ([] === $repoIds) {
                return null;
            }
            $boolQuery['filter'] = [['ids' => ['values' => array_map('strval', $repoIds)]]];
        }

        // Accessions hidden from this user (#217)
        $exclude = array_map('strval', array_map('intval', $params['exclude'] ?? []));
        if ($exclude) {
            $boolQuery['must_not'] = [['ids' => ['values' => $exclude]]];
        }

        // Selected facets (#317). Ids only: anything else in the URL is ignored.
        $filters = [];
        foreach (self::AGGS as $name => $field) {
            $value = self::facetId($params[$name] ?? null);
            if (null !== $value) {
                $filters[$name] = $value;
                $boolQuery['filter'][] = ['term' => [$field => $value]];
            }
        }

        return [$boolQuery, $filters];
    }

    /** A selected facet value: a term or actor id, or null for anything else. */
    private static function facetId($value): ?int
    {
        return is_scalar($value) && ctype_digit((string) $value) ? (int) $value : null;
    }

    /**
     * Slugs of every accession the browse would list, for the CSV export
     * (artefactual/atom#2207: the export honours the browse filters).
     *
     * ['*'] when nothing narrows the browse, which base AtoM's export job
     * reads as "all accessions"; [] when nothing matches; null when more
     * match than $cap.
     *
     * ponytail: the base job filters by a terms query on slug, and
     * Elasticsearch refuses more than 65536 terms (index.max_terms_count), so
     * a narrowed export is capped below that; past it the user narrows
     * further. Upgrade path: an export job of our own that runs the bool query.
     */
    public function matchingSlugs(array $params, int $cap = 60000): ?array
    {
        $narrowed = '' !== trim($params['subquery'] ?? '')
            || (int) ($params['repository'] ?? 0) > 0
            || !empty($params['exclude']);
        foreach (array_keys(self::AGGS) as $name) {
            $narrowed = $narrowed || null !== self::facetId($params[$name] ?? null);
        }
        if (!$narrowed) {
            return ['*'];
        }

        $query = $this->buildQuery($params);
        if (null === $query) {
            return [];
        }

        $slugs = [];
        $response = $this->esRequest($this->indexName, '/_search?scroll=1m', [
            'size' => 1000,
            '_source' => ['slug'],
            'query' => ['bool' => $query[0]],
            'sort' => ['_doc'],
        ]);
        while (is_array($response) && !empty($response['hits']['hits'])) {
            foreach ($response['hits']['hits'] as $hit) {
                if (!empty($hit['_source']['slug'])) {
                    $slugs[] = (string) $hit['_source']['slug'];
                }
            }
            if (count($slugs) > $cap) {
                return null;
            }
            if (empty($response['_scroll_id'])) {
                break;
            }
            $response = $this->esRequest('', '_search/scroll', ['scroll' => '1m', 'scroll_id' => $response['_scroll_id']]);
        }

        return $slugs;
    }

    /**
     * Buckets as the theme's search/aggregation partial expects them:
     * key, display, doc_count. Names in the user's culture, else the source
     * culture; a bucket whose id no longer resolves is dropped.
     */
    protected function populateAggs(array $raw): array
    {
        $ids = ['term' => [], 'actor' => []];
        foreach (self::AGGS as $name => $field) {
            foreach ($raw[$name]['buckets'] ?? [] as $b) {
                $ids[in_array($name, ['donor', 'creator'], true) ? 'actor' : 'term'][] = (int) $b['key'];
            }
        }

        $c = $this->culture;
        $names = ['term' => [], 'actor' => []];
        foreach (['term' => 'name', 'actor' => 'authorized_form_of_name'] as $table => $column) {
            if ([] === $ids[$table]) {
                continue;
            }
            $names[$table] = DB::table($table)
                ->leftJoin("{$table}_i18n as cur", function ($j) use ($table, $c) {
                    $j->on('cur.id', '=', "{$table}.id")->where('cur.culture', '=', $c);
                })
                ->leftJoin("{$table}_i18n as src", function ($j) use ($table) {
                    $j->on('src.id', '=', "{$table}.id")->on('src.culture', '=', "{$table}.source_culture");
                })
                ->whereIn("{$table}.id", array_unique($ids[$table]))
                ->selectRaw("{$table}.id, COALESCE(NULLIF(cur.{$column}, ''), src.{$column}) AS name")
                ->pluck('name', 'id')
                ->all();
        }

        $aggs = [];
        foreach (self::AGGS as $name => $field) {
            $table = in_array($name, ['donor', 'creator'], true) ? 'actor' : 'term';
            $aggs[$name] = [];
            foreach ($raw[$name]['buckets'] ?? [] as $b) {
                $label = $names[$table][(int) $b['key']] ?? null;
                if (null !== $label && '' !== $label) {
                    $aggs[$name][] = ['key' => (int) $b['key'], 'display' => $label, 'doc_count' => (int) $b['doc_count']];
                }
            }
        }

        return $aggs;
    }

    /** Accession ids whose CAAIS 1.1 repository is $repositoryId. */
    protected function accessionIdsForRepository(int $repositoryId): array
    {
        if (!$this->caaisInstalled()) {
            return [];
        }

        return DB::table('accession_caais')
            ->where('repository_id', $repositoryId)
            ->pluck('accession_id')
            ->map(fn($id) => (int) $id)
            ->all();
    }

    protected function caaisInstalled(): bool
    {
        require_once __DIR__.'/CaaisProfileService.php';

        return (new CaaisProfileService($this->culture))->installed();
    }

    protected function buildSort(string $sort, string $dir): array
    {
        $c = $this->culture;
        $direction = ('asc' === strtolower($dir)) ? 'asc' : 'desc';

        return match ($sort) {
            'identifier', 'accessionNumber' => [
                ['identifier.untouched' => ['order' => $direction, 'unmapped_type' => 'keyword']],
            ],
            'title', 'alphabetic' => [
                ["i18n.{$c}.title.alphasort" => ['order' => $direction, 'unmapped_type' => 'keyword']],
            ],
            'acquisitionDate' => [
                ['date' => ['order' => $direction, 'missing' => '_last']],
            ],
            'relevance' => [],
            default => [
                ['updatedAt' => ['order' => $direction]],
            ],
        };
    }

    public function extractI18nField(array $doc, string $field): string
    {
        $cultures = [$this->culture, 'en', 'fr', 'es'];
        foreach ($cultures as $c) {
            if (!empty($doc['i18n'][$c][$field])) {
                return $doc['i18n'][$c][$field];
            }
        }

        return '';
    }

    protected function esRequest(string $index, string $endpoint, array $body): ?array
    {
        $url = \AtomFramework\Services\Search\SearchConnection::url('/'.$index.$endpoint);

        $ch = curl_init($url);
        curl_setopt_array($ch, \AtomFramework\Services\Search\SearchConnection::curlOptions());
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($body),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (200 !== $httpCode || false === $response) {
            error_log(sprintf(
                'ahgAccessionManagePlugin ES error: HTTP %d, URL: %s',
                $httpCode,
                $url
            ));

            return null;
        }

        return json_decode($response, true);
    }
}
