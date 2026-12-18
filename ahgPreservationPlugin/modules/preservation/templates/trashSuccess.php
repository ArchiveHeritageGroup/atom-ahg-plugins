<?php decorate_with('layout_1col.php') ?>
<?php slot('title') ?>
<h1><i class="fas fa-trash-arrow-up text-primary me-2" aria-hidden="true"></i><?php echo __('Deleted files'); ?></h1>
<?php end_slot() ?>

<?php slot('content') ?>
<?php
$items = sfOutputEscaper::unescape($items ?? []);
?>
<p><a class="btn btn-sm btn-outline-secondary" href="<?php echo url_for(['module' => 'preservation', 'action' => 'packages']); ?>"><i class="fas fa-arrow-left me-1" aria-hidden="true"></i><?php echo __('Back to packages'); ?></a></p>

<?php if ($sf_user->hasFlash('notice')): ?>
  <div class="alert alert-success" role="status"><?php echo esc_entities($sf_user->getFlash('notice')); ?></div>
<?php endif ?>
<?php if ($sf_user->hasFlash('error')): ?>
  <div class="alert alert-danger" role="alert"><?php echo esc_entities($sf_user->getFlash('error')); ?></div>
<?php endif ?>

<?php if (!$enabled): ?>
  <div class="alert alert-warning" role="status">
    <?php echo __('The trash is off: deleting a digital object removes its files at once. Turn it on under Trash settings below.'); ?>
  </div>
<?php else: ?>
  <p><?php echo __('Deleted digital objects stay here for %1% days, then their files are removed for good. Restore puts the files and the digital object back on the record.', ['%1%' => (int) $retention]); ?></p>
<?php endif ?>

<details class="mb-3"<?php echo $enabled ? '' : ' open'; ?>>
  <summary><?php echo __('Trash settings'); ?></summary>
  <form method="post" action="<?php echo url_for(['module' => 'preservation', 'action' => 'trash']); ?>" class="row g-2 mt-1">
    <div class="col-md-7">
      <label class="form-label" for="trash_path"><?php echo __('Trash folder'); ?></label>
      <input class="form-control" type="text" id="trash_path" name="trash_path" value="<?php echo esc_entities((string) $trashPath); ?>" aria-describedby="trash_path_help">
      <div id="trash_path_help" class="form-text"><?php echo __('A folder outside the site folder, on the same disk as the uploads so moving a file is instant. Leave empty to turn the trash off.'); ?></div>
    </div>
    <div class="col-md-3">
      <label class="form-label" for="trash_retention_days"><?php echo __('Days to keep'); ?></label>
      <input class="form-control" type="number" min="0" max="3650" id="trash_retention_days" name="trash_retention_days" value="<?php echo (int) $retention; ?>" aria-describedby="trash_days_help">
      <div id="trash_days_help" class="form-text"><?php echo __('0 turns the trash off.'); ?></div>
    </div>
    <div class="col-md-2 d-flex align-items-start" data-ahg-style="padding-top: 2rem">
      <button type="submit" name="form_action" value="settings" class="btn btn-primary"><?php echo __('Save'); ?></button>
    </div>
  </form>
</details>

<?php if (empty($items)): ?>
  <p class="text-muted"><?php echo __('Nothing in the trash.'); ?></p>
<?php else: ?>
<div class="table-responsive">
<table class="table table-sm table-striped align-middle">
  <caption class="visually-hidden"><?php echo __('Deleted files'); ?></caption>
  <thead>
    <tr>
      <th scope="col"><?php echo __('File'); ?></th>
      <th scope="col"><?php echo __('Record'); ?></th>
      <th scope="col"><?php echo __('Deleted'); ?></th>
      <th scope="col"><?php echo __('By'); ?></th>
      <th scope="col"><?php echo __('Removed for good on'); ?></th>
      <th scope="col"><span class="visually-hidden"><?php echo __('Actions'); ?></span></th>
    </tr>
  </thead>
  <tbody>
  <?php foreach ($items as $t): ?>
    <tr>
      <td><?php echo esc_entities((string) $t->name); ?> <span class="text-muted small">(<?php echo count(json_decode((string) $t->files_json, true) ?: []); ?> <?php echo __('files'); ?>)</span></td>
      <td><?php if ($t->slug): ?><a href="<?php echo url_for('@slug?slug='.$t->slug); ?>"><?php echo esc_entities((string) ($t->record_title ?: $t->slug)); ?></a><?php else: ?><span class="text-muted"><?php echo __('record deleted'); ?></span><?php endif ?></td>
      <td><?php echo esc_entities(substr((string) $t->deleted_at, 0, 16)); ?></td>
      <td><?php echo esc_entities((string) ($t->username ?? '')); ?></td>
      <td><?php echo esc_entities(substr((string) $t->purge_after, 0, 10)); ?></td>
      <td class="text-nowrap">
        <form method="post" action="<?php echo url_for(['module' => 'preservation', 'action' => 'trash']); ?>" class="d-inline">
          <input type="hidden" name="trash_id" value="<?php echo (int) $t->id; ?>">
          <button type="submit" name="form_action" value="restore" class="btn btn-sm btn-outline-primary"><?php echo __('Restore'); ?></button>
          <button type="submit" name="form_action" value="purge" class="btn btn-sm btn-outline-danger" data-ahg-confirm="<?php echo __('Delete these files for good? This cannot be undone.'); ?>"><?php echo __('Delete now'); ?></button>
        </form>
      </td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
</div>
<?php endif ?>
<?php end_slot() ?>
