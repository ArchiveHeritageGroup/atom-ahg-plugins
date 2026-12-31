<?php

use AtomFramework\Http\Controllers\AhgController;
use Illuminate\Database\Capsule\Manager as DB;
use AhgDisplay\Services\DisplayService;
use AhgDisplay\Services\DisplayModeService;

class displayActions extends AhgController
{
    /** @var int[]|null|false false = not computed yet */
    protected $hiddenIdsCache = false;

    protected $service;
    protected $modeService;

    public function boot(): void
    {
        require_once $this->config('sf_plugins_dir') . '/ahgDisplayPlugin/lib/Services/DisplayService.php';
        require_once $this->config('sf_plugins_dir') . '/ahgDisplayPlugin/lib/Services/DisplayTypeDetector.php';
        require_once $this->config('sf_plugins_dir') . '/ahgDisplayPlugin/lib/Services/DisplayModeService.php';
        require_once $this->config('sf_plugins_dir') . '/ahgDisplayPlugin/lib/Services/FuzzySearchService.php';
        require_once $this->config('sf_plugins_dir') . '/ahgDisplayPlugin/lib/Services/DynamicFacetService.php';
        require_once $this->config('sf_plugins_dir') . '/ahgDisplayPlugin/lib/Repositories/DisplayPreferenceRepository.php';
        require_once $this->config('sf_plugins_dir') . '/ahgDisplayPlugin/lib/Repositories/GlobalDisplaySettingsRepository.php';
        require_once $this->config('sf_plugins_dir') . '/ahgDisplayPlugin/lib/Repositories/UserBrowseSettingsRepository.php';
        $this->service = new DisplayService();
        $this->modeService = new DisplayModeService();
        $this->normaliseBrowseRequest();
    }

    /**
     * Browse filters are single values. A crafted ?level[]=x or ?type[]=x reached the queries, the
     * templates and the router as an array and broke the page (TypeError, truncated output). For the
     * browse family of actions, any array parameter except the vocabulary filters (vf) is dropped as if
     * absent, before the action, its services or its templates read it. The media filter is a MIME
     * top-level word (image, audio, video, text, application, model); ?media=print is base AtoM's print
     * preview switch, not a media type, so it is dropped too.
     */
    private function normaliseBrowseRequest(): void
    {
        $action = $this->getActionName();
        if (!in_array($action, ['index', 'browse', 'browseAjax', 'print', 'exportCsv'], true)) {
            return;
        }
        $request = $this->getRequest();
        if (!is_object($request) || !method_exists($request, 'getParameterHolder')) {
            return;
        }
        $holder = $request->getParameterHolder();
        $clean = self::cleanBrowseParams($holder->getAll());
        foreach (array_keys($holder->getAll()) as $name) {
            if (!array_key_exists($name, $clean)) {
                $holder->remove($name);
            }
        }
    }

    /**
     * The browse parameters with array values (other than vf) and a non-MIME media value left out. Used on
     * the request's parameter holder and on every raw copy of the query string (getGetParameters), which
     * the page links and citations are built from.
     */
    private static function cleanBrowseParams(array $params): array
    {
        foreach ($params as $name => $value) {
            if (is_array($value) && 'vf' !== $name) {
                unset($params[$name]);
            }
        }
        $media = $params['media'] ?? null;
        if (null !== $media && ('print' === $media || !preg_match('/^[a-z]+$/', (string) $media))) {
            unset($params['media']);
        }

        return $params;
    }

    public function executeIndex($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }

