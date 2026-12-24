<?php decorate_with('layout_1col.php'); ?>
<?php
// Place names found in records' text, checked against an offline GeoNames
// gazetteer, for a person to confirm (#196). Records are never changed here.
$io = $sf_data->getRaw('io');
$rows = $sf_data->getRaw('rows');
$decisions = $sf_data->getRaw('decisions');
$slugs = $sf_data->getRaw('slugs');
$labels = $sf_data->getRaw('decisionLabels');
$filter = $sf_data->getRaw('filter');
$isAdmin = $sf_data->getRaw('isAdmin');
$e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$nonce = preg_replace('/^nonce=/', '', (string) sfConfig::get('csp_nonce', ''));
$q = fn (array $extra = []) => http_build_query(array_filter(['ancestor' => $io->slug ?? null, 'filter' => $filter] + $extra));
$listUrl = url_for('@ahg_ai_places');
$statusClass = ['found' => 'bg-success', 'possible misspelling' => 'bg-warning text-dark', 'not in gazetteer' => 'bg-secondary'];
$statusLabel = ['found' => __('In gazetteer'), 'possible misspelling' => __('Possible misspelling'), 'not in gazetteer' => __('Not in gazetteer')];
?>
<?php slot('title'); ?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
  <div>
    <h1 class="h3 mb-1"><i class="fas fa-map-marker-alt me-2" aria-hidden="true"></i><?php echo __('Place names to review'); ?></h1>
    <?php if ($io): ?>
      <a href="<?php echo url_for(['module' => 'informationobject', 'slug' => $io->slug]); ?>"><?php echo $e($io->title ?: $io->slug); ?></a>
    <?php else: ?>
      <span class="text-muted"><?php echo __('All records'); ?></span>
    <?php endif; ?>
  </div>
  <?php if ($io): ?>
    <form method="post" action="<?php echo url_for('@ahg_ai_places_extract') . '?' . $q(); ?>">
      <button type="submit" class="btn atom-btn-outline-success" <?php echo $sf_data->getRaw('gpuHours') ? '' : 'disabled'; ?>><i class="fas fa-search me-1" aria-hidden="true"></i><?php echo __('Find names in this collection\'s text'); ?></button>
    </form>
  <?php endif; ?>
</div>
<?php end_slot(); ?>

<style <?php echo $nonce ? 'nonce="' . $e($nonce) . '"' : ''; ?>>
  .pl-forms { max-width: 18rem; }
</style>

<p><?php echo __('Each place name is grouped by how it is printed in the records and looked up in the gazetteer. Confirm it, give the correct form of a misspelling, or mark it as not a place. A decision covers every record that prints that spelling; records and transcripts are not changed.'); ?></p>

<form method="get" action="<?php echo $listUrl; ?>" class="row g-2 align-items-end mb-3">
  <div class="col-auto">
    <label class="form-label" for="pl-ancestor"><?php echo __('Collection (slug)'); ?></label>
    <input class="form-control" id="pl-ancestor" name="ancestor" value="<?php echo $e($io->slug ?? ''); ?>" placeholder="<?php echo __('all records'); ?>">
  </div>
  <div class="col-auto">
    <label class="form-label" for="pl-filter"><?php echo __('Show'); ?></label>
    <select class="form-select" id="pl-filter" name="filter">
      <option value=""><?php echo __('All place names'); ?></option>
      <option value="undecided" <?php echo 'undecided' === $filter ? 'selected' : ''; ?>><?php echo __('Not yet decided'); ?></option>
    </select>
  </div>
  <div class="col-auto"><button type="submit" class="btn atom-btn-white"><?php echo __('Show'); ?></button></div>
  <div class="col-auto"><a class="btn atom-btn-white" href="<?php echo $listUrl . '?' . $q(['format' => 'csv']); ?>"><i class="fas fa-download me-1" aria-hidden="true"></i><?php echo __('Download CSV'); ?></a></div>
</form>

<?php if (!$sf_data->getRaw('gazetteerCount')): ?>
  <div class="alert alert-info"><?php echo __('No gazetteer is loaded yet, so names are checked only against the place access points already in the catalogue. An administrator can load GeoNames country files (for example ZA.zip from the GeoNames export) below.'); ?></div>
<?php endif; ?>

<p class="small text-muted"><?php echo $e(__('%1% place name(s) found; %2% shown.', ['%1%' => $sf_data->getRaw('total'), '%2%' => min(count($rows), $sf_data->getRaw('shown'))])); ?>
  <?php if ($sf_data->getRaw('shown') > count($rows)): ?><?php echo $e(__('Only the first %1% are listed: download the CSV for all.', ['%1%' => count($rows)])); ?><?php endif; ?></p>

