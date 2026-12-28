<?php

use AtomFramework\Http\Controllers\AhgController;
use AtomExtensions\Services\AclService;
use Illuminate\Database\Capsule\Manager as DB;

class AhgSettingsPluginsAction extends AhgController
{
    public function execute($request)
    {
        if (!$this->getUser()->isAdministrator()) {
            AclService::forwardUnauthorized();
        }

        // Handle enable/disable actions
        if ($request->isMethod('post')) {
            $this->handlePluginAction($request);
        }

        // Load plugins from database
        $this->plugins = $this->loadPlugins();
        $this->categories = $this->getCategories();

        return [
            '_blade' => 'plugins',
            'plugins' => $this->plugins,
            'categories' => $this->categories,
        ];
    }

    protected function loadPlugins()
    {
        $plugins = [];
        try {
            $rows = DB::table('atom_plugin')
                ->orderBy('name')
                ->get();
            foreach ($rows as $row) {
                $plugin = (array) $row;
                // Normalize: all ahg* plugins are AHG Extensions
                if (strpos($plugin['name'], 'ahg') === 0 && !in_array($plugin['category'], ['core', 'theme'])) {
                    $plugin['category'] = 'ahg';
                }
                $plugin['maturity'] = self::maturity($plugin['name']);
                $plugins[] = $plugin;
            }
        } catch (Exception $e) {
            error_log("Plugin Manager: Error loading plugins: " . $e->getMessage());
        }

        // Plugins whose files are here but which were never registered (a Preview
        // plugin on a new site, or one added later): listed so they can be installed.
        foreach (self::notInstalledPlugins(array_column($plugins, 'name')) as $plugin) {
            $plugins[] = $plugin;
        }
        usort($plugins, fn ($a, $b) => strcmp($a['name'], $b['name']));

        return $plugins;
    }

    /**
     * Plugins with an extension.json in plugins/ or atom-ahg-plugins/ that have no
     * atom_plugin row, keyed by name. Themes are left out, as extension:discover
     * leaves them out. Only names of the form [A-Za-z0-9_]+Plugin whose folder
     * matches the name are listed, so this list is also the install allow-list.
     *
     * @param string[] $registered names already in atom_plugin
     * @param iterable|null $manifests discovered manifests (for the check script)
     */
    public static function notInstalledPlugins(array $registered, ?iterable $manifests = null): array
    {
        if (null === $manifests) {
            if (!class_exists(\AtomFramework\Extensions\ExtensionManager::class)) {
                return [];
            }
            try {
                $manifests = (new \AtomFramework\Extensions\ExtensionManager())->discover(false);
            } catch (\Throwable $e) {
                error_log('Plugin Manager: could not list plugins that are not installed: '.$e->getMessage());

                return [];
            }
        }

        $registered = array_flip($registered);
        $out = [];
        foreach ($manifests as $m) {
            $name = (string) ($m['machine_name'] ?? '');
            $path = (string) ($m['path'] ?? '');
            if (!self::isValidPluginName($name) || isset($registered[$name]) || basename($path) !== $name) {
                continue;
            }
            $out[$name] = [
                'name' => $name,
                'description' => $m['description'] ?? null,
                'version' => $m['version'] ?? null,
                'category' => 0 === strpos($name, 'ahg') ? 'ahg' : 'other',
                'is_enabled' => 0,
                'not_installed' => true,
                'maturity' => self::maturity($name, dirname($path)),
            ];
        }
        ksort($out);

        return $out;
    }

    public static function isValidPluginName($name): bool
    {
        return is_string($name) && 1 === preg_match('/\A[A-Za-z0-9_]+Plugin\z/', $name);
    }

    /**
     * "maturity" from the plugin's extension.json: stable (the default when the
     * key is absent), preview or deprecated. Read here rather than through the
     * framework so the label still works on an older framework.
     */
    public static function maturity(string $name, ?string $pluginsDir = null): string
    {
        $pluginsDir = $pluginsDir ?? \sfConfig::get('sf_plugins_dir');
        $file = $pluginsDir.'/'.basename($name).'/extension.json';
        $manifest = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $m = is_array($manifest) ? strtolower(trim((string) ($manifest['maturity'] ?? ''))) : '';

        return in_array($m, ['preview', 'deprecated'], true) ? $m : 'stable';
    }

