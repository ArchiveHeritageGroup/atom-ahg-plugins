<?php

/**
 * Places (#260) service logic, without a database or a network:
 *   php ahgPlacePlugin/testing/place-check.php
 * Exits 1 on any failed expectation.
 */
require_once dirname(__DIR__).'/lib/Services/PlaceService.php';

use AhgPlacePlugin\Services\PlaceService as P;

$checks = [];
$throws = static function (callable $f): bool {
    try {
        $f();
    } catch (InvalidArgumentException $e) {
        return true;
    }

    return false;
};

// Dates
$checks['year kept'] = '1820' === P::normaliseDate(' 1820 ');
$checks['empty is null'] = null === P::normaliseDate('');
$checks['bad date refused'] = $throws(fn () => P::normaliseDate('20 May 1820'));
$checks['no 30 February'] = $throws(fn () => P::normaliseDate('1900-02-30'));
$checks['no month 13'] = $throws(fn () => P::normaliseDate('1900-13'));
$checks['year start bound'] = '1820-01-01' === P::bound('1820', false);
$checks['year end bound'] = '1820-12-31' === P::bound('1820', true);
$checks['leap month end'] = '2000-02-29' === P::bound('2000-02', true);

// Name at the time of a record
$names = [
    ['name' => 'Gqeberha', 'name_type' => 'official', 'date_from' => '2021-02-23', 'date_to' => null, 'preferred' => true],
    ['name' => 'Port Elizabeth', 'name_type' => 'colonial', 'date_from' => '1820', 'date_to' => '2021-02-22', 'preferred' => false],
    ['name' => 'iBhayi', 'name_type' => 'indigenous', 'date_from' => null, 'date_to' => null, 'preferred' => false],
];
$checks['1900 record: former name'] = 'Port Elizabeth' === (P::nameAt($names, '1900', '1905')['name'] ?? null);
$checks['2022 record: current name'] = 'Gqeberha' === (P::nameAt($names, '2022-05-01', null)['name'] ?? null);
$checks['record before any name: none'] = null === P::nameAt($names, '1700', '1710');
$checks['undated record: none'] = null === P::nameAt($names, null, null);
$checks['range across rename: name at its start'] = 'Port Elizabeth' === (P::nameAt($names, '2019', '2023')['name'] ?? null);
$checks['only end date known'] = 'Port Elizabeth' === (P::nameAt($names, null, '1950')['name'] ?? null);
$tie = [
    ['name' => 'A', 'name_type' => 'local', 'date_from' => '1900', 'date_to' => null, 'preferred' => false],
    ['name' => 'B', 'name_type' => 'official', 'date_from' => '1900', 'date_to' => null, 'preferred' => false],
];
$checks['official wins a tie'] = 'B' === P::nameAt($tie, '1950', null)['name'];

// Name input
$ok = P::cleanName(['name' => ' Port Elizabeth ', 'name_type' => 'former', 'language' => 'EN', 'date_from' => '1820', 'date_to' => '2021-02-22']);
$checks['clean name'] = 'Port Elizabeth' === $ok['name'] && 'en' === $ok['language'] && null === $ok['note'];
$checks['name required'] = $throws(fn () => P::cleanName(['name' => ' ']));
$checks['unknown type refused'] = $throws(fn () => P::cleanName(['name' => 'X', 'name_type' => 'nickname']));
$checks['bad language refused'] = $throws(fn () => P::cleanName(['name' => 'X', 'language' => 'English']));
$checks['from after to refused'] = $throws(fn () => P::cleanName(['name' => 'X', 'date_from' => '1990', 'date_to' => '1980']));
$checks['same year from and to'] = '1980' === P::cleanName(['name' => 'X', 'date_from' => '1980', 'date_to' => '1980'])['date_to'];

// Authority input
$a = P::cleanAuthority(['geonames_uri' => 'http://sws.geonames.org/964420/about.rdf', 'wikidata_uri' => 'https://www.wikidata.org/wiki/Q125946', 'latitude' => '-33.96', 'longitude' => '25.6']);
$checks['geonames uri normalised'] = 'https://www.geonames.org/964420/' === $a['geonames_uri'] && '964420' === $a['geonames_id'];
$checks['wikidata uri normalised'] = 'http://www.wikidata.org/entity/Q125946' === $a['wikidata_uri'];
$checks['coordinates kept'] = -33.96 === $a['latitude'] && 25.6 === $a['longitude'];
$checks['one coordinate refused'] = $throws(fn () => P::cleanAuthority(['latitude' => '-33']));
$checks['latitude out of range'] = $throws(fn () => P::cleanAuthority(['latitude' => '-95', 'longitude' => '20']));
$checks['other site refused'] = $throws(fn () => P::cleanAuthority(['geonames_uri' => 'https://example.org/964420']));
$checks['WKT polygon accepted'] = null !== P::cleanAuthority(['geometry' => 'POLYGON((25.5 -33.9, 25.7 -33.9, 25.7 -34.0, 25.5 -33.9))'])['geometry'];
$checks['script in shape refused'] = $throws(fn () => P::cleanAuthority(['geometry' => 'POINT(1 2)<script>']));
$checks['historic place without position'] = null === P::cleanAuthority([])['latitude'];

// Candidates: stubbed GeoNames lookup in the adapter's output shape
$geo = ['source' => 'geonames', 'cached' => true, 'results' => [
    ['id' => '964420', 'uri' => 'https://www.geonames.org/964420/', 'display_name' => 'Port Elizabeth, South Africa',
        'fields' => ['lat' => -33.96, 'lng' => 25.61, 'feature_class' => 'city, village,...', 'admin1' => 'Eastern Cape']],
    ['display_name' => 'no id, skipped'],
]];
$service = new P('en', [
    'geonames' => fn ($q) => $geo,
    'wikidata' => fn ($q) => ['results' => [], 'error' => 'not switched on'],
    'broken' => function ($q) { throw new RuntimeException('down'); },
]);
$found = $service->candidates('Port Elizabeth');
$checks['one usable candidate'] = 1 === count($found['candidates']);
$checks['candidate has position'] = -33.96 === $found['candidates'][0]['lat'] && 'geonames' === $found['candidates'][0]['source'];
$checks['candidate detail'] = false !== strpos($found['candidates'][0]['detail'], 'Eastern Cape');
$checks['errors become notes'] = 2 === count($found['notes']);
$checks['empty query, no lookup'] = [] === $service->candidates('  ')['candidates'];

$failed = array_keys(array_filter($checks, fn ($v) => true !== $v));
foreach ($checks as $name => $v) {
    echo (true === $v ? 'PASS ' : 'FAIL ').$name."\n";
}
echo count($checks) - count($failed).'/'.count($checks)." passed\n";
exit($failed ? 1 : 0);
