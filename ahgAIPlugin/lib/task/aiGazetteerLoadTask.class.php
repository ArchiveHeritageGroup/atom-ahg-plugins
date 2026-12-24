<?php

/**
 * ai:gazetteer-load - load an offline gazetteer for the place-name review list
 * on /ai/places (atom-ahg-plugins#196, twin of heratio#1524).
 *
 * Takes files already on disk: GeoNames country files (ZA.zip, LS.txt, ... from
 * the GeoNames export, CC BY 4.0) or any file in the same tab-separated shape.
 * Never downloads anything. Re-loading a file adds nothing new.
 */
class aiGazetteerLoadTask extends sfBaseTask
{
    protected function configure()
    {
        $this->addArguments([
            new sfCommandArgument('files', sfCommandArgument::REQUIRED | sfCommandArgument::IS_ARRAY, 'Gazetteer files (.txt or .zip, GeoNames columns)'),
        ]);
        $this->addOptions([
            new sfCommandOption('application', null, sfCommandOption::PARAMETER_OPTIONAL, 'The application name', 'qubit'),
            new sfCommandOption('env', null, sfCommandOption::PARAMETER_REQUIRED, 'The environment', 'cli'),
            new sfCommandOption('source', null, sfCommandOption::PARAMETER_OPTIONAL, 'Name recorded against these places', 'geonames'),
        ]);
        $this->namespace = 'ai';
        $this->name = 'gazetteer-load';
        $this->briefDescription = 'Load an offline gazetteer (GeoNames country files) for the place-name review list';
        $this->detailedDescription = <<<'EOD'
Examples:
  [php symfony ai:gazetteer-load /tmp/ZA.zip /tmp/LS.zip|INFO]
EOD;
    }

    public function execute($arguments = [], $options = [])
    {
        sfContext::createInstance($this->configuration);
        \AhgCore\Core\AhgDb::init();
        require_once dirname(__DIR__) . '/Services/GazetteerService.php';
        if (!\Illuminate\Database\Capsule\Manager::schema()->hasTable(\AhgAIPlugin\Services\GazetteerService::TABLE)) {
            $this->logSection('gazetteer', 'The table ahg_gazetteer_place is missing: apply the plugin schema first.', null, 'ERROR');

            return 1;
        }
        $svc = new \AhgAIPlugin\Services\GazetteerService();
        foreach ($arguments['files'] as $file) {
            if (!is_readable($file)) {
                $this->logSection('gazetteer', "Cannot read {$file}", null, 'ERROR');

                return 1;
            }
            $this->logSection('gazetteer', sprintf('%s: %d spelling(s) added.', $file, $svc->load($file, (string) $options['source'])));
        }
        $this->logSection('gazetteer', \AhgAIPlugin\Services\GazetteerService::count() . ' spelling(s) in the gazetteer.');

        return 0;
    }
}
