<?php

namespace AtomFramework\Console\Commands\Embargo;

use AtomFramework\Console\BaseCommand;
use Illuminate\Database\Capsule\Manager as DB;

class ProcessCommand extends BaseCommand
{
    protected string $name = 'embargo:process';
    protected string $description = 'Process embargo expiry: auto-lift and send notifications';
    protected string $detailedDescription = <<<'EOF'
    Processes embargo expiry operations. Should be run daily via cron (recommended: 6am).

    Operations performed:
    1. Lift embargoes with end_date < today and auto_release=1
    2. Send expiry warning notifications (30, 7, 1 days before)

    Examples:
      php bin/atom embargo:process                    # Process all operations
      php bin/atom embargo:process --dry-run          # Preview without changes
      php bin/atom embargo:process --notify-only      # Only send notifications
      php bin/atom embargo:process --lift-only         # Only lift expired embargoes
      php bin/atom embargo:process --warn-days=14,7,3 # Custom warning intervals

    Cron setup:
      0 6 * * * cd /usr/share/nginx/archive && php bin/atom embargo:process
    EOF;

    protected function configure(): void
    {
        $this->addOption('dry-run', null, 'Preview changes without executing');
        $this->addOption('notify-only', null, 'Only send expiry notifications');
        $this->addOption('lift-only', null, 'Only lift expired embargoes');
        $this->addOption('warn-days', null, 'Days before expiry to warn (comma-separated)', '30,7,1');
    }

    protected function handle(): int
    {
        $pluginDir = dirname(__DIR__, 2);
        require_once $pluginDir . '/lib/Services/EmbargoService.php';
        require_once $pluginDir . '/lib/Services/EmbargoNotificationService.php';

        $dryRun = $this->hasOption('dry-run');
        $runAll = !$this->hasOption('notify-only') && !$this->hasOption('lift-only');
        $warnDays = array_map('intval', explode(',', $this->option('warn-days')));

        if ($dryRun) {
            $this->comment('*** DRY RUN MODE - No changes will be made ***');
        }

        $this->info('Starting embargo processing...');

        $results = [
            'lifted' => 0,
            'notifications_sent' => 0,
            'notifications_failed' => 0,
            'errors' => [],
        ];

        // 1. Lift expired embargoes
        if ($runAll || $this->hasOption('lift-only')) {
            $liftResults = $this->liftExpiredEmbargoes($dryRun);
            $results['lifted'] = $liftResults['lifted'];
            $results['errors'] = array_merge($results['errors'], $liftResults['errors']);
        }

        // 2. Send expiry notifications
        if ($runAll || $this->hasOption('notify-only')) {
            $notifyResults = $this->sendExpiryNotifications($warnDays, $dryRun);
            $results['notifications_sent'] = $notifyResults['sent'];
            $results['notifications_failed'] = $notifyResults['failed'];
        }

        // Summary
        $this->info('=== Processing Complete ===');
        $this->line("Embargoes lifted: {$results['lifted']}");
        $this->line("Notifications sent: {$results['notifications_sent']}");
        $this->line("Notifications failed: {$results['notifications_failed']}");

        if (!empty($results['errors'])) {
            $this->error('Errors encountered:');
            foreach ($results['errors'] as $err) {
                $this->error("  - {$err}");
            }
        }

        return empty($results['errors']) ? 0 : 1;
    }

