<?php

namespace AhgCore\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Email Service for sending notifications.
 *
 * Provides centralized email functionality for all AHG plugins.
 * Sends through Microsoft Graph (mail_transport "graph": an Entra app with the
 * Mail.Send application permission, sending as one mailbox), or through SMTP
 * with PHPMailer, or native PHP mail() when PHPMailer is missing.
 */
class EmailService
{
    private static array $settings = [];
    public static bool $loaded = false;

    /** Minutes to wait after each refusal; after the last one the email is dropped and logged. About a day. */
    private const RETRY_MINUTES = [5, 10, 20, 40, 60, 120, 240, 480, 480];

    /** One connection for everything a page or job sends: mail servers limit how often a site may connect. */
    private static ?\PHPMailer\PHPMailer\PHPMailer $mailer = null;
    private static string $mailerFor = '';
    private static int $lastUsed = 0;
    /** Set when the server could not be reached, so the same page does not keep trying. */
    private static int $downUntil = 0;
    /** The last refusal in the server's own words. */
    private static string $reply = '';

    /**
     * Load settings from database.
     */
    /**
     * A setting that may be stored encrypted.
     *
     * Falls back to the raw value when the framework's field encryption is not
     * available, so a plugin-only install without the runtime still sends mail
     * rather than authenticating with a ciphertext.
     */
    private static function decryptSetting(string $key): string
    {
        $value = (string) self::getSetting($key);

        if ('' === $value) {
            return $value;
        }

        if (!class_exists('\\AtomFramework\\Core\\Security\\EncryptableFieldService')) {
            return $value;
        }

        try {
            return \AtomFramework\Core\Security\EncryptableFieldService::decryptValue($value);
        } catch (\Throwable $e) {
            error_log('EmailService: could not decrypt '.$key.': '.$e->getMessage());

            return $value;
        }
    }

    private static function loadSettings(): void
    {
        if (self::$loaded) {
            return;
        }

        try {
            $rows = DB::table('email_setting')->get();
            foreach ($rows as $row) {
                self::$settings[$row->setting_key] = $row->setting_value;
            }
        } catch (\Exception $e) {
            error_log('EmailService: Failed to load settings: ' . $e->getMessage());
        }
        self::$loaded = true;
    }

