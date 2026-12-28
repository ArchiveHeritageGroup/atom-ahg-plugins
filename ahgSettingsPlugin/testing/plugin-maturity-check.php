<?php

/**
 * Plugin maturity (roadmap T6): Stable, Preview, Deprecated.
 *
 *   php ahgSettingsPlugin/testing/plugin-maturity-check.php
 *
 * Proves, without booting Symfony:
 *   1. the Preview and Deprecated plugins are read as such from extension.json,
 *      by this plugin and by the framework's PluginMaturity (when present);
 *   2. the Plugin Manager templates (Blade and PHP) render the badges and legend;
 *   3. with CHECK_DB set to a THROWAWAY MySQL database, the framework's
 *      database/enable-mvp-plugins.sql leaves a Preview plugin off on a new
 *      database and keeps an enabled one on when re-run. The SQL names the real
 *      atom_plugin table, so CHECK_DB must be an EMPTY scratch database; the
 *      check refuses any database that has tables, and drops its table after.
 *   4. plugins with files but no atom_plugin row are listed as Not installed with
 *      their badge and an Install button, and only a strict name from that list
 *      is accepted for install.
 *
 * Environment:
 *   ATOM_FRAMEWORK  framework checkout (default /usr/share/nginx/archive/atom-framework)
 *   ATOM_VENDOR     composer autoload (default $ATOM_FRAMEWORK/vendor/autoload.php)
 *   CHECK_DB        empty scratch database for part 3 (skipped when unset)
 * Exits 1 on any failed expectation.
 */
$plugins = dirname(__DIR__, 2);
$framework = getenv('ATOM_FRAMEWORK') ?: '/usr/share/nginx/archive/atom-framework';
require getenv('ATOM_VENDOR') ?: $framework.'/vendor/autoload.php';
require_once dirname(__DIR__).'/modules/ahgSettings/actions/handlers/pluginsAction.class.php';

$fail = 0;
function ok(bool $cond, string $what): void
{
    global $fail;
    echo ($cond ? 'PASS ' : 'FAIL ').$what."\n";
    $fail += $cond ? 0 : 1;
}

// 1. Metadata ----------------------------------------------------------------
$preview = ['ahgSharePointPlugin', 'ahgMultiTenantPlugin', 'ahgFederationPlugin', 'ahgGraphQLPlugin',
    'ahgMarketplacePlugin', 'ahgChatbotPlugin', 'ahgImageArPlugin', 'ahgOcflPlugin', 'ahgRdmPlugin',
    'ahgScanPlugin', 'ahgObservabilityPlugin', 'ahgAiConditionPlugin', 'ahgRicLensPlugin', 'ahgPlacePlugin',
    'ahgMandatePlugin'];
foreach ($preview as $p) {
    ok('preview' === AhgSettingsPluginsAction::maturity($p, $plugins), "$p is preview");
}
ok('deprecated' === AhgSettingsPluginsAction::maturity('ahgFtpPlugin', $plugins), 'ahgFtpPlugin is deprecated');
ok('stable' === AhgSettingsPluginsAction::maturity('ahgCorePlugin', $plugins), 'ahgCorePlugin (no key) is stable');
ok('stable' === AhgSettingsPluginsAction::maturity('noSuchPlugin', $plugins), 'a plugin without extension.json is stable');

$pm = $framework.'/src/Extensions/PluginMaturity.php';
if (is_file($pm)) {
    require_once $pm;
    $names = \AtomFramework\Extensions\PluginMaturity::previewNames($plugins);
    $want = $preview;
    sort($want);
    ok($names === $want, 'framework previewNames() lists exactly the 15 Preview plugins ('.count($names).')');
    ok('stable' === \AtomFramework\Extensions\PluginMaturity::of(['maturity' => 'beta']), 'an unknown value reads as stable');
} else {
    echo "SKIP framework PluginMaturity not found at $pm\n";
}

// 2. Badges ------------------------------------------------------------------
if (!function_exists('__')) {
    function __($s, $a = [])
    {
        return strtr($s, $a);
    }
}
if (!function_exists('url_for')) {
    function url_for($r)
    {
        return '/index.php/admin/plugins';
    }
}
if (!class_exists('sfConfig', false)) {
    class sfConfig
    {
        public static function get($k, $d = null)
        {
            return $d;
        }
    }
}
if (!function_exists('slot')) {
    function slot($n, $v = null)
    {
    }
}
$rows = [
    ['name' => 'ahgPlacePlugin', 'is_enabled' => 0, 'category' => 'ahg', 'maturity' => 'preview', 'not_installed' => true],
    ['name' => 'ahgBackupPlugin', 'is_enabled' => 0, 'category' => 'ahg', 'maturity' => 'stable'],
    ['name' => 'ahgFtpPlugin', 'is_enabled' => 1, 'category' => 'ahg', 'maturity' => 'deprecated'],
    ['name' => 'ahgCorePlugin', 'is_enabled' => 1, 'is_core' => 1, 'category' => 'core', 'maturity' => 'stable'],
];
$categories = ['core' => ['label' => 'Core', 'icon' => 'x', 'class' => 'primary'],
    'ahg' => ['label' => 'AHG', 'icon' => 'x', 'class' => 'success'], 'other' => ['label' => 'Other', 'icon' => 'x', 'class' => 'secondary']];
