<?php
use AhgRicLens\Lens\LensVocabulary;

$lens = $sf_data->getRaw('lens');
$definition = $sf_data->getRaw('definition');
$seeds = $sf_data->getRaw('seeds');
$runs = $sf_data->getRaw('runs');
$revisions = $sf_data->getRaw('revisions');
$canEdit = $sf_data->getRaw('canEdit');
$mayPublish = $sf_data->getRaw('mayPublish');
$notice = $sf_data->getRaw('notice');
$h = static fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$csrf = class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::renderHiddenField() : '';
$scope = ['private' => __('Only you'), 'staff' => __('Everyone signed in'), 'public' => __('The public')];
$directions = ['out' => __('as each relation reads'), 'in' => __('the other way'), 'both' => __('either way')];
$status = ['running' => __('Running'), 'succeeded' => __('Complete within what may be read'), 'partial' => __('Partial'), 'failed' => __('Failed')];
?>
<link rel="stylesheet" href="/plugins/ahgRicLensPlugin/web/css/ric-lens.css">
<div class="container-fluid py-4 ric-lens">
  <p><a href="<?php echo url_for('@ric_lens_index') ?>"><?php echo __('Contextual lenses') ?></a></p>
  <h1 class="h3"><?php echo $h($lens->title) ?></h1>
  <?php if ('' !== $definition['purpose']): ?><p class="lead"><?php echo nl2br($h($definition['purpose'])) ?></p><?php endif ?>
  <?php if ($notice): ?><div class="alert alert-info" role="status"><?php echo $h($notice) ?></div><?php endif ?>

  <form method="post" action="<?php echo url_for('@ric_lens_run?lens='.$lens->uuid) ?>" class="mb-3">
    <?php echo $csrf ?>
    <button type="submit" class="btn btn-primary"><?php echo __('Run the lens') ?></button>
    <?php if ($canEdit): ?>
      <a class="btn btn-outline-primary" href="<?php echo url_for('@ric_lens_edit?lens='.$lens->uuid) ?>"><?php echo __('Revise') ?></a>
      <a class="btn btn-outline-secondary" href="<?php echo url_for('@ric_lens_definition?lens='.$lens->uuid) ?>"><?php echo __('Download the definition') ?></a>
    <?php endif ?>
  </form>

  <h2 class="h5"><?php echo __('Its rules (revision %1%)', ['%1%' => (int) $lens->current_revision]) ?></h2>
  <dl class="row">
    <dt class="col-sm-3"><?php echo __('Starts from') ?></dt>
    <dd class="col-sm-9">
      <?php if ([] === $seeds): ?>
        <?php echo __('Nothing you may read.') ?>
      <?php else: ?>
        <ul class="list-unstyled mb-0">
          <?php foreach ($seeds as $seed): ?>
            <li><?php echo null !== $seed['page'] ? '<a href="'.url_for(['module' => $seed['page']['module'], 'slug' => $seed['page']['slug']]).'">'.$h($seed['label']).'</a>' : $h($seed['label']) ?></li>
          <?php endforeach ?>
        </ul>
      <?php endif ?>
    </dd>
    <dt class="col-sm-3"><?php echo __('Follows') ?></dt>
    <dd class="col-sm-9"><?php echo $h(implode('; ', array_map(static fn ($p) => LensVocabulary::phrase($p), $definition['predicates']))) ?>, <?php echo $h($directions[$definition['direction']] ?? $definition['direction']) ?>, <?php echo __('%1% steps out', ['%1%' => (int) $definition['depth']]) ?></dd>
    <dt class="col-sm-3"><?php echo __('Selects') ?></dt>
    <dd class="col-sm-9"><?php echo [] === $definition['entityTypes'] ? __('Everything it reaches') : $h(implode(', ', array_map(static fn ($t) => LensVocabulary::ENTITY_TYPES[LensVocabulary::local($t)] ?? $t, $definition['entityTypes']))) ?></dd>
    <dt class="col-sm-3"><?php echo __('Counts') ?></dt>
    <dd class="col-sm-9"><?php echo $h(implode(', ', $definition['assertionKinds'])) ?>; <?php echo $h(implode(', ', $definition['reviewStatuses'])) ?></dd>
    <dt class="col-sm-3"><?php echo __('Shared with') ?></dt>
    <dd class="col-sm-9"><?php echo $h($scope[$lens->visibility] ?? $lens->visibility) ?></dd>
    <dt class="col-sm-3"><?php echo __('RiC term') ?></dt>
    <dd class="col-sm-9"><?php echo __('A lens has no RiC term: it is not a Record Set, and what it selects is not an archival relation.') ?></dd>
  </dl>

  <h2 class="h5"><?php echo __('Runs you may open') ?></h2>
  <?php if ([] === $runs): ?>
    <p><?php echo __('None yet.') ?></p>
  <?php else: ?>
    <table class="table table-sm">
      <caption class="visually-hidden"><?php echo __('Runs you may open') ?></caption>
      <thead><tr><th scope="col"><?php echo __('Run') ?></th><th scope="col"><?php echo __('Revision') ?></th><th scope="col"><?php echo __('Whose') ?></th><th scope="col"><?php echo __('Status') ?></th></tr></thead>
      <tbody>
      <?php foreach ($runs as $run): ?>
        <tr>
          <td><?php if (in_array($run->status, ['succeeded', 'partial'], true)): ?><a href="<?php echo url_for('@ric_lens_result?run='.$run->uuid) ?>"><?php echo $h($run->started_at) ?></a><?php else: ?><?php echo $h($run->started_at) ?><?php endif ?></td>
          <td><?php echo (int) $run->revision ?></td>
          <td><?php echo 'public' === $run->scope ? __('The public') : __('Yours') ?></td>
          <td><?php echo $h($status[$run->status] ?? $run->status) ?><?php echo $run->stopped_by ? ' ('.$h(__('limit: %1%', ['%1%' => $run->stopped_by])).')' : '' ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  <?php endif ?>

  <?php if ($canEdit): ?>
    <h2 class="h5"><?php echo __('Sharing') ?></h2>
    <p class="small"><?php echo __('Sharing gives the title and the rules, never a record. Everyone who runs it sees only what they may read.') ?></p>
    <form method="post" action="<?php echo url_for('@ric_lens_share?lens='.$lens->uuid) ?>" class="row g-2 align-items-end mb-3">
      <?php echo $csrf ?>
      <div class="col-auto">
        <label for="ric-lens-visibility" class="form-label"><?php echo __('Who may open it') ?></label>
        <select id="ric-lens-visibility" name="visibility" class="form-select">
          <?php foreach ($scope as $value => $label): ?>
            <?php if ('public' !== $value || $mayPublish || 'public' === $lens->visibility): ?>
              <option value="<?php echo $value ?>"<?php echo $lens->visibility === $value ? ' selected' : '' ?>><?php echo $label ?></option>
            <?php endif ?>
          <?php endforeach ?>
        </select>
      </div>
      <div class="col-auto"><button type="submit" class="btn btn-outline-primary"><?php echo __('Change') ?></button></div>
    </form>

    <h2 class="h5"><?php echo __('Revisions') ?></h2>
    <ul>
      <?php foreach ($revisions as $revision): ?>
        <li><a href="<?php echo url_for('@ric_lens_definition?lens='.$lens->uuid).'?revision='.(int) $revision->revision ?>"><?php echo __('Revision %1%', ['%1%' => (int) $revision->revision]) ?></a>, <?php echo $h($revision->created_at) ?></li>
      <?php endforeach ?>
    </ul>

    <form method="post" action="<?php echo url_for('@ric_lens_delete?lens='.$lens->uuid) ?>" class="mt-3">
      <?php echo $csrf ?>
      <button type="submit" class="btn btn-outline-danger"><?php echo __('Delete the lens, its revisions, runs and results') ?></button>
      <span class="small ms-2"><?php echo __('Nothing in the catalogue is touched.') ?></span>
    </form>
  <?php endif ?>

  <?php include_partial('ricLens/help', ['topics' => ['access', 'result']]) ?>
</div>
