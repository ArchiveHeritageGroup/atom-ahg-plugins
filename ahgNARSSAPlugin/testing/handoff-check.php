<?php
// Shared-storage hand-off check (#287, 0.4.0): php testing/handoff-check.php
// No site database and no Symfony: an in-memory SQLite database and small stand-ins
// for the settings service, sfConfig and Propel. Needs atom-framework's vendor folder
// (set ATOM_FRAMEWORK if it is not next to atom-ahg-plugins).
namespace AtomExtensions\Services {
    class AhgSettingsService
    {
        public static array $v = [];

        public static function get($k, $d = null)
        {
            return self::$v[$k] ?? $d;
        }

        public static function getBool($k, $d = false)
        {
            return (bool) (self::$v[$k] ?? $d);
        }
    }
}

namespace {
    class sfConfig
    {
        public static array $v = [];

        public static function get($k, $d = null)
        {
            return self::$v[$k] ?? $d;
        }
    }

    class Propel
    {
        public static function getConnection()
        {
            return new class() {
                public function isInTransaction()
                {
                    return false;
                }
            };
        }
    }

    $fw = getenv('ATOM_FRAMEWORK') ?: '';
    foreach ([$fw, dirname(__DIR__, 3).'/atom-framework', '/usr/share/nginx/archive/atom-framework'] as $c) {
        if ($c && is_file("$c/vendor/autoload.php")) {
            require "$c/vendor/autoload.php";

            break;
        }
    }
    if (!class_exists(\Illuminate\Database\Capsule\Manager::class) || !extension_loaded('pdo_sqlite')) {
        echo "SKIP: needs atom-framework/vendor and pdo_sqlite\n";
        exit(0);
    }
    require dirname(__DIR__).'/lib/Services/DisposalService.php';

    use AhgNARSSA\Services\DisposalService as S;
    use AtomExtensions\Services\AhgSettingsService as Settings;
    use Illuminate\Database\Capsule\Manager as DB;

    $t = sys_get_temp_dir().'/narssa-handoff-'.getmypid();
    mkdir("$t/nas/repo/a", 0777, true);
    mkdir("$t/web/uploads", 0777, true);
    symlink("$t/nas", "$t/web/uploads/r");
    $master = "$t/nas/repo/a/master.tif";
    file_put_contents($master, 'original');
    sfConfig::$v = ['sf_web_dir' => "$t/web", 'sf_upload_dir' => "$t/web/uploads", 'sf_root_dir' => "$t/web"];

    $db = new DB();
    $db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
    $db->setAsGlobal();
    foreach ([
        'CREATE TABLE narssa_manifest (id INTEGER PRIMARY KEY, manifest_number TEXT, title TEXT, action_type TEXT, status TEXT, list_sha256 TEXT, authority_number TEXT, authority_date TEXT, submitted_by INT, replied_by INT, closed_at TEXT)',
        "CREATE TABLE narssa_manifest_item (id INTEGER PRIMARY KEY, manifest_id INT, information_object_id INT, reference TEXT, title TEXT, dates TEXT, schedule_code TEXT, decision TEXT, disposal_status TEXT DEFAULT 'none', disposal_error TEXT, disposed_by INT, disposed_at TEXT, updated_at TEXT)",
        'CREATE TABLE narssa_disposal_stub (id INTEGER PRIMARY KEY, information_object_id INT, manifest_id INT, manifest_item_id INT, files TEXT, status TEXT)',
        'CREATE TABLE narssa_disposal_handoff (id INTEGER PRIMARY KEY, manifest_id INT, manifest_item_id INT UNIQUE, information_object_id INT, status TEXT, owner_id INT, requested_by INT, requested_at TEXT, confirmed_files TEXT, decided_by INT, decided_at TEXT, reason TEXT, updated_at TEXT)',
        'CREATE TABLE information_object (id INTEGER PRIMARY KEY, lft INT, rgt INT)',
        'CREATE TABLE digital_object (id INTEGER PRIMARY KEY, object_id INT, parent_id INT, path TEXT, name TEXT, checksum TEXT, byte_size INT)',
        'CREATE TABLE user (id INTEGER PRIMARY KEY, username TEXT)',
        'CREATE TABLE ahg_audit_log (id INTEGER PRIMARY KEY, uuid TEXT, action TEXT, entity_type TEXT, entity_id INT, user_id INT, new_values TEXT, created_at TEXT)',
    ] as $sql) {
        DB::statement($sql);
    }
    // admin1 submitted, admin2 recorded the reply, admin3 disposes, owner 7 owns the NAS.
    DB::table('user')->insert([['id' => 3, 'username' => 'admin3'], ['id' => 7, 'username' => 'nasowner']]);
    DB::table('information_object')->insert(['id' => 100, 'lft' => 10, 'rgt' => 11]);
    DB::table('digital_object')->insert(['id' => 1, 'object_id' => 100, 'path' => '/uploads/r/repo/a/', 'name' => 'master.tif', 'byte_size' => 8]);
    DB::table('narssa_manifest')->insert(['id' => 1, 'manifest_number' => 'DM-2026-0001', 'title' => 't', 'action_type' => 'destroy', 'status' => 'replied',
        'authority_number' => 'A1', 'authority_date' => '2026-12-01', 'submitted_by' => 1, 'replied_by' => 2]);
    DB::table('narssa_manifest_item')->insert(['id' => 1, 'manifest_id' => 1, 'information_object_id' => 100, 'reference' => 'R1', 'title' => 'Item', 'decision' => 'approved']);

