<?php
// #292: an Elasticsearch explanation turned into plain words. Run: php ahgDisplayPlugin/tests/rank-explain-check.php (no Symfony needed).
require __DIR__.'/../lib/Elasticsearch/RankExplanation.php';
$w = RankExplanation::weights(['i18n.en.title^3', 'i18n.en.scopeAndContent', 'identifier^5']);
$bad = 0;
$check = function ($label, $got, $want) use (&$bad) {
    if ($got !== $want) { echo "WRONG: $label - got ".json_encode($got).', want '.json_encode($want)."\n"; ++$bad; }
};
$check('weights', $w, ['i18n.en.title' => 3.0, 'i18n.en.scopeAndContent' => 1.0, 'identifier' => 5.0]);

// best_fields multi_match (ES 7 shape): "max of:" - only the best field gives points.
$best = ['value' => 6.0, 'description' => 'sum of:', 'details' => [
    ['value' => 6.0, 'description' => 'max of:', 'details' => [
        ['value' => 6.0, 'description' => 'weight(i18n.en.title:boat in 12) [PerFieldSimilarity], result of:', 'details' => [
            ['value' => 6.6, 'description' => 'boost', 'details' => []]]],
        ['value' => 1.5, 'description' => 'weight(i18n.en.scopeAndContent:boat in 12) [PerFieldSimilarity], result of:', 'details' => []],
    ]],
    ['value' => 0.0, 'description' => 'match on required clause, product of:', 'details' => [
        ['value' => 0.0, 'description' => '# clause', 'details' => []]]],
]];
$s = RankExplanation::summarise($best, $w);
$check('best total', $s['total'], 6.0);
$check('best fields order', array_column($s['fields'], 'label'), ['Title', 'Scope and content']);
$check('best title points', $s['fields'][0]['points'], 6.0);
$check('best title weight', $s['fields'][0]['weight'], 3.0);
$check('scope listed, no points', $s['fields'][1]['points'], 0.0);

// query_string AND (ES 6 shape): "sum of:" over words, each a "max of:" over fields; fuzzy and phrase.
$sum = ['value' => 9.0, 'description' => 'sum of:', 'details' => [
    ['value' => 5.0, 'description' => 'max of:', 'details' => [
        ['value' => 5.0, 'description' => 'weight(identifier:abc in 3) [PerFieldSimilarity], result of:', 'details' => []],
        ['value' => 2.0, 'description' => 'weight(i18n.en.title:abc in 3) [PerFieldSimilarity], result of:', 'details' => []],
    ]],
    ['value' => 4.0, 'description' => 'max of:', 'details' => [
        ['value' => 4.0, 'description' => 'weight(i18n.en.title:"egyptian boat" in 3) [PerFieldSimilarity], result of:', 'details' => []],
    ]],
]];
$s = RankExplanation::summarise($sum, $w);
$check('sum total', $s['total'], 9.0);
$check('sum labels, most points first', array_column($s['fields'], 'label'), ['Identifier', 'Title']);
$check('sum title words', $s['fields'][1]['words'], ['abc', 'egyptian boat']);
$check('sum title points (abc lost to identifier)', $s['fields'][1]['points'], 4.0);
$check('sum identifier points', $s['fields'][0]['points'], 5.0);
$check('label access point', RankExplanation::label('subjects.i18n.en.name'), 'Subject access point');
$check('label unknown kept', RankExplanation::label('foo.bar'), 'foo.bar');
echo $bad ? "$bad wrong\n" : "all right\n";
exit($bad ? 1 : 0);
