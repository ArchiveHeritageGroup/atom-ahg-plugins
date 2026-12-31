<?php

/**
 * Offline check for the #282 screens: tenant create validation, dashboard
 * counts and the subscription grouping. In-memory SQLite, no network.
 *
 *   php ahgSharePointPlugin/testing/screens-check.php [/path/to/atom-framework]
 *
 * Exit code 0 = all cases pass.
 */

$framework = $argv[1] ?? '/usr/share/nginx/archive/atom-framework';
require $framework.'/vendor/autoload.php';
require __DIR__.'/../lib/Repositories/SharePointTenantRepository.php';
require __DIR__.'/../lib/Repositories/SharePointDriveRepository.php';
require __DIR__.'/../lib/Repositories/SharePointSubscriptionRepository.php';

use AtomExtensions\SharePoint\Repositories\SharePointDriveRepository as Drives;
use AtomExtensions\SharePoint\Repositories\SharePointSubscriptionRepository as Subs;
use AtomExtensions\SharePoint\Repositories\SharePointTenantRepository as Tenants;
use Illuminate\Database\Capsule\Manager as DB;

$fail = 0;
function check(string $label, bool $ok): void
{
    global $fail;
    echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
    if (!$ok) {
        $fail++;
    }
}

// ---- tenant create validation ----
$row = ['name' => 'Test', 'tenant_id' => 't', 'client_id' => 'c'];
$p = Tenants::prepareCreate($row);
check('client state created when absent', 32 === strlen($p['webhook_client_state']) && ctype_xdigit($p['webhook_client_state']));
check('secret ref defaulted', '' === $p['client_secret_ref']);
check('given client state kept', 'abc' === Tenants::prepareCreate($row + ['webhook_client_state' => 'abc'])['webhook_client_state']);
check('blank client state replaced', 32 === strlen(Tenants::prepareCreate($row + ['webhook_client_state' => ' '])['webhook_client_state']));
check('plaintext secret dropped', !array_key_exists('client_secret', Tenants::prepareCreate($row + ['client_secret' => 'S3cret!'])));
try {
    Tenants::prepareCreate(['name' => ' ', 'client_id' => 'c', 'client_secret' => 'S3cret!']);
    check('missing keys refused', false);
} catch (\InvalidArgumentException $e) {
    check('missing keys refused', str_contains($e->getMessage(), 'name') && str_contains($e->getMessage(), 'tenant_id'));
    check('error never carries the secret', !str_contains($e->getMessage(), 'S3cret'));
}

// ---- dashboard counts against a database ----
$db = new DB();
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
$db->setAsGlobal();
DB::schema()->create('sharepoint_tenant', function ($t) {
    $t->increments('id'); $t->string('name'); $t->string('tenant_id'); $t->string('client_id');
    $t->string('client_secret_ref'); $t->string('webhook_client_state'); $t->string('status')->default('active');
    $t->dateTime('last_token_at')->nullable(); $t->text('last_error')->nullable();
});
DB::schema()->create('sharepoint_drive', function ($t) {
    $t->increments('id'); $t->integer('tenant_id'); $t->string('site_title')->nullable(); $t->string('drive_name')->nullable(); $t->integer('ingest_enabled')->default(0);
});
DB::schema()->create('sharepoint_sync_state', function ($t) {
    $t->increments('id'); $t->integer('drive_id'); $t->string('last_status')->nullable();
});
DB::schema()->create('sharepoint_subscription', function ($t) {
    $t->increments('id'); $t->integer('drive_id'); $t->string('subscription_id'); $t->string('resource'); $t->string('change_type')->default('updated');
    $t->string('client_state'); $t->dateTime('expires_at'); $t->string('status')->default('active'); $t->dateTime('last_renewed_at')->nullable();
});

$a = (new Tenants())->create(['name' => 'Alpha', 'tenant_id' => 'ta', 'client_id' => 'ca']);
$b = (new Tenants())->create(['name' => 'Beta', 'tenant_id' => 'tb', 'client_id' => 'cb', 'status' => 'disabled', 'last_error' => 'x']);
check('create() stores a client state', 32 === strlen(DB::table('sharepoint_tenant')->where('id', $a)->value('webhook_client_state')));
DB::table('sharepoint_drive')->insert([
    ['id' => 1, 'tenant_id' => $a, 'site_title' => 'Site', 'drive_name' => 'Docs', 'ingest_enabled' => 1],
    ['id' => 2, 'tenant_id' => $a, 'site_title' => 'Site', 'drive_name' => 'Photos', 'ingest_enabled' => 0],
    ['id' => 3, 'tenant_id' => $b, 'site_title' => 'B', 'drive_name' => 'Lib', 'ingest_enabled' => 1],
]);
DB::table('sharepoint_sync_state')->insert([['drive_id' => 1, 'last_status' => 'ok'], ['drive_id' => 3, 'last_status' => 'error']]);
$now = strtotime('2026-12-31 12:00:00');
DB::table('sharepoint_subscription')->insert([
    ['drive_id' => 1, 'subscription_id' => 's1', 'resource' => '/drives/1/root', 'client_state' => 'SECRETSTATE', 'expires_at' => '2027-01-02 12:00:00'],
    ['drive_id' => 1, 'subscription_id' => 's2', 'resource' => '/sites/x/lists/y', 'client_state' => 'SECRETSTATE', 'expires_at' => '2026-12-31 18:00:00'],
    ['drive_id' => 3, 'subscription_id' => 's3', 'resource' => '/drives/3/root', 'client_state' => 'SECRETSTATE', 'expires_at' => '2026-12-30 12:00:00'],
]);

$c = (new Drives())->dashboardCounts($now);
check('tenant total', 2 === $c['totals']['tenants']);
check('tenants by status', 1 === $c['totals']['tenants_by_status']['active'] && 1 === $c['totals']['tenants_by_status']['disabled']);
check('drive totals', 3 === $c['totals']['drives'] && 2 === $c['totals']['ingest_enabled']);
check('sync totals', 1 === $c['totals']['sync']['ok'] && 1 === $c['totals']['sync']['error'] && 1 === $c['totals']['sync']['never']);
$alpha = $c['tenants'][0];
check('per tenant drives', 'Alpha' === $alpha['name'] && 2 === $alpha['drives'] && 1 === $alpha['ingest_enabled'] && 1 === $alpha['sync']['never']);
check('per tenant error flag', true === $c['tenants'][1]['has_error'] && false === $alpha['has_error']);
check('subscriptions active + expiring', 3 === $c['subscriptions']['active'] && 2 === $c['subscriptions']['expiring_24h']);

$g = (new Subs())->groupedByDrive($now);
check('two drive groups', 2 === count($g));
check('expired drive first', 3 === $g[0]['drive_id'] && 'expired' === $g[0]['subscriptions'][0]['state']);
check('drive labels joined', 'Docs' === $g[1]['drive'] && 'Alpha' === $g[1]['tenant']);
check('due vs ok', 'ok' === $g[1]['subscriptions'][1]['state'] && 'due' === $g[1]['subscriptions'][0]['state']);
check('client state never returned', !str_contains(json_encode($g), 'SECRETSTATE'));
check('duration days', '2 d 0 h' === Subs::duration(172800));
check('duration hours', '6 h 0 min' === Subs::duration(-21600));
check('duration minutes', '1 min' === Subs::duration(5));

echo $fail ? "{$fail} FAILED".PHP_EOL : 'ALL PASS'.PHP_EOL;
exit($fail ? 1 : 0);
