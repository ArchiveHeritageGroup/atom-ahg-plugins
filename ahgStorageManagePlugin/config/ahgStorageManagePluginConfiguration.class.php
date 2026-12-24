<?php

class ahgStorageManagePluginConfiguration extends sfPluginConfiguration
{
    public static $summary = 'High-performance physical storage browse and management';

    public static $version = '1.0.0';

    public function initialize()
    {
        // Contribute this plugin's navigation entry.
        //
        // Registered here rather than named by a theme, so the entry exists
        // exactly while this plugin is enabled and appears on any theme.
        // Without it the plugin was reachable only by typing its URL.
        if (class_exists('AhgNav')) {
            AhgNav::register('manage', 'StorageManage', [
                'url' => '/index.php/physicalobject/browse',
                'label' => 'Storage Manage',
                'credentials' => ['editor', 'administrator'],
                'weight' => 70,
            ]);

            // Same reasoning as above: without an entry the storage-location
            // screens are reachable only by typing the URL. Heratio carries the
            // matching link (v1.155.1), so the two read the same way.
            AhgNav::register('manage', 'StorageLocations', [
                'url' => '/index.php/storageLocation/browse',
                'label' => 'Storage Locations',
                'credentials' => ['editor', 'administrator'],
                'weight' => 71,
            ]);

            // Scan an object number or barcode to find, confirm or move an item.
            AhgNav::register('manage', 'StorageScan', [
                'url' => '/index.php/storage/scan',
                'label' => 'Scan to find or move',
                'credentials' => ['editor', 'administrator'],
                'weight' => 72,
            ]);
        }

        $this->registerAutoloader();

        $this->dispatcher->connect('routing.load_configuration', [$this, 'loadRoutes']);

        $enabledModules = sfConfig::get('sf_enabled_modules', []);
        $enabledModules[] = 'storageManage';
        $enabledModules[] = 'physicalobject';
        // A plugin module absent from this list throws sfConfigurationException
        // on every request, before the action class is even loaded.
        $enabledModules[] = 'storageLocation';
        $enabledModules[] = 'storageScan';
        sfConfig::set('sf_enabled_modules', $enabledModules);
    }

    protected function registerAutoloader()
    {
        spl_autoload_register(function ($class) {
            if (strpos($class, 'AhgStorageManage\\') === 0) {
                $relativePath = str_replace('AhgStorageManage\\', '', $class);
                $relativePath = str_replace('\\', DIRECTORY_SEPARATOR, $relativePath);
                $filePath = __DIR__ . '/../lib/' . $relativePath . '.php';

                if (file_exists($filePath)) {
                    require_once $filePath;

                    return true;
                }
            }

            return false;
        });
    }

    public function loadRoutes(sfEvent $event)
    {
        $router = new \AtomFramework\Routing\RouteLoader('storageManage');

        $router->any('physicalobject_browse_override', '/physicalobject/browse', 'browse');
        $router->any('physicalobject_autocomplete_override', '/physicalobject/autocomplete', 'autocomplete');
        // boxList is deliberately NOT overridden.
        //
        // Base AtoM links to it from the physical object view as a RESOURCE
        // route carrying the slug, and its action needs that resource. Routing
        // /physicalobject/boxList without a slug gave an action that could never
        // succeed - it demanded a resource the route was incapable of supplying,
        // so every visit was a 404. This plugin's copy of executeBoxList was
        // identical to base's apart from a guard cushioning that very failure.
        $router->any('physicalobject_holdings_export_override', '/physicalobject/holdingsReportExport', 'holdingsReportExport');
        // Delete. Base AtoM ships its own physicalobject module, and a base app module always wins over a
        // plugin module of the same name, so /<slug>/physicalobject/delete ran base's Propel delete, which
        // leaves the physical_object_extended row behind. Routed here, the delete goes through
        // StorageCrudService::delete, which removes it.
        $router->any('physicalobject_delete_override', '/:slug/physicalobject/delete', 'delete', ['slug' => '[^/;]+']);

        $router->register($event->getSubject());
    }
}
