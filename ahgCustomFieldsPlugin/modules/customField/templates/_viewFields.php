<?php
/**
 * Custom fields view partial, for entity view pages that are not built from
 * display panels (e.g. the gallery view). Renders the values as a card.
 *
 * Required variables: $entityType (string), $objectId (int)
 */

$objectId = (int) ($objectId ?? 0);
if ($objectId <= 0) {
    return;
}

$pluginDir = sfConfig::get('sf_plugins_dir') . '/ahgCustomFieldsPlugin';
require_once $pluginDir . '/lib/Repository/FieldDefinitionRepository.php';
require_once $pluginDir . '/lib/Repository/FieldValueRepository.php';
require_once $pluginDir . '/lib/Service/CustomFieldService.php';
require_once $pluginDir . '/lib/Service/CustomFieldRenderService.php';

// Staff see every field; visitors only those marked visible to the public
// (same rule as the display panel).
$publicOnly = !(sfContext::hasInstance() && sfContext::getInstance()->getUser()->hasCredential(['administrator', 'editor', 'contributor', 'translator'], false));
$html = (new \AhgCustomFieldsPlugin\Service\CustomFieldRenderService())->renderViewFields($entityType, $objectId, $publicOnly);

if (empty($html)) {
    return;
}
?>
<section class="card mb-4" id="additionalFieldsArea">
  <div class="card-header">
    <h5 class="mb-0"><i class="bi bi-input-cursor-text me-2"></i><?php echo __('Additional Fields'); ?></h5>
  </div>
  <div class="card-body">
    <?php echo $html; ?>
  </div>
</section>
