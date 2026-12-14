<?php

namespace AhgCore\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Email Service for sending notifications.
 *
 * Provides centralized email functionality for all AHG plugins.
 * Supports both PHPMailer (SMTP) and native PHP mail().
 */
class EmailService
{
    private static array $settings = [];
    public static bool $loaded = false;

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

        if (!self::isEnabled()) {
            error_log("Email not sent (disabled): To: {$to}, Subject: {$subject}");

            return false;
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
                ]);
            } else {
                return self::sendWithMail($to, $subject, $body, $fromEmail, $fromName, $options['reply_to'] ?? null);
            }
        } catch (\Exception $e) {
            error_log('Email send failed: ' . $e->getMessage());

            return false;
        }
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
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

        $mail->isSMTP();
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

        $mail->setFrom($config['from_email'], $config['from_name']);
        $mail->addAddress($to);
        if (!empty($config['reply_to'])) {
            $mail->addReplyTo($config['reply_to']);
        }
        $mail->Subject = $subject;
        $mail->Body = $body;

        // Plain text, matching the Content-Type the mail() path sets. Every
        // caller in the suite builds bodies with \n, not markup; sending them
        // as HTML would collapse those line breaks.
        $mail->isHTML(false);

        return $mail->send();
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

        $fromEmail = self::getSetting('smtp_from_email');
        $fromName = self::getSetting('smtp_from_name', 'AtoM Archive');

        if (empty($fromEmail)) {
            return ['success' => false, 'message' => 'From email address is not configured'];
        }

        try {
            // Use PHPMailer if available for proper SMTP
            if (class_exists('PHPMailer\PHPMailer\PHPMailer')) {
                $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
                $mail->isSMTP();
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
            return ['success' => false, 'message' => 'Email error: ' . $e->getMessage()];
        }
    }

    /**
     * Reset loaded settings (for testing).
     */
    public static function reset(): void
    {
        self::$settings = [];
        self::$loaded = false;
    }
}
