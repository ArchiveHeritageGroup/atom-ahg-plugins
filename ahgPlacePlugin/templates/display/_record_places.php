<?php
/**
 * Place names on a record page: for each place access point this plugin holds
 * names for, the name in use at the time of the record (from the record's
 * dates) and the current name. Rendered by DisplayActionRegistry with
 * $resource (the record). Renders nothing when the plugin is off or no place
 * of the record has a name history.
 */
if (!isset($resource) || empty($resource->id) || !class_exists('\AhgPlacePlugin\Services\PlaceService')) {
    return;
}
try {
    $culture = \sfContext::hasInstance() ? \sfContext::getInstance()->getUser()->getCulture() : 'en';
    $rows = (new \AhgPlacePlugin\Services\PlaceService($culture))->forRecord((int) $resource->id);
} catch (\Throwable $ex) {
    error_log('ahgPlacePlugin record panel: '.$ex->getMessage());

    return;
}
if (!$rows) {
    return;
}
$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$span = static function ($n) use ($e) {
    $from = (string) ($n['date_from'] ?? '');
    $to = (string) ($n['date_to'] ?? '');
    $d = '' !== $from && '' !== $to ? $from.' to '.$to : ('' !== $from ? 'from '.$from : ('' !== $to ? 'until '.$to : ''));

    return $e($n['name_type']).('' !== $d ? ', '.$e($d) : '');
};
?>
<section class="ahg-place-names border-bottom mb-3" aria-labelledby="ahg-place-names-h">
  <h2 id="ahg-place-names-h" class="h5 p-2 mb-0"><?php echo __('Place names'); ?></h2>
  <dl class="px-2">
  <?php foreach ($rows as $r) { $cur = $r['current']; $then = $r['at_time']; ?>
    <dt><a href="<?php echo url_for(['module' => 'term', 'slug' => $r['place']->slug]); ?>"><?php echo $e($cur['name']); ?></a></dt>
    <dd>
      <?php if ($then && $then['name'] !== $cur['name']) { ?>
        <?php echo __('Name at the time of this record'); ?>: <strong><?php echo $e($then['name']); ?></strong> (<?php echo $span($then); ?>).
        <?php echo __('Current name'); ?>: <strong><?php echo $e($cur['name']); ?></strong>.
      <?php } elseif ($then) { ?>
        <?php echo __('The same name was in use at the time of this record'); ?> (<?php echo $span($then); ?>).
      <?php } else { ?>
        <?php echo __('Current name'); ?>: <strong><?php echo $e($cur['name']); ?></strong>.
      <?php } ?>
      <?php if ($r['others']) { ?>
        <br><span class="small text-muted"><?php echo __('Also known as'); ?>: <?php echo implode('; ', array_map(fn ($n) => $e($n['name']), $r['others'])); ?></span>
      <?php } ?>
    </dd>
  <?php } ?>
  </dl>
</section>
