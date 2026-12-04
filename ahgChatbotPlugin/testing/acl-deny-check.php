<?php
/**
 * Ask the Archive - AtoM permission (ACL) check (security review finding 5,
 * 3 Dec 2026).
 *
 * The visibility check only ever tested publication and the AHG restrictions,
 * so a record hidden by AtoM's own group or user permissions was never a case:
 * PSIS has no deny rows, and stock AtoM lets anonymous read everything
 * published. This check makes that case.
 *
 * How: it boots the application as a web request does (environment "prod", so
 * ACL is enforced; the CLI environment skips ACL), as an anonymous visitor.
 * It picks a published record the visitor can read, adds a deny rule for the
 * anonymous group INSIDE A TRANSACTION, checks that every chatbot path now
 * refuses it, and rolls back. Nothing is committed: if the process dies, MySQL
 * rolls the transaction back on disconnect. Only the table's auto-increment
 * counter moves.
 *
 * Do not run it with the php CLI (that is the "cli" environment, where ACL is
 * skipped, and booting the app as another user writes the cache with the wrong
 * owner). Run it with acl-deny-check.sh, which sends it to php-fpm as www-data.
 * nginx refuses direct .php requests, and the guard below refuses anything that
 * did not come through the runner.
 */
if (($_SERVER['AHG_ACL_CHECK'] ?? '') !== '1' || isset($_SERVER['HTTP_HOST']) || PHP_SAPI !== 'fpm-fcgi') {
    http_response_code(404);
    exit;
}
header('Content-Type: text/plain');

define('ATOM_ROOT', realpath(__DIR__.'/../../..'));
chdir(ATOM_ROOT);
require_once ATOM_ROOT.'/config/ProjectConfiguration.class.php';
$configuration = ProjectConfiguration::getApplicationConfiguration('qubit', 'prod', false);
sfContext::createInstance($configuration);

foreach (['ChatbotVectorIndex', 'ChatbotRetriever', 'ChatbotSiteInfo', 'ChatbotHelp', 'ChatbotService'] as $c) {
    if (!class_exists('AhgChatbotPlugin\\Services\\'.$c, false)) {
        require_once __DIR__.'/../lib/Services/'.$c.'.php';
    }
}

use AhgChatbotPlugin\Services\ChatbotRetriever as R;
use AtomExtensions\Services\RecordAccess as A;
use Illuminate\Database\Capsule\Manager as DB;

$fails = 0;
$check = function (bool $ok, string $what) use (&$fails) {
    echo ($ok ? 'PASS ' : 'FAIL ').$what."\n";
    $fails += $ok ? 0 : 1;
};
$canReadText = (new ReflectionMethod(R::class, 'canReadText'));
$collection = class_exists('CollectionChatbotService')
    || (is_file($f = ATOM_ROOT.'/atom-ahg-plugins/ahgAIPlugin/lib/Services/CollectionChatbotService.php') && require_once $f);

$check(!sfContext::getInstance()->getUser()->isAuthenticated(), 'running as an anonymous visitor');

// A published record the visitor can read now, with a reference copy (usage
// 141) they can open. Masters are usually closed to anonymous (stock AtoM
// grants anonymous read, readReference and readThumbnail only), so the file
// side is tested on the reference copy; file text follows the master.
$io = null;
$do = null;
$candidates = DB::table('status as s')
    ->join('digital_object as m', fn ($j) => $j->on('m.object_id', '=', 's.object_id')->whereNull('m.parent_id'))
    ->join('digital_object as d', fn ($j) => $j->on('d.parent_id', '=', 'm.id')->where('d.usage_id', 141))
    ->where('s.type_id', 158)->where('s.status_id', 160)->where('s.object_id', '>', 1)
    ->orderBy('s.object_id')->limit(300)->get(['s.object_id', 'd.id']);
foreach ($candidates as $c) {
    if (A::canReadRecord((int) $c->object_id) && A::canReadFile((int) $c->id)) {
        $io = (int) $c->object_id;
        $do = (int) $c->id;
        break;
    }
}
if (!$io) {
    echo "SKIP no published record with a reference copy the anonymous visitor can open\n";
    exit(0);
}
$slug = DB::table('slug')->where('object_id', $io)->value('slug');
$master = (int) DB::table('digital_object')->where('object_id', $io)->whereNull('parent_id')->value('id');
echo "Record {$io} ({$slug}), reference copy {$do}, master {$master}\n";

$aclRows = DB::table('acl_permission')->count();

$paths = function () use ($io, $do, $master, $slug, $canReadText, $collection) {
    $page = array_map(fn ($r) => (int) $r->id, R::retrieve('zzzqqq', 'en', null, $slug));

    return [
        'canReadRecord' => A::canReadRecord($io),
        'readableRecordIds' => A::readableRecordIds([$io]) === [$io],
        'canReadFile' => A::canReadFile($do),
        'chatbot visibleOnly' => R::visibleOnly([$io], null) === [$io],
        'chatbot page record' => in_array($io, $page, true),
        'chatbot file text follows the master' => $canReadText->invoke(null, $io) === A::canReadFile($master),
        'collection assistant' => $collection ? CollectionChatbotService::visibleOnly([(object) ['id' => $io]]) !== [] : null,
    ];
};

// 1. Control: with no deny rule, every path allows it.
foreach ($paths() as $what => $ok) {
    if (null !== $ok) {
        $check($ok, "{$what} allows the record with no deny rule");
    }
}
$textBefore = $canReadText->invoke(null, $io);
echo 'INFO file text for anonymous with no deny rule: '.($textBefore ? 'allowed' : 'refused (master closed to anonymous)')."\n";

$conn = Propel::getConnection();
$deny = function (string $action) use ($conn, $io) {
    QubitAcl::destruct();
    $conn->prepare('INSERT INTO acl_permission (group_id, object_id, action, grant_deny, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())')
        ->execute([QubitAclGroup::ANONYMOUS_ID, $io, $action, QubitAcl::DENY]);
};

$conn->beginTransaction();
try {
    // 2. Deny "read" to anonymous on this record: everything refuses.
    $deny('read');
    foreach ($paths() as $what => $ok) {
        if (null !== $ok && 'chatbot file text follows the master' !== $what) {
            $check(!$ok, "{$what} refuses the record when anonymous is denied read");
        }
    }
    $check(!$canReadText->invoke(null, $io), 'chatbot file text refused when anonymous is denied read');
} finally {
    $conn->rollBack();
}

$conn->beginTransaction();
try {
    // 3. Deny only "readReference": the description stays readable, the
    //    reference copy does not.
    $deny('readReference');
    $p = $paths();
    $check($p['canReadRecord'] && $p['chatbot visibleOnly'], 'description still readable when only the reference copy is denied');
    $check(!$p['canReadFile'], 'reference copy refused when anonymous is denied readReference');
} finally {
    $conn->rollBack();
}

// 4. Rolled back: the rule is gone and nothing was written.
QubitAcl::destruct();
$check(A::canReadRecord($io) && A::canReadFile($do), 'record and file readable again after rollback');
$check(DB::table('acl_permission')->count() === $aclRows, 'acl_permission row count unchanged');

echo $fails ? "\n{$fails} FAILED\n" : "\nAll checks passed\n";
