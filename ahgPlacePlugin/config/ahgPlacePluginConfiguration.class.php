<?php

/**
 * Places (atom-ahg-plugins#260): a dated name history, an authority link
 * (GeoNames, Wikidata) and a position for each place, and the place as a
 * rico:Place in RiC-O.
 *
 * The place stays the base AtoM term in the Places taxonomy. This plugin only
 * adds tables keyed on the term, so there is one place and one place of edit.
 * Authority lookups reuse ahgAuthorityResolutionPlugin's adapters (and their
 * cache) and ahgAIPlugin's offline gazetteer when those are installed; this
 * plugin makes no web call of its own.
 */
class ahgPlacePluginConfiguration extends sfPluginConfiguration
{
    public static $summary = 'Places: dated names, GeoNames and Wikidata link, coordinates and RiC-O';
    public static $version = '1.0.0';

    public function initialize(): void
    {
        spl_autoload_register(static function ($class) {
            $prefix = 'AhgPlacePlugin\\';
            if (0 !== strpos($class, $prefix)) {
                return false;
            }
            $file = __DIR__.'/../lib/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
            if (is_file($file)) {
                require_once $file;

                return true;
            }

            return false;
        });

        $enabledModules = sfConfig::get('sf_enabled_modules', []);
        if (!in_array('place', $enabledModules, true)) {
            $enabledModules[] = 'place';
            sfConfig::set('sf_enabled_modules', $enabledModules);
        }

        $this->dispatcher->connect('routing.load_configuration', [$this, 'configureRouting']);

        // The place page belongs to the theme and ahgTermTaxonomyPlugin, so the
        // place section is added to the finished page. See TermPagePanel.
        $this->dispatcher->connect('response.filter_content', ['\\AhgPlacePlugin\\Listeners\\TermPagePanel', 'filter']);
    }

    public function configureRouting(sfEvent $event): void
    {
        $router = new \AtomFramework\Routing\RouteLoader('place');
        $router->any('ahg_place_edit', '/place/:slug/names', 'edit', ['slug' => '[a-zA-Z0-9_-]+']);
        $router->get('ahg_place_rico', '/place/:slug/rico', 'rico', ['slug' => '[a-zA-Z0-9_-]+']);
        $router->register($event->getSubject());
    }
}
