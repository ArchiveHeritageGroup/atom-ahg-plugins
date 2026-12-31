<?php

/**
 * ahgNARSSAPlugin configuration.
 *
 * Closes GCIS RFB-001 gap: NARSSA transfer manifest export.
 * Operates downstream of ahgExtendedRightsPlugin's disposal workflow when
 * disposal_action.action_type = 'transfer_narssa'.
 */
class ahgNARSSAPluginConfiguration extends sfPluginConfiguration
{
    public static $summary = 'South African NARSSA Act 1996 transfer manifest generator';
    public static $version = '0.4.0';

    public function initialize(): void
    {
        $this->registerAutoloader();

        $enabledModules = sfConfig::get('sf_enabled_modules', []);
        if (!in_array('narssa', $enabledModules, true)) {
            $enabledModules[] = 'narssa';
            sfConfig::set('sf_enabled_modules', $enabledModules);
        }

        if (class_exists('AhgNav')) {
            AhgNav::register('manage', 'NARSSA disposal', [
                'url' => '/index.php/admin/narssa',
                'label' => 'NARSSA disposal',
                'credentials' => ['administrator'],
                'weight' => 72,
            ]);
        }
        $this->dispatcher->connect('routing.load_configuration', [$this, 'addRoutes']);
    }

    public function addRoutes(sfEvent $event): void
    {
        $r = new \AtomFramework\Routing\RouteLoader('narssa');
        $r->any('narssa_index', '/admin/narssa', 'index');
        $r->any('narssa_retention', '/admin/narssa/retention', 'retention');
        $r->any('narssa_due', '/admin/narssa/due', 'due');
        $r->any('narssa_stubs', '/admin/narssa/stubs', 'stubs');
        $r->any('narssa_handoff', '/narssa/handoff', 'handoff');
        $r->any('narssa_manifest', '/admin/narssa/manifest/:id', 'manifest', ['id' => '\d+']);
        $r->any('narssa_letter', '/admin/narssa/manifest/:id/letter', 'letter', ['id' => '\d+']);
        $r->any('narssa_export', '/admin/narssa/manifest/:id/export/:format', 'export', ['id' => '\d+', 'format' => 'csv|pdf|files|certificate']);
        $r->register($event->getSubject());
    }

    /** PSR-4 autoloader for the AhgNARSSA\ namespace. */
    protected function registerAutoloader(): void
    {
        $pluginDir = realpath(__DIR__ . '/..');
        spl_autoload_register(static function (string $class) use ($pluginDir): void {
            $prefix = 'AhgNARSSA\\';
            if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
                return;
            }
            $relative = substr($class, strlen($prefix));
            $path = $pluginDir . '/lib/' . str_replace('\\', '/', $relative) . '.php';
            if (is_file($path)) {
                require_once $path;
            }
        });
    }
}