    /**
     * The valid addresses in a comma, semicolon or space separated list.
     *
     * @return string[]
     */
    public static function addresses(?string $list): array
    {
        $parts = preg_split('/[\s,;]+/', (string) $list, -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique(array_filter($parts, fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))));
    }

    /**
     * Get a setting value.
     */
    public static function getSetting(string $key, $default = null)
    {
        self::loadSettings();

        return self::$settings[$key] ?? $default;
    }

    /**
     * Check if email is enabled.
     */
    public static function isEnabled(): bool
    {
        return (bool) self::getSetting('smtp_enabled', false);
    }

    /**
     * Send email using SMTP.
     *
     * True when the mail server took it, or when the server was busy or away and
     * the email now waits in email_queue. False when it can never be sent.
     *
     * Options: reply_to; html (the same text as a web page); attachments, each
     * ['name' => .., 'mime' => .., 'data' => ..] or 'path' instead of 'data' (not
     * queued: there is nowhere to keep the files); no_queue; and log_as, a name such
     * as "Backup notice": a failure then goes to the error log in AHG Settings.
     */
    public static function send(string $to, string $subject, string $body, array $options = []): bool
    {
        // The notification settings may hold several addresses ("a@x, b@y"): one
        // message each, so recipients do not see one another. True if all were sent.
        $list = self::addresses($to);
        if (count($list) > 1) {
            $ok = true;
            foreach ($list as $one) {
                $ok = self::send($one, $subject, $body, $options) && $ok;
            }

            return $ok;
        }

        if (self::isSuppressed($to)) {
            error_log("Email not sent (address on the suppression list): To: {$to}, Subject: {$subject}");
            self::logFailure($options, $to.' is on the email suppression list (/admin/email/suppressions).');

            return false;
        }

        if (!self::isEnabled()) {
            error_log("Email not sent (disabled): To: {$to}, Subject: {$subject}");
            self::logFailure($options, 'email is switched off in AHG Settings > Email.');

            return false;
        }

        if ('graph' === self::getSetting('mail_transport', 'smtp')) {
            try {
                return self::sendWithGraph($to, $subject, $body, $options['reply_to'] ?? null, $options['html'] ?? null, $options['attachments'] ?? []);
            } catch (\Throwable $e) {
                $reason = 'Microsoft 365 (Graph): '.$e->getMessage();
                // Like SMTP: an email with files is not queued, there is nowhere to keep them.
                $wait = empty($options['no_queue']) && empty($options['attachments']) && self::$graphTemporary && self::enqueue($to, $subject, $body, $options['reply_to'] ?? null, $reason);
                error_log('Email send failed: '.$reason.($wait ? ' It will be tried again.' : ''));
                if (!$wait) {
                    self::logFailure($options, $reason);
                }

                return $wait;
            }
        }

        $host = self::getSetting('smtp_host');
        $port = (int) self::getSetting('smtp_port', 587);
        $encryption = self::getSetting('smtp_encryption', 'tls');
        $username = self::getSetting('smtp_username');
        // Decrypt if it is stored encrypted.
        //
        // The SMTP password sits in email_setting, and it sat there in plaintext:
        // readable by anyone with database access, and copied verbatim into every
        // backup and every dump. It is a live credential for a real mailbox.
        //
        // decryptValue() returns the value untouched when it has no encryption
        // prefix, so this is safe on an instance that has not encrypted the field
        // yet and needs no migration to switch over.
        $password = self::decryptSetting('smtp_password');
        $fromEmail = self::getSetting('smtp_from_email');
        $fromName = self::getSetting('smtp_from_name');

        try {
            // Use PHPMailer if available, otherwise use mail()
            if (class_exists('PHPMailer\PHPMailer\PHPMailer')) {
                return self::sendWithPHPMailer($to, $subject, $body, [
                    'host' => $host,
                    'port' => $port,
                    'encryption' => $encryption,
                    'username' => $username,
                    'password' => $password,
                    'from_email' => $fromEmail,
                    'from_name' => $fromName,
                    'reply_to' => $options['reply_to'] ?? null,
                    'html' => $options['html'] ?? null,
                    'attachments' => $options['attachments'] ?? [],
                ]);
            }
            if (!empty($options['attachments'])) {
                throw new \RuntimeException('PHPMailer is not installed, so files cannot be attached.');
            }

            $sent = self::sendWithMail($to, $subject, $body, $fromEmail, $fromName, $options['reply_to'] ?? null);
            if (!$sent) {
                self::logFailure($options, 'the mail program on the server refused it.');
            }

            return $sent;
        } catch (\Exception $e) {
            $reason = self::reason($e);
            $wait = empty($options['no_queue']) && empty($options['attachments']) && self::temporary() && self::enqueue($to, $subject, $body, $options['reply_to'] ?? null, $reason);
            error_log('Email send failed: ' . $reason . ($wait ? ' It will be tried again.' : ''));
            if (!$wait) {
                self::logFailure($options, $reason);
            }

            return $wait;
        }
    }

    /** Null until the first send: whether ahgEmailDeliveryPlugin is present and enabled. */
    private static ?bool $suppressionOn = null;

    /**
     * The send-time gate of ahgEmailDeliveryPlugin: true when the address has
     * bounced, complained, unsubscribed or was blocked by hand. Only while that
     * plugin is enabled. Reads its service by path because bin/atom does not
     * load plugin configurations. A database error lets the email go, as before.
     */
    public static function isSuppressed(string $to): bool
    {
        if (null === self::$suppressionOn) {
            $file = dirname(__DIR__, 3).'/ahgEmailDeliveryPlugin/lib/Services/EmailSuppressionService.php';
            try {
                self::$suppressionOn = is_file($file)
                    && DB::table('atom_plugin')->where('name', 'ahgEmailDeliveryPlugin')->where('is_enabled', 1)->exists();
            } catch (\Throwable $e) {
                self::$suppressionOn = false;
            }
            if (self::$suppressionOn) {
                require_once $file;
            }
        }
        if (!self::$suppressionOn) {
            return false;
        }
        try {
            return \EmailSuppressionService::isSuppressed($to);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** For administrators: the error log in AHG Settings. Only callers that name the email. */
    private static function logFailure(array $options, string $reason): void
    {
        if (!empty($options['log_as']) && class_exists(ErrorNotificationService::class)) {
            ErrorNotificationService::logToDatabase('error', $options['log_as'] . ' not sent: ' . $reason, __FILE__, null, null, null);
        }
    }

    private static function reason(\Exception $e): string
    {
        return trim($e->getMessage() . ('' === self::$reply ? '' : ' Server said: ' . self::$reply));
    }

    /** A 5xx reply is final and so is an address PHPMailer itself refuses; the rest can pass. Graph: throttled, down or unreachable. */
    private static function temporary(): bool
    {
        return self::$graphTemporary || self::$downUntil > time() || '4' === (self::$reply[0] ?? '');
    }

    private static function enqueue(string $to, string $subject, string $body, ?string $replyTo, string $reason): bool
    {
        try {
            return DB::table('email_queue')->insert([
                'recipient' => $to,
                'reply_to' => $replyTo,
                'subject' => $subject,
                'body' => $body,
                'last_error' => mb_substr($reason, 0, 500),
                'next_try_at' => gmdate('Y-m-d H:i:s', time() + 60 * self::RETRY_MINUTES[0]),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            return false; // no queue table yet: the email fails as it did before
        }
    }

    /**
     * Try the waiting emails that are due, over one connection. Stops at the first
     * one the server puts off and leaves the rest for the next round.
     *
     * @return int how many were sent
     */
    public static function retryWaiting(int $limit = 20): int
    {
        $sent = 0;
        if (!self::isEnabled()) {
            return $sent;
        }
        $now = gmdate('Y-m-d H:i:s');
        foreach (DB::table('email_queue')->where('next_try_at', '<=', $now)->orderBy('id')->limit($limit)->get() as $m) {
            $next = self::RETRY_MINUTES[$m->attempts + 1] ?? null;
            // Claim it first, so two pages at the same moment do not both send it
            $mine = DB::table('email_queue')->where('id', $m->id)->where('attempts', $m->attempts)->update([
                'attempts' => $m->attempts + 1,
                'next_try_at' => gmdate('Y-m-d H:i:s', time() + 60 * ($next ?? 1440)),
            ]);
            if (!$mine) {
                continue;
            }
            $ok = self::send($m->recipient, $m->subject, $m->body, ['reply_to' => $m->reply_to, 'no_queue' => true]);
            if ($ok || null === $next || !self::temporary()) {
                DB::table('email_queue')->where('id', $m->id)->delete();
                $ok ? ++$sent : error_log("Email given up after {$m->attempts} retries: To: {$m->recipient}, Subject: {$m->subject}");
                if (!$ok) {
                    self::logFailure(['log_as' => 'Waiting email "' . $m->subject . '"'], 'given up after ' . $m->attempts . ' more tries. ' . self::$reply);
                }
                if ($ok) {
                    continue;
                }
            }
            if (self::temporary()) {
                // The others wait as well: one connection per round, or a busy server never lets go
                DB::table('email_queue')->where('next_try_at', '<=', $now)
                    ->update(['next_try_at' => gmdate('Y-m-d H:i:s', time() + 60 * ($next ?? 60))]);
                break;
            }
        }

        return $sent;
    }

    /**
     * Listener for 'context.load_factories': after the page has gone out, try the
     * waiting emails. At most once a minute per server where APCu is available.
     */
    public static function retryAfterPage(): void
    {
        if ('cli' === PHP_SAPI || (function_exists('apcu_enabled') && apcu_enabled() && !apcu_add('ahg_email_retry_'.md5(__DIR__), 1, 60))) {
            return;
        }
        register_shutdown_function(static function () {
            try {
                if (!DB::table('email_queue')->where('next_try_at', '<=', gmdate('Y-m-d H:i:s'))->exists()) {
                    return;
                }
                if (function_exists('fastcgi_finish_request')) {
                    session_write_close();
                    fastcgi_finish_request();
                }
                self::retryWaiting();
            } catch (\Throwable $e) {
                // no queue table, or the database is away: nothing to retry
            }
        });
    }

    /** @var array{token: string, expires: int}|null app-only Graph token for this process */
    private static ?array $graphToken = null;

    /** Whether the last Graph failure is worth trying again (throttled, Graph down, no network). */
    private static bool $graphTemporary = false;

    /**
     * Send through Microsoft Graph as the configured mailbox (POST /users/{mailbox}/sendMail).
     *
     * Client-credentials flow: graph_tenant_id, graph_client_id and the encrypted
     * graph_client_secret in email_setting; graph_sender is the mailbox it sends as.
     * The tenant should limit the app to that mailbox (an Exchange application
     * access policy), so the Mail.Send permission cannot send as anyone else.
     * Graph answers 202 Accepted with no body when the message is queued.
     */
    private static function sendWithGraph(string $to, string $subject, string $body, ?string $replyTo = null, ?string $html = null, array $attachments = []): bool
    {
        self::$graphTemporary = false;
        $files = [];
        $size = 0;
        foreach ($attachments as $file) {
            $data = $file['data'] ?? (isset($file['path']) && is_readable($file['path']) ? (string) file_get_contents($file['path']) : null);
            if (null === $data) {
                throw new \RuntimeException('an attached file cannot be read');
            }
            $size += strlen($data);
            $files[] = [
                '@odata.type' => '#microsoft.graph.fileAttachment',
                'name' => (string) ($file['name'] ?? basename((string) $file['path'])),
                'contentType' => (string) ($file['mime'] ?? 'application/octet-stream'),
                'contentBytes' => base64_encode($data),
            ];
        }
        // Graph takes files of up to 3 MB together in one sendMail request; larger ones need
        // an upload session. ponytail: refused here rather than sent without them.
        if ($size > 3 * 1024 * 1024) {
            throw new \RuntimeException('the attached files are larger than the 3 MB Microsoft 365 accepts in one email');
        }
        $sender = trim((string) self::getSetting('graph_sender'));
        if ('' === $sender) {
            throw new \RuntimeException('graph_sender is not set');
        }
        $message = [
            'message' => [
                'subject' => $subject,
                // Graph carries one body: the web page version when there is one.
                'body' => null !== $html && '' !== $html ? ['contentType' => 'HTML', 'content' => $html] : ['contentType' => 'Text', 'content' => $body],
                'toRecipients' => [['emailAddress' => ['address' => $to]]],
            ],
            'saveToSentItems' => true,
        ];
        if ($files) {
            $message['message']['attachments'] = $files;
        }
        if (null !== $replyTo && '' !== trim($replyTo)) {
            $message['message']['replyTo'] = [['emailAddress' => ['address' => trim($replyTo)]]];
        }
        $fromName = trim((string) self::getSetting('smtp_from_name'));
        if ('' !== $fromName) {
            $message['message']['from'] = ['emailAddress' => ['address' => $sender, 'name' => $fromName]];
        }

        $post = fn () => \AtomFramework\Services\HttpClientService::post(
            'https://graph.microsoft.com/v1.0/users/'.rawurlencode($sender).'/sendMail',
            json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ['Authorization' => 'Bearer '.self::graphToken(), 'Content-Type' => 'application/json'],
            ['timeout' => 20]
        );
        $resp = $post();
        if (429 === (int) $resp['status']) {
            // Throttled: Graph says how long to wait. One retry, never more than 10 s.
            $wait = (int) ($resp['headers']['retry-after'] ?? $resp['headers']['Retry-After'] ?? 5);
            sleep(max(1, min(10, $wait)));
            $resp = $post();
        }
        if (202 === (int) $resp['status']) {
            return true;
        }
        // Throttling, Graph outages and network failures are worth another try later.
        self::$graphTemporary = in_array((int) $resp['status'], [0, 429, 500, 502, 503, 504], true);
        if (401 === (int) $resp['status']) {
            self::$graphToken = null; // expired or revoked: the next message asks again
        }
        throw new \RuntimeException('Graph sendMail answered HTTP '.$resp['status'].' '.substr((string) $resp['body'], 0, 300));
    }

    /** App-only token, reused until a minute before it expires. */
    private static function graphToken(): string
    {
        if (null !== self::$graphToken && self::$graphToken['expires'] > time() + 60) {
            return self::$graphToken['token'];
        }
        $tenant = trim((string) self::getSetting('graph_tenant_id'));
        $client = trim((string) self::getSetting('graph_client_id'));
        $secret = self::decryptSetting('graph_client_secret');
        if ('' === $tenant || '' === $client || '' === $secret) {
            throw new \RuntimeException('Graph tenant, client or secret is not set');
        }
        $resp = \AtomFramework\Services\HttpClientService::post(
            'https://login.microsoftonline.com/'.rawurlencode($tenant).'/oauth2/v2.0/token',
            http_build_query([
                'client_id' => $client,
                'client_secret' => $secret,
                'scope' => 'https://graph.microsoft.com/.default',
                'grant_type' => 'client_credentials',
            ]),
            ['Content-Type' => 'application/x-www-form-urlencoded'],
            ['timeout' => 15]
        );
        $data = json_decode((string) $resp['body'], true);
        if (200 !== (int) $resp['status'] || empty($data['access_token'])) {
            // The error code only: the body can echo request details.
            throw new \RuntimeException('Graph token request answered HTTP '.$resp['status'].' '.($data['error'] ?? ''));
        }
        self::$graphToken = ['token' => (string) $data['access_token'], 'expires' => time() + (int) ($data['expires_in'] ?? 3599)];

        return self::$graphToken['token'];
    }

    /**
     * Send using PHP mail().
     */
    private static function sendWithMail(string $to, string $subject, string $body, string $fromEmail, string $fromName, ?string $replyTo = null): bool
    {
        $headers = [
            'From' => "{$fromName} <{$fromEmail}>",
            'Reply-To' => filter_var($replyTo, FILTER_VALIDATE_EMAIL) ?: $fromEmail,
            'X-Mailer' => 'PHP/' . phpversion(),
            'Content-Type' => 'text/plain; charset=UTF-8',
        ];

        $headerString = '';
        foreach ($headers as $key => $value) {
            $headerString .= "{$key}: {$value}\r\n";
        }

        return mail($to, $subject, $body, $headerString);
    }

    /**
     * Send using PHPMailer.
     */
    private static function sendWithPHPMailer(string $to, string $subject, string $body, array $config): bool
    {
        self::$reply = '';
        if (self::$downUntil > time()) {
            throw new \RuntimeException('The mail server did not answer a moment ago.');
        }

        $mail = self::mailer($config);
        $mail->clearAllRecipients();
        $mail->clearReplyTos();
        $mail->clearAttachments();
        $mail->setFrom($config['from_email'], $config['from_name']);
        $mail->addAddress($to);
        if (!empty($config['reply_to'])) {
            $mail->addReplyTo($config['reply_to']);
        }
        $mail->Subject = $subject;
        // The connection is shared, so set or clear everything for each email
        $mail->isHTML(!empty($config['html']));
        $mail->Body = $config['html'] ?: $body;
        $mail->AltBody = $config['html'] ? $body : '';
        foreach ($config['attachments'] as $file) {
            $mail->addStringAttachment(
                $file['data'] ?? (string) file_get_contents($file['path']),
                $file['name'] ?? basename($file['path']),
                \PHPMailer\PHPMailer\PHPMailer::ENCODING_BASE64,
                $file['mime'] ?? ''
            );
        }

        try {
            $sent = $mail->send();
            self::$lastUsed = time();

            return $sent;
        } catch (\Exception $e) {
            // Not connected any more: never reached, refused at the door, or dropped
            if (!$mail->getSMTPInstance()->connected() && '5' !== (self::$reply[0] ?? '')) {
                self::$downUntil = time() + 60;
            }
            self::$mailer = null; // closes the connection
            throw $e;
        }
    }

    /** The open connection, or a new one when the settings changed or it sat idle. */
    private static function mailer(array $config): \PHPMailer\PHPMailer\PHPMailer
    {
        $for = md5(serialize(array_diff_key($config, ['reply_to' => 1, 'html' => 1, 'attachments' => 1])));
        if (self::$mailer && self::$mailerFor === $for && time() - self::$lastUsed < 20) {
            return self::$mailer;
        }

        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

        $mail->isSMTP();
        $mail->SMTPKeepAlive = true;
        // PHPMailer keeps quiet about why a server refuses a connection
        $mail->SMTPDebug = \PHPMailer\PHPMailer\SMTP::DEBUG_SERVER;
        $mail->Debugoutput = static function ($line) {
            if (preg_match('/^SERVER -> CLIENT: ([45]\d\d.*)/s', $line, $m)) {
                self::$reply = trim((string) preg_replace('/\s+/', ' ', $m[1]));
            }
        };
        $mail->Host = $config['host'];
        $mail->Timeout = 20; // the default of five minutes would hold up the page
        $mail->Port = $config['port'];
        // Log in only when a username is set: an open relay (e.g. a campus relay on
        // port 25 with no authentication) refuses AUTH, which failed every message.
        $mail->SMTPAuth = '' !== trim((string) $config['username']);
        $mail->Username = $config['username'];
        $mail->Password = $config['password'];

        if ($config['encryption'] === 'tls') {
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        } elseif ($config['encryption'] === 'ssl') {
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        } else {
            // Encryption "None" means none: without this PHPMailer upgrades to
            // STARTTLS whenever the server offers it, and fails on its certificate.
            $mail->SMTPAutoTLS = false;
        }

        // UTF-8, explicitly.
        //
        // PHPMailer defaults to iso-8859-1. Every message this class sends is
        // built as UTF-8, so without this any non-ASCII byte is reinterpreted:
        // an em dash in "Verify your email - AtoM 2.10" arrived as "â€\"", and
        // the same would happen to any accented name or to Afrikaans, isiZulu or
        // Sesotho text in a template.
        //
        // The mail() path below already declared charset=UTF-8 in its headers,
        // which is why this only showed up once SMTP was switched on - the two
        // paths disagreed and only one of them was ever exercised.
        //
        // CharSet also governs the subject: PHPMailer MIME-encodes it as an
        // encoded-word using this value, so setting it fixes header and body
        // together.
        $mail->CharSet = \PHPMailer\PHPMailer\PHPMailer::CHARSET_UTF8;

        // Plain text, matching the Content-Type the mail() path sets. Every
        // caller in the suite builds bodies with \n, not markup; sending them
        // as HTML would collapse those line breaks.
        $mail->isHTML(false);

        self::$mailerFor = $for;

        return self::$mailer = $mail;
    }

    /**
     * Replace placeholders in template.
     */
    public static function parseTemplate(string $template, array $data): string
    {
        foreach ($data as $key => $value) {
            $template = str_replace('{' . $key . '}', $value, $template);
        }

        return $template;
    }

    /**
     * Get base URL for email links.
     */
    private static function getBaseUrl(): string
    {
        if (class_exists('sfConfig')) {
            return \sfConfig::get('app_siteBaseUrl', '');
        }

        return '';
    }

    /**
     * Send researcher registration pending email.
     */
    public static function sendResearcherPending(object $researcher): bool
    {
        $subject = self::getSetting('email_researcher_pending_subject');
        $body = self::getSetting('email_researcher_pending_body');

        $body = self::parseTemplate($body, [
            'name' => $researcher->first_name . ' ' . $researcher->last_name,
            'email' => $researcher->email,
        ]);

        $sent = self::send($researcher->email, $subject, $body);

        // Notify admin
        $adminEmail = self::getSetting('notify_new_researcher');
        if ($adminEmail) {
            $adminSubject = self::getSetting('email_admin_new_researcher_subject');
            $adminBody = self::getSetting('email_admin_new_researcher_body');

            $baseUrl = self::getBaseUrl();
            $adminBody = self::parseTemplate($adminBody, [
                'name' => $researcher->first_name . ' ' . $researcher->last_name,
                'email' => $researcher->email,
                'institution' => $researcher->institution ?? 'Not specified',
                'review_url' => $baseUrl . '/index.php/research/viewResearcher?id=' . $researcher->id,
            ]);

            self::send($adminEmail, $adminSubject, $adminBody);
        }

        return $sent;
    }

    /**
     * Send researcher approved email.
     */
    public static function sendResearcherApproved(object $researcher): bool
    {
        $subject = self::getSetting('email_researcher_approved_subject');
        $body = self::getSetting('email_researcher_approved_body');

        $baseUrl = self::getBaseUrl();
        $body = self::parseTemplate($body, [
            'name' => $researcher->first_name . ' ' . $researcher->last_name,
            'login_url' => $baseUrl . '/index.php/user/login',
        ]);

        return self::send($researcher->email, $subject, $body);
    }

    /**
     * Send researcher rejected email.
     */
    public static function sendResearcherRejected(object $researcher, string $reason = ''): bool
    {
        $subject = self::getSetting('email_researcher_rejected_subject');
        $body = self::getSetting('email_researcher_rejected_body');

        $body = self::parseTemplate($body, [
            'name' => $researcher->first_name . ' ' . $researcher->last_name,
            'reason' => $reason ?: 'Not specified',
        ]);

        return self::send($researcher->email, $subject, $body);
    }

    /**
     * Send password reset email.
     */
    public static function sendPasswordReset(object $user, string $resetUrl): bool
    {
        $subject = self::getSetting('email_password_reset_subject');
        $body = self::getSetting('email_password_reset_body');

        $body = self::parseTemplate($body, [
            'name' => $user->username,
            'reset_url' => $resetUrl,
        ]);

        return self::send($user->email, $subject, $body);
    }

    /**
     * Send booking confirmed email.
     */
    public static function sendBookingConfirmed(object $booking, object $researcher): bool
    {
        $subject = self::getSetting('email_booking_confirmed_subject');
        $body = self::getSetting('email_booking_confirmed_body');

        $body = self::parseTemplate($body, [
            'name' => $researcher->first_name . ' ' . $researcher->last_name,
            'date' => $booking->booking_date,
            'time' => substr($booking->start_time, 0, 5) . ' - ' . substr($booking->end_time, 0, 5),
            'room' => $booking->room_name ?? 'Reading Room',
        ]);

        return self::send($researcher->email, $subject, $body);
    }

    /**
     * Test email configuration.
     */
    public static function testConnection(string $testEmail): array
    {
        self::loadSettings();

        if (!self::isEnabled()) {
            return ['success' => false, 'message' => 'Email is disabled. Check SMTP Enabled setting.'];
        }

        if ('graph' === self::getSetting('mail_transport', 'smtp')) {
            try {
                self::sendWithGraph($testEmail, 'Test Email from AtoM', 'This is a test email from the Archive system, sent through Microsoft 365. If you receive this, email is configured correctly.');

                return ['success' => true, 'message' => 'Test email sent successfully via Microsoft 365 (Graph)'];
            } catch (\Throwable $e) {
                return ['success' => false, 'message' => 'Microsoft 365 (Graph): '.$e->getMessage()];
            }
        }

        $fromEmail = self::getSetting('smtp_from_email');
        $fromName = self::getSetting('smtp_from_name', 'AtoM Archive');

        if (empty($fromEmail)) {
            return ['success' => false, 'message' => 'From email address is not configured'];
        }

        try {
            // Use PHPMailer if available for proper SMTP
            if (class_exists('PHPMailer\PHPMailer\PHPMailer')) {
                self::$reply = '';
                $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
                $mail->isSMTP();
                $mail->Timeout = 20;
                $mail->SMTPDebug = \PHPMailer\PHPMailer\SMTP::DEBUG_SERVER;
                $mail->Debugoutput = static function ($line) {
                    if (preg_match('/^SERVER -> CLIENT: ([45]\d\d.*)/s', $line, $m)) {
                        self::$reply = trim((string) preg_replace('/\s+/', ' ', $m[1]));
                    }
                };
                $mail->Host = self::getSetting('smtp_host');
                $mail->Port = (int) self::getSetting('smtp_port', 587);
                $mail->SMTPAuth = '' !== trim((string) self::getSetting('smtp_username'));
                $mail->Username = self::getSetting('smtp_username');
                $mail->Password = self::decryptSetting('smtp_password');

                $encryption = self::getSetting('smtp_encryption', 'tls');
                if ($encryption === 'tls') {
                    $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                } elseif ($encryption === 'ssl') {
                    $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
                } else {
                    $mail->SMTPAutoTLS = false;
                }

                $mail->setFrom($fromEmail, $fromName);
                $mail->addAddress($testEmail);
                $mail->Subject = 'Test Email from AtoM';
                $mail->Body = 'This is a test email from the Archive system. If you receive this, email is configured correctly.';

                $mail->send();

                return ['success' => true, 'message' => 'Test email sent successfully via SMTP'];
            }

            // Fallback to PHP mail()
            $headers = "From: {$fromName} <{$fromEmail}>\r\n";
            $headers .= "Reply-To: {$fromEmail}\r\n";
            $headers .= "X-Mailer: PHP/" . phpversion() . "\r\n";
            $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";

            $sent = @mail(
                $testEmail,
                'Test Email from AtoM',
                'This is a test email from the Archive system. If you receive this, email is configured correctly.',
                $headers
            );

            if ($sent) {
                return ['success' => true, 'message' => 'Test email sent via PHP mail(). Note: PHPMailer is not installed, so SMTP settings are not used. Install PHPMailer for SMTP support.'];
            }

            return ['success' => false, 'message' => 'PHP mail() failed. Check server mail configuration or install PHPMailer for SMTP support.'];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => 'Email error: ' . self::reason($e)];
        }
    }

    /**
     * Reset loaded settings (for testing).
     */
    public static function reset(): void
    {
        self::$settings = [];
        self::$loaded = false;
        self::$mailer = null;
        self::$downUntil = 0;
        self::$graphToken = null;
        self::$graphTemporary = false;
    }
}
