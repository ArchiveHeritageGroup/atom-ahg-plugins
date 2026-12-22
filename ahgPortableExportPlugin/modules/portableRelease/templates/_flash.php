<?php $flashFailures = sfOutputEscaper::unescape($flashFailures ?? []); ?>
<?php if (!empty($flashNotice)): ?><div class="alert alert-success" role="status"><?php echo $flashNotice ?></div><?php endif; ?>
<?php if (!empty($flashError)): ?>
  <div class="alert alert-danger" role="alert"><?php echo $flashError ?>
    <?php if ($flashFailures): ?><ul class="mb-0 mt-2"><?php foreach ($flashFailures as $f): ?><li><?php echo esc_entities($f) ?></li><?php endforeach; ?></ul><?php endif; ?>
  </div>
<?php endif; ?>
