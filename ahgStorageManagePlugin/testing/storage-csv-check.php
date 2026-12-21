<?php

/**
 * Storage location CSV check (#237): the import rules, against an in-memory SQLite database.
 *
 *   php ahgStorageManagePlugin/testing/storage-csv-check.php [atom-framework dir]
 *
 * It never touches a site database. Exit code 0 = every check passes.
 */
require ($argv[1] ?? '/usr/share/nginx/archive/atom-framework').'/vendor/autoload.php';
require dirname(__DIR__).'/lib/Services/StorageLocationService.php';
require dirname(__DIR__).'/lib/Services/StorageLocationCsvService.php';

use AhgStorageManage\Services\StorageLocationCsvService;
use Illuminate\Database\Capsule\Manager as DB;

$db = new DB();
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
$db->setAsGlobal();
DB::statement('CREATE TABLE ahg_storage_location (id INTEGER PRIMARY KEY, name TEXT, slug TEXT UNIQUE, description TEXT, location_type TEXT, parent_id INT, capacity_value NUMERIC, capacity_unit TEXT, notes TEXT, level INT DEFAULT 0, created_at TEXT, updated_at TEXT)');
DB::statement('CREATE TABLE ahg_storage_location_closure (ancestor INT, descendant INT, depth INT, PRIMARY KEY (ancestor, descendant))');

$failed = 0;
$check = function (string $name, bool $ok) use (&$failed) {
    echo $ok ? 'PASS ' : 'FAIL ', $name, "\n";
    $failed += $ok ? 0 : 1;
};
$load = function (string $csv, bool $save = true, ?int $limit = null): array {
    $file = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($file, $csv);
    $report = (new StorageLocationCsvService())->import($file, $save, $limit);
    unlink($file);

    return $report;
};
$count = fn () => (int) DB::table('ahg_storage_location')->count();
$sample = file_get_contents(dirname(__DIR__).'/data/storage-locations-sample.csv');

$r = $load($sample, false);
$check('check only: 18 reported, none saved', 18 === count($r['created']) && !$r['saved'] && 0 === $count());
$r = $load($sample);
$check('sample saved', $r['saved'] && 18 === $count());
$check('every child has its parent in the closure', 17 === DB::table('ahg_storage_location_closure')->where('depth', 1)->count());
$check('"metres" stored as the unit of the form', DB::table('ahg_storage_location')->where('capacity_unit', 'linear_meters')->exists());
$check('loading it again adds nothing', 18 === $load($sample)['existing'] && 18 === $count());

$rows = iterator_to_array((new StorageLocationCsvService())->export(), false);
$out = fopen('php://temp', 'r+');
foreach ($rows as $row) {
    fputcsv($out, $row, ',', '"', '');
}
rewind($out);
$r = $load(stream_get_contents($out));
$check('own export loads again', !$r['errors'] && 18 === $r['existing']);

$faults = [
    'unknown type' => "name,locationType\nA,cupboard\n",
    'no name' => "name,locationType\n,room\n",
    'bad capacity' => "name,locationType,capacityValue\nA,room,many\n",
    'bad unit' => "name,locationType,capacityUnit\nA,room,gallons\n",
    'legacyId used twice' => "legacyId,name,locationType\n1,A,room\n1,B,room\n",
    'unknown parentId' => "parentId,name,locationType\n9,A,room\n",
    'unknown parentName' => "parentName,name,locationType\nNowhere,A,room\n",
    'parentName that occurs twice' => "parentName,name,locationType\nShelf 1,A,room\n",
    'loop' => "legacyId,parentId,name,locationType\n1,2,A,room\n2,1,B,room\n",
    'missing column' => "name\nA\n",
    'no rows' => "name,locationType\n",
    'not UTF-8' => "name,locationType\nCaf\xe9,room\n",
];
foreach ($faults as $name => $csv) {
    $r = $load("{$csv}");
    $check("refused, nothing saved: {$name}", $r['errors'] && !$r['saved'] && 18 === $count());
}
$check('one bad row stops the good ones', $load("name,locationType\nGood,room\nBad,cupboard\n")['errors'] && 18 === $count());
$check('row limit', (bool) $load("name,locationType\nA,room\nB,room\n", true, 1)['errors'] && 18 === $count());
$check('semicolons, BOM, spaced headings', $load("\xEF\xBB\xBFName;Location Type\nZ;Storage Unit\n")['saved']);
$load("name,locationType\n=1+1,room\n");
$cells = array_column(iterator_to_array((new StorageLocationCsvService())->export(), false), 3);
$check('a name that looks like a formula is exported as text', in_array("'=1+1", $cells, true));

echo $failed, " failed\n";
exit($failed ? 1 : 0);
