<?php

/**
 * Accession browse facets and filtered CSV export (#317, upstream
 * artefactual/atom#2207), on in-memory SQLite. Touches no real database, no
 * search server, and does not boot Symfony: the search request is captured
 * and answered from canned responses, so what is checked is the query the
 * browse and the export send, and how the answer is turned into facets.
 *   php ahgAccessionManagePlugin/testing/browse-facets-check.php
 * Exits 1 on any failed expectation.
 */
$framework = getenv('ATOM_FRAMEWORK') ?: '/usr/share/nginx/archive/atom-framework';
require $framework.'/vendor/autoload.php';
require_once dirname(__DIR__).'/lib/Services/AccessionBrowseService.php';

use AhgAccessionManage\Services\AccessionBrowseService;
use Illuminate\Database\Capsule\Manager as DB;

if (!class_exists('sfConfig')) {
    class sfConfig
    {
        public static function get($name, $default = null)
        {
            return $default;
        }
    }
}

// Search requests captured; answers queued per test.
class FacetCheckService extends AccessionBrowseService
{
    public array $sent = [];
    public array $answers = [];
    public array $repository = [];

    protected function esRequest(string $index, string $endpoint, array $body): ?array
    {
        $this->sent[] = ['endpoint' => $endpoint, 'body' => $body];

        return array_shift($this->answers);
    }

    protected function caaisInstalled(): bool
    {
        return true;
    }

    protected function accessionIdsForRepository(int $repositoryId): array
    {
        return $this->repository[$repositoryId] ?? [];
    }
}

$db = new DB();
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
$db->setAsGlobal();
DB::unprepared(<<<'SQL'
CREATE TABLE term (id INTEGER PRIMARY KEY, source_culture TEXT);
CREATE TABLE term_i18n (id INTEGER, culture TEXT, name TEXT);
CREATE TABLE actor (id INTEGER PRIMARY KEY, source_culture TEXT);
CREATE TABLE actor_i18n (id INTEGER, culture TEXT, authorized_form_of_name TEXT);
CREATE TABLE accession_v2 (accession_id INTEGER, status TEXT, priority TEXT, assigned_to INTEGER);
CREATE TABLE accession_caais (accession_id INTEGER, repository_id INTEGER);
INSERT INTO term VALUES (10, 'en'), (11, 'fr'), (12, 'en');
INSERT INTO term_i18n VALUES (10, 'en', 'Gift'), (10, 'af', 'Skenking'), (11, 'fr', 'Achat'), (12, 'en', 'Textual');
INSERT INTO actor VALUES (20, 'en');
INSERT INTO actor_i18n VALUES (20, 'en', 'A. Donor');
SQL);

$failed = 0;
function expect(string $what, bool $ok): void
{
    global $failed;
    echo ($ok ? 'ok   ' : 'FAIL ').$what."\n";
    $failed += $ok ? 0 : 1;
}

// 1. Facets requested, filters applied as ids only, hidden accessions excluded.
$s = new FacetCheckService('af');
$s->answers[] = [
    'hits' => ['total' => ['value' => 1], 'hits' => [['_id' => '5', '_source' => ['slug' => 'acc-5']]]],
    'aggregations' => [
        'acquisitionType' => ['buckets' => [['key' => 10, 'doc_count' => 3], ['key' => 11, 'doc_count' => 1], ['key' => 99, 'doc_count' => 7]]],
        'resourceType' => ['buckets' => [['key' => 12, 'doc_count' => 2]]],
        'donor' => ['buckets' => [['key' => 20, 'doc_count' => 1]]],
    ],
];
$r = $s->browse([
    'acquisitionType' => '10', 'donor' => '20 OR 1=1', 'creator' => ['x'],
    'processingStatus' => '', 'exclude' => [7, '8'], 'page' => 1, 'limit' => 10,
]);
$body = $s->sent[0]['body'];
$bool = $body['query']['bool'];
expect('all six facets are requested as terms aggregations', array_keys($body['aggs']) === array_keys(AccessionBrowseService::AGGS)
    && 'acquisitionType.id' === $body['aggs']['acquisitionType']['terms']['field']);
