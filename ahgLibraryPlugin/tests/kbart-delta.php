<?php
// KBART delta check (#286): php ahgLibraryPlugin/tests/kbart-delta.php [atom root]. Uses SQLite in memory, never the site database.
$root = $argv[1] ?? dirname(__DIR__, 3);
require "$root/atom-framework/vendor/autoload.php";
use Illuminate\Database\Capsule\Manager as DB;
$c = new DB; $c->addConnection(['driver' => 'sqlite', 'database' => ':memory:']); $c->setAsGlobal();
DB::statement('create table library_kbart_snapshot (vendor_id int, row_key char(64), first_seen_at datetime, primary key (vendor_id,row_key))');
require __DIR__."/../lib/Service/KbartRemoteService.php";
$cls = 'KbartRemoteService';
foreach (get_declared_classes() as $k) if (substr($k, -strlen($cls)) === $cls) $cls = $k;
$s = (new ReflectionClass($cls))->newInstanceWithoutConstructor();
$r = fn ($t) => ['publication_title' => $t, 'print_identifier' => '', 'online_identifier' => ''];
$ok = true; $chk = function ($got, $want, $l) use (&$ok) { $g = json_encode($got); $w = json_encode($want); echo ($g === $w ? 'PASS' : 'FAIL')." $l $g\n"; $ok = $ok && $g === $w; };
$chk($s->detectChanges([$r('A'), $r('B'), $r('C')], 1), ['new' => 3, 'removed' => 0], 'first fetch');
$chk($s->detectChanges([$r('A'), $r('B'), $r('C')], 1), ['new' => 0, 'removed' => 0], 'same list');
$chk($s->detectChanges([$r('a'), $r('C'), $r('D')], 1), ['new' => 1, 'removed' => 1], 'B gone, D new, case-insensitive');
$chk($s->detectChanges([$r('X')], 2), ['new' => 1, 'removed' => 0], 'other vendor separate');
$chk($s->detectChanges([], 1), ['new' => 0, 'removed' => 3], 'empty feed reported');
$chk($s->detectChanges([$r('A'), $r('C'), $r('D')], 1), ['new' => 0, 'removed' => 0], 'snapshot kept after empty feed');
exit($ok ? 0 : 1);