$tpl = dirname(__DIR__).'/modules/ahgSettings/templates';

$check = function (string $html, string $which) {
    ok(1 === substr_count($html, 'plugin-maturity" title="Preview:'), "$which: one Preview badge with its explanation");
    ok(1 === substr_count($html, 'plugin-maturity" title="Deprecated:'), "$which: one Deprecated badge with its explanation");
    ok(false !== strpos($html, 'id="plugin-maturity-legend"') && false !== strpos($html, 'no earlier than version 5.0'), "$which: legend shown");
    ok(1 === substr_count($html, 'class="badge bg-dark plugin-not-installed"'), "$which: one Not installed badge");
    ok(1 === substr_count($html, 'name="plugin_action" value="install"')
        && 1 === preg_match('/name="plugin_name" value="ahgPlacePlugin">\s*<button type="submit" name="plugin_action" value="install"/', $html),
        "$which: one Install button, on the not-installed plugin");
    ok(1 === substr_count($html, 'name="plugin_action" value="enable"'), "$which: the registered disabled plugin keeps its Enable button");
    ok(false !== strpos($html, 'data-status="notinstalled"'), "$which: card filterable as notinstalled");
};

$tmp = sys_get_temp_dir().'/t6-maturity-'.getmypid();
@mkdir($tmp.'/layouts', 0700, true);
file_put_contents($tmp.'/layouts/page.blade.php', "@yield('content')");
$fs = new Illuminate\Filesystem\Filesystem();
$compiler = new Illuminate\View\Compilers\BladeCompiler($fs, $tmp);
$compiler->directive('cspNonce', fn () => '');
$resolver = new Illuminate\View\Engines\EngineResolver();
$resolver->register('blade', fn () => new Illuminate\View\Engines\CompilerEngine($compiler, $fs));
$factory = new Illuminate\View\Factory($resolver, new Illuminate\View\FileViewFinder($fs, [$tpl, $tmp]), new Illuminate\Events\Dispatcher());
$check($factory->make('plugins', ['plugins' => $rows, 'categories' => $categories])->render(), 'Blade template');
$fs->deleteDirectory($tmp);

$renderPhp = function (string $file, array $vars) {
    extract($vars);
    ob_start();
    include $file;

    return ob_get_clean();
};
$check($renderPhp($tpl.'/pluginsSuccess.php', ['plugins' => $rows, 'categories' => $categories]), 'PHP template');

