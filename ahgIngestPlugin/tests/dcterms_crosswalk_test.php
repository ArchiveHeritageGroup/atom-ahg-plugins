<?php

/*
 * Data Ingest dcterms crosswalk: dcterms, dc and purl.org/dc headers go to the AtoM column the
 * commit saves; terms the crosswalk leaves out map to nothing.
 *   php ahgIngestPlugin/tests/dcterms_crosswalk_test.php
 * No database, no Symfony. Exit code 0 = every check passes.
 */

require __DIR__.'/../lib/Services/IngestService.php';
require __DIR__.'/../lib/Services/IngestCommitService.php';

use AhgIngestPlugin\Services\IngestCommitService;
use AhgIngestPlugin\Services\IngestService;

$failed = 0;
function check(string $name, bool $ok): void
{
    global $failed;
    echo $ok ? 'PASS ' : 'FAIL ', $name, "\n";
    $failed += $ok ? 0 : 1;
}

$cases = [
    'dcterms:title' => 'title',
    'DC.Title' => 'title',
    'dct:creator' => 'creators',
    'dc:subject' => 'subjectAccessPoints',
    'http://purl.org/dc/terms/abstract' => 'scopeAndContent',
    'http://purl.org/dc/elements/1.1/coverage' => 'placeAccessPoints',
    'dcterms:accessRights' => 'accessConditions',
    'dcterms:accessrights' => 'accessConditions',
    'dcterms:provenance' => 'archivalHistory',
    'dcterms:conformsTo' => 'rules',
    'dcterms:extent' => 'extentAndMedium',
];
foreach ($cases as $header => $want) {
    check("$header -> $want", IngestService::dctermsColumn($header) === $want);
}
foreach (['dcterms:publisher', 'dcterms:contributor', 'dcterms:type', 'dcterms:language', 'dcterms:isPartOf', 'title', 'dcterms:', 'foo:title'] as $header) {
    check("$header -> nothing", null === IngestService::dctermsColumn($header));
}

// Every crosswalk column is one the commit saves, so nothing mapped is dropped.
$saved = array_merge(IngestCommitService::DIRECT_FIELDS, ['creators', 'creationDates', 'subjectAccessPoints', 'placeAccessPoints']);
foreach (array_unique(IngestService::DCTERMS_CROSSWALK) as $col) {
    check("commit saves $col", in_array($col, $saved, true));
}
foreach (array_unique(IngestService::DCTERMS_CROSSWALK) as $col) {
    check("$col is a description target field", in_array($col, IngestService::getTargetFields('dc'), true));
}

exit($failed ? 1 : 0);
