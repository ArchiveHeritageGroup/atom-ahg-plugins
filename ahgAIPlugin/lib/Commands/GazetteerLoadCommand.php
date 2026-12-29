<?php

namespace AtomFramework\Console\Commands\Ai;

use AtomFramework\Console\BaseCommand;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * bin/atom ai:gazetteer-load - the same load as the Symfony task (lib/task/aiGazetteerLoadTask),
 * for sites whose php symfony does not list plugin tasks (stock base AtoM).
 */
class GazetteerLoadCommand extends BaseCommand
{
    protected string $name = 'ai:gazetteer-load';
    protected string $description = 'Load GeoNames country files into the offline place-name gazetteer';
    protected string $detailedDescription = <<<'EOF'
    Files are GeoNames country dumps (.txt or .zip, CC BY 4.0); nothing is fetched from the web.

    Examples:
      php bin/atom ai:gazetteer-load /tmp/ZA.zip /tmp/LS.zip
    EOF;

    protected function configure(): void
    {
        $this->addArgument('files', 'Gazetteer files (.txt or .zip, GeoNames columns), one or more', true);
        $this->addOption('source', null, 'Name recorded against these places', 'geonames');
    }

    protected function handle(): int
    {
        require_once dirname(__DIR__) . '/Services/GazetteerService.php';
        if (!DB::schema()->hasTable(\AhgAIPlugin\Services\GazetteerService::TABLE)) {
            $this->error('The table ahg_gazetteer_place is missing: apply the plugin schema first.');

            return 1;
        }
        // Every positional argument is a file (BaseCommand keeps only the first as 'files').
        $files = array_values(array_filter($this->argv, fn ($a) => '' !== $a && '-' !== $a[0]));
        $svc = new \AhgAIPlugin\Services\GazetteerService();
        foreach ($files as $file) {
            if (!is_readable($file)) {
                $this->error("Cannot read {$file}");

                return 1;
            }
            $this->line(sprintf('%s: %d spelling(s) added.', $file, $svc->load($file, (string) $this->option('source'))));
        }
        $this->info(\AhgAIPlugin\Services\GazetteerService::count() . ' spelling(s) in the gazetteer.');

        return 0;
    }
}
