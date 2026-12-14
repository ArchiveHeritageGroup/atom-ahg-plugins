<?php

// Runs anywhere: php tests/SiteNameIndexTest.php. The names are made up.
require dirname(__DIR__).'/lib/Services/SiteNameIndex.php';

use AhgSiteRecordPlugin\Services\SiteNameIndex;

$x = SiteNameIndex::build(
    [
        ['id' => 1, 'name' => 'Quandaro Rock I', 'code' => 'ZZA QDR1', 'slug' => 'quandaro-rock-i', 'other' => ['Quandaro', '2929BC46', 'Content', 'Patricia']],
        ['id' => 2, 'name' => 'Quandaro Rock II', 'code' => 'ZZA QDR2', 'slug' => 'quandaro-rock-ii'],
        ['id' => 3, 'name' => "Old Tom's Shelter", 'code' => 'ZZA OTS1', 'slug' => 'old-toms-shelter'],
        ['id' => 4, 'name' => 'Velbrin', 'code' => '', 'slug' => 'velbrin'],
        ['id' => 5, 'name' => 'Twin  Hollow', 'code' => 'ZZA TWN1', 'slug' => 'twin-hollow'],
        ['id' => 6, 'name' => 'Same Name', 'code' => 'ZZA SMN1', 'slug' => 'same-name'],
        ['id' => 7, 'name' => 'Same Name', 'code' => 'ZZA SMN2', 'slug' => 'same-name-2'],
        ['id' => 10, 'name' => 'Twice Krans', 'code' => 'ZZA TWK1', 'slug' => 'twice-krans'],
        ['id' => 11, 'name' => 'Twice Krans', 'code' => '', 'slug' => 'twice-krans-2'],
        ['id' => 9, 'name' => 'Port Vessel', 'code' => '', 'slug' => 'port-vessel'],
        ['id' => 8, 'name' => 'Unknown', 'code' => '21', 'slug' => 'unknown'],
        ['id' => 1, 'name' => 'Quandaro Rots I', 'code' => 'ZZA QDR1', 'slug' => 'quandaro-rock-i'], // second language
    ],
    [['id' => 90, 'name' => 'Quandaro Rock I', 'slug' => 'quandaro-rock-i-1'], ['id' => 91, 'name' => 'KwaZulu-Natal', 'slug' => 'kwazulu-natal']],
    ['KwaZulu-Natal', 'Rock Painting', 'Quandaro Rock I', 'Vinnicombe, Patricia'],
    ['Port Vessel']
);

$bad = 0;
$is = static function (string $what, $got, $want) use (&$bad): void {
    if ($got !== $want) {
        ++$bad;
        echo "FAIL {$what}\n  got  ".var_export($got, true)."\n  want ".var_export($want, true)."\n";
    }
};

$is('name becomes code', $x->mask('<li>Quandaro Rock I</li>'), '<li>ZZA QDR1</li>');
$is('second language', $x->mask('Quandaro Rots I'), 'ZZA QDR1');
$is('longest name wins', $x->mask('Quandaro Rock II'), 'ZZA QDR2');
$is('capitals', $x->mask('QUANDARO ROCK I.'), 'ZZA QDR1.');
$is('escaped for HTML', $x->mask('Old Tom&#039;s Shelter'), 'ZZA OTS1');
$is('escaped for JSON', $x->mask('{"n":"Old Tom\'s Shelter"}'), '{"n":"ZZA OTS1"}');
$is('double space', $x->mask('Twin  Hollow, Twin Hollow'), 'ZZA TWN1, ZZA TWN1');
$is('no code', $x->mask('Velbrin'), SiteNameIndex::WITHHELD);
$is('duplicate without a code', $x->mask('Twice Krans'), 'ZZA TWK1');
$is('shared name', $x->mask('Same Name'), SiteNameIndex::WITHHELD);
$is('other name', $x->mask('Quandaro'), 'ZZA QDR1');
$is('map sheet name', $x->mask('2929BC46'), 'ZZA QDR1');
$is('name without number', $x->mask('Quandaro Rock'), SiteNameIndex::WITHHELD);
$is('part of a longer word stays', $x->mask('Quandarology'), 'Quandarology');
$is('ordinary text stays', $x->mask('Unknown painting, Content, KwaZulu-Natal, unknown'), 'Unknown painting, Content, KwaZulu-Natal, unknown');
$is('addresses', $x->mask('<a href="/index.php/quandaro-rock-i;isaar">'), '<a href="/index.php/site-zza-qdr1;isaar">');
$is('place address', $x->mask('href="/quandaro-rock-i-1"'), 'href="/site-zza-qdr1-place"');
$is('address in JSON and in a query', $x->mask('"\/quandaro-rock-i" ?next=%2Fquandaro-rock-i"'), '"\/site-zza-qdr1" ?next=%2Fsite-zza-qdr1"');
$is('published name, address', $x->mask('href="/port-vessel"'), 'href="/port-vessel"');
$is('address back again', $x->decode('/index.php/site-zza-qdr1-place;edit'), '/index.php/quandaro-rock-i-1;edit');
$is('no-code address back again', $x->decode('/site-withheld-4'), '/velbrin');
$is('other address untouched', $x->decode('/site-record/5'), '/site-record/5');
$is('real address is refused', $x->pathNamesSite('/index.php/quandaro-rock-i;isaar'), true);
$is('public address is not', $x->pathNamesSite('/index.php/site-zza-qdr1'), false);
foreach (['Quandaro', 'quandar*', '"Quandaro Rock"', 'Velbrins', 'same name'] as $q) {
    $is("search {$q}", $x->cleanSearch($q), SiteNameIndex::NO_MATCH);
}
$is('a person with a site\'s other name', $x->mask('Vinnicombe, Patricia'), 'Vinnicombe, Patricia');
$is('published name', $x->mask('Port Vessel'), 'Port Vessel');
foreach (['Port Vessel', 'rock painting', 'eland', 'procession', 'KwaZulu-Natal', 'Vinnicombe', 'ZZA QDR1'] as $q) {
    $is("search {$q}", $x->cleanSearch($q), $q);
}
$is('suggestion list, start of a name', $x->cleanSearch('quan', true), SiteNameIndex::NO_MATCH);
$is('suggestion list, entries', $x->dropEntries('<ul><li><a>Eland</a></li><li>Quandaro Rock I</li></ul>'), '<ul><li><a>Eland</a></li></ul>');
$is('suggestion list, JSON', $x->dropEntries('[{"name":"Eland"},{"name":"Quandaro Rock I"}]'), '[{"name":"Eland"}]');
$is('suggestion list, JSON inside an object', $x->dropEntries('{"total":2,"results":[{"name":"Eland"},{"name":"Velbrin"}]}'), '{"total":2,"results":[{"name":"Eland"}]}');
$big = str_repeat("<p>Quandaro Rock I</p>\n", 40000);
$is('long content', substr_count($x->mask($big), 'ZZA QDR1'), 40000);

echo $bad ? "{$bad} failed\n" : "all passed\n";
exit($bad ? 1 : 0);
