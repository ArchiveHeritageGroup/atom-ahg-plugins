<?php
// #291: which searches count as operator queries (run as written in Elasticsearch) and which keep the
// fuzzy and Discovery path. Run: php ahgDisplayPlugin/tests/query-syntax-check.php (no Symfony needed).
$s = file_get_contents(__DIR__.'/../modules/display/actions/actions.class.php');
preg_match('/protected function looksLikeQuerySyntax\(string \$query\): bool\s*\{(.+?)\n    \}/s', $s, $m);
$f = eval('return function (string $query): bool {'.$m[1].'};');
$yes = ['boat AND egypt', 'boat OR ship', 'NOT model', '"egyptian boat"', 'boa*', 'bo?t', '/bo.t/', 'bota~', '"a b"~3',
    'boat^2 ship', 'title:boat', 'creator:smith', '*boat'];
$no = ['boat', 'egyptian boat', "St. John's church", 'Note: letters', '1920s photographs', 'sand and water',
    'FINAL4-DM-001', '10:30 meeting', 'what?', 'who built the boat?', 'http://x.org/a'];
$bad = 0;
foreach ($yes as $q) { if (!$f($q)) { echo "MISSED: $q\n"; ++$bad; } }
foreach ($no as $q) { if ($f($q)) { echo "WRONGLY AN OPERATOR QUERY: $q\n"; ++$bad; } }
echo $bad ? "$bad wrong\n" : 'all '.(count($yes) + count($no))." right\n";
exit($bad ? 1 : 0);
