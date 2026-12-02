<?php
// Base AtoM's login page sets no page title and has no h1 (WCAG 2.4.2, 1.3.1), and
// its template is locked, so the layout supplies both.
$ahgLoginPage = 'user' === $sf_request->getParameter('module') && 'login' === $sf_request->getParameter('action') && !has_slot('title');
if ($ahgLoginPage) {
    $sf_response->setTitle(__('Log in').' - '.$sf_response->getTitle());
}
?>
<?php echo get_partial('layout_start'); ?>
<?php include(sfConfig::get('sf_plugins_dir').'/ahgThemeB5Plugin/templates/_adminNotifications.php'); ?>

<div id="wrapper" class="container-xxl pt-3 flex-grow-1">
  <?php echo get_partial('alerts'); ?>
  <div id="main-column" role="main" tabindex="-1">
    <?php include_slot('title'); ?>
    <?php if ($ahgLoginPage) { ?><h1 class="visually-hidden"><?php echo __('Log in'); ?></h1><?php } ?>
    <?php include_slot('before-content'); ?>
    <?php if (!include_slot('content')) { ?>
      <div id="content">
        <?php echo $sf_content; ?>
      </div>
    <?php } ?>
    <?php include_slot('after-content'); ?>
  </div>
</div>
<?php echo get_partial('layout_end'); ?>
