<?php decorate_with('layout_1col') ?>
<?php
  // Raw values: this screen escapes every value it prints (esc_specialchars), and the
  // field lists need real arrays for the type checks below.
  foreach (['form', 'links', 'errors', 'input', 'records', 'editing', 'resource', 'type', 'sources', 'fromLabel', 'fromSpec'] as $v) {
      $$v = $sf_data->getRaw($v);
  }
?>
<?php slot('title') ?>
  <h1><?php echo esc_specialchars(__($form['title'])) ?></h1>
  <p class="lead mb-0"><?php echo esc_specialchars($resource->title ?: $resource->slug) ?></p>
<?php end_slot() ?>

<?php
  // Display text for a stored value: the option label for lists, the linked loan or valuation.
  $show = function ($name, $value) use ($form, $links) {
      $spec = $form['fields'][$name] ?? null;
      if (null === $value || '' === $value) {
          return '';
      }
      if (!$spec) {
          return (string) $value; // a computed column, such as a review's total score
      }
      if ('select' === $spec[1]) {
          return __($spec[3][$value] ?? $value);
      }
      if (isset($links[$spec[1]])) {
          return $links[$spec[1]][$value] ?? '#'.$value;
      }
      if ('decimal' === $spec[1]) {
          return number_format((float) $value, 2);
      }

      return (string) $value;
  };
?>

<p>
  <a href="<?php echo url_for(['module' => 'spectrum', 'action' => 'workflow', 'slug' => $resource->slug, 'procedure_type' => $type]) ?>">
    <i class="fas fa-arrow-left me-1" aria-hidden="true"></i><?php echo __('%1% procedure', ['%1%' => __($form['title'])]) ?>
  </a>
</p>

<?php if ($records): ?>
  <table class="table table-sm align-middle">
    <caption class="visually-hidden"><?php echo __('%1% records for this description', ['%1%' => __($form['title'])]) ?></caption>
    <thead>
      <tr>
        <?php foreach ($form['list'] as $col): ?>
        <th scope="col"><?php echo __($form['fields'][$col][0] ?? ucfirst(str_replace('_', ' ', $col))) ?></th>
        <?php endforeach ?>
        <th scope="col"><span class="visually-hidden"><?php echo __('Actions') ?></span></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($records as $r): ?>
      <tr<?php echo ($editing && (int) $editing->id === (int) $r->id) ? ' class="table-active"' : '' ?>>
        <?php foreach ($form['list'] as $col): ?>
        <td><?php echo esc_specialchars($show($col, $r->{$col} ?? null)) ?></td>
        <?php endforeach ?>
        <td class="text-end text-nowrap">
          <?php $rl = $form['row_link'] ?? null; ?>
          <?php if ($rl && (string) ($r->{$rl['field']} ?? '') === $rl['value']): ?>
          <a class="btn btn-sm btn-outline-primary me-1" href="<?php echo url_for(['module' => 'spectrum', 'action' => 'procedureRecord', 'slug' => $resource->slug, 'type' => $rl['type'], $rl['param'] => $r->id]) ?>"><?php echo __($rl['label']) ?></a>
          <?php endif ?>
          <a class="btn btn-sm btn-outline-secondary" href="<?php echo url_for(['module' => 'spectrum', 'action' => 'procedureRecord', 'slug' => $resource->slug, 'type' => $type, 'id' => $r->id]) ?>">
            <?php echo __('Edit') ?>
          </a>
        </td>
      </tr>
      <?php endforeach ?>
    </tbody>
  </table>
<?php else: ?>
  <div class="alert alert-info"><?php echo __('Nothing has been recorded yet for this description.') ?></div>
<?php endif ?>