expect('a numeric facet value becomes a term filter', [['term' => ['acquisitionType.id' => 10]]] === $bool['filter']);
expect('non-numeric and array facet values are ignored', ['acquisitionType' => 10] === $r['filters']);
expect('hidden accessions are excluded from hits and facet counts alike', [['ids' => ['values' => ['7', '8']]]] === $bool['must_not']);
expect('term name in the user culture, else the source culture',
    [['key' => 10, 'display' => 'Skenking', 'doc_count' => 3], ['key' => 11, 'display' => 'Achat', 'doc_count' => 1]] === $r['aggs']['acquisitionType']);
expect('a bucket whose term no longer exists is dropped', !in_array(99, array_column($r['aggs']['acquisitionType'], 'key'), true));
expect('donor buckets resolve to actor names', 'A. Donor' === ($r['aggs']['donor'][0]['display'] ?? null));
expect('facets with no buckets are empty lists', [] === $r['aggs']['creator'] && [] === $r['aggs']['processingPriority']);

// 2. Repository filter combines with facets; a repository with nothing returns empty without searching.
$s = new FacetCheckService('en');
$s->repository = [3 => [5, 6]];
$s->answers[] = ['hits' => ['total' => ['value' => 0], 'hits' => []], 'aggregations' => []];
$s->browse(['repository' => 3, 'processingPriority' => '12']);
expect('repository and facet filters both apply', [['ids' => ['values' => ['5', '6']]], ['term' => ['processingPriority.id' => 12]]] === $s->sent[0]['body']['query']['bool']['filter']);
$s = new FacetCheckService('en');
$r = $s->browse(['repository' => 4]);
expect('an empty repository answers no hits without a search', 0 === $r['total'] && [] === $s->sent);

// 3. Export: nothing narrowed keeps base "all"; narrowed gathers slugs by scroll with the same query.
$s = new FacetCheckService('en');
expect('unfiltered export is base AtoM\'s "all accessions"', ['*'] === $s->matchingSlugs(['subquery' => ' ', 'donor' => 'abc']) && [] === $s->sent);
$s = new FacetCheckService('en');
$s->answers[] = ['_scroll_id' => 'S1', 'hits' => ['hits' => [['_source' => ['slug' => 'a']], ['_source' => ['slug' => 'b']]]]];
$s->answers[] = ['_scroll_id' => 'S1', 'hits' => ['hits' => [['_source' => ['slug' => 'c']]]]];
$s->answers[] = ['_scroll_id' => 'S1', 'hits' => ['hits' => []]];
$slugs = $s->matchingSlugs(['resourceType' => '12', 'exclude' => [9], 'subquery' => 'farm']);
expect('filtered export collects every page of slugs', ['a', 'b', 'c'] === $slugs);
$q = $s->sent[0]['body']['query']['bool'];
expect('export query carries the facet, the exclusion and the search',
    [['term' => ['resourceType.id' => 12]]] === $q['filter'] && [['ids' => ['values' => ['9']]]] === $q['must_not'] && 'farm' === $q['must'][0]['query_string']['query']);
expect('export pages through the scroll endpoint', '/_search?scroll=1m' === $s->sent[0]['endpoint'] && '_search/scroll' === $s->sent[1]['endpoint']);
$s = new FacetCheckService('en');
expect('hidden accessions alone still narrow the export', [] === $s->matchingSlugs(['exclude' => [1]]) && 1 === count($s->sent));
$s = new FacetCheckService('en');
$s->answers[] = ['_scroll_id' => 'S', 'hits' => ['hits' => [['_source' => ['slug' => 'a']], ['_source' => ['slug' => 'b']], ['_source' => ['slug' => 'c']]]]];
expect('over the cap answers null', null === $s->matchingSlugs(['donor' => '20'], 2));
$s = new FacetCheckService('en');
expect('empty repository exports nothing', [] === $s->matchingSlugs(['repository' => 4]));

echo $failed ? "{$failed} failed\n" : "all passed\n";
exit($failed ? 1 : 0);
