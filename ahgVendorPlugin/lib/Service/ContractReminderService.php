<?php

namespace AtomFramework\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Contract reminders (#326): add, mark done (a recurring one moves to its next
 * date), and send the ones that are due by email, once per reminder date.
 */
class ContractReminderService
{
    public const TYPES = ['renewal' => 'Renewal', 'expiry' => 'Expiry', 'review' => 'Review', 'payment' => 'Payment', 'termination_notice' => 'Termination notice', 'other' => 'Other'];
    public const PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'];
    public const PATTERNS = ['monthly' => '+1 month', 'quarterly' => '+3 months', 'yearly' => '+1 year'];

    /** @return int|string the new id, or an error message */
    public static function add(int $contractId, array $in, ?int $userId)
    {
        $date = (string) ($in['reminder_date'] ?? '');
        $subject = trim((string) ($in['subject'] ?? ''));
        if ('' === $subject || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || false === strtotime($date)) {
            return 'A subject and a date are required.';
        }
        if (!DB::table('ahg_contract')->where('id', $contractId)->exists()) {
            return 'Contract not found.';
        }
        $pattern = $in['recurrence_pattern'] ?? '';
        $emails = self::emails((string) ($in['notification_recipients'] ?? ''));
        if (null === $emails) {
            return 'One of the email addresses is not valid.';
        }

        $id = DB::table('ahg_contract_reminder')->insertGetId([
            'contract_id' => $contractId,
            'reminder_type' => isset(self::TYPES[$in['reminder_type'] ?? '']) ? $in['reminder_type'] : 'other',
            'subject' => mb_substr($subject, 0, 255),
            'description' => trim((string) ($in['description'] ?? '')) ?: null,
            'reminder_date' => $date,
            'advance_days' => max(0, min(365, (int) ($in['advance_days'] ?? 0))),
            'is_recurring' => isset(self::PATTERNS[$pattern]) ? 1 : 0,
            'recurrence_pattern' => isset(self::PATTERNS[$pattern]) ? $pattern : null,
            'priority' => isset(self::PRIORITIES[$in['priority'] ?? '']) ? $in['priority'] : 'normal',
            'notify_email' => empty($in['notify_email']) ? 0 : 1,
            'notification_recipients' => $emails ?: null,
            'status' => 'active',
            'created_by' => $userId,
        ]);
        self::history($contractId, 'reminder_added', null, $subject.' ('.$date.')', $userId);

        return (int) $id;
    }

    /** Mark a reminder done. A recurring one moves to its next date instead. */
    public static function done(int $id, ?int $userId, string $notes = ''): ?object
    {
        $r = DB::table('ahg_contract_reminder')->where('id', $id)->first();
        if (!$r || 'active' !== $r->status) {
            return $r ?: null;
        }
        $next = null;
        if ($r->is_recurring && isset(self::PATTERNS[$r->recurrence_pattern])) {
            $next = date('Y-m-d', strtotime($r->reminder_date.' '.self::PATTERNS[$r->recurrence_pattern]));
            if ($r->recurrence_end_date && $next > $r->recurrence_end_date) {
                $next = null;
            }
        }
        if ($next) {
            DB::table('ahg_contract_reminder')->where('id', $id)->update(['reminder_date' => $next, 'snooze_until' => null]);
        } else {
            DB::table('ahg_contract_reminder')->where('id', $id)->update([
                'status' => 'completed', 'completed_at' => date('Y-m-d H:i:s'), 'completed_by' => $userId,
                'completion_notes' => '' !== trim($notes) ? mb_substr(trim($notes), 0, 2000) : null,
            ]);
        }
        self::history((int) $r->contract_id, 'reminder_done', $r->reminder_date, $next ? 'next '.$next : 'completed', $userId);

        return DB::table('ahg_contract_reminder')->where('id', $id)->first();
    }

