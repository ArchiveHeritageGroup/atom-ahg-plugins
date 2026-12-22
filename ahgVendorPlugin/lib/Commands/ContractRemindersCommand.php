<?php

namespace AtomFramework\Console\Commands\Vendor;

use AtomFramework\Console\BaseCommand;

class ContractRemindersCommand extends BaseCommand
{
    protected string $name = 'vendor:contract-reminders';
    protected string $description = 'Email contract reminders that are due (once per reminder date)';
    protected string $detailedDescription = <<<'EOF'
    Sends every active contract reminder whose notice period has started
    (reminder date minus its days of notice) to its recipients, once per
    reminder date. Run it daily from cron.

      php bin/atom vendor:contract-reminders
      php bin/atom vendor:contract-reminders --dry-run
    EOF;

    protected function configure(): void
    {
        $this->addOption('dry-run', null, 'List what would be sent, send nothing');
    }

    protected function handle(): int
    {
        $root = $this->getPluginsRoot();
        require_once $root.'/ahgVendorPlugin/lib/Service/ContractReminderService.php';
        if (!class_exists('\AhgCore\Services\EmailService', false)) {
            require_once $root.'/ahgCorePlugin/lib/Services/EmailService.php';
        }
        $r = \AtomFramework\Services\ContractReminderService::sendDue(date('Y-m-d'), $this->hasOption('dry-run'));
        foreach ($r['lines'] as $l) {
            $this->line($l);
        }
        $this->info(sprintf('%s %d, already sent %d, failed %d', $this->hasOption('dry-run') ? 'Would send' : 'Sent', $r['sent'], $r['skipped'], $r['failed']));

        return $r['failed'] > 0 ? 1 : 0;
    }
}
