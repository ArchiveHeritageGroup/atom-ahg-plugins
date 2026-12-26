<?php
$v = $sf_data->getRaw('values');
$m = $sf_data->getRaw('mandate');
$esc = fn ($x) => htmlspecialchars((string) $x, ENT_QUOTES, 'UTF-8');
$val = fn ($k) => $esc($v[$k] ?? '');
?>
<?php slot('title'); ?><h1><?php echo $esc($m ? __('Edit mandate') : __('Add new mandate')); ?></h1><?php end_slot(); ?>

<?php foreach ($sf_data->getRaw('errors') as $e) { ?><div class="alert alert-danger"><?php echo $esc(__($e)); ?></div><?php } ?>

<form method="post" action="<?php echo $esc($m ? url_for('@mandate_edit?id='.(int) $m->id) : url_for('@mandate_add')); ?>">
  <?php echo class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::renderHiddenField() : ''; ?>
  <div class="mb-3"><label class="form-label" for="m-title"><?php echo $esc(__('Title')); ?> *</label>
    <input name="title" id="m-title" class="form-control" required value="<?php echo $val('title'); ?>"></div>
  <div class="row g-3 mb-3">
    <div class="col-md-4"><label class="form-label" for="m-type"><?php echo $esc(__('Type')); ?></label>
      <select name="mandate_type" id="m-type" class="form-select">
        <?php foreach ($sf_data->getRaw('types') as $t) { ?><option value="<?php echo $esc($t); ?>" <?php echo ($v['mandate_type'] ?? '') === $t ? 'selected' : ''; ?>><?php echo $esc(__(ucfirst($t))); ?></option><?php } ?>
      </select></div>
    <div class="col-md-4"><label class="form-label" for="m-ident"><?php echo $esc(__('Identifier or citation')); ?></label>
      <input name="identifier" id="m-ident" class="form-control" value="<?php echo $val('identifier'); ?>"></div>
    <div class="col-md-4"><label class="form-label" for="m-jur"><?php echo $esc(__('Jurisdiction')); ?></label>
      <input name="jurisdiction" id="m-jur" class="form-control" value="<?php echo $val('jurisdiction'); ?>"></div>
  </div>
  <div class="row g-3 mb-3">
    <div class="col-md-3"><label class="form-label" for="m-from"><?php echo $esc(__('In force from (YYYY-MM-DD)')); ?></label>
      <input name="in_force_from" id="m-from" class="form-control" value="<?php echo $val('in_force_from'); ?>"></div>
    <div class="col-md-3"><label class="form-label" for="m-to"><?php echo $esc(__('In force to (YYYY-MM-DD)')); ?></label>
      <input name="in_force_to" id="m-to" class="form-control" value="<?php echo $val('in_force_to'); ?>"></div>
    <div class="col-md-6"><label class="form-label" for="m-url"><?php echo $esc(__('Link to the public text')); ?></label>
      <input name="text_url" id="m-url" type="url" class="form-control" value="<?php echo $val('text_url'); ?>"></div>
  </div>
  <div class="mb-3"><label class="form-label" for="m-desc"><?php echo $esc(__('Description')); ?></label>
    <textarea name="description" id="m-desc" class="form-control" rows="3"><?php echo $val('description'); ?></textarea></div>
  <ul class="actions mb-3 nav gap-2">
    <li><button class="btn atom-btn-outline-success"><?php echo $esc(__('Save')); ?></button></li>
    <li><a class="btn atom-btn-outline-light" href="<?php echo $esc($m ? url_for('@mandate_view?id='.(int) $m->id) : url_for('@mandate_browse')); ?>"><?php echo $esc(__('Cancel')); ?></a></li>
  </ul>
</form>
