<?php
/* Unified cross-domain knowledge graph (#150) - record ↔ creators / repository /
   subjects / related records / donor. */
$n = sfConfig::get('csp_nonce', '');
$nonce = $n ? ' ' . preg_replace('/^nonce=/', 'nonce="', $n) . '"' : '';
?>
<div class="container-fluid py-4 knowledge-graph">
  <div class="d-flex flex-wrap align-items-baseline mb-3 gap-2">
    <h1 class="h3 mb-0 flex-grow-1"><i class="fas fa-share-nodes me-2"></i><?php echo __('Knowledge graph') ?></h1>
    <a href="<?php echo url_for(['module' => 'ricDashboard', 'action' => 'index']) ?>" class="btn btn-outline-secondary btn-sm"><?php echo __('RiC dashboard') ?></a>
  </div>

  <?php if (empty($objectId)): ?>
    <p class="text-muted"><?php echo __('Pick a record to see its cross-domain graph - creators, repository, subjects and related records.') ?></p>
    <div class="card"><div class="card-body p-0">
      <?php if (empty($records)): ?>
        <div class="p-3 text-muted small"><?php echo __('No records found.') ?></div>
      <?php else: ?>
        <div class="table-responsive"><table class="table table-hover table-sm mb-0 align-middle">
          <thead class="table-light"><tr><th><?php echo __('Record') ?></th><th></th></tr></thead>
          <tbody>
          <?php foreach ($sf_data->getRaw('records') as $r): ?>
            <tr>
              <td><?php echo esc_entities($r->title) ?> <small class="text-muted">#<?php echo (int) $r->io_id ?></small></td>
              <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?php echo url_for(['module' => 'ricExplorer', 'action' => 'knowledgeGraph', 'id' => $r->io_id]) ?>"><i class="fas fa-share-nodes me-1"></i><?php echo __('Graph') ?></a></td>
            </tr>
          <?php endforeach ?>
          </tbody>
        </table></div>
      <?php endif ?>
    </div></div>
  <?php else: $s = $graph['summary'] ?? []; ?>
    <div class="d-flex flex-wrap align-items-baseline mb-2 gap-2">
      <strong class="flex-grow-1"><?php echo esc_entities($sf_data->getRaw('recordTitle')) ?></strong>
      <?php if (!empty($recordSlug)): ?><a href="/<?php echo esc_entities($sf_data->getRaw('recordSlug')) ?>" class="btn btn-outline-secondary btn-sm"><?php echo __('Open record') ?></a><?php endif ?>
      <a href="<?php echo url_for(['module' => 'ricExplorer', 'action' => 'knowledgeGraph']) ?>" class="btn btn-outline-secondary btn-sm"><?php echo __('All') ?></a>
    </div>
    <div class="mb-2 small text-muted">
      <span class="badge bg-secondary me-1"><?php echo (int) ($s['creators'] ?? 0) ?> <?php echo __('creators') ?></span>
      <span class="badge bg-info text-dark me-1"><?php echo (int) ($s['subjects'] ?? 0) ?> <?php echo __('subjects') ?></span>
      <span class="badge bg-success me-1"><?php echo (int) ($s['related'] ?? 0) ?> <?php echo __('related') ?></span>
      <?php if (!empty($s['strata'])): ?><span class="badge bg-warning text-dark me-1"><?php echo (int) $s['strata'] ?> <?php echo __('stratigraphic') ?></span><?php endif ?>
    </div>
    <?php include_partial('ricExplorer/specGraph', ['graph' => $sf_data->getRaw('graph'), 'chain' => false]) ?>
    <div class="form-text"><?php echo __('Drag an entity to move it. The larger one is the record you opened.') ?></div>
  <?php endif ?>
</div>
