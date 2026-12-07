<?php
/**
 * Offline check of the Data Ingest EAD reader (IngestService::eadRow / eadText).
 * No database: run from the plugins checkout with
 *   php ahgIngestPlugin/testing/ead-reader-check.php
 * Exits 0 when every expectation holds.
 */
namespace Illuminate\Database\Capsule {
    if (!class_exists(Manager::class)) {
        class Manager
        {
            public static function __callStatic($n, $a) { return new static(); }
            public function __call($n, $a) { return $this; }
        }
    }
}

namespace {
    require dirname(__DIR__).'/lib/Services/IngestService.php';
    $svc = (new ReflectionClass('AhgIngestPlugin\Services\IngestService'))->newInstanceWithoutConstructor();
    $row = new ReflectionMethod($svc, 'eadRow');
    $load = function (string $f) {
        $c = preg_replace('/\sxmlns(:\w+)?\s*=\s*"[^"]*"/', '', file_get_contents(__DIR__.'/ead/'.$f));

        return simplexml_load_string($c, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
    };
    $fail = 0;
    $is = function ($label, $got, $want) use (&$fail) {
        $ok = $got === $want;
        $fail += $ok ? 0 : 1;
        printf("%s %s%s\n", $ok ? 'ok  ' : 'FAIL', $label, $ok ? '' : " - got [{$got}], want [{$want}]");
    };

    $x = $load('sample-ead2002.xml');
    $d = $row->invoke($svc, $x->archdesc, 'ead-1', null);
    $is('2002 identifier', $d['identifier'], 'EADT-1');
    $is('2002 level', $d['levelOfDescription'], 'Fonds');
    $is('2002 dates', [$d['creationDates'], $d['creationDatesStart'], $d['creationDatesEnd']], ['1902-1951', '1902', '1951']);
    $is('2002 creators', $d['creators'], "Van der Merwe, Jan|Lydenburg Farmers' Union");
    $is('2002 scope, head dropped, markup flattened', $d['scopeAndContent'], "Letters, ledgers and photographs.\nSecond paragraph with markup.");
    $is('2002 access points', [$d['subjectAccessPoints'], $d['placeAccessPoints'], $d['genreAccessPoints']], ['Agriculture', 'Lydenburg', 'Ledgers']);
    $is('2002 external entity not read', false === strpos($d['title'], trim((string) @file_get_contents('/etc/hostname')) ?: "\0"), true);
    $c2 = $x->archdesc->dsc->c01->c02[1];
    $is('2002 otherlevel', $row->invoke($svc, $c2, 'x', 'ser1')['levelOfDescription'], 'Item');

    $x = $load('sample-ead3.xml');
    $d = $row->invoke($svc, $x->archdesc, 'ead-1', null);
    $is('EAD3 dates', [$d['creationDates'], $d['creationDatesStart'], $d['creationDatesEnd']], ['1880 - 1920', '1880', '1920']);
    $is('EAD3 extent', $d['extentAndMedium'], '240 photographs');
    $is('EAD3 creator', $d['creators'], 'Moffat, Robert');
    $s = $row->invoke($svc, $x->archdesc->dsc->c, 'x', 'ead-1');
    $is('EAD3 single date', [$s['creationDatesStart'], $s['creationDatesEnd']], ['1899-05-01', '1899-05-01']);

    echo $fail ? "{$fail} FAILED\n" : "all passed\n";
    exit($fail ? 1 : 0);
}
