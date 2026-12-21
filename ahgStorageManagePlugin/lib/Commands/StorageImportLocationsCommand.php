<?php

namespace AtomFramework\Console\Commands\Storage;

use AhgStorageManage\Services\StorageLocationCsvService;
use AtomFramework\Console\BaseCommand;

/** Storage locations from a CSV file (#237): the web import without its row limit. */
class StorageImportLocationsCommand extends BaseCommand
{
    protected string $name = 'storage:import-locations';

    protected string $description = 'Load storage locations from a CSV file (checks only, unless --apply is given)';

    protected string $detailedDescription = <<<'EOF'
Without --apply the file is checked and nothing is changed:

  php atom-framework/bin/atom storage:import-locations locations.csv
  php atom-framework/bin/atom storage:import-locations locations.csv --apply

The columns are on the page Manage > Storage Locations > Import CSV.
EOF;

    protected function configure(): void
    {
        $this->addArgument('file', 'The CSV file', true);
        $this->addOption('apply', null, 'Save the locations. Without this, only check the file');
    }

    protected function handle(): int
    {
        $file = (string) $this->argument('file');

        if (!is_file($file) || !is_readable($file)) {
            $this->error('Cannot read '.$file);

            return 1;
        }

        require_once dirname(__DIR__).'/Services/StorageLocationService.php';
        require_once dirname(__DIR__).'/Services/StorageLocationCsvService.php';

        $report = (new StorageLocationCsvService())->import($file, $this->hasOption('apply'));

        foreach ($report['errors'] as $error) {
            $this->error($error);
        }

        if ($report['ignored']) {
            $this->warning('Columns not used: '.implode(', ', $report['ignored']));
        }

        if ($report['errors']) {
            $this->line('Nothing was saved.');

            return 1;
        }

        $this->info(sprintf('%d row(s): %d location(s) %s, %d already there.', $report['rows'], count($report['created']), $report['saved'] ? 'added' : 'would be added', $report['existing']));

        if (!$report['saved']) {
            $this->line('Run again with --apply to save them.');
        }

        return 0;
    }
}
