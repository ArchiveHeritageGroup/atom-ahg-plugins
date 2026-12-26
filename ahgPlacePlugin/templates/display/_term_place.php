<?php
/**
 * Name history, authority link and position on a place's own page. Included
 * by ahgTermTaxonomyPlugin's term page when this plugin is on; $resource is the
 * term. Editors get the link to the edit page even when nothing is held yet.
 */
if (!isset($resource) || empty($resource->id) || !class_exists('\AhgPlacePlugin\Services\PlaceService')
    || \AhgPlacePlugin\Services\PlaceService::PLACE_TAXONOMY != $resource->taxonomyId) {
    return;
}
try {
    $culture = \sfContext::getInstance()->getUser()->getCulture();
    $service = new \AhgPlacePlugin\Services\PlaceService($culture);
    $termId = (int) $resource->id;
    $names = $service->names($termId);
    $authority = $service->authority($termId);
    $hierarchy = $service->hierarchy($termId);
} catch (\Throwable $ex) {
    error_log('ahgPlacePlugin term panel: '.$ex->getMessage());

    return;
}
$canEdit = \AtomExtensions\Services\AclService::check($resource, 'update');
$held = count($names) > 1 || null !== ($names[0]['id'] ?? null) || $authority || $hierarchy;
if (!$held && !$canEdit) {
    return;
}
$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$slug = $resource->slug;
?>
<section class="ahg-place border rounded mb-3" aria-labelledby="ahg-place-h">
  <h2 id="ahg-place-h" class="h5 p-2 mb-0 border-bottom"><?php echo __('Names, authority and position'); ?></h2>
  <div class="p-2">
  <?php if ($held) { ?>
    <table class="table table-sm mb-2">
      <thead><tr><th scope="col"><?php echo __('Name'); ?></th><th scope="col"><?php echo __('Type'); ?></th><th scope="col"><?php echo __('Language'); ?></th><th scope="col"><?php echo __('Dates'); ?></th></tr></thead>
      <tbody>
      <?php foreach ($names as $n) { ?>
        <tr><td><?php echo $e($n['name']); ?><?php if ($n['preferred']) { ?> <span class="badge bg-success"><?php echo __('Preferred'); ?></span><?php } ?></td>
          <td><?php echo $e($n['name_type']); ?></td><td><?php echo $e($n['language']); ?></td>
          <td><?php echo $e(trim(($n['date_from'] ?? '').' - '.($n['date_to'] ?? ''), ' -')); ?></td></tr>
      <?php } ?>
      </tbody>
    </table>
    <?php if ($authority) { ?>
      <p class="mb-1">
        <?php if ($authority->geonames_uri) { ?>GeoNames: <a href="<?php echo $e($authority->geonames_uri); ?>" rel="noopener"><?php echo $e($authority->geonames_uri); ?></a><br><?php } ?>
        <?php if ($authority->wikidata_uri) { ?>Wikidata: <a href="<?php echo $e($authority->wikidata_uri); ?>" rel="noopener"><?php echo $e($authority->wikidata_uri); ?></a><br><?php } ?>
        <?php if (null !== $authority->latitude) { ?><?php echo __('Position'); ?>: <?php echo $e((float) $authority->latitude.', '.(float) $authority->longitude); ?><?php } ?>
      </p>
    <?php } ?>
    <?php if ($hierarchy) { ?>
      <p class="mb-1"><?php echo __('Within, over time'); ?>:
        <?php echo implode('; ', array_map(fn ($h) => $e($h['parent_name'].' ('.trim(($h['date_from'] ?? '').'-'.($h['date_to'] ?? ''), '-').')'), $hierarchy)); ?></p>
    <?php } ?>
  <?php } ?>
    <p class="mb-0 small">
      <a href="<?php echo url_for('@ahg_place_rico?slug='.$slug); ?>"><?php echo __('RiC-O (JSON-LD)'); ?></a>
      <?php if ($canEdit) { ?> | <a href="<?php echo url_for('@ahg_place_edit?slug='.$slug); ?>"><?php echo __('Edit names, authority and position'); ?></a><?php } ?>
    </p>
  </div>
</section>