    $svc = new S();
    DB::table('narssa_manifest')->where('id', 1)->update(['list_sha256' => $svc->listHash(1)]);
    Settings::$v = ['narssa_shared_storage_paths' => "$t/nas"];

    $fail = 0;
    $ok = function (bool $c, string $what) use (&$fail) { echo ($c ? 'PASS ' : 'FAIL ').$what."\n"; $fail += $c ? 0 : 1; };
    $item = fn () => DB::table('narssa_manifest_item')->where('id', 1)->first();
    $ho = fn () => DB::table('narssa_disposal_handoff')->where('manifest_item_id', 1)->first();
    $logged = fn (string $a) => DB::table('ahg_audit_log')->where('action', $a)->exists();
    $throws = function (callable $f, string $needle) { try { $f(); } catch (\RuntimeException $e) { return false !== stripos($e->getMessage(), $needle); } return false; };
    $dispose = fn () => $svc->dispose(1, ['method' => 'secure_wipe'], 3);
    $reset = fn () => DB::table('narssa_manifest_item')->where('id', 1)->update(['disposal_status' => 'none', 'disposal_error' => null]);

    // Mode: refuse is the default; anything but "handoff" is refuse.
    $ok('refuse' === $svc->sharedMode(), 'mode: refuse when nothing is set');
    $ok('refuse' === S::mode('Handoff ') && 'refuse' === S::mode('') && 'handoff' === S::mode('handoff'), 'mode: only the exact value "handoff" switches it on');

    // Refuse mode: unchanged behaviour.
    $r = $dispose();
    $ok(1 === $r['failed'] && 0 === $r['awaiting'] && 'failed' === $item()->disposal_status && false !== strpos($item()->disposal_error, 'Refused'), 'refuse mode: item refused as before');
    $ok(!$ho() && $logged('narssa_disposal_refused_shared_storage') && is_file($master), 'refuse mode: no hand-off, refusal logged, file kept');

    // Hand-off without an owner: still nothing deleted.
    Settings::$v['narssa_shared_storage_mode'] = 'handoff';
    $reset();
    $dispose();
    $ok('failed' === $item()->disposal_status && false !== stripos($item()->disposal_error, 'no shared-storage owner') && is_file($master), 'hand-off with no owner chosen: refused, file kept');

    // Hand-off: request goes to the owner, nothing deleted.
    Settings::$v['narssa_shared_storage_owner'] = '7';
    $reset();
    $r = $dispose();
    $ok(1 === $r['awaiting'] && 0 === $r['failed'] && 'awaiting_owner' === $item()->disposal_status, 'hand-off: item waits for the owner, not a failure');
    $ok('awaiting' === $ho()->status && 7 === (int) $ho()->owner_id && $logged('narssa_disposal_handoff_requested') && is_file($master), 'hand-off: request stored and logged, file kept');
    $ok('replied' === DB::table('narssa_manifest')->where('id', 1)->value('status'), 'hand-off: manifest stays open while the item waits');
    $ok(1 === count($svc->handoffs()), 'owner page lists the waiting item');