    protected function getCategories()
    {
        return [
            'core' => ['label' => 'Core Plugins', 'icon' => 'fa-cube', 'class' => 'primary'],
            'admin' => ['label' => 'Admin & Settings', 'icon' => 'fa-cogs', 'class' => 'dark'],
            'theme' => ['label' => 'Themes', 'icon' => 'fa-palette', 'class' => 'info'],
            'ahg' => ['label' => 'AHG Extensions', 'icon' => 'fa-puzzle-piece', 'class' => 'success'],
            'integration' => ['label' => 'Integrations', 'icon' => 'fa-plug', 'class' => 'warning'],
            'other' => ['label' => 'Other', 'icon' => 'fa-ellipsis-h', 'class' => 'secondary'],
        ];
    }

    protected function handlePluginAction($request)
    {
        $action = $request->getParameter('plugin_action');
        $pluginName = $request->getParameter('plugin_name');

        if (!$action || !$pluginName) {
            return;
        }

        try {
            $userId = $this->getUser()->getAttribute('user_id');

            if ($action === 'install') {
                if (!$this->installPlugin($pluginName, $userId)) {
                    return;
                }
            } elseif ($action === 'enable') {
                // A plugin enabled without files on disk stops Symfony booting on
                // the next request, web and CLI together, with no route back except
                // editing atom_plugin by hand. Checked before the write, not after.
                $enableCheck = (new \AtomFramework\Extensions\ExtensionProtection())->canEnable($pluginName);
                if (!$enableCheck['can_enable']) {
                    $this->getUser()->setFlash('error', "Cannot enable '$pluginName': " . $enableCheck['reason']);

                    return;
                }

                DB::table('atom_plugin')
                    ->where('name', $pluginName)
                    ->update(['is_enabled' => 1, 'updated_at' => DB::raw('NOW()')]);

                // Sync to setting_i18n (legacy support)
                $this->syncToSettingI18n($pluginName, true);

                // Audit log
                $this->logAudit($pluginName, 'enabled', $userId);
                $this->getUser()->setFlash('notice', "Plugin '$pluginName' enabled successfully.");

            } elseif ($action === 'disable') {
                // Check protection status (core, locked, linked records)
                $protection = $this->checkProtection($pluginName);
                if (!$protection['can_disable']) {
                    $this->getUser()->setFlash('error', "Cannot disable '$pluginName': " . $protection['reason']);
                    return;
                }

                // Check dependencies (other plugins that require this one)
                $deps = $this->checkDependencies($pluginName);
                if (!empty($deps)) {
                    $this->getUser()->setFlash('error', "Cannot disable '$pluginName'. Required by: " . implode(', ', $deps));
                    return;
                }

                DB::table('atom_plugin')
                    ->where('name', $pluginName)
                    ->update(['is_enabled' => 0, 'updated_at' => DB::raw('NOW()')]);

                // Sync to setting_i18n (legacy support)
                $this->syncToSettingI18n($pluginName, false);

                // Audit log
                $this->logAudit($pluginName, 'disabled', $userId);
                $this->getUser()->setFlash('notice', "Plugin '$pluginName' disabled successfully.");
            }

            // Clear Symfony cache to apply changes
            $this->clearCache();

            // Redirect to refresh
            $this->redirect(['module' => 'ahgSettings', 'action' => 'plugins']);

        } catch (\sfStopException $e) {
            // The redirect above ends the action this way; it is not an error.
            throw $e;
        } catch (Exception $e) {
            $errorMsg = $e->getMessage();
            error_log("Plugin Manager: Error: " . $errorMsg);
            if (!empty($errorMsg)) {
                $this->getUser()->setFlash('error', "Error: " . $errorMsg);
            }
        }
    }

