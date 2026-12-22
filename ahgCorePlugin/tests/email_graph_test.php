<?php

/**
 * Email through Microsoft 365 (Graph): token, message, retries and the waiting queue.
 *
 *   php ahgCorePlugin/tests/email_graph_test.php /path/to/atom-framework/vendor/autoload.php
 *
 * A stand-in for the framework's HTTP client answers in place of Microsoft and an
 * in-memory database holds the settings; nothing leaves the machine.
 */
namespace AtomFramework\Services {
    class HttpClientService
    {
        /** @var array<int, array{status:int, body?:string, headers?:array}> answers, in order */
        public static array $answers = [];
        public static array $calls = [];

        public static function post(string $url, ?string $body = null, array $headers = [], array $options = []): array
        {
            self::$calls[] = ['url' => $url, 'body' => (string) $body, 'headers' => $headers];
            $a = array_shift(self::$answers) ?? ['status' => 500];

            return $a + ['body' => '', 'headers' => [], 'error' => null];
        }
    }
}

namespace {
    if (empty($argv[1]) || !is_file($argv[1])) {
        echo "SKIP  email graph: needs the path to atom-framework/vendor/autoload.php\n";
        exit(0);
    }
    require $argv[1];
    if (!class_exists('sfConfig')) { class sfConfig { public static function get($k, $d = null) { return $d; } } }
    require __DIR__.'/../lib/Services/EmailService.php';

    use AhgCore\Services\EmailService as E;
    use AtomFramework\Services\HttpClientService as H;
    use Illuminate\Database\Capsule\Manager as DB;

    $db = new DB();
    $db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
    $db->setAsGlobal();
    DB::statement('CREATE TABLE email_setting (setting_key TEXT, setting_value TEXT)');
    DB::statement('CREATE TABLE email_queue (id INTEGER PRIMARY KEY, recipient TEXT, reply_to TEXT, subject TEXT, body TEXT, attempts INTEGER DEFAULT 0, last_error TEXT, next_try_at TEXT, created_at TEXT)');
    foreach (['smtp_enabled' => 1, 'mail_transport' => 'graph', 'graph_tenant_id' => 'tenant-1', 'graph_client_id' => 'client-1',
        'graph_client_secret' => 'secret-1', 'graph_sender' => 'archive@example.org', 'smtp_from_name' => 'The Archive'] as $k => $v) {
        DB::table('email_setting')->insert(['setting_key' => $k, 'setting_value' => $v]);
    }
    ini_set('error_log', '/dev/null');

    $bad = 0;
    $check = function (string $what, $got, $want) use (&$bad) {
        $ok = $got === $want; $bad += $ok ? 0 : 1;
        echo ($ok ? '  PASS  ' : '  FAIL  ').$what.($ok ? '' : ' - got '.var_export($got, true))."\n";
    };
    $token = ['status' => 200, 'body' => json_encode(['access_token' => 'tok-1', 'expires_in' => 3600])];
    $start = function (array $answers) { E::reset(); H::$answers = $answers; H::$calls = []; };

    $start([$token, ['status' => 202]]);
    $check('sent through Graph', E::send('a@x.org', 'Subject', 'Body', ['reply_to' => 'r@x.org']), true);
    [$t, $m] = H::$calls;
    parse_str($t['body'], $form);
    $check('token asked of the tenant with the secret', [str_contains($t['url'], '/tenant-1/oauth2/v2.0/token'), $form['client_secret'] ?? null, $form['grant_type'] ?? null], [true, 'secret-1', 'client_credentials']);
    $msg = json_decode($m['body'], true)['message'];
    $check('sent as the mailbox, with the token', [str_contains($m['url'], '/users/archive%40example.org/sendMail'), $m['headers']['Authorization']], [true, 'Bearer tok-1']);
    $check('to, reply-to, from name and text', [$msg['toRecipients'][0]['emailAddress']['address'], $msg['replyTo'][0]['emailAddress']['address'], $msg['from']['emailAddress']['name'], $msg['body']['content']], ['a@x.org', 'r@x.org', 'The Archive', 'Body']);

    H::$answers = [['status' => 202]]; H::$calls = [];
    $check('the token is used again', [E::send('b@x.org', 'S', 'B'), count(H::$calls)], [true, 1]);

