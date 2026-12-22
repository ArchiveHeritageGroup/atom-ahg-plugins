<?php

/**
 * ahgPortableExportPlugin configuration.
 *
 * Standalone portable HTML/JS viewer for offline catalogue access
 * on CD, USB, or downloadable ZIP. Zero server required.
 */
class ahgPortableExportPluginConfiguration extends sfPluginConfiguration
{
    public static $summary = 'Standalone portable catalogue viewer for CD/USB/ZIP distribution';
    public static $version = '3.0.0';

    public function contextLoadFactories(sfEvent $event)
    {
        $frameworkPath = sfConfig::get('sf_root_dir') . '/atom-framework/bootstrap.php';
        if (file_exists($frameworkPath)) {
            require_once $frameworkPath;
        }
    }

    public function initialize()
    {
        // Contribute this plugin's navigation entry.
        //
        // Registered here rather than named by a theme, so the entry exists
        // exactly while this plugin is enabled and appears on any theme.
        // Without it the plugin was reachable only by typing its URL.
        if (class_exists('AhgNav')) {
            AhgNav::register('manage', 'PortableExport', [
                'url' => '/index.php/portable-export',
                'label' => 'Portable Export',
                'credentials' => ['administrator'], // the page admits administrators only
                'weight' => 70,
            ]);
        }

        $this->dispatcher->connect('context.load_factories', [$this, 'contextLoadFactories']);
        $this->dispatcher->connect('routing.load_configuration', [$this, 'addRoutes']);

        $enabledModules = sfConfig::get('sf_enabled_modules', []);
        $enabledModules[] = 'portableExport';
        $enabledModules[] = 'portableRelease';
        sfConfig::set('sf_enabled_modules', array_unique($enabledModules));

        // Register queue handlers
        if (class_exists('\AtomFramework\Services\QueueJobRegistry')) {
            \AtomFramework\Services\QueueJobRegistry::register(
                'portable:export',
                \AtomFramework\Services\QueueCliTaskHandler::class
            );
            \AtomFramework\Services\QueueJobRegistry::register(
                'portable:import',
                \AtomFramework\Services\QueueCliTaskHandler::class
            );
        }
    }

    public function addRoutes(sfEvent $event)
    {
        $routing = $event->getSubject();

        $r = new \AtomFramework\Routing\RouteLoader('portableExport');

        // Main UI
        $r->any('portable_export_index', '/portable-export', 'index');

        // API endpoints
        $r->any('portable_export_api_start', '/portable-export/api/start', 'apiStartExport');
        $r->any('portable_export_api_quick_start', '/portable-export/api/quick-start', 'apiQuickStart');
        $r->any('portable_export_api_clipboard', '/portable-export/api/clipboard-export', 'apiClipboardExport');
        $r->any('portable_export_api_fonds_search', '/portable-export/api/fonds-search', 'apiFondsSearch');
        $r->any('portable_export_api_progress', '/portable-export/api/progress', 'apiProgress');
        $r->any('portable_export_api_list', '/portable-export/api/list', 'apiList');
        $r->any('portable_export_api_delete', '/portable-export/api/delete', 'apiDelete');
        $r->any('portable_export_api_token', '/portable-export/api/token', 'apiToken');
        $r->any('portable_export_api_estimate', '/portable-export/api/estimate', 'apiEstimate');

        // Local (this-computer) delivery: browser writes the unzipped tree into a
        // File System Access API-picked folder by pulling the manifest + each file.
        $r->any('portable_export_api_manifest', '/portable-export/api/manifest', 'apiManifest');
        $r->any('portable_export_api_file', '/portable-export/api/file', 'apiFile');

        // Download
        $r->any('portable_export_download', '/portable-export/download', 'download');

        // Import
        $r->any('portable_export_import', '/portable-export/import', 'import');
        $r->any('portable_export_api_start_import', '/portable-export/api/start-import', 'apiStartImport');
        $r->any('portable_export_api_import_progress', '/portable-export/api/import-progress', 'apiImportProgress');
        $r->any('portable_export_api_import_validate', '/portable-export/api/import-validate', 'apiImportValidate');
        $r->any('portable_export_api_import_list', '/portable-export/api/import-list', 'apiImportList');

        $r->register($routing);

        // Versioned, DOI-registered releases (catalogue#322). Staff pages, then the
        // public citation pages a DOI resolves to.
        $v = new \AtomFramework\Routing\RouteLoader('portableRelease');
        $id = ['id' => '\\d+'];
        $v->any('portable_release_index', '/portable-export/releases', 'index');
        $v->post('portable_release_series_store', '/portable-export/releases/series', 'seriesStore');
        $v->any('portable_release_series', '/portable-export/releases/series/:id', 'series', $id);
        $v->post('portable_release_freeze', '/portable-export/releases/series/:id/freeze', 'freeze', $id);
        $v->post('portable_release_correction', '/portable-export/releases/series/:id/corrections', 'correction', $id);
        $v->post('portable_release_approve', '/portable-export/releases/:id/approve', 'approve', $id);
        $v->post('portable_release_retry', '/portable-export/releases/:id/retry', 'retry', $id);
        $v->post('portable_release_abandon', '/portable-export/releases/:id/abandon', 'abandon', $id);
        $v->post('portable_release_target_store', '/portable-export/releases/targets', 'targetStore');
        $v->post('portable_release_target_toggle', '/portable-export/releases/targets/:id/toggle', 'targetToggle', $id);
        $key = ['key' => '[0-9a-f]{12}'];
        $v->any('portable_release_file', '/portable-release/:key/:version/:file', 'file', $key + ['version' => 'v\\d+', 'file' => 'package|manifest|changelog']);
        $v->any('portable_release_landing', '/portable-release/:key/:version', 'landing', $key + ['version' => 'v\\d+']);
        $v->any('portable_release_concept', '/portable-release/:key', 'concept', $key);
        $v->register($routing);
    }

    public static function getPluginInfo()
    {
        return [
            'name' => 'Portable Export',
            'version' => self::$version,
            'description' => self::$summary,
            'author' => 'The Archive and Heritage Group (Pty) Ltd',
            'features' => [
                'Self-contained HTML/JS viewer for offline catalogue access',
                'Export full or partial catalogue (fonds, repository scope)',
                'Client-side search with FlexSearch',
                'Hierarchical tree navigation',
                'Digital object inline viewing',
                'Edit mode with researcher exchange format',
                'CLI and web UI for export generation',
                'Background processing with progress tracking',
            ],
        ];
    }
}
