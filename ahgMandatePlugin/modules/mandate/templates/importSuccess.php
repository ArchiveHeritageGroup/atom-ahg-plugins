<?php
$esc = fn ($x) => htmlspecialchars((string) $x, ENT_QUOTES, 'UTF-8');
$result = $sf_data->getRaw('result');
$lists = $sf_data->getRaw('lists');
$token = class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::renderHiddenField() : '';
?>
<?php slot('title'); ?><h1><?php echo $esc(__('Import mandates')); ?></h1><?php end_slot(); ?>

<?php if ($result) { ?>
  <div class="alert <?php echo $result['errors'] ? 'alert-warning' : 'alert-success'; ?>">
    <?php echo $esc(__('%1% added, %2% already present.', ['%1%' => $result['created'], '%2%' => $result['skipped']])); ?>
    <?php foreach ($result['errors'] as $e) { ?><br><?php echo $esc($e); ?><?php } ?>
  </div>
<?php } ?>

<?php if ($lists) { ?>
<form method="post" action="<?php echo $esc(url_for('@mandate_import')); ?>" class="row g-2 align-items-end mb-4">
  <?php echo $token; ?>
  <div class="col-md-6"><label class="form-label" for="mi-list"><?php echo $esc(__('Starter list from an installed module')); ?></label>
    <select name="list" id="mi-list" class="form-select"><?php foreach (array_keys($lists) as $k) { ?><option value="<?php echo $esc($k); ?>"><?php echo $esc($k); ?></option><?php } ?></select></div>
  <div class="col-md-3"><button class="btn atom-btn-outline-light"><?php echo $esc(__('Import list')); ?></button></div>
</form>
<?php } ?>

<form method="post" enctype="multipart/form-data" action="<?php echo $esc(url_for('@mandate_import')); ?>" class="row g-2 align-items-end mb-3">
  <?php echo $token; ?>
  <div class="col-md-6"><label class="form-label" for="mi-csv"><?php echo $esc(__('CSV file')); ?></label>
    <input type="file" name="csv" id="mi-csv" accept=".csv,text/csv" class="form-control"></div>
  <div class="col-md-3"><button class="btn atom-btn-outline-light"><?php echo $esc(__('Upload and import')); ?></button></div>
</form>
<p class="text-muted small"><?php echo $esc(__('The first row names the columns:')); ?> <code><?php echo $esc(implode(',', $sf_data->getRaw('columns'))); ?></code>. <?php echo $esc(__('Only title is required. Type is legislation, regulation, policy or delegation. Rows already present (same title, identifier and jurisdiction) are skipped.')); ?></p>
<p><a href="<?php echo $esc(url_for('@mandate_browse')); ?>"><?php echo $esc(__('Return to mandate list')); ?></a></p>
