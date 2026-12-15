<?php

/**
 * ahgFunctionsDocsPlugin configuration (#148).
 */
class ahgFunctionsDocsPluginConfiguration extends sfPluginConfiguration
{
    public static $summary = 'Browsable catalogue of routes, CLI tasks and services';
    public static $version = '1.0.0';

    public function initialize()
    {
        $enabledModules = sfConfig::get('sf_enabled_modules', []);
        $enabledModules[] = 'functionsDocs';
        sfConfig::set('sf_enabled_modules', $enabledModules);

        // Navigation entry: the catalogue had no link.
        if (class_exists('AhgNav')) {
            AhgNav::register('manage', 'FunctionsCatalogue', [
                'url' => '/index.php/admin/docs/catalogue',
                'label' => 'Functions catalogue',
                'credentials' => ['administrator'],
                'weight' => 90,
            ]);
        }
    }
}
