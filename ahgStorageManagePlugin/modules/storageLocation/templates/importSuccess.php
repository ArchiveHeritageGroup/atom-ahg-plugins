<?php use_helper('I18N') ?>
<?php decorate_with('layout_1col'); ?>

<?php slot('content'); ?>

<?php $units = \AhgStorageManage\Services\StorageLocationCsvService::UNITS; ?>
<div class="container-fluid">
  <h1><?php echo __('Import storage locations') ?></h1>

  <?php if ($error) { ?>
    <div class="alert alert-danger" role="alert"><?php echo $error ?></div>
  <?php } ?>

  <?php if ($report) { ?>
    <?php if (count($report['errors'])) { ?>
      <div class="alert alert-danger" role="alert">
        <p class="mb-2"><strong><?php echo __('Nothing was saved. Correct the file and try again.') ?></strong></p>
        <ul class="mb-0">
          <?php foreach ($report['errors'] as $message) { ?>
            <li><?php echo $message ?></li>
          <?php } ?>
        </ul>
      </div>
    <?php } else { ?>
      <div class="alert alert-<?php echo $report['saved'] ? 'success' : 'info' ?>" role="status">
        <strong><?php echo $report['saved'] ? __('The locations were saved.') : __('The file is correct. Nothing was saved yet.') ?></strong>
        <ul class="mb-0">
          <li><?php echo __($report['saved'] ? 'Locations added: %1%' : 'Locations that will be added: %1%', ['%1%' => count($report['created'])]) ?></li>
          <li><?php echo __('Already there and left as they are: %1%', ['%1%' => $report['existing']]) ?></li>
        </ul>
        <?php if ($report['saved']) { ?>
          <a href="<?php echo url_for('storageLocation/browse') ?>"><?php echo __('Browse Storage Locations') ?></a>
        <?php } else { ?>
          <?php echo __('To save them, choose the file again and untick "Only check the file".') ?>
        <?php } ?>
      </div>
    <?php } ?>
    <?php if (count($report['ignored'])) { ?>
      <div class="alert alert-warning"><?php echo __('These columns are not used: %1%', ['%1%' => implode(', ', $sf_data->getRaw('report')['ignored'])]) ?></div>
    <?php } ?>
  <?php } ?>

  <form method="post" action="<?php echo url_for('storageLocation/import') ?>" enctype="multipart/form-data" class="card mb-4">
    <input type="hidden" name="_ahg_csrf_token" value="<?php echo htmlspecialchars(function_exists('csrf_token') ? csrf_token() : (class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : ''), ENT_QUOTES); ?>">
    <div class="card-body">
      <div class="mb-3">
        <label for="sl-file" class="form-label"><?php echo __('CSV file') ?></label>
        <input type="file" id="sl-file" name="file" accept=".csv,text/csv" class="form-control" aria-describedby="sl-file-help" required>
        <div id="sl-file-help" class="form-text"><?php echo __('UTF-8, up to %1% rows.', ['%1%' => \AhgStorageManage\Services\StorageLocationCsvService::WEB_LIMIT]) ?></div>
      </div>
      <div class="form-check mb-3">
        <input type="checkbox" id="sl-check" name="check_only" value="1" class="form-check-input" <?php echo !$report || count($report['errors']) || $report['saved'] ? 'checked' : '' ?>>
        <label for="sl-check" class="form-check-label"><?php echo __('Only check the file, save nothing') ?></label>
      </div>
      <button type="submit" class="btn btn-primary"><?php echo __('Continue') ?></button>
      <a href="<?php echo url_for('storageLocation/browse') ?>" class="btn btn-outline-secondary"><?php echo __('Cancel') ?></a>
    </div>
  </form>

  <h2 class="h5"><?php echo __('Columns') ?></h2>
  <p><a href="<?php echo url_for('storageLocation/importSample') ?>"><?php echo __('Download a sample CSV file') ?></a></p>
  <div class="table-responsive">
    <table class="table table-bordered">
      <thead><tr><th scope="col"><?php echo __('Column') ?></th><th scope="col"><?php echo __('What to enter') ?></th></tr></thead>
      <tbody>
        <tr><td><code>name</code></td><td><?php echo __('Required. The name of the location.') ?></td></tr>
        <tr><td><code>locationType</code></td><td><?php echo __('Required. One of: %1%.', ['%1%' => implode(', ', array_map('__', $sf_data->getRaw('types')))]) ?></td></tr>
        <tr><td><code>legacyId</code></td><td><?php echo __('Your own number for the row, used once in the file.') ?></td></tr>
        <tr><td><code>parentId</code></td><td><?php echo __('The legacyId of the location this one is in. Leave empty for a building or other top level location.') ?></td></tr>
        <tr><td><code>parentName</code></td><td><?php echo __('Instead of parentId: the name of the location this one is in, from this file or already in the system.') ?></td></tr>
        <tr><td><code>capacityValue</code>, <code>capacityUnit</code></td><td><?php echo __('How much it holds, for example 40 and boxes. Units: %1%.', ['%1%' => implode(', ', array_map('__', $units))]) ?></td></tr>
        <tr><td><code>description</code>, <code>notes</code></td><td><?php echo __('Free text.') ?></td></tr>
      </tbody>
    </table>
  </div>
</div>

<?php end_slot(); ?>
