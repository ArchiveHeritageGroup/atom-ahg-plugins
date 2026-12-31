<?php
// #290: when a drag to a new parent is refused. Run: php ahgDisplayPlugin/tests/treeview-move-check.php (no Symfony needed).
require __DIR__.'/../lib/TreeviewMoveRules.php';
// Tree: 1 root [1,20] > 2 fonds [2,11] > 3 series [3,8] > 4 file [4,5], 5 file [6,7]; 6 fonds [12,19] > 7 series [13,14]
$n = fn ($id, $l, $r, $p) => ['id' => $id, 'lft' => $l, 'rgt' => $r, 'parentId' => $p];
$t = fn ($id, $l, $r) => ['id' => $id, 'lft' => $l, 'rgt' => $r];
$cases = [
    ['series 3 under fonds 6', $n(3, 3, 8, 2), $t(6, 12, 19), [true, true, true], null],
    ['file 4 under series 7', $n(4, 4, 5, 3), $t(7, 13, 14), [true, true, true], null],
    ['fonds 2 into its own file 4', $n(2, 2, 11, 1), $t(4, 4, 5), [true, true, true], 'descendant'],
    ['series 3 onto itself', $n(3, 3, 8, 2), $t(3, 3, 8), [true, true, true], 'descendant'],
    ['series 3 onto its parent', $n(3, 3, 8, 2), $t(2, 2, 11), [true, true, true], 'same_parent'],
    ['root moved', $n(1, 1, 20, 0), $t(6, 12, 19), [true, true, true], 'root'],
    ['to top level', $n(3, 3, 8, 2), $t(1, 1, 20), [true, true, true], 'top_level'],
    ['no edit on unit', $n(3, 3, 8, 2), $t(6, 12, 19), [false, true, true], 'rights_node'],
    ['no edit on old parent', $n(3, 3, 8, 2), $t(6, 12, 19), [true, false, true], 'rights_old_parent'],
    ['no edit on new parent', $n(3, 3, 8, 2), $t(6, 12, 19), [true, true, false], 'rights_new_parent'],
    ['descendant beats rights', $n(2, 2, 11, 1), $t(5, 6, 7), [false, false, false], 'descendant'],
];
$bad = 0;
foreach ($cases as [$label, $node, $target, $r, $want]) {
    $got = TreeviewMoveRules::refusal($node, $target, ...$r);
    if ($got !== $want) { echo "WRONG: $label - got ".var_export($got, true).', want '.var_export($want, true)."\n"; ++$bad; }
}
echo $bad ? "$bad wrong\n" : 'all '.count($cases)." right\n";
exit($bad ? 1 : 0);
