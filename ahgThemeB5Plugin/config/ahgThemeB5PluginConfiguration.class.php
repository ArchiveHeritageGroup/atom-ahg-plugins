<?php

class ahgThemeB5PluginConfiguration extends sfPluginConfiguration
{
    public static $summary = 'AHG Bootstrap 5 Theme for AtoM';
    public static $version = '2.1.1';

    public function initialize()
    {
        $pluginsDir = sfConfig::get('sf_plugins_dir');
        $themePath = $pluginsDir.'/ahgThemeB5Plugin/templates';

        // Register template directory for layout override
        // Add to the FRONT for highest priority, avoiding duplicates
        $decoratorDirs = sfConfig::get('sf_decorator_dirs') ?: [];

        // Remove any existing entries for this theme (prevents duplicates)
        $decoratorDirs = array_filter($decoratorDirs, function ($dir) use ($themePath) {
            return $dir !== $themePath;
        });

        // Add theme templates at the FRONT for highest priority
        array_unshift($decoratorDirs, $themePath);
        sfConfig::set('sf_decorator_dirs', array_values($decoratorDirs));

        // Move this plugin to the top to allow overwriting
        // controllers and views from other plugin modules.
        $plugins = $this->configuration->getPlugins();
        if (false !== $key = array_search('ahgThemeB5Plugin', $plugins)) {
            unset($plugins[$key]);
        }
        $this->configuration->setPlugins(
            array_merge(['ahgThemeB5Plugin'], $plugins)
        );

        // Indicate this is a Bootstrap 5 theme
        sfConfig::set('app_b5_theme', true);

        // Session guard (#207): GET /session/status for web/js/session-guard.js.
        $enabledModules = sfConfig::get('sf_enabled_modules', []);
        $enabledModules[] = 'sessionStatus';
        sfConfig::set('sf_enabled_modules', $enabledModules);
        $this->dispatcher->connect('routing.load_configuration', function (sfEvent $event) {
            $event->getSubject()->prependRoute('ahg_session_status', new sfRoute('/session/status', ['module' => 'sessionStatus', 'action' => 'index']));
            $event->getSubject()->prependRoute('ahg_session_signed_in', new sfRoute('/session/signed-in', ['module' => 'sessionStatus', 'action' => 'signedIn']));
        });

        // Translations shipped by this theme (Afrikaans and eight more South
        // African languages) are read before base AtoM's own catalogues.
        $this->dispatcher->connect('context.load_factories', [$this, 'listenToLoadFactories']);

        // Check for and warn about competing themes
        $this->checkCompetingThemes($plugins, $pluginsDir);
    }

    /**
     * Put this theme's i18n folder first once the i18n service exists.
     *
     * Symfony reads the application's catalogues before any plugin's, and the
     * first catalogue that lists a string wins even when its translation is
     * empty. Stock AtoM's Afrikaans file lists every string with an empty
     * translation, so a plugin catalogue alone never shows. sfI18N rebuilds its
     * message source on every controller.change_action; connecting here, after
     * sfI18N has connected its own listener, makes ours run after it each time.
     */
    public function listenToLoadFactories(sfEvent $event)
    {
        if (!sfConfig::get('sf_i18n')) {
            return;
        }

        $context = $event->getSubject();
        $this->applyI18nOrder($context->getI18N(), null);

        $this->dispatcher->connect('controller.change_action', function (sfEvent $event) use ($context) {
            $this->applyI18nOrder($context->getI18N(), $event['module']);
        });
    }

    protected function applyI18nOrder(sfI18N $i18n, ?string $module)
    {
        $own = $this->getRootDir().'/i18n';
        $configuration = $i18n->getConfiguration();
        $dirs = null === $module ? $configuration->getI18NGlobalDirs() : $configuration->getI18NDirs($module);

        // Plugin folders may be listed by their real path or through the
        // plugins/ symlink, so compare resolved paths.
        $ownReal = realpath($own);
        $dirs = array_values(array_filter($dirs, function ($dir) use ($ownReal) {
            return realpath($dir) !== $ownReal;
        }));
        array_unshift($dirs, $own);

        $i18n->setMessageSource($dirs, $i18n->getCulture());

        // The merged catalogue is cached under a key that ignores folder order,
        // so keep this order's cache apart from base's.
        $i18n->getMessageSource()->setCache(new sfFileCache([
            'cache_dir' => sfConfig::get('sf_template_cache_dir').'/ahg-i18n',
        ]));
    }

    /**
     * Check for competing themes and log warnings.
     */
    protected function checkCompetingThemes(array $plugins, string $pluginsDir)
    {
        $competingThemes = [];

        // Check loaded plugins for themes
        foreach ($plugins as $plugin) {
            if ($plugin !== 'ahgThemeB5Plugin' && stripos($plugin, 'Theme') !== false) {
                $competingThemes[] = $plugin;
            }
        }

        // Also check plugins directory for non-symlinked theme directories
        // These might override even if not in the plugins list
        if (is_dir($pluginsDir)) {
            $entries = scandir($pluginsDir);
            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..' || $entry === 'ahgThemeB5Plugin') {
                    continue;
                }

                $path = $pluginsDir.'/'.$entry;

                // Look for theme plugins that are real directories (not symlinks to atom-ahg-plugins)
                if (stripos($entry, 'Theme') !== false && is_dir($path)) {
                    // Check if it's a symlink pointing to atom-ahg-plugins (those are fine)
                    if (is_link($path)) {
                        $target = readlink($path);
                        if (strpos($target, 'atom-ahg-plugins') !== false) {
                            continue; // AHG plugin symlink, OK
                        }
                    }

                    // Real directory or symlink to elsewhere - potential conflict
                    if (!in_array($entry, $competingThemes)) {
                        $competingThemes[] = $entry.' (in plugins dir)';
                    }
                }
            }
        }

        if (!empty($competingThemes)) {
            error_log('ahgThemeB5Plugin: WARNING - Competing themes detected: '.implode(', ', $competingThemes).'. This may cause rendering issues.');

            // Also set a flag that can be checked by the diagnostic task
            sfConfig::set('app_ahg_theme_competing', $competingThemes);
        }
    }
}
