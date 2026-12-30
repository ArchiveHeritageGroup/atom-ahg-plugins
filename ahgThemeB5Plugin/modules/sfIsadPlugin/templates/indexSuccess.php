<?php use_helper('AhgLabel') ?>
<?php
// Renders plugin display panels declared for a given position.
//
// Panels are declared in each plugin's extension.json and collected by
// ahgDisplayPlugin's DisplayActionRegistry. Nothing in the stack rendered them
// before this, so every declared panel was invisible.
//
// Two anchor points exist because position matters on mobile: descriptive
// panels belong beside the description, while administrative ones (versions,
// audit) belong at the end. On a phone everything stacks into one column, so a
// panel rendered last sits two-thirds down a very long page.
if (!function_exists('ahg_render_display_panels')) {
    function ahg_render_display_panels($resource, string $position): void
    {
        if (!class_exists('\AhgDisplay\Registry\DisplayActionRegistry')) {
            return;
        }
        $registry = '\AhgDisplay\Registry\DisplayActionRegistry';
        try {
            foreach ($registry::getPanelsForContext('informationobject', $position, $resource) as $panel) {
                $html = $registry::renderPanel($panel, $resource);
                if ('' === trim((string) $html)) {
                    continue;   // panel had nothing for this record
                }
                echo '<div id="panel-' . htmlspecialchars($panel['id'] ?? 'plugin', ENT_QUOTES, 'UTF-8') . '">';
                echo $html;
                echo '</div>';
            }
        } catch (Throwable $e) {
            error_log('ahgThemeB5Plugin: display panel rendering failed: ' . $e->getMessage());
        }
    }
}
?>
<?php decorate_with('layout_3col'); ?>
<?php echo "<!-- DEBUG: This is ISAD module -->\n"; ?>
<?php
// Load viewer helper from ahgUiOverridesPlugin
// Load the theme helper from wherever it is available. It lives in
// ahgCorePlugin, which the theme can rely on; the ahgUiOverridesPlugin copy is
// kept first so an existing install keeps using the one it already had. Both
// define their functions behind function_exists, so loading either is safe.
foreach ([
    sfConfig::get('sf_plugins_dir').'/ahgUiOverridesPlugin/lib/helper/informationobjectHelper.php',
    sfConfig::get('sf_plugins_dir').'/ahgCorePlugin/lib/helper/informationobjectHelper.php',
] as $ahgHelperPath) {
    if (is_file($ahgHelperPath)) {
        require_once $ahgHelperPath;

        break;
    }
}
// Load PII masking helper if privacy plugin is enabled
if (in_array('ahgPrivacyPlugin', sfProjectConfiguration::getActive()->getPlugins())) {
    require_once sfConfig::get('sf_plugins_dir') . '/ahgPrivacyPlugin/lib/helper/PiiHelper.php';
}
// Helper function for this template
// Guarded: a process that renders more than one description page (sfBrowser, some CLI paths) includes this template again.
if (!function_exists('pii_filter')) {
    function pii_filter($objectId, $content) {
        if (function_exists('pii_mask')) {
            return pii_mask($objectId, $content);
        }
        return $content;
    }
}
?>
<?php
// Full-embargo enforcement. A "full" embargo must block the ENTIRE record (metadata
// included) for users who cannot access it - guests/researchers - while staff with edit
// permission bypass (canAccessRecord handles that). Previously only the digital-object
// filter was wired, so the metadata still showed. If blocked, render an embargo notice
// and stop before any record content is output.
if (class_exists('\ahgExtendedRightsPlugin\Services\EmbargoService')) {
    try {
        $__embargoBlocked = !(new \ahgExtendedRightsPlugin\Services\EmbargoService())
            ->canAccessRecord((int) $resource->id, $sf_user);
    } catch (\Throwable $__e) {
        $__embargoBlocked = false; // never break the page on an embargo-check error
    }
    if (!empty($__embargoBlocked)) {
        slot('title'); echo __('Access restricted'); end_slot();
        slot('sidebar'); end_slot();
        ?>
        <div class="alert alert-warning my-4" role="alert">
          <h4 class="alert-heading"><i class="fas fa-lock me-2"></i><?php echo __('This record is under embargo'); ?></h4>
          <p class="mb-0"><?php echo __('Access to this record is currently restricted. Please contact the repository for more information.'); ?></p>
        </div>
        <?php
        return;
    }
}
?>
<?php slot('sidebar'); ?>
  <?php include_component('informationobject', 'contextMenu'); ?>
