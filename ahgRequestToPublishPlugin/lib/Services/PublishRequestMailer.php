<?php

declare(strict_types=1);

namespace ahgRequestToPublishPlugin\Services;

require_once __DIR__.'/../Repositories/RequestToPublishRepository.php';
require_once __DIR__.'/WorkflowService.php';

use ahgRequestToPublishPlugin\Repositories\RequestToPublishRepository;
use AhgCore\Services\EmailService;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Emails for publication requests: staff hear about a new one, the requester gets
 * a confirmation and later the decision.
 *
 * The forms of the first AtoM version sent these from the page itself. That step was
 * lost in January 2026 when the cart and this plugin were rewritten. Any form that
 * creates requests now notifies 'publish_request.submitted' with their ids, so the
 * emails live in one place.
 *
 * Email never decides whether a request is saved: every failure ends in the log.
 */
class PublishRequestMailer
{
    /** Staff addresses, in email_setting. */
    public const RECIPIENTS = 'notify_publish_requests';

    /** On/off, in ahg_settings. On unless switched off. */
    public const TOGGLE = 'publish_request_email_notifications';

    public static function enabled(): bool
    {
        return EmailService::isEnabled()
            && 'false' !== (string) DB::table('ahg_settings')->where('setting_key', self::TOGGLE)->value('setting_value');
    }

