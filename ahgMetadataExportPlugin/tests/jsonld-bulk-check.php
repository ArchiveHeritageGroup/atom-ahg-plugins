<?php

/**
 * Runnable check for the bulk JSON-LD export (#297). No database needed:
 *   php ahgMetadataExportPlugin/tests/jsonld-bulk-check.php
 *
 * Proves the access rule (the same as the single-record export) and that the
 * streamed document is valid JSON-LD with one @graph and no per-node @context.
 */

require __DIR__.'/../lib/Services/JsonLdBulkExportService.php';

use AhgMetadataExport\Services\JsonLdBulkExportService as S;

$fail = 0;
$check = function (string $what, bool $ok) use (&$fail) {
    echo ($ok ? 'PASS ' : 'FAIL ').$what."\n";
    $ok || ++$fail;
};

// Access rule: [staff, includeDrafts, status, restricted] => expected
$cases = [
    [false, false, 160, false, true],   // public: published, not restricted
    [false, false, 160, true, false],   // public: published but classified/embargoed
    [false, false, 159, false, false],  // public: draft
    [false, true, 159, false, false],   // public cannot ask for drafts
    [false, false, null, false, false], // no status row: not published
    [true, false, 160, true, true],     // staff: restricted is not a bar (mayExport)
    [true, false, 159, false, false],   // staff: drafts only when asked
    [true, true, 159, false, true],
];
foreach ($cases as [$staff, $drafts, $status, $restricted, $expected]) {
    $check(sprintf('mayInclude(staff=%d, drafts=%d, status=%s, restricted=%d) = %d', $staff, $drafts, var_export($status, true), $restricted, $expected),
        S::mayInclude($staff, $drafts, $status, $restricted) === $expected);
}

// Document shape
foreach ([[], [['@id' => 'https://x/record/a', '@context' => 'https://schema.org', 'name' => 'Ä "q"']], [['@id' => 'a'], ['@id' => 'b']]] as $nodes) {
    $h = fopen('php://memory', 'w+');
    S::open($h, ['rico' => 'https://www.ica.org/standards/RiC/ontology#']);
    foreach ($nodes as $i => $n) {
        S::writeNode($h, $n, 0 === $i);
    }
    S::close($h);
    rewind($h);
    $doc = json_decode(stream_get_contents($h), true);
    $check(count($nodes).' node(s): valid JSON', is_array($doc));
    $check(count($nodes).' node(s): @graph holds every node', is_array($doc) && count($doc['@graph']) === count($nodes));
    $check(count($nodes).' node(s): no @context inside nodes', is_array($doc) && !array_filter($doc['@graph'], function ($n) { return isset($n['@context']); }));
    $check(count($nodes).' node(s): top-level @context kept', is_array($doc) && isset($doc['@context']['rico']));
}

echo $fail ? "\n{$fail} check(s) failed\n" : "\nAll checks passed\n";
exit($fail ? 1 : 0);
