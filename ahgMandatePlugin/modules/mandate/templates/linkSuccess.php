<?php
$mention = $sf_data->getRaw('mention');
$targetName = $sf_data->getRaw('targetName');
$targetType = $sf_data->getRaw('targetType');
$objectId = $sf_data->getRaw('objectId');
$mandateId = $sf_data->getRaw('mandateId');
$esc = fn ($x) => htmlspecialchars((string) $x, ENT_QUOTES, 'UTF-8');
$options = $sf_data->getRaw('options');
?>
<?php slot('title'); ?><h1><?php echo $esc(__('Link a mandate')); ?></h1><?php end_slot(); ?>

<?php foreach ($sf_data->getRaw('errors') as $e) { ?><div class="alert alert-danger"><?php echo $esc($e); ?></div><?php } ?>

<form method="post" action="<?php echo $esc(url_for('@mandate_link')); ?>">
  <?php echo class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::renderHiddenField() : ''; ?>
  <input type="hidden" name="mention" value="<?php echo $esc($mention); ?>">

  <?php if ($objectId && $targetType) { ?>
    <input type="hidden" name="object_id" value="<?php echo (int) $objectId; ?>">
    <p><?php echo $esc('function' === $targetType ? __('Function') : __('Authority record')); ?>: <strong><?php echo $esc($targetName); ?></strong></p>
  <?php } else { ?>
    <div class="mb-3"><label class="form-label" for="ml-target"><?php echo $esc(__('Authority record or function (slug or exact authorised name)')); ?> *</label>
      <input name="target" id="ml-target" class="form-control" required></div>
  <?php } ?>
  <?php if ('' !== $mention) { ?>
    <p class="text-muted"><?php echo $esc(__('From the mandate text')); ?>: <em><?php echo $esc($mention); ?></em></p>
  <?php } ?>

  <div class="mb-3"><label class="form-label" for="ml-mandate"><?php echo $esc(__('Mandate')); ?></label>
    <select name="mandate_id" id="ml-mandate" class="form-select">
      <option value=""><?php echo $esc(__('- Create a new mandate (fields below) -')); ?></option>
      <?php foreach ($options as $o) { ?>
        <option value="<?php echo (int) $o->id; ?>" <?php echo (int) $mandateId === (int) $o->id ? 'selected' : ''; ?>><?php echo $esc($o->title.($o->identifier ? ' ('.$o->identifier.')' : '')); ?></option>
      <?php } ?>
    </select></div>

  <fieldset class="border rounded p-3 mb-3"><legend class="h6"><?php echo $esc(__('New mandate')); ?></legend>
    <div class="row g-2">
      <div class="col-md-6"><label class="form-label small" for="ml-title"><?php echo $esc(__('Title')); ?></label>
        <input name="new_title" id="ml-title" class="form-control form-control-sm" value="<?php echo $esc($mention); ?>"></div>
      <div class="col-md-2"><label class="form-label small" for="ml-type"><?php echo $esc(__('Type')); ?></label>
        <select name="new_type" id="ml-type" class="form-select form-select-sm"><?php foreach ($sf_data->getRaw('types') as $t) { ?><option value="<?php echo $esc($t); ?>"><?php echo $esc(__(ucfirst($t))); ?></option><?php } ?></select></div>
      <div class="col-md-2"><label class="form-label small" for="ml-ident"><?php echo $esc(__('Identifier or citation')); ?></label>
        <input name="new_identifier" id="ml-ident" class="form-control form-control-sm"></div>
      <div class="col-md-2"><label class="form-label small" for="ml-jur"><?php echo $esc(__('Jurisdiction')); ?></label>
        <input name="new_jurisdiction" id="ml-jur" class="form-control form-control-sm"></div>
    </div>
  </fieldset>

  <div class="row g-2 mb-3">
    <div class="col-md-3"><label class="form-label" for="ml-start"><?php echo $esc(__('From (YYYY-MM-DD)')); ?></label><input name="start_date" id="ml-start" class="form-control"></div>
    <div class="col-md-3"><label class="form-label" for="ml-end"><?php echo $esc(__('To (YYYY-MM-DD)')); ?></label><input name="end_date" id="ml-end" class="form-control"></div>
    <div class="col-md-6"><label class="form-label" for="ml-note"><?php echo $esc(__('Note')); ?></label><input name="note" id="ml-note" class="form-control"></div>
  </div>
  <button class="btn atom-btn-outline-success"><?php echo $esc(__('Save link')); ?></button>
</form>
