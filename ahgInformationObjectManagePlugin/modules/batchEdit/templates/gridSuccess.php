<?php decorate_with('layout_1col'); ?>
<?php
$labels = $sf_data->getRaw('labels');
$fieldLabels = $sf_data->getRaw('fieldLabels');
$slugs = $sf_data->getRaw('slugs');
$cols = $sf_data->getRaw('cols');
$cells = $sf_data->getRaw('cells');
$cellErrors = $sf_data->getRaw('cellErrors');
$gridRows = $sf_data->getRaw('gridRows');
$columns = \AhgInformationObjectManage\Services\BatchEditService::GRID_COLUMNS;
$visible = [];
foreach ($cols as $col) {
    foreach ($columns[$col] as $field) {
        $visible[] = $field;
    }
}
$n = sfConfig::get('csp_nonce', '');
$nonce = $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : '';
$edited = 0;
foreach ($cells as $fields) {
    $edited += count($fields);
}
?>

<?php slot('title'); ?>
  <h1><?php echo __('Grid edit %1% description(s)', ['%1%' => $total]); ?></h1>
<?php end_slot(); ?>

<?php slot('content'); ?>
  <style <?php echo $nonce; ?>>
    .bg-grid [role="gridcell"], .bg-grid [role="rowheader"] { min-width: 8rem; cursor: default; }
    .bg-grid [role="gridcell"]:focus, .bg-grid [role="rowheader"]:focus, .bg-grid [role="gridcell"]:focus-within { outline: 3px solid #10373E; outline-offset: -3px; }
    .bg-grid .bg-changed { background-color: #fff3cd; }
    .bg-grid [aria-invalid="true"] { box-shadow: inset 0 0 0 2px #b02a37; }
    .bg-grid [aria-readonly="true"] { color: #555; }
  </style>

  <?php foreach ($sf_data->getRaw('errors') as $error) { ?>
    <div class="alert alert-danger" role="alert"><?php echo esc_entities($error); ?></div>
  <?php } ?>
  <?php if ($cellErrors) { ?>
    <ul class="alert alert-danger list-unstyled">
      <?php foreach ($cellErrors as $id => $errs) { ?>
        <?php foreach ($errs as $field => $msg) { ?>
          <li><?php echo esc_entities(($sf_data->getRaw('rows')[$id]['title'] ?? '#'.$id).' - '.($fieldLabels[$field] ?? $field).': '.__($msg)); ?></li>
        <?php } ?>
      <?php } ?>
    </ul>
  <?php } ?>
  <?php if ($tooMany) { ?>
    <div class="alert alert-warning"><?php echo __('Only the first %1% clipboard descriptions are used in one batch.', ['%1%' => $maxRecords]); ?></div>
  <?php } ?>

  <?php if ($total) { ?>
  <form method="post" action="<?php echo url_for(['module' => 'batchEdit', 'action' => 'grid']); ?>" id="bg-form">
    <?php echo get_partial('batchEdit/carry', ['slugs' => $slugs, 'values' => []]); ?>

    <fieldset class="mb-3">
      <legend class="h6"><?php echo __('Columns'); ?></legend>
      <?php foreach (array_keys($columns) as $col) { ?>
        <div class="form-check form-check-inline">
          <input class="form-check-input" type="checkbox" name="cols[]" id="bg-col-<?php echo $col; ?>" value="<?php echo $col; ?>" <?php echo in_array($col, $cols, true) ? 'checked' : ''; ?>>
          <label class="form-check-label" for="bg-col-<?php echo $col; ?>"><?php echo esc_entities($fieldLabels[$col] ?? $col); ?></label>
        </div>
      <?php } ?>
      <button class="btn btn-sm atom-btn-outline-light" type="submit" name="page" value="<?php echo (int) $page; ?>"><?php echo __('Show columns'); ?></button>
    </fieldset>

    <?php // Edited cells not shown on this page (other pages, hidden columns) travel as hidden fields. ?>
    <?php foreach ($cells as $id => $fields) { ?>
      <?php foreach ($fields as $field => $value) { ?>
        <?php if (!isset($gridRows[$id]) || !in_array($field, $visible, true)) { ?>
          <input type="hidden" name="cells[<?php echo (int) $id; ?>][<?php echo esc_entities($field); ?>]" value="<?php echo esc_entities($value); ?>">
        <?php } ?>
      <?php } ?>
    <?php } ?>

    <p id="bg-help"><?php echo __('Move between cells with the arrow keys, Home and End. Press Enter or F2 to edit a cell, Enter to keep the edit, Escape to cancel it. Tab leaves the table. Access points: names separated by semicolons, exactly as in the taxonomy. Edits are kept when you change page; nothing is saved until you have seen the preview.'); ?></p>
    <p><?php echo __('%1% cell(s) edited so far.', ['%1%' => '<span id="bg-count">'.$edited.'</span>']); ?></p>
    <div id="bg-status" class="visually-hidden" role="status" aria-live="polite"></div>

    <div class="table-responsive">
    <table class="table table-bordered table-sm bg-grid" role="grid" id="bg-grid" aria-labelledby="bg-caption" aria-describedby="bg-help"
      aria-rowcount="<?php echo (int) $total + 1; ?>" aria-colcount="<?php echo count($visible) + 1; ?>"
      data-msg-required="<?php echo esc_entities(__('A title is required.')); ?>"
      data-msg-date="<?php echo esc_entities(__('Use YYYY, YYYY-MM or YYYY-MM-DD.')); ?>"
      data-msg-edited="<?php echo esc_entities(__('edited')); ?>"
      data-msg-editing="<?php echo esc_entities(__('Editing. Enter to keep, Escape to cancel.')); ?>"
      data-msg-readonly="<?php echo esc_entities(__('You may not edit this description.')); ?>"
      data-msg-unsaved="<?php echo esc_entities(__('Edited cells have not been saved.')); ?>">
      <caption id="bg-caption"><?php echo __('Descriptions %1% to %2% of %3%', ['%1%' => $rowOffset + 1, '%2%' => $rowOffset + count($gridRows), '%3%' => $total]); ?></caption>
      <thead>
        <tr role="row" aria-rowindex="1">
          <th role="columnheader" scope="col" aria-colindex="1"><?php echo __('Description'); ?></th>
          <?php foreach ($visible as $ci => $field) { ?>
            <th role="columnheader" scope="col" aria-colindex="<?php echo $ci + 2; ?>"><?php echo esc_entities($fieldLabels[$field] ?? $field); ?></th>
          <?php } ?>
        </tr>
      </thead>
      <tbody>
        <?php $ri = $rowOffset + 1; ?>
        <?php foreach ($gridRows as $id => $row) { ?>
          <?php ++$ri; ?>
          <tr role="row" aria-rowindex="<?php echo $ri; ?>">
            <th role="rowheader" scope="row" tabindex="-1" aria-colindex="1">
              <a href="<?php echo url_for(['module' => 'informationobject', 'slug' => $row['slug']]); ?>" tabindex="-1"><?php echo esc_entities($row['title'] ?: $row['slug']); ?></a>
              <?php if (!$row['editable']) { ?><span class="badge bg-secondary"><?php echo __('Read only'); ?></span><?php } ?>
            </th>
            <?php foreach ($visible as $ci => $field) { ?>
              <?php
              $original = (string) $row['values'][$field];
              $pending = isset($cells[$id][$field]);
              $value = $pending ? $cells[$id][$field] : $original;
              $err = $cellErrors[$id][$field] ?? null;
              $cid = 'bg-'.$id.'-'.$field;
              $display = $value;
              if ('levelId' === $field) {
                  $display = '' === $value ? '' : (string) ($labels['level'][(int) $value] ?? '#'.$value);
              }
              ?>
              <td role="gridcell" tabindex="-1" aria-colindex="<?php echo $ci + 2; ?>" data-field="<?php echo $field; ?>"
                class="<?php echo $pending ? 'bg-changed' : ''; ?>"
                <?php echo $row['editable'] ? '' : 'aria-readonly="true"'; ?>
                <?php echo $err ? 'aria-invalid="true" aria-describedby="'.$cid.'-err"' : ''; ?>>
                <span class="bg-value"><?php echo esc_entities($display); ?></span><?php if ($pending) { ?><span class="visually-hidden bg-mark"> (<?php echo __('edited'); ?>)</span><?php } ?>
                <?php if ($row['editable']) { ?>
                  <?php $nameAttr = $pending ? 'name="cells['.(int) $id.']['.$field.']"' : ''; ?>
                  <?php $aria = 'aria-label="'.esc_entities(($fieldLabels[$field] ?? $field).', '.($row['title'] ?: $row['slug'])).'"'; ?>
                  <?php if ('levelId' === $field) { ?>
                    <select class="form-select form-select-sm bg-input" hidden <?php echo $nameAttr.' '.$aria; ?> data-name="cells[<?php echo (int) $id; ?>][<?php echo $field; ?>]" data-original="<?php echo esc_entities($original); ?>">
                      <option value=""></option>
                      <?php foreach ($labels['level'] as $lid => $lname) { ?>
                        <option value="<?php echo (int) $lid; ?>" <?php echo (string) $lid === $value ? 'selected' : ''; ?>><?php echo esc_entities($lname); ?></option>
                      <?php } ?>
                    </select>
                  <?php } else { ?>
                    <input type="text" class="form-control form-control-sm bg-input" hidden <?php echo $nameAttr.' '.$aria; ?> data-name="cells[<?php echo (int) $id; ?>][<?php echo $field; ?>]" data-original="<?php echo esc_entities($original); ?>" value="<?php echo esc_entities($value); ?>"
                      <?php echo in_array($field, ['dateStart', 'dateEnd'], true) ? 'data-kind="date" placeholder="YYYY-MM-DD"' : ''; ?><?php echo 'title' === $field ? ' data-kind="required"' : ''; ?>>
                  <?php } ?>
                <?php } ?>
                <div class="small text-danger bg-error" id="<?php echo $cid; ?>-err"><?php echo $err ? esc_entities(__($err)) : ''; ?></div>
              </td>
            <?php } ?>
          </tr>
        <?php } ?>
      </tbody>
    </table>
    </div>

    <?php if ($pageCount > 1) { ?>
      <nav aria-label="<?php echo __('Grid pages'); ?>">
        <ul class="pagination flex-wrap">
          <?php for ($p = 1; $p <= $pageCount; ++$p) { ?>
            <li class="page-item<?php echo $p === $page ? ' active' : ''; ?>">
              <button class="page-link" type="submit" name="page" value="<?php echo $p; ?>" <?php echo $p === $page ? 'aria-current="page"' : ''; ?>><?php echo $p; ?></button>
            </li>
          <?php } ?>
        </ul>
      </nav>
    <?php } ?>

    <ul class="actions mb-3 nav gap-2">
      <li><a class="btn atom-btn-outline-light" href="<?php echo url_for(['module' => 'clipboard', 'action' => 'view']); ?>"><?php echo __('Cancel'); ?></a></li>
      <li><button class="btn atom-btn-outline-success" type="submit" name="step" value="preview" data-bg-submit="1"><?php echo __('Preview'); ?></button></li>
    </ul>
  </form>
  <script src="/plugins/ahgInformationObjectManagePlugin/web/js/batch-grid.js" <?php echo $nonce; ?>></script>
  <?php } ?>
<?php end_slot(); ?>