    /**
     * Install a plugin that is not registered, as `php bin/atom extension:install`
     * does: tables from its install SQL and migrations, its data, its atom_plugin
     * row, and enabled. Runs the framework's own command class in this request,
     * so there is one installer. Cron jobs are skipped: they are set up on the
     * server. On failure the registration is taken out again.
     */
    protected function installPlugin($pluginName, $userId): bool
    {
        // Strict: only a name from the not-installed list is accepted.
        $candidates = self::isValidPluginName($pluginName)
            ? self::notInstalledPlugins(DB::table('atom_plugin')->pluck('name')->toArray())
            : [];
        if (!isset($candidates[$pluginName])) {
            $this->getUser()->setFlash('error', $this->t('Cannot install this plugin: it is not in the list of plugins that can be installed.'));

            return false;
        }
        if (!class_exists(\AtomFramework\Console\ExtensionCommand::class)) {
            $this->getUser()->setFlash('error', $this->t('Cannot install %1%: this version of the framework has no installer.', ['%1%' => $pluginName]));

            return false;
        }

        // The command links the plugin into plugins/ when the link is missing; the
        // web server usually may not write there, so refuse before anything changes.
        $pluginsDir = $this->config('sf_plugins_dir');
        if (!is_dir($pluginsDir.'/'.$pluginName) && !is_writable($pluginsDir)) {
            $this->getUser()->setFlash('error', $this->t('Cannot install %1%: its files are not linked into the plugins folder. The system administrator needs to run the framework installer (bin/install) once.', ['%1%' => $pluginName]));

            return false;
        }

        $hadExtensionRow = false;
        try {
            $hadExtensionRow = DB::table('atom_extension')->where('machine_name', $pluginName)->exists();
        } catch (\Throwable $e) {
        }

        $rc = 1;
        $output = '';
        $failure = '';
        ob_start();
        try {
            $rc = (new \AtomFramework\Console\ExtensionCommand(['atom', 'install', $pluginName, '--with-tables', '--skip-cron', '--no-interaction']))->run();
        } catch (\Throwable $e) {
            $failure = $e->getMessage();
        } finally {
            $output = (string) ob_get_clean();
        }

        $enabled = 0 === $rc && '' === $failure
            && 1 === (int) DB::table('atom_plugin')->where('name', $pluginName)->value('is_enabled');

        if (!$enabled) {
            // Not half-installed: take the registration out again. Tables created
            // with CREATE TABLE IF NOT EXISTS stay, so a second try is safe.
            try {
                DB::table('atom_plugin')->where('name', $pluginName)->delete();
                if (!$hadExtensionRow) {
                    DB::table('atom_extension')->where('machine_name', $pluginName)->delete();
                }
            } catch (\Throwable $e) {
                error_log('Plugin Manager: install roll-back for '.$pluginName.' failed: '.$e->getMessage());
            }
            $this->syncToSettingI18n($pluginName, false);

            if ('' === $failure) {
                // The command's last error line, without its terminal colours.
                $plain = preg_replace('/\e\[[0-9;]*m/', '', $output);
                $failure = preg_match_all('/^\s*\x{2717}\s*(.+)$/mu', $plain, $m) ? trim(end($m[1])) : $this->t('see the error log');
            }
            error_log('Plugin Manager: install of '.$pluginName.' failed: '.$failure);
            $this->getUser()->setFlash('error', $this->t('Could not install %1%: %2%. It was not installed.', ['%1%' => $pluginName, '%2%' => $failure]));

            return false;
        }

        $this->logAudit($pluginName, 'installed', $userId);
        $notice = $this->t('Plugin %1% installed and enabled.', ['%1%' => $pluginName]);
        $manifest = json_decode((string) @file_get_contents($pluginsDir.'/'.$pluginName.'/extension.json'), true);
        if (!empty($manifest['cron']['jobs'])) {
            $notice .= ' '.$this->t('It has scheduled tasks, which the system administrator sets up on the server.');
        }
        $this->getUser()->setFlash('notice', $notice);

        return true;
    }

    /** Translated text; the I18N helper is not loaded in actions. */
    protected function t(string $text, array $args = []): string
    {
        return (string) \sfContext::getInstance()->i18n->__($text, $args);
    }

