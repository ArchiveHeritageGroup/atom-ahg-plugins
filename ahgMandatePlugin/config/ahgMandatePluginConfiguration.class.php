<?php

/**
 * ahgMandatePlugin - mandates as linked entities (#261).
 *
 * A mandate is its own entity because both agents (ISAAR) and functions
 * (ISDF) link to it; keeping it out of the function plugin means agents can
 * have mandates on a site without functions, and country modules seed into
 * one neutral place.
 */
class ahgMandatePluginConfiguration extends sfPluginConfiguration
{
    public static $summary = 'Mandates as linked entities (RiC Mandate)';
    public static $version = '1.0.0';

    public function initialize(): void
    {
        $this->registerAutoloader();

        $enabledModules = sfConfig::get('sf_enabled_modules', []);
        if (!in_array('mandate', $enabledModules, true)) {
            $enabledModules[] = 'mandate';
            sfConfig::set('sf_enabled_modules', $enabledModules);
        }

        $this->dispatcher->connect('routing.load_configuration', [$this, 'loadRoutes']);

        // An agent's mandates on the authority record page. Nothing renders
        // display panels on the actor page, so the plugin adds its own.
        $this->dispatcher->connect('response.filter_content', ['\AhgMandate\Listeners\MandatePanelInjector', 'filter']);

        if (class_exists('AhgNav')) {
            AhgNav::register('manage', 'mandates', [
                'url' => '/index.php/mandate',
                'label' => 'Mandates',
                'credentials' => ['editor', 'administrator'],
                'icon' => 'fas fa-scale-balanced',
                'weight' => 72,
            ]);
        }
    }

    private function registerAutoloader(): void
    {
        $libPath = realpath(__DIR__.'/../lib');
        if (false === $libPath) {
            return;
        }
        spl_autoload_register(static function ($class) use ($libPath) {
            $prefix = 'AhgMandate\\';
            if (0 !== strpos($class, $prefix)) {
                return false;
            }
            $file = $libPath.'/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
            if (file_exists($file)) {
                require_once $file;

                return true;
            }

            return false;
        });
    }

    public function loadRoutes(sfEvent $event): void
    {
        $router = new \AtomFramework\Routing\RouteLoader('mandate');

        // Routes are prepended: the later ones here are matched first.
        $router->get('mandate_view', '/mandate/:id', 'view', ['id' => '\d+']);
        $router->any('mandate_edit', '/mandate/:id/edit', 'edit', ['id' => '\d+']);
        $router->post('mandate_delete', '/mandate/:id/delete', 'delete', ['id' => '\d+']);
        $router->get('mandate_ric', '/mandate/:id/ric', 'ric', ['id' => '\d+']);
        $router->get('mandate_browse', '/mandate', 'browse');
        $router->any('mandate_add', '/mandate/add', 'edit');
        $router->any('mandate_link', '/mandate/link', 'link');
        $router->post('mandate_unlink', '/mandate/unlink', 'unlink');
        $router->any('mandate_import', '/mandate/import', 'import');

        $router->register($event->getSubject());
    }
}