<?php end_slot(); ?>

<?php slot('title'); ?>

  <?php echo get_component('informationobject', 'descriptionHeader', ['resource' => $resource, 'title' => (string) $isad]); ?>
  <?php if (in_array('ahgSecurityClearancePlugin', sfProjectConfiguration::getActive()->getPlugins())): ?>
  <?php include_partial('securityClearance/securityBadge', ['resource' => $resource]); ?>
  <?php endif; ?>
  <?php if (in_array('ahgDoiPlugin', sfProjectConfiguration::getActive()->getPlugins())): ?>
  <?php include_partial('doi/recordBadge', ['resource' => $resource]); ?>
  <?php endif; ?>
  <?php if (function_exists('pii_has_redacted') && pii_has_redacted($resource->id)): ?>
  <div class="alert alert-warning py-1 px-2 mb-2 d-inline-block">
    <i class="fas fa-shield-alt me-1"></i>
    <small><?php echo __('This record contains redacted PII'); ?></small>
  </div>
  <?php endif; ?>
  <?php if (isset($errorSchema)) { ?>
    <div class="alert alert-danger" role="alert">
      <ul class="<?php echo render_b5_show_list_css_classes(); ?>">
        <?php foreach ($errorSchema as $error) { ?>
          <?php $error = sfOutputEscaper::unescape($error); ?>
          <li><?php echo $error->getMessage(); ?></li>
        <?php } ?>
      </ul>
    </div>
  <?php } ?>
  <?php include_component("accessFilter", "accessBadge", ["objectId" => $resource->id]); ?>
  <?php if (QubitInformationObject::ROOT_ID != $resource->parentId) { ?>
    <?php echo include_partial('default/breadcrumb', ['resource' => $resource, 'objects' => $resource->getAncestors()->andSelf()->orderBy('lft')]); ?>
  <?php } ?>

  <?php echo get_component('default', 'translationLinks', ['resource' => $resource]); ?>

<?php end_slot(); ?>

<?php slot('context-menu'); ?>

  <nav>

    <?php echo get_partial('informationobject/actionIcons', ['resource' => $resource]); ?>

    <?php echo get_partial('object/subjectAccessPoints', ['resource' => $resource, 'sidebar' => true]); ?>

    <?php
    // Related names belong beside the record, not beneath it. The creator events
    // are shown here too - they used to appear only in the body copy below, which
    // put "Related people and organizations" under the main block instead of in
    // the right-hand column with the other access points.
    $sidebar = true;
    $showActorEvents = true;
    include(sfConfig::get('sf_plugins_dir').'/ahgThemeB5Plugin/modules/informationobject/templates/_nameAccessPoints.php');
    ?>

    <?php echo get_partial('informationobject/genreAccessPoints', ['resource' => $resource, 'sidebar' => true]); ?>

    <?php echo get_partial('object/placeAccessPoints', ['resource' => $resource, 'sidebar' => true]); ?>

    <?php if (check_field_visibility('app_element_visibility_physical_storage')) { ?>
      <?php echo get_component('physicalobject', 'contextMenu', ['resource' => $resource]); ?>
    <?php } ?>

  </nav>

<?php end_slot(); ?>

<?php slot('before-content'); ?>

  <?php echo get_component('digitalobject', 'imageflow', ['resource' => $resource]); ?>

<?php end_slot(); ?>

<?php ahg_render_display_panels($resource, 'before-media'); ?>

