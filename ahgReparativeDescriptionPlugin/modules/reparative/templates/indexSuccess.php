<?php
$h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$filters = $sf_data->getRaw('filters');
$rows = $sf_data->getRaw('rows');
include_partial('reparative/nav', ['active' => 'queue']);
?>
<p><?php echo __('Listed terms found by the scan. Nothing here changes a description until a reviewer applies a revision. Run the scan from the command line: php symfony reparative:scan'); ?></p>

<form method="get" action="<?php echo url_for('@reparative_index'); ?>" class="row g-2 align-items-end mb-3">
  <div class="col-auto">
    <label for="rp-status" class="form-label"><?php echo __('Status'); ?></label>
    <select id="rp-status" name="status" class="form-select">
      <?php foreach ($sf_data->getRaw('statuses') as $s) { ?><option value="<?php echo $h($s); ?>"<?php echo $s === $filters['status'] ? ' selected' : ''; ?>><?php echo $h(__(ucfirst($s))); ?></option><?php } ?>
    </select>
  </div>
  <div class="col-auto">
    <label for="rp-severity" class="form-label"><?php echo __('Severity'); ?></label>
    <select id="rp-severity" name="severity" class="form-select">
      <option value=""><?php echo __('Any'); ?></option>
      <?php foreach (['high', 'medium', 'low'] as $s) { ?><option value="<?php echo $s; ?>"<?php echo $s === $filters['severity'] ? ' selected' : ''; ?>><?php echo $h(__(ucfirst($s))); ?></option><?php } ?>
    </select>
  </div>
  <div class="col-auto">
    <label for="rp-category" class="form-label"><?php echo __('Category'); ?></label>
    <select id="rp-category" name="category" class="form-select">
      <option value=""><?php echo __('Any'); ?></option>
      <?php foreach ($sf_data->getRaw('categories') as $c) { ?><option value="<?php echo $h($c); ?>"<?php echo $c === $filters['category'] ? ' selected' : ''; ?>><?php echo $h($c); ?></option><?php } ?>
    </select>
  </div>
  <div class="col-auto"><button type="submit" class="btn btn-primary"><?php echo __('Filter'); ?></button></div>
</form>

<p role="status"><?php echo __('%1% matches', ['%1%' => (int) $total]); ?><?php if ($hidden) { ?> - <?php echo __('%1% on this page are on records you cannot edit and are not shown', ['%1%' => (int) $hidden]); ?><?php } ?></p>

<?php if ($rows) { ?>
<div class="table-responsive">
<table class="table table-bordered table-sm">
  <caption class="visually-hidden"><?php echo __('Review queue'); ?></caption>
  <thead><tr>
    <th scope="col"><?php echo __('Description'); ?></th>
    <th scope="col"><?php echo __('Field'); ?></th>
    <th scope="col"><?php echo __('Term'); ?></th>
    <th scope="col"><?php echo __('Severity'); ?></th>
    <th scope="col"><?php echo __('In context'); ?></th>
    <th scope="col"><?php echo __('Review'); ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ($rows as $r) { ?>
    <tr>
      <td><?php echo $h($r->title ?: $r->slug ?: '#'.$r->object_id); ?></td>
      <td><?php echo $h(str_replace('_', ' ', $r->field)); ?> (<?php echo $h($r->culture); ?>)</td>
      <td><?php echo $h($r->term); ?><br><small class="text-muted"><?php echo $h($r->category); ?></small></td>
      <td><?php echo $h(__(ucfirst($r->severity))); ?></td>
      <td><?php echo $h($r->context); ?></td>
      <td><a class="btn btn-sm btn-outline-primary" href="<?php echo url_for(['module' => 'reparative', 'action' => 'review', 'id' => $r->id]); ?>"><?php echo __('Review'); ?><span class="visually-hidden"> <?php echo $h($r->term); ?> - <?php echo $h($r->title ?: $r->object_id); ?></span></a></td>
    </tr>
  <?php } ?>
  </tbody>
</table>
</div>
<?php } ?>

<nav aria-label="<?php echo __('Pages'); ?>">
  <ul class="pagination">
    <?php if ($page > 1) { ?><li class="page-item"><a class="page-link" href="<?php echo url_for('@reparative_index').'?'.http_build_query($filters + ['page' => $page - 1]); ?>"><?php echo __('Previous'); ?></a></li><?php } ?>
    <?php if ($page * 50 < $total) { ?><li class="page-item"><a class="page-link" href="<?php echo url_for('@reparative_index').'?'.http_build_query($filters + ['page' => $page + 1]); ?>"><?php echo __('Next'); ?></a></li><?php } ?>
  </ul>
</nav>
