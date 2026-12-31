<?php
// Tenant upload folder check (#284). No database: php testing/tenant-uploads-check.php
require dirname(__DIR__).'/lib/Services/TenantUploads.php';
use AhgMultiTenant\Services\TenantUploads as U;

$fail = 0;
$eq = function ($got, $want, string $what) use (&$fail) { $c = $got === $want; echo ($c ? 'PASS ' : 'FAIL ').$what.($c ? '' : ' got '.var_export($got, true))."\n"; $fail += $c ? 0 : 1; };

$eq(U::targetPath('/uploads/r/tenant-a/1/2/3/abc/', 'tenant-a'), null, 'already in the tenant folder');
$eq(U::targetPath('/uploads/r/null/1/2/3/abc/', 'tenant-a'), '/uploads/r/tenant-a/1/2/3/abc/', 'r/null moves to the tenant folder');
$eq(U::targetPath('/uploads/r/tenant-b/1/2/3/abc/', 'tenant-a'), '/uploads/r/tenant-a/1/2/3/abc/', 'other tenant folder moves');
$eq(U::targetPath('/uploads/other/abc/', 'tenant-a'), null, 'not a base upload path: left alone');
$eq(U::targetPath('/uploads/r/x/abc/', '../etc'), null, 'unsafe slug refused');
$eq(U::targetPath('/uploads/r/x/abc/', ''), null, 'empty slug refused');

echo $fail ? "$fail failed\n" : "all passed\n";
exit($fail ? 1 : 0);
