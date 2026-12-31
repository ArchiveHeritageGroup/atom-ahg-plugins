<?php decorate_with('layout_1col'); ?>
<?php
$rows = $sf_data->getRaw('rows');
$conflicts = $sf_data->getRaw('conflicts');
$fieldLabels = $sf_data->getRaw('fieldLabels');
$kindLabel = ['batch' => __('batch edit'), 'grid' => __('grid edit')][$kind] ?? $kind;
?>

<?php slot('title'); ?>
  <h1><?php echo __('Roll back a %1%', ['%1%' => $kindLabel]); ?></h1>
<?php end_slot(); ?>

<?php slot('content'); ?>
  <p><?php echo __('Run by %1% on %2%.', ['%1%' => esc_entities($ranBy), '%2%' => esc_entities($ranAt)]); ?>
    <?php if ($alreadyRolledBack) { ?><?php echo __('%1% description(s) have already been rolled back.', ['%1%' => $alreadyRolledBack]); ?><?php } ?></p>

  <?php if (!$rows) { ?>
    <div class="alert alert-info"><?php echo __('Nothing left to roll back.'); ?></div>
  <?php } elseif ($conflicts) { ?>
    <div class="alert alert-danger" role="alert">
      <p class="mb-1"><strong><?php echo $refused ? __('Rollback refused.') : __('This save cannot be rolled back yet.'); ?></strong></p>
      <p class="mb-0"><?php echo __('A rollback restores every description or none. %1% description(s) below have changed since the save, or cannot be restored by you, so nothing has been rolled back. Correct or accept those descriptions by hand; the others stay as the save left them.', ['%1%' => count($conflicts)]); ?></p>
    </div>
    <table class="table table-bordered table-sm">
      <caption class="visually-hidden"><?php echo __('Descriptions that block the rollback'); ?></caption>
      <thead><tr><th scope="col"><?php echo __('Description'); ?></th><th scope="col"><?php echo __('Why it blocks the rollback'); ?></th></tr></thead>
      <tbody>
        <?php foreach ($conflicts as $row) { ?>
          <tr>
            <td><?php if ($row['slug']) { ?><a href="<?php echo url_for(['module' => 'informationobject', 'slug' => $row['slug']]); ?>"><?php echo esc_entities($row['title'] ?: $row['slug']); ?></a><?php } else { ?><?php echo esc_entities($row['title']); ?><?php } ?></td>
            <td><?php echo esc_entities(__($row['skip'])); ?></td>
          </tr>
        <?php } ?>
      </tbody>
    </table>
  <?php } else { ?>
    <p><?php echo __('These values will be put back. Nothing has been changed yet.'); ?></p>
    <table class="table table-bordered table-sm">
      <thead><tr><th scope="col"><?php echo __('Description'); ?></th><th scope="col"><?php echo __('Field'); ?></th><th scope="col"><?php echo __('Now'); ?></th><th scope="col"><?php echo __('After rollback'); ?></th></tr></thead>
      <tbody>
        <?php foreach ($rows as $row) { ?>
          <?php $n = max(1, count($row['changes'])); ?>
          <?php $link = '<a href="'.url_for(['module' => 'informationobject', 'slug' => $row['slug']]).'">'.esc_entities($row['title'] ?: $row['slug']).'</a>'; ?>
          <?php if (!$row['changes']) { ?>
            <tr class="text-muted"><td><?php echo $link; ?></td><td colspan="3"><?php echo __('No change'); ?></td></tr>
          <?php } ?>
          <?php foreach ($row['changes'] as $i => $c) { ?>
            <tr>
              <?php if (0 === $i) { ?><td rowspan="<?php echo $n; ?>"><?php echo $link; ?></td><?php } ?>
              <td><?php echo esc_entities($fieldLabels[$c['field']] ?? $c['field']); ?></td>
              <td><?php echo nl2br(esc_entities((string) $c['before'])); ?></td>
              <td><?php echo 'removeEvents' === $c['field'] ? __('Removed') : nl2br(esc_entities((string) $c['after'])); ?></td>
            </tr>
          <?php } ?>
        <?php } ?>
      </tbody>
    </table>
    <form method="post" action="<?php echo url_for(['module' => 'batchEdit', 'action' => 'rollback', 'batch' => $batchId]); ?>">
      <?php if (class_exists('\AtomFramework\Services\CsrfService')) { ?>
        <?php echo \AtomFramework\Services\CsrfService::renderHiddenField(); ?>
      <?php } ?>
      <input type="hidden" name="batch" value="<?php echo esc_entities($batchId); ?>">
      <ul class="actions mb-3 nav gap-2">
        <li><a class="btn atom-btn-outline-light" href="<?php echo url_for(['module' => 'batchEdit', 'action' => 'history']); ?>"><?php echo __('Cancel'); ?></a></li>
        <li><button class="btn atom-btn-outline-warning" type="submit"><?php echo __('Roll back %1% description(s)', ['%1%' => count($rows)]); ?></button></li>
      </ul>
    </form>
  <?php } ?>

  <p><a href="<?php echo url_for(['module' => 'batchEdit', 'action' => 'history']); ?>"><?php echo __('Batch history'); ?></a></p>
<?php end_slot(); ?>
