<?php
/**
 * AHG Admin Menu - Conditional display based on plugin registration
 */
$isAdmin = $sf_user->isAdministrator();

// Helper function to check if plugin is enabled
if (!function_exists('ahgIsPluginEnabled')) { function ahgIsPluginEnabled($name) {
    static $enabledPlugins = null;
    if ($enabledPlugins === null) {
        try {
            $pluginNames = \Illuminate\Database\Capsule\Manager::table('atom_plugin')
                ->where('is_enabled', 1)
                ->pluck('name')
                ->toArray();
            $enabledPlugins = array_flip($pluginNames);
        } catch (Exception $e) {
            $enabledPlugins = [];
        }
    }
    return isset($enabledPlugins[$name]);
}
}

// Check which plugins are enabled
$hasBackup = ahgIsPluginEnabled('ahgBackupPlugin');
$hasAuditTrail = ahgIsPluginEnabled('ahgAuditTrailPlugin');
$hasSecurityClearance = ahgIsPluginEnabled('ahgSecurityClearancePlugin');
$hasAccessRequest = ahgIsPluginEnabled('ahgAccessRequestPlugin');
$hasResearch = ahgIsPluginEnabled('ahgResearchPlugin');
$hasRic = ahgIsPluginEnabled('ahgRicExplorerPlugin');
$hasDataMigration = ahgIsPluginEnabled('ahgDataMigrationPlugin');
$hasFormsPlugin = ahgIsPluginEnabled('ahgFormsPlugin');
$hasDoiPlugin = ahgIsPluginEnabled('ahgDoiPlugin');
$hasDedupePlugin = ahgIsPluginEnabled('ahgDedupePlugin');
$hasAuthority = ahgIsPluginEnabled('ahgAuthorityPlugin');
$hasHeritage = ahgIsPluginEnabled('ahgHeritagePlugin');
$hasResearcher = ahgIsPluginEnabled('ahgResearcherPlugin');

// Strongroom feature - present when ahg_strongroom table exists
// (ships with ahgStorageManagePlugin v3.40.0+).
$hasStrongroom = false;
try {
    $hasStrongroom = \Illuminate\Database\Capsule\Manager::schema()->hasTable('ahg_strongroom');
} catch (Exception $e) {
    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);}

// Storage location tree (ahgStorageManagePlugin). Where it is installed it
// replaces strongrooms: a strongroom is a room in the tree.
$hasStorageLocations = false;
try {
    $hasStorageLocations = \Illuminate\Database\Capsule\Manager::schema()->hasTable('ahg_storage_location');
} catch (Exception $e) {
    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);}

$hasExhibitionSpace = false;
try {
        // Enablement, not schema: tables outlive enablement, so asking whether
        // ahg_exhibition_space exists kept the menu entry for good and offered a
        // link into a module that is not loaded. Every other flag here asks
        // ahgIsPluginEnabled(); this one now does too.
        $hasExhibitionSpace = ahgIsPluginEnabled('ahgExhibitionPlugin');
} catch (Exception $e) {
    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);}

// Get pending counts for badges
$pendingBookings = 0;
$pendingResearchers = 0;

if ($isAdmin && $hasResearch) {
    try {
        $pendingBookings = (int) \Illuminate\Database\Capsule\Manager::table('research_booking')
            ->where('status', 'pending')
            ->count();
        $pendingResearchers = (int) \Illuminate\Database\Capsule\Manager::table('research_researcher')
            ->where('status', 'pending')
            ->count();
    } catch (Exception $e) {
        \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);}
}

// Pending duplicates count
$pendingDuplicates = 0;
if ($isAdmin && ahgIsPluginEnabled('ahgDedupePlugin')) {
    try {
        $pendingDuplicates = (int) \Illuminate\Database\Capsule\Manager::table('ahg_duplicate_detection')
            ->where('status', 'pending')
            ->count();
    } catch (Exception $e) {
        \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);}
}

// Pending DOI queue count
$pendingDois = 0;
if ($isAdmin && ahgIsPluginEnabled('ahgDoiPlugin')) {
    try {
        $pendingDois = (int) \Illuminate\Database\Capsule\Manager::table('ahg_doi_queue')
            ->where('status', 'pending')
            ->count();
    } catch (Exception $e) {
        \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);}
}