        $this->profiles = DB::table('display_profile as dp')
            ->leftJoin('display_profile_i18n as dpi', function($j) {
                $j->on('dp.id', '=', 'dpi.id')->where('dpi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->select('dp.*', 'dpi.name')
            ->orderBy('dp.domain')->orderBy('dp.sort_order')
            ->get()->toArray();

        $this->levels = $this->service->getLevels();
        $this->collectionTypes = $this->service->getCollectionTypes();

        $this->stats = [
            'total_objects' => DB::table('information_object')->where('id', '>', 1)->count(),
            'configured_objects' => DB::table('display_object_config')->count(),
            'by_type' => DB::table('display_object_config')
                ->select('object_type', DB::raw('COUNT(*) as count'))
                ->groupBy('object_type')
                ->get()->toArray(),
        ];
    }

    public function executeBrowse($request)
    {
        $this->isAuthenticated = $this->getContext()->getUser()->isAuthenticated();
        $this->seesDrafts = TreeviewVisibility::seesDrafts();
        $this->explainRankOn = $this->canExplainRank();

        // Get all filter parameters
        $this->typeFilter = $request->getParameter('type');
        $this->parentId = $request->getParameter('parent');
        // Default to top-level only - matches base AtoM /informationobject/browse
        // convention (descendants are reachable via the parent's view page).
        // Users who want every level pass ?topLevel=0 explicitly.
        $this->topLevelOnly = $request->getParameter('topLevel', '1');
        $this->page = max(1, (int) $request->getParameter('page', 1));
        // Read limit from raw GET: QubitLimitResults filter caps $request->limit
        // to app_hits_per_page, but display browse has its own 10-100 range control.
        $this->limit = isset($_GET['limit']) ? (int) $_GET['limit'] : (int) $this->config('app_hits_per_page', 30);
        if ($this->limit < 10) $this->limit = 10;
        if ($this->limit > 100) $this->limit = 100;
        $this->sort = $request->getParameter('sort', 'date');
        $this->sortDir = $request->getParameter('dir', 'desc');
        $this->viewMode = $request->getParameter('view', 'card');
        $this->hasDigital = $request->getParameter('hasDigital');

        // Map standard AtoM parameters to display plugin native names
        if (!$this->hasDigital && $request->getParameter('onlyMedia')) {
            $this->hasDigital = '1';
        }
        if ($request->getParameter('topLod') !== null) {
            $this->topLevelOnly = filter_var($request->getParameter('topLod'), FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
        }
        if (!$this->parentId && $request->getParameter('ancestor')) {
            $this->parentId = $request->getParameter('ancestor');
        }

        // New facet filters
        $this->creatorFilter = $request->getParameter('creator');
        $this->subjectFilter = $request->getParameter('subject');
        $this->placeFilter = $request->getParameter('place');
        $this->genreFilter = $request->getParameter('genre');
        $this->vocabFilters = \AhgDisplay\Services\DynamicFacetService::vocabularyFiltersFrom($request);
        $this->levelFilter = $request->getParameter('level');
        $this->mediaFilter = $request->getParameter('media');
        // Library-only facet filters (only meaningful when the result set
        // includes library_item rows).
        $this->materialTypeFilter = $request->getParameter('materialType');
        $this->conditionGradeFilter = $request->getParameter('conditionGrade');
        $this->acquisitionMethodFilter = $request->getParameter('acquisitionMethod');
        $this->circulationStatusFilter = $request->getParameter('circulationStatus');

        // Museum-only facet filters. Backed by JSON keys inside property rows
        // where name='ccoData' (the CCO template's JSON blob).
        $this->workTypeFilter = $request->getParameter('workType');
        $this->materialsFilter = $request->getParameter('materials');
        $this->creationPlaceFilter = $request->getParameter('creationPlace');
        $this->museumRepositoryFilter = $request->getParameter('museumRepository');
        $this->languageFilter = $request->getParameter('language');
        // Text search filters
        $this->queryFilter = $request->getParameter("query");
        $this->semanticEnabled = $request->getParameter("semantic") == "1";

        // Fuzzy search correction
        $this->didYouMean = null;
        $this->correctedQuery = null;
        $this->originalQuery = $this->queryFilter;
        $this->esAssistedSearch = false;

        $noCorrect = $request->getParameter('noCorrect');
        // A query written with search operators (AND, OR, NOT, quotes, wildcards, field:) is run as written (#291).
        $this->syntaxMode = $this->queryFilter && $this->looksLikeQuerySyntax((string) $this->queryFilter);
        // An identifier is matched as typed, never "corrected" into a word.
        if ($this->queryFilter && !$noCorrect && !$this->syntaxMode && !$this->looksLikeIdentifier($this->queryFilter)) {
            try {
                $fuzzyService = new \AhgDisplay\Services\FuzzySearchService();
                $correction = $fuzzyService->correctQuery($this->queryFilter);
                if ($correction['corrected'] !== null) {
                    if ($correction['confidence'] >= 0.9) {
                        // High confidence: auto-correct
                        $this->correctedQuery = $correction['corrected'];
                        $this->queryFilter = $correction['corrected'];
                    } else {
                        // Lower confidence: suggest only
                        $this->didYouMean = $correction['corrected'];
                    }
                }
            } catch (\Exception $e) {
                error_log('FuzzySearch: ' . $e->getMessage());
            }
        }

        // Expand query with synonyms if semantic search is enabled
        // Store as array for OR-based search
        if ($this->queryFilter && $this->semanticEnabled) {
            $this->queryFilterTerms = $this->expandQueryWithSynonyms($this->queryFilter);
        } else {
            $this->queryFilterTerms = null;
        }

        $this->titleFilter = $request->getParameter("title");
        $this->identifierFilter = $request->getParameter("identifier");
        $this->referenceCodeFilter = $request->getParameter("referenceCode");
        $this->scopeAndContentFilter = $request->getParameter("scopeAndContent");
        $this->extentAndMediumFilter = $request->getParameter("extentAndMedium");
        $this->archivalHistoryFilter = $request->getParameter("archivalHistory");
        $this->acquisitionFilter = $request->getParameter("acquisition");
        $this->creatorSearchFilter = $request->getParameter("creatorSearch");
        $this->subjectSearchFilter = $request->getParameter("subjectSearch");
        $this->placeSearchFilter = $request->getParameter("placeSearch");
        $this->genreSearchFilter = $request->getParameter("genreSearch");
        // Artwork fields (gallery galleryData / museum ccoData): free-text like creatorSearch.
        $this->mediumSearchFilter = $request->getParameter("mediumSearch");
        $this->workTypeSearchFilter = $request->getParameter("workTypeSearch");

        // Custom-field ("Additional Fields") search: read any cf_<field_key> param
        // for a searchable custom field. Prefixed cf_ so keys never collide with the
        // browse's own params. Applied as a whereExists on custom_field_value below.
        $this->customFieldFilters = [];
        if (in_array('ahgCustomFieldsPlugin', sfProjectConfiguration::getActive()->getPlugins())) {
            try {
                $cfDefs = DB::table('custom_field_definition')
                    ->where('is_searchable', 1)->where('is_active', 1)
                    ->where('entity_type', 'informationobject')
                    ->get(['id', 'field_key', 'field_type']);
                foreach ($cfDefs as $def) {
                    $val = $request->getParameter('cf_' . $def->field_key);
                    if (null !== $val && '' !== $val) {
                        $this->customFieldFilters[] = ['def_id' => (int) $def->id, 'type' => $def->field_type, 'value' => $val];
                    }
                }
            } catch (\Throwable $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__); /* custom_field_definition absent - skip */ }
        }
        // Custom fields live on nested find-level records, so a custom-field search
        // must span all levels - override the default top-level-only scope.
        if (!empty($this->customFieldFilters)) {
            $this->topLevelOnly = '0';
        }

        $this->repoFilter = $request->getParameter('repo');
        $this->startDateFilter = $request->getParameter('startDate');
        $this->endDateFilter = $request->getParameter('endDate');
        $this->rangeTypeFilter = $request->getParameter('rangeType', 'inclusive');

        // Every search parameter on this request, in one place, so page and facet
        // links keep all of them (advanced-search fields, date range, cf_*, ...),
        // not only the ones the template happens to list. Aliases are folded into
        // their native names so a facet "remove" link can actually remove them.
        $searchParams = array_filter(
            self::cleanBrowseParams((array) $request->getGetParameters()),
            static fn ($v, $k) => !in_array($k, ['module', 'action', 'page', 'ancestor', 'onlyMedia', 'topLod', 'vf'], true)
                && 0 !== strpos((string) $k, 'sf_') && null !== $v && '' !== $v && [] !== $v,
            ARRAY_FILTER_USE_BOTH
        );
        if ($this->parentId) {
            $searchParams['parent'] = $this->parentId;
        }
        if ($this->hasDigital) {
            $searchParams['hasDigital'] = $this->hasDigital;
        }
        if (null !== $request->getParameter('topLod')) {
            $searchParams['topLevel'] = $this->topLevelOnly;
        }
        $this->searchParams = $searchParams;

        // Load facets: use dynamic counts when filters are active, cached counts otherwise
        $sfx = $this->seesDrafts ? '_all' : '';
        $facetOptions = [
            'isAuthenticated' => $this->seesDrafts, // the facet service reads this as "counts include drafts"
            'hiddenIds' => $this->hiddenIds(),
            'typeFilter' => $this->typeFilter,
            'parentId' => $this->parentId,
            'topLevelOnly' => $this->topLevelOnly,
            'hasDigital' => $this->hasDigital,
            'creatorFilter' => $this->creatorFilter,
            'subjectFilter' => $this->subjectFilter,
            'placeFilter' => $this->placeFilter,
            'genreFilter' => $this->genreFilter,
            'vocabFilters' => $this->vocabFilters,
            'levelFilter' => $this->levelFilter,
            'mediaFilter' => $this->mediaFilter,
            'repoFilter' => $this->repoFilter,
            'queryFilter' => $this->queryFilter,
            'queryFilterTerms' => $this->queryFilterTerms,
            'titleFilter' => $this->titleFilter,
            'identifierFilter' => $this->identifierFilter,
            'referenceCodeFilter' => $this->referenceCodeFilter,
            'scopeAndContentFilter' => $this->scopeAndContentFilter,
            'extentAndMediumFilter' => $this->extentAndMediumFilter,
            'archivalHistoryFilter' => $this->archivalHistoryFilter,
            'acquisitionFilter' => $this->acquisitionFilter,
            'creatorSearchFilter' => $this->creatorSearchFilter,
            'subjectSearchFilter' => $this->subjectSearchFilter,
            'placeSearchFilter' => $this->placeSearchFilter,
            'genreSearchFilter' => $this->genreSearchFilter,
            'mediumSearchFilter' => $this->mediumSearchFilter,
            'workTypeSearchFilter' => $this->workTypeSearchFilter,
            'startDateFilter' => $this->startDateFilter,
            'endDateFilter' => $this->endDateFilter,
            'rangeTypeFilter' => $this->rangeTypeFilter,
            'materialTypeFilter' => $this->materialTypeFilter,
            'conditionGradeFilter' => $this->conditionGradeFilter,
            'acquisitionMethodFilter' => $this->acquisitionMethodFilter,
            'circulationStatusFilter' => $this->circulationStatusFilter,
            'workTypeFilter' => $this->workTypeFilter,
            'materialsFilter' => $this->materialsFilter,
            'creationPlaceFilter' => $this->creationPlaceFilter,
            'museumRepositoryFilter' => $this->museumRepositoryFilter,
            'languageFilter' => $this->languageFilter,
        ];
        $facetService = new \AhgDisplay\Services\DynamicFacetService($facetOptions);

        // Anonymous visitors all see the same records, so their facet counts and
        // total are shared for 10 minutes per filter combination (12 Nov 2026: a
        // scraper's multi-filter browse kept MySQL on every core at RARI).
        $countKey = $this->anonCountKey($facetOptions);
        $cachedCounts = $countKey ? $this->anonCacheGet($countKey) : null;
        if (is_array($cachedCounts)) {
            foreach ($cachedCounts['facets'] as $prop => $value) {
                $this->$prop = $value;
            }
        } else {
            $this->loadFacets($facetService, $sfx);
        }

        // ── Discovery integration ──────────────────────────────────────
        // When a text query is present and ahgDiscoveryPlugin is enabled,
        // route through the 4-strategy Discovery pipeline for relevance-
        // ranked results instead of SQL FULLTEXT/LIKE.
        $this->discoveryMode = false;
        $this->discoveryExpanded = null;
        $this->discoveryMeta = [];
        $this->esIds = null;

        // Records whose identifier or gallery/museum object number is exactly
        // the query come first, then records whose title holds every word of
        // it, whatever Discovery ranks. Visibility is applied below, on the
        // same paths as every other hit.
        $this->exactIds = $this->queryFilter ? array_values(array_unique(array_merge(
            $this->exactIdentifierIds((string) $this->originalQuery),
            $this->titleMatchIds((string) $this->originalQuery)
        ))) : [];

        // Advanced-search field filters (artist, medium, work type, title, dates ...)
        // are applied by the classic query only, so a keyword search that also
        // carries any of them must not take the Discovery path, which would drop them.
        $hasFieldFilters = !empty($this->customFieldFilters) || array_filter([
            $this->titleFilter ?? null, $this->identifierFilter, $this->referenceCodeFilter, $this->scopeAndContentFilter,
            $this->extentAndMediumFilter, $this->archivalHistoryFilter, $this->acquisitionFilter,
            $this->creatorSearchFilter, $this->subjectSearchFilter, $this->placeSearchFilter, $this->genreSearchFilter,
            $this->mediumSearchFilter, $this->workTypeSearchFilter, $this->startDateFilter, $this->endDateFilter,
        ], static fn ($v) => null !== $v && '' !== trim((string) $v));

        $useDiscovery = $this->queryFilter
            && !$hasFieldFilters
            && $request->getParameter('discovery', '1') !== '0'
            && !$this->looksLikeIdentifier($this->queryFilter)
            && !$this->syntaxMode
            && file_exists(\sfConfig::get('sf_plugins_dir') . '/ahgDiscoveryPlugin/lib/Services/QueryExpander.php');

        if ($useDiscovery) {
            try {
                // Exact hits ride on Discovery's results; with none, the classic
                // search runs and orders them first, so they never stand alone.
                $pipelineIds = $this->runDiscoveryPipeline($this->queryFilter);
                $discoveryIds = array_values(array_unique(array_map('intval', array_merge(
                    $this->exactIds,
                    $pipelineIds
                ))));
                if (!empty($pipelineIds)) {
                    $this->discoveryMode = true;

                    // Apply facet filters to narrow the Discovery ID set
                    $filteredIds = $this->withoutHidden($this->applyFacetFiltersToIds($discoveryIds));

                    $this->total = count($filteredIds);
                    $this->totalPages = (int) ceil($this->total / $this->limit);

                    // Paginate the ID list, then pass slice to main query via esIds path
                    $pageIds = array_slice($filteredIds, ($this->page - 1) * $this->limit, $this->limit);
                    $this->esIds = $pageIds;

                    // Recompute facets scoped to full Discovery result set
                    $this->recomputeDiscoveryFacets($this->withoutHidden($discoveryIds));
                }
            } catch (\Exception $e) {
                error_log('Discovery integration error: ' . $e->getMessage());
                // Fall through to classic search
            }
        }

        // Operator queries: Elasticsearch query_string, then the same facet, publication and visibility
        // filters as Discovery results. Falls back to the classic path when the search engine cannot answer.
        $syntaxDone = false;
        if ($this->syntaxMode && !$this->discoveryMode && !$hasFieldFilters) {
            $syntaxIds = $this->tryElasticsearchSyntax((string) $this->queryFilter);
            if (null !== $syntaxIds) {
                $syntaxIds = $this->withoutHidden($this->applyFacetFiltersToIds($syntaxIds));
                // [0] matches nothing; an empty list would make the listing fall back to the text filters.
                $this->esIds = $syntaxIds ?: [0];
                $this->total = count($syntaxIds);
                $this->recomputeDiscoveryFacets($syntaxIds);
                $syntaxDone = true;
            }
        }

        if (!$this->discoveryMode && !$syntaxDone) {
            // Classic path: SQL count + optional ES fuzzy fallback
            $countQuery = DB::table('information_object as io')
                ->leftJoin('display_object_config as doc', 'io.id', '=', 'doc.object_id')
                ->where('io.id', '>', 1);

            $this->applyFilters($countQuery);
            $this->total = isset($cachedCounts['total']) ? (int) $cachedCounts['total'] : $countQuery->count();

            // The fuzzy fallback searches the keyword alone, so it must not replace an
            // empty result that field filters (artist, medium, ...) produced.
            if ($this->total === 0 && $this->queryFilter && !$hasFieldFilters) {
                try {
                    $esIds = $this->withoutHidden($this->tryElasticsearchFuzzy($this->queryFilter));
                    if (!empty($esIds)) {
                        $this->esIds = $esIds;
                        $this->esAssistedSearch = true;
                        $this->total = count($esIds);
                    }
                } catch (\Exception $e) {
                    error_log('FuzzySearch ES fallback: ' . $e->getMessage());
                }
            }
        }

        // An empty top-level list says how many matches sit at lower levels
        $this->lowerLevelCount = 0;
        if (0 === $this->total && '1' === $this->topLevelOnly && !$this->parentId && !$this->discoveryMode) {
            $this->lowerLevelCount = (int) ($cachedCounts['lower'] ?? $this->countAllLevels());
        }

        $this->totalPages = (int) ceil($this->total / $this->limit);
        $countsSource = is_array($cachedCounts) ? 'cached' : 'live';
        if ($countKey && !is_array($cachedCounts) && !$this->discoveryMode && !$this->esIds) {
            $this->anonCacheSet($countKey, ['facets' => $this->facetSnapshot(), 'total' => $this->total, 'lower' => $this->lowerLevelCount], 600);
            $countsSource = 'stored';
        }
        // Diagnostic: live (counted, not cached), stored (counted, now cached), cached.
        $this->getResponse()->setHttpHeader('X-Display-Counts', $countsSource);

        // #321: remember this view and its total for "Cite these results". The
        // count is the one worked out here for this viewer, never sent back by
        // the browser; the Cite button posts only the key.
        $this->citeKey = $this->rememberCiteView($request);

        // The records of this page first, with nothing but what the sort needs; the
        // columns to show are read for those few only. Sorting every match with all its
        // columns took over 60 s on 292,000 records (RARI, 14 Dec 2026).
        $list = DB::table('information_object as io')
            ->leftJoin('information_object_i18n as i18n', function ($j) {
                $j->on('io.id', '=', 'i18n.id')->where('i18n.culture', '=', 'en');
            })
            ->leftJoin('display_object_config as doc', 'io.id', '=', 'doc.object_id')
            ->where('io.id', '>', 1)
            // MySQL stops this query after 60 s, whatever connection runs it: a
            // browse cut off by php-fpm otherwise keeps sorting the whole filtered
            // set for many minutes (RARI, 13 Nov 2026). The hint must follow SELECT
            // directly, so it rides on the column.
            ->select(DB::raw('/*+ MAX_EXECUTION_TIME(60000) */ `io`.`id`'));

        // Build main query
        $query = DB::table('information_object as io')
            ->leftJoin('information_object_i18n as i18n', function ($j) {
                $j->on('io.id', '=', 'i18n.id')->where('i18n.culture', '=', 'en');
            })
            ->leftJoin('term_i18n as level', function ($j) {
                $j->on('io.level_of_description_id', '=', 'level.id')->where('level.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->leftJoin('display_object_config as doc', 'io.id', '=', 'doc.object_id')
            ->leftJoin('slug', 'io.id', '=', 'slug.object_id')
            ->select(
                'io.id', 'io.identifier', 'io.parent_id',
                'i18n.title', 'i18n.scope_and_content',
                'level.name as level_name',
                'doc.object_type', 'slug.slug'
            );

        // Apply all filters to the list
        if ($this->esIds) {
            // ES fallback: override filters with ES-matched IDs
            $list->whereIn('io.id', $this->esIds);
            $this->applyVisibility($list);
        } else {
            $this->applyFilters($list);
        }

        // Handle parent/breadcrumb
        if ($this->parentId) {
            $this->parent = DB::table('information_object as io')
                ->leftJoin('information_object_i18n as i18n', function ($j) {
                    $j->on('io.id', '=', 'i18n.id')->where('i18n.culture', '=', 'en');
                })
                ->leftJoin('slug', 'io.id', '=', 'slug.object_id')
                ->where('io.id', $this->parentId)
                ->select('io.id', 'io.parent_id', 'i18n.title', 'slug.slug')
                ->first();
            $this->breadcrumb = $this->buildBreadcrumb((int) $this->parentId);
        } else {
            $this->parent = null;
            $this->breadcrumb = [];
        }

        $this->digitalObjectCount = $this->anonCacheGet('do_count');
        if (!is_int($this->digitalObjectCount)) {
            $this->digitalObjectCount = DB::table('information_object as io')
                ->join('digital_object as do', function($j) {
                    $j->on('io.id', '=', 'do.object_id')->whereNull('do.parent_id');
                })
                ->where('io.id', '>', 1)
                ->count();
            $this->anonCacheSet('do_count', $this->digitalObjectCount, 600);
        }

        // Sort
        $sortDir = $this->sortDir === 'desc' ? 'desc' : 'asc';
        if (!empty($this->exactIds)) {
            $exactList = implode(',', array_map('intval', $this->exactIds));
            $list->orderByRaw("FIELD(io.id, $exactList) = 0")->orderByRaw("FIELD(io.id, $exactList)");
        }
        if ($this->discoveryMode && ($this->sort === 'relevance' || $this->sort === 'date')) {
            // Discovery mode default: preserve relevance ranking via ORDER BY FIELD
            if (!empty($this->esIds)) {
                $idList = implode(',', array_map('intval', $this->esIds));
                $list->orderByRaw("FIELD(io.id, $idList)");
            }
        } else {
            switch ($this->sort) {
                case 'identifier':
                case 'refcode':
                    $list->orderBy('io.identifier', $sortDir);
                    break;
                case 'date':
                    $list->orderBy('io.id', $sortDir);
                    break;
                case 'startdate':
                    $list->leftJoin('event as evt_sort', 'io.id', '=', 'evt_sort.object_id');
                    $list->orderByRaw("MIN(evt_sort.start_date) $sortDir")->orderBy('io.id'); // same order on every page for equal or missing dates
                    $list->groupBy('io.id');
                    break;
                case 'enddate':
                    $list->leftJoin('event as evt_sort', 'io.id', '=', 'evt_sort.object_id');
                    $list->orderByRaw("MAX(evt_sort.end_date) $sortDir")->orderBy('io.id'); // same order on every page for equal or missing dates
                    $list->groupBy('io.id');
                    break;
                default:
                    $list->orderBy('i18n.title', $sortDir);
            }
        }

        // Paginate - Discovery mode already sliced IDs, so fetch all matched
        try {
            if ($this->discoveryMode && !empty($this->esIds)) {
                $pageIds = $list->limit($this->limit)->pluck('id')->all();
            } else {
                $pageIds = $list
                    ->offset(($this->page - 1) * $this->limit)
                    ->limit($this->limit)
                    ->pluck('id')
                    ->all();
            }
            $this->objects = [] === $pageIds ? [] : $query
                ->whereIn('io.id', $pageIds)
                ->orderByRaw('FIELD(io.id, ' . implode(',', array_map('intval', $pageIds)) . ')')
                ->get()
                ->toArray();
        } catch (\Illuminate\Database\QueryException $e) {
            // 3024: stopped by the 60 s limit above. Show an empty page, not a 500.
            if (3024 !== (int) ($e->errorInfo[1] ?? 0)) {
                throw $e;
            }
            error_log('display.browse_timeout: ' . $request->getUri());
            $this->objects = [];
            $this->browseTimedOut = true;
        }

        // Enrich results
        foreach ($this->objects as &$obj) {
            $obj->child_count = DB::table('information_object')->where('parent_id', $obj->id)->count();
            
            if (!$obj->object_type) {
                $obj->object_type = DisplayTypeDetector::detect($obj->id);
            }
            
            $obj->thumbnail = null;
            
            $digitalObject = DB::table('digital_object')
                ->where('object_id', $obj->id)
                ->whereNull('parent_id')
                ->select('id')
                ->first();
            
            $obj->has_digital = !empty($digitalObject);
            
            if ($digitalObject) {
                $thumb = DB::table('digital_object')
                    ->where('parent_id', $digitalObject->id)
                    ->where('usage_id', 142)
                    ->select('path', 'name')
                    ->first();
                
                if ($thumb && $thumb->path && $thumb->name) {
                    $obj->thumbnail = rtrim($thumb->path, '/') . '/' . $thumb->name;
                } else {
                    $ref = DB::table('digital_object')
                        ->where('parent_id', $digitalObject->id)
                        ->where('usage_id', 141)
                        ->select('path', 'name')
                        ->first();
                    
                    if ($ref && $ref->path && $ref->name) {
                        $obj->thumbnail = rtrim($ref->path, '/') . '/' . $ref->name;
                    }
				}
            }

            // Fallback to library_item cover_url for library items
            // Wrapped in try/catch: library_item table only exists when ahgLibraryPlugin is installed
            if (!$obj->thumbnail) {
                try {
                    $libraryItem = DB::table('library_item')
                        ->where('information_object_id', $obj->id)
                        ->select('cover_url')
                        ->first();
                    if ($libraryItem && $libraryItem->cover_url) {
                        $obj->thumbnail = $libraryItem->cover_url;
                        $obj->has_digital = true;
                    }
                } catch (\Exception $e) {
                    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                    // table does not exist - ahgLibraryPlugin not installed
                }
            }
        }
        
        // Build filter params for template
        $this->filterParams = [
            'type' => $this->typeFilter,
            'parent' => $this->parentId,
            'topLevel' => $this->topLevelOnly,
            'creator' => $this->creatorFilter,
            'subject' => $this->subjectFilter,
            'place' => $this->placeFilter,
            'genre' => $this->genreFilter,
            'vf' => $this->vocabFilters,
            'level' => $this->levelFilter,
            'media' => $this->mediaFilter,
            'repo' => $this->repoFilter,
            'hasDigital' => $this->hasDigital,
            'view' => $this->viewMode,
            'limit' => $this->limit,
            'sort' => $this->sort,
            'dir' => $this->sortDir,
            'materialType' => $this->materialTypeFilter,
            'conditionGrade' => $this->conditionGradeFilter,
            'acquisitionMethod' => $this->acquisitionMethodFilter,
            'circulationStatus' => $this->circulationStatusFilter,
            'workType' => $this->workTypeFilter,
            'materials' => $this->materialsFilter,
            'creationPlace' => $this->creationPlaceFilter,
            'museumRepository' => $this->museumRepositoryFilter,
            'language'  => $this->languageFilter,
        ];
    }

    /**
     * The one visibility rule for browse, print and CSV export. Guests, and
     * signed-in users without "View draft", see published descriptions only; nobody but an administrator sees one that
     * SearchAccessFilterService hides (security classification above their
     * clearance, donor restriction, full embargo, ICIP, ODRL "use"
     * prohibition). Print and CSV export used to apply neither, so a guest
     * could download every draft.
     *
     * Fails closed: if the restricted list cannot be built, nothing is listed.
     */
    protected function applyVisibility($query): void
    {
        if (!TreeviewVisibility::seesDrafts()) {
            $query->whereExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('status')
                    ->whereRaw('status.object_id = io.id')
                    ->where('status.type_id', 158)   // publication status
                    ->where('status.status_id', 160); // published
            });
        }

        $hidden = $this->hiddenIds();
        if (null === $hidden) {
            $query->whereRaw('1 = 0');
        } elseif ([] !== $hidden) {
            $query->whereNotIn('io.id', $hidden);
        }
    }

    /** @param int[] $ids */
    protected function withoutHidden(array $ids): array
    {
        $hidden = $this->hiddenIds();
        if (null === $hidden) {
            return [];
        }

        return [] === $hidden ? $ids : array_values(array_diff($ids, $hidden));
    }

    /** Matches for the current filters at every level; 0 when that takes longer than 2 seconds. */
    protected function countAllLevels(): int
    {
        $this->topLevelOnly = '0';
        try {
            $query = DB::table('information_object as io')
                ->leftJoin('display_object_config as doc', 'io.id', '=', 'doc.object_id')
                ->where('io.id', '>', 1);
            $this->applyFilters($query);

            return (int) $query->selectRaw('/*+ MAX_EXECUTION_TIME(2000) */ COUNT(*) AS n')->value('n');
        } catch (\Illuminate\Database\QueryException $e) {
            if (3024 !== (int) ($e->errorInfo[1] ?? 0)) {
                throw $e;
            }

            return 0;
        } finally {
            $this->topLevelOnly = '1';
        }
    }

    /** Properties holding facet counts, shared through the anonymous cache. */
    private const FACET_PROPS = ['types', 'levels', 'repositories', 'creators', 'subjects', 'places', 'genres', 'mediaTypes', 'languages',
        'materialTypes', 'conditionGrades', 'acquisitionMethods', 'circulationStatuses', 'workTypes', 'materialsList', 'creationPlaces', 'museumRepositories', 'vocabFacets'];

    /** Facet counts: live when filters are active or the user has hidden records, else the pre-computed cache. */
    protected function loadFacets(\AhgDisplay\Services\DynamicFacetService $facetService, string $sfx): void
    {
        // The cached counts include every description at every level, so count live
        // whenever this user has hidden ones or the list shows top-level records only.
        if ($facetService->hasActiveFacetFilters() || [] !== $this->hiddenIds()
            || ('1' === $this->topLevelOnly && !$this->parentId)) {
            // Dynamic disjunctive faceting: each facet excludes its own filter
            $this->types = $facetService->getFacetCounts('glam_type');
            $this->levels = $facetService->getFacetCounts('level');
            $this->repositories = $facetService->getFacetCounts('repository');
            $this->creators = $facetService->getFacetCounts('creator');
            $this->subjects = $facetService->getFacetCounts('subject');
            $this->places = $facetService->getFacetCounts('place');
            $this->genres = $facetService->getFacetCounts('genre');
            $this->mediaTypes = $facetService->getFacetCounts('media_type');
            $this->languages = $facetService->getFacetCounts('language');
        } else {
            // No facet filters active: use pre-computed cached counts (zero overhead)
            $this->types = $this->getCachedFacet('glam_type' . $sfx, 'object_type');
            $this->levels = $this->getCachedFacet('level' . $sfx);
            $this->repositories = $this->getCachedFacet('repository' . $sfx);
            $this->creators = $this->getCachedFacet('creator' . $sfx);
            $this->subjects = $this->getCachedFacet('subject' . $sfx);
            $this->places = $this->getCachedFacet('place' . $sfx);
            $this->genres = $this->getCachedFacet('genre' . $sfx);
            $this->mediaTypes = $this->getCachedFacet('media_type' . $sfx, 'media_type');
        }

        // Library-only facets: always computed live (no cached version).
        // getLibraryColumnCounts swallows the exception when library_item
        // doesn't exist (plugin not installed) so non-library sites are safe.
        $this->materialTypes      = $facetService->getFacetCounts('material_type');
        $this->conditionGrades    = $facetService->getFacetCounts('condition_grade');
        $this->acquisitionMethods = $facetService->getFacetCounts('acquisition_method');
        $this->circulationStatuses = $facetService->getFacetCounts('circulation_status');

        // Museum-only facets: live too. Auto-hide when CCO data isn't authored
        // on the IOs in the result set.
        $this->workTypes         = $facetService->getFacetCounts('work_type');
        $this->materialsList     = $facetService->getFacetCounts('materials');
        $this->creationPlaces    = $facetService->getFacetCounts('creation_place');
        $this->museumRepositories = $facetService->getFacetCounts('museum_repository');

        // Vocabulary facets an administrator chose (#257): live, like the sector facets.
        $this->vocabFacets = [];
        foreach (\AhgDisplay\Services\DynamicFacetService::vocabularyFacets() as $tid => $name) {
            $this->vocabFacets[$tid] = ['name' => $name, 'terms' => $facetService->getFacetCounts('vf' . $tid)];
        }
    }

    /** @return array<string, mixed> the facet properties set on this action */
    protected function facetSnapshot(): array
    {
        $out = [];
        foreach (self::FACET_PROPS as $prop) {
            if (isset($this->$prop)) {
                $out[$prop] = $this->$prop;
            }
        }

        return $out;
    }

    /**
     * Cache key for an anonymous visitor's counts, or null: signed-in users and
     * text searches stay live. Built from the filters that take effect (the facet
     * service options), so parameters the browse ignores do not split the cache.
     */
    protected function anonCountKey(array $facetOptions): ?string
    {
        if ($this->isAuthenticated || $this->queryFilter || !self::apcuOn()) {
            return null;
        }
        unset($facetOptions['hiddenIds']);

        return 'counts:' . md5(json_encode([$facetOptions, $this->customFieldFilters, \AtomExtensions\Helpers\CultureHelper::getCulture()]));
    }

    /**
     * APCu: shared memory with a fixed size that evicts old entries itself, so an
     * endless stream of filter combinations cannot fill a disk. Keys carry the
     * site root, since every site under one php-fpm master shares the memory.
     * No APCu, or any error: null, and the caller counts live as before.
     */
    protected function anonCacheGet(string $key)
    {
        if (!self::apcuOn()) {
            return null;
        }
        $ok = false;
        $value = @apcu_fetch(self::apcuPrefix() . $key, $ok);

        return $ok ? $value : null;
    }

    protected function anonCacheSet(string $key, $value, int $ttl): void
    {
        if (self::apcuOn()) {
            @apcu_store(self::apcuPrefix() . $key, $value, $ttl);
        }
    }

    private static function apcuOn(): bool
    {
        return function_exists('apcu_enabled') && apcu_enabled();
    }

    private static function apcuPrefix(): string
    {
        return 'ahgdisplay:' . md5((string) sfConfig::get('sf_root_dir')) . ':';
    }

    /** @return int[]|null ids hidden from this user, or null when that cannot be determined */
    protected function hiddenIds(): ?array
    {
        if (false !== $this->hiddenIdsCache) {
            return $this->hiddenIdsCache;
        }
        try {
            $userId = $this->getContext()->getUser()->getAttribute('user_id');
            $ids = $userId ? null : $this->anonCacheGet('hidden_anon');
            if (!is_array($ids)) {
                $ids = array_map('intval', \AtomExtensions\Services\Search\SearchAccessFilterService::getInstance()
                    ->getRestrictedObjectIds($userId ? (int) $userId : null));
                if (!$userId) {
                    $this->anonCacheSet('hidden_anon', $ids, 300);
                }
            }
            $this->hiddenIdsCache = $ids;
        } catch (\Throwable $e) {
            error_log('display.visibility_failed: ' . $e->getMessage());
            $this->hiddenIdsCache = null;
        }

        return $this->hiddenIdsCache;
    }

    protected function applyFilters($query)
    {
        $this->applyVisibility($query);

        if ($this->parentId) {
            // Use MPTT lft/rgt range to include the record itself and all descendants
            $ancestor = DB::table('information_object')->where('id', $this->parentId)->select('lft', 'rgt')->first();
            if ($ancestor) {
                $query->where('io.lft', '>=', $ancestor->lft)
                      ->where('io.rgt', '<=', $ancestor->rgt);
            } else {
                $query->where('io.parent_id', $this->parentId);
            }
        } elseif ($this->topLevelOnly === '1') {
            $query->where('io.parent_id', 1);
        }

        if ($this->typeFilter) {
            $query->where('doc.object_type', $this->typeFilter);
        }

        if ($this->hasDigital) {
            $query->whereExists(function($q) {
                $q->select(DB::raw(1))
                  ->from('digital_object')
                  ->whereRaw('digital_object.object_id = io.id')
                  ->whereNull('digital_object.parent_id');
            });
        }

        if ($this->creatorFilter) {
            $query->whereExists(function($q) {
                $q->select(DB::raw(1))
                  ->from('event')
                  ->whereRaw('event.object_id = io.id')
                  ->where('event.actor_id', $this->creatorFilter);
            });
        }

        if ($this->subjectFilter) {
            $query->whereExists(function($q) {
                $q->select(DB::raw(1))
                  ->from('object_term_relation')
                  ->whereRaw('object_term_relation.object_id = io.id')
                  ->where('object_term_relation.term_id', $this->subjectFilter);
            });
        }

        if ($this->placeFilter) {
            $query->whereExists(function($q) {
                $q->select(DB::raw(1))
                  ->from('object_term_relation')
                  ->whereRaw('object_term_relation.object_id = io.id')
                  ->where('object_term_relation.term_id', $this->placeFilter);
            });
        }

        if ($this->genreFilter) {
            $query->whereExists(function($q) {
                $q->select(DB::raw(1))
                  ->from('object_term_relation')
                  ->whereRaw('object_term_relation.object_id = io.id')
                  ->where('object_term_relation.term_id', $this->genreFilter);
            });
        }
        \AhgDisplay\Services\DynamicFacetService::applyVocabularyFilters($query, $this->vocabFilters ?? []);

        if ($this->levelFilter) {
            $query->where('io.level_of_description_id', $this->levelFilter);
        }

        if ($this->mediaFilter) {
            $query->whereExists(function($q) {
                $q->select(DB::raw(1))
                  ->from('digital_object')
                  ->whereRaw('digital_object.object_id = io.id')
                  ->whereNull('digital_object.parent_id')
                  ->whereRaw("digital_object.mime_type LIKE ?", [$this->mediaFilter . '/%']);
            });
        }

        if ($this->repoFilter) {
            $query->where('io.repository_id', $this->repoFilter);
        }

        // Language filter. Matches ISO 639-1 codes stored as a JSON array of
        // objects in information_object_i18n.languages (e.g. [{"code":"en"}]).
        // Uses REGEXP word-boundary matching so "en" does not match "afr".
        if ($this->languageFilter !== null && $this->languageFilter !== '') {
            $code = $this->languageFilter;
            $query->whereExists(function ($sub) use ($code) {
                $sub->select(DB::raw(1))
                    ->from('information_object_i18n as io_lf')
                    ->whereRaw('io_lf.id = io.id')
                    ->where('io_lf.culture', '=', 'en')
                    ->whereNotNull('io_lf.languages')
                    ->where('io_lf.languages', '!=', '')
                    ->whereRaw("io_lf.languages REGEXP ?", ['\"' . preg_quote($code, '/') . '\"']);
            });
        }

        // Library-only filters. Each scopes the result set to IOs whose paired
        // library_item row matches the value (and therefore excludes non-
        // library records entirely when any of these is set).
        $libFilters = [
            'material_type'      => $this->materialTypeFilter,
            'condition_grade'    => $this->conditionGradeFilter,
            'acquisition_method' => $this->acquisitionMethodFilter,
            'circulation_status' => $this->circulationStatusFilter,
        ];
        foreach ($libFilters as $col => $val) {
            if ($val === null || $val === '') continue;
            $query->whereExists(function ($q) use ($col, $val) {
                $q->select(DB::raw(1))
                    ->from('library_item as li_w')
                    ->whereRaw('li_w.information_object_id = io.id')
                    ->where("li_w.{$col}", $val);
            });
        }

        // Museum-only filters. Each scopes the result set to IOs whose paired
        // property row (name='ccoData') has the JSON key set to the value.
        $museumFilters = [
            'work_type'         => $this->workTypeFilter,
            'materials_display' => $this->materialsFilter,
            'creation_place'    => $this->creationPlaceFilter,
            'repository'        => $this->museumRepositoryFilter,
        ];
        foreach ($museumFilters as $jsonKey => $val) {
            if ($val === null || $val === '') continue;
            $query->whereExists(function ($q) use ($jsonKey, $val) {
                $q->select(DB::raw(1))
                    ->from('property as p_mw')
                    ->join('property_i18n as pi_mw', function ($j) {
                        $j->on('pi_mw.id', '=', 'p_mw.id')->where('pi_mw.culture', '=', 'en');
                    })
                    ->whereRaw('p_mw.object_id = io.id')
                    ->where('p_mw.name', '=', 'ccoData')
                    // Guard invalid-JSON ccoData rows: JSON_EXTRACT throws SQLSTATE
                    // 22032 on non-JSON text and 500s the browse. Fall back to '{}'.
                    ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(pi_mw.value), pi_mw.value, '{}'), ?)) = ?", ['$.' . $jsonKey, $val]);
            });
        }

        // Text search filters - use OR logic for semantic search
        if ($this->queryFilter) {
            if ($this->queryFilterTerms) {
                // Semantic search: search for ANY of the expanded terms (OR logic)
                $this->applyTextSearchFilter($query, $this->queryFilterTerms);
            } else {
                // Normal search: single term
                $this->applyTextSearchFilter($query, $this->queryFilter);
            }
        }

        if ($this->titleFilter) {
            $query->whereExists(function($sub) {
                $sub->select(DB::raw(1))
                    ->from("information_object_i18n as ioi")
                    ->whereRaw("ioi.id = io.id")
                    ->where("ioi.title", "like", "%".$this->titleFilter."%");
            });
        }

        if ($this->identifierFilter) {
            $query->where("io.identifier", "like", "%".$this->identifierFilter."%");
        }

        if ($this->scopeAndContentFilter) {
            $query->whereExists(function($sub) {
                $sub->select(DB::raw(1))
                    ->from("information_object_i18n as ioi")
                    ->whereRaw("ioi.id = io.id")
                    ->where("ioi.scope_and_content", "like", "%".$this->scopeAndContentFilter."%");
            });
        }

        \AhgDisplay\Services\DynamicFacetService::applyCreatorSearch($query, (string) $this->creatorSearchFilter);

        if ($this->subjectSearchFilter) {
            $query->whereExists(function($sub) {
                $sub->select(DB::raw(1))
                    ->from("object_term_relation as otr")
                    ->join("term as t", "otr.term_id", "=", "t.id")
                    ->join("term_i18n as ti", function($j) {
                        $j->on("t.id", "=", "ti.id")->where("ti.culture", "=", "en");
                    })
                    ->whereRaw("otr.object_id = io.id")
                    ->where("t.taxonomy_id", 35)
                    ->where("ti.name", "like", "%".$this->subjectSearchFilter."%");
            });
        }

        if ($this->placeSearchFilter) {
            $query->whereExists(function($sub) {
                $sub->select(DB::raw(1))
                    ->from("object_term_relation as otr")
                    ->join("term as t", "otr.term_id", "=", "t.id")
                    ->join("term_i18n as ti", function($j) {
                        $j->on("t.id", "=", "ti.id")->where("ti.culture", "=", "en");
                    })
                    ->whereRaw("otr.object_id = io.id")
                    ->where("t.taxonomy_id", 42)
                    ->where("ti.name", "like", "%".$this->placeSearchFilter."%");
            });
        }

        if ($this->genreSearchFilter) {
            $query->whereExists(function($sub) {
                $sub->select(DB::raw(1))
                    ->from("object_term_relation as otr")
                    ->join("term as t", "otr.term_id", "=", "t.id")
                    ->join("term_i18n as ti", function($j) {
                        $j->on("t.id", "=", "ti.id")->where("ti.culture", "=", "en");
                    })
                    ->whereRaw("otr.object_id = io.id")
                    ->where("t.taxonomy_id", 78)
                    ->where("ti.name", "like", "%".$this->genreSearchFilter."%");
            });
        }

        \AhgDisplay\Services\DynamicFacetService::applyArtworkFieldSearch($query, 'medium', (string) $this->mediumSearchFilter);
        \AhgDisplay\Services\DynamicFacetService::applyArtworkFieldSearch($query, 'workType', (string) $this->workTypeSearchFilter);

        // Custom-field ("Additional Fields") filters - one whereExists per selected field.
        foreach (($this->customFieldFilters ?? []) as $cf) {
            $query->whereExists(function($sub) use ($cf) {
                $sub->select(DB::raw(1))
                    ->from("custom_field_value as cfv")
                    ->whereRaw("cfv.object_id = io.id")
                    ->where("cfv.field_definition_id", $cf['def_id']);
                if ('number' === $cf['type']) {
                    $sub->where("cfv.value_number", $cf['value']);
                } elseif ('dropdown' === $cf['type']) {
                    $sub->where("cfv.value_dropdown", $cf['value']);
                } elseif ('boolean' === $cf['type']) {
                    $sub->where("cfv.value_boolean", (int) (bool) $cf['value']);
                } else {
                    $sub->where("cfv.value_text", "like", "%".$cf['value']."%");
                }
            });
        }

        if ($this->referenceCodeFilter) {
            $query->where("io.identifier", "like", "%".$this->referenceCodeFilter."%");
        }

        if ($this->extentAndMediumFilter) {
            $query->whereExists(function($sub) {
                $sub->select(DB::raw(1))
                    ->from("information_object_i18n as ioi")
                    ->whereRaw("ioi.id = io.id")
                    ->where("ioi.extent_and_medium", "like", "%".$this->extentAndMediumFilter."%");
            });
        }

        if ($this->archivalHistoryFilter) {
            $query->whereExists(function($sub) {
                $sub->select(DB::raw(1))
                    ->from("information_object_i18n as ioi")
                    ->whereRaw("ioi.id = io.id")
                    ->where("ioi.archival_history", "like", "%".$this->archivalHistoryFilter."%");
            });
        }

        if ($this->acquisitionFilter) {
            $query->whereExists(function($sub) {
                $sub->select(DB::raw(1))
                    ->from("information_object_i18n as ioi")
                    ->whereRaw("ioi.id = io.id")
                    ->where("ioi.acquisition", "like", "%".$this->acquisitionFilter."%");
            });
        }

        if ($this->startDateFilter || $this->endDateFilter) {
            $startDate = $this->startDateFilter;
            $endDate = $this->endDateFilter;
            $rangeType = $this->rangeTypeFilter ?? 'inclusive';

            $query->whereExists(function($sub) use ($startDate, $endDate, $rangeType) {
                $sub->select(DB::raw(1))
                    ->from("event as evt_date")
                    ->whereRaw("evt_date.object_id = io.id");

                if ($rangeType === 'exact') {
                    if ($startDate) {
                        $sub->where("evt_date.start_date", ">=", $startDate);
                    }
                    if ($endDate) {
                        $sub->where("evt_date.end_date", "<=", $endDate);
                    }
                } else {
                    // Inclusive/overlapping: event overlaps with search range
                    if ($startDate) {
                        $sub->where(function($q) use ($startDate) {
                            $q->where("evt_date.end_date", ">=", $startDate)
                              ->orWhereNull("evt_date.end_date");
                        });
                    }
                    if ($endDate) {
                        $sub->where(function($q) use ($endDate) {
                            $q->where("evt_date.start_date", "<=", $endDate)
                              ->orWhereNull("evt_date.start_date");
                        });
                    }
                }
            });
        }
    }

