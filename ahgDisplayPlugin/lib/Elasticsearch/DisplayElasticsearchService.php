<?php
/**
 * Elasticsearch 7 Search Service for ahgDisplayPlugin
 *
 * Handles indexing and searching with display-specific fields
 */

use Illuminate\Database\Capsule\Manager as DB;
use AhgDisplay\Services\DisplayService;

class DisplayElasticsearchService
{
    protected $index;
    protected $displayService;
    protected $culture;
    protected $esHost;
    protected $esPort;
    /** @var string|null|false Document type name on Elasticsearch 6 (null = not asked yet, false = typeless server) */
    protected $docType = null;

    const INDEX_NAME = 'atom';

    // AtoM's fixed term and taxonomy ids (QubitTerm / QubitTaxonomy). Copied here
    // because bin/atom display:reindex runs without AtoM's model classes loaded.
    const TERM_CREATION_ID = 111;
    const TERM_THUMBNAIL_ID = 142;
    const TERM_PUBLISHED_ID = 160;
    const TAXONOMY_SUBJECT_ID = 35;
    const TAXONOMY_PLACE_ID = 42;
    const TAXONOMY_GENRE_ID = 78;

    public function __construct(?string $culture = null)
    {
        // No sfContext on the command line (bin/atom display:reindex crashed with
        // "The default context does not exist"): use the site's default culture.
        $this->culture = $culture
            ?? (sfContext::hasInstance() ? sfContext::getInstance()->getUser()->getCulture() : null)
            ?? sfConfig::get('sf_default_culture', 'en');

        // Target the information-object OpenSearch index for this instance
        // (e.g. archive_qubitinformationobject). This stack is OpenSearch-over-curl;
        // the display fields live on the IO index, mirroring ActorBrowseService.
        $prefix = sfConfig::get('app_opensearch_index_name', '') ?: self::searchYmlIndexName();
        if (empty($prefix)) {
            try {
                $prefix = DB::connection()->getDatabaseName();
            } catch (\Throwable $e) {
                $prefix = sfConfig::get('app_elasticsearch_index', self::INDEX_NAME);
            }
        }
        $this->index = $prefix . '_qubitinformationobject';

        $this->esHost = sfConfig::get('app_opensearch_host', 'localhost');
        $this->esPort = (int) sfConfig::get('app_opensearch_port', 9200);

        require_once __DIR__ . '/../Services/DisplayService.php';
        require_once __DIR__ . '/DisplaySearchDate.php';
        $this->displayService = new DisplayService();
    }

    /**
     * The index name AtoM itself uses: index.name in config/search.yml (the site's
     * own file), else in the search plugin's default. Until 17 Dec 2026 the database
     * name stood in for it, which only matched where the two are the same: on a site
     * whose database is atom210 and index atom, every request went to an index that
     * does not exist ("Failed to update mapping").
     */
    public static function searchYmlIndexName(?string $root = null): ?string
    {
        $root = $root ?? (sfConfig::get('sf_root_dir') ?: (defined('ATOM_ROOT') ? ATOM_ROOT : null));
        if (!$root) {
            return null;
        }
        foreach (['/config/search.yml', '/plugins/arElasticSearchPlugin/config/search.yml', '/plugins/arOpenSearchPlugin/config/search.yml'] as $file) {
            if (!is_readable($root . $file)) {
                continue;
            }
            $text = (string) file_get_contents($root . $file);
            // index:, then blank or comment lines (AtoM's stock file has both), then name: atom.
            if (preg_match('/^[ \t]*index:[ \t]*\n(?:[ \t]*(?:#[^\n]*)?\n)*[ \t]+name:[ \t]*[\'"]?([A-Za-z0-9_.-]+)/m', $text, $m)) {
                return $m[1];
            }
        }

        return null;
    }