    /** Active reminders whose notice period has started, by date. */
    public static function due(string $today): array
    {
        return DB::table('ahg_contract_reminder as r')
            ->join('ahg_contract as c', 'r.contract_id', '=', 'c.id')
            ->where('r.status', 'active')
            ->where('r.notify_email', 1)
            ->where(function ($q) use ($today) {
                $q->whereNull('r.snooze_until')->orWhere('r.snooze_until', '<=', $today);
            })
            ->whereRaw('DATE_SUB(r.reminder_date, INTERVAL r.advance_days DAY) <= ?', [$today])
            ->orderBy('r.reminder_date')
            ->select('r.*', 'c.title as contract_title', 'c.contract_number', 'c.counterparty_name', 'c.created_by as contract_created_by')
            ->get()->all();
    }

    /**
     * Email every due reminder once per reminder date. Recipients: the reminder's
     * own list, else whoever created the reminder, else whoever created the contract.
     *
     * @return array{sent:int, skipped:int, failed:int, lines:string[]}
     */
    public static function sendDue(string $today, bool $dryRun = false): array
    {
        $out = ['sent' => 0, 'skipped' => 0, 'failed' => 0, 'lines' => []];
        foreach (self::due($today) as $r) {
            $mark = 'reminder '.$r->id.' for '.$r->reminder_date;
            if (DB::table('ahg_contract_history')->where('contract_id', $r->contract_id)->where('action', 'reminder_sent')->where('notes', $mark)->exists()) {
                ++$out['skipped'];
                continue;
            }
            $to = $r->notification_recipients ?: self::userEmail($r->created_by ?: $r->contract_created_by);
            if (!$to) {
                ++$out['failed'];
                $out['lines'][] = "#{$r->id}: no one to send to (add an email address to the reminder)";
                continue;
            }
            $subject = 'Contract reminder: '.$r->subject.' ('.$r->contract_number.')';
            $body = "Contract: {$r->contract_title} ({$r->contract_number})\nWith: {$r->counterparty_name}\n"
                ."Reminder: {$r->subject}\nDate: {$r->reminder_date}\nPriority: {$r->priority}\n"
                .($r->description ? "\n{$r->description}\n" : '')
                ."\nOpen the contract: ".self::siteUrl().'/index.php/contract/'.$r->contract_id."\n";
            if ($dryRun) {
                $out['lines'][] = "#{$r->id} would go to {$to}: {$subject}";
                ++$out['sent'];
                continue;
            }
            $ok = true;
            foreach (explode(',', $to) as $addr) {
                $ok = \AhgCore\Services\EmailService::send(trim($addr), $subject, $body, ['log_as' => 'Contract reminder']) && $ok;
            }
            if ($ok) {
                self::history((int) $r->contract_id, 'reminder_sent', null, $to, null, $mark);
                ++$out['sent'];
                $out['lines'][] = "#{$r->id} sent to {$to}";
            } else {
                ++$out['failed'];
                $out['lines'][] = "#{$r->id}: sending to {$to} failed (see the error log)";
            }
        }

        return $out;
    }

    /** Comma list of valid addresses, '' for none, null if any is invalid. */
    private static function emails(string $raw): ?string
    {
        $list = array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', $raw))));
        foreach ($list as $e) {
            if (!filter_var($e, FILTER_VALIDATE_EMAIL)) {
                return null;
            }
        }

        return implode(',', $list);
    }

    private static function userEmail($userId): ?string
    {
        return $userId ? (DB::table('user')->where('id', (int) $userId)->value('email') ?: null) : null;
    }

    private static function siteUrl(): string
    {
        $url = DB::table('setting as s')->join('setting_i18n as si', 's.id', '=', 'si.id')
            ->where('s.name', 'siteBaseUrl')->value('si.value');

        return rtrim((string) ($url ?: (class_exists('sfConfig', false) ? \sfConfig::get('app_siteBaseUrl', '') : '')), '/');
    }

    private static function history(int $contractId, string $action, ?string $old, ?string $new, ?int $userId, ?string $notes = null): void
    {
        DB::table('ahg_contract_history')->insert([
            'contract_id' => $contractId, 'action' => $action, 'old_value' => $old,
            'new_value' => $new, 'notes' => $notes, 'user_id' => $userId,
        ]);
    }
}