    public function executePrint($request)
    {
        // Sign-in only: guests running these was the costly part of the Dec 2026 crawl.
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $this->typeFilter = $request->getParameter('type');
        $this->parentId = $request->getParameter('parent');
        // Same default as executeBrowse - top-level only unless explicit ?topLevel=0
        $this->topLevelOnly = $request->getParameter('topLevel', '1');
        $this->sort = $request->getParameter('sort', 'date');
        $this->sortDir = $request->getParameter('dir', 'desc');

        $query = DB::table('information_object as io')
            ->leftJoin('information_object_i18n as i18n', function ($j) {
                $j->on('io.id', '=', 'i18n.id')->where('i18n.culture', '=', 'en');
            })
            ->leftJoin('term_i18n as level', function ($j) {
                $j->on('io.level_of_description_id', '=', 'level.id')->where('level.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->leftJoin('display_object_config as doc', 'io.id', '=', 'doc.object_id')
            ->leftJoin('slug', 'io.id', '=', 'slug.object_id')
            ->where('io.id', '>', 1)
            ->select('io.id', 'io.identifier', 'i18n.title', 'i18n.scope_and_content', 'level.name as level_name', 'doc.object_type', 'slug.slug');
        $this->applyVisibility($query);

        if ($this->parentId) {
            $query->where('io.parent_id', $this->parentId);
            $this->parent = DB::table('information_object as io')
                ->leftJoin('information_object_i18n as i18n', function ($j) {
                    $j->on('io.id', '=', 'i18n.id')->where('i18n.culture', '=', 'en');
                })
                ->where('io.id', $this->parentId)
                ->select('io.id', 'i18n.title')
                ->first();
        } elseif ($this->topLevelOnly === '1') {
            $query->where('io.parent_id', 1);
            $this->parent = null;
        } else {
            $this->parent = null;
        }

        if ($this->typeFilter) {
            $query->where('doc.object_type', $this->typeFilter);
        }

        // Handle sorting
        $sortDir = $this->sortDir === 'desc' ? 'desc' : 'asc';
        switch ($this->sort) {
            case 'identifier':
            case 'refcode':
                $query->orderBy('io.identifier', $sortDir);
                break;
            case 'date':
                // Sort by object id as proxy for creation order
                $query->orderBy('io.id', $sortDir);
                break;
            case 'startdate':
                $query->leftJoin('event as evt_sort', 'io.id', '=', 'evt_sort.object_id');
                $query->orderByRaw("MIN(evt_sort.start_date) $sortDir");
                $query->groupBy('io.id', 'io.identifier', 'io.parent_id', 'i18n.title', 'i18n.scope_and_content', 'level.name', 'doc.object_type', 'slug.slug');
                break;
            case 'enddate':
                $query->leftJoin('event as evt_sort', 'io.id', '=', 'evt_sort.object_id');
                $query->orderByRaw("MAX(evt_sort.end_date) $sortDir");
                $query->groupBy('io.id', 'io.identifier', 'io.parent_id', 'i18n.title', 'i18n.scope_and_content', 'level.name', 'doc.object_type', 'slug.slug');
                break;
            default:
                $query->orderBy('i18n.title', $sortDir);
        }

        $this->objects = $query->limit(500)->get()->toArray();
        $this->total = count($this->objects);

        $this->setLayout(false);
    }

    public function executeExportCsv($request)
    {
        // Sign-in only: guests running these was the costly part of the Dec 2026 crawl.
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $typeFilter = $request->getParameter('type');
        $parentId = $request->getParameter('parent');
        // Same default as executeBrowse - top-level only unless explicit ?topLevel=0
        $topLevelOnly = $request->getParameter('topLevel', '1');
        $sort = $request->getParameter('sort', 'date');
        $sortDir = $request->getParameter('dir', 'desc');

        $query = DB::table('information_object as io')
            ->leftJoin('information_object_i18n as i18n', function ($j) {
                $j->on('io.id', '=', 'i18n.id')->where('i18n.culture', '=', 'en');
            })
            ->leftJoin('term_i18n as level', function ($j) {
                $j->on('io.level_of_description_id', '=', 'level.id')->where('level.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->leftJoin('display_object_config as doc', 'io.id', '=', 'doc.object_id')
            ->leftJoin('repository as r', 'io.repository_id', '=', 'r.id')
            ->leftJoin('actor_i18n as repo_name', function($j) {
                $j->on('r.id', '=', 'repo_name.id')->where('repo_name.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->where('io.id', '>', 1)
            ->select(
                'io.id', 
                'io.identifier', 
                'i18n.title', 
                'i18n.scope_and_content',
                'i18n.extent_and_medium',
                'level.name as level_name', 
                'doc.object_type',
                'repo_name.authorized_form_of_name as repository'
            );
        $this->applyVisibility($query);

        if ($parentId) {
            $query->where('io.parent_id', $parentId);
        } elseif ($topLevelOnly === '1') {
            $query->where('io.parent_id', 1);
        }

        if ($typeFilter) {
            $query->where('doc.object_type', $typeFilter);
        }

        $sortColumn = match($sort) {
            'identifier' => 'io.identifier',
            'refcode' => 'io.identifier',
            'date' => 'io.id',  // Use ID as proxy for date (newer records have higher IDs)
            'startdate' => 'io.id',
            'enddate' => 'io.id',
            default => 'i18n.title'
        };
        $query->orderBy($sortColumn, $sortDir === 'desc' ? 'desc' : 'asc');

        $objects = $query->limit(5000)->get()->toArray();
        $filename = 'glam_export_' . date('Y-m-d_His') . '.csv';

        while (ob_get_level()) { ob_end_clean(); }

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        fputcsv($output, ['ID', 'Identifier', 'Title', 'Level', 'GLAM Type', 'Repository', 'Scope and Content', 'Extent']);
        
        foreach ($objects as $obj) {
            fputcsv($output, [
                $obj->id,
                $obj->identifier,
                $obj->title,
                $obj->level_name,
                $obj->object_type,
                $obj->repository,
                $obj->scope_and_content,
                $obj->extent_and_medium
            ]);
        }
        
        fclose($output);
        exit;
    }

    public function executeChangeType($request)
    {
        // Staff only (audit, Dec 2026): any signed-in user could call this.
        if (!$this->getUser()->hasCredential(['administrator', 'editor'], false)) {
            $this->forward('admin', 'secure');
        }
        if (!$this->getUser()->isAuthenticated()) {
            $this->getResponse()->setStatusCode(403);
            return sfView::NONE;
        }

        // POST only (function test, 16 Dec 2026): with recursive set, a GET link
        // could re-type a record and everything below it. No page calls this by GET.
        if (!$request->isMethod('post')) {
            $this->getResponse()->setStatusCode(405);
            return sfView::NONE;
        }

        $objectId = (int) $request->getParameter('id');
        $newType = $request->getParameter('type');
        $recursive = $request->getParameter('recursive');

        $validTypes = ['archive', 'museum', 'gallery', 'library', 'dam', 'universal'];
        if (!in_array($newType, $validTypes)) {
            $this->getUser()->setFlash('error', 'Invalid type');
            $this->redirect($request->getReferer() ?: 'display/browse');
        }

        DB::table('display_object_config')->updateOrInsert(
            ['object_id' => $objectId],
            ['object_type' => $newType, 'updated_at' => date('Y-m-d H:i:s')]
        );

        $count = 1;
        if ($recursive) {
            $count += $this->applyTypeRecursive($objectId, $newType);
        }

        $this->getUser()->setFlash('success', "Type changed to '$newType' for $count object(s)");
        $this->redirect($request->getReferer() ?: 'display/browse');
    }

    protected function applyTypeRecursive(int $parentId, string $type): int
    {
        $children = DB::table('information_object')->where('parent_id', $parentId)->pluck('id')->toArray();
        $count = 0;
        foreach ($children as $childId) {
            DB::table('display_object_config')->updateOrInsert(
                ['object_id' => $childId],
                ['object_type' => $type, 'updated_at' => date('Y-m-d H:i:s')]
            );
            $count++;
            $count += $this->applyTypeRecursive($childId, $type);
        }
        return $count;
    }

    protected function buildBreadcrumb(int $objectId): array
    {
        $breadcrumb = [];
        $currentId = $objectId;
        $maxDepth = 20;

        while ($currentId > 1 && $maxDepth-- > 0) {
            $item = DB::table('information_object as io')
                ->leftJoin('information_object_i18n as i18n', function ($j) {
                    $j->on('io.id', '=', 'i18n.id')->where('i18n.culture', '=', 'en');
                })
                ->leftJoin('slug', 'io.id', '=', 'slug.object_id')
                ->where('io.id', $currentId)
                ->select('io.id', 'io.parent_id', 'i18n.title', 'slug.slug')
                ->first();
            if (!$item) break;
            array_unshift($breadcrumb, $item);
            $currentId = $item->parent_id;
        }
        return $breadcrumb;
    }

    public function executeSetType($request)
    {
        // Staff only (audit, Dec 2026): any signed-in user could call this.
        if (!$this->getUser()->hasCredential(['administrator', 'editor'], false)) {
            $this->forward('admin', 'secure');
        }
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $objectId = (int) $request->getParameter('object_id');
        $type = $request->getParameter('type');
        $recursive = $request->getParameter('recursive');
        $this->service->setObjectType($objectId, $type);
        if ($recursive) {
            $count = $this->service->setObjectTypeRecursive($objectId, $type);
            $this->getUser()->setFlash('success', 'Set type for ' . ($count + 1) . ' objects');
        } else {
            $this->getUser()->setFlash('success', 'Object type set');
        }
        $this->redirect($request->getReferer() ?: 'display/index');
    }

    public function executeAssignProfile($request)
    {
        // Staff only (audit, Dec 2026): any signed-in user could call this.
        if (!$this->getUser()->hasCredential(['administrator', 'editor'], false)) {
            $this->forward('admin', 'secure');
        }
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $objectId = (int) $request->getParameter('object_id');
        $profileId = (int) $request->getParameter('profile_id');
        $context = $request->getParameter('context') ?: 'default';
        $primary = $request->getParameter('primary') ? true : false;
        $this->service->assignProfile($objectId, $profileId, $context, $primary);
        $this->getUser()->setFlash('success', 'Profile assigned');
        $this->redirect($request->getReferer() ?: 'display/index');
    }

    public function executeProfiles($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $this->profiles = DB::table('display_profile as dp')
            ->leftJoin('display_profile_i18n as dpi', function($j) {
                $j->on('dp.id', '=', 'dpi.id')->where('dpi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->select('dp.*', 'dpi.name', 'dpi.description')
            ->orderBy('dp.domain')->orderBy('dp.sort_order')
            ->get()->toArray();
    }

    public function executeLevels($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $domain = $request->getParameter('domain');
        $this->levels = $domain ? $this->service->getLevels($domain) : $this->service->getLevels();
        $this->currentDomain = $domain;
        $this->domains = ['archive', 'museum', 'gallery', 'library', 'dam', 'universal'];
    }

    public function executeBulkSetType($request)
    {
        // Staff only (audit, Dec 2026): any signed-in user could call this.
        if (!$this->getUser()->hasCredential(['administrator', 'editor'], false)) {
            $this->forward('admin', 'secure');
        }
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        if ($request->isMethod('post')) {
            $parentId = (int) $request->getParameter('parent_id');
            $type = $request->getParameter('type');
            $this->service->setObjectType($parentId, $type);
            $count = $this->service->setObjectTypeRecursive($parentId, $type);
            $this->getUser()->setFlash('success', 'Updated ' . ($count + 1) . ' objects to type: ' . $type);
            $this->redirect('display/index');
        }
        $this->collections = DB::table('information_object as io')
            ->leftJoin('information_object_i18n as i18n', function($j) {
                $j->on('io.id', '=', 'i18n.id')->where('i18n.culture', '=', 'en');
            })
            ->where('io.parent_id', 1)
            ->select('io.id', 'io.identifier', 'i18n.title')
            ->orderBy('i18n.title')
            ->get()->toArray();
        $this->collectionTypes = $this->service->getCollectionTypes();
    }

    public function executeFields($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $this->fields = DB::table('display_field as df')
            ->leftJoin('display_field_i18n as dfi', function($j) {
                $j->on('df.id', '=', 'dfi.id')->where('dfi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->select('df.*', 'dfi.name', 'dfi.help_text')
            ->orderBy('df.field_group')->orderBy('df.sort_order')
            ->get()->toArray();
        $this->fieldGroups = ['identity', 'description', 'context', 'access', 'technical', 'admin'];
    }

    /**
     * Expand query with synonyms from thesaurus
     *
     * @param string $query Original search query
     * @return array Array of all terms to search (original + synonyms)
     */
    protected function expandQueryWithSynonyms(string $query): array
    {
        try {
            require_once $this->config('sf_plugins_dir') . '/ahgSemanticSearchPlugin/lib/Services/ThesaurusService.php';
            $thesaurus = new \AtomFramework\Services\SemanticSearch\ThesaurusService();

            $expansions = $thesaurus->expandQuery($query);

            // Start with original query terms
            $allTerms = preg_split('/\s+/', $query, -1, PREG_SPLIT_NO_EMPTY);

            // Add all synonyms
            foreach ($expansions as $term => $synonyms) {
                foreach ($synonyms as $synonym) {
                    $allTerms[] = $synonym;
                }
            }

            // Return unique terms
            return array_unique($allTerms);
        } catch (\Exception $e) {
            // If thesaurus fails, return original terms
            return preg_split('/\s+/', $query, -1, PREG_SPLIT_NO_EMPTY);
        }
    }

    /**
     * Return true when the query looks like an exact identifier - ISBN-10/13,
     * ISSN, plain numeric call-number - rather than free-text. Used to bypass
     * the Discovery semantic pipeline for queries it can't reason about so
     * the SQL applySectorSearchClauses path matches library_item directly.
     */
    /**
     * Does the query use search operators: AND / OR / NOT, a quoted phrase, a wildcard or regular expression,
     * fuzzy or proximity (~), boosting (^), or a field name (title:boat)? (#291)
     */
    protected function looksLikeQuerySyntax(string $query): bool
    {
        return (bool) preg_match('#(^|\s)(AND|OR|NOT)(\s|$)|"[^"]+"|[\pL\pN]\*|\*[\pL\pN]|\?[\pL\pN]|^/.+/$|(^|\s)/[^/\s][^/]*/(\s|$)|[\pL\pN"]~\d*|[\pL\pN"]\^\d|(^|\s)[a-zA-Z][\w.]*:[^\s/]#u', $query);
    }

    /** Field names a person may type, mapped to the index fields. */
    protected const SYNTAX_FIELDS = [
        'title' => 'i18n.en.title', 'alternatetitle' => 'i18n.en.alternateTitle', 'scope' => 'i18n.en.scopeAndContent',
        'scopeandcontent' => 'i18n.en.scopeAndContent', 'extent' => 'i18n.en.extentAndMedium',
        'archivalhistory' => 'i18n.en.archivalHistory', 'identifier' => 'identifier', 'referencecode' => 'referenceCode',
        'creator' => 'creators.i18n.en.authorizedFormOfName', 'name' => 'names.i18n.en.authorizedFormOfName',
        'subject' => 'subjects.i18n.en.name', 'place' => 'places.i18n.en.name', 'genre' => 'genres.i18n.en.name',
    ];

    /**
     * Run an operator query as Elasticsearch query_string. Returns matching ids (best first), or null when the
     * search engine cannot answer, so the caller falls back to the classic search.
     */
    protected function tryElasticsearchSyntax(string $query): ?array
    {
        $indexName = $this->descriptionIndexName();
        if (null === $indexName) {
            return null;
        }
        $queryString = $this->syntaxQueryClause($query);
        $body = [
            // ponytail: the first 1000 hits; an operator search wider than that is narrowed with facets.
            'size' => 1000,
            '_source' => false,
            'query' => $this->seesDrafts ? $queryString
                : ['bool' => ['must' => [$queryString], 'filter' => [['term' => ['publicationStatusId' => 160]]]]],
        ];
        $ch = curl_init(\AtomFramework\Services\Search\SearchConnection::url('/'.$indexName.'/_search'));
        curl_setopt_array($ch, \AtomFramework\Services\Search\SearchConnection::curlOptions());
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($body), CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        ]);
        $response = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (false === $response) {
            return null;
        }
        $data = json_decode($response, true);
        if (200 !== $code) {
            // A malformed operator query (unbalanced quote or bracket) matches nothing rather than everything.
            return 400 === $code ? [] : null;
        }

        return array_map(static fn ($h) => (int) $h['_id'], $data['hits']['hits'] ?? []);
    }

    /**
     * Explainable ranking (#292): editors and administrators, or everyone when
     * the "search_explain_public" setting is on (Admin > GLAM browse settings).
     */
    protected function canExplainRank(): bool
    {
        $user = $this->getContext()->getUser();
        if ($user->isAuthenticated() && $user->hasCredential(['administrator', 'editor'], false)) {
            return true;
        }

        return \AtomExtensions\Services\AhgSettingsService::getBool('search_explain_public', false);
    }

    /**
     * GET /glam/explainRank?id=&query=&sort= - why one result sits where it does (#292).
     *
     * Runs only when someone opens the panel for one result, never with the search.
     * The record must pass the same visibility checks as the result list (publication
     * status, and the security, embargo, donor, ICIP and ODRL restrictions), and the
     * search engine is asked about that one record only, with the same publication filter.
     */
    public function executeExplainRank($request)
    {
        require_once $this->config('sf_plugins_dir').'/ahgDisplayPlugin/lib/Elasticsearch/RankExplanation.php';
        $this->getResponse()->setContentType('application/json');
        $i18n = $this->getContext()->getI18N();
        $reply = function (int $status, array $body) {
            $this->getResponse()->setStatusCode($status);

            return $this->renderText(json_encode($body));
        };

        if (!$this->canExplainRank()) {
            return $reply(403, ['error' => $i18n->__('Only editors and administrators can see why a result ranks where it does.')]);
        }
        $id = (int) $request->getParameter('id');
        $query = trim((string) $request->getParameter('query', ''));
        if ($id <= 1 || '' === $query || mb_strlen($query) > 500) {
            return $reply(400, ['error' => $i18n->__('Give a record and the search text.')]);
        }

        $this->seesDrafts = TreeviewVisibility::seesDrafts();
        $visible = DB::table('information_object as io')->where('io.id', $id);
        $this->applyVisibility($visible);
        if (!$visible->exists()) {
            return $reply(404, ['error' => $i18n->__('That record is not available.')]);
        }

        $sections = [];
        $sort = (string) $request->getParameter('sort', 'date');
        $syntax = $this->looksLikeQuerySyntax($query);
        $discovery = !$syntax && !$this->looksLikeIdentifier($query)
            && file_exists(\sfConfig::get('sf_plugins_dir').'/ahgDiscoveryPlugin/lib/Services/QueryExpander.php');

        // 1. Placed first, whatever the ranking says
        $pinned = [];
        if (in_array($id, $this->exactIdentifierIds($query), true)) {
            $pinned[] = $i18n->__('Its identifier or object number is exactly the search text, so it is placed first.');
        } elseif (in_array($id, $this->titleMatchIds($query), true)) {
            $pinned[] = $i18n->__('Its title holds every word of the search, so it is placed ahead of other matches.');
        }
        if ($pinned) {
            $sections[] = ['heading' => $i18n->__('Placed at the top'), 'items' => $pinned];
        }

        // 2. How the list is ordered
        $sortNames = ['identifier' => 'reference code', 'refcode' => 'reference code', 'startdate' => 'start date', 'enddate' => 'end date', 'date' => 'date added', 'relevance' => 'relevance'];
        $order = [];
        if ($syntax) {
            $order[] = $i18n->__('Your search uses search operators, so the search engine ran it as written.');
        }
        if ($discovery && in_array($sort, ['relevance', 'date'], true)) {
            $order[] = $i18n->__('The list is in relevance order: a keyword search, a search of names, places and subjects, and related records are combined into one score.');
        } else {
            $order[] = $i18n->__('The list is in %1% order, not by relevance. The search decides which records are listed; the sort decides where.', ['%1%' => $i18n->__($sortNames[$sort] ?? 'title')]);
        }
        $sections[] = ['heading' => $i18n->__('How the list is ordered'), 'items' => $order];

        // 3. Discovery's own reasons for this record (the same pipeline the search ran)
        if ($discovery && in_array($sort, ['relevance', 'date'], true)) {
            $items = [];
            try {
                $found = $this->withoutHidden($this->runDiscoveryPipeline($query));
                $meta = $this->discoveryMeta[$id] ?? null;
                if (null !== $meta && in_array($id, $found, true)) {
                    $items[] = $i18n->__('Relevance score %1% out of 100, compared with the best result.', ['%1%' => (int) round(($meta['score'] ?? 0) * 100)]);
                    $plain = ['keyword' => 'the keyword search', 'semantic' => 'meaning (semantic) search', 'sibling' => 'it sits beside a strong match', 'child' => 'it sits below a strong match'];
                    foreach ((array) ($meta['match_reasons'] ?? []) as $reason) {
                        $text = $reason;
                        foreach ($plain as $k => $v) {
                            if (false !== stripos($reason, $k)) {
                                $text = $v;
                                break;
                            }
                        }
                        if (0 === stripos($reason, 'entity')) {
                            $text = trim(str_ireplace('entity:', '', $reason));
                            $text = $i18n->__('a name, place or subject match: %1%', ['%1%' => $text]);
                        }
                        $items[] = $i18n->__('Found by %1%.', ['%1%' => $text]);
                    }
                    $multi = count((array) ($meta['match_reasons'] ?? []));
                    if ($multi > 1) {
                        $items[] = $i18n->__('Found in more than one way, which raises its score.');
                    }
                } else {
                    $items[] = $i18n->__('The relevance search did not find this record itself; it is listed because the title or text search found it.');
                }
            } catch (\Throwable $e) {
                error_log('display.explain_rank_discovery: '.$e->getMessage());
                $items[] = $i18n->__('The relevance details could not be worked out just now.');
            }
            $sections[] = ['heading' => $i18n->__('Relevance'), 'items' => $items];
        }

        // 4. Which fields matched, and the weight each field carries
        $clause = $syntax ? $this->syntaxQueryClause($query)
            : ['multi_match' => ['query' => $query, 'fields' => self::KEYWORD_FIELDS, 'type' => 'best_fields', 'fuzziness' => 'AUTO']];
        $filter = [['ids' => ['values' => [(string) $id]]]];
        if (!$this->seesDrafts) {
            $filter[] = ['term' => ['publicationStatusId' => 160]];
        }
        $body = ['size' => 1, '_source' => false, 'explain' => true, 'query' => ['bool' => ['must' => [$clause], 'filter' => $filter]]];
        $hit = null;
        $indexName = $this->descriptionIndexName();
        if (null !== $indexName) {
            $ch = curl_init(\AtomFramework\Services\Search\SearchConnection::url('/'.$indexName.'/_search'));
            curl_setopt_array($ch, \AtomFramework\Services\Search\SearchConnection::curlOptions());
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($body), CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            ]);
            $response = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            $data = false !== $response && 200 === $code ? json_decode($response, true) : null;
            $hit = is_array($data) ? ($data['hits']['hits'][0] ?? false) : null;
        }
        $items = [];
        if (null === $hit) {
            $items[] = $i18n->__('The search engine could not be asked just now.');
        } elseif (false === $hit || empty($hit['_explanation'])) {
            $items[] = $i18n->__('No indexed field matches the search words, so the search engine gives it no score. It is listed because the title or text search in the database found it.');
        } else {
            $sum = RankExplanation::summarise($hit['_explanation'], RankExplanation::weights(self::KEYWORD_FIELDS));
            foreach ($sum['fields'] as $f) {
                $items[] = $i18n->__('%1% matched %2% - field weight %3%, %4% points.', [
                    '%1%' => $i18n->__($f['label']),
                    '%2%' => '"'.implode('", "', $f['words']).'"',
                    '%3%' => rtrim(rtrim(number_format($f['weight'], 1), '0'), '.'),
                    '%4%' => number_format($f['points'], 2),
                ]);
            }
            if ($discovery) {
                $items[] = $i18n->__('These are the field weights of the search engine keyword query. The relevance search above keeps its own field weights (Discovery settings), so its keyword part can weigh fields differently.');
            }
            $items[] = $syntax
                ? $i18n->__('Search engine score %1%: the points of every matching word added up.', ['%1%' => number_format($sum['total'], 2)])
                : $i18n->__('Search engine score %1%: the best-matching field sets the score; words spelt slightly differently count as matches.', ['%1%' => number_format($sum['total'], 2)]);
        }
        $sections[] = ['heading' => $i18n->__('Fields that matched'), 'items' => $items];

        return $reply(200, ['sections' => $sections]);
    }

    /** The description index: app_opensearch_index_name, else {database}_qubitinformationobject; null when unknown. */
    protected function descriptionIndexName(): ?string
    {
        $indexName = $this->config('app_opensearch_index_name', '');
        if (empty($indexName)) {
            try {
                $indexName = DB::connection()->getDatabaseName().'_qubitinformationobject';
            } catch (\Exception $e) {
                return null;
            }
        }

        return $indexName;
    }

    /** Fields and weights of the operator search; the ranking explanation (#292) uses the same list. */
    protected const KEYWORD_FIELDS = [
        'i18n.en.title^3', 'i18n.en.alternateTitle^2', 'i18n.en.scopeAndContent', 'identifier^5',
        'referenceCode^5', 'creators.i18n.en.authorizedFormOfName^2', 'names.i18n.en.authorizedFormOfName',
        'subjects.i18n.en.name', 'places.i18n.en.name', 'genres.i18n.en.name',
    ];

    /** The Elasticsearch query_string clause for an operator query. */
    protected function syntaxQueryClause(string $query): array
    {
        // title:boat -> i18n.en.title:boat, outside quoted phrases only.
        $parts = preg_split('~("[^"]*")~', $query, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $i => $part) {
            if (0 === $i % 2) {
                $parts[$i] = preg_replace_callback('~(^|[\s(])([a-zA-Z]+):~', function ($m) {
                    $f = self::SYNTAX_FIELDS[strtolower($m[2])] ?? null;

                    return $m[1].($f ?? $m[2]).':';
                }, $part);
            }
        }
        return [
            'query_string' => [
                'query' => implode('', $parts),
                'default_operator' => 'AND',
                'fields' => self::KEYWORD_FIELDS,
                'lenient' => true,
                'allow_leading_wildcard' => false,
                // Caps what one regular expression or wildcard may cost the search engine.
                'max_determinized_states' => 10000,
            ],
        ];
    }

    protected function looksLikeIdentifier(string $query): bool
    {
        // Reference code / object number: one token holding letters and digits
        // joined by - / . or _ (FINAL4-DM-001, ABC/12/3, MS.42_a).
        $query = trim($query);
        if (preg_match('~^[\pL\pN]+(?:[-/._][\pL\pN]+)+$~u', $query)
            && preg_match('~\pL~u', $query) && preg_match('~\pN~u', $query)) {
            return true;
        }
        $stripped = preg_replace('/[\s\-]/', '', $query);
        if ($stripped === '' || $stripped === null) {
            return false;
        }
        // ISBN-10 / ISBN-13: 10 or 13 chars, last may be X.
        if (preg_match('/^[0-9]{9}[0-9X]$|^[0-9]{12}[0-9X]$/i', $stripped)) {
            return true;
        }
        // ISSN: 8 chars, last may be X.
        if (preg_match('/^[0-9]{7}[0-9X]$/i', $stripped)) {
            return true;
        }
        // Pure numeric query at least 6 digits long (OCLC, LCCN, long call
        // numbers). Short numerics like "1980" still go through Discovery.
        if (preg_match('/^[0-9]{6,}$/', $stripped)) {
            return true;
        }
        return false;
    }

    /**
     * IDs of records whose identifier, or gallery/museum object number, equals
     * the query exactly (case-insensitive, as the column collation compares).
     *
     * @return int[]
     */
    protected function exactIdentifierIds(string $query): array
    {
        $query = trim($query);
        if ('' === $query || mb_strlen($query) > 255) {
            return [];
        }

        $ids = DB::table('information_object')->where('identifier', $query)->where('id', '>', 1)->pluck('id')->all();

        // object_number lives inside the galleryData / ccoData JSON blob.
        $esc = fn (string $v) => str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $v);
        $patterns = array_unique([
            '%"object_number":'.$esc(json_encode($query)).'%',
            '%"object_number":'.$esc(json_encode($query, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)).'%',
        ]);
        $ids = array_merge($ids, DB::table('property as p')
            ->join('property_i18n as pi', 'pi.id', '=', 'p.id')
            ->whereIn('p.name', ['galleryData', 'ccoData'])
            ->where(function ($w) use ($patterns) {
                foreach ($patterns as $pat) {
                    $w->orWhere('pi.value', 'like', $pat);
                }
            })
            ->pluck('p.object_id')->all());

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * IDs of records whose title, in the current culture or else the source
     * culture, holds every word of the query as a whole word or word prefix
     * (case-insensitive). Best first: title equals the query, then holds it
     * as a phrase, then holds all its words. At most 50.
     *
     * ponytail: unanchored LIKE on a 200-row candidate cap, the same scan the
     * classic search runs; switch to the title FULLTEXT index if it shows up
     * in the slow log on large catalogues.
     *
     * @return int[]
     */
    protected function titleMatchIds(string $query): array
    {
        preg_match_all('~[\pL\pN]+~u', mb_strtolower(trim($query)), $m);
        $words = array_values(array_unique($m[0]));
        if ([] === $words || count($words) > 8 || mb_strlen($query) > 255) {
            return [];
        }

        $culture = \AtomExtensions\Helpers\CultureHelper::getCulture();
        $esc = fn (string $v) => str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $v);
        $q = DB::table('information_object_i18n as i')
            ->join('information_object as io', 'io.id', '=', 'i.id')
            ->where('io.id', '>', 1)
            ->where(function ($w) use ($culture) {
                $w->where('i.culture', $culture)->orWhereColumn('i.culture', 'io.source_culture');
            })
            ->select('i.id', 'i.culture', 'i.title')
            ->limit(200);
        foreach ($words as $word) {
            $q->where('i.title', 'like', '%'.$esc($word).'%');
        }
        if (!$this->seesDrafts) {
            $q->whereExists(function ($s) {
                $s->select(DB::raw(1))->from('status')
                    ->whereRaw('status.object_id = io.id')
                    ->where('status.type_id', 158)
                    ->where('status.status_id', 160);
            });
        }

        // One title per record: the current culture wins over the source culture.
        $titles = [];
        foreach ($q->get() as $row) {
            if (!isset($titles[$row->id]) || $row->culture === $culture) {
                $titles[$row->id] = (string) $row->title;
            }
        }

        $b = '(?<![\pL\pN])';
        $phrase = '~'.$b.implode('[^\pL\pN]+', array_map(fn ($w) => preg_quote($w, '~'), $m[0])).'(?![\pL\pN])~u';
        $ranked = [];
        foreach ($titles as $id => $title) {
            $lower = mb_strtolower($title);
            foreach ($words as $word) {
                if (!preg_match('~'.$b.preg_quote($word, '~').'~u', $lower)) {
                    continue 2;
                }
            }
            preg_match_all('~[\pL\pN]+~u', $lower, $t);
            $rank = $t[0] === $m[0] ? 0 : (preg_match($phrase, $lower) ? 1 : 2);
            $ranked[] = [$rank, mb_strlen($title), (int) $id];
        }
        sort($ranked);

        return array_slice(array_column($ranked, 2), 0, 50);
    }

    /**
     * Apply text search filter with FULLTEXT (if available) or LIKE fallback.
     * Supports both single-term and semantic (multi-term OR) search.
     *
     * @param \Illuminate\Database\Query\Builder $query
     * @param array|string $searchTerms Search terms (array for semantic, string for normal)
     */
    protected function applyTextSearchFilter($query, $searchTerms): void
    {
        $useFulltext = $this->isFulltextAvailable();
        $sectorTables = $this->getSectorSearchTables();

        if (is_array($searchTerms)) {
            // Semantic search: OR between all terms
            $query->where(function($qb) use ($searchTerms, $useFulltext, $sectorTables) {
                foreach ($searchTerms as $term) {
                    $q = "%" . $term . "%";
                    $qb->orWhere(function($inner) use ($q, $term, $useFulltext, $sectorTables) {
                        if ($useFulltext) {
                            $inner->whereExists(function($sub) use ($term, $q) {
                                $sub->select(DB::raw(1))
                                    ->from("information_object_i18n as ioi")
                                    ->whereRaw("ioi.id = io.id")
                                    ->where(function($w) use ($term, $q) {
                                        $w->whereRaw("MATCH(ioi.title) AGAINST(? IN NATURAL LANGUAGE MODE)", [$term])
                                          ->orWhereRaw("MATCH(ioi.scope_and_content) AGAINST(? IN NATURAL LANGUAGE MODE)", [$term])
                                          ->orWhere("ioi.title", "like", $q)
                                          ->orWhere("ioi.scope_and_content", "like", $q);
                                    });
                            })->orWhere("io.identifier", "like", $q);
                        } else {
                            $inner->whereExists(function($sub) use ($q) {
                                $sub->select(DB::raw(1))
                                    ->from("information_object_i18n as ioi")
                                    ->whereRaw("ioi.id = io.id")
                                    ->where(function($w) use ($q) {
                                        $w->where("ioi.title", "like", $q)
                                          ->orWhere("ioi.scope_and_content", "like", $q);
                                    });
                            })->orWhere("io.identifier", "like", $q);
                        }
                        $this->applySectorSearchClauses($inner, $q, $sectorTables);
                    });
                }
            });
        } else {
            // Normal search: single term
            $q = "%" . $searchTerms . "%";
            if ($useFulltext) {
                $query->where(function($qb) use ($q, $searchTerms, $sectorTables) {
                    $qb->whereExists(function($sub) use ($searchTerms, $q) {
                        $sub->select(DB::raw(1))
                            ->from("information_object_i18n as ioi")
                            ->whereRaw("ioi.id = io.id")
                            ->where(function($w) use ($searchTerms, $q) {
                                $w->whereRaw("MATCH(ioi.title) AGAINST(? IN NATURAL LANGUAGE MODE)", [$searchTerms])
                                  ->orWhereRaw("MATCH(ioi.scope_and_content) AGAINST(? IN NATURAL LANGUAGE MODE)", [$searchTerms])
                                  ->orWhere("ioi.title", "like", $q)
                                  ->orWhere("ioi.scope_and_content", "like", $q);
                            });
                    })->orWhere("io.identifier", "like", $q);
                    $this->applySectorSearchClauses($qb, $q, $sectorTables);
                });
            } else {
                $query->where(function($qb) use ($q, $sectorTables) {
                    $qb->whereExists(function($sub) use ($q) {
                        $sub->select(DB::raw(1))
                            ->from("information_object_i18n as ioi")
                            ->whereRaw("ioi.id = io.id")
                            ->where(function($w) use ($q) {
                                $w->where("ioi.title", "like", $q)
                                  ->orWhere("ioi.scope_and_content", "like", $q);
                            });
                    })->orWhere("io.identifier", "like", $q);
                    $this->applySectorSearchClauses($qb, $q, $sectorTables);
                });
            }
        }
    }

    /**
     * Add sector-specific search clauses (DAM, Museum, Gallery).
     * Only adds clauses for sector tables that exist in the database.
     */
    protected function applySectorSearchClauses($qb, string $likePattern, array $sectorTables): void
    {
        // DAM: search creator, headline, caption, keywords
        if (in_array('dam_iptc_metadata', $sectorTables)) {
            $qb->orWhereExists(function ($sub) use ($likePattern) {
                $sub->select(DB::raw(1))
                    ->from('dam_iptc_metadata as dim')
                    ->whereRaw('dim.object_id = io.id')
                    ->where(function ($w) use ($likePattern) {
                        $w->where('dim.creator', 'like', $likePattern)
                          ->orWhere('dim.headline', 'like', $likePattern)
                          ->orWhere('dim.caption', 'like', $likePattern)
                          ->orWhere('dim.keywords', 'like', $likePattern);
                    });
            });
        }

        // Museum: search creator_identity, materials, techniques, classification, inscription
        if (in_array('museum_metadata', $sectorTables)) {
            $qb->orWhereExists(function ($sub) use ($likePattern) {
                $sub->select(DB::raw(1))
                    ->from('museum_metadata as mm')
                    ->whereRaw('mm.object_id = io.id')
                    ->where(function ($w) use ($likePattern) {
                        $w->where('mm.creator_identity', 'like', $likePattern)
                          ->orWhere('mm.materials', 'like', $likePattern)
                          ->orWhere('mm.techniques', 'like', $likePattern)
                          ->orWhere('mm.classification', 'like', $likePattern)
                          ->orWhere('mm.inscription', 'like', $likePattern);
                    });
            });
        }

        // Museum CCO JSON: object_number, work_type, materials_display,
        // creator_display, creation_place, condition_summary, subject_display,
        // inscription_transcription, etc - all keys inside a single JSON blob
        // stored in property_i18n.value where property.name='ccoData'. A LIKE
        // on the raw JSON catches any of them without parsing.
        $qb->orWhereExists(function ($sub) use ($likePattern) {
            $sub->select(DB::raw(1))
                ->from('property as p_cco')
                ->join('property_i18n as pi_cco', function ($j) {
                    $j->on('pi_cco.id', '=', 'p_cco.id')->where('pi_cco.culture', '=', 'en');
                })
                ->whereRaw('p_cco.object_id = io.id')
                ->whereIn('p_cco.name', ['ccoData', 'galleryData'])
                ->where('pi_cco.value', 'like', $likePattern);
        });

        // Gallery: search artist display_name, medium_specialty, movement_style via event→actor
        if (in_array('gallery_artist', $sectorTables)) {
            $qb->orWhereExists(function ($sub) use ($likePattern) {
                $sub->select(DB::raw(1))
                    ->from('event as ev_ga')
                    ->join('gallery_artist as ga', 'ga.actor_id', '=', 'ev_ga.actor_id')
                    ->whereRaw('ev_ga.object_id = io.id')
                    ->where(function ($w) use ($likePattern) {
                        $w->where('ga.display_name', 'like', $likePattern)
                          ->orWhere('ga.medium_specialty', 'like', $likePattern)
                          ->orWhere('ga.movement_style', 'like', $likePattern);
                    });
            });
        }

        // Library: search ISBN, call_number, series_title, summary, contents_note
        // on the per-IO library_item row.
        if (in_array('library_item', $sectorTables)) {
            $qb->orWhereExists(function ($sub) use ($likePattern) {
                $sub->select(DB::raw(1))
                    ->from('library_item as li')
                    ->whereRaw('li.information_object_id = io.id')
                    ->where(function ($w) use ($likePattern) {
                        $w->where('li.isbn', 'like', $likePattern)
                          ->orWhere('li.call_number', 'like', $likePattern)
                          ->orWhere('li.series_title', 'like', $likePattern)
                          ->orWhere('li.summary', 'like', $likePattern)
                          ->orWhere('li.contents_note', 'like', $likePattern);
                    });
            });
        }

        // Library creators: search the raw author name (covers rows where
        // resolveOrCreateActor has not run yet so actor_id is still NULL).
        if (in_array('library_item_creator', $sectorTables)) {
            $qb->orWhereExists(function ($sub) use ($likePattern) {
                $sub->select(DB::raw(1))
                    ->from('library_item_creator as lic')
                    ->join('library_item as li2', 'li2.id', '=', 'lic.library_item_id')
                    ->whereRaw('li2.information_object_id = io.id')
                    ->where('lic.name', 'like', $likePattern);
            });
        }

        // Authority records: search actor_i18n.authorized_form_of_name for any
        // IO whose event row links to a matching actor. Catches author/creator
        // searches across all sectors so "Nelson Mandela" finds the
        // autobiography even when no library_item.title contains the name.
        $qb->orWhereExists(function ($sub) use ($likePattern) {
            $sub->select(DB::raw(1))
                ->from('event as ev_act')
                ->join('actor_i18n as ai_act', 'ai_act.id', '=', 'ev_act.actor_id')
                ->whereRaw('ev_act.object_id = io.id')
                ->where('ai_act.authorized_form_of_name', 'like', $likePattern);
        });
    }

    /**
     * Get list of sector-specific tables that exist in the database.
     * Cached per request.
     */
    protected static $sectorSearchTables = null;

    protected function getSectorSearchTables(): array
    {
        if (self::$sectorSearchTables !== null) {
            return self::$sectorSearchTables;
        }

        self::$sectorSearchTables = [];
        $candidates = ['dam_iptc_metadata', 'museum_metadata', 'gallery_artist', 'library_item', 'library_item_creator'];

        foreach ($candidates as $table) {
            try {
                DB::select("SELECT 1 FROM `{$table}` LIMIT 1");
                self::$sectorSearchTables[] = $table;
            } catch (\Exception $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                // Table doesn't exist - skip
            }
        }

        return self::$sectorSearchTables;
    }

    /**
     * Check if FULLTEXT indexes are available on information_object_i18n.
     * Cached per request (static property).
     */
    protected static $fulltextAvailable = null;

    protected function isFulltextAvailable(): bool
    {
        if (self::$fulltextAvailable !== null) {
            return self::$fulltextAvailable;
        }

        try {
            $result = DB::select("SHOW INDEX FROM information_object_i18n WHERE Key_name = 'ft_ioi_title'");
            self::$fulltextAvailable = !empty($result);
        } catch (\Exception $e) {
            self::$fulltextAvailable = false;
        }

        return self::$fulltextAvailable;
    }

    /**
     * Try Elasticsearch/OpenSearch fuzzy search as last-resort fallback.
     * Returns matching information_object IDs or empty array.
     *
     * @param string $query Search query
     * @return array Array of matching IDs (max 200)
     */
    protected function tryElasticsearchFuzzy(string $query): array
    {
        // Guard: verify ES is reachable with a quick check
        $esHost = $this->config('app_opensearch_host', 'localhost');
        $esPort = (int) $this->config('app_opensearch_port', 9200);
        $fp = @fsockopen($esHost, $esPort, $errno, $errstr, 1);
        if (!$fp) {
            return [];
        }
        fclose($fp);

        // Determine index name from sfConfig or default pattern
        $indexName = $this->config('app_opensearch_index_name', '');
        if (empty($indexName)) {
            // Convention: {database}_qubitinformationobject
            try {
                $dbName = DB::connection()->getDatabaseName();
                $indexName = $dbName . '_qubitinformationobject';
            } catch (\Exception $e) {
                $indexName = 'atom_qubitinformationobject';
            }
        }

        // Build multi_match fuzzy query via direct curl (avoids client dependencies)
        $esHost = $this->config('app_opensearch_host', 'localhost');
        $esPort = (int) $this->config('app_opensearch_port', 9200);

        $multiMatch = [
            'multi_match' => [
                'query' => $query,
                'fields' => [
                    'i18n.en.title^3',
                    'i18n.en.scopeAndContent',
                    'creators.i18n.en.authorizedFormOfName^2',
                    'i18n.en.alternateTitle^2',
                ],
                'fuzziness' => 'AUTO',
                'prefix_length' => 1,
                'max_expansions' => 50,
            ],
        ];

        // #184: this fuzzy-fallback path bypasses applyFilters(), so add the
        // published-status filter here for anyone who may not see drafts (the index
        // contains them). Staff keep the unfiltered fuzzy search.
        $body = [
            'size' => 200,
            '_source' => false,
            'query' => $this->seesDrafts
                ? $multiMatch
                : [
                    'bool' => [
                        'must'   => [$multiMatch],
                        'filter' => [['term' => ['publicationStatusId' => 160]]],
                    ],
                ],
        ];

        $url = \AtomFramework\Services\Search\SearchConnection::url('/'.$indexName.'/_search');

        $ch = curl_init($url);
        curl_setopt_array($ch, \AtomFramework\Services\Search\SearchConnection::curlOptions());
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($body),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false || $httpCode !== 200) {
            return [];
        }

        $data = json_decode($response, true);
        if (!isset($data['hits']['hits'])) {
            return [];
        }

        $ids = [];
        foreach ($data['hits']['hits'] as $hit) {
            $ids[] = (int) $hit['_id'];
        }

        return $ids;
    }

    // ── Discovery pipeline ─────────────────────────────────────────

    /**
     * Run the 4-strategy Discovery pipeline and return relevance-ranked IDs.
     *
     * @return int[] Object IDs ordered by relevance score (highest first)
     */
    protected function runDiscoveryPipeline(string $query): array
    {
        $pluginDir = \sfConfig::get('sf_plugins_dir') . '/ahgDiscoveryPlugin/lib/Services';
        require_once $pluginDir . '/QueryExpander.php';
        require_once $pluginDir . '/KeywordSearchStrategy.php';
        require_once $pluginDir . '/EntitySearchStrategy.php';
        require_once $pluginDir . '/HierarchicalStrategy.php';
        require_once $pluginDir . '/VectorSearchStrategy.php';
        require_once $pluginDir . '/ResultMerger.php';

        $culture = \AtomExtensions\Helpers\CultureHelper::getCulture();

        // Step 1: Query Expansion
        $expander = new \AhgDiscovery\Services\QueryExpander();
        $expanded = $expander->expand($query);

        $this->discoveryExpanded = [
            'keywords'    => $expanded['keywords'] ?? [],
            'phrases'     => $expanded['phrases'] ?? [],
            'synonyms'    => $expanded['synonyms'] ?? [],
            'dateRange'   => $expanded['dateRange'] ?? null,
            'entityTerms' => array_column($expanded['entityTerms'] ?? [], 'value'),
        ];

        // Step 2: Four-strategy search
        $keywordSearch = new \AhgDiscovery\Services\KeywordSearchStrategy($culture);
        $entitySearch  = new \AhgDiscovery\Services\EntitySearchStrategy();

        $keywordResults = $keywordSearch->search($expanded, 100);
        $entityResults  = $entitySearch->search($expanded, 200);

        // Vector (semantic) search - gracefully skipped if Qdrant unavailable
        $vectorResults = [];
        if (\AhgDiscovery\Services\VectorSearchStrategy::isAvailable()) {
            $vectorSearch = new \AhgDiscovery\Services\VectorSearchStrategy();
            $vectorResults = $vectorSearch->search($expanded, 50);
        }

        // Hierarchical walk on top keyword + entity results
        $hierarchicalSearch = new \AhgDiscovery\Services\HierarchicalStrategy();
        $topResults = array_merge(
            array_slice($keywordResults, 0, 10),
            array_slice($entityResults, 0, 10)
        );
        $allFoundIds = array_unique(array_merge(
            array_column($keywordResults, 'object_id'),
            array_column($entityResults, 'object_id'),
            array_column($vectorResults, 'object_id')
        ));
        $hierarchicalResults = $hierarchicalSearch->search($topResults, $allFoundIds, 20);

        // Step 3: Merge & Rank
        $merger = new \AhgDiscovery\Services\ResultMerger();
        $merged = $merger->merge($keywordResults, $entityResults, $hierarchicalResults, $vectorResults);

        $flatResults = $merged['flat_results'] ?? [];
        if (empty($flatResults)) {
            return [];
        }

        // Filter out junk records (barcodes, empty/placeholder titles)
        $allIds = array_column($flatResults, 'object_id');
        if (!empty($allIds)) {
            $junkIds = DB::table('information_object_i18n')
                ->whereIn('id', $allIds)
                ->where(function ($q) {
                    $q->where('title', 'LIKE', 'Barcode%')
                      ->orWhere('scope_and_content', '=', 'barcode')
                      ->orWhereRaw("LENGTH(TRIM(COALESCE(title, ''))) < 3");
                })
                ->pluck('id')
                ->toArray();

            if (!empty($junkIds)) {
                $junkSet = array_flip($junkIds);
                $flatResults = array_values(array_filter($flatResults, fn($r) => !isset($junkSet[$r['object_id']])));
            }
        }

        if (empty($flatResults)) {
            return [];
        }

        // Build auxiliary maps from raw strategy results for richer context
        $entityMap = [];
        foreach ($entityResults as $r) {
            $entityMap[$r['object_id']] = [
                'matched_values' => $r['matched_values'] ?? [],
                'entity_types'   => $r['entity_types'] ?? '',
            ];
        }
        $hierarchicalMap = [];
        foreach ($hierarchicalResults as $r) {
            $hierarchicalMap[$r['object_id']] = [
                'relationship_type' => $r['relationship_type'] ?? '',
                'via_object_id'     => $r['via_object_id'] ?? 0,
            ];
        }

        // Store match metadata for template display.
        // Normalize scores for display: raw scores are weighted sums (max ~0.25 for
        // single-strategy matches) which look misleadingly low to users. Scale so the
        // top result displays ~95% and others are relative to it.
        $maxRawScore = 0;
        foreach ($flatResults as $r) {
            $s = $r['score'] ?? 0;
            if ($s > $maxRawScore) {
                $maxRawScore = $s;
            }
        }
        $scoreScale = $maxRawScore > 0 ? (0.95 / $maxRawScore) : 1;

        $this->discoveryMeta = [];
        foreach ($flatResults as $r) {
            $id = $r['object_id'];
            $this->discoveryMeta[$id] = [
                'score'           => round(min(1, ($r['score'] ?? 0) * $scoreScale), 3),
                'match_reasons'   => $r['match_reasons'] ?? [],
                'highlights'      => $r['highlights'] ?? [],
                'matched_entities' => $entityMap[$id]['matched_values'] ?? [],
                'entity_types'    => $entityMap[$id]['entity_types'] ?? '',
                'relationship'    => $hierarchicalMap[$id] ?? null,
            ];
        }

        return array_column($flatResults, 'object_id');
    }

    /**
     * Apply active facet filters (type, creator, subject, etc.) to a set of Discovery IDs.
     * Returns the filtered subset preserving original order.
     *
     * @param  int[] $ids Discovery-ranked object IDs
     * @return int[] Filtered IDs in original order
     */
    protected function applyFacetFiltersToIds(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        // Check if any facet filters are active
        $hasFilters = $this->typeFilter || $this->creatorFilter || $this->subjectFilter
            || $this->placeFilter || $this->genreFilter || !empty($this->vocabFilters) || $this->levelFilter
            || $this->mediaFilter || $this->repoFilter || $this->hasDigital
            || $this->parentId;

        if (!$hasFilters) {
            // Publication status filter for guests
            if (!$this->seesDrafts) {
                $published = DB::table('information_object as io')
                    ->join('status as pub_st', function ($j) {
                        $j->on('pub_st.object_id', '=', 'io.id')
                          ->where('pub_st.type_id', '=', 158)
                          ->where('pub_st.status_id', '=', 160);
                    })
                    ->whereIn('io.id', $ids)
                    ->pluck('io.id')
                    ->toArray();
                // Preserve Discovery order
                return array_values(array_intersect($ids, $published));
            }
            return $ids;
        }

        // Build a filter query on the Discovery ID set
        $q = DB::table('information_object as io')
            ->leftJoin('display_object_config as doc', 'io.id', '=', 'doc.object_id')
            ->whereIn('io.id', $ids)
            ->where('io.id', '>', 1);

        if (!$this->seesDrafts) {
            $q->join('status as pub_st', function ($j) {
                $j->on('pub_st.object_id', '=', 'io.id')
                  ->where('pub_st.type_id', '=', 158)
                  ->where('pub_st.status_id', '=', 160);
            });
        }

        if ($this->parentId) {
            $q->where('io.parent_id', $this->parentId);
        }
        if ($this->typeFilter) {
            $q->where('doc.object_type', $this->typeFilter);
        }
        if ($this->hasDigital) {
            $q->whereExists(function ($sub) {
                $sub->select(DB::raw(1))->from('digital_object')
                    ->whereRaw('digital_object.object_id = io.id')
                    ->whereNull('digital_object.parent_id');
            });
        }
        if ($this->creatorFilter) {
            $q->whereExists(function ($sub) {
                $sub->select(DB::raw(1))->from('event')
                    ->whereRaw('event.object_id = io.id')
                    ->where('event.actor_id', $this->creatorFilter);
            });
        }
        if ($this->subjectFilter) {
            $q->whereExists(function ($sub) {
                $sub->select(DB::raw(1))->from('object_term_relation')
                    ->whereRaw('object_term_relation.object_id = io.id')
                    ->where('object_term_relation.term_id', $this->subjectFilter);
            });
        }
        if ($this->placeFilter) {
            $q->whereExists(function ($sub) {
                $sub->select(DB::raw(1))->from('object_term_relation')
                    ->whereRaw('object_term_relation.object_id = io.id')
                    ->where('object_term_relation.term_id', $this->placeFilter);
            });
        }
        if ($this->genreFilter) {
            $q->whereExists(function ($sub) {
                $sub->select(DB::raw(1))->from('object_term_relation')
                    ->whereRaw('object_term_relation.object_id = io.id')
                    ->where('object_term_relation.term_id', $this->genreFilter);
            });
        }
        \AhgDisplay\Services\DynamicFacetService::applyVocabularyFilters($q, $this->vocabFilters ?? []);
        if ($this->levelFilter) {
            $q->where('io.level_of_description_id', $this->levelFilter);
        }
        if ($this->mediaFilter) {
            $q->whereExists(function ($sub) {
                $sub->select(DB::raw(1))->from('digital_object')
                    ->whereRaw('digital_object.object_id = io.id')
                    ->whereNull('digital_object.parent_id')
                    ->whereRaw('digital_object.mime_type LIKE ?', [$this->mediaFilter . '/%']);
            });
        }
        if ($this->repoFilter) {
            $q->where('io.repository_id', $this->repoFilter);
        }

        $filteredIds = $q->pluck('io.id')->toArray();

        // Preserve Discovery relevance order
        return array_values(array_intersect($ids, $filteredIds));
    }

    /**
     * Recompute facet counts scoped to the Discovery result set.
     * Overrides the facet arrays already loaded by DynamicFacetService
     * so the sidebar shows counts relevant to the search results.
     *
     * @param int[] $ids Full Discovery ID set (unfiltered by facets)
     */
    protected function recomputeDiscoveryFacets(array $ids): void
    {
        if (empty($ids)) {
            return;
        }

        $culture = \AtomExtensions\Helpers\CultureHelper::getCulture();

        // GLAM type counts
        $this->types = DB::table('information_object as io')
            ->join('display_object_config as doc', 'io.id', '=', 'doc.object_id')
            ->whereIn('io.id', $ids)
            ->whereNotNull('doc.object_type')
            ->select('doc.object_type', DB::raw('COUNT(DISTINCT io.id) as count'))
            ->groupBy('doc.object_type')
            ->orderByDesc('count')
            ->limit(10)
            ->get()
            // Same shape as the cached and live paths: the template reads object_type.
            ->map(fn($r) => (object) ['object_type' => $r->object_type, 'id' => $r->object_type, 'name' => ucfirst($r->object_type), 'count' => (int) $r->count])
            ->toArray();

        // Level counts
        $this->levels = DB::table('information_object as io')
            ->join('term_i18n as ti', function ($j) use ($culture) {
                $j->on('io.level_of_description_id', '=', 'ti.id')->where('ti.culture', '=', $culture);
            })
            ->whereIn('io.id', $ids)
            ->select('io.level_of_description_id as id', 'ti.name', DB::raw('COUNT(DISTINCT io.id) as count'))
            ->groupBy('io.level_of_description_id', 'ti.name')
            ->orderByDesc('count')
            ->limit(10)
            ->get()->toArray();

        // Creator counts
        $this->creators = DB::table('information_object as io')
            ->join('event as e', 'io.id', '=', 'e.object_id')
            ->join('actor_i18n as ai', function ($j) use ($culture) {
                $j->on('e.actor_id', '=', 'ai.id')->where('ai.culture', '=', $culture);
            })
            ->whereIn('io.id', $ids)
            ->select('e.actor_id as id', 'ai.authorized_form_of_name as name', DB::raw('COUNT(DISTINCT io.id) as count'))
            ->groupBy('e.actor_id', 'ai.authorized_form_of_name')
            ->orderByDesc('count')
            ->limit(10)
            ->get()->toArray();

        // Subject counts (taxonomy_id = 35)
        $this->subjects = DB::table('information_object as io')
            ->join('object_term_relation as otr', 'io.id', '=', 'otr.object_id')
            ->join('term as t', function ($j) {
                $j->on('otr.term_id', '=', 't.id')->where('t.taxonomy_id', '=', 35);
            })
            ->join('term_i18n as ti', function ($j) use ($culture) {
                $j->on('t.id', '=', 'ti.id')->where('ti.culture', '=', $culture);
            })
            ->whereIn('io.id', $ids)
            ->select('t.id', 'ti.name', DB::raw('COUNT(DISTINCT io.id) as count'))
            ->groupBy('t.id', 'ti.name')
            ->orderByDesc('count')
            ->limit(10)
            ->get()->toArray();

        // Place counts (taxonomy_id = 42)
        $this->places = DB::table('information_object as io')
            ->join('object_term_relation as otr', 'io.id', '=', 'otr.object_id')
            ->join('term as t', function ($j) {
                $j->on('otr.term_id', '=', 't.id')->where('t.taxonomy_id', '=', 42);
            })
            ->join('term_i18n as ti', function ($j) use ($culture) {
                $j->on('t.id', '=', 'ti.id')->where('ti.culture', '=', $culture);
            })
            ->whereIn('io.id', $ids)
            ->select('t.id', 'ti.name', DB::raw('COUNT(DISTINCT io.id) as count'))
            ->groupBy('t.id', 'ti.name')
            ->orderByDesc('count')
            ->limit(10)
            ->get()->toArray();

        // Genre counts (taxonomy_id = 78)
        $this->genres = DB::table('information_object as io')
            ->join('object_term_relation as otr', 'io.id', '=', 'otr.object_id')
            ->join('term as t', function ($j) {
                $j->on('otr.term_id', '=', 't.id')->where('t.taxonomy_id', '=', 78);
            })
            ->join('term_i18n as ti', function ($j) use ($culture) {
                $j->on('t.id', '=', 'ti.id')->where('ti.culture', '=', $culture);
            })
            ->whereIn('io.id', $ids)
            ->select('t.id', 'ti.name', DB::raw('COUNT(DISTINCT io.id) as count'))
            ->groupBy('t.id', 'ti.name')
            ->orderByDesc('count')
            ->limit(10)
            ->get()->toArray();

        foreach (\AhgDisplay\Services\DynamicFacetService::vocabularyFacets() as $tid => $name) {
            $this->vocabFacets[$tid] = ['name' => $name, 'terms' => DB::table('information_object as io')
                ->join('object_term_relation as otr', 'io.id', '=', 'otr.object_id')
                ->join('term as t', function ($j) use ($tid) {
                    $j->on('otr.term_id', '=', 't.id')->where('t.taxonomy_id', '=', $tid);
                })
                ->join('term_i18n as ti', function ($j) use ($culture) {
                    $j->on('t.id', '=', 'ti.id')->where('ti.culture', '=', $culture);
                })
                ->whereIn('io.id', $ids)
                ->select('t.id', 'ti.name', DB::raw('COUNT(DISTINCT io.id) as count'))
                ->groupBy('t.id', 'ti.name')
                ->orderByDesc('count')
                ->limit(10)
                ->get()->toArray()];
        }

        // Repository counts
        $this->repositories = DB::table('information_object as io')
            ->join('actor_i18n as ai', function ($j) use ($culture) {
                $j->on('io.repository_id', '=', 'ai.id')->where('ai.culture', '=', $culture);
            })
            ->whereIn('io.id', $ids)
            ->whereNotNull('io.repository_id')
            ->select('io.repository_id as id', 'ai.authorized_form_of_name as name', DB::raw('COUNT(DISTINCT io.id) as count'))
            ->groupBy('io.repository_id', 'ai.authorized_form_of_name')
            ->orderByDesc('count')
            ->limit(10)
            ->get()->toArray();

        // Media type counts
        $this->mediaTypes = DB::table('information_object as io')
            ->join('digital_object as dobj', function ($j) {
                $j->on('io.id', '=', 'dobj.object_id')->whereNull('dobj.parent_id');
            })
            ->whereIn('io.id', $ids)
            ->select(DB::raw("SUBSTRING_INDEX(dobj.mime_type, '/', 1) as media_type"), DB::raw('COUNT(DISTINCT io.id) as count'))
            ->groupBy(DB::raw("SUBSTRING_INDEX(dobj.mime_type, '/', 1)"))
            ->orderByDesc('count')
            ->limit(10)
            ->get()
            // The template reads media_type, as on the other two paths.
            ->map(fn($r) => (object) ['media_type' => $r->media_type, 'id' => $r->media_type, 'name' => ucfirst($r->media_type), 'count' => (int) $r->count])
            ->toArray();
    }

    /**
     * AJAX endpoint for embedded GLAM browser (landing page block)
     * Returns just the browse content without full page layout
     */
    /**
     * Keep the last few browse views of this session (parameters and total) so
     * one can be cited. Returns the key, or null when citations are unavailable.
     */
    private function rememberCiteView($request): ?string
    {
        if (!class_exists('\\AtomFramework\\Services\\ResultCitationService') || !\AtomFramework\Services\ResultCitationService::tableReady()) {
            return null;
        }
        $params = \AtomFramework\Services\ResultCitationService::cleanParams(self::cleanBrowseParams($request->getGetParameters() + $request->getPostParameters()));
        $key = \AtomFramework\Services\ResultCitationService::browseKey($params);
        $views = (array) $this->getUser()->getAttribute('cite_views', []);
        unset($views[$key]);
        $views[$key] = ['params' => $params, 'total' => (int) $this->total];
        $this->getUser()->setAttribute('cite_views', array_slice($views, -10, null, true));

        return $key;
    }

    public function executeBrowseAjax($request)
    {
        // Reuse browse logic
        $this->executeBrowse($request);

        // Check if sidebar should be shown
        $this->showSidebar = $request->getParameter('showSidebar', '1') === '1';
        $this->embedded = true;

        // Disable layout - return partial only
        $this->setLayout(false);

        // Use embedded template
        $this->setTemplate('browseEmbedded');
    }

    /**
     * Get cached facet data.
     *
     * @param string $facetType The facet type, e.g. 'subject', 'subject_all', 'glam_type', 'glam_type_all'
     * @param string|null $nameField Override for the name field in returned objects (default: 'name')
     * @return array Array of facet objects with id, name, and count
     */
    protected function getCachedFacet(string $facetType, ?string $nameField = null): array
    {
        $results = DB::table('display_facet_cache')
            ->where('facet_type', $facetType)
            ->orderBy('count', 'desc')
            ->limit(10)
            ->get();

        if ($results->isEmpty()) {
            return [];
        }

        // Strip _all suffix to determine base type for field mapping
        $baseType = str_replace('_all', '', $facetType);
        $nameField = $nameField ?? 'name';
        return $results->map(function($row) use ($nameField, $baseType) {
            $obj = new \stdClass();
            // For glam_type and media_type, use term_name as the primary field (no id)
            if (in_array($baseType, ['glam_type', 'media_type'])) {
                $obj->$nameField = $row->term_name;
            } else {
                $obj->id = $row->term_id;
                $obj->$nameField = $row->term_name;
            }
            $obj->count = $row->count;
            return $obj;
        })->toArray();
    }

    // =========================================================================
    // USER BROWSE SETTINGS
    // =========================================================================

    /**
     * User browse settings page
     */
    public function executeBrowseSettings($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $this->settings = $this->modeService->getBrowseSettings();

        // Site-wide vocabulary facets (#257): administrators only.
        $this->vocabularies = [];
        $this->chosenVocabularies = array_keys(\AhgDisplay\Services\DynamicFacetService::vocabularyFacets());
        if ($this->getUser()->isAdministrator()) {
            // Every vocabulary except the root (30) and the ones the sidebar already
            // has: level (34), subject (35), place (42), genre (78).
            $this->vocabularies = DB::table('taxonomy as t')
                ->join('taxonomy_i18n as ti', function ($j) {
                    $j->on('ti.id', '=', 't.id')->where('ti.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
                })
                ->whereNotIn('t.id', [30, 34, 35, 42, 78])
                ->orderBy('ti.name')->pluck('ti.name', 't.id')->all();
            if ($request->isMethod('post') && 'vocabulary_facets' === $request->getParameter('form_section')) {
                $ids = array_values(array_intersect(array_map('intval', (array) $request->getParameter('vocabulary_facets', [])), array_keys($this->vocabularies)));
                \AtomExtensions\Services\AhgSettingsService::set('browse_vocabulary_facets', implode(',', $ids), 'display');
                $this->getUser()->setFlash('success', 'Vocabulary filters saved');
                $this->redirect('display/browseSettings');
            }
        }

        // Who sees "Why is this result here?" on search results (#292): administrators only.
        $this->explainRankPublic = \AtomExtensions\Services\AhgSettingsService::getBool('search_explain_public', false);
        if ($this->getUser()->isAdministrator() && $request->isMethod('post') && 'explain_rank' === $request->getParameter('form_section')) {
            \AtomExtensions\Services\AhgSettingsService::set('search_explain_public', $request->getParameter('search_explain_public') ? '1' : '0', 'display');
            $this->getUser()->setFlash('success', 'Ranking explanation setting saved');
            $this->redirect('display/browseSettings');
        }

        if ($request->isMethod('post')) {
            $data = [
                'use_glam_browse' => $request->getParameter('use_glam_browse') ? 1 : 0,
                'default_sort_field' => $request->getParameter('default_sort_field', 'updated_at'),
                'default_sort_direction' => $request->getParameter('default_sort_direction', 'desc'),
                'default_view' => $request->getParameter('default_view', 'list'),
                'items_per_page' => max(10, min(100, (int) $request->getParameter('items_per_page', 30))),
                'show_facets' => $request->getParameter('show_facets') ? 1 : 0,
                'remember_filters' => $request->getParameter('remember_filters') ? 1 : 0,
            ];

            if ($this->modeService->saveBrowseSettings($data)) {
                $this->getUser()->setFlash('success', 'Browse settings saved');
            } else {
                $this->getUser()->setFlash('error', 'Failed to save settings');
            }

            $this->redirect('display/browseSettings');
        }
    }

    /**
     * Toggle GLAM browse via AJAX
     */
    public function executeToggleGlamBrowse($request)
    {
        $this->getResponse()->setContentType('application/json');

        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Not authenticated']));
        }

        $enabled = $request->getParameter('enabled') === '1';
        $success = $this->modeService->setGlamBrowse($enabled);

        return $this->renderText(json_encode([
            'success' => $success,
            'enabled' => $enabled,
        ]));
    }

    /**
     * Save browse settings via AJAX
     */
    public function executeSaveBrowseSettings($request)
    {
        $this->getResponse()->setContentType('application/json');

        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Not authenticated']));
        }

        if (!$request->isMethod('post')) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Invalid method']));
        }

        $data = json_decode($request->getContent(), true) ?: $request->getParameterHolder()->getAll();

        $success = $this->modeService->saveBrowseSettings($data);

        return $this->renderText(json_encode(['success' => $success]));
    }

    /**
     * Get browse settings via AJAX
     */
    public function executeGetBrowseSettings($request)
    {
        $this->getResponse()->setContentType('application/json');

        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Not authenticated']));
        }

        $settings = $this->modeService->getBrowseSettings();

        return $this->renderText(json_encode([
            'success' => true,
            'settings' => $settings,
        ]));
    }

    /**
     * Reset browse settings to defaults
     */
    public function executeResetBrowseSettings($request)
    {
        $this->getResponse()->setContentType('application/json');

        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Not authenticated']));
        }

        $success = $this->modeService->resetBrowseSettings();

        return $this->renderText(json_encode(['success' => $success]));
    }
}
