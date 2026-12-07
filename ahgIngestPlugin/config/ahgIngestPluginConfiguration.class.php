<?php

/**
 * ahgIngestPlugin configuration.
 *
 * OAIS-aligned multi-stage ingestion pipeline for batch import
 * of records and digital objects into AtoM.
 */
class ahgIngestPluginConfiguration extends sfPluginConfiguration
{
    public static $summary = 'Multi-stage ingestion pipeline with validation, preview and commit';
    public static $version = '1.0.0';

    public function contextLoadFactories(sfEvent $event)
    {
        $frameworkPath = sfConfig::get('sf_root_dir') . '/atom-framework/bootstrap.php';
        if (file_exists($frameworkPath)) {
            require_once $frameworkPath;
        }
    }

    public function initialize()
    {

        // Navigation entry, contributed by the plugin rather than named by the
        // theme.
        //
        // These modules were reachable only because ahgThemeB5Plugin hardcodes
        // them in its own admin menu, so on a stock AtoM install - which is what
        // the published bundles target - the plugin installed, worked, and had
        // nowhere to click from. ahgCorePlugin renders these into AtoM's own
        // quick-links menu when the theme is absent, so the entry now follows
        // the plugin and disappears with it. Issue #292.
        if (class_exists('AhgNav')) {
            AhgNav::register('manage', 'ingest_index', [
                'route' => 'ingest_index', // a route NAME: AhgNav drops module/action arrays
                'label' => 'Ingest dashboard',
                'credentials' => ['editor', 'administrator'],
                'weight' => 350,
            ]);
            AhgNav::register('manage', 'ingest_configure', [
                'route' => 'ingest_new',
                'label' => 'New ingest',
                'credentials' => ['editor', 'administrator'],
                'weight' => 351,
            ]);
            AhgNav::register('manage', 'ingest_grid', [
                'route' => 'ingest_grid',
                'label' => 'Grid entry',
                'credentials' => ['editor', 'administrator'],
                'weight' => 352,
            ]);
        }
        $this->dispatcher->connect('context.load_factories', [$this, 'contextLoadFactories']);
        $this->dispatcher->connect('routing.load_configuration', [$this, 'addRoutes']);

        $enabledModules = sfConfig::get('sf_enabled_modules', []);
        $enabledModules[] = 'ingest';
        $enabledModules[] = 'ingestGrid';
        sfConfig::set('sf_enabled_modules', array_unique($enabledModules));

        // Other plugins (SharePoint) reach the pipeline only through the
        // framework's IngestGateway; without this plugin they get a clear error.
        if (interface_exists('\AtomFramework\Contracts\IngestGatewayInterface')) {
            require_once __DIR__.'/../lib/Services/IngestGatewayService.php';
            \AtomFramework\Services\IngestGateway::register(new \AhgIngestPlugin\Services\IngestGatewayService());
        }

        // Register queue handler for ingest:commit
        if (class_exists('\AtomFramework\Services\QueueJobRegistry')) {
            \AtomFramework\Services\QueueJobRegistry::register(
                'ingest:commit',
                \AtomFramework\Services\QueueCliTaskHandler::class
            );
        }
    }

    public function addRoutes(sfEvent $event)
    {
        $routing = $event->getSubject();

        $r = new \AtomFramework\Routing\RouteLoader('ingest');

        // Dashboard
        $r->any('ingest_index', '/ingest', 'index');
        $r->any('ingest_new', '/ingest/new', 'configure');

        // Wizard steps (session-bound)
        $r->any('ingest_configure', '/ingest/:id/configure', 'configure', ['id' => '\d+']);
        $r->any('ingest_upload', '/ingest/:id/upload', 'upload', ['id' => '\d+']);
        $r->any('ingest_map', '/ingest/:id/map', 'map', ['id' => '\d+']);
        $r->any('ingest_validate', '/ingest/:id/validate', 'validate', ['id' => '\d+']);
        $r->any('ingest_preview', '/ingest/:id/preview', 'preview', ['id' => '\d+']);
        $r->any('ingest_commit', '/ingest/:id/commit', 'commit', ['id' => '\d+']);

        // AJAX endpoints
        $r->any('ingest_ajax_search_parent', '/ingest/ajax/search-parent', 'searchParent');
        $r->any('ingest_ajax_auto_map', '/ingest/ajax/auto-map', 'autoMap');
        $r->any('ingest_ajax_extract_metadata', '/ingest/ajax/extract-metadata', 'extractMetadata');
        $r->any('ingest_ajax_job_status', '/ingest/ajax/job-status', 'jobStatus');
        $r->any('ingest_ajax_preview_tree', '/ingest/ajax/preview-tree', 'previewTree');

        // Management
        $r->any('ingest_cancel', '/ingest/:id/cancel', 'cancel', ['id' => '\d+']);
        $r->any('ingest_rollback', '/ingest/:id/rollback', 'rollback', ['id' => '\d+']);
        $r->any('ingest_download_manifest', '/ingest/:id/manifest', 'downloadManifest', ['id' => '\d+']);
        $r->any('ingest_dry_run', '/ingest/:id/dry-run', 'dryRun', ['id' => '\d+']);
        $r->any('ingest_download_template', '/ingest/template/:sector', 'downloadTemplate');

        // Watched (hot) folder - register the server directory as an auto-ingest source
        $r->any('ingest_set_watch_folder', '/ingest/:id/watch-folder', 'setWatchFolder', ['id' => '\d+']);

        $r->register($routing);

        // Grid entry (issue #208)
        $g = new \AtomFramework\Routing\RouteLoader('ingestGrid');
        $g->any('ingest_grid', '/ingest/grid', 'index');
        $g->post('ingest_grid_save', '/ingest/grid/save', 'save');
        $g->register($routing);
    }

    public static function getPluginInfo()
    {
        return [
            'name' => 'Ingestion Manager',
            'version' => self::$version,
            'description' => self::$summary,
            'author' => 'The Archive and Heritage Group (Pty) Ltd',
            'features' => [
                '6-step wizard: configure, upload, map, validate, preview, commit',
                'CSV/Excel/ZIP/EAD upload with auto-detection',
                'Spreadsheet-style grid entry of many descriptions under one parent',
                'Auto field mapping with confidence indicators',
                'Embedded metadata extraction (EXIF/IPTC/XMP)',
                'Hierarchical tree preview with approval',
                'OAIS-aligned SIP/DIP packaging',
                'Rollback support',
            ],
        ];
    }
}
