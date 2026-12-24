<?php
use AhgRicLens\Lens\LensVocabulary;

$form = $sf_data->getRaw('form');
$lens = $sf_data->getRaw('lens');
$preset = $sf_data->getRaw('preset');
$error = $sf_data->getRaw('error');
$pasted = isset($pasted) ? $sf_data->getRaw('pasted') : '';
$h = static fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$checked = static fn (bool $on) => $on ? ' checked' : '';
$n = sfConfig::get('csp_nonce', '');
$nonce = $n ? ' '.preg_replace('/^nonce=/', 'nonce="', $n).'"' : '';
$csrf = class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::renderHiddenField() : '';
$directions = ['out' => __('As each relation reads (from subject to object)'), 'in' => __('The other way (from object to subject)'), 'both' => __('Either way')];
$kinds = ['documented' => __('Documented: a person described it or an import brought it'), 'inferred' => __('Inferred: only a model asserted it'), 'unknown' => __('Unknown')];
$statuses = ['accepted' => __('Accepted'), 'disputed' => __('Disputed'), 'unreviewed' => __('Not reviewed'), 'rejected' => __('Rejected')];
?>
<link rel="stylesheet" href="/plugins/ahgRicLensPlugin/web/css/ric-lens.css">
<div class="container-fluid py-4 ric-lens">
  <h1 class="h3"><?php echo null === $lens ? __('Make a lens') : __('Revise the lens %1%', ['%1%' => $h($lens->title)]) ?></h1>
  <?php if (null !== $preset): ?>
    <p><?php echo __('Started from: %1%. Everything below can be changed.', ['%1%' => __(LensVocabulary::PRESETS[$preset]['label'])]) ?></p>
  <?php endif ?>

  <?php include_partial('ricLens/help', ['topics' => ['relations', 'access']]) ?>

  <?php if (null !== $error): ?>
    <div class="alert alert-danger" role="alert" id="ric-lens-error"><?php echo $h($error) ?></div>
  <?php endif ?>

  <form method="post" action="<?php echo url_for('@ric_lens_save') ?>" class="ric-lens-form"<?php echo null !== $error ? ' aria-describedby="ric-lens-error"' : '' ?>>
    <?php echo $csrf ?>
    <?php if (null !== $lens): ?>
      <input type="hidden" name="lens" value="<?php echo $h($lens->uuid) ?>">
      <input type="hidden" name="base_revision" value="<?php echo (int) $sf_data->getRaw('baseRevision') ?>">
    <?php endif ?>

    <div class="mb-3">
      <label for="ric-lens-title" class="form-label"><?php echo __('Title') ?> <span class="text-danger">*</span></label>
      <input type="text" id="ric-lens-title" name="title" class="form-control" maxlength="500" required value="<?php echo $h($form['title']) ?>">
    </div>
    <div class="mb-3">
      <label for="ric-lens-purpose" class="form-label"><?php echo __('Purpose or research question') ?></label>
      <textarea id="ric-lens-purpose" name="purpose" class="form-control" rows="2" maxlength="5000"><?php echo $h($form['purpose']) ?></textarea>
    </div>

    <fieldset class="mb-3">
      <legend class="h5"><?php echo __('1. Where it starts') ?></legend>
      <label for="ric-lens-seeds" class="form-label"><?php echo __('Starting points, one per line: the address of a description, authority record, repository or place on this catalogue, or its slug') ?> <span class="text-danger">*</span></label>
      <textarea id="ric-lens-seeds" name="seeds" class="form-control font-monospace" rows="4" required aria-describedby="ric-lens-seeds-help"><?php echo $h($form['seeds']) ?></textarea>
      <div id="ric-lens-seeds-help" class="form-text"><?php echo __('At most 100. Each must be something you may read.') ?></div>
      <div class="ric-lens-find mt-2" data-find-url="<?php echo url_for('@ric_lens_find') ?>" hidden>
        <label for="ric-lens-find-q" class="form-label"><?php echo __('Find a starting point by name') ?></label>
        <div class="input-group">
          <input type="search" id="ric-lens-find-q" class="form-control" autocomplete="off">
          <button type="button" class="btn btn-outline-secondary" id="ric-lens-find-go"><?php echo __('Find') ?></button>
        </div>
        <div id="ric-lens-find-status" class="form-text" role="status" aria-live="polite"></div>
        <ul id="ric-lens-find-results" class="list-unstyled mt-2"></ul>
      </div>
    </fieldset>

    <fieldset class="mb-3">
      <legend class="h5"><?php echo __('2. Which relations it follows') ?></legend>
      <div class="row">
        <?php foreach (LensVocabulary::PREDICATES as $local => [$phrase]): ?>
          <div class="col-md-6 col-xl-4 form-check">
            <input class="form-check-input" type="checkbox" name="predicates[]" id="ric-lens-p-<?php echo $h($local) ?>" value="<?php echo $h($local) ?>"<?php echo $checked(in_array($local, $form['predicates'], true)) ?>>
            <label class="form-check-label" for="ric-lens-p-<?php echo $h($local) ?>"><?php echo __($phrase) ?> <span class="text-muted small">(rico:<?php echo $h($local) ?>)</span></label>
          </div>
        <?php endforeach ?>
      </div>
      <fieldset class="mt-3">
        <legend class="h6"><?php echo __('Which way') ?></legend>
        <?php foreach ($directions as $value => $label): ?>
          <div class="form-check">
            <input class="form-check-input" type="radio" name="direction" id="ric-lens-d-<?php echo $value ?>" value="<?php echo $value ?>"<?php echo $checked($form['direction'] === $value) ?>>
            <label class="form-check-label" for="ric-lens-d-<?php echo $value ?>"><?php echo $label ?></label>
          </div>
        <?php endforeach ?>
      </fieldset>
      <label for="ric-lens-depth" class="form-label mt-3"><?php echo __('How many steps from the start') ?></label>
      <select id="ric-lens-depth" name="depth" class="form-select w-auto">
        <?php for ($d = 0; $d <= 3; ++$d): ?>
          <option value="<?php echo $d ?>"<?php echo $form['depth'] === $d ? ' selected' : '' ?>><?php echo 0 === $d ? __('0 (the starting points only)') : $d ?></option>
        <?php endfor ?>
      </select>
    </fieldset>

    <fieldset class="mb-3">
      <legend class="h5"><?php echo __('3. Which relations count') ?></legend>
      <fieldset><legend class="h6"><?php echo __('Assertion kinds') ?></legend>
        <?php foreach ($kinds as $value => $label): ?>
          <div class="form-check"><input class="form-check-input" type="checkbox" name="assertionKinds[]" id="ric-lens-k-<?php echo $value ?>" value="<?php echo $value ?>"<?php echo $checked(in_array($value, $form['assertionKinds'], true)) ?>>
          <label class="form-check-label" for="ric-lens-k-<?php echo $value ?>"><?php echo $label ?></label></div>
        <?php endforeach ?>
      </fieldset>
      <fieldset class="mt-2"><legend class="h6"><?php echo __('Review statuses') ?></legend>
        <?php foreach ($statuses as $value => $label): ?>
          <div class="form-check"><input class="form-check-input" type="checkbox" name="reviewStatuses[]" id="ric-lens-s-<?php echo $value ?>" value="<?php echo $value ?>"<?php echo $checked(in_array($value, $form['reviewStatuses'], true)) ?>>
          <label class="form-check-label" for="ric-lens-s-<?php echo $value ?>"><?php echo $label ?></label></div>
        <?php endforeach ?>
      </fieldset>
    </fieldset>

    <fieldset class="mb-3">
      <legend class="h5"><?php echo __('4. What it selects') ?></legend>
      <p class="form-text"><?php echo __('Tick nothing to keep everything it reaches. What lies on the way to a selected entity is kept as context, and marked so.') ?></p>
      <div class="row">
        <?php foreach (LensVocabulary::ENTITY_TYPES as $local => $label): ?>
          <div class="col-md-4 col-xl-3 form-check">
            <input class="form-check-input" type="checkbox" name="entityTypes[]" id="ric-lens-t-<?php echo $h($local) ?>" value="<?php echo $h($local) ?>"<?php echo $checked(in_array($local, $form['entityTypes'], true)) ?>>
            <label class="form-check-label" for="ric-lens-t-<?php echo $h($local) ?>"><?php echo __($label) ?></label>
          </div>
        <?php endforeach ?>
      </div>
    </fieldset>

    <fieldset class="mb-3">
      <legend class="h5"><?php echo __('Limits (optional)') ?></legend>
      <p class="form-text"><?php echo __('At most 1,000 entities, 5,000 relations and 30 seconds; a visitor who is not signed in always gets at most 300, 1,000 and 10.') ?></p>
      <div class="row g-2">
        <?php foreach (['nodes' => __('Entities'), 'edges' => __('Relations'), 'seconds' => __('Seconds')] as $key => $label): ?>
          <div class="col-auto">
            <label for="ric-lens-l-<?php echo $key ?>" class="form-label"><?php echo $label ?></label>
            <input type="number" min="1" max="<?php echo LensVocabulary::CEILING[$key] ?>" id="ric-lens-l-<?php echo $key ?>" name="limit_<?php echo $key ?>" class="form-control" value="<?php echo isset($form['limits'][$key]) ? (int) $form['limits'][$key] : '' ?>">
          </div>
        <?php endforeach ?>
      </div>
    </fieldset>

    <?php if (null === $lens): ?>
      <details class="mb-3">
        <summary><?php echo __('Or paste a lens definition (JSON), for example one exported from RelaRiC') ?></summary>
        <label for="ric-lens-json" class="form-label mt-2"><?php echo __('Lens definition, schemaVersion 1. When filled in, it is used instead of the form above.') ?></label>
        <textarea id="ric-lens-json" name="definition_json" class="form-control font-monospace" rows="8"><?php echo $h($pasted) ?></textarea>
      </details>
    <?php endif ?>

    <button type="submit" name="and_run" value="1" class="btn btn-primary"><?php echo __('Save and run') ?></button>
    <button type="submit" class="btn btn-outline-primary"><?php echo __('Save') ?></button>
    <a href="<?php echo null === $lens ? url_for('@ric_lens_index') : url_for('@ric_lens_show?lens='.$lens->uuid) ?>" class="btn btn-link"><?php echo __('Cancel') ?></a>
  </form>
</div>
<script src="/plugins/ahgRicLensPlugin/web/js/ric-lens-find.js"<?php echo $nonce ?>></script>
