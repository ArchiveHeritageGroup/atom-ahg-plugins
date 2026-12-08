<?php
/**
 * Derivative gate decision check. Offline: no database, no web server.
 * One file can be attached to several descriptions; the gate must grant it
 * when any holder is open to anonymous visitors and refuse it otherwise.
 *
 * Run: php ahgSecurityClearancePlugin/testing/derivative-gate-check.php
 */
require __DIR__.'/../lib/gate/derivative-gate-decide.php';

$published = [1609 => true, 1657 => true, 1700 => true, 1800 => true];
$isPublished = fn (int $id): bool => $published[$id] ?? false;
$restricted = [1700 => true];                       // published but restricted
$embargoed = ['1800:141' => true];                  // published, reference image embargoed
$isEmbargoed = fn (int $id, int $usage): bool => isset($embargoed[$id.':'.$usage]);

$cases = [
    'unknown file (no holder)' => [[], 403],
    'not a description (root)' => [[['object_id' => 1, 'usage_id' => 141]], 403],
    'draft only' => [[['object_id' => 1555, 'usage_id' => 141]], 403],
    'draft first, one published' => [[['object_id' => 1555, 'usage_id' => 141], ['object_id' => 1609, 'usage_id' => 141]], 200],
    'draft first, two published (thumbnail)' => [[['object_id' => 1555, 'usage_id' => 142], ['object_id' => 1609, 'usage_id' => 142], ['object_id' => 1657, 'usage_id' => 142]], 200],
    'restricted only' => [[['object_id' => 1700, 'usage_id' => 141]], 403],
    'draft and restricted' => [[['object_id' => 1555, 'usage_id' => 141], ['object_id' => 1700, 'usage_id' => 141]], 403],
    'embargoed only' => [[['object_id' => 1800, 'usage_id' => 141]], 403],
    'embargo on reference, thumbnail open' => [[['object_id' => 1800, 'usage_id' => 142]], 200],
    'embargoed and restricted, then published' => [[['object_id' => 1800, 'usage_id' => 141], ['object_id' => 1700, 'usage_id' => 141], ['object_id' => 1657, 'usage_id' => 141]], 200],
];

$fail = 0;
foreach ($cases as $name => [$holders, $want]) {
    $got = derivative_gate_decide($holders, $isPublished, $restricted, $isEmbargoed);
    $ok = $got === $want;
    $fail += $ok ? 0 : 1;
    printf("%s  %-42s want %d got %d\n", $ok ? 'PASS' : 'FAIL', $name, $want, $got);
}
echo $fail ? "$fail failed\n" : "all passed\n";
exit($fail ? 1 : 0);
