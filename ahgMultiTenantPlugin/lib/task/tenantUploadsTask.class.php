<?php

/**
 * php symfony tenant:uploads [--apply]
 *
 * Lists masters of tenant records that are not in the tenant's upload folder
 * (/uploads/r/<repository slug>/). Reports only, unless --apply is given.
 */
class tenantUploadsTask extends arBaseTask
{
    protected function configure()
    {
        $this->addOptions([
            new sfCommandOption('application', null, sfCommandOption::PARAMETER_OPTIONAL, 'The application name', 'qubit'),
            new sfCommandOption('env', null, sfCommandOption::PARAMETER_REQUIRED, 'The environment', 'cli'),
            new sfCommandOption('apply', null, sfCommandOption::PARAMETER_NONE, 'Move the folders and repoint the digital objects (back up first)'),
        ]);
        $this->namespace = 'tenant';
        $this->name = 'uploads';
        $this->briefDescription = 'Report (or with --apply, move) tenant files outside the tenant upload folder';
        $this->detailedDescription = <<<'EOF'
New uploads already go to /uploads/r/<repository slug>/, which is the tenant's
folder. Files stay where they were when a record moves to another repository.
This lists them. With --apply each folder is moved and its digital object rows
repointed; a folder shared with a record outside the tenant is skipped. Paths
copied into other tables (IIIF and media caches) are not rewritten: rebuild
those caches afterwards. Back up the database and the files first.
EOF;
    }

    public function execute($arguments = [], $options = [])
    {
        parent::execute($arguments, $options);
        $bootstrap = sfConfig::get('sf_root_dir').'/atom-framework/bootstrap.php';
        if (file_exists($bootstrap)) {
            require_once $bootstrap;
        }
        require_once dirname(__DIR__).'/Services/TenantUploads.php';

        $rows = \AhgMultiTenant\Services\TenantUploads::misplaced();
        foreach ($rows as $r) {
            $result = !empty($options['apply']) ? \AhgMultiTenant\Services\TenantUploads::move($r, sfConfig::get('sf_web_dir')) : 'would move';
            $this->log(sprintf('%s  object %d  %s%s -> %s  %s', $r['tenant'], $r['object_id'], $r['path'], $r['name'], $r['target'], $result));
        }
        $this->logSection('tenant', sprintf('%d file(s) outside their tenant folder%s', count($rows), empty($options['apply']) ? ' (report only)' : ''));
    }
}
