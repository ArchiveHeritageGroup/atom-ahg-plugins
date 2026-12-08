<?php

/**
 * ahgLoanPlugin Configuration.
 *
 * Shared loan management plugin for GLAM institutions.
 * Provides comprehensive loan functionality for:
 * - Museums (object loans)
 * - Galleries (artwork loans)
 * - Archives (restricted material loans)
 * - DAM (digital asset licensing)
 *
 * Based on Spectrum 5.0 and international GLAM standards.
 *
 * @author Johan Pieterse <johan@theahg.co.za>
 */
class ahgLoanPluginConfiguration extends sfPluginConfiguration
{
    /** Shown by AtoM's stock plugin admin; omitted plugins are hidden there. */
    public static $summary = 'Loan management for objects lent between institutions';

    // Required: sfPluginAdminPlugin renders $plugin::$version, and reading an
    // undeclared static property is a fatal Error in PHP 8 - it kills the
    // plugins page mid-render, taking the save button with it.
    public static $version = "1.0.0";

    /** Plugin version */
    public const VERSION = '1.0.0';

    /** Supported sectors */
    public const SECTORS = [
        'museum' => 'Museum',
        'gallery' => 'Gallery',
        'archive' => 'Archive',
        'library' => 'Library',
        'dam' => 'Digital Assets',
    ];

    /**
     * {@inheritDoc}
     */
    public function initialize()
    {
        // A deleted description's legacy loan_object rows go; ahg_loan_object rows stay as loan history.
        $this->dispatcher->connect('ahg.information_object.deleted', [$this, 'onDescriptionDeleted']);

        // Menu entry, registered here so it exists exactly while this plugin is
        // enabled and appears on any theme (catalog #292).
        if (class_exists('AhgNav')) {
            AhgNav::register('manage', 'Loans', [
                'url' => '/index.php/loan',
                'label' => 'Loans',
                'credentials' => ['editor', 'administrator'],
                'weight' => 70,
            ]);
        }

        // Register routes
        $this->dispatcher->connect('routing.load_configuration', [$this, 'addRoutes']);

        // Add CSS
        $this->dispatcher->connect('response.filter_content', [$this, 'addAssets']);

        // Enable the loan module
        $enabledModules = sfConfig::get('sf_enabled_modules', []);
        $enabledModules[] = 'loan';
        sfConfig::set('sf_enabled_modules', array_unique($enabledModules));

        // Register services
        $this->registerServices();
    }

    /**
     * Register loan routes.
     */
    public function addRoutes(sfEvent $event)
    {
        $routing = $event->getSubject();

        $loan = new \AtomFramework\Routing\RouteLoader('loan');

        // === LOAN MANAGEMENT ===
        $loan->any('loan_index', '/loan', 'index');
        $loan->any('loan_add', '/loan/add', 'add');
        $loan->any('loan_show', '/loan/:id', 'show', ['id' => '\d+']);
        $loan->any('loan_edit', '/loan/:id/edit', 'edit', ['id' => '\d+']);
        $loan->any('loan_add_object', '/loan/:id/add-object', 'addObject', ['id' => '\d+']);
        $loan->any('loan_remove_object', '/loan/:id/remove-object', 'removeObject', ['id' => '\d+']);
        $loan->any('loan_transition', '/loan/:id/transition', 'transition', ['id' => '\d+']);
        $loan->any('loan_extend', '/loan/:id/extend', 'extend', ['id' => '\d+']);
        $loan->any('loan_return', '/loan/:id/return', 'return', ['id' => '\d+']);
        $loan->any('loan_agreement', '/loan/:id/agreement', 'agreement', ['id' => '\d+']);
        $loan->any('loan_upload_document', '/loan/:id/upload-document', 'uploadDocument', ['id' => '\d+']);
        $loan->any('loan_search_objects', '/loan/search-objects', 'searchObjects');

        // === SECTOR-SPECIFIC LOAN ROUTES ===
        $loan->any('loan_sector_index', '/loan/:sector', 'index', ['sector' => 'museum|gallery|archive|library|dam']);
        $loan->any('loan_sector_add', '/loan/:sector/add', 'add', ['sector' => 'museum|gallery|archive|library|dam']);

        $loan->register($routing);
    }

    /**
     * Add plugin assets to response.
     */
    public function addAssets(sfEvent $event, $content)
    {
        $response = $event->getSubject();

        if ($response instanceof sfWebResponse) {
            // Add loan module CSS
            $response->addStylesheet('/plugins/ahgLoanPlugin/web/css/loan.css', 'last');
        }

        return $content;
    }

    /**
     * Register loan services for dependency injection.
     */
    protected function registerServices()
    {
        // Services are instantiated on demand via factory methods
    }

    /**
     * Get plugin version.
     */
    public static function getVersion(): string
    {
        return self::VERSION;
    }

    /**
     * Get supported sectors.
     */
    public static function getSectors(): array
    {
        return self::SECTORS;
    }

    /**
     * Check if a sector is supported.
     */
    public static function isSectorSupported(string $sector): bool
    {
        return isset(self::SECTORS[$sector]);
    }

    /**
     * A description was deleted. Its loan links. Condition reports stay: they are records in their own right.
     */
    public function onDescriptionDeleted(sfEvent $event)
    {
        $id = (int) ($event['id'] ?? 0);
        if ($id <= 0) {
            return;
        }
        // ahg_loan_object rows are kept: they carry the object's title and identifier,
        // so the loan still shows what was lent or borrowed, marked "Record deleted".
        // Removing them erased the loan's history. The delete page lists the loans first.
        try {
            if (\Illuminate\Database\Capsule\Manager::schema()->hasTable('loan_object')) {
                \Illuminate\Database\Capsule\Manager::table('loan_object')->where('information_object_id', $id)->delete();
            }
        } catch (\Throwable $e) {
            error_log('ahgLoanPlugin.delete_cleanup_failed: '.$id.': '.$e->getMessage());
        }
    }
}
