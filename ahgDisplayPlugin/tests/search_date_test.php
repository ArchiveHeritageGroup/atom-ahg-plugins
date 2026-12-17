<?php
// Dates sent to the display search fields (ahgDisplayPlugin). Run: php ahgDisplayPlugin/tests/search_date_test.php
require __DIR__.'/../lib/Elasticsearch/DisplaySearchDate.php';

$cases = [
    ['1830-00-00', '1830'],
    ['1830-05-00', '1830-05'],
    ['1830-05-17', '1830-05-17'],
    ['1830', '1830'],
    ['1999-12-31 00:00:00', '1999-12-31'],
    ['1830-02-30', '1830-02'],
    ['1830-13-01', '1830'],
    ['0000-00-00', null],
    ['', null],
    [null, null],
    ['abc', null],
];
$p = 0; $f = 0;
foreach ($cases as [$in, $want]) {
    $got = DisplaySearchDate::normalise($in);
    if ($got === $want) { $p++; } else { $f++; echo 'FAIL  '.var_export($in, true).' gave '.var_export($got, true).', want '.var_export($want, true)."\n"; }
}
echo "$p passed, $f failed\n";
exit($f ? 1 : 0);
