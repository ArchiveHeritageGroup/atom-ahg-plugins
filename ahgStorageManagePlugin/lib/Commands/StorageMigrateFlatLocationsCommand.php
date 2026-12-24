<?php

namespace AtomFramework\Console\Commands\Storage;

use AhgStorageManage\Services\StorageFlatMigrationService;
use AtomFramework\Console\BaseCommand;

/**
 * storage:migrate-flat-locations through bin/atom, for sites whose AtoM does
 * not load plugin tasks into `php symfony`. Same service and output as the
 * symfony task (lib/task/storageMigrateFlatLocationsTask.class.php).
 */
class StorageMigrateFlatLocationsCommand extends BaseCommand
{
    protected string $name = 'storage:migrate-flat-locations';

    protected string $description = 'Place physical objects in the storage location tree from the old flat location fields (report only, unless --apply is given)';

    protected string $detailedDescription = <<<'EOF'
Without --apply it reports what it would do and changes nothing:

  php atom-framework/bin/atom storage:migrate-flat-locations
  php atom-framework/bin/atom storage:migrate-flat-locations --apply
  php atom-framework/bin/atom storage:migrate-flat-locations --free-text-type=room --apply

The old fields are read, never changed or deleted.
EOF;

    protected function configure(): void
    {
        $this->addOption('apply', null, 'Write the changes. Without this, only report');
        $this->addOption('free-text-type', null, 'File objects that have only free-text locations under a root location of this type');
        $this->addOption('culture', null, 'Culture to read object names and free text in', 'en');
    }

    protected function handle(): int
    {
        $dir = dirname(__DIR__).'/Services';
        require_once $dir.'/StorageLocationService.php';
        require_once $dir.'/StorageMovementService.php';
        require_once $dir.'/StorageFlatMigrationService.php';

        $apply = $this->hasOption('apply');
        $freeTextType = (string) $this->option('free-text-type', '');
        $service = new StorageFlatMigrationService((string) $this->option('culture', 'en') ?: 'en');

        try {
            $report = $service->run($apply, array_filter(['free_text_type' => '' !== $freeTextType ? $freeTextType : null]));
        } catch (\Exception $e) {
            $this->error('Nothing was changed: '.$e->getMessage());

            return 1;
        }

        $verb = $apply ? 'created' : 'would be created';

        foreach ($report['locations_created'] as $label) {
            $this->line('location  '.$label.' - '.$verb);
        }

        foreach ($report['placed'] as $row) {
            $this->line(sprintf('object    %s (%d) -> %s, from %s', $row['name'], $row['object_id'], $row['path'], $row['source']));
        }

        foreach ($report['skipped'] as $row) {
            $this->line(sprintf('skipped   %s (%d): %s', $row['name'], $row['object_id'], $row['reason']));
        }

        $this->info(sprintf(
            '%s: %d location(s) %s, %d reused, %d object(s) %s, %d left alone.',
            $apply ? 'Done' : 'Dry run, nothing changed',
            count($report['locations_created']),
            $verb,
            count($report['locations_reused']),
            count($report['placed']),
            $apply ? 'placed' : 'would be placed',
            count($report['skipped'])
        ));

        if (!$apply) {
            $this->line('Run again with --apply to write this.');
        }

        return 0;
    }
}