<?php
// Both helpers come from OPTIONAL plugins - informationobject from
// ahgUiOverridesPlugin, DigitalObjectViewer from ahgIiifPlugin - and use_helper()
// throws if the plugin is not loaded. Disabling ahgIiifPlugin therefore took every
// description page down with an "Unable to load helper" 500, which reads as a theme
// bug rather than an absent feature. Load what is there; skip the viewer if its
// helper is not.
$ahgHelpers = ['informationobject' => false, 'DigitalObjectViewer' => false];
foreach (array_keys($ahgHelpers) as $ahgHelper) {
    try {
        use_helper($ahgHelper);
        $ahgHelpers[$ahgHelper] = true;
    } catch (\Throwable $e) {
        \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
        // Optional plugin absent - the feature it provides simply does not render.
    }
}
?>
<?php if (0 < count($resource->digitalObjectsRelatedByobjectId)) { ?>
	<?php if ($ahgHelpers['DigitalObjectViewer']) { // AHG viewer: IIIF, 3D, media ?>
		<?php foreach ($resource->digitalObjectsRelatedByobjectId as $obj) { ?>
			<?php echo render_digital_object_viewer($resource, $obj); ?>
		<?php } ?>
	<?php } else { ?>
		<?php
        // ahgIiifPlugin is off, so fall back to AtoM's own renderer rather than
        // showing nothing. A description with an image should show the image
        // whether or not an optional viewer plugin is installed - this is the
        // same principle as the table guards in issue #302, applied to a
        // component instead of a query.
        ?>
		<?php echo get_component('digitalobject', 'show', [
		    'link' => isset($digitalObjectLink) ? $digitalObjectLink : null,
		    'resource' => $resource->digitalObjectsRelatedByobjectId[0],
		    'usageType' => QubitTerm::REFERENCE_ID,
		]); ?>
	<?php } ?>
<!-- Fix model-viewer containment -->
<style <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>>
.iiif-viewer-container,
.viewer-container,
.model-wrapper,
[id^="viewer-area-"],
[id^="3d-viewer-"],
[id^="container-"] {
  position: relative !important;
  z-index: 1 !important;
  overflow: hidden !important;
  max-height: 600px !important;
  contain: layout style !important;
}
model-viewer:not(#fs-model-viewer) {
  position: relative !important;
  display: block !important;
  height: 500px !important;
  max-height: 500px !important;
  overflow: hidden !important;
}
#fullscreen-3d-modal model-viewer {
  width: 100% !important;
  height: 100% !important;
  max-height: none !important;
}
#fullscreen-3d-modal #fullscreen-3d-container {
  width: 100% !important;
  height: 100% !important;
}
.osd-viewer {
  max-height: 500px !important;
}
</style>
<?php include_partial('digitalobject/3dFullscreenModal'); ?>
<?php } ?>
<?php // The marker classes below are what stop the Favorites and Feedback
      // injectors adding a SECOND pair above the record. RecordActionBar::render()
      // returns early when its marker is already in the response; the theme drew the
      // same buttons without one, so it could not tell they were there. Same fix as
      // the duplicate Collections Management block. ?>
<!-- User Actions (compact with tooltips) -->
<?php
use Illuminate\Database\Capsule\Manager as DB;
$userId = $sf_user->getAttribute('user_id');
$sessionId = session_id();
if (empty($sessionId) && !$userId) { @session_start(); $sessionId = session_id(); }
$favoriteId = null;
$cartId = null;

// favorites belongs to ahgFavoritesPlugin and cart to ahgCartPlugin. The theme
// depends on neither, so without them these queries logged
// "Table 'favorites' doesn't exist" on every single record view. The page
// survived, but an error on every page load buries the ones that matter - and
// the buttons they drive should not be offered when the plugin is absent.
$hasFavorites = DB::schema()->hasTable('favorites');
$hasCart = DB::schema()->hasTable('cart');

