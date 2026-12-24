<?php echo get_partial('layout_start'); ?>
<?php include(sfConfig::get('sf_plugins_dir').'/ahgThemeB5Plugin/templates/_adminNotifications.php'); ?>
<div id="wrapper" class="container-xxl pt-3 flex-grow-1">
  <?php echo get_partial('alerts'); ?>
  <div class="row">
    <div id="sidebar" class="col-md-3 d-print-none" role="complementary" aria-label="<?php echo __('Filters and navigation'); ?>">
      <?php include_slot('sidebar'); ?>
    </div>
    <div id="main-column" class="col-md-9" role="main" tabindex="-1">
      <?php include_slot('title'); ?>
      <?php include_slot('before-content'); ?>
      <?php if (!include_slot('content')) { ?>
        <div id="content">
          <?php echo $sf_content; ?>
        </div>
      <?php } ?>
      <?php include_slot('after-content'); ?>
    </div>
  </div>
</div>
<?php echo get_partial('layout_end'); ?>
