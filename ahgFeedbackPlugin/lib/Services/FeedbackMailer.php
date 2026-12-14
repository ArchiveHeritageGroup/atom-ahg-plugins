<?php

declare(strict_types=1);

namespace AhgFeedbackPlugin\Services;

use AhgCore\Services\EmailService;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Tells staff about new feedback, as the pages of the first version did.
 * Email never decides whether feedback is saved: every failure ends in the log.
 */
class FeedbackMailer
{
    /** Staff addresses, in email_setting. An empty box switches the emails off. */
    public const RECIPIENTS = 'notify_feedback';

    private const TYPES = ['General feedback', 'Error report', 'Suggestion', 'Correction request', 'Need assistance'];

    private static function load(): void
    {
        if (!class_exists(EmailService::class)) {
            require_once \sfConfig::get('sf_plugins_dir').'/ahgCorePlugin/lib/Services/EmailService.php';
        }
    }

    /** Until the box has been saved once, the people who hear about new bookings. */
    public static function recipients(): array
    {
        self::load();

        return EmailService::addresses(
            EmailService::getSetting(self::RECIPIENTS) ?? EmailService::getSetting('notify_new_booking', '')
        );
    }

    /** Listener for 'email_settings.load': the settings page lists the rows it finds. */
    public static function addSetting(): void
    {
        DB::table('email_setting')->insertOrIgnore([
            'setting_key' => self::RECIPIENTS,
            'setting_value' => implode(', ', self::recipients()),
            'setting_type' => 'email',
            'setting_group' => 'notifications',
            'description' => 'Email to notify of new feedback. Leave empty for no emails.',
        ]);
    }

    public static function submitted(int $id): void
    {
        try {
            $to = self::recipients();
            if (!$to || !EmailService::isEnabled()) {
                return;
            }
            $f = DB::table('feedback as f')->join('feedback_i18n as i', 'i.id', '=', 'f.id')
                ->leftJoin('information_object as io', 'io.id', '=', 'i.object_id')
                ->where('f.id', $id)->first(['f.*', 'i.name', 'i.remarks', 'i.object_id', 'io.identifier']);
            if (!$f) {
                return;
            }

            // Where site names are restricted a title can hold one, and an email cannot be masked
            $restricted = '1' === (string) DB::table('ahg_settings')->where('setting_key', 'site_names_restricted')->value('setting_value');
            $about = $f->object_id
                ? (implode(' - ', array_filter([$f->identifier, $restricted ? null : $f->name])) ?: 'Item '.$f->object_id)
                : (string) $f->name;
            $name = trim((string) preg_replace('/\s+/u', ' ', $f->feed_name.' '.$f->feed_surname));
            $base = rtrim((string) \sfConfig::get('app_siteBaseUrl', ''), '/');
            $subject = trim((string) preg_replace('/\s+/u', ' ', 'Feedback - '.$about));
            $body = "New feedback has been submitted.\n\n"
                .'About: '.$about."\n"
                .'Type: '.(self::TYPES[(int) $f->feed_type_id] ?? 'Other')."\n"
                .'Name: '.$name."\n"
                .'Email: '.$f->feed_email."\n"
                .'Telephone: '.($f->feed_phone ?: '-')."\n"
                .'Relationship: '.($f->feed_relationship ?: '-')."\n\n"
                ."Remarks:\n".$f->remarks."\n\n"
                ."See all feedback at:\n".$base."/index.php/feedback\n\n"
                .\sfConfig::get('app_siteTitle', '');
            $reply = filter_var(trim((string) $f->feed_email), FILTER_VALIDATE_EMAIL);

            // After the page has gone out, so a slow mail server never holds up the visitor
            register_shutdown_function(static function () use ($to, $subject, $body, $reply) {
                if (function_exists('fastcgi_finish_request')) {
                    session_write_close();
                    fastcgi_finish_request();
                }
                EmailService::send(implode(',', $to), $subject, $body, array_filter(['reply_to' => $reply]));
            });
        } catch (\Throwable $e) {
            error_log('FeedbackMailer: '.$e->getMessage());
        }
    }
}