if ($userId) {
    if ($hasFavorites) {
    $favoriteId = DB::table('favorites')->where('user_id', $userId)->where('archival_description_id', $resource->id)->value('id');
    }
    if ($hasCart) {
    $cartId = DB::table('cart')->where('user_id', $userId)->where('archival_description_id', $resource->id)->whereNull('completed_at')->value('id');
    }
} elseif ($sessionId && $hasCart) {
    $cartId = DB::table('cart')->where('session_id', $sessionId)->where('archival_description_id', $resource->id)->whereNull('completed_at')->value('id');
}
$hasDigitalObject = DB::table('digital_object')->where('object_id', $resource->id)->exists();
$pdfDigitalObject = DB::table('digital_object')->where('object_id', $resource->id)->where('mime_type', 'application/pdf')->first();
?>
<div class="d-flex flex-wrap gap-1 mb-3 align-items-center">
  <!-- TTS Button -->
  <link rel="stylesheet" href="/plugins/ahgCorePlugin/web/css/tts.css">
  <script src="/plugins/ahgCorePlugin/web/js/tts.js"></script>
  <button type="button"
          class="btn btn-sm btn-outline-secondary"
          data-tts-action="toggle"
          data-tts-target="#tts-content-area"
          title="<?php echo __('Read metadata aloud'); ?>"
          data-bs-toggle="tooltip"><i class="fas fa-volume-up"></i></button>
  <?php if ($pdfDigitalObject): ?>
  <button type="button" class="btn btn-sm btn-outline-info" data-tts-action="read-pdf" data-tts-pdf-id="<?php echo $pdfDigitalObject->id; ?>" title="<?php echo __('Read PDF content aloud'); ?>" data-bs-toggle="tooltip"><i class="fas fa-file-pdf"></i></button>
  <?php endif; ?>
  <?php if (in_array('ahgFavoritesPlugin', sfProjectConfiguration::getActive()->getPlugins()) && $userId): ?>
    <?php if ($favoriteId): ?>
      <a href="<?php echo url_for(['module' => 'favorites', 'action' => 'remove', 'id' => $favoriteId]); ?>" class="btn btn-xs btn-outline-danger ahg-favorite-btn" title="<?php echo __('Remove from Favorites'); ?>" data-bs-toggle="tooltip"><i class="fas fa-heart-broken"></i></a>
    <?php else: ?>
      <a href="<?php echo url_for(['module' => 'favorites', 'action' => 'add', 'slug' => $resource->slug]); ?>" class="btn btn-xs btn-outline-danger ahg-favorite-btn" title="<?php echo __('Add to Favorites'); ?>" data-bs-toggle="tooltip"><i class="fas fa-heart"></i></a>
    <?php endif; ?>
  <?php endif; ?>
  <?php if (in_array('ahgFeedbackPlugin', sfProjectConfiguration::getActive()->getPlugins())): ?>
    <a href="<?php echo url_for(['module' => 'feedback', 'action' => 'submit', 'slug' => $resource->slug]); ?>" class="btn btn-xs btn-outline-secondary ahg-feedback-btn" title="<?php echo __('Item Feedback'); ?>" data-bs-toggle="tooltip"><i class="fas fa-comment"></i></a>
  <?php endif; ?>
  <?php if (in_array('ahgRequestToPublishPlugin', sfProjectConfiguration::getActive()->getPlugins()) && $hasDigitalObject): ?>
    <a href="<?php echo url_for(['module' => 'requestToPublish', 'action' => 'submit', 'slug' => $resource->slug]); ?>" class="btn btn-xs btn-outline-primary" title="<?php echo __('Request to Publish'); ?>" data-bs-toggle="tooltip"><i class="fas fa-paper-plane"></i></a>
  <?php endif; ?>
  <?php if (in_array('ahgCartPlugin', sfProjectConfiguration::getActive()->getPlugins()) && $hasDigitalObject): ?>
    <?php if ($cartId): ?>
      <a href="<?php echo url_for(['module' => 'cart', 'action' => 'browse']); ?>" class="btn btn-xs btn-outline-success" title="<?php echo __('Go to Cart'); ?>" data-bs-toggle="tooltip"><i class="fas fa-shopping-cart"></i></a>
    <?php else: ?>
      <a href="<?php echo url_for(['module' => 'cart', 'action' => 'add', 'slug' => $resource->slug]); ?>" class="btn btn-xs btn-outline-success" title="<?php echo __('Add to Cart'); ?>" data-bs-toggle="tooltip"><i class="fas fa-cart-plus"></i></a>
    <?php endif; ?>
  <?php endif; ?>
  <?php if (in_array('ahgLoanPlugin', sfProjectConfiguration::getActive()->getPlugins()) && $sf_user->isAuthenticated()): ?>
    <a href="<?php echo url_for(['module' => 'loan', 'action' => 'add', 'type' => 'out', 'object_id' => $resource->id]); ?>" class="btn btn-xs btn-outline-warning" title="<?php echo __('New Loan'); ?>" data-bs-toggle="tooltip"><i class="fas fa-hand-holding"></i></a>
    <a href="<?php echo url_for(['module' => 'loan', 'action' => 'index', 'object_id' => $resource->id]); ?>" class="btn btn-xs btn-outline-info" title="<?php echo __('Manage Loans'); ?>" data-bs-toggle="tooltip"><i class="fas fa-exchange-alt"></i></a>
  <?php endif; ?>
</div>
<?php
    $headingsCondition = SecurityPrivileges::editCredentials($sf_user, 'informationObject');
    $headingsUrl = [$resource, 'module' => 'informationobject', 'action' => 'edit'];
?>