    /**
     * Sync plugin enable/disable to setting_i18n (legacy Symfony plugin loading)
     */
    protected function syncToSettingI18n($pluginName, $enable)
    {
        try {
            $row = DB::table('setting_i18n')
                ->where('id', 1)
                ->where('culture', \AtomExtensions\Helpers\CultureHelper::getCulture())
                ->first(['value']);

            if (!$row || empty($row->value)) {
                return;
            }

            $plugins = @unserialize($row->value, ['allowed_classes' => false]);
            if (!is_array($plugins)) {
                $plugins = [];
            }

            $key = array_search($pluginName, $plugins);

            if ($enable && $key === false) {
                // Add plugin
                $plugins[] = $pluginName;
            } elseif (!$enable && $key !== false) {
                // Remove plugin
                unset($plugins[$key]);
                $plugins = array_values($plugins); // Re-index
            }

            DB::table('setting_i18n')
                ->where('id', 1)
                ->where('culture', \AtomExtensions\Helpers\CultureHelper::getCulture())
                ->update(['value' => serialize($plugins)]);

        } catch (Exception $e) {
            error_log("Plugin Manager: Error syncing to setting_i18n: " . $e->getMessage());
        }
    }

    /**
     * Clear Symfony cache after plugin changes
     */
    protected function clearCache()
    {
        try {
            $cacheDir = $this->config('sf_cache_dir');
            if ($cacheDir && is_dir($cacheDir)) {
                // Clear template cache
                sfToolkit::clearDirectory($cacheDir);
            }
        } catch (Exception $e) {
            error_log("Plugin Manager: Cache clear failed: " . $e->getMessage());
        }
    }

    /**
     * Check if plugin can be disabled (core, locked, linked records).
     */
    protected function checkProtection(string $pluginName): array
    {
        try {
            $plugin = DB::table('atom_plugin')->where('name', $pluginName)->first();

            if (!$plugin) {
                return ['can_disable' => false, 'reason' => 'Plugin not found'];
            }

            if (!empty($plugin->is_core)) {
                return ['can_disable' => false, 'reason' => 'Core plugin cannot be disabled'];
            }

            if (!empty($plugin->is_locked)) {
                return ['can_disable' => false, 'reason' => 'Plugin is locked and cannot be disabled'];
            }

            // Check for linked records using record_check_query
            if (!empty($plugin->record_check_query)) {
                $query = trim($plugin->record_check_query);
                // Validate it's a safe SELECT COUNT query
                if (stripos($query, 'SELECT COUNT') === 0 && stripos($query, ';') === false) {
                    $result = DB::select($query);
                    $count = 0;
                    if (!empty($result)) {
                        $row = (array) $result[0];
                        $count = (int) reset($row);
                    }
                    if ($count > 0) {
                        return [
                            'can_disable' => false,
                            'reason' => sprintf(
                                'Plugin has %s linked record(s). Migrate or delete records first.',
                                number_format($count)
                            ),
                        ];
                    }
                }
            }

            return ['can_disable' => true, 'reason' => null];
        } catch (\Throwable $e) {
            // Fail CLOSED. This previously returned can_disable => true, so any
            // error reading atom_plugin or running a record-check query silently
            // waived the core and locked protections entirely - the one path where
            // a core plugin could be switched off and take the site down. Refusing
            // on error is recoverable; wrongly allowing it is not.
            //
            // \Throwable rather than Exception: a TypeError or Error raised in the
            // record-check query is not an Exception and was not caught here at all.
            error_log('[ahgSettings] plugin protection check failed for ' . $pluginName . ': ' . $e->getMessage());

            return [
                'can_disable' => false,
                'reason' => 'Protection status could not be verified, so the plugin was not disabled. See the error log.',
            ];
        }
    }

    protected function checkDependencies($pluginName)
    {
        $dependents = [];
        try {
            $rows = DB::table('atom_plugin')
                ->where('is_enabled', 1)
                ->where('dependencies', 'like', '%' . $pluginName . '%')
                ->where('name', '!=', $pluginName)
                ->pluck('name')
                ->toArray();
            $dependents = $rows;
        } catch (Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // Ignore if dependencies column doesn't exist
        }
        return $dependents;
    }

    protected function logAudit($pluginName, $action, $userId)
    {
        try {
            DB::table('atom_plugin_audit')->insert([
                'plugin_name' => $pluginName,
                'action' => $action,
                'user_id' => $userId,
                'created_at' => DB::raw('NOW()')
            ]);
        } catch (Exception $e) {
            error_log("Plugin Audit: " . $e->getMessage());
        }
    }
}
