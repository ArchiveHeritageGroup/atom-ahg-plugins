<?php

/**
 * One connection for several emails, and emails a busy server refuses are tried again.
 *
 *   php ahgCorePlugin/tests/email_queue_test.php /path/to/atom-framework/vendor/autoload.php
 *
 * Uses a fake mail server on localhost and an in-memory database; nothing leaves the machine.
 */
if ('server' === ($argv[1] ?? '')) {
    // Says the one line in $mode instead of a greeting, unless $mode is "ok"
    [, , $port, $mode, $log] = $argv;
    $s = stream_socket_server("tcp://127.0.0.1:$port");
    while ($c = @stream_socket_accept($s, 60)) {
        file_put_contents($log, "CONNECT\n", FILE_APPEND);
        if ('ok' !== $m = trim(file_get_contents($mode))) {
            fwrite($c, "$m\r\n"); fclose($c); continue;
        }
        fwrite($c, "220 fake\r\n"); $data = false;
        while (false !== $l = fgets($c)) {
            $l = rtrim($l);
            if ($data) { file_put_contents($log.'.mail', "$l\n", FILE_APPEND); if ('.' === $l) { $data = false; fwrite($c, "250 ok\r\n"); } continue; }
            if (0 === stripos($l, 'RCPT')) {
                file_put_contents($log, "$l\n", FILE_APPEND);
                fwrite($c, str_contains($l, 'nobody@') ? "550 5.1.1 No such user\r\n" : "250 ok\r\n"); continue;
            }
            if ('DATA' === strtoupper($l)) { $data = true; fwrite($c, "354 go\r\n"); continue; }
            fwrite($c, "250 ok\r\n");
            if ('QUIT' === strtoupper($l)) { break; }
        }
        fclose($c);
    }
    exit;
}

// Needs atom-framework's vendor/autoload.php (Laravel database, mailer). The GitHub
// Tests workflow runs suites with no framework checked out, so skip there.
if (empty($argv[1]) || !is_file($argv[1])) {
    echo "SKIP  email queue: needs the path to atom-framework/vendor/autoload.php\n";
    exit(0);
}
require $argv[1];
if (!class_exists('sfConfig')) { class sfConfig { public static function get($k, $d = null) { return $d; } } }
require __DIR__.'/../lib/Services/EmailService.php';

use AhgCore\Services\EmailService as E;
use Illuminate\Database\Capsule\Manager as DB;

$db = new DB();
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
$db->setAsGlobal();
DB::statement('CREATE TABLE email_setting (setting_key TEXT, setting_value TEXT)');
$port = random_int(20000, 40000);
foreach (['smtp_enabled' => 1, 'smtp_host' => '127.0.0.1', 'smtp_port' => $port, 'smtp_encryption' => '', 'smtp_from_email' => 'site@example.org', 'smtp_from_name' => 'Site'] as $k => $v) {
    DB::table('email_setting')->insert(['setting_key' => $k, 'setting_value' => $v]);
}
$mode = tempnam(sys_get_temp_dir(), 'm'); $log = tempnam(sys_get_temp_dir(), 'l');
ini_set('error_log', '/dev/null');
$p = proc_open([PHP_BINARY, __FILE__, 'server', $port, $mode, $log], [], $pipes);
usleep(400000);

$bad = 0;
$check = function (string $what, $got, $want) use (&$bad) {
    $ok = $got === $want; $bad += $ok ? 0 : 1;
    echo ($ok ? '  PASS  ' : '  FAIL  ').$what.($ok ? '' : ' - got '.var_export($got, true))."\n";
};
$to = function (string $m) use ($mode, $log) { file_put_contents($mode, $m); file_put_contents($log, ''); E::reset(); };
$seen = fn (string $w) => substr_count(file_get_contents($log), $w);
$busy = '421 4.3.2 Connection rate limit exceeded.';

$to('ok');
$check('three staff and a requester are sent', E::send('a@x.org, b@x.org, c@x.org', 'S', 'B') && E::send('d@x.org', 'S2', 'B'), true);
$check('over one connection', [$seen('CONNECT'), $seen('RCPT')], [1, 4]);

$to($busy);
$check('without the queue table a refusal is a failure', E::send('a@x.org', 'S', 'B'), false);
$check('the test button shows the reason', str_contains(E::testConnection('a@x.org')['message'], 'rate limit exceeded'), true);

DB::statement('CREATE TABLE email_queue (id INTEGER PRIMARY KEY, recipient TEXT, reply_to TEXT, subject TEXT, body TEXT, attempts INTEGER DEFAULT 0, last_error TEXT, next_try_at TEXT, created_at TEXT)');
$to($busy);
$check('a refused email waits', E::send('a@x.org, b@x.org', 'S', 'B', ['reply_to' => 'r@x.org']), true);
$check('after a single connection', [$seen('CONNECT'), DB::table('email_queue')->count()], [1, 2]);
$check('not before it is due', E::retryWaiting(), 0);
$due = fn () => DB::table('email_queue')->update(['next_try_at' => '2000-01-01 00:00:00']);
$due(); $to($busy); E::retryWaiting();
$check('still busy: one connection, both put back', [$seen('CONNECT'), DB::table('email_queue')->where('next_try_at', '>', gmdate('Y-m-d H:i:s'))->count()], [1, 2]);
$due(); $to('ok');
$check('server back: both sent and removed', [E::retryWaiting(), $seen('CONNECT'), DB::table('email_queue')->count()], [2, 1, 0]);

$to('ok');
$check('an address that does not exist fails at once', [E::send('nobody@x.org', 'S', 'B'), DB::table('email_queue')->count()], [false, 0]);
$check('and does not stop the next email', E::send('a@x.org', 'S', 'B'), true);

$to($busy); E::send('a@x.org', 'S', 'B');
for ($i = 0; $i < 12; ++$i) { $due(); $to($busy); E::retryWaiting(); }
$check('given up in the end', DB::table('email_queue')->count(), 0);

$to('ok'); file_put_contents($log.'.mail', '');
E::send('a@x.org', 'S', 'plain words', ['html' => '<p>web words</p>', 'attachments' => [['name' => 'r.csv', 'mime' => 'text/csv', 'data' => 'x,y']]]);
$m = file_get_contents($log.'.mail');
$check('web page, plain text and file all arrive', [str_contains($m, 'plain words'), str_contains($m, '<p>web words</p>'), str_contains($m, 'r.csv'), str_contains($m, base64_encode('x,y'))], [true, true, true, true]);
file_put_contents($log.'.mail', ''); E::send('a@x.org', 'S', 'next');
$m = file_get_contents($log.'.mail');
$check('the next email is plain, without the file', [str_contains($m, 'text/plain'), str_contains($m, 'html'), str_contains($m, 'r.csv')], [true, false, false]);
$to($busy);
$check('an email with a file is not queued', [E::send('a@x.org', 'S', 'B', ['attachments' => [['name' => 'r', 'data' => 'x']]]), DB::table('email_queue')->count()], [false, 0]);

@unlink($log.'.mail');
proc_terminate($p); unlink($mode); unlink($log);
exit($bad ? 1 : 0);