<?php
    // TODO: Move this to the controller when we only have B5 themes
    $headingsCondition = SecurityPrivileges::editCredentials($sf_user, 'informationObject');
    $headingsUrl = [$resource, 'module' => 'informationobject', 'action' => 'edit'];
?>

<!-- TTS Content Area -->
<div id="tts-content-area" data-tts-content>

<section id="identityArea" class="border-bottom">

  <?php if (check_field_visibility('app_element_visibility_isad_identity_area')) { ?>
    <?php echo render_b5_section_heading(
        __('Identity area'),
        $headingsCondition,
        $headingsUrl,
        [
            'anchor' => 'identity-collapse',
            'class' => 0 < count($resource->digitalObjectsRelatedByobjectId) ? '' : 'rounded-top',
        ]
    ); ?>
  <?php } ?>

  <?php echo render_show(__('Reference code'), $isad->referenceCode, ['fieldLabel' => 'referenceCode']); ?>

  <?php echo render_show(__('Title'), render_title($resource), ['fieldLabel' => 'title']); ?>

  <div class="field <?php echo render_b5_show_field_css_classes(); ?>">
    <?php echo render_b5_show_label(__('Date(s)')); ?>
    <div class="creationDates <?php echo render_b5_show_value_css_classes(); ?>">
      <ul class="<?php echo render_b5_show_list_css_classes(); ?>">
        <?php foreach ($resource->getDates() as $item) { ?>
          <li>
            <?php echo render_value_inline(Qubit::renderDateStartEnd($item->getDate(['cultureFallback' => true]), $item->startDate, $item->endDate)); ?> (<?php echo $item->getType(['cultureFallback' => true]); ?>)
          </li>
        <?php } ?>
      </ul>
    </div>
  </div>

  <?php echo render_show(__('Level of description'), render_value_inline($resource->levelOfDescription), ['fieldLabel' => 'levelOfDescription']); ?>

  <?php echo render_show(ahg_label('isad_extent_and_medium', 'Extent and medium'), render_value($resource->getCleanExtentAndMedium(['cultureFallback' => true])), ['fieldLabel' => 'extentAndMedium']); ?>
</section> <!-- /section#identityArea -->

<section id="contextArea" class="border-bottom">

  <?php if (check_field_visibility('app_element_visibility_isad_context_area')) { ?>
    <?php echo render_b5_section_heading(
        __('Context area'),
        $headingsCondition,
        $headingsUrl,
        ['anchor' => 'context-collapse']
    ); ?>
  <?php } ?>

  <div class="creatorHistories">
    <?php echo get_component('informationobject', 'creatorDetail', [
        'resource' => $resource,
        'creatorHistoryLabels' => $creatorHistoryLabels, ]); ?>
  </div>

  <div class="relatedFunctions">
    <?php foreach ($functionRelations as $item) { ?>
      <?php echo render_show(__('Related function'), link_to(render_title($item->subject->getLabel()), [$item->subject, 'module' => 'function'])); ?>
    <?php } ?>
  </div>

  <div class="repository">
    <?php echo render_show_repository(__('Repository'), $resource); ?>
  </div>

  <?php if (check_field_visibility('app_element_visibility_isad_archival_history')) { ?>
    <?php echo render_show(ahg_label('isad_archival_history', 'Archival history'), render_value(pii_filter($resource->id, $resource->getArchivalHistory(['cultureFallback' => true]))), ['fieldLabel' => 'archivalHistory']); ?>
  <?php } ?>

  <?php if (check_field_visibility('app_element_visibility_isad_immediate_source')) { ?>
    <?php echo render_show(__('Immediate source of acquisition or transfer'), render_value($resource->getAcquisition(['cultureFallback' => true])), ['fieldLabel' => 'immediateSourceOfAcquisitionOrTransfer']); ?>
  <?php } ?>

</section> <!-- /section#contextArea -->

