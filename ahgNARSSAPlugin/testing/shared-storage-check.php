<?php
// Shared storage refusal check (#287). No database: php testing/shared-storage-check.php
// A web root whose uploads/r is a symlink to a "NAS" folder; files there must be refused.
require dirname(__DIR__).'/lib/Services/DisposalService.php';
use AhgNARSSA\Services\DisposalService as S;

$t = sys_get_temp_dir().'/narssa-check-'.getmypid();
mkdir("$t/nas/repo/a", 0777, true);
mkdir("$t/web/uploads", 0777, true);
mkdir("$t/private", 0777, true);
symlink("$t/nas", "$t/web/uploads/r");
file_put_contents("$t/nas/repo/a/master.tif", 'x');
file_put_contents("$t/private/own.txt", 'x');

$fail = 0;
$ok = function (bool $c, string $what) use (&$fail) { echo ($c ? 'PASS ' : 'FAIL ').$what."\n"; $fail += $c ? 0 : 1; };

$paths = S::parsePaths("$t/nas/\n\n  relative/ignored\n$t/nas\n");
$ok($paths === [realpath("$t/nas")], 'paths: absolute only, resolved, de-duplicated');
$ok([] === S::parsePaths(''), 'empty setting: no shared paths');

$files = [['file' => "$t/web/uploads/r/repo/a/master.tif"], ['file' => "$t/private/own.txt"], ['file' => "$t/web/uploads/r/repo/a/gone_142.jpg"]];
$hit = S::onShared($files, $paths);
$ok(in_array("$t/web/uploads/r/repo/a/master.tif", $hit, true), 'file reached through the uploads/r symlink is refused');
$ok(in_array("$t/web/uploads/r/repo/a/gone_142.jpg", $hit, true), 'missing derivative in a shared folder is still refused');
$ok(!in_array("$t/private/own.txt", $hit, true), 'file outside the shared paths is allowed');
$ok([] === S::onShared($files, []), 'no shared paths: nothing refused');
$ok([] === S::onShared([['file' => "$t/nasty/x"]], [realpath("$t/nas")]), 'prefix without a slash boundary is not a match');

exec('rm -rf '.escapeshellarg($t));
echo $fail ? "$fail failed\n" : "all passed\n";
exit($fail ? 1 : 0);
