<?php decorate_with('layout_1col'); ?>
<?php $batches = $sf_data->getRaw('batches'); ?>

<?php slot('title'); ?>
  <h1><?php echo __('Batch history'); ?></h1>
<?php end_slot(); ?>

<?php slot('content'); ?>
  <p><?php echo $isAdmin ? __('Batch and grid saves by every user, newest first.') : __('Your batch and grid saves, newest first.'); ?>
    <?php echo __('Batches saved before rollback was added (4.0.0) did not record enough to be rolled back and are not listed.'); ?></p>

  <?php if (!$installed) { ?>
    <div class="alert alert-warning"><?php echo __('The batch log table is not installed on this site yet, so batches cannot be rolled back. An administrator must run the plugin database install.'); ?></div>
  <?php } elseif (!$batches) { ?>
    <div class="alert alert-info"><?php echo __('No batch or grid saves yet.'); ?></div>
  <?php } else { ?>
    <table class="table table-bordered table-sm">
      <thead><tr>
        <th scope="col"><?php echo __('Saved'); ?></th><th scope="col"><?php echo __('Kind'); ?></th>
        <?php if ($isAdmin) { ?><th scope="col"><?php echo __('User'); ?></th><?php } ?>
        <th scope="col"><?php echo __('Descriptions'); ?></th><th scope="col"><?php echo __('Rolled back'); ?></th><th scope="col"><span class="visually-hidden"><?php echo __('Actions'); ?></span></th>
      </tr></thead>
      <tbody>
        <?php foreach ($batches as $b) { ?>
          <tr>
            <td><?php echo esc_entities($b->created_at); ?></td>
            <td><?php echo 'grid' === $b->kind ? __('Grid edit') : __('Batch edit'); ?></td>
            <?php if ($isAdmin) { ?><td><?php echo esc_entities((string) $b->username); ?></td><?php } ?>
            <td><?php echo (int) $b->records; ?></td>
            <td><?php echo (int) $b->rolled_back ? ((int) $b->rolled_back === (int) $b->records ? __('Yes') : __('%1% of %2%', ['%1%' => (int) $b->rolled_back, '%2%' => (int) $b->records])) : __('No'); ?></td>
            <td><?php if ((int) $b->rolled_back < (int) $b->records) { ?><a href="<?php echo url_for(['module' => 'batchEdit', 'action' => 'rollback', 'batch' => $b->batch_id]); ?>"><?php echo __('Review rollback'); ?><span class="visually-hidden"> <?php echo esc_entities($b->created_at); ?></span></a><?php } ?></td>
          </tr>
        <?php } ?>
      </tbody>
    </table>
    <nav aria-label="<?php echo __('Batch history pages'); ?>">
      <ul class="pagination">
        <?php if ($page > 1) { ?><li class="page-item"><a class="page-link" href="<?php echo url_for(['module' => 'batchEdit', 'action' => 'history', 'page' => $page - 1]); ?>"><?php echo __('Newer'); ?></a></li><?php } ?>
        <?php if ($hasMore) { ?><li class="page-item"><a class="page-link" href="<?php echo url_for(['module' => 'batchEdit', 'action' => 'history', 'page' => $page + 1]); ?>"><?php echo __('Older'); ?></a></li><?php } ?>
      </ul>
    </nav>
  <?php } ?>
<?php end_slot(); ?>