<section id="contentAndStructureArea" class="border-bottom">

  <?php if (check_field_visibility('app_element_visibility_isad_content_and_structure_area')) { ?>
    <?php echo render_b5_section_heading(
        __('Content and structure area'),
        $headingsCondition,
        $headingsUrl,
        ['anchor' => 'content-collapse']
    ); ?>
  <?php } ?>

  <?php echo render_show(ahg_label('isad_scope_and_content', 'Scope and content'), render_value(pii_filter($resource->id, $resource->getScopeAndContent(['cultureFallback' => true]))), ['fieldLabel' => 'scopeAndContent']); ?>

  <?php if (check_field_visibility('app_element_visibility_isad_appraisal_destruction')) { ?>
    <?php echo render_show(__('Appraisal, destruction and scheduling'), render_value($resource->getAppraisal(['cultureFallback' => true])), ['fieldLabel' => 'appraisalDestructionAndScheduling']); ?>
  <?php } ?>

  <?php echo render_show(__('Accruals'), render_value($resource->getAccruals(['cultureFallback' => true])), ['fieldLabel' => 'accruals']); ?>

  <?php echo render_show(__('System of arrangement'), render_value($resource->getArrangement(['cultureFallback' => true])), ['fieldLabel' => 'systemOfArrangement']); ?>
</section> <!-- /section#contentAndStructureArea -->

<?php ahg_render_display_panels($resource, 'after-content'); ?>

<section id="conditionsOfAccessAndUseArea" class="border-bottom">

  <?php if (check_field_visibility('app_element_visibility_isad_conditions_of_access_use_area')) { ?>
    <?php echo render_b5_section_heading(
        __('Conditions of access and use area'),
        $headingsCondition,
        $headingsUrl,
        ['anchor' => 'conditions-collapse']
    ); ?>
  <?php } ?>

  <?php echo render_show(__('Conditions governing access'), render_value($resource->getAccessConditions(['cultureFallback' => true])), ['fieldLabel' => 'conditionsGoverningAccess']); ?>

  <?php echo render_show(__('Conditions governing reproduction'), render_value($resource->getReproductionConditions(['cultureFallback' => true])), ['fieldLabel' => 'conditionsGoverningReproduction']); ?>

  <?php
      $languages = [];
      foreach ($resource->language as $code) {
          $languages[] = format_language($code);
      }
      echo render_show(__('Language of material'), $languages);
  ?>

  <?php
      $scripts = [];
      foreach ($resource->script as $code) {
          $scripts[] = format_script($code);
      }
      echo render_show(__('Script of material'), $scripts);
  ?>

  <?php echo render_show(__('Language and script notes'), render_value($isad->languageNotes), ['fieldLabel' => 'languageAndScriptNotes']); ?>

  <?php if (check_field_visibility('app_element_visibility_isad_physical_condition')) { ?>
    <?php echo render_show(__('Physical characteristics and technical requirements'), render_value($resource->getPhysicalCharacteristics(['cultureFallback' => true])), ['fieldLabel' => 'physicalCharacteristics']); ?>
  <?php } ?>

  <?php echo render_show(__('Finding aids'), render_value($resource->getFindingAids(['cultureFallback' => true])), ['fieldLabel' => 'findingAids']); ?>

  <?php echo get_component('informationobject', 'findingAidLink', ['resource' => $resource]); ?>

</section> <!-- /section#conditionsOfAccessAndUseArea -->

<section id="alliedMaterialsArea" class="border-bottom">

  <?php if (check_field_visibility('app_element_visibility_isad_allied_materials_area')) { ?>
    <?php echo render_b5_section_heading(
        __('Allied materials area'),
        $headingsCondition,
        $headingsUrl,
        ['anchor' => 'allied-collapse']
    ); ?>
  <?php } ?>

  <?php echo render_show(__('Existence and location of originals'), render_value($resource->getLocationOfOriginals(['cultureFallback' => true])), ['fieldLabel' => 'existenceAndLocationOfOriginals']); ?>

  <?php echo render_show(__('Existence and location of copies'), render_value($resource->getLocationOfCopies(['cultureFallback' => true])), ['fieldLabel' => 'existenceAndLocationOfCopies']); ?>

  <?php echo render_show(__('Related units of description'), render_value($resource->getRelatedUnitsOfDescription(['cultureFallback' => true])), ['fieldLabel' => 'relatedUnitsOfDescription']); ?>

  <div class="relatedMaterialDescriptions">
    <?php echo get_partial('informationobject/relatedMaterialDescriptions', ['resource' => $resource, 'template' => 'isad']); ?>
  </div>

  <?php foreach ($resource->getNotesByType(['noteTypeId' => QubitTerm::PUBLICATION_NOTE_ID]) as $item) { ?>
    <?php echo render_show(__('Publication note'), render_value($item->getContent(['cultureFallback' => true])), ['fieldLabel' => 'publicationNote']); ?>
  <?php } ?>
