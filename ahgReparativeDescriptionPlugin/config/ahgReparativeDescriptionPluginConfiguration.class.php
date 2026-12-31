<?php

/**
 * ahgReparativeDescriptionPlugin - harmful-language review of descriptions.
 *
 * A term list (starter list shipped, editable by administrators), a scan that
 * runs from the command line, a review queue for editors, and a decision log.
 * The plugin never changes a description on its own.
 */
class ahgReparativeDescriptionPluginConfiguration extends sfPluginConfiguration
{
    public static $summary = 'Reparative description review: harmful-language scan, review queue, decisions recorded';
    public static $version = '0.1.0';

    public function initialize(): void
    {
        $this->registerAutoloader();

        $enabledModules = sfConfig::get('sf_enabled_modules', []);
        $enabledModules[] = 'reparative';
        sfConfig::set('sf_enabled_modules', array_unique($enabledModules));

        if (class_exists('AhgNav')) {
            AhgNav::register('manage', 'reparative', [
                'url' => '/index.php/admin/reparative',
                'label' => 'Reparative description review',
                'credentials' => ['editor', 'administrator'],
                'weight' => 74,
            ]);
        }

        $this->dispatcher->connect('routing.load_configuration', [$this, 'addRoutes']);
        // Public context notes on description pages.
        $this->dispatcher->connect('response.filter_content', ['\AhgReparative\Listeners\ContentNoteInjector', 'filter']);
    }

    public function addRoutes(sfEvent $event): void
    {
        $r = new \AtomFramework\Routing\RouteLoader('reparative');
        $r->any('reparative_index', '/admin/reparative', 'index');
        $r->any('reparative_review', '/admin/reparative/match/:id', 'review', ['id' => '\d+']);
        $r->post('reparative_apply', '/admin/reparative/apply', 'apply');
        $r->post('reparative_suggest', '/admin/reparative/match/:id/suggest', 'suggest', ['id' => '\d+']);
        $r->any('reparative_terms', '/admin/reparative/terms', 'terms');
        $r->register($event->getSubject());
    }

    protected function registerAutoloader(): void
    {
        $libDir = realpath(__DIR__.'/../lib');
        spl_autoload_register(static function (string $class) use ($libDir): void {
            $prefix = 'AhgReparative\\';
            if (0 !== strncmp($class, $prefix, strlen($prefix))) {
                return;
            }
            $path = $libDir.'/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
            if (is_file($path)) {
                require_once $path;
            }
        });
    }
}
