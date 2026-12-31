<?php

class ahgInformationObjectManagePluginConfiguration extends sfPluginConfiguration
{
    public static $summary = 'ISAD(G) information object CRUD management';
    public static $version = '1.0.0';

    public function initialize()
    {
        $this->registerAutoloader();

        $this->dispatcher->connect('routing.load_configuration', [$this, 'loadRoutes']);

        $enabledModules = sfConfig::get('sf_enabled_modules', []);
        $enabledModules[] = 'ioManage';
        $enabledModules[] = 'batchEdit';
        sfConfig::set('sf_enabled_modules', $enabledModules);
    }

    protected function registerAutoloader()
    {
        spl_autoload_register(function ($class) {
            if (strpos($class, 'AhgInformationObjectManage\\') === 0) {
                $relativePath = str_replace('AhgInformationObjectManage\\', '', $class);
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
        $router = new \AtomFramework\Routing\RouteLoader('ioManage');

        // Catch-all slug routes (checked last after prepending)
        // io_actor_autocomplete, io_repository_autocomplete, io_term_autocomplete,
        // io_term_create and io_generate_identifier moved to ahgCorePlugin: every
        // standard plugin calls them but declares only ahgCorePlugin, so they were
        // an undeclared cross-plugin dependency that broke a standalone install.
        $router->any('io_delete_override', '/informationobject/:slug/delete', 'delete');
        $router->any('io_sort_children', '/informationobject/:slug/sortChildren', 'sortChildren');

        // Digital object routes (checked after treeview, before slug catch-alls)
        // NB: URL must NOT be '/digitalobject/upload' - that is base AtoM's own
        // multi-file uploader endpoint (digitalobject/uploadAction). Shadowing it
        // broke the informationobject/multiFileUpload page (every file 404'd via
        // ioManage/doUpload). The doUpload page references this by route name
        // (@io_do_upload), so the URL is free to change.
        // 3-segment URL so base AtoM's 2-segment '/:module/:action' catch-all
        // cannot swallow it (a 2-segment '/digitalobject/x' always loses to base).
        $router->any('io_do_upload', '/digitalobject/attach/file', 'doUpload');
        $router->any('io_do_edit', '/digitalobject/:id/edit', 'doEdit', ['id' => '\d+']);
        $router->any('io_do_delete', '/digitalobject/:id/delete', 'doDelete', ['id' => '\d+']);

        // Treeview API routes
        $router->any('io_treeview', '/informationobject/treeview', 'treeview');
        $router->any('io_treeview_full', '/informationobject/treeviewFull', 'treeviewFull');
        $router->any('io_treeview_sort', '/informationobject/treeviewSort', 'treeviewSort');

        // Specific routes (checked first after prepending)

        $router->register($event->getSubject());

        // Batch edit and rename from the clipboard (#204). Three segments, and
        // prepended, so base AtoM's /:slug/:module/:action cannot claim it.
        $batch = new \AtomFramework\Routing\RouteLoader('batchEdit');
        $batch->any('io_batch_edit', '/informationobject/batchEdit/run', 'batch');
        // Grid editing (#289), rollback and batch history (#293).
        $batch->any('io_batch_grid', '/informationobject/batchEdit/grid', 'grid');
        $batch->any('io_batch_rollback', '/informationobject/batchEdit/rollback', 'rollback');
        $batch->any('io_batch_history', '/informationobject/batchEdit/history', 'history');
        $batch->register($event->getSubject());
    }
}