// 3. Install SQL -------------------------------------------------------------
$db = getenv('CHECK_DB');
$sqlFile = $framework.'/database/enable-mvp-plugins.sql';
if (!$db) {
    echo "SKIP install SQL (set CHECK_DB to an empty scratch database)\n";
} elseif (!preg_match('/^[A-Za-z0-9_]+$/', $db) || !is_file($sqlFile)) {
    ok(false, 'CHECK_DB is a plain name and '.$sqlFile.' exists');
} else {
    $mysql = function (string $sql) use ($db) {
        $p = proc_open(['mysql', '-N', $db], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        fwrite($pipes[0], $sql);
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        $rc = proc_close($p);
        if (0 !== $rc) {
            ok(false, 'mysql ran without error: '.trim($err));
        }

        return trim($out);
    };
    if ('0' !== $mysql("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE();")) {
        ok(false, "CHECK_DB $db is empty (refusing to touch a database with tables)");
    } else {
        // Same collation as the real table (framework database/install.sql), so a
        // collation clash with the session variable shows up here too.
        $mysql('CREATE TABLE atom_plugin (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(255) COLLATE utf8mb4_unicode_ci NOT NULL UNIQUE,
            class_name VARCHAR(255) NOT NULL, version VARCHAR(50), description TEXT, category VARCHAR(100) DEFAULT \'general\',
            is_enabled TINYINT(1) DEFAULT 0, is_core TINYINT(1) DEFAULT 0, is_locked TINYINT(1) DEFAULT 0,
            load_order INT DEFAULT 100, created_at DATETIME, updated_at DATETIME);');
        // ahgBackupPlugin stands in for a Preview plugin: the real MVP list has none.
        $run = fn () => $mysql("SET @ahg_preview_plugins = 'ahgPlacePlugin,ahgBackupPlugin';\n".file_get_contents($sqlFile));
        $state = fn () => $mysql("SELECT GROUP_CONCAT(CONCAT(name, '=', is_enabled) ORDER BY name) FROM atom_plugin");

        $run();
        $s = $state();
        ok(false !== strpos($s, 'ahgBackupPlugin=0'), 'new database: the Preview plugin is inserted switched off');
        ok(false !== strpos($s, 'ahgAuditTrailPlugin=1') && false !== strpos($s, 'ahgCorePlugin=1') && false !== strpos($s, 'ahgThemeB5Plugin=0'),
            'new database: the other plugins as before (theme row 0, the rest 1)');

        $mysql("UPDATE atom_plugin SET is_enabled = 1 WHERE name = 'ahgBackupPlugin'; UPDATE atom_plugin SET is_enabled = 0 WHERE name = 'ahgAuditTrailPlugin';");
        $run();
        $s = $state();
        ok(false !== strpos($s, 'ahgBackupPlugin=1'), 're-run: an enabled Preview plugin stays on');
        ok(false !== strpos($s, 'ahgAuditTrailPlugin=1') && false !== strpos($s, 'ahgThemeB5Plugin=1'), 're-run: the other plugins switched on as before');

        $mysql("UPDATE atom_plugin SET is_enabled = 0 WHERE name = 'ahgBackupPlugin';");
        $run();
        ok(false !== strpos($state(), 'ahgBackupPlugin=0'), 're-run: a Preview plugin that is off stays off');

        $mysql("SET @ahg_preview_plugins = NULL;\n".file_get_contents($sqlFile));
        ok('0' === $mysql('SELECT COUNT(*) FROM atom_plugin WHERE is_enabled IS NULL'), 'no preview list set: no NULL is_enabled');
        $mysql('DROP TABLE atom_plugin;');
    }
}

// 4. Not installed listing and name validation -------------------------------
$manifests = [];
foreach (glob($plugins.'/*Plugin/extension.json') as $f) {
    $m = json_decode((string) file_get_contents($f), true);
    if (is_array($m)) {
        $m['machine_name'] = $m['machine_name'] ?? $m['name'] ?? basename(dirname($f));
        $m['path'] = dirname($f);
        $manifests[] = $m;
    }
}
$fake = [
    ['machine_name' => 'bad;touch /tmp/xPlugin', 'path' => '/x/bad;touch /tmp/xPlugin'],
    ['machine_name' => '../ahgEvilPlugin', 'path' => '/x/ahgEvilPlugin'],
    ['machine_name' => 'ahgElsewherePlugin', 'path' => '/x/ahgOtherPlugin'],
    ['machine_name' => 'ahgNoSuffix', 'path' => '/x/ahgNoSuffix'],
];
$list = AhgSettingsPluginsAction::notInstalledPlugins(['ahgCorePlugin', 'ahgSettingsPlugin'], array_merge($manifests, $fake));
ok(isset($list['ahgPlacePlugin']) && 'preview' === $list['ahgPlacePlugin']['maturity'] && !empty($list['ahgPlacePlugin']['not_installed']),
    'an unregistered Preview plugin is listed as not installed, with maturity preview');
ok(isset($list['ahgFtpPlugin']) && 'deprecated' === $list['ahgFtpPlugin']['maturity'], 'an unregistered Deprecated plugin keeps its maturity');
ok(!isset($list['ahgCorePlugin']) && !isset($list['ahgSettingsPlugin']), 'registered plugins are not listed as not installed');
$bad = array_filter(array_keys($list), fn ($n) => !preg_match('/^[A-Za-z0-9_]+Plugin$/', $n));
ok(!$bad && !isset($list['ahgElsewherePlugin']) && !isset($list['ahgNoSuffix']), 'unsafe names and folder mismatches are not listed ('.count($list).' listed)');
foreach (['ahgPlacePlugin' => true, 'ahg_X9Plugin' => true, 'ahgPlacePlugin;id' => false, 'ahgPlacePlugin ' => false,
    '../ahgPlacePlugin' => false, 'ahg-placePlugin' => false, 'Plugin' => false, '' => false, "ahgPlacePlugin\n" => false] as $n => $want) {
    ok($want === AhgSettingsPluginsAction::isValidPluginName($n), 'name '.json_encode($n).' is '.($want ? 'accepted' : 'refused'));
}
ok(false === AhgSettingsPluginsAction::isValidPluginName(['ahgPlacePlugin']), 'an array parameter is refused');

echo $fail ? "\n$fail FAILED\n" : "\nALL PASSED\n";
exit($fail ? 1 : 0);