// Pending researcher submissions count
$pendingSubmissions = 0;
if ($isAdmin && $hasResearcher) {
    try {
        $pendingSubmissions = (int) \Illuminate\Database\Capsule\Manager::table('researcher_submission')
            ->whereIn('status', ['submitted', 'under_review'])
            ->count();
    } catch (Exception $e) {
        \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);}
}
?>
<?php if ($isAdmin): ?>
<style <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>>
#ahg-plugins-menu + .dropdown-menu { 
  font-size: 0.8rem; 
  max-height: 80vh;
  overflow-y: auto;
}
#ahg-plugins-menu + .dropdown-menu .dropdown-item { padding: 0.15rem 0.75rem; }
#ahg-plugins-menu + .dropdown-menu .dropdown-header { padding: 0.15rem 0.75rem; font-size: 0.7rem; margin-bottom: 0; }
#ahg-plugins-menu + .dropdown-menu .dropdown-divider { margin: 0.15rem 0; }
#ahg-plugins-menu + .dropdown-menu .fas, #ahg-plugins-menu + .dropdown-menu .far { font-size: 0.75rem; }
</style>
<li class="nav-item dropdown d-flex flex-column">
  <a class="nav-link dropdown-toggle d-flex align-items-center p-0" href="#" id="ahg-plugins-menu" role="button" data-bs-toggle="dropdown" aria-expanded="false">
    <i class="fas fa-2x fa-fw fa-cubes px-0 px-lg-2 py-2" data-bs-toggle="tooltip" data-bs-placement="bottom" title="<?php echo __('AHG Plugins'); ?>" aria-hidden="true"></i>
    <span class="d-lg-none mx-1"><?php echo __('AHG Plugins'); ?></span>
    <span class="visually-hidden"><?php echo __('AHG Plugins'); ?></span>
  </a>
  <ul class="dropdown-menu dropdown-menu-end mb-2" aria-labelledby="ahg-plugins-menu">
    <?php ob_start(); ?>
    <li><span class="dropdown-header"><?php echo __('Settings'); ?></span></li>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'ahgSettings', 'action' => 'index']); ?>"><i class="fas fa-cogs fa-fw me-1"></i><?php echo __('AHG Settings'); ?></a></li>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'ahgDropdown', 'action' => 'index']); ?>"><i class="fas fa-list-alt fa-fw me-1"></i><?php echo __('Dropdown Manager'); ?></a></li>

    <?php if ($hasSecurityClearance): ?>
    <li><hr class="dropdown-divider"></li>
    <li><span class="dropdown-header"><?php echo __('Security'); ?></span></li>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'securityClearance', 'action' => 'index']); ?>"><i class="fas fa-user-shield fa-fw me-1"></i><?php echo __('Clearances'); ?></a></li>
    <?php if ($sf_user->isAdministrator()): ?>
    <li><a class="dropdown-item" href="<?php echo url_for('@sso_admin'); ?>"><i class="fas fa-key fa-fw me-1"></i><?php echo __('Single sign-on'); ?></a></li>
    <?php endif; ?>
    <?php endif; ?>

    <?php if ($hasResearch): ?>
    <li><hr class="dropdown-divider"></li>
    <li><span class="dropdown-header"><?php echo __('Research'); ?></span></li>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'research', 'action' => 'dashboard']); ?>"><i class="fas fa-book-reader fa-fw me-1"></i><?php echo __('Dashboard'); ?></a></li>
    <li><a class="dropdown-item d-flex justify-content-between align-items-center" href="<?php echo url_for(['module' => 'research', 'action' => 'researchers']); ?>"><span><i class="fas fa-users fa-fw me-1"></i><?php echo __('Researchers'); ?></span><?php if ($pendingResearchers > 0): ?><span class="badge bg-warning text-dark rounded-pill"><?php echo $pendingResearchers; ?></span><?php endif; ?></a></li>
    <li><a class="dropdown-item d-flex justify-content-between align-items-center" href="<?php echo url_for(['module' => 'research', 'action' => 'bookings']); ?>"><span><i class="fas fa-calendar-alt fa-fw me-1"></i><?php echo __('Bookings'); ?></span><?php if ($pendingBookings > 0): ?><span class="badge bg-danger rounded-pill"><?php echo $pendingBookings; ?></span><?php endif; ?></a></li>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'research', 'action' => 'rooms']); ?>"><i class="fas fa-door-open fa-fw me-1"></i><?php echo __('Rooms'); ?></a></li>
    <?php endif; ?>

    <?php if ($hasResearcher): ?>
    <li><hr class="dropdown-divider"></li>
    <li><span class="dropdown-header"><?php echo __('Researcher Submissions'); ?></span></li>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'researcher', 'action' => 'dashboard']); ?>"><i class="fas fa-cloud-upload-alt fa-fw me-1"></i><?php echo __('Dashboard'); ?></a></li>
    <li><a class="dropdown-item d-flex justify-content-between align-items-center" href="<?php echo url_for(['module' => 'researcher', 'action' => 'submissions', 'status' => 'submitted']); ?>"><span><i class="fas fa-inbox fa-fw me-1"></i><?php echo __('Pending Review'); ?></span><?php if ($pendingSubmissions > 0): ?><span class="badge bg-warning text-dark rounded-pill"><?php echo $pendingSubmissions; ?></span><?php endif; ?></a></li>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'researcher', 'action' => 'importExchange']); ?>"><i class="fas fa-file-import fa-fw me-1"></i><?php echo __('Import Exchange'); ?></a></li>
    <?php endif; ?>

    <?php if ($hasAccessRequest): ?>
    <li><hr class="dropdown-divider"></li>
    <li><span class="dropdown-header"><?php echo __('Access'); ?></span></li>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'accessRequest', 'action' => 'pending']); ?>"><i class="fas fa-shield-alt fa-fw me-1"></i><?php echo __('Requests'); ?></a></li>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'accessRequest', 'action' => 'approvers']); ?>"><i class="fas fa-user-check fa-fw me-1"></i><?php echo __('Approvers'); ?></a></li>
    <?php endif; ?>

    <?php if ($hasAuditTrail): ?>
    <li><hr class="dropdown-divider"></li>
    <li><span class="dropdown-header"><?php echo __('Audit'); ?></span></li>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'auditTrail', 'action' => 'statistics']); ?>"><i class="fas fa-chart-line fa-fw me-1"></i><?php echo __('Statistics'); ?></a></li>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'auditTrail', 'action' => 'browse']); ?>"><i class="fas fa-clipboard-list fa-fw me-1"></i><?php echo __('Logs'); ?></a></li>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'auditTrail', 'action' => 'settings']); ?>"><i class="fas fa-sliders-h fa-fw me-1"></i><?php echo __('Settings'); ?></a></li>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'ahgSettings', 'action' => 'errorLog']); ?>"><i class="fas fa-exclamation-triangle fa-fw me-1"></i><?php echo __('Error Log'); ?></a></li>
    <?php endif; ?>

    <?php if ($hasRic): ?>
    <li><hr class="dropdown-divider"></li>
    <li><span class="dropdown-header"><?php echo __('RiC'); ?></span></li>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'ricDashboard', 'action' => 'index']); ?>"><i class="fas fa-project-diagram fa-fw me-1"></i><?php echo __('RiC Dashboard'); ?></a></li>
    <?php endif; ?>

    <?php if ($hasDataMigration || $hasDedupePlugin || $hasAuthority): ?>
    <li><hr class="dropdown-divider"></li>
    <li><span class="dropdown-header"><?php echo __('Data Quality'); ?></span></li>
    <?php if ($hasDataMigration): ?>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'dataMigration', 'action' => 'index']); ?>"><i class="fas fa-exchange-alt fa-fw me-1"></i><?php echo __('Data Migration'); ?></a></li>
    <?php endif; ?>
    <?php if ($hasDedupePlugin): ?>
    <li><a class="dropdown-item d-flex justify-content-between align-items-center" href="<?php echo url_for(['module' => 'dedupe', 'action' => 'index']); ?>"><span><i class="fas fa-clone fa-fw me-1"></i><?php echo __('Duplicate Detection'); ?></span><?php if ($pendingDuplicates > 0): ?><span class="badge bg-warning text-dark rounded-pill"><?php echo $pendingDuplicates; ?></span><?php endif; ?></a></li>
    <?php endif; ?>
    <?php if ($hasAuthority): ?>
    <li><a class="dropdown-item" href="<?php echo url_for('@ahg_authority_dashboard'); ?>"><i class="fas fa-id-card fa-fw me-1"></i><?php echo __('Authority dashboard'); ?></a></li>
    <?php endif; ?>
    <?php endif; ?>

    <?php if ($hasFormsPlugin): ?>
    <li><hr class="dropdown-divider"></li>
    <li><span class="dropdown-header"><?php echo __('Data Entry'); ?></span></li>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'forms', 'action' => 'index']); ?>"><i class="fas fa-edit fa-fw me-1"></i><?php echo __('Form Templates'); ?></a></li>
    <?php endif; ?>

    <?php if (ahgIsPluginEnabled('ahgIngestPlugin')): ?>
    <li><hr class="dropdown-divider"></li>
    <li><span class="dropdown-header"><?php echo __('Data Ingest'); ?></span></li>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'ingest', 'action' => 'index']); ?>"><i class="fas fa-file-upload fa-fw me-1"></i><?php echo __('Ingest Dashboard'); ?></a></li>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'ingest', 'action' => 'configure']); ?>"><i class="fas fa-plus-circle fa-fw me-1"></i><?php echo __('New Ingest'); ?></a></li>
    <li><a class="dropdown-item" href="<?php echo url_for('@ingest_grid'); ?>"><i class="fas fa-table fa-fw me-1"></i><?php echo __('Grid entry'); ?></a></li>
    <?php endif; ?>

    <?php if ($hasDoiPlugin): ?>
    <li><hr class="dropdown-divider"></li>
    <li><span class="dropdown-header"><?php echo __('DOI Management'); ?></span></li>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'doi', 'action' => 'index']); ?>"><i class="fas fa-link fa-fw me-1"></i><?php echo __('DOI Dashboard'); ?></a></li>
    <li><a class="dropdown-item d-flex justify-content-between align-items-center" href="<?php echo url_for(['module' => 'doi', 'action' => 'queue']); ?>"><span><i class="fas fa-tasks fa-fw me-1"></i><?php echo __('Minting Queue'); ?></span><?php if ($pendingDois > 0): ?><span class="badge bg-info rounded-pill"><?php echo $pendingDois; ?></span><?php endif; ?></a></li>
    <?php endif; ?>

    <?php if ($hasHeritage): ?>
    <li><hr class="dropdown-divider"></li>
    <li><span class="dropdown-header"><?php echo __('Heritage'); ?></span></li>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'heritage', 'action' => 'adminDashboard']); ?>"><i class="fas fa-landmark fa-fw me-1"></i><?php echo __('Admin'); ?></a></li>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'heritage', 'action' => 'analyticsDashboard']); ?>"><i class="fas fa-chart-line fa-fw me-1"></i><?php echo __('Analytics'); ?></a></li>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'heritage', 'action' => 'custodianDashboard']); ?>"><i class="fas fa-user-shield fa-fw me-1"></i><?php echo __('Custodian'); ?></a></li>
    <?php endif; ?>

    <?php // With the storage location tree installed, strongrooms are rooms in it
          // and Storage locations sits in the Manage menu beside Physical storage. ?>
    <?php if ($hasStrongroom && !$hasStorageLocations): ?>
    <li><hr class="dropdown-divider"></li>
    <li><span class="dropdown-header"><?php echo __('Storage'); ?></span></li>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'strongroom', 'action' => 'browse']); ?>"><i class="fas fa-warehouse fa-fw me-1"></i><?php echo __('Strongrooms'); ?></a></li>
    <?php endif; ?>

    <?php if ($hasExhibitionSpace): ?>
    <li><hr class="dropdown-divider"></li>
    <li><span class="dropdown-header"><?php echo __('Exhibition spaces'); ?></span></li>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'exhibitionSpace', 'action' => 'browse']); ?>"><i class="fas fa-palette fa-fw me-1"></i><?php echo __('Exhibition spaces'); ?></a></li>
    <?php endif; ?>

    <?php // No Workflow section: removed 24 Oct 2026 at Dr Johan Pieterse's request. The
          // pages stay reachable by URL (/workflow/dashboard, /workflow/admin). ?>

    <?php // Digital preservation pages (ahgPreservationPlugin), incl. the triage dashboard (#154). ?>
    <?php if (ahgIsPluginEnabled('ahgPreservationPlugin')): ?>
    <li><hr class="dropdown-divider"></li>
    <li><span class="dropdown-header"><?php echo __('Preservation'); ?></span></li>
    <li><a class="dropdown-item" href="<?php echo url_for('@preservation_index'); ?>"><i class="fas fa-shield-alt fa-fw me-1"></i><?php echo __('Dashboard'); ?></a></li>
    <li><a class="dropdown-item" href="<?php echo url_for('@preservation_triage'); ?>"><i class="fas fa-list-ol fa-fw me-1"></i><?php echo __('Triage'); ?></a></li>
    <?php endif; ?>

    <li><hr class="dropdown-divider"></li>
    <li><span class="dropdown-header"><?php echo __('Maintenance'); ?></span></li>
    <?php if ($hasBackup): ?>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'backup', 'action' => 'index']); ?>"><i class="fas fa-database fa-fw me-1"></i><?php echo __('Backup'); ?></a></li>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'backup', 'action' => 'restore']); ?>"><i class="fas fa-undo-alt fa-fw me-1"></i><?php echo __('Restore'); ?></a></li>
    <?php endif; ?>
    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'jobs', 'action' => 'browse']); ?>"><i class="fas fa-tasks fa-fw me-1"></i><?php echo __('Jobs'); ?></a></li>
    <?php
    // Entries plugins register with AhgNav::register('manage', ...) (catalog #292).
    // On stock AtoM ahgCorePlugin renders them; with this theme only this menu can,
    // so any not already linked from this list or from AtoM's own menus are added here.
    $ahgMenuHtml = ob_get_clean();
    echo $ahgMenuHtml;
    $ahgNavExtra = [];
    if (class_exists('AhgNav')) {
        $ahgNorm = static fn ($h) => rtrim((string) parse_url($h, PHP_URL_PATH), '/').'?'.(string) parse_url($h, PHP_URL_QUERY);
        preg_match_all('/href="([^"]+)"/', $ahgMenuHtml, $m);
        $ahgLinked = array_flip(array_map($ahgNorm, $m[1]));
        try {
            foreach (\Illuminate\Database\Capsule\Manager::table('menu')->whereNotNull('path')->pluck('path') as $ahgPath) {
                if (false === strpos($ahgPath, '%')) {
                    try {
                        $ahgLinked[$ahgNorm(url_for($ahgPath))] = true;
                    } catch (Exception $e) {
                        // A menu row naming a route that is not loaded links nowhere.
                    }
                }
            }
        } catch (Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
        }
        foreach (AhgNav::resolved('manage', $sf_user) as $item) {
            $ahgKey = $ahgNorm($item['href']);
            if (!isset($ahgLinked[$ahgKey])) {
                $ahgLinked[$ahgKey] = true;
                $ahgNavExtra[] = $item;
            }
        }
    }
    ?>
    <?php
    // Entries without a section go under More; a plugin can name its own heading
    // (e.g. "Used inside records", catalog #292).
    $ahgNavSections = [];
    foreach ($ahgNavExtra as $item) {
        $ahgNavSections[(string) ($item['section'] ?? '') ?: 'More'][] = $item;
    }
    ?>
    <?php foreach ($ahgNavSections as $ahgSection => $ahgItems): ?>
    <li><hr class="dropdown-divider"></li>
    <li><span class="dropdown-header"><?php echo htmlspecialchars(__($ahgSection), ENT_QUOTES, 'UTF-8'); ?></span></li>
    <?php foreach ($ahgItems as $item): ?>
    <li><a class="dropdown-item" href="<?php echo htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars(__($item['label']), ENT_QUOTES, 'UTF-8'); ?><?php if (!empty($item['badgeCount'])): ?> <span class="badge bg-secondary rounded-pill"><?php echo (int) $item['badgeCount']; ?></span><?php endif; ?></a></li>
    <?php endforeach; ?>
    <?php endforeach; ?>
  </ul>
</li>
<?php endif; ?>
