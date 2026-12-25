<?php

namespace AtomFramework\Console\Commands\DonorAgreement;

use AtomFramework\Console\BaseCommand;
use Illuminate\Database\Capsule\Manager as DB;

class ReminderSendCommand extends BaseCommand
{
    /** A reminder more overdue than this is marked missed, not emailed (status 'missed'). */
    private const OVERDUE_DAYS = 30;

    protected string $name = 'donor:reminders';
    protected string $description = 'Email donor agreement reminders that are due and mark lapsed agreements Expired';
    protected string $detailedDescription = <<<'EOF'
    Sends every active, unsent donor agreement reminder whose date has come
    (reminder date on or before today) to the addresses in its notify field,
    then marks it sent. A reminder more than 30 days overdue is not emailed:
    it is marked missed and recorded in the agreement history, so a site that
    starts the task late does not mail its whole backlog. Afterwards every
    Active agreement whose expiry date
    is before today is set to Expired. Run it daily from cron.

      php bin/atom donor:reminders
      php bin/atom donor:reminders --dry-run
    EOF;

    protected function configure(): void
    {
        $this->addOption('dry-run', null, 'List what would be sent and expired, change nothing');
    }

    protected function handle(): int
    {
        if (!class_exists('\AhgCore\Services\EmailService', false)) {
            require_once $this->getPluginsRoot().'/ahgCorePlugin/lib/Services/EmailService.php';
        }
        $dry = $this->hasOption('dry-run');
        $today = date('Y-m-d');
        $now = date('Y-m-d H:i:s');
        $sent = $failed = 0;

        // Reminders this far overdue are old news: record them as missed instead of emailing them.
        $cutoff = date('Y-m-d', strtotime('-'.self::OVERDUE_DAYS.' days'));
        $missed = DB::table('donor_agreement_reminder')
            ->where('status', 'active')
            ->where(function ($q) {
                $q->whereNull('is_sent')->orWhere('is_sent', 0);
            })
            ->where('reminder_date', '<', $cutoff)
            ->get(['id', 'donor_agreement_id', 'reminder_date']);
        foreach ($missed as $m) {
            $this->line("#{$m->id}: due {$m->reminder_date}, more than ".self::OVERDUE_DAYS.' days ago - '.($dry ? 'would be marked' : 'marked').' missed, not emailed');
            if (!$dry) {
                DB::table('donor_agreement_reminder')->where('id', $m->id)->where('status', 'active')->update(['status' => 'missed']);
                DB::table('donor_agreement_history')->insert([
                    'agreement_id' => $m->donor_agreement_id, 'action' => 'reminder_missed',
                    'notes' => 'reminder '.$m->id.' for '.$m->reminder_date.' was more than '.self::OVERDUE_DAYS.' days overdue; not emailed',
                ]);
            }
        }

        $due = DB::table('donor_agreement_reminder as r')
            ->join('donor_agreement as a', 'r.donor_agreement_id', '=', 'a.id')
            ->where('r.status', 'active')
            ->where(function ($q) {
                $q->whereNull('r.is_sent')->orWhere('r.is_sent', 0);
            })
            ->where('r.reminder_date', '<=', $today)
            ->where('r.reminder_date', '>=', $cutoff)
            ->orderBy('r.reminder_date')
            ->select('r.*', 'a.agreement_number', 'a.title as agreement_title', 'a.donor_name', 'a.expiry_date')
            ->get();

        foreach ($due as $r) {
            $list = array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', (string) $r->notification_recipients))));
            $bad = array_filter($list, fn ($e) => !filter_var($e, FILTER_VALIDATE_EMAIL));
            $to = array_values(array_diff($list, $bad));
            if ($bad) {
                $this->warning("#{$r->id}: skipping invalid address(es) ".implode(', ', $bad));
            }
            if (!$to) {
                ++$failed;
                $this->line("#{$r->id}: no valid address to send to (add one to the reminder's notify field)");
                continue;
            }
            $subject = 'Donor agreement reminder: '.$r->subject.' ('.$r->agreement_number.')';
            $body = "Agreement: {$r->agreement_title} ({$r->agreement_number})\n"
                .($r->donor_name ? "Donor: {$r->donor_name}\n" : '')
                ."Reminder: {$r->subject}\nType: ".str_replace('_', ' ', (string) $r->reminder_type)."\nDate: {$r->reminder_date}\n"
                .($r->expiry_date ? "Agreement expires: {$r->expiry_date}\n" : '')
                .($r->description ? "\n{$r->description}\n" : '')
                ."\nOpen the agreement: ".$this->siteUrl().'/index.php/donor/agreement/'.$r->donor_agreement_id."\n";
            $toStr = implode(',', $to);
            if ($dry) {
                ++$sent;
                $this->line("#{$r->id} would go to {$toStr}: {$subject}");
                continue;
            }
            $ok = true;
            foreach ($to as $addr) {
                $ok = \AhgCore\Services\EmailService::send($addr, $subject, $body, ['log_as' => 'Donor agreement reminder']) && $ok;
            }
            $this->log((int) $r->id, $toStr, $ok, $now);
            if ($ok) {
                DB::table('donor_agreement_reminder')->where('id', $r->id)->update(['is_sent' => 1, 'sent_at' => $now]);
                DB::table('donor_agreement_history')->insert([
                    'agreement_id' => $r->donor_agreement_id, 'action' => 'reminder_sent',
                    'new_value' => $toStr, 'notes' => 'reminder '.$r->id.' for '.$r->reminder_date,
                ]);
                ++$sent;
                $this->line("#{$r->id} sent to {$toStr}");
            } else {
                ++$failed;
                $this->line("#{$r->id}: sending to {$toStr} failed (see the error log)");
            }
        }

        $lapsed = DB::table('donor_agreement')
            ->where('status', 'active')
            ->whereNotNull('expiry_date')
            ->where('expiry_date', '<', $today)
            ->get(['id', 'agreement_number', 'expiry_date']);
        foreach ($lapsed as $a) {
            $this->line(($dry ? 'Would expire' : 'Expired')." agreement {$a->agreement_number} (expiry {$a->expiry_date})");
            if (!$dry) {
                DB::table('donor_agreement')->where('id', $a->id)->where('status', 'active')->update(['status' => 'expired']);
                DB::table('donor_agreement_history')->insert([
                    'agreement_id' => $a->id, 'action' => 'status_changed',
                    'old_value' => 'active', 'new_value' => 'expired', 'notes' => 'expiry date '.$a->expiry_date.' passed',
                ]);
            }
        }

        $this->info(sprintf('%s %d reminder(s), failed %d, missed %d; %s %d agreement(s)',
            $dry ? 'Would send' : 'Sent', $sent, $failed, count($missed), $dry ? 'would expire' : 'expired', count($lapsed)));

        return $failed > 0 ? 1 : 0;
    }

    /** Best effort: the log table arrived in a later migration. */
    private function log(int $reminderId, string $to, bool $ok, string $now): void
    {
        try {
            DB::table('donor_agreement_reminder_log')->insert([
                'donor_agreement_reminder_id' => $reminderId, 'sent_at' => $now, 'sent_to' => $to,
                'notification_method' => 'email', 'status' => $ok ? 'sent' : 'failed',
                'error_message' => $ok ? null : 'See the error log',
            ]);
        } catch (\Throwable $e) {
            // ponytail: no log table on an older install; the reminder row and history still record the send.
        }
    }

    private function siteUrl(): string
    {
        $url = DB::table('setting as s')->join('setting_i18n as si', 's.id', '=', 'si.id')
            ->where('s.name', 'siteBaseUrl')->value('si.value');

        return rtrim((string) ($url ?: (class_exists('sfConfig', false) ? \sfConfig::get('app_siteBaseUrl', '') : '')), '/');
    }
}
