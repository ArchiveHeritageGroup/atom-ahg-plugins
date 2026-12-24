<?php
use AhgRicLens\Lens\LensVocabulary;

$lens = $sf_data->getRaw('lens');
$execution = $sf_data->getRaw('execution');
$view = $sf_data->getRaw('lensView');
$error = $sf_data->getRaw('error');
$canRun = $sf_data->getRaw('canRun');
$resultIri = $sf_data->getRaw('resultIri');
$h = static fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$csrf = class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::renderHiddenField() : '';
$page = static fn (array $n) => null !== $n['page'] ? url_for(['module' => $n['page']['module'], 'slug' => $n['page']['slug']]) : null;
$type = static fn (string $class) => __(LensVocabulary::ENTITY_TYPES[$class] ?? $class);
$limit = ['nodes' => __('the number of entities'), 'edges' => __('the number of relations'), 'seconds' => __('the time allowed')];
?>
<link rel="stylesheet" href="/plugins/ahgRicLensPlugin/web/css/ric-lens.css">
<div class="container-fluid py-4 ric-lens">
  <p><a href="<?php echo url_for('@ric_lens_show?lens='.$lens->uuid) ?>"><?php echo $h($lens->title) ?></a></p>
  <h1 class="h3"><?php echo __('Result of the lens %1%', ['%1%' => $h($lens->title)]) ?></h1>

  <?php if (null !== $error): ?>
    <div class="alert alert-warning" role="alert"><?php echo $h($error) ?></div>
    <?php if ($canRun): ?>
      <form method="post" action="<?php echo url_for('@ric_lens_run?lens='.$lens->uuid) ?>"><?php echo $csrf ?><button type="submit" class="btn btn-primary"><?php echo __('Run the lens again') ?></button></form>
    <?php endif ?>
  <?php else: ?>
    <?php $nodes = $view->nodes; $edges = $view->edges; ?>
    <?php if ($view->partial()): ?>
      <div class="alert alert-warning" role="status"><?php echo __('This result is partial: it stopped at %1%. Take fewer steps, follow fewer relations, or start from something narrower.', ['%1%' => $limit[$view->manifest['stoppedBy']] ?? $h($view->manifest['stoppedBy'])]) ?></div>
    <?php else: ?>
      <div class="alert alert-success" role="status"><?php echo __('Complete within what you may read. This does not mean the archive holds nothing more.') ?></div>
    <?php endif ?>
    <p><?php echo __('%1% entities (%2% selected, %3% kept as context) and %4% relations. Run %5%, revision %6%.', [
        '%1%' => count($nodes), '%2%' => count($view->manifest['selected']), '%3%' => count($view->manifest['contextOnly']), '%4%' => count($edges),
        '%5%' => $h($execution->started_at), '%6%' => (int) $execution->revision]) ?></p>

    <nav aria-label="<?php echo __('Representations of this result') ?>" class="mb-3">
      <a href="#ric-lens-graph" class="btn btn-sm btn-outline-secondary"><?php echo __('Graph') ?></a>
      <a href="#ric-lens-entities" class="btn btn-sm btn-outline-secondary"><?php echo __('Table of entities') ?></a>
      <a href="#ric-lens-relations" class="btn btn-sm btn-outline-secondary"><?php echo __('Table of relations') ?></a>
      <a href="#ric-lens-about" class="btn btn-sm btn-outline-secondary"><?php echo __('About this result') ?></a>
    </nav>

    <section id="ric-lens-graph" aria-labelledby="ric-lens-graph-h" class="mb-4">
      <h2 class="h5" id="ric-lens-graph-h"><?php echo __('Graph') ?></h2>
      <p class="small"><?php echo __('Starting points in the middle, each further step on a ring further out. Filled shapes are selected; pale shapes with a dashed edge are context. Squares are units of description, circles agents, diamonds places, hexagons activities. Each shape is a link to its page.') ?>
        <?php if (count($nodes) > \AhgRicLens\Lens\LensView::DRAWN): ?><?php echo __('The picture draws the %1% entities nearest the start; the tables list all of them.', ['%1%' => \AhgRicLens\Lens\LensView::DRAWN]) ?><?php endif ?></p>
      <div class="ric-lens-graph-wrap"><?php echo $view->svg($page) ?></div>
    </section>

    <section id="ric-lens-entities" aria-labelledby="ric-lens-entities-h" class="mb-4">
      <h2 class="h5" id="ric-lens-entities-h"><?php echo __('Table of entities') ?></h2>
      <div class="table-responsive"><table class="table table-sm table-striped">
        <caption><?php echo __('Every entity in the result, nearest the start first') ?></caption>
        <thead><tr><th scope="col"><?php echo __('Entity') ?></th><th scope="col"><?php echo __('Type') ?></th><th scope="col"><?php echo __('Steps from the start') ?></th><th scope="col"><?php echo __('In the result as') ?></th></tr></thead>
        <tbody>
        <?php foreach ($nodes as $n): ?>
          <tr>
            <th scope="row"><?php $href = $page($n); echo null !== $href ? '<a href="'.$h($href).'">'.$h($n['label']).'</a>' : $h($n['label']) ?></th>
            <td><?php echo $h($type($n['class'])) ?> <span class="text-muted small">(rico:<?php echo $h($n['class']) ?>)</span></td>
            <td><?php echo (int) $n['depth'] ?></td>
            <td><?php echo $n['selected'] ? __('selected') : __('context') ?></td>
          </tr>
        <?php endforeach ?>
        </tbody>
      </table></div>
    </section>

    <section id="ric-lens-relations" aria-labelledby="ric-lens-relations-h" class="mb-4">
      <h2 class="h5" id="ric-lens-relations-h"><?php echo __('Table of relations') ?></h2>
      <?php if ([] === $edges): ?>
        <p><?php echo __('No relations.') ?></p>
      <?php else: ?>
        <div class="table-responsive"><table class="table table-sm table-striped">
          <caption><?php echo __('Each relation reads from its subject to its object') ?></caption>
          <thead><tr><th scope="col"><?php echo __('Subject') ?></th><th scope="col"><?php echo __('Relation') ?></th><th scope="col"><?php echo __('Object') ?></th><th scope="col"><?php echo __('Assertion') ?></th><th scope="col"><?php echo __('Rests on') ?></th></tr></thead>
          <tbody>
          <?php foreach ($edges as $e): ?>
            <tr>
              <td><?php echo $h($nodes[$e['subject']]['label']) ?></td>
              <td><?php echo $h(__($e['phrase'])) ?> <span class="text-muted small">(rico:<?php echo $h(LensVocabulary::local($e['predicate'])) ?>)</span></td>
              <td><?php echo $h($nodes[$e['object']]['label']) ?></td>
              <td><?php echo $h(__($e['kind'])) ?>, <?php echo $h(__($e['status'])) ?><?php echo $e['certainty'] ? ', '.$h(__('certainty: %1%', ['%1%' => $e['certainty']])) : '' ?></td>
              <td class="small"><?php echo $h(preg_replace('#^.*/(relation|object_term_relation|event|informationobject)/#', '$1 ', $e['id'])) ?></td>
            </tr>
          <?php endforeach ?>
          </tbody>
        </table></div>
      <?php endif ?>
    </section>

    <section id="ric-lens-about" aria-labelledby="ric-lens-about-h">
      <h2 class="h5" id="ric-lens-about-h"><?php echo __('About this result') ?></h2>
      <dl class="row small">
        <dt class="col-sm-3"><?php echo __('Identifier') ?></dt><dd class="col-sm-9"><code><?php echo $h($resultIri) ?></code></dd>
        <dt class="col-sm-3"><?php echo __('Checksum (SHA-256)') ?></dt><dd class="col-sm-9"><code><?php echo $h($view->checksum) ?></code></dd>
        <dt class="col-sm-3"><?php echo __('Ran as') ?></dt><dd class="col-sm-9"><?php echo 'public' === $execution->scope ? __('a visitor (the public)') : __('the person who ran it') ?></dd>
        <dt class="col-sm-3"><?php echo __('What can be repeated') ?></dt><dd class="col-sm-9"><?php echo __('Manifest only. The checksum shows the kept manifest is intact; it does not show what the catalogue held when the lens ran.') ?></dd>
      </dl>
      <a class="btn btn-sm btn-outline-secondary" href="<?php echo url_for('@ric_lens_manifest?run='.$execution->uuid) ?>"><?php echo __('Download the manifest (JSON)') ?></a>
    </section>
  <?php endif ?>

  <?php include_partial('ricLens/help', ['topics' => ['result', 'again']]) ?>
</div>
