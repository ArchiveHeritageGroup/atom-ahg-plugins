<?php $notifications = $sf_data->getRaw('notifications'); ?>
<h1><?php echo __('My discussion notifications') ?></h1>

<?php if (!$notifications): ?>
  <p><?php echo __('Nothing yet. You are notified when someone mentions you, or posts in a discussion you took part in.') ?></p>
<?php else: ?>
  <ul class="list-group">
    <?php foreach ($notifications as $n): ?>
      <li class="list-group-item d-flex justify-content-between align-items-start">
        <div>
          <?php if (!$n->read_at): ?><span class="badge bg-primary me-1"><?php echo __('New') ?></span><?php endif; ?>
          <?php echo htmlspecialchars((string) ($n->username ?? ''), ENT_QUOTES) ?>
          <?php echo 'mention' === $n->reason ? __('mentioned you on') : __('posted on') ?>
          <a href="<?php echo url_for('@ahg_discussion_thread?slug='.$n->slug) ?>"><?php echo htmlspecialchars((string) ($n->title ?: $n->slug), ENT_QUOTES) ?></a>
        </div>
        <small class="text-muted"><time datetime="<?php echo htmlspecialchars((string) $n->created_at, ENT_QUOTES) ?>"><?php echo htmlspecialchars((string) $n->created_at, ENT_QUOTES) ?></time></small>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>