    // Only the named owner confirms.
    $files = $svc->handoffFiles(100);
    $ok(1 === count($files) && hash('sha256', 'original') === $files[0]['sha256'] && 8 === $files[0]['bytes'] && $files[0]['shared'], 'owner page shows real path, SHA-256, size and shared flag');
    $d = S::digest($files);
    $hid = (int) $ho()->id;
    $ok(!S::mayConfirm(3, 7) && !S::mayConfirm(0, 0) && S::mayConfirm(7, 7), 'mayConfirm: owner only, never when no owner is set');
    $ok($throws(fn () => $svc->confirmHandoff($hid, $d, 3), 'Only the shared-storage owner'), 'an administrator who is not the owner cannot confirm');
    $ok($throws(fn () => $svc->declineHandoff($hid, 'no', 3), 'Only the shared-storage owner'), 'an administrator who is not the owner cannot decline');
    $ok($throws(fn () => $svc->confirmHandoff($hid, str_repeat('0', 64), 7), 'changed since this page was opened'), 'confirm with a stale page is refused');
    $svc->confirmHandoff($hid, $d, 7);
    $c = json_decode($ho()->confirmed_files, true);
    $ok('confirmed' === $ho()->status && 7 === (int) $ho()->decided_by && $ho()->decided_at && hash('sha256', 'original') === $c[0]['sha256'], 'confirm: who, when and the checksums are stored');
    $ok('none' === $item()->disposal_status && $logged('narssa_disposal_handoff_confirmed'), 'confirm: item released for disposal, logged');

    // Files change after confirmation: refused, nothing deleted.
    file_put_contents($master, 'tampered');
    $r = $dispose();
    $ok(1 === $r['failed'] && false !== strpos($item()->disposal_error, 'files changed after confirmation') && 'changed' === $ho()->status, 'checksum mismatch: item refused, hand-off marked changed');
    $ok(is_file($master) && 'tampered' === file_get_contents($master) && $logged('narssa_disposal_refused_files_changed') && !DB::table('narssa_disposal_stub')->exists(), 'checksum mismatch: file kept, no stub, logged');

    // Pure comparison: added and missing files refuse too.
    $one = S::hashFiles([['file' => $master]]);
    file_put_contents("$t/nas/repo/a/extra.jpg", 'x');
    $two = S::hashFiles([['file' => $master], ['file' => "$t/nas/repo/a/extra.jpg"]]);
    $ok(null === S::filesChanged($one, $one), 'same files: no change');
    $ok(false !== strpos((string) S::filesChanged($one, $two), 'added:'), 'added file is a change');
    $ok(false !== strpos((string) S::filesChanged($two, $one), 'missing:'), 'missing file is a change');
    unlink("$t/nas/repo/a/extra.jpg");
    $ok(false !== strpos((string) S::filesChanged($two, S::hashFiles([['file' => $master], ['file' => "$t/nas/repo/a/extra.jpg"]])), 'missing:'), 'file deleted from disk after confirmation is a change');
    $ok(null === S::filesChanged($two, $one, true), 'resumed run that already began deleting: missing files allowed');

    // Added file end to end: a second digital object appears after confirmation.
    $reset();
    $dispose(); // a fresh request after the change
    $ok('awaiting' === $ho()->status && 'awaiting_owner' === $item()->disposal_status, 'next run after a change asks the owner afresh');
    $svc->confirmHandoff((int) $ho()->id, S::digest($svc->handoffFiles(100)), 7);
    file_put_contents("$t/nas/repo/a/added.jpg", 'y');
    DB::table('digital_object')->insert(['id' => 2, 'object_id' => 100, 'path' => '/uploads/r/repo/a/', 'name' => 'added.jpg', 'byte_size' => 1]);
    $dispose();
    $ok(false !== strpos($item()->disposal_error, 'files changed after confirmation') && false !== strpos($item()->disposal_error, 'added:') && is_file("$t/nas/repo/a/added.jpg"), 'added file after confirmation: refused, nothing deleted');

    // Decline: the item is withheld with the owner's reason.
    $reset();
    $dispose();
    $hid = (int) $ho()->id;
    $ok($throws(fn () => $svc->declineHandoff($hid, '  ', 7), 'reason'), 'decline needs a reason');
    $svc->declineHandoff($hid, 'Still used by the museum system', 7);
    $ok('withheld' === $item()->disposal_status && false !== strpos($item()->disposal_error, 'Still used by the museum system') && 'declined' === $ho()->status, 'decline: item withheld with the owner\'s reason');
    $ok($logged('narssa_disposal_handoff_declined') && $logged('narssa_disposal_withheld') && 'closed' === DB::table('narssa_manifest')->where('id', 1)->value('status'), 'decline: logged, manifest closes');
    $ok(is_file($master) && is_file("$t/nas/repo/a/added.jpg"), 'decline: files kept');
    $ok($throws(fn () => $svc->confirmHandoff($hid, $d, 7), 'no longer waiting'), 'a declined request cannot be confirmed afterwards');

    exec('rm -rf '.escapeshellarg($t));
    echo $fail ? "$fail failed\n" : "all passed\n";
    exit($fail ? 1 : 0);
}