</section> <!-- /section#alliedMaterialsArea -->

<?php // Descriptive plugin panels (Additional Fields) render here, immediately
      // before the Notes area, so a find's structured detail reads as part of
      // the description rather than being buried after it. ?>
<?php ahg_render_display_panels($resource, 'before-notes'); ?>

<section id="notesArea" class="border-bottom">

  <?php if (check_field_visibility('app_element_visibility_isad_notes_area')) { ?>
    <?php echo render_b5_section_heading(
        __('Notes area'),
        $headingsCondition,
        $headingsUrl,
        ['anchor' => 'notes-collapse']
    ); ?>
  <?php } ?>

  <?php if (check_field_visibility('app_element_visibility_isad_notes')) { ?>
    <?php foreach ($resource->getNotesByType(['noteTypeId' => QubitTerm::GENERAL_NOTE_ID]) as $item) { ?>
      <?php echo render_show(__('Note'), render_value($item->getContent(['cultureFallback' => true])), ['fieldLabel' => 'generalNote']); ?>
    <?php } ?>
  <?php } ?>

  <div class="alternativeIdentifiers">
    <?php echo get_partial('informationobject/alternativeIdentifiersIndex', ['resource' => $resource]); ?>
  </div>
</section> <!-- /section#notesArea -->

<section id="accessPointsArea" class="border-bottom">

  <?php if (check_field_visibility('app_element_visibility_isad_access_points_area')) { ?>
    <?php echo render_b5_section_heading(
        __('Access points'),
        $headingsCondition,
        $headingsUrl,
        ['anchor' => 'access-collapse']
    ); ?>
  <?php } ?>

  <div class="subjectAccessPoints">
    <?php echo get_partial('object/subjectAccessPoints', ['resource' => $resource]); ?>
  </div>

  <div class="placeAccessPoints">
    <?php echo get_partial('object/placeAccessPoints', ['resource' => $resource]); ?>
  </div>

  <?php // Related names render in the context menu (right column) instead - see
        // the sidebar include above. Rendering both put the same block in two
        // places on the page. ?>

  <div class="genreAccessPoints">
    <?php echo get_partial('informationobject/genreAccessPoints', ['resource' => $resource]); ?>
  </div>
</section> <!-- /section#accessPointsArea -->

<section id="museumControlArea" class="border-bottom">
<?php if (function_exists('checkPluginEnabled') && checkPluginEnabled('ahgMuseumPlugin')): ?>
<?php use_helper('MuseumMetadata'); ?>
<?php if (has_museum_metadata($resource)) { ?>
  <?php include_partial('informationobject/museumMetadata', ['resource' => $resource]) ?>
<?php } ?>
<?php endif; ?>
</section> 