<?php if ($rows): ?>
<div class="table-responsive">
<table class="table table-sm table-bordered align-middle">
  <caption class="visually-hidden"><?php echo __('Place names with gazetteer matches and decisions'); ?></caption>
  <thead><tr>
    <th scope="col"><?php echo __('Printed name'); ?></th>
    <th scope="col"><?php echo __('Gazetteer'); ?></th>
    <th scope="col"><?php echo __('Records'); ?></th>
    <th scope="col"><?php echo __('Decision'); ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ($rows as $i => $r): ?>
    <?php $d = $decisions[$r['key']] ?? null; ?>
    <tr>
      <td>
        <strong><?php echo $e($r['name']); ?></strong>
        <?php if ($r['variants'] !== $r['name']): ?><div class="small text-muted pl-forms"><?php echo $e(__('Printed as: %1%', ['%1%' => $r['variants']])); ?></div><?php endif; ?>
      </td>
      <td>
        <span class="badge <?php echo $statusClass[$r['status']]; ?>"><?php echo $e($statusLabel[$r['status']] . (null !== $r['score'] ? sprintf(' (%d%%)', round($r['score'] * 100)) : '')); ?></span>
        <?php if ($r['match']): ?><div class="small"><?php echo $e($r['match']); ?><?php echo $r['feature'] ? $e(', ' . $r['feature']) : ''; ?><?php echo $r['country'] ? $e(', ' . $r['country']) : ''; ?> <span class="text-muted"><?php echo $e('(' . $r['source'] . ')'); ?></span></div><?php endif; ?>
      </td>
      <td>
        <?php echo $e($r['items']); ?>:
        <?php foreach (array_slice($r['item_ids'], 0, 3) as $id): ?>
          <?php if (isset($slugs[$id])): ?><a class="small me-1" href="<?php echo url_for(['module' => 'informationobject', 'slug' => $slugs[$id]]); ?>"><?php echo $e($slugs[$id]); ?></a><?php endif; ?>
        <?php endforeach; ?>
      </td>
      <td>
        <?php if ($d): ?>
          <div class="small mb-1"><i class="fas fa-check me-1" aria-hidden="true"></i><?php echo $e(($labels[$d->decision] ?? $d->decision) . ($d->correct_form ? ': ' . $d->correct_form : '')); ?></div>
        <?php endif; ?>
        <form method="post" action="<?php echo url_for('@ahg_ai_places_decide') . '?' . $q(); ?>" class="d-flex flex-wrap gap-1">
          <input type="hidden" name="name" value="<?php echo $e($r['name']); ?>">
          <input type="hidden" name="gazetteer_name" value="<?php echo $e($r['match']); ?>">
          <label class="visually-hidden" for="pd-<?php echo $i; ?>"><?php echo $e(__('Decision for %1%', ['%1%' => $r['name']])); ?></label>
          <select class="form-select form-select-sm w-auto" id="pd-<?php echo $i; ?>" name="decision">
            <?php foreach ($labels as $code => $label): ?>
              <option value="<?php echo $code; ?>" <?php echo ($d->decision ?? ('found' === $r['status'] ? 'confirmed' : ('possible misspelling' === $r['status'] ? 'corrected' : 'unsure'))) === $code ? 'selected' : ''; ?>><?php echo $e($label); ?></option>
            <?php endforeach; ?>
          </select>
          <label class="visually-hidden" for="pc-<?php echo $i; ?>"><?php echo $e(__('Correct form of %1%', ['%1%' => $r['name']])); ?></label>
          <input class="form-control form-control-sm w-auto" id="pc-<?php echo $i; ?>" name="correct_form" placeholder="<?php echo __('Correct form'); ?>" value="<?php echo $e($d->correct_form ?? ('possible misspelling' === $r['status'] ? $r['match'] : '')); ?>">
          <button type="submit" class="btn btn-sm atom-btn-outline-success"><?php echo __('Save'); ?></button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php else: ?>
  <p><?php echo __('No place names found yet. Run "Find names in this collection\'s text" for a collection, or review names in Entity review (AI).'); ?></p>
<?php endif; ?>

<?php if ($isAdmin): ?>
<section class="card mt-4">
  <h2 class="h5 card-header"><?php echo __('Gazetteer'); ?></h2>
  <form method="post" enctype="multipart/form-data" action="<?php echo url_for('@ahg_ai_places_gazetteer') . '?' . $q(); ?>" class="card-body">
    <p class="small"><?php echo $e(__('%1% spelling(s) loaded. Upload a GeoNames country file (.txt or .zip, CC BY 4.0, from download.geonames.org/export/dump). Loading the same file again adds nothing new.', ['%1%' => $sf_data->getRaw('gazetteerCount')])); ?></p>
    <label class="form-label" for="pl-gz"><?php echo __('GeoNames file'); ?></label>
    <input class="form-control mb-2" type="file" id="pl-gz" name="gazetteer" accept=".txt,.zip">
    <button type="submit" class="btn atom-btn-outline-success"><?php echo __('Load'); ?></button>
  </form>
</section>
<?php endif; ?>
