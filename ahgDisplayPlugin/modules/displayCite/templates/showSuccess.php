<?php
/*
 * Cite these results - the citation page (catalogue#321).
 */
$cite = $sf_data->getRaw('cite');
$facts = $sf_data->getRaw('facts');
$formats = $sf_data->getRaw('formats');
$records = $sf_data->getRaw('records');
$e = static fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$labels = ['chicago' => 'Chicago', 'apa' => 'APA', 'bibtex' => 'BibTeX', 'ris' => 'RIS'];
$n = sfConfig::get('csp_nonce', '');
$nonce = $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : '';
?>
<div class="container py-3">
  <h1><?php echo __('Cite these results'); ?></h1>
  <p class="lead"><?php echo $e($facts['title']); ?></p>

  <div class="table-responsive mb-4">
    <table class="table table-bordered table-sm">
      <thead><tr><th scope="col" class="w-25"><?php echo __('Recorded with the citation'); ?></th><th scope="col"><?php echo __('Value'); ?></th></tr></thead>
      <tbody>
        <tr><td><?php echo __('Cited on'); ?></td><td><?php echo $e($facts['date']); ?></td></tr>
        <tr><td><?php echo 'answer' === $cite->kind ? __('Records the answer rested on') : __('Results'); ?></td>
          <td><?php echo number_format((int) $cite->result_count); ?>
            <?php if ('browse' === $cite->kind && 'staff' === $cite->viewer_scope): ?><span class="text-muted">(<?php echo __('counted for a signed-in user'); ?>)</span><?php endif; ?></td></tr>
        <tr><td><?php echo __('Software'); ?></td><td><?php echo $e($cite->software_version); ?></td></tr>
        <tr><td><?php echo __('Search index generation'); ?></td><td><code><?php echo $cite->index_generation ? $e($cite->index_generation) : __('not recorded'); ?></code></td></tr>
        <?php if ('answer' === $cite->kind): ?>
        <tr><td><?php echo __('Model'); ?></td><td><?php echo $cite->ai_model ? $e($cite->ai_model) : __('not recorded'); ?></td></tr>
        <tr><td><?php echo __('Inference receipt'); ?></td><td>
          <?php if ($cite->ai_receipt): ?><code><?php echo $e($cite->ai_receipt); ?></code>
          <?php else: ?><?php echo __('No inference receipt was recorded for this answer.'); ?><?php endif; ?></td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ('browse' === $cite->kind): ?>
    <?php $changed = $currentVersion !== $cite->software_version || ($currentGeneration && $cite->index_generation && $currentGeneration !== $cite->index_generation); ?>
    <div class="alert <?php echo $changed ? 'alert-warning' : 'alert-info'; ?>">
      <?php if ($changed): ?><?php echo __('The catalogue software or its search index has changed since this was cited, so the results may differ.'); ?>
      <?php else: ?><?php echo __('The results open under your own access, so you may see fewer or more records than were cited.'); ?><?php endif; ?>
      <a href="<?php echo $e($sf_data->getRaw('browseUrl')); ?>" class="btn btn-sm btn-outline-success ms-2"><i class="fas fa-search me-1" aria-hidden="true"></i><?php echo __('Open these results'); ?></a>
    </div>
  <?php else: ?>
    <h2 class="h5"><?php echo __('Records cited'); ?></h2>
    <?php if (count($records)): ?>
      <ul>
        <?php foreach ($records as $r): ?>
          <li><?php if ($r->slug): ?><a href="<?php echo url_for('@slug?slug='.$r->slug); ?>"><?php echo $e($r->title ?: $r->identifier ?: $r->slug); ?></a><?php else: ?><?php echo $e($r->title ?: $r->identifier); ?><?php endif; ?>
            <?php if ($r->identifier): ?><span class="text-muted">(<?php echo $e($r->identifier); ?>)</span><?php endif; ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <?php if (count($records) < (int) $cite->result_count): ?>
      <p class="text-muted"><?php echo __('Some cited records are not available to you.'); ?></p>
    <?php endif; ?>
  <?php endif; ?>

  <h2 class="h5 mt-4"><?php echo __('Citation'); ?></h2>
  <?php foreach ($formats as $f => $text): ?>
    <div class="mb-3">
      <div class="d-flex align-items-center gap-2 mb-1">
        <strong><?php echo $labels[$f] ?? $e($f); ?></strong>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-cite-copy="cite-<?php echo $f; ?>"><?php echo __('Copy'); ?></button>
        <?php if (in_array($f, ['bibtex', 'ris'], true)): ?>
          <a class="btn btn-sm btn-outline-secondary" href="<?php echo url_for('@glam_cite_format?code='.$cite->code.'&format='.$f); ?>"><?php echo __('Download'); ?></a>
        <?php endif; ?>
      </div>
      <pre id="cite-<?php echo $f; ?>" class="border rounded p-2 bg-light small mb-0 text-wrap"><?php echo $e($text); ?></pre>
    </div>
  <?php endforeach; ?>
</div>
<script <?php echo $nonce; ?>>
document.addEventListener('click', function (e) {
  var b = e.target.closest('[data-cite-copy]');
  if (!b) return;
  var el = document.getElementById(b.getAttribute('data-cite-copy'));
  if (el && navigator.clipboard) navigator.clipboard.writeText(el.textContent).then(function () { b.textContent = <?php echo json_encode(__('Copied')); ?>; });
});
</script>
