<?php

/**
 * ahgExhibitionPlugin Configuration.
 *
 * Unified exhibition management for all GLAM/DAM sectors:
 * - Archives
 * - Museums
 * - Galleries
 * - Libraries
 * - DAM institutions
 *
 * Features:
 * - Exhibition lifecycle management (concept to archived)
 * - Object selection and placement
 * - Storylines and narratives
 * - Venue and space management
 * - Installation tracking
 * - Event scheduling
 * - Checklists and tasks
 *
 * @author Johan Pieterse <johan@theahg.co.za>
 */
class ahgExhibitionPluginConfiguration extends sfPluginConfiguration
{
    public static $summary = 'Exhibition management for GLAM/DAM sectors';
    public static $version = '1.0.0';

    public function initialize()
    {
        // Remove this plugin's rows for a deleted description.
        $this->dispatcher->connect('ahg.information_object.deleted', [$this, 'onDescriptionDeleted']);

        // Contribute this plugin's navigation entry.
        //
        // Registered here rather than named by a theme, so the entry exists
        // exactly while this plugin is enabled and appears on any theme.
        // Without it the plugin was reachable only by typing its URL.
        if (class_exists('AhgNav')) {
            AhgNav::register('manage', 'Exhibition', [
                'url' => '/index.php/exhibitions',
                'label' => 'Exhibition',
                'credentials' => ['editor', 'administrator'],
                'weight' => 70,
            ]);
        }

        // Enable modules
        $enabledModules = sfConfig::get('sf_enabled_modules', []);
        $enabledModules[] = 'exhibition';
        sfConfig::set('sf_enabled_modules', $enabledModules);

        // Register routes
        $this->dispatcher->connect('routing.load_configuration', [$this, 'addRoutes']);
    }

    public function addRoutes(sfEvent $event)
    {
        $router = new \AtomFramework\Routing\RouteLoader('exhibition');

        // IMPORTANT: Routes are prepended - LAST registered = checked FIRST.
        // Catch-all slug route MUST be registered FIRST (checked last).
        // Specific routes MUST be registered LAST (checked first).

        // View exhibition by slug (catch-all - registered first, checked last)
        $router->any('exhibition_view', '/exhibition/:slug', 'show', ['slug' => '[a-z0-9-]+']);

        // Exhibition browse/index
        $router->any('exhibition_index', '/exhibitions', 'index');

        // View exhibition by ID
        $router->any('exhibition_show', '/exhibition/:id', 'show', ['id' => '\d+']);

        // Edit exhibition
        $router->any('exhibition_edit', '/exhibition/:id/edit', 'edit', ['id' => '\d+']);

        // Exhibition objects management
        $router->any('exhibition_objects', '/exhibition/:id/objects', 'objects', ['id' => '\d+']);

        // Exhibition storylines
        $router->any('exhibition_storylines', '/exhibition/:id/storylines', 'storylines', ['id' => '\d+']);

        // Single storyline
        $router->any('exhibition_storyline', '/exhibition/:id/storyline/:storyline_id', 'storyline', ['id' => '\d+', 'storyline_id' => '\d+']);

        // Exhibition sections
        $router->any('exhibition_sections', '/exhibition/:id/sections', 'sections', ['id' => '\d+']);

        // Exhibition events
        $router->any('exhibition_events', '/exhibition/:id/events', 'events', ['id' => '\d+']);

        // Exhibition checklists
        $router->any('exhibition_checklists', '/exhibition/:id/checklists', 'checklists', ['id' => '\d+']);

        // Installation shots (POST only; editor/administrator, see security.yml)
        $router->any('exhibition_media_upload', '/exhibition/:id/media/upload', 'uploadMedia', ['id' => '\d+']);
        $router->any('exhibition_media_file', '/exhibition/:id/media/:media_id/:size', 'mediaFile', ['id' => '\d+', 'media_id' => '\d+', 'size' => 'full|thumb']);
        $router->any('exhibition_media_delete', '/exhibition/:id/media/:media_id/delete', 'deleteMedia', ['id' => '\d+', 'media_id' => '\d+']);

        // Object list (for export/print)
        $router->any('exhibition_object_list', '/exhibition/:id/object-list', 'objectList', ['id' => '\d+']);

        // Create/Add exhibition
        $router->any('exhibition_add', '/exhibition/add', 'add');

        // Exhibition dashboard (specific - registered last, checked first)
        $router->any('exhibition_dashboard', '/exhibition/dashboard', 'dashboard');

        $router->register($event->getSubject());
    }

    /**
     * A description was deleted. Its exhibition links. Visit events stay as history.
     */
    public function onDescriptionDeleted(sfEvent $event)
    {
        $id = (int) ($event['id'] ?? 0);
        if ($id <= 0) {
            return;
        }
        try {
            if (\Illuminate\Database\Capsule\Manager::schema()->hasTable('exhibition_object')) {
                \Illuminate\Database\Capsule\Manager::table('exhibition_object')->where('information_object_id', $id)->delete();
            }
        } catch (\Throwable $e) {
            error_log('ahgExhibitionPlugin.delete_cleanup_failed: '.$id.': '.$e->getMessage());
        }
    }
}
