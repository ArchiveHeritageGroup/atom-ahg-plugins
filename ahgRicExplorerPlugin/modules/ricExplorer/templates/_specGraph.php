<?php
/* One graph as the OpenRiC convention draws it (https://openric.org/spec/graph-drawing.html),
   with its key and the same graph as a list. $graph: nodes and edges, the open record first;
   $chain: from top to bottom instead of around the record. Numbers reach a partial as text. */
use_helper('I18N');
$n = sfConfig::get('csp_nonce', '');
$nonce = $n ? ' '.preg_replace('/^nonce=/', 'nonce="', $n).'"' : '';
$safe = JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>
<?php /* In a style element, so that the box has its height before the graph is drawn into it. */ ?>
<style<?php echo $nonce ?>>#spec-graph { height: 540px; position: relative; }</style>
<div class="border rounded overflow-hidden" data-ahg-style="background:#1a1a2e;">
  <div id="spec-graph"></div>
  <div class="px-3 pt-2 pb-1 small text-white">
    <ul id="spec-graph-key" class="list-inline mb-0" aria-label="<?php echo __('Key') ?>"></ul>
  </div>
</div>
<details class="py-2">
  <summary><?php echo __('Show these relationships as a list') ?></summary>
  <ul id="spec-graph-list" class="mt-2 mb-0"></ul>
</details>
<script type="application/json" id="spec-graph-data"<?php echo $nonce ?>><?php echo json_encode($sf_data->getRaw('graph'), $safe) ?></script>
<?php foreach (['cytoscape.min.js', 'openric-viewer.umd.js', 'ric-spec-graph.js'] as $file) { ?>
<script src="/plugins/ahgRicExplorerPlugin/web/js/<?php echo $file ?>?v=<?php echo (int) @filemtime(sfConfig::get('sf_plugins_dir').'/ahgRicExplorerPlugin/web/js/'.$file) ?>"></script>
<?php } ?>
<script<?php echo $nonce ?>>
RicSpecGraph.page({ graph: 'spec-graph', data: 'spec-graph-data', key: 'spec-graph-key', list: 'spec-graph-list' },
  <?php include_partial('ricExplorer/kindNames') ?>, <?php echo $chain ? 'true' : 'false' ?>);
</script>
