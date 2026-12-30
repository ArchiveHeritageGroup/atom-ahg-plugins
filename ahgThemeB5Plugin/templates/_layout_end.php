<?php
// Include dynamic CSS variables from AHG Settings
$dynamicStylesPath = sfConfig::get('sf_plugins_dir').'/ahgSettingsPlugin/modules/ahgSettings/templates/_dynamicStyles.php';
if (file_exists($dynamicStylesPath)) {
    include($dynamicStylesPath);
}
?>
<!-- D3.js for visualizations -->
<script src="/plugins/ahgThemeB5Plugin/web/js/d3.v7.min.js"></script>
<style <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>>
/* Override mediaelement CSS that hides native video controls */
.ahg-media-player video::-webkit-media-controls,
.ahg-media-player video::-webkit-media-controls-panel,
.ahg-media-player video::-webkit-media-controls-start-playback-button,
#content video::-webkit-media-controls,
video.ahg-native-video::-webkit-media-controls {
    -webkit-appearance: media-controls-container !important;
    display: flex !important;
    opacity: 1 !important;
    visibility: visible !important;
}
</style>
<script <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>>
// Force show native video controls
document.addEventListener('DOMContentLoaded', function() {
    var videos = document.querySelectorAll('.ahg-media-player video');
    videos.forEach(function(video) {
        video.setAttribute('controls', 'controls');
        video.controls = true;
        // Remove any inline styles that might hide controls
        video.style.setProperty('pointer-events', 'auto', 'important');
    });
});
</script>

<?php // Voice Commands - only load the UI, styles and engine when the feature
      // is switched on (Admin > AHG Settings > Voice AI). Otherwise nothing
      // loads, so there is no mic icon and no speech/listening at all. The
      // client-side getSettings self-disable was unreliable (the engine could
      // start before it ran), so gate it server-side. ?>
<?php if (\AtomExtensions\Services\AhgSettingsService::getBool('voice_enabled', false)) { ?>
  <link rel="stylesheet" href="/plugins/ahgThemeB5Plugin/css/voiceCommands.css?v=213.1" <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>>

  <?php include(sfConfig::get('sf_plugins_dir').'/ahgThemeB5Plugin/templates/_voiceCommands.php'); ?>

  <script src="/plugins/ahgThemeB5Plugin/js/voiceCommandRegistry.js?v=<?php echo time(); ?>" <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>></script>
  <script src="/plugins/ahgThemeB5Plugin/js/voiceCommandTranslations.js?v=<?php echo time(); ?>" <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>></script>
  <script src="/plugins/ahgThemeB5Plugin/js/voiceCommands.js?v=<?php echo time(); ?>" <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>></script>
<?php } ?>

<?php // Theme overrides (custom.css). The webpack bundle is the only theme
      // stylesheet the layout emits, so custom.css was never loaded and every
      // override in it - including the record-view carousel styling added in
      // v3.88.10 - had no effect on any page. Load it after the bundle so the
      // overrides win. ?>
<link rel="stylesheet" href="/plugins/ahgThemeB5Plugin/web/css/custom.css?v=3.88.22" <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>>

<?php // Online help (ahgHelpPlugin). The plugin registers these through
      // $response->addJavascript()/addStylesheet(), but this theme never calls
      // include_javascripts()/include_stylesheets(), so they were never emitted:
      // contextual help, F1 and help-page search were all dead. Load them here
      // directly, the same way the voice assets are loaded above.
      // help-chatbot.js is deliberately not loaded - it adds a floating chat
      // widget to every page, which is a separate decision. ?>
<?php if (in_array('ahgHelpPlugin', sfProjectConfiguration::getActive()->getPlugins())) { ?>
  <link rel="stylesheet" href="/plugins/ahgHelpPlugin/css/help.css?v=1.1.0" <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>>

  <script src="/plugins/ahgHelpPlugin/js/help-context.js?v=1.2.0" <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>></script>
  <script src="/plugins/ahgHelpPlugin/js/help-search.js?v=1.1.0" <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>></script>
<?php } ?>

