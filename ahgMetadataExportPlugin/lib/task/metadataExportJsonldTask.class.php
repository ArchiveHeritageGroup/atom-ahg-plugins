<?php

/**
 * metadata:export-jsonld - the whole catalogue, or one repository, as a single
 * JSON-LD file in schema.org or RiC-O (#297). No record limit.
 *
 * By default it answers as a signed-out visitor: published descriptions that no
 * classification, donor restriction, embargo, ICIP or ODRL rule hides, which is
 * what a public linked data dump should hold. --staff gives the editor view
 * (every description; drafts only with --include-drafts).
 *
 * @package    ahgMetadataExportPlugin
 * @author     The Archive and Heritage Group (Pty) Ltd
 */
class metadataExportJsonldTask extends arBaseTask
{
    protected function configure()
    {
        $this->addOptions([
            new sfCommandOption('application', null, sfCommandOption::PARAMETER_OPTIONAL, 'The application name', 'qubit'),
            new sfCommandOption('env', null, sfCommandOption::PARAMETER_REQUIRED, 'The environment', 'cli'),
            new sfCommandOption('connection', null, sfCommandOption::PARAMETER_REQUIRED, 'The connection name', 'propel'),
            new sfCommandOption('type', null, sfCommandOption::PARAMETER_REQUIRED, 'descriptions, authorities or repositories', 'descriptions'),
            new sfCommandOption('vocabulary', null, sfCommandOption::PARAMETER_REQUIRED, 'schema-org or rico', 'schema-org'),
            new sfCommandOption('repository', null, sfCommandOption::PARAMETER_OPTIONAL, 'Repository ID (descriptions only)', null),
            new sfCommandOption('output', null, sfCommandOption::PARAMETER_REQUIRED, 'Output file (.jsonld)', null),
            new sfCommandOption('staff', null, sfCommandOption::PARAMETER_NONE, 'Editor view instead of the public view'),
            new sfCommandOption('include-drafts', null, sfCommandOption::PARAMETER_NONE, 'With --staff: include draft descriptions'),
        ]);

        $this->namespace = 'metadata';
        $this->name = 'export-jsonld';
        $this->briefDescription = 'Export descriptions, authority records or repositories as one JSON-LD file';
        $this->detailedDescription = <<<'EOF'
Examples:
  php symfony metadata:export-jsonld --type=descriptions --vocabulary=rico --output=/exports/catalogue.jsonld
  php symfony metadata:export-jsonld --type=authorities --output=/exports/authorities.jsonld
  php symfony metadata:export-jsonld --type=descriptions --repository=5 --staff --include-drafts --output=/exports/repo5.jsonld
EOF;
    }

    public function execute($arguments = [], $options = [])
    {
        parent::execute($arguments, $options);

        $pluginDir = sfConfig::get('sf_plugins_dir').'/ahgMetadataExportPlugin';
        foreach (['Contracts/ExporterInterface', 'Exporters/AbstractRdfExporter', 'Exporters/SchemaOrgExporter', 'Exporters/RicoExporter', 'Services/JsonLdBulkExportService'] as $file) {
            require_once $pluginDir.'/lib/'.$file.'.php';
        }
        $service = '\AhgMetadataExport\Services\JsonLdBulkExportService';

        if (!in_array($options['type'], $service::TYPES, true) || !in_array($options['vocabulary'], $service::VOCABULARIES, true)) {
            $this->logSection('error', '--type must be one of '.implode(', ', $service::TYPES).'; --vocabulary one of '.implode(', ', $service::VOCABULARIES));

            return 1;
        }
        if (!$options['output']) {
            $this->logSection('error', 'Give --output=/path/file.jsonld');

            return 1;
        }

        $exporter = new $service(null, (bool) $options['staff']);
        $type = $options['type'];
        $repositoryId = 'descriptions' === $type && $options['repository'] ? (int) $options['repository'] : null;
        $drafts = (bool) $options['include-drafts'];

        // Pages of 1000 ids with the Propel cache cleared between them, so memory
        // stays flat on a large catalogue.
        $ids = (function () use ($exporter, $type, $repositoryId, $drafts) {
            $after = 0;
            while ($page = $exporter->candidateIds($type, $repositoryId, $drafts, 1000, $after)) {
                foreach ($page as $id) {
                    yield $id;
                }
                $after = end($page);
                QubitObject::clearCache();
            }
        })();

        $handle = fopen($options['output'], 'w');
        if (!$handle) {
            $this->logSection('error', 'Cannot write '.$options['output']);

            return 1;
        }
        $count = $exporter->write($handle, $type, $options['vocabulary'], $ids);
        fclose($handle);

        $this->logSection('jsonld', sprintf('%d %s written to %s (%s view)', $count, $type, $options['output'], $options['staff'] ? 'staff' : 'public'));

        return 0;
    }
}
