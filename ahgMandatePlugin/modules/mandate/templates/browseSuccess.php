<?php
$q = $sf_data->getRaw('q');
$type = $sf_data->getRaw('type');
$rows = $sf_data->getRaw('mandates');
$esc = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<?php slot('title'); ?><h1><?php echo $esc(__('Mandates')); ?></h1><?php end_slot(); ?>

<?php if ($sf_user->hasFlash('notice')) { ?><div class="alert alert-success"><?php echo $esc($sf_user->getFlash('notice')); ?></div><?php } ?>

<form method="get" action="<?php echo $esc(url_for('@mandate_browse')); ?>" class="row g-2 align-items-end mb-3">
  <div class="col-md-5"><label class="form-label small" for="m-q"><?php echo $esc(__('Search title, identifier or jurisdiction')); ?></label>
    <input name="q" id="m-q" class="form-control form-control-sm" value="<?php echo $esc($q); ?>"></div>
  <div class="col-md-3"><label class="form-label small" for="m-type"><?php echo $esc(__('Type')); ?></label>
    <select name="type" id="m-type" class="form-select form-select-sm"><option value=""><?php echo $esc(__('All types')); ?></option>
      <?php foreach ($sf_data->getRaw('types') as $t) { ?><option value="<?php echo $esc($t); ?>" <?php echo $type === $t ? 'selected' : ''; ?>><?php echo $esc(__(ucfirst($t))); ?></option><?php } ?>
    </select></div>
  <div class="col-md-2"><button class="btn btn-sm atom-btn-outline-light"><?php echo $esc(__('Search')); ?></button></div>
</form>

<div class="table-responsive">
<table class="table table-sm table-hover align-middle">
  <thead class="table-light"><tr><th><?php echo $esc(__('Title')); ?></th><th><?php echo $esc(__('Type')); ?></th><th><?php echo $esc(__('Identifier or citation')); ?></th><th><?php echo $esc(__('Jurisdiction')); ?></th><th><?php echo $esc(__('In force')); ?></th><th><?php echo $esc(__('Links')); ?></th></tr></thead>
  <tbody>
  <?php if (!$rows) { ?><tr><td colspan="6" class="text-center text-muted py-4"><?php echo $esc(__('No mandates yet.')); ?></td></tr><?php } ?>
  <?php foreach ($rows as $m) { ?>
    <tr>
      <td><a href="<?php echo $esc(url_for('@mandate_view?id='.(int) $m->id)); ?>"><?php echo $esc($m->title); ?></a></td>
      <td><?php echo $esc(__(ucfirst($m->mandate_type))); ?></td>
      <td><?php echo $esc($m->identifier); ?></td>
      <td><?php echo $esc($m->jurisdiction); ?></td>
      <td><?php echo $esc(trim($m->in_force_from.($m->in_force_to ? ' - '.$m->in_force_to : ''))); ?></td>
      <td><?php echo (int) $m->link_count; ?></td>
    </tr>
  <?php } ?>
  </tbody>
</table>
</div>

<?php slot('after-content'); ?>
  <?php if ($canEdit) { ?>
  <ul class="actions mb-3 nav gap-2">
    <li><a class="btn atom-btn-outline-light" href="<?php echo $esc(url_for('@mandate_add')); ?>"><?php echo $esc(__('Add new')); ?></a></li>
    <li><a class="btn atom-btn-outline-light" href="<?php echo $esc(url_for('@mandate_link')); ?>"><?php echo $esc(__('Link a mandate')); ?></a></li>
    <li><a class="btn atom-btn-outline-light" href="<?php echo $esc(url_for('@mandate_import')); ?>"><?php echo $esc(__('Import')); ?></a></li>
  </ul>
  <?php } ?>
<?php end_slot(); ?>
