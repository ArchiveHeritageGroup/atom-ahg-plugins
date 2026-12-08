<?php decorate_with('layout_1col'); ?>
<?php
$code = (string) $sf_data->getRaw('code');
$items = $sf_data->getRaw('items') ?: [];
$containers = $sf_data->getRaw('containers') ?: [];
$containerOptions = $sf_data->getRaw('containerOptions') ?: [];
$csrfToken = (string) $sf_data->getRaw('csrfToken');
$where = function ($item) {
    if (!$item->container) {
        return __('No container recorded');
    }
    $parts = [];
    foreach (['shelf' => __('Shelf'), 'row' => __('Row'), 'position' => __('Position')] as $f => $label) {
        if ('' !== (string) $item->{$f}) {
            $parts[] = $label.' '.esc_entities($item->{$f});
        }
    }

    return implode(', ', $parts);
};
?>

<?php slot('title'); ?>
  <h1><?php echo __('Scan to find, confirm or move'); ?></h1>
<?php end_slot(); ?>

<?php slot('content'); ?>
<div class="container-fluid">
  <?php if ($sf_user->hasFlash('notice')) { ?>
    <div class="alert alert-success" role="status"><?php echo $sf_user->getFlash('notice'); ?></div>
  <?php } ?>
  <?php if ($sf_user->hasFlash('error')) { ?>
    <div class="alert alert-danger" role="alert"><?php echo $sf_user->getFlash('error'); ?></div>
  <?php } ?>

  <form method="get" action="<?php echo url_for(['module' => 'storageScan', 'action' => 'index']); ?>" class="row g-2 mb-2" role="search">
    <div class="col-sm-8 col-md-6">
      <label for="scan-code" class="form-label fw-bold"><?php echo __('Object number or barcode'); ?></label>
      <input type="text" id="scan-code" name="code" class="form-control form-control-lg" value="<?php echo esc_entities($code); ?>" autocomplete="off" autofocus>
    </div>
    <div class="col-auto align-self-end">
      <button type="submit" class="btn btn-primary btn-lg"><i class="fas fa-barcode me-1" aria-hidden="true"></i><?php echo __('Find'); ?></button>
    </div>
  </form>
  <p class="text-muted small mb-4"><?php echo __('Type or scan an object number, an item barcode or a container barcode. A scanner that types the code and presses Enter finds it straight away.'); ?></p>

  <?php if ('' !== $code && !$items && !$containers) { ?>
    <div class="alert alert-warning"><?php echo __('Nothing found for "%1%". Check the code, or search by title in the browse pages.', ['%1%' => esc_entities($code)]); ?></div>
  <?php } ?>

  <?php foreach ($containers as $c) { ?>
    <div class="alert alert-info">
      <strong><?php echo __('Container'); ?>:</strong>
      <?php echo $c->slug ? link_to(esc_entities($c->name), ['module' => 'physicalobject', 'slug' => $c->slug]) : esc_entities($c->name); ?>
      <?php if ($c->barcode) { ?><span class="badge bg-secondary ms-1"><?php echo esc_entities($c->barcode); ?></span><?php } ?>
      <?php if ($c->flat) { ?> - <?php echo esc_entities($c->flat); ?><?php } ?>
      <br><?php echo __('%1% item(s) in this container', ['%1%' => count($c->itemIds)]); ?>
    </div>
  <?php } ?>

  <?php foreach ($items as $item) { ?>
    <?php
      $recordUrl = $item->slug ? ('gallery' === $item->object_type
          ? url_for(['module' => 'gallery', 'action' => 'index', 'slug' => $item->slug])
          : url_for(['module' => 'informationobject', 'slug' => $item->slug])) : null;
    ?>
    <div class="card mb-3">
      <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h2 class="h5 mb-0">
          <?php echo $recordUrl ? '<a href="'.$recordUrl.'">'.esc_entities($item->title ?: $item->slug).'</a>' : esc_entities($item->title); ?>
        </h2>
        <span>
          <?php if ($item->identifier) { ?><span class="badge bg-dark"><?php echo esc_entities($item->identifier); ?></span><?php } ?>
          <?php if ($item->barcode) { ?><span class="badge bg-secondary"><i class="fas fa-barcode me-1" aria-hidden="true"></i><?php echo esc_entities($item->barcode); ?></span><?php } ?>
        </span>
      </div>
      <div class="card-body">
        <dl class="row mb-3">
          <dt class="col-sm-3"><?php echo __('Current container'); ?></dt>
          <dd class="col-sm-9">
            <?php if ($item->container) { ?>
              <?php echo $item->container->slug ? link_to(esc_entities($item->container->name), ['module' => 'physicalobject', 'slug' => $item->container->slug]) : esc_entities($item->container->name); ?>
              <?php if ($item->container->barcode) { ?><span class="badge bg-secondary ms-1"><?php echo esc_entities($item->container->barcode); ?></span><?php } ?>
            <?php } else { ?>
              <span class="text-danger"><?php echo __('No container recorded'); ?></span>
            <?php } ?>
          </dd>
          <?php if ($item->container && ($item->container->path || $item->container->flat)) { ?>
            <dt class="col-sm-3"><?php echo __('Where'); ?></dt>
            <dd class="col-sm-9">
              <?php if ($item->container->path) { ?>
                <?php echo esc_entities(implode(' > ', array_map(function ($p) { return is_array($p) ? $p['name'] : $p->name; }, $item->container->path))); ?>
              <?php } else { ?>
                <?php echo esc_entities($item->container->flat); ?>
              <?php } ?>
            </dd>
          <?php } ?>
          <?php if ($item->container && '' !== $where($item)) { ?>
            <dt class="col-sm-3"><?php echo __('In the container'); ?></dt>
            <dd class="col-sm-9"><?php echo $where($item); ?></dd>
          <?php } ?>
          <dt class="col-sm-3"><?php echo __('Last confirmed'); ?></dt>
          <dd class="col-sm-9">
            <?php echo $item->lastCheck
                ? __('%1% by %2%', ['%1%' => esc_entities($item->lastCheck->created_at), '%2%' => esc_entities($item->lastCheck->username ?: '-')])
                : __('Not yet confirmed'); ?>
          </dd>
        </dl>

        <div class="row g-3">
          <?php if ($item->container) { ?>
            <div class="col-md-4">
              <form method="post" action="<?php echo url_for(['module' => 'storageScan', 'action' => 'confirm']); ?>">
                <input type="hidden" name="_ahg_csrf_token" value="<?php echo esc_entities($csrfToken); ?>">
                <input type="hidden" name="id" value="<?php echo (int) $item->id; ?>">
                <input type="hidden" name="code" value="<?php echo esc_entities($code); ?>">
                <button type="submit" class="btn btn-success"><i class="fas fa-check me-1" aria-hidden="true"></i><?php echo __('Confirm location'); ?></button>
              </form>
            </div>
          <?php } ?>
          <div class="col-md-8">
            <form method="post" action="<?php echo url_for(['module' => 'storageScan', 'action' => 'move']); ?>" class="border rounded p-2">
              <input type="hidden" name="_ahg_csrf_token" value="<?php echo esc_entities($csrfToken); ?>">
              <input type="hidden" name="id" value="<?php echo (int) $item->id; ?>">
              <input type="hidden" name="code" value="<?php echo esc_entities($code); ?>">
              <div class="fw-bold mb-2"><?php echo __('Move to'); ?></div>
              <div class="row g-2">
                <div class="col-sm-6">
                  <label class="form-label small" for="to-id-<?php echo (int) $item->id; ?>"><?php echo __('Container'); ?></label>
                  <select name="to_id" id="to-id-<?php echo (int) $item->id; ?>" class="form-select">
                    <option value=""><?php echo __('- Choose a container -'); ?></option>
                    <?php foreach ($containerOptions as $opt) { ?>
                      <option value="<?php echo (int) $opt->id; ?>"><?php echo esc_entities($opt->name.($opt->barcode ? ' ('.$opt->barcode.')' : '')); ?></option>
                    <?php } ?>
                  </select>
                </div>
                <div class="col-sm-6">
                  <label class="form-label small" for="to-code-<?php echo (int) $item->id; ?>"><?php echo __('or scan the container barcode'); ?></label>
                  <input type="text" name="to_code" id="to-code-<?php echo (int) $item->id; ?>" class="form-control" autocomplete="off">
                </div>
                <?php foreach (['shelf' => __('Shelf'), 'row' => __('Row'), 'position' => __('Position')] as $f => $label) { ?>
                  <div class="col-4">
                    <label class="form-label small" for="<?php echo $f.'-'.(int) $item->id; ?>"><?php echo $label; ?></label>
                    <input type="text" name="<?php echo $f; ?>" id="<?php echo $f.'-'.(int) $item->id; ?>" class="form-control form-control-sm" maxlength="50" value="<?php echo esc_entities((string) $item->{$f}); ?>">
                  </div>
                <?php } ?>
              </div>
              <button type="submit" class="btn btn-outline-primary mt-2"><i class="fas fa-arrows-alt me-1" aria-hidden="true"></i><?php echo __('Move'); ?></button>
            </form>
          </div>
        </div>
      </div>
    </div>
  <?php } ?>
</div>
<?php end_slot(); ?>