    $start([$token, ['status' => 429, 'headers' => ['retry-after' => '1']], ['status' => 202]]);
    $check('throttled once, then sent', [E::send('a@x.org', 'S', 'B'), count(H::$calls)], [true, 3]);

    $start([$token, ['status' => 503], ]);
    $check('Graph down: the email waits', [E::send('a@x.org', 'Waits', 'B', ['reply_to' => 'r@x.org']), DB::table('email_queue')->count()], [true, 1]);
    $check('with the reason kept', str_contains((string) DB::table('email_queue')->value('last_error'), 'HTTP 503'), true);
    DB::table('email_queue')->update(['next_try_at' => '2000-01-01 00:00:00']);
    $start([$token, ['status' => 202]]);
    $check('Graph back: the waiting email is sent and removed', [E::retryWaiting(), DB::table('email_queue')->count()], [1, 0]);
    $check('still with its reply-to', json_decode(H::$calls[1]['body'], true)['message']['replyTo'][0]['emailAddress']['address'], 'r@x.org');

    $start([$token, ['status' => 400, 'body' => '{"error":{"code":"ErrorInvalidRecipients"}}']]);
    $check('a refused message fails at once and does not wait', [E::send('a@x.org', 'S', 'B'), DB::table('email_queue')->count()], [false, 0]);

    $start([['status' => 401, 'body' => '{"error":"invalid_client","error_description":"secret echoed here"}']]);
    $r = E::testConnection('a@x.org');
    $check('a wrong secret is reported on the test button', [$r['success'], str_contains($r['message'], 'invalid_client')], [false, true]);
    $check('without the reply text, which can echo the request', str_contains($r['message'], 'echoed'), false);

    $start([$token, ['status' => 401], $token, ['status' => 202]]);
    $check('a revoked token is asked for again on the next email', [E::send('a@x.org', 'S', 'B'), E::send('a@x.org', 'S', 'B'), count(H::$calls)], [false, true, 4]);

    $start([$token, ['status' => 202]]);
    $r = E::testConnection('a@x.org');
    $check('the test button sends through Graph', [$r['success'], str_contains($r['message'], 'Microsoft 365')], [true, true]);

    $start([$token, ['status' => 202]]);
    $tmp = tempnam(sys_get_temp_dir(), 'g'); file_put_contents($tmp, 'from a path');
    E::send('a@x.org', 'S', 'plain words', ['html' => '<p>web words</p>', 'attachments' => [['name' => 'r.csv', 'mime' => 'text/csv', 'data' => 'x,y'], ['path' => $tmp]]]);
    $msg = json_decode(H::$calls[1]['body'], true)['message'];
    $check('web page version as the body', [$msg['body']['contentType'], $msg['body']['content']], ['HTML', '<p>web words</p>']);
    $check('both files attached', [count($msg['attachments']), $msg['attachments'][0]['name'], base64_decode($msg['attachments'][0]['contentBytes']), base64_decode($msg['attachments'][1]['contentBytes'])], [2, 'r.csv', 'x,y', 'from a path']);
    unlink($tmp);
    $start([$token]);
    $check('files over 3 MB are refused, not sent without them', [E::send('a@x.org', 'S', 'B', ['attachments' => [['name' => 'big', 'data' => str_repeat('x', 3 * 1024 * 1024 + 1)]]]), count(H::$calls)], [false, 0]);
    $start([$token, ['status' => 503]]);
    $check('an email with a file is not queued', [E::send('a@x.org', 'S', 'B', ['attachments' => [['name' => 'r', 'data' => 'x']]]), DB::table('email_queue')->count()], [false, 0]);

    DB::table('email_setting')->where('setting_key', 'mail_transport')->update(['setting_value' => 'smtp']);
    DB::table('email_setting')->insert(['setting_key' => 'smtp_host', 'setting_value' => '127.0.0.1']);
    DB::table('email_setting')->insert(['setting_key' => 'smtp_port', 'setting_value' => '1']);
    $start([]);
    E::send('a@x.org', 'S', 'B', ['no_queue' => true]);
    $check('with SMTP chosen, Graph is not called', count(H::$calls), 0);

    exit($bad ? 1 : 0);
}
