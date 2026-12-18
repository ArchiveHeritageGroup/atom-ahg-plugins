<?php

/**
 * Kept so existing scripts that call `php symfony ric:install-provenance-menu` do not fail.
 *
 * The "Provenance graph" entry is now registered by the plugin itself (AhgNav), so it
 * shows while the plugin is enabled and disappears when it is disabled. This task
 * used to write a row into AtoM's menu table, which outlived the plugin (#273).
 * A row written earlier does not duplicate the entry: the theme skips AhgNav
 * entries whose address the menu table already links. An administrator can delete
 * the old row in Admin > Menus.
 */
class ricInstallProvenanceMenuTask extends sfBaseTask
{
    protected function configure()
    {
        $this->addOptions([
            new sfCommandOption('application', null, sfCommandOption::PARAMETER_OPTIONAL, 'The application name', 'qubit'),
            new sfCommandOption('env', null, sfCommandOption::PARAMETER_REQUIRED, 'The environment', 'cli'),
            new sfCommandOption('parent', null, sfCommandOption::PARAMETER_OPTIONAL, 'Ignored (kept for old scripts)', 'manage'),
        ]);

        $this->namespace = 'ric';
        $this->name = 'install-provenance-menu';
        $this->briefDescription = 'No longer needed: the Provenance graph menu entry comes from the plugin';
    }

    public function execute($arguments = [], $options = [])
    {
        $this->logSection('ric', 'Nothing to do: the "Provenance graph" menu entry is registered by the plugin and follows its enablement.');
    }
}
