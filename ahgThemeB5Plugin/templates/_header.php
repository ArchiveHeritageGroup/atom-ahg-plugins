<div class="visually-hidden-focusable p-3 border-bottom">
  <a class="btn btn-sm btn-secondary" href="#main-column">
    <?php echo __('Skip to main content'); ?>
  </a>
</div>

<?php echo get_component('default', 'privacyMessage'); ?>

<?php echo get_component('default', 'updateCheck'); ?>

<?php if ($sf_user->isAdministrator() && '' === (\AtomExtensions\Services\SettingService::getValue('siteBaseUrl') ?? '')) { ?>
  <div class="alert alert-warning rounded-0 text-center mb-0" role="alert">
    <?php echo link_to(__('Please configure your site base URL'), 'settings/siteInformation', ['class' => 'alert-link']); ?>
  </div>
<?php } ?>

<header id="top-bar" class="navbar navbar-expand-lg navbar-dark bg-dark d-print-none">
  <div class="container-fluid">
    <?php if (sfConfig::get('app_toggleLogo') || sfConfig::get('app_toggleTitle')) { ?>
      <a class="navbar-brand d-flex flex-wrap flex-lg-nowrap align-items-center py-0 me-0" href="<?php echo url_for('@homepage'); ?>" title="<?php echo __('Home'); ?>" rel="home">
        <?php if (sfConfig::get('app_toggleLogo')) { ?>
          <?php
            $customLogo = null;
            try {
                if (class_exists('Illuminate\Database\Capsule\Manager')) {
                    $row = \Illuminate\Database\Capsule\Manager::table('ahg_settings')
                        ->where('setting_key', 'ahg_logo_path')
                        ->where('setting_group', 'general')
                        ->first();
                    if ($row && !empty($row->setting_value)) {
                        $logoFile = sfConfig::get('sf_root_dir').$row->setting_value;
                        if (file_exists($logoFile)) {
                            $customLogo = $row->setting_value;
                        }
                    }
                }
            } catch (Exception $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);}
          ?>
          <?php if ($customLogo): ?>
            <img src="<?php echo $customLogo; ?>" alt="<?php echo __('Logo'); ?>" class="d-inline-block my-2 me-3" height="35">
          <?php else: ?>
            <?php echo image_tag('/plugins/arDominionB5Plugin/images/logo', ['alt' => __('AtoM logo'), 'class' => 'd-inline-block my-2 me-3', 'height' => '35']); ?>
          <?php endif; ?>
        <?php } ?>
        <?php if (sfConfig::get('app_toggleTitle') && !empty(sfConfig::get('app_siteTitle'))) { ?>
          <span class="text-wrap my-1 me-3"><?php echo esc_specialchars(sfConfig::get('app_siteTitle')); ?></span>
        <?php } ?>
      </a>
    <?php } ?>
    <button class="navbar-toggler atom-btn-secondary my-2 me-1 px-1" type="button" data-bs-toggle="collapse" data-bs-target="#navbar-content" aria-controls="navbar-content" aria-expanded="false">
      <i class="fas fa-2x fa-fw fa-bars" data-bs-toggle="tooltip" data-bs-placement="bottom" title="<?php echo __('Toggle navigation'); ?>" aria-hidden="true"></i>
      <span class="visually-hidden"><?php echo __('Toggle navigation'); ?></span>
    </button>
    <nav class="collapse navbar-collapse flex-wrap justify-content-end me-1" id="navbar-content" aria-label="<?php echo __('Main navigation'); ?>">
      <div class="d-flex flex-wrap flex-lg-nowrap flex-grow-1">
        <?php echo get_component('menu', 'browseMenu', ['sf_cache_key' => 'dominion-b5'.$sf_user->getCulture().$sf_user->getUserID()]); ?>
        <?php echo get_component('search', 'box'); ?>
      </div>
      <div class="d-flex flex-nowrap flex-column flex-lg-row align-items-strech align-items-lg-center">
        <ul class="navbar-nav mx-lg-2">
	  <?php // Every RiC Tools entry is an administrator page. ?>
	  <?php if ($sf_user->isAdministrator() && in_array('ahgRicExplorerPlugin', sfProjectConfiguration::getActive()->getPlugins())): ?>
          <!-- RiC Tools Dropdown -->
          <li class="nav-item dropdown d-flex flex-column">
            <a
              class="nav-link dropdown-toggle d-flex align-items-center p-0"
              href="#"
              id="ric-tools-menu"
              role="button"
              data-bs-toggle="dropdown"
              aria-expanded="false">
              <i
                class="fas fa-2x fa-fw fa-sitemap px-0 px-lg-2 py-2"
                data-bs-toggle="tooltip"
                data-bs-placement="bottom"
                data-bs-custom-class="d-none d-lg-block"
                title="<?php echo __('RiC Tools'); ?>"
                aria-hidden="true">
              </i>
              <span class="d-lg-none mx-1" aria-hidden="true">
                <?php echo __('RiC Tools'); ?>
              </span>
              <span class="visually-hidden">
                <?php echo __('RiC Tools'); ?>
              </span>
            </a>
            <ul class="dropdown-menu dropdown-menu-end mb-2" aria-labelledby="ric-tools-menu">
              <li><span class="dropdown-header"><?php echo __('RiC Tools'); ?></span></li>
              <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'ricDashboard', 'action' => 'index']); ?>"><i class="fas fa-tachometer-alt me-2"></i><?php echo __('Dashboard'); ?></a></li>
              <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'ricDashboard', 'action' => 'syncStatus']); ?>"><i class="fas fa-sync me-2"></i><?php echo __('Sync Status'); ?></a></li>
              <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'ricDashboard', 'action' => 'queue']); ?>"><i class="fas fa-tasks me-2"></i><?php echo __('Queue'); ?></a></li>
              <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'ricDashboard', 'action' => 'logs']); ?>"><i class="fas fa-history me-2"></i><?php echo __('Sync Logs'); ?></a></li>
              <li><hr class="dropdown-divider"></li>
              <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'ahgSettings', 'action' => 'section', 'section' => 'fuseki']); ?>"><i class="fas fa-cog me-2"></i><?php echo __('Settings'); ?></a></li>
              <li><a class="dropdown-item" href="https://www.ica.org/standards/RiC/ontology" target="_blank"><i class="fas fa-book me-2"></i><?php echo __('RiC-O Reference'); ?></a></li>
            </ul>
          </li>
          
          <?php endif; ?>

          <?php if (in_array('ahgHelpPlugin', sfProjectConfiguration::getActive()->getPlugins())): ?>
          <!-- Help Center. Rendered only when ahgHelpPlugin provides the route:
               url_for() throws on an unknown route, and this sits in the header
               of every page. -->
          <?php $ahgHelpUrl = class_exists('AhgNav') ? AhgNav::safeUrl('@help_index') : null; ?>
          <?php if (null !== $ahgHelpUrl) { ?>
          <li class="nav-item d-flex flex-column">
            <a
              class="nav-link d-flex align-items-center p-0"
              href="<?php echo $ahgHelpUrl; ?>"
              target="_blank"
              rel="noopener"
              id="help-center-menu">
              <i
                class="fas fa-2x fa-fw fa-question-circle px-0 px-lg-2 py-2"
                data-bs-toggle="tooltip"
                data-bs-placement="bottom"
                data-bs-custom-class="d-none d-lg-block"
                title="<?php echo __('Help Center (press F1 for help on this page)'); ?>"
                aria-hidden="true">
              </i>
              <span class="d-lg-none mx-1" aria-hidden="true">
                <?php echo __('Help Center'); ?>
              </span>
              <span class="visually-hidden">
                <?php echo __('Help Center'); ?>
              </span>
            </a>
          </li>
          <?php } // $ahgHelpUrl ?>
          <?php endif; ?>

          <?php // Tenant switcher: shows itself only to administrators and users with more than one repository. ?>
          <?php if (in_array('ahgMultiTenantPlugin', sfProjectConfiguration::getActive()->getPlugins())) { ?>
            <?php echo get_component('tenantSwitcher', 'switcher'); ?>
          <?php } ?>

          <?php echo get_component('menu', 'mainMenu', ['sf_cache_key' => 'dominion-b5'.$sf_user->getCulture().$sf_user->getUserID()]); ?>
          <?php echo get_component('menu', 'clipboardMenu'); ?>
          <?php if (sfConfig::get('app_toggleLanguageMenu')) { ?>
            <?php echo get_component('menu', 'changeLanguageMenu'); ?>
          <?php } ?>
          <?php echo get_component('menu', 'quickLinksMenu'); ?>
          
          <!-- AHG Admin Menu -->
          <?php include(sfConfig::get('sf_plugins_dir').'/ahgThemeB5Plugin/templates/_ahgAdminMenu.php'); ?>
          
        </ul>
        <?php echo get_component('menu', 'userMenu'); ?>
      </div>
    </nav>
  </div>
</header>

<?php if (sfConfig::get('app_toggleDescription') && !empty(sfConfig::get('app_siteDescription'))) { ?>
  <div class="bg-secondary text-white d-print-none" role="region" aria-label="<?php echo __('Site notice'); ?>">
    <div class="container-xl py-1">
      <?php echo esc_specialchars(sfConfig::get('app_siteDescription')); ?>
    </div>
  </div>
<?php } ?>