<?php // Session guard (#207): warns before an idle session ends and holds a
      // save made after it, so typed edits are not lost to the login page.
      // Signed-in users only; the length comes from the server. ?>
<?php $ahgSessionUser = sfContext::getInstance()->getUser(); ?>
<?php if ($ahgSessionUser->isAuthenticated()) { ?>
  <?php require_once sfConfig::get('sf_plugins_dir').'/ahgThemeB5Plugin/modules/sessionStatus/actions/actions.class.php'; ?>
  <script src="/plugins/ahgThemeB5Plugin/web/js/session-guard.js?v=1.0.1"
    data-timeout="<?php echo (int) sessionStatusActions::effectiveTimeout($ahgSessionUser); ?>"
    data-status-url="<?php echo url_for('@ahg_session_status'); ?>"
    data-login-url="<?php echo url_for(['module' => 'user', 'action' => 'login']); ?>"
    data-signed-in-url="<?php echo url_for('@ahg_session_signed_in'); ?>"
    data-text-warn="<?php echo __('You will be signed out in %1% because you have not been active.'); ?>"
    data-text-stay="<?php echo __('Stay signed in'); ?>"
    data-text-ended="<?php echo __('Your session has ended because you were not active. Anything you typed on this page is still here: sign in again in a new tab, then come back and save.'); ?>"
    data-text-signin="<?php echo __('Sign in (new tab)'); ?>"
    data-text-held="<?php echo __('Not saved yet: your session has ended. Your changes are still on this page. Sign in again in a new tab, then come back here and press Save.'); ?>"
    <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>></script>
<?php } ?>

<?php // Site footer with the accessibility statement link (#213 F-23, F-15 contentinfo).
      // It appears once a static page with the slug "accessibility" or "accessibility-statement"
      // exists, so the link is never dead on a site that has not published a statement yet. Base
      // AtoM will not give a page the slug "accessibility" where ahgAccessibilityPlugin is on (the
      // slug matches that plugin's module URL, so the page gets "accessibility-2"), which is why
      // "accessibility-statement" is accepted too. ?>
<?php
// Footer text and branding come from Admin > AHG Settings (ahg_footer_text, ahg_show_branding).
$ahgA11yStatement = null;
$ahgFooterText = '';
try {
    $ahgA11yStatement = \Illuminate\Database\Capsule\Manager::table('slug')
        ->join('static_page', 'static_page.id', '=', 'slug.object_id')
        ->whereIn('slug.slug', ['accessibility', 'accessibility-statement'])
        ->orderBy('slug.slug')
        ->value('slug.slug');
    $ahgFooterSettings = \Illuminate\Database\Capsule\Manager::table('ahg_settings')
        ->whereIn('setting_key', ['ahg_footer_text', 'ahg_show_branding'])
        ->pluck('setting_value', 'setting_key');
    if ('false' !== ($ahgFooterSettings['ahg_show_branding'] ?? 'true')) {
        $ahgFooterText = trim((string) ($ahgFooterSettings['ahg_footer_text'] ?? ''));
    }
} catch (\Throwable $e) {
    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
}
$ahgFooterFilled = $ahgA11yStatement || '' !== $ahgFooterText;
?>
<?php // One footer element, always there (empty until it has content): plugins that add to the
      // page before </footer> (as stock AtoM's theme allows) need it on every site. ?>
<footer class="ahg-site-footer d-print-none<?php echo $ahgFooterFilled ? ' border-top py-2 text-center small' : ''; ?>">
<?php if ('' !== $ahgFooterText) { ?>
  <div><?php echo esc_specialchars($ahgFooterText); ?></div>
<?php } ?>
<?php if ($ahgA11yStatement) { ?>
  <a href="<?php echo url_for(['module' => 'staticpage', 'slug' => $ahgA11yStatement]); ?>"><?php echo __('Accessibility'); ?></a>
<?php } ?>
</footer>

<?php include(sfConfig::get('sf_plugins_dir').'/ahgThemeB5Plugin/templates/_whatsappBubble.php'); ?>

</body>
</html>