    /**
     * Direct curl request to OpenSearch. Returns decoded JSON or null on failure.
     * $body is JSON-encoded; for _bulk pass a pre-built ndjson string via esBulk().
     */
    protected function esRequest(string $method, string $path, ?array $body = null): ?array
    {
        $url = \AtomFramework\Services\Search\SearchConnection::url($path);
        $ch = curl_init($url);
        curl_setopt_array($ch, \AtomFramework\Services\Search\SearchConnection::curlOptions());
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        ];
        if (null !== $body) {
            $opts[CURLOPT_POSTFIELDS] = json_encode($body);
        }
        curl_setopt_array($ch, $opts);
        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (false === $resp || $code < 200 || $code >= 300) {
            error_log(sprintf('DisplayES: %s %s -> HTTP %d: %s', $method, $url, $code, substr((string) $resp, 0, 300)));
            return null;
        }

        return json_decode($resp, true);
    }

    /**
     * Execute an OpenSearch _bulk request from a pre-built ndjson body.
     */
    protected function esBulk(string $ndjson): ?array
    {
        $url = \AtomFramework\Services\Search\SearchConnection::url('/_bulk');
        $ch = curl_init($url);
        curl_setopt_array($ch, \AtomFramework\Services\Search\SearchConnection::curlOptions());
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $ndjson,
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-ndjson'],
            CURLOPT_TIMEOUT => 120,
        ]);
        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (false === $resp || $code < 200 || $code >= 300) {
            error_log(sprintf('DisplayES: _bulk -> HTTP %d: %s', $code, substr((string) $resp, 0, 300)));
            return null;
        }

        return json_decode($resp, true);
    }
    
    /**
     * The index's document type on Elasticsearch 6 (AtoM 2.10 names it
     * QubitInformationObject), or null on OpenSearch and Elasticsearch 7+.
     * Elasticsearch 6 refuses the typeless mapping, _update and _bulk forms used
     * below ("Failed to update mapping" on a client site, 17 Dec 2026). OpenSearch
     * reports its own 1.x/2.x numbers, so it is told apart by its distribution.
     */
    protected function docType(): ?string
    {
        if (null === $this->docType) {
            $this->docType = false;
            $info = $this->esRequest('GET', '/');
            $major = (int) ($info['version']['number'] ?? 0);
            if ($major > 0 && $major < 7 && 'opensearch' !== ($info['version']['distribution'] ?? '')) {
                $mapping = $this->esRequest('GET', '/' . $this->index . '/_mapping');
                $types = array_keys($mapping[$this->index]['mappings'] ?? []);
                $this->docType = $types[0] ?? false;
            }
        }

        return $this->docType ?: null;
    }

    // =========================================================================
    // MAPPING MANAGEMENT
    // =========================================================================
    
    /**
     * Add display fields to existing mapping
     * Call this after AtoM's base mapping is created
     */
    public function updateMapping(): bool
    {
        $displayMapping = require __DIR__ . '/displayMapping.php';
        
        $type = $this->docType();
        $response = $this->esRequest('PUT', '/' . $this->index . '/_mapping' . ($type ? '/' . rawurlencode($type) : ''), [
            'properties' => $displayMapping,
        ]);

        return (bool) ($response['acknowledged'] ?? false);
    }
    
    /**
     * Check if display fields exist in mapping
     */
    public function hasDisplayMapping(): bool
    {
        $mapping = $this->esRequest('GET', '/' . $this->index . '/_mapping');
        $mappings = $mapping[$this->index]['mappings'] ?? [];
        $type = $this->docType();
        $properties = ($type ? ($mappings[$type]['properties'] ?? []) : ($mappings['properties'] ?? []));

        return isset($properties['display_object_type']);
    }
    
    // =========================================================================
    // INDEXING
    // =========================================================================
    
    /**
     * Get display data for indexing an information object
     */
    public function getIndexData(int $objectId): array
    {
        $data = [];
        
        // Get object type (archive/museum/gallery/library/dam) via the detector
        $objectType = \DisplayTypeDetector::detect($objectId);
        $data['display_object_type'] = $objectType;
        $data['display_domain'] = $objectType;

        // Get profile
        $profile = \DisplayTypeDetector::getProfile($objectId);
        $data['display_profile'] = $profile->code ?? null;
        
        // Get extended level
        $object = $this->getObjectData($objectId);
        if ($object) {
            $levelCode = $this->mapLevelToCode($object->level_name);
            $data['display_level_code'] = $levelCode;
        }
        
        // Build display nested object
        $data['display'] = $this->buildDisplayData($objectId, $object, $objectType);
        
        return $data;
    }
    
    /**
     * Build display nested data for ES
     */
    protected function buildDisplayData(int $objectId, ?object $object, string $objectType): array
    {
        if (!$object) return [];
        
        $display = [
            'identifier' => $object->identifier,
            'title' => $object->title,
            'level' => $object->level_name,
            'extent' => $object->extent_and_medium,
            'scope_content' => $object->scope_and_content,
            'description' => $object->scope_and_content,
        ];
        
        // Get creator/dates from events
        $events = $this->getEvents($objectId);
        foreach ($events as $event) {
            if ($event->type_id == self::TERM_CREATION_ID) { // Creation event
                if ($event->actor_name) {
                    $display['creator'] = $event->actor_name;
                    $display['creator_keyword'] = $event->actor_name;
                    // Carry the creator's actor id so the read side can suppress
                    // draft/embargoed authority records from anonymous users.
                    $display['creator_id'] = (int) ($event->actor_id ?? 0);

                    // Map to domain-specific field
                    if ($objectType === 'gallery') {
                        $display['artist'] = $event->actor_name;
                        $display['artist_keyword'] = $event->actor_name;
                    } elseif ($objectType === 'library') {
                        $display['author'] = $event->actor_name;
                        $display['author_keyword'] = $event->actor_name;
                    } elseif ($objectType === 'dam') {
                        $display['photographer'] = $event->actor_name;
                        $display['photographer_keyword'] = $event->actor_name;
                    }
                }
                
                if ($event->date) {
                    $display['date_display'] = $event->date;
                }
                if (null !== ($d = \DisplaySearchDate::normalise($event->start_date))) {
                    $display['date_start'] = $d;
                }
                if (null !== ($d = \DisplaySearchDate::normalise($event->end_date))) {
                    $display['date_end'] = $d;
                }
            }
        }
        
        // Get digital object info
        $digitalObject = $this->getDigitalObject($objectId);
        if ($digitalObject) {
            $display['has_digital_object'] = true;
            $display['thumbnail_path'] = $this->getThumbnailPath($digitalObject);
            $display['master_path'] = $digitalObject->path;
            $display['mime_type'] = $digitalObject->mime_type;
            $display['media_type'] = $this->getMediaType($digitalObject->mime_type);
        } else {
            $display['has_digital_object'] = false;
        }
        
        // Get properties for domain-specific fields
        $properties = $this->getProperties($objectId);
        // getProperties() gives lower-cased name => value.
        foreach ($properties as $name => $value) {
            if (in_array($name, ['dimensions', 'medium', 'technique', 'call_number', 'isbn', 'publisher'], true) && null !== $value) {
                $display[$name] = $value;
            }
        }
        
        // Get subjects/terms
        $terms = $this->getTerms($objectId);
        $display['subjects'] = [];
        $display['places'] = [];
        $display['genres'] = [];
        
        foreach ($terms as $term) {
            if ($term->taxonomy_id == self::TAXONOMY_SUBJECT_ID) {
                $display['subjects'][] = $term->name;
            } elseif ($term->taxonomy_id == self::TAXONOMY_PLACE_ID) {
                $display['places'][] = $term->name;
            } elseif ($term->taxonomy_id == self::TAXONOMY_GENRE_ID) {
                $display['genres'][] = $term->name;
            }
        }
        
        // Hierarchy info
        $display['child_count'] = $this->getChildCount($objectId);
        
        $ancestors = $this->getAncestorsData($objectId);
        if (!empty($ancestors)) {
            $display['ancestor_ids'] = array_column($ancestors, 'id');
            $display['ancestor_slugs'] = array_column($ancestors, 'slug');
            $display['parent_title'] = end($ancestors)->title ?? null;
        }
        
        // Museum-specific
        if ($objectType === 'museum') {
            $display['object_number'] = $object->identifier;
            $display['object_name'] = $object->title;
            $display['materials'] = $object->extent_and_medium;
        }
        
        // Library-specific
        if ($objectType === 'library') {
            $display['call_number'] = $properties['call_number'] ?? null;
            $display['isbn'] = $properties['isbn'] ?? null;
        }
        
        return array_filter($display, fn($v) => $v !== null && $v !== '' && $v !== []);
    }
    
    /**
     * Index a single document with display data
     */
    public function indexDocument(int $objectId, array $existingBody = []): array
    {
        $displayData = $this->getIndexData($objectId);
        return array_merge($existingBody, $displayData);
    }

    /**
     * Partial-update a single IO document's display fields via OpenSearch _update.
     */
    public function updateDocument(int $objectId, array $doc): bool
    {
        $type = $this->docType();
        $path = $type ? '/' . rawurlencode($type) . '/' . $objectId . '/_update' : '/_update/' . $objectId;
        $resp = $this->esRequest('POST', '/' . $this->index . $path, ['doc' => $doc]);

        return null !== $resp;
    }
    
    /**
     * Bulk update display data for existing index
     */
    public function reindexDisplayData(int $batchSize = 100, ?callable $progressCallback = null, ?int $changedWithinMinutes = null): int
    {
        // AtoM rewrites a record's whole search document on every save, which drops
        // the display fields; a scheduled run with $changedWithinMinutes puts them
        // back on recently changed records without a full pass.
        $base = function () use ($changedWithinMinutes) {
            $q = DB::table('information_object')->where('information_object.id', '>', 1);
            if (null !== $changedWithinMinutes) {
                $q->join('object', 'object.id', '=', 'information_object.id')
                    ->where('object.updated_at', '>=', date('Y-m-d H:i:s', time() - 60 * $changedWithinMinutes));
            }

            return $q;
        };

        $total = $base()->count();
        $processed = 0;
        $type = $this->docType();
        $offset = 0;
        
        while ($offset < $total) {
            $objects = $base()
                ->orderBy('information_object.id')
                ->offset($offset)
                ->limit($batchSize)
                ->pluck('information_object.id')
                ->toArray();
            
            if (empty($objects)) break;
            
            $ndjson = '';
            foreach ($objects as $objectId) {
                $displayData = $this->getIndexData($objectId);
                // Partial update: adds the display.* fields to the existing IO doc,
                // leaving all base-AtoM fields untouched.
                $ndjson .= json_encode(['update' => ['_index' => $this->index, '_id' => (string) $objectId] + ($type ? ['_type' => $type] : [])]) . "\n";
                $ndjson .= json_encode(['doc' => $displayData, 'doc_as_upsert' => false]) . "\n";
            }

            $response = $this->esBulk($ndjson);
            if (null !== $response) {
                // A refused item (a bad field value) does not fail the whole request:
                // count only the records that took, and log the first refusal.
                $refused = array_values(array_filter($response['items'] ?? [], fn ($i) => isset($i['update']['error'])));
                if ($refused) {
                    error_log(sprintf('DisplayES: %d record(s) refused in this batch, first %s: %s', count($refused),
                        $refused[0]['update']['_id'] ?? '?', substr(json_encode($refused[0]['update']['error']), 0, 300)));
                }
                $processed += count($objects) - count($refused);
                if ($progressCallback) {
                    $progressCallback($processed, $total);
                }
            } else {
                error_log('DisplayES: Bulk update failed at offset ' . $offset);
            }
            
            $offset += $batchSize;
        }
        
        return $processed;
    }
    
    // =========================================================================
    // SEARCHING
    // =========================================================================
    
    /**
     * Search with display type filter
     */
    public function search(array $params): array
    {
        $query = $params['query'] ?? '*';
        $objectType = $params['object_type'] ?? null;
        $hasDigitalObject = $params['has_digital_object'] ?? null;
        $mediaType = $params['media_type'] ?? null;
        $dateFrom = $params['date_from'] ?? null;
        $dateTo = $params['date_to'] ?? null;
        $subjects = $params['subjects'] ?? [];
        $places = $params['places'] ?? [];
        $sort = $params['sort'] ?? '_score';
        $from = $params['from'] ?? 0;
        $size = $params['size'] ?? 20;
        $aggregations = $params['aggregations'] ?? true;
        
        // Build query
        $must = [];
        $filter = [];
        
        // Main query
        if ($query !== '*') {
            $must[] = [
                'multi_match' => [
                    'query' => $query,
                    'fields' => [
                        'i18n.*.title^3',
                        'display.title^3',
                        'display.creator^2',
                        'display.identifier^2',
                        'display.description',
                        'display.subjects',
                        'autocomplete',
                    ],
                    'type' => 'best_fields',
                    'fuzziness' => 'AUTO',
                ],
            ];
        } else {
            $must[] = ['match_all' => new \stdClass()];
        }
        
        // Object type filter
        if ($objectType) {
            $filter[] = ['term' => ['display_object_type' => $objectType]];
        }
        
        // Digital object filter
        if ($hasDigitalObject !== null) {
            $filter[] = ['term' => ['display.has_digital_object' => $hasDigitalObject]];
        }
        
        // Media type filter
        if ($mediaType) {
            $filter[] = ['term' => ['display.media_type' => $mediaType]];
        }
        
        // Date range
        if ($dateFrom || $dateTo) {
            $dateRange = [];
            if ($dateFrom) $dateRange['gte'] = $dateFrom;
            if ($dateTo) $dateRange['lte'] = $dateTo;
            $filter[] = ['range' => ['display.date_start' => $dateRange]];
        }
        
        // Subject filter
        if (!empty($subjects)) {
            $filter[] = ['terms' => ['display.subjects' => $subjects]];
        }
        
        // Place filter
        if (!empty($places)) {
            $filter[] = ['terms' => ['display.places' => $places]];
        }
        
        // Publication status (only published)
        $filter[] = ['term' => ['publicationStatusId' => self::TERM_PUBLISHED_ID]];
        
        // Build sort
        // unmapped_type: until display:reindex --update-mapping has run on a site, the
        // display.* fields are not in the index and a plain sort on them is an HTTP 400.
        $sortArray = match($sort) {
            'title_asc' => [['display.title.keyword' => ['order' => 'asc', 'unmapped_type' => 'keyword']]],
            'title_desc' => [['display.title.keyword' => ['order' => 'desc', 'unmapped_type' => 'keyword']]],
            'date_asc' => [['display.date_start' => ['order' => 'asc', 'unmapped_type' => 'date']]],
            'date_desc' => [['display.date_start' => ['order' => 'desc', 'unmapped_type' => 'date']]],
            'identifier' => [['display.identifier' => ['order' => 'asc', 'unmapped_type' => 'keyword']]],
            'relevance', '_score' => [['_score' => 'desc']],
            default => [['_score' => 'desc']],
        };
        
        // Build request body
        $body = [
            'query' => [
                'bool' => [
                    'must' => $must,
                    'filter' => $filter,
                    'must_not' => $this->hiddenClause(),
                ],
            ],
            'sort' => $sortArray,
            'from' => $from,
            'size' => $size,
            '_source' => [
                'slug',
                'identifier',
                'levelOfDescriptionId',
                'publicationStatusId',
                'display_object_type',
                'display_profile',
                'display',
                'i18n',
            ],
        ];
        
        // Add aggregations
        if ($aggregations) {
            $body['aggs'] = [
                'object_types' => [
                    'terms' => ['field' => 'display_object_type', 'size' => 10],
                ],
                'media_types' => [
                    'terms' => ['field' => 'display.media_type', 'size' => 10],
                ],
                'levels' => [
                    'terms' => ['field' => 'display.level', 'size' => 20],
                ],
                'subjects' => [
                    'terms' => ['field' => 'display.subjects', 'size' => 30],
                ],
                'places' => [
                    'terms' => ['field' => 'display.places', 'size' => 30],
                ],
                'creators' => [
                    'terms' => ['field' => 'display.creator_keyword', 'size' => 20],
                ],
                'date_histogram' => [
                    'date_histogram' => [
                        'field' => 'display.date_start',
                        // Elasticsearch 6 knows only 'interval'; 7+ and OpenSearch want 'calendar_interval'.
                        ($this->docType() ? 'interval' : 'calendar_interval') => 'year',
                        'format' => 'yyyy',
                        'min_doc_count' => 1,
                    ],
                ],
                'has_digital' => [
                    'terms' => ['field' => 'display.has_digital_object'],
                ],
            ];
        }
        
        $response = $this->esRequest('POST', '/' . $this->index . '/_search', $body);
        if (null === $response) {
            return [
                'total' => 0,
                'hits' => [],
                'aggregations' => [],
                'error' => 'search request failed',
            ];
        }

        return $this->formatSearchResults($response, $params);
    }
    
    /**
     * Format search results for display
     */
    protected function formatSearchResults(array $response, array $params): array
    {
        $hits = [];
        
        foreach ($response['hits']['hits'] as $hit) {
            $source = $hit['_source'];
            $display = $source['display'] ?? [];
            
            // Get title from i18n or display
            $title = $display['title'] ?? null;
            if (!$title && isset($source['i18n'])) {
                foreach ($source['i18n'] as $culture => $i18n) {
                    if (isset($i18n['title'])) {
                        $title = $i18n['title'];
                        break;
                    }
                }
            }
            
            $hits[] = [
                'id' => (int) $hit['_id'],
                'score' => $hit['_score'],
                'slug' => $source['slug'] ?? null,
                'identifier' => $source['identifier'] ?? $display['identifier'] ?? null,
                'title' => $title,
                'object_type' => $source['display_object_type'] ?? 'archive',
                'profile' => $source['display_profile'] ?? null,
                'level' => $display['level'] ?? null,
                'creator' => $display['creator'] ?? $display['artist'] ?? $display['author'] ?? null,
                'creator_id' => $display['creator_id'] ?? null,
                'date' => $display['date_display'] ?? null,
                'description' => isset($display['description']) 
                    ? substr($display['description'], 0, 300) . '...' 
                    : null,
                'has_digital_object' => $display['has_digital_object'] ?? false,
                'thumbnail_path' => $display['thumbnail_path'] ?? null,
                'media_type' => $display['media_type'] ?? null,
                'subjects' => $display['subjects'] ?? [],
                'child_count' => $display['child_count'] ?? 0,
            ];
        }
        
        // Format aggregations
        $aggregations = [];
        if (isset($response['aggregations'])) {
            foreach ($response['aggregations'] as $name => $agg) {
                if (isset($agg['buckets'])) {
                    $aggregations[$name] = array_map(fn($b) => [
                        'key' => $b['key'],
                        'count' => $b['doc_count'],
                    ], $agg['buckets']);
                }
            }
        }
        
        return [
            // Elasticsearch 6 gives the total as a number, 7+ and OpenSearch as {value: n}.
            'total' => (int) (is_array($response['hits']['total'] ?? null) ? ($response['hits']['total']['value'] ?? 0) : ($response['hits']['total'] ?? 0)),
            'hits' => $hits,
            'aggregations' => $aggregations,
            'from' => $params['from'] ?? 0,
            'size' => $params['size'] ?? 20,
        ];
    }
    
    /**
     * Browse by object type
     */
    public function browseByType(string $objectType, array $params = []): array
    {
        $params['object_type'] = $objectType;
        $params['query'] = $params['query'] ?? '*';
        return $this->search($params);
    }
    
    /**
     * Get facet counts only
     */
    public function getFacets(array $filters = []): array
    {
        $params = array_merge($filters, [
            'size' => 0,
            'aggregations' => true,
        ]);
        
        $result = $this->search($params);
        return $result['aggregations'] ?? [];
    }
    
    /**
     * Descriptions hidden from the current user (security classification,
     * donor restriction, full embargo, ICIP, ODRL - SearchAccessFilterService)
     * as an Elasticsearch must_not clause. Fails closed: if the list cannot be
     * built, the clause excludes everything.
     */
    private function hiddenClause(): array
    {
        try {
            $userId = \sfContext::hasInstance() ? \sfContext::getInstance()->getUser()->getAttribute('user_id') : null;
            $ids = \AtomExtensions\Services\Search\SearchAccessFilterService::getInstance()
                ->getRestrictedObjectIds($userId ? (int) $userId : null);

            return [] === $ids ? [] : [['ids' => ['values' => array_map('strval', $ids)]]];
        } catch (\Throwable $e) {
            error_log('display.es_visibility_failed: ' . $e->getMessage());

            return [['match_all' => new \stdClass()]];
        }
    }

    /**
     * Autocomplete search
     */
    public function autocomplete(string $query, int $size = 10): array
    {
        $body = [
            'query' => [
                'bool' => [
                    'must' => [
                        'multi_match' => [
                            'query' => $query,
                            'fields' => [
                                'autocomplete^3',
                                'display.title^2',
                                'display.identifier',
                            ],
                            'type' => 'phrase_prefix',
                        ],
                    ],
                    'filter' => [
                        ['term' => ['publicationStatusId' => self::TERM_PUBLISHED_ID]],
                    ],
                    'must_not' => $this->hiddenClause(),
                ],
            ],
            'size' => $size,
            '_source' => ['slug', 'display.title', 'display.identifier', 'display_object_type'],
        ];
        
        $response = $this->esRequest('POST', '/' . $this->index . '/_search', $body);
        if (null === $response || !isset($response['hits']['hits'])) {
            return [];
        }

        return array_map(fn($hit) => [
            'id' => $hit['_id'],
            'slug' => $hit['_source']['slug'] ?? null,
            'title' => $hit['_source']['display']['title'] ?? 'Untitled',
            'identifier' => $hit['_source']['display']['identifier'] ?? null,
            'type' => $hit['_source']['display_object_type'] ?? 'archive',
        ], $response['hits']['hits']);
    }
    
    // =========================================================================
    // HELPER METHODS
    // =========================================================================
    
    protected function getObjectData(int $objectId): ?object
    {
        return DB::table('information_object as io')
            ->leftJoin('information_object_i18n as i18n', function($j) {
                $j->on('io.id', '=', 'i18n.id')->where('i18n.culture', '=', $this->culture);
            })
            ->leftJoin('term_i18n as lod', function($j) {
                $j->on('io.level_of_description_id', '=', 'lod.id')->where('lod.culture', '=', $this->culture);
            })
            ->leftJoin('slug', 'io.id', '=', 'slug.object_id')
            ->where('io.id', $objectId)
            ->select(
                'io.*',
                'i18n.title', 'i18n.extent_and_medium', 'i18n.scope_and_content',
                'lod.name as level_name',
                'slug.slug'
            )
            ->first();
    }
    
    protected function getEvents(int $objectId): array
    {
        return DB::table('event as e')
            ->leftJoin('event_i18n as ei', function($j) {
                $j->on('e.id', '=', 'ei.id')->where('ei.culture', '=', $this->culture);
            })
            ->leftJoin('actor_i18n as ai', function($j) {
                $j->on('e.actor_id', '=', 'ai.id')->where('ai.culture', '=', $this->culture);
            })
            ->where('e.object_id', $objectId)
            ->select('e.*', 'ei.date', 'ai.authorized_form_of_name as actor_name')
            ->get()->toArray();
    }
    
    protected function getDigitalObject(int $objectId): ?object
    {
        return DB::table('digital_object')
            ->where('object_id', $objectId)
            ->first();
    }
    
    protected function getThumbnailPath(?object $digitalObject): ?string
    {
        if (!$digitalObject) return null;
        
        // Check for thumbnail derivative
        $thumb = DB::table('digital_object')
            ->where('parent_id', $digitalObject->id)
            ->where('usage_id', self::TERM_THUMBNAIL_ID)
            ->first();
        
        return $thumb->path ?? $digitalObject->path;
    }
    
    protected function getMediaType(?string $mimeType): string
    {
        if (!$mimeType) return 'unknown';
        
        return match(true) {
            str_starts_with($mimeType, 'image/') => 'image',
            str_starts_with($mimeType, 'video/') => 'video',
            str_starts_with($mimeType, 'audio/') => 'audio',
            $mimeType === 'application/pdf' => 'document',
            str_contains($mimeType, 'document') || str_contains($mimeType, 'word') => 'document',
            str_contains($mimeType, 'spreadsheet') || str_contains($mimeType, 'excel') => 'document',
            default => 'other',
        };
    }
    
    protected function getProperties(int $objectId): array
    {
        $result = [];
        $props = DB::table('property as p')
            ->leftJoin('property_i18n as pi', function($j) {
                $j->on('p.id', '=', 'pi.id')->where('pi.culture', '=', $this->culture);
            })
            ->where('p.object_id', $objectId)
            ->select('p.name', 'pi.value')
            ->get()->toArray();
        
        foreach ($props as $p) {
            $result[strtolower($p->name)] = $p->value;
        }
        return $result;
    }
    
    protected function getTerms(int $objectId): array
    {
        return DB::table('object_term_relation as otr')
            ->join('term as t', 'otr.term_id', '=', 't.id')
            ->join('term_i18n as ti', function($j) {
                $j->on('t.id', '=', 'ti.id')->where('ti.culture', '=', $this->culture);
            })
            ->where('otr.object_id', $objectId)
            ->select('t.taxonomy_id', 'ti.name')
            ->get()->toArray();
    }
    
    protected function getChildCount(int $objectId): int
    {
        return DB::table('information_object')
            ->where('parent_id', $objectId)
            ->count();
    }

    /**
     * Ancestor chain (root-first) for hierarchy facets: [{id, slug, title}, ...].
     * Walks parent_id up to the root; capped to avoid pathological loops.
     */
    protected function getAncestorsData(int $objectId): array
    {
        $ancestors = [];
        $guard = 0;
        $current = (int) (DB::table('information_object')->where('id', $objectId)->value('parent_id') ?? 0);

        while ($current > 1 && $guard++ < 50) {
            $row = DB::table('information_object as io')
                ->leftJoin('information_object_i18n as i', function ($j) {
                    $j->on('io.id', '=', 'i.id')->where('i.culture', '=', $this->culture);
                })
                ->leftJoin('slug as s', 's.object_id', '=', 'io.id')
                ->where('io.id', $current)
                ->select('io.id', 'io.parent_id', 's.slug', 'i.title')
                ->first();
            if (!$row) {
                break;
            }
            $ancestors[] = (object) ['id' => (int) $row->id, 'slug' => $row->slug, 'title' => $row->title];
            $current = (int) ($row->parent_id ?? 0);
        }

        return array_reverse($ancestors); // root-first
    }
    
    protected function mapLevelToCode(?string $levelName): ?string
    {
        if (!$levelName) return null;
        
        $levelName = strtolower($levelName);
        
        // Try to find in display_level table
        $level = DB::table('display_level_i18n')
            ->whereRaw('LOWER(name) = ?', [$levelName])
            ->first();
        
        if ($level) {
            $code = DB::table('display_level')
                ->where('id', $level->id)
                ->value('code');
            return $code;
        }
        
        // Fallback: convert name to code
        return str_replace(' ', '_', $levelName);
    }
}
