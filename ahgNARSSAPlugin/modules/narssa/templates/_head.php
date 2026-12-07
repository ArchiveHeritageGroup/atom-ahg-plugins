<?php $h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); ?>
<h1><?php echo $h($title); ?></h1>
<nav class="mb-3" aria-label="<?php echo __('Disposal'); ?>">
<?php foreach (['narssa_index' => 'Manifests', 'narssa_retention' => 'Assign retention', 'narssa_due' => 'Due for disposal', 'narssa_stubs' => 'Disposed records'] as $r => $l) { ?>
  <a class="btn btn-sm atom-btn-white" href="<?php echo url_for('@'.$r); ?>"><?php echo __($l); ?></a>
<?php } ?>
</nav>
