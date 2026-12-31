<?php

/**
 * php symfony reparative:scan
 *
 * Scan descriptions for listed terms and fill the review queue. Read-only on
 * the descriptions themselves; it writes only the plugin's match table.
 *
 *   php symfony reparative:scan                 # every description
 *   php symfony reparative:scan --root-id=1234  # one record and everything below it
 *
 * Safe to schedule (weekly cron): decisions already taken are kept, matches
 * that are no longer in the text leave the queue.
 */
class reparativeScanTask extends sfBaseTask
{
    protected function configure()
    {
        $this->addOptions([
            new sfCommandOption('application', null, sfCommandOption::PARAMETER_OPTIONAL, 'The application name', true),
            new sfCommandOption('env', null, sfCommandOption::PARAMETER_REQUIRED, 'The environment', 'cli'),
            new sfCommandOption('connection', null, sfCommandOption::PARAMETER_REQUIRED, 'The connection name', 'propel'),
            new sfCommandOption('root-id', null, sfCommandOption::PARAMETER_OPTIONAL, 'information_object.id: scan this record and its descendants'),
            new sfCommandOption('user-id', null, sfCommandOption::PARAMETER_OPTIONAL, 'user.id recorded as having run the scan'),
        ]);

        $this->namespace = 'reparative';
        $this->name = 'scan';
        $this->briefDescription = 'Scan descriptions for listed harmful or outdated terms (no records are changed)';
    }

    public function execute($arguments = [], $options = [])
    {
        $cfg = ProjectConfiguration::getApplicationConfiguration('qubit', 'cli', false);
        sfContext::createInstance($cfg);

        require_once dirname(__DIR__).'/TermScanner.php';
        require_once dirname(__DIR__).'/Services/ReparativeService.php';

        $result = (new \AhgReparative\Services\ReparativeService())->scan(
            $options['root-id'] ? (int) $options['root-id'] : null,
            $options['user-id'] ? (int) $options['user-id'] : null,
            function (int $records, int $found) {
                $this->logSection('reparative', sprintf('%d records, %d matches so far', $records, $found));
            }
        );

        $this->logSection('reparative', sprintf('Scan #%d done: %d records, %d matches', $result['run_id'], $result['records'], $result['matches']));

        return 0;
    }
}