<section id="descriptionControlArea" class="border-bottom">

  <?php if (check_field_visibility('app_element_visibility_isad_description_control_area')) { ?>
    <?php echo render_b5_section_heading(
        __('Description control area'),
        $headingsCondition,
        $headingsUrl,
        ['anchor' => 'description-collapse']
    ); ?>
  <?php } ?>

  <?php if (check_field_visibility('app_element_visibility_isad_control_description_identifier')) { ?>
    <?php echo render_show(__('Description identifier'), $resource->getDescriptionIdentifier(['cultureFallback' => true]), ['fieldLabel' => 'descriptionIdentifier']); ?>
  <?php } ?>

  <?php if (check_field_visibility('app_element_visibility_isad_control_institution_identifier')) { ?>
    <?php echo render_show(__('Institution identifier'), $resource->getInstitutionResponsibleIdentifier(['cultureFallback' => true]), ['fieldLabel' => 'institutionIdentifier']); ?>
  <?php } ?>

  <?php if (check_field_visibility('app_element_visibility_isad_control_rules_conventions')) { ?>
    <?php echo render_show(__('Rules and/or conventions used'), render_value($resource->getRules(['cultureFallback' => true])), ['fieldLabel' => 'rulesAndOrConventionsUsed']); ?>
  <?php } ?>

  <?php if (check_field_visibility('app_element_visibility_isad_control_status')) { ?>
    <?php echo render_show(__('Status'), render_value_inline($resource->descriptionStatus), ['fieldLabel' => 'descriptionStatus']); ?>
  <?php } ?>

  <?php if (check_field_visibility('app_element_visibility_isad_control_level_of_detail')) { ?>
    <?php echo render_show(__('Level of detail'), render_value_inline($resource->descriptionDetail), ['fieldLabel' => 'levelOfDetail']); ?>
  <?php } ?>

  <?php if (check_field_visibility('app_element_visibility_isad_control_dates')) { ?>
    <?php echo render_show(__('Dates of creation revision deletion'), render_value($resource->getRevisionHistory(['cultureFallback' => true])), ['fieldLabel' => 'datesOfCreationRevisionDeletion']); ?>
  <?php } ?>

  <?php if (check_field_visibility('app_element_visibility_isad_control_languages')) { ?>
    <?php
        $languages = [];
        foreach ($resource->languageOfDescription as $code) {
            $languages[] = format_language($code);
        }
        echo render_show(__('Language(s)'), $languages);
    ?>
  <?php } ?>

  <?php if (check_field_visibility('app_element_visibility_isad_control_scripts')) { ?>
    <?php
        $scripts = [];
        foreach ($resource->scriptOfDescription as $code) {
            $scripts[] = format_script($code);
        }
        echo render_show(__('Script(s)'), $scripts);
    ?>
  <?php } ?>

  <?php if (check_field_visibility('app_element_visibility_isad_control_sources')) { ?>
    <?php echo render_show(__('Sources'), render_value($resource->getSources(['cultureFallback' => true])), ['fieldLabel' => 'sources']); ?>
  <?php } ?>

  <?php if (check_field_visibility('app_element_visibility_isad_control_archivists_notes')) { ?>
    <?php foreach ($resource->getNotesByType(['noteTypeId' => QubitTerm::ARCHIVIST_NOTE_ID]) as $item) { ?>
      <?php echo render_show(__('Archivist\'s note'), render_value($item->getContent(['cultureFallback' => true])), ['fieldLabel' => 'archivistNote']); ?>
    <?php } ?>
  <?php } ?>

</section> <!-- /section#descriptionControlArea -->

<?php if ($sf_user->isAuthenticated()) { ?>

  <div class="section border-bottom" id="rightsArea">

    <?php echo render_b5_section_heading(__('Rights area')); ?>

    <div class="relatedRights">
      <?php echo get_component('right', 'relatedRights', ['resource' => $resource]); ?>
    </div>

  </div> <!-- /section#rightsArea -->

<?php } ?>

<!-- PROVENANCE AREA (positioned above digital object metadata) -->
<?php if (in_array('ahgProvenancePlugin', sfProjectConfiguration::getActive()->getPlugins())): ?>
<?php $provenanceHtml = get_component('provenance', 'provenanceDisplay', ['objectId' => $resource->id]); ?>
<?php if ('' !== trim((string) $provenanceHtml)): // hide the whole section (heading included) when no provenance is recorded ?>
<section id="provenanceArea" class="border-bottom">
  <?php echo render_b5_section_heading(__('Provenance & Chain of Custody'), false, null, ['anchor' => 'provenance-collapse']); ?>
  <?php echo $provenanceHtml; ?>
</section> <!-- /section#provenanceArea -->
<?php endif ?>
<?php endif ?>

  <div class="digitalObjectMetadata">
	<?php echo get_component('digitalobject', 'metadata', ['resource' => $resource->digitalObjectsRelatedByobjectId[0], 'object' => $resource]); ?>
  </div>

<section id="accessionArea" class="border-bottom">

  <?php echo render_b5_section_heading(__('Accession area')); ?>

  <div class="accessions">
    <?php echo get_component('informationobject', 'accessions', ['resource' => $resource]); ?>
  </div>

  <!-- EXTENDED RIGHTS AREA (rights statement, CC, TK labels, embargo status) -->
  <?php include_partial('informationobject/extendedRightsArea', ['resource' => $resource]); ?>

</section> <!-- /section#accessionArea -->

<?php if (in_array('ahgRicExplorerPlugin', sfProjectConfiguration::getActive()->getPlugins())) { include_component('ricExplorer', 'ricPanel', ['resource' => $resource]); } ?>

<?php ahg_render_display_panels($resource, 'below-content'); ?>

</div><!-- /TTS Content Area -->

<?php slot('after-content'); ?>
  <?php echo get_partial('informationobject/actions', ['resource' => $resource]); ?> 
<?php end_slot(); ?>

<?php echo get_component('object', 'gaInstitutionsDimension', ['resource' => $resource]); ?>