<?php if (!$editing && $sources): ?>
<div class="card mt-4">
  <div class="card-header"><h2 class="h6 mb-0"><?php echo esc_specialchars(__($fromSpec['title'])) ?></h2></div>
  <ul class="list-group list-group-flush">
    <?php foreach ($sources as $src): ?>
    <li class="list-group-item d-flex justify-content-between align-items-start gap-3">
      <div>
        <strong><?php echo esc_specialchars($src['label']) ?></strong>
        <small class="text-muted ms-2"><?php echo esc_specialchars($src['meta']) ?></small>
        <div class="small"><?php echo esc_specialchars(mb_strimwidth($src['summary'], 0, 200, '...')) ?></div>
      </div>
      <a class="btn btn-sm btn-outline-primary text-nowrap" href="<?php echo url_for(['module' => 'spectrum', 'action' => 'procedureRecord', 'slug' => $resource->slug, 'type' => $type, $fromSpec['param'] => $src['id']]) ?>"><?php echo esc_specialchars(__($fromSpec['button'])) ?><span class="visually-hidden"> - <?php echo esc_specialchars($src['label']) ?></span></a>
    </li>
    <?php endforeach ?>
  </ul>
</div>
<?php endif ?>

<h2 class="h5 mt-4">
  <?php echo $editing ? __('Edit record') : __('Add a record') ?>
</h2>

<?php if ($fromLabel): ?>
<div class="alert alert-info"><?php echo __('Filled in from %1%. Complete the required fields, check the rest, then save.', ['%1%' => esc_specialchars($fromLabel)]) ?></div>
<?php endif ?>

<form method="post" class="row g-3" action="<?php echo url_for(['module' => 'spectrum', 'action' => 'procedureRecord', 'slug' => $resource->slug, 'type' => $type] + ($editing ? ['id' => $editing->id] : [])) ?>">
  <input type="hidden" name="_ahg_csrf_token" value="<?php echo htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES) ?>">

  <?php foreach ($form['fields'] as $name => $spec): ?>
    <?php
      [$label, $kind] = $spec;
      $required = 'required' === ($spec[2] ?? '');
      $value = (string) ($input[$name] ?? '');
      $invalid = in_array($label, $errors, true);
      $id = 'f_'.$name;
      $col = 'textarea' === $kind ? 'col-md-6' : 'col-md-3';
    ?>
    <div class="<?php echo $col ?>">
      <label class="form-label" for="<?php echo $id ?>">
        <?php echo __($label) ?><?php if ($required): ?> <span class="text-danger" aria-hidden="true">*</span><?php endif ?>
      </label>
      <?php $attrs = 'class="'.('select' === $kind || isset($links[$kind]) ? 'form-select' : 'form-control').($invalid ? ' is-invalid' : '').'" id="'.$id.'" name="'.$name.'"'.($required ? ' required aria-required="true"' : '').($invalid ? ' aria-invalid="true"' : ''); ?>
      <?php if ('textarea' === $kind): ?>
        <textarea <?php echo $attrs ?> rows="3"><?php echo esc_specialchars($value) ?></textarea>
      <?php elseif ('select' === $kind || isset($links[$kind])): ?>
        <select <?php echo $attrs ?>>
          <?php if (!$required): ?><option value=""><?php echo __('- none -') ?></option><?php endif ?>
          <?php foreach (('select' === $kind ? $spec[3] : $links[$kind]) as $k => $opt): ?>
          <option value="<?php echo esc_specialchars((string) $k) ?>"<?php echo (string) $k === $value ? ' selected' : '' ?>><?php echo esc_specialchars('select' === $kind ? __($opt) : $opt) ?></option>
          <?php endforeach ?>
        </select>
      <?php else: ?>
        <input type="<?php echo 'date' === $kind ? 'date' : 'text' ?>" <?php echo $attrs ?><?php echo 'decimal' === $kind ? ' inputmode="decimal"' : '' ?> value="<?php echo esc_specialchars($value) ?>">
      <?php endif ?>
    </div>
  <?php endforeach ?>

  <div class="col-12">
    <button type="submit" class="btn btn-primary"><?php echo $editing ? __('Save changes') : __('Save') ?></button>
    <?php if ($editing): ?>
      <a class="btn btn-link" href="<?php echo url_for(['module' => 'spectrum', 'action' => 'procedureRecord', 'slug' => $resource->slug, 'type' => $type]) ?>"><?php echo __('Cancel') ?></a>
    <?php endif ?>
  </div>
</form>