    private function liftExpiredEmbargoes(bool $dryRun): array
    {
        $this->info('Checking for expired embargoes to lift...');

        $today = date('Y-m-d');

        $expiredEmbargoes = DB::table('rights_embargo as e')
            ->leftJoin('information_object_i18n as ioi', function ($join) {
                $join->on('e.object_id', '=', 'ioi.id')
                    ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->where('e.status', 'active')
            ->where('e.auto_release', true)
            ->whereNotNull('e.end_date')
            ->where('e.end_date', '<', $today)
            ->select(['e.*', 'ioi.title as object_title'])
            ->get();

        $results = [
            'lifted' => 0,
            'errors' => [],
        ];

        if ($expiredEmbargoes->isEmpty()) {
            $this->line('No expired embargoes found');

            return $results;
        }

        $this->info("Found {$expiredEmbargoes->count()} expired embargoes");

        $notificationService = new \ahgExtendedRightsPlugin\Services\EmbargoNotificationService();

        foreach ($expiredEmbargoes as $embargo) {
            $title = $embargo->object_title ?? "Object #{$embargo->object_id}";

            if ($dryRun) {
                $this->comment("[DRY RUN] Would lift: {$title} (embargo #{$embargo->id}, ended {$embargo->end_date})");
                $results['lifted']++;

                continue;
            }

            try {
                DB::table('rights_embargo')
                    ->where('id', $embargo->id)
                    ->update([
                        'status' => 'lifted',
                        'lifted_at' => date('Y-m-d H:i:s'),
                        'lift_reason' => 'Auto-released after expiry date',
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);

                $results['lifted']++;
                $this->success("Lifted: {$title} (embargo #{$embargo->id})");

                try {
                    $notificationService->sendLiftedNotification($embargo, 'Auto-released after expiry date');
                } catch (\Exception $e) {
                    $this->warning("Failed to send lifted notification for embargo #{$embargo->id}: " . $e->getMessage());
                }
            } catch (\Exception $e) {
                $results['errors'][] = "Failed to lift embargo #{$embargo->id}: " . $e->getMessage();
                $this->error("Error lifting embargo #{$embargo->id}: " . $e->getMessage());
            }
        }

        return $results;
    }

    private function sendExpiryNotifications(array $warnDays, bool $dryRun): array
    {
        $this->info('Checking for embargoes expiring soon...');

        $results = [
            'sent' => 0,
            'failed' => 0,
        ];

        $notificationService = new \ahgExtendedRightsPlugin\Services\EmbargoNotificationService();

        foreach ($warnDays as $days) {
            $targetDate = date('Y-m-d', strtotime("+{$days} days"));

            $expiringEmbargoes = DB::table('rights_embargo as e')
                ->leftJoin('information_object_i18n as ioi', function ($join) {
                    $join->on('e.object_id', '=', 'ioi.id')
                        ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
                })
                ->where('e.status', 'active')
                ->where('e.end_date', $targetDate)
                ->where(function ($q) use ($days) {
                    $q->whereNull('e.notify_before_days')
                        ->orWhere('e.notify_before_days', '>=', $days);
                })
                ->select(['e.*', 'ioi.title as object_title'])
                ->get();

            if ($expiringEmbargoes->isEmpty()) {
                continue;
            }

            $this->info("Found {$expiringEmbargoes->count()} embargoes expiring in {$days} days");

            foreach ($expiringEmbargoes as $embargo) {
                $title = $embargo->object_title ?? "Object #{$embargo->object_id}";

                $alreadyNotified = $this->hasRecentNotification($embargo->id, $days);
                if ($alreadyNotified) {
                    continue;
                }

                if ($dryRun) {
                    $this->comment("[DRY RUN] Would notify: {$title} ({$days} days warning)");
                    $results['sent']++;

                    continue;
                }

                try {
                    $sent = $notificationService->sendExpiryNotification($embargo, $days);
                    if ($sent) {
                        $results['sent']++;
                        $this->success("Sent {$days}-day warning: {$title}");
                    } else {
                        $results['failed']++;
                        $this->warning("Failed to send warning for: {$title} (no recipients)");
                    }
                } catch (\Exception $e) {
                    $results['failed']++;
                    $this->error("Error sending notification for embargo #{$embargo->id}: " . $e->getMessage());
                }
            }
        }

        if ($results['sent'] === 0 && $results['failed'] === 0) {
            $this->line('No embargoes require notification');
        }

        return $results;
    }

    private function hasRecentNotification(int $embargoId, int $days): bool
    {
        try {
            // Optional table (none of the plugins creates it); embargo_audit is the fallback.
            $tableExists = DB::schema()->hasTable('embargo_notification_log');
            if (!empty($tableExists)) {
                return DB::table('embargo_notification_log')
                    ->where('embargo_id', $embargoId)
                    ->where('notification_type', 'expiry_warning')
                    ->where('days_before', $days)
                    ->where('sent_at', '>=', date('Y-m-d 00:00:00'))
                    ->exists();
            }

            return DB::table('embargo_audit')
                ->where('embargo_id', $embargoId)
                ->where('action', 'notification_expiry_warning')
                ->where('performed_at', '>=', date('Y-m-d 00:00:00'))
                ->whereRaw("JSON_EXTRACT(details, '$.days_before') = ?", [$days])
                ->exists();
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            return false;
        }
    }
}
