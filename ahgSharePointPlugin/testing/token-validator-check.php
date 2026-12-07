<?php

/**
 * Offline check for GraphTokenValidatorService (audit X07).
 *
 *   php ahgSharePointPlugin/testing/token-validator-check.php [/path/to/atom-framework]
 *
 * Uses an in-memory SQLite database and a locally generated RSA key placed in
 * the JWKS cache, so no network call is made. Exit code 0 = all cases pass.
 */

$framework = $argv[1] ?? '/usr/share/nginx/archive/atom-framework';
require $framework.'/vendor/autoload.php';
require __DIR__.'/../lib/Repositories/SharePointTenantRepository.php';
require __DIR__.'/../lib/Services/GraphTokenValidatorService.php';

use Firebase\JWT\JWT;
use Illuminate\Database\Capsule\Manager as DB;

$db = new DB();
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
$db->setAsGlobal();
DB::schema()->create('ahg_settings', function ($t) {
    $t->increments('id');
    $t->string('setting_group');
    $t->string('setting_key');
    $t->text('setting_value')->nullable();
});
DB::schema()->create('sharepoint_tenant', function ($t) {
    $t->increments('id');
    $t->string('tenant_id');
    $t->string('client_id');
    $t->string('status');
});

$tid = '11111111-2222-3333-4444-555555555555';
$api = '66666666-7777-8888-9999-000000000000';
$spfx = '08e18876-6177-487e-b8b5-cf950c1e598c';
DB::table('sharepoint_tenant')->insert(['id' => 1, 'tenant_id' => $tid, 'client_id' => $api, 'status' => 'active']);
DB::table('sharepoint_tenant')->insert(['id' => 2, 'tenant_id' => $tid, 'client_id' => $api, 'status' => 'disabled']);

$key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
$d = openssl_pkey_get_details($key)['rsa'];
$b64 = static fn ($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
$jwks = ['keys' => [['kty' => 'RSA', 'kid' => 'k1', 'use' => 'sig', 'n' => $b64($d['n']), 'e' => $b64($d['e'])]]];
DB::table('ahg_settings')->insert(['setting_group' => 'sharepoint_runtime', 'setting_key' => "sharepoint_jwks_{$tid}", 'setting_value' => json_encode(['fetched_at' => time(), 'jwks' => $jwks])]);
openssl_pkey_export($key, $pem);

$good = [
    'iss' => "https://login.microsoftonline.com/{$tid}/v2.0", 'ver' => '2.0', 'tid' => $tid, 'aud' => $api,
    'azp' => $spfx, 'scp' => 'user_impersonation', 'oid' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
    'sub' => 's', 'exp' => time() + 600, 'nbf' => time() - 10,
];
$sign = static fn (array $c) => JWT::encode($c, $pem, 'RS256', 'k1');

$v = new \AtomExtensions\SharePoint\Services\GraphTokenValidatorService(new \AtomExtensions\SharePoint\Repositories\SharePointTenantRepository());
$cases = [
    'valid v2 token' => [$good, 1, true],
    'valid v1 token' => [['ver' => '1.0', 'iss' => "https://sts.windows.net/{$tid}/", 'aud' => "api://{$api}", 'appid' => $spfx, 'azp' => null] + $good, 1, true],
    'disabled tenant' => [$good, 2, false],
    'unknown tenant' => [$good, 9, false],
    'wrong tid' => [['tid' => '99999999-2222-3333-4444-555555555555'] + $good, 1, false],
    'wrong issuer' => [['iss' => 'https://evil.example/v2.0'] + $good, 1, false],
    'wrong audience' => [['aud' => 'api://other'] + $good, 1, false],
    'missing scope' => [['scp' => 'Files.Read'] + $good, 1, false],
    'app-only token' => [['scp' => null, 'roles' => ['x'], 'idtyp' => 'app'] + $good, 1, false],
    'client app not allowed' => [['azp' => 'ffffffff-ffff-ffff-ffff-ffffffffffff'] + $good, 1, false],
    'missing oid' => [['oid' => null] + $good, 1, false],
    'missing exp' => [['exp' => null] + $good, 1, false],
    'expired' => [['exp' => time() - 3600] + $good, 1, false],
    'not yet valid' => [['nbf' => time() + 3600] + $good, 1, false],
];

$fail = 0;
foreach ($cases as $name => [$claims, $tenant, $expectOk]) {
    $token = $sign(array_filter($claims, static fn ($x) => null !== $x));
    try {
        $v->validate($token, $tenant);
        $ok = true;
        $why = '';
    } catch (\Throwable $e) {
        $ok = false;
        $why = $e->getMessage();
    }
    $pass = $ok === $expectOk;
    $fail += $pass ? 0 : 1;
    printf("%s  %-24s %s\n", $pass ? 'PASS' : 'FAIL', $name, $why);
}
$tampered = $sign($good).'x';
try {
    $v->validate($tampered, 1);
    echo "FAIL  bad signature accepted\n";
    ++$fail;
} catch (\Throwable $e) {
    echo "PASS  bad signature            {$e->getMessage()}\n";
}

exit($fail > 0 ? 1 : 0);
