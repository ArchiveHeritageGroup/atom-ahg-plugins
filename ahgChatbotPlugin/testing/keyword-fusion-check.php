<?php
/**
 * Ask the Archive - keyword search and fusion check (catalogue#288).
 * Needs no database:
 *   php atom-ahg-plugins/ahgChatbotPlugin/testing/keyword-fusion-check.php [http://localhost:9200/archive]
 * With a search URL (host plus index name, no suffix) it also sends one
 * read-only query to {index}_qubitinformationobject and checks that the index
 * accepts it and returns published records only.
 * Exit code 0 = all checks pass.
 */
require __DIR__.'/../lib/Services/ChatbotRetriever.php';

use AhgChatbotPlugin\Services\ChatbotKeywordSearch as K;
use AhgChatbotPlugin\Services\ChatbotRetriever as R;

$fails = 0;
$check = function (bool $ok, string $what) use (&$fails) {
    echo ($ok ? 'PASS ' : 'FAIL ').$what."\n";
    $fails += $ok ? 0 : 1;
};

// Fusion
$check(R::fuse([5, 6, 7], [7, 8], [9, 7]) [0] === 7, 'a record found by all three paths comes first');
$check(R::fuse([1, 2], [3, 4]) === [1, 3, 2, 4], 'equal ranks: keyword list wins the tie, then alternate');
$check(R::fuse([], [], []) === [], 'nothing in, nothing out');
$check(R::fuse([4, 4, 2]) === [4, 2], 'duplicates in one list counted once');

// Query
$q = K::buildQuery('letters of Jan Smuts ZA-ABC-12/3 in 1923', 'en', [11, 12], 18);
$json = json_encode($q);
$check(['term' => ['publicationStatusId' => 160]] === $q['query']['bool']['filter'][0], 'published-only filter in the query');
$check(in_array(['ids' => ['values' => ['11', '12']]], $q['query']['bool']['must_not'], true), 'restricted ids excluded in the query');
$check(str_contains($json, '"referenceCode.untouched":{"value":"ZA-ABC-12\/3"'), 'reference code tried as an exact code');
$check(!str_contains($json, '"referenceCode.untouched":{"value":"letters"'), 'plain words are not tried as codes');
$check(str_contains($json, '"dates.startDate":{"lte":"1923-12-31"}'), 'a year boosts records whose dates cover it');
$check(str_contains($json, 'i18n.en.title^3') && str_contains($json, '"transcript"'), 'title boosted, transcripts searched');
$check(str_contains(json_encode(K::buildQuery('x', 'en"]}', [], 5)), 'i18n.en.title'), 'culture is sanitised');
$check(1 === count(K::buildQuery('x', 'en', [], 5)['query']['bool']['must_not']), 'no restricted ids: only the root is excluded');

// Parse
[$ids, $p] = K::parse(['hits' => ['hits' => [
    ['_id' => '1'],
    ['_id' => '42', 'highlight' => ['transcript' => ['a', 'b', 'c'], 'findingAid.transcript' => ['d']]],
    ['_id' => '43'],
]]]);
$check($ids === [42, 43], 'root dropped, rank order kept');
$check($p === [42 => ['a', 'b']], 'at most two passages per record');
$check(K::parse([]) === [[], []], 'empty response is empty, not an error');

// Live, read only
if (isset($argv[1])) {
    $ch = curl_init(rtrim($argv[1], '/').'_qubitinformationobject/_search');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 5,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(array_merge(K::buildQuery('photograph 1923', 'en', [], 10), ['_source' => ['publicationStatusId']]))]);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $res = json_decode((string) $raw, true);
    $check(200 === $code, "index accepts the query (HTTP {$code})");
    $hits = $res['hits']['hits'] ?? [];
    $check([] === array_filter($hits, static fn ($h) => 160 !== ($h['_source']['publicationStatusId'] ?? null)), count($hits).' hits, all published');
}

echo $fails ? "{$fails} FAILED\n" : "ALL PASS\n";
exit($fails ? 1 : 0);
