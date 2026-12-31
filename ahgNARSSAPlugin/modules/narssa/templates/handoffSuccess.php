<?php $h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); $list = $sf_data->getRaw('rows'); ?>
<h1><?php echo __('Shared storage: files waiting for your confirmation'); ?></h1>
<p><?php echo __('You are named as the owner of the shared storage in the NARSSA disposal settings. Each item below has NARSSA approval for disposal, and some of its files lie on storage another system also uses. Check each file, then confirm that disposal may delete them, or decline to keep the record.'); ?></p>
<?php if ('handoff' !== $mode) { ?><div class="alert alert-warning" role="alert"><?php echo __('Hand-off is switched off in the NARSSA settings, so nothing can be confirmed now.'); ?></div><?php } ?>
<?php if (!$list) { ?><p><?php echo __('Nothing is waiting for you.'); ?></p><?php return; } ?>
<?php foreach ($list as $n => $r) { $i = $r['h']; ?>
<section class="mb-4" aria-labelledby="ho<?php echo (int) $i->id; ?>">
<h2 class="h4" id="ho<?php echo (int) $i->id; ?>"><?php echo $h($i->manifest_number.': '.$i->reference.' '.$i->title); ?></h2>
<p><?php echo __('Disposal authority'); ?>: <?php echo $h($i->authority_number); ?> | <?php echo __('Asked'); ?>: <?php echo $h($i->requested_at); ?></p>
<div class="table-responsive"><table class="table table-bordered table-sm"><caption><?php echo __('Files disposal would delete for this item'); ?></caption>
<thead><tr><th><?php echo __('Real path'); ?></th><th><?php echo __('SHA-256'); ?></th><th><?php echo __('Bytes'); ?></th><th><?php echo __('On shared storage'); ?></th></tr></thead><tbody>
<?php foreach ($r['files'] as $f) { ?><tr><td><?php echo $h($f['real']); ?></td><td><code><?php echo $h($f['sha256'] ?? __('file not found')); ?></code></td><td><?php echo null === $f['bytes'] ? '-' : (int) $f['bytes']; ?></td><td><?php echo $f['shared'] ? __('Yes') : __('No'); ?></td></tr><?php } ?>
</tbody></table></div>
<form method="post" action="<?php echo url_for('@narssa_handoff'); ?>" class="d-inline-block me-3 mb-2"><input type="hidden" name="_ahg_csrf_token" value="<?php echo $h($token); ?>"><input type="hidden" name="do" value="confirm"><input type="hidden" name="handoff" value="<?php echo (int) $i->id; ?>"><input type="hidden" name="digest" value="<?php echo $h($r['digest']); ?>">
<button class="btn atom-btn-outline-danger"><?php echo __('Confirm: these files may be deleted'); ?></button></form>
<form method="post" action="<?php echo url_for('@narssa_handoff'); ?>" class="mb-2"><input type="hidden" name="_ahg_csrf_token" value="<?php echo $h($token); ?>"><input type="hidden" name="do" value="decline"><input type="hidden" name="handoff" value="<?php echo (int) $i->id; ?>">
<label class="form-label" for="reason<?php echo (int) $i->id; ?>"><?php echo __('Reason for declining'); ?></label>
<input class="form-control form-control-sm mb-1" id="reason<?php echo (int) $i->id; ?>" name="reason" maxlength="1000" required>
<button class="btn btn-sm atom-btn-white"><?php echo __('Decline: keep the record'); ?></button></form>
</section>
<?php } ?>