    /**
     * Staff to tell about a new request. Until the box has been saved once, the people
     * who hear about new bookings.
     *
     * @return string[]
     */
    public static function recipients(): array
    {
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
            'description' => 'Email to notify of new requests to publish',
        ]);
    }

    /**
     * Listener for 'publish_request.submitted' (parameter 'ids'). The return value says
     * whether the requester will get a confirmation, so that the page can say so.
     */
    public static function onSubmitted(\sfEvent $event): void
    {
        $event->setReturnValue(false);

        try {
            $ids = array_map('intval', (array) $event['ids']);
            $workflow = new WorkflowService();
            foreach ($ids as $id) {
                $workflow->ensureWorkflow($id);
            }

            $mails = self::enabled() ? self::submittedMails(self::load($ids)) : [];
            if (!$mails) {
                return;
            }

            // After the page has gone out, so a slow mail server never holds up the visitor
            register_shutdown_function(static function () use ($mails) {
                if (function_exists('fastcgi_finish_request')) {
                    session_write_close();
                    fastcgi_finish_request();
                }
                foreach ($mails as $mail) {
                    self::deliver($mail);
                }
            });
            $event->setReturnValue(isset($mails['requester']));
        } catch (\Throwable $e) {
            error_log('PublishRequestMailer: '.$e->getMessage());
        }
    }

    /** Email a decision on one or more requests of one person. True if it was sent. */
    public static function decided(array $ids, bool $approved, string $message = ''): bool
    {
        try {
            $mail = self::enabled() ? self::decisionMail(self::load($ids), $approved, $message) : null;

            return null !== $mail && self::deliver($mail);
        } catch (\Throwable $e) {
            error_log('PublishRequestMailer: '.$e->getMessage());

            return false;
        }
    }

    /** @return array 'staff' and 'requester' mails, as far as there is an address */
    public static function submittedMails(array $requests): array
    {
        if (!$requests) {
            return [];
        }

        $r = $requests[0];
        $name = self::name($r);
        $count = count($requests);
        $items = self::items($requests);
        $what = 1 === $count ? '1 item' : $count.' items';
        $mails = [];

        if ($staff = self::recipients()) {
            $mails['staff'] = [
                'to' => implode(',', $staff),
                'subject' => 'Request to publish - '.$name.' - '.$what,
                'body' => "A new request to publish has been submitted.\n\n"
                    .'Name: '.$name."\n"
                    .'Email: '.$r->rtp_email."\n"
                    .'Telephone: '.($r->rtp_phone ?: '-')."\n"
                    .'Institution: '.($r->rtp_institution ?: '-')."\n"
                    .'Planned use: '.($r->rtp_planned_use ?: '-')."\n"
                    .'Motivation: '.($r->rtp_motivation ?: '-')."\n"
                    .'Needed by: '.($r->rtp_need_image_by ? date('j F Y', strtotime($r->rtp_need_image_by)) : '-')."\n\n"
                    .'Requested ('.$what."):\n".$items."\n\n"
                    ."Review it at:\n".$r->url."\n\n".self::siteName(),
                'reply_to' => self::address($r),
            ];
        }

        if ($to = self::address($r)) {
            $mails['requester'] = [
                'to' => $to,
                'subject' => 'We have received your request to publish',
                'body' => 'Dear '.$name."\n\n"
                    ."We have received your request to publish:\n".$items."\n\n"
                    ."We will review it and let you know.\n\nRegards\n".self::siteName(),
            ];
        }

        return $mails;
    }

    public static function decisionMail(array $requests, bool $approved, string $message): ?array
    {
        if (!$requests || !($to = self::address($requests[0]))) {
            return null;
        }

        return [
            'to' => $to,
            'subject' => 'Your request to publish has '.($approved ? 'been approved' : 'not been approved'),
            'body' => 'Dear '.self::name($requests[0])."\n\n"
                .'Your request to publish the following has '.($approved ? 'been approved' : 'not been approved').":\n"
                .self::items($requests)."\n\n"
                .('' !== trim($message) ? trim($message)."\n\n" : '')
                ."Regards\n".self::siteName(),
        ];
    }

    /** The requests with the description they ask for, in the order given. */
    private static function load(array $ids): array
    {
        $repository = new RequestToPublishRepository();
        // Where names are restricted (site codes instead of site names), a title can
        // hold such a name and an email cannot be masked: the reference has to do.
        $restricted = '1' === (string) DB::table('ahg_settings')->where('setting_key', 'site_names_restricted')->value('setting_value');
        $out = [];

        foreach ($ids as $id) {
            if (!$r = $repository->findById((int) $id)) {
                continue;
            }
            $item = DB::table('information_object as io')
                ->leftJoin('information_object_i18n as t', function ($j) {
                    $j->on('t.id', '=', 'io.id')->on('t.culture', '=', 'io.source_culture');
                })
                ->where('io.id', (int) $r->object_id)
                ->first(['io.identifier', 't.title']);
            $parts = array_filter([$item->identifier ?? null, $restricted ? null : ($item->title ?? null)]);
            $r->item = $parts ? implode(' - ', array_unique($parts)) : 'Item '.$r->object_id;
            $r->url = self::url((string) $r->slug);
            $out[] = $r;
        }

        return $out;
    }

    private static function url(string $slug): string
    {
        $context = \sfContext::getInstance();
        $base = rtrim((string) \sfConfig::get('app_siteBaseUrl', ''), '/') ?: $context->getRequest()->getUriPrefix();

        return $base.$context->getController()->genUrl(['module' => 'requestToPublish', 'action' => 'edit', 'slug' => $slug]);
    }

    private static function items(array $requests): string
    {
        return implode("\n", array_map(static fn ($r) => '- '.self::line($r->item), $requests));
    }

    private static function name(object $r): string
    {
        return self::line(trim($r->rtp_name.' '.$r->rtp_surname));
    }

    /** One line: what people type goes into subjects too. */
    private static function line(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private static function address(object $r): ?string
    {
        return filter_var(trim((string) $r->rtp_email), FILTER_VALIDATE_EMAIL) ?: null;
    }

    private static function siteName(): string
    {
        return (string) \sfConfig::get('app_siteTitle', '') ?: 'The archive';
    }

    private static function deliver(array $mail): bool
    {
        try {
            return EmailService::send($mail['to'], $mail['subject'], $mail['body'], array_filter(['reply_to' => $mail['reply_to'] ?? null]));
        } catch (\Throwable $e) {
            error_log('PublishRequestMailer: '.$e->getMessage());

            return false;
        }
    }
}
