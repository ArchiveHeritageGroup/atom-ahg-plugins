<?php

/**
 * Contextual lenses (OpenRiC CDKR, atom-ahg-plugins#236): say where to start,
 * which RiC-O relations to follow, which way and how far, and keep what that
 * finds as one result, shown as a graph and as a table. Every entity and
 * relation passes the catalogue's own read checks before it is followed,
 * counted or named. Nothing a lens does writes to a description.
 */
class ahgRicLensPluginConfiguration extends sfPluginConfiguration
{
    public static $summary = 'Contextual lenses (OpenRiC CDKR): bounded, access-checked RiC-O traversal from several starting points, kept as results with a graph and an accessible table.';
    public static $version = '1.0.0';

    public function initialize()
    {
        if (class_exists('AhgNav')) {
            AhgNav::register('manage', 'ricLens_index', [
                'route' => ['module' => 'ricLens', 'action' => 'index'],
                'label' => 'Contextual lenses',
                'credentials' => ['contributor', 'editor', 'administrator'],
                'weight' => 372,
            ]);
        }

        spl_autoload_register(static function (string $class): void {
            if (0 === strncmp($class, 'AhgRicLens\\Lens\\', 16)) {
                $path = __DIR__.'/../lib/Lens/'.substr($class, 16).'.php';
                if (is_file($path)) {
                    require_once $path;
                }
            }
        });

        $enabled = sfConfig::get('sf_enabled_modules', []);
        if (!in_array('ricLens', $enabled, true)) {
            $enabled[] = 'ricLens';
            sfConfig::set('sf_enabled_modules', $enabled);
        }

        $this->dispatcher->connect('routing.load_configuration', [$this, 'loadRoutes']);
    }

    public function loadRoutes(sfEvent $event): void
    {
        $r = $event->getSubject();
        $uuid = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';
        // Prepended in reverse: the last one prepended is matched first.
        $r->prependRoute('ric_lens_show', new sfRoute('/ricLens/:lens', ['module' => 'ricLens', 'action' => 'show'], ['lens' => $uuid]));
        $r->prependRoute('ric_lens_edit', new sfRoute('/ricLens/:lens/edit', ['module' => 'ricLens', 'action' => 'edit'], ['lens' => $uuid]));
        $r->prependRoute('ric_lens_run', new sfRoute('/ricLens/:lens/run', ['module' => 'ricLens', 'action' => 'run'], ['lens' => $uuid]));
        $r->prependRoute('ric_lens_share', new sfRoute('/ricLens/:lens/share', ['module' => 'ricLens', 'action' => 'share'], ['lens' => $uuid]));
        $r->prependRoute('ric_lens_delete', new sfRoute('/ricLens/:lens/delete', ['module' => 'ricLens', 'action' => 'delete'], ['lens' => $uuid]));
        $r->prependRoute('ric_lens_definition', new sfRoute('/ricLens/:lens/definition.json', ['module' => 'ricLens', 'action' => 'definition'], ['lens' => $uuid]));
        $r->prependRoute('ric_lens_result', new sfRoute('/ricLens/result/:run', ['module' => 'ricLens', 'action' => 'result'], ['run' => $uuid]));
        $r->prependRoute('ric_lens_manifest', new sfRoute('/ricLens/result/:run/manifest.json', ['module' => 'ricLens', 'action' => 'manifest'], ['run' => $uuid]));
        $r->prependRoute('ric_lens_find', new sfRoute('/ricLens/find', ['module' => 'ricLens', 'action' => 'find']));
        $r->prependRoute('ric_lens_save', new sfRoute('/ricLens/save', ['module' => 'ricLens', 'action' => 'save']));
        $r->prependRoute('ric_lens_new', new sfRoute('/ricLens/new', ['module' => 'ricLens', 'action' => 'new']));
        $r->prependRoute('ric_lens_index', new sfRoute('/ricLens', ['module' => 'ricLens', 'action' => 'index']));
    }
}
