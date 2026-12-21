<?php if (count($tree) > 0): ?>
  <ul class="list-group">
    <?php foreach ($tree as $location): ?>
      <?php if (!isset($location['id'])) { ?>
        <li class="list-group-item"><a href="<?php echo url_for('storageLocation/browse?parent_id=0') ?>"><?php echo __('%1% more', ['%1%' => $location['more']]) ?></a></li>
        <?php continue; ?>
      <?php } ?>
      <li class="list-group-item">
        <div class="d-flex justify-content-between align-items-center">
          <?php echo link_to($location['name'], 'storageLocation/view?id=' . $location['id']) ?>
          <span class="badge badge-secondary"><?php echo __($location['location_type']) ?></span>
        </div>
        
        <?php if (isset($location['children']) && count($location['children']) > 0): ?>
          <ul class="list-group mt-2">
            <?php include_partial('storageLocation/tree', array('tree' => $location['children'])) ?>
          </ul>
        <?php endif; ?>
        <?php if (!empty($location['more'])) { ?>
          <a class="small" href="<?php echo url_for('storageLocation/browse?parent_id=' . $location['id']) ?>"><?php echo __('%1% more', ['%1%' => $location['more']]) ?></a>
        <?php } ?>
      </li>
    <?php endforeach; ?>
  </ul>
<?php else: ?>
  <p><?php echo __('No storage locations available.') ?></p>
<?php endif; ?>
