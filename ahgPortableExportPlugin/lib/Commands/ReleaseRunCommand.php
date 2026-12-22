<?php

namespace AtomFramework\Console\Commands\Portable;

use AtomFramework\Console\BaseCommand;

/** Background half of versioned releases (catalogue#322): freezes and publishes. */
class ReleaseRunCommand extends BaseCommand
{
    protected string $name = 'portable:release-run';
    protected string $description = 'Run queued Portable Export release freezes and publishes';
    protected string $detailedDescription = <<<'EOF'
    The release pages start this in the background for each freeze or publish.
    Run with no option from cron (every 5 minutes) it picks up anything waiting:
    queued freezes, and approved versions whose publishing has not finished.

      php bin/atom portable:release-run
      php bin/atom portable:release-run --freeze=12
      php bin/atom portable:release-run --publish=4
    EOF;

    protected function configure(): void
    {
        $this->addOption('freeze', null, 'Run this freeze request id');
        $this->addOption('publish', null, 'Publish this approved release id');
    }

    protected function handle(): int
    {
        require_once $this->getPluginsRoot().'/ahgPortableExportPlugin/lib/Services/Release/PortableReleaseService.php';
        $svc = \AhgPortableExportPlugin\Services\Release\PortableReleaseService::boot();
        $db = \Illuminate\Database\Capsule\Manager::class;
        $failed = 0;

        $freezes = $this->option('freeze') ? [(int) $this->option('freeze')]
            : ($this->option('publish') ? [] : $db::table('portable_release_freeze_request')->where('status', 'queued')->orderBy('id')->pluck('id')->all());
        foreach ($freezes as $id) {
            $svc->runFreezeRequest((int) $id);
            $row = $db::table('portable_release_freeze_request')->where('id', $id)->first();
            $this->line('freeze '.$id.': '.($row->status ?? 'missing'));
            $failed += 'failed' === ($row->status ?? '') ? 1 : 0;
        }

        // Without an option, pick up approved versions never attempted (a failed one waits for Retry on its page).
        $publishes = $this->option('publish') ? [(int) $this->option('publish')]
            : ($this->option('freeze') ? [] : $db::table('portable_release')->where('status', 'approved')
                ->whereNull('last_error')
                ->orderBy('id')->pluck('id')->all());
        foreach ($publishes as $id) {
            $r = $svc->publish((int) $id);
            $this->line('publish '.$id.': '.($r['ok'] ? 'released' : 'not finished - '.$r['error']));
            $failed += $r['ok'] ? 0 : 1;
        }

        return $failed > 0 ? 1 : 0;
    }
}
