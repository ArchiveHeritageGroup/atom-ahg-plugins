<?php

/*
 * TreeviewSort: full width treeview siblings follow the treeview sort setting (#317).
 *   php ahgCorePlugin/tests/treeview_sort_test.php
 * No database, no Symfony. Exit code 0 = every check passes.
 */

require __DIR__.'/../lib/Services/TreeviewSort.php';

use AhgCore\Services\TreeviewSort;

$failed = 0;
function check(string $name, bool $ok): void
{
    global $failed;
    echo $ok ? 'PASS ' : 'FAIL ', $name, "\n";
    $failed += $ok ? 0 : 1;
}
function row(int $id, int $lft, ?string $identifier, array $titles, string $source = 'en'): array
{
    $i18n = [];
    foreach ($titles as $culture => $title) {
        $i18n[$culture] = ['title' => $title];
    }

    return ['node' => ['id' => $id, 'text' => "[File] (Draft) {$id}"], 'record' => [
        'lft' => $lft, 'identifier' => $identifier, 'sourceCulture' => $source, 'i18n' => $i18n,
    ]];
}
function ids(array $nodes): array
{
    return array_column($nodes, 'id');
}

// Search order (lft): 1, 2, 3, 4, 5
$rows = [
    row(1, 10, 'B-2', ['en' => 'zebra', 'fr' => 'abeille']),
    row(2, 20, 'A-10', ['en' => 'Apple']),
    row(3, 30, null, ['en' => 'mango']),
    row(4, 40, 'A-9', ['en' => 'apple']),
    row(5, 50, 'B-2', ['fr' => 'Banane'], 'fr'),
];

check('none keeps search (lft) order', [1, 2, 3, 4, 5] === ids(TreeviewSort::sortNodes($rows, 'none', 'en')));
check('unknown mode keeps search order', [1, 2, 3, 4, 5] === ids(TreeviewSort::sortNodes($rows, 'bogus', 'en')));
check('title, case-insensitive, ties by lft, source culture fallback', [2, 4, 5, 3, 1] === ids(TreeviewSort::sortNodes($rows, 'title', 'en')));
check('title uses the user culture first', [1, 2, 4, 5, 3] === ids(TreeviewSort::sortNodes($rows, 'title', 'fr')));
check('identifierTitle: empty identifier first, natural A-9 before A-10, then title', [3, 4, 2, 5, 1] === ids(TreeviewSort::sortNodes($rows, 'identifierTitle', 'en')));
check('nodes come back unchanged', $rows[0]['node'] === TreeviewSort::sortNodes([$rows[0]], 'title', 'en')[0]);
check('empty page', [] === TreeviewSort::sortNodes([], 'title', 'en'));
check('title helper falls back past a blank title', 'Banane' === TreeviewSort::title(['sourceCulture' => 'fr', 'i18n' => ['en' => ['title' => ' '], 'fr' => ['title' => 'Banane']]], 'en'));

exit($failed ? 1 : 0);
