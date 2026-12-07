<?php $h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); $list = $sf_data->getRaw('rows'); ?>
<?php include_partial('narssa/head', ['title' => __('Due for disposal')]); ?>
<?php if (!$list) { ?><p><?php echo __('No records are due. Records under a legal hold or on an open manifest are left out.'); ?></p><?php return; } ?>
<form method="post" action="<?php echo url_for('@narssa_due'); ?>"><input type="hidden" name="_ahg_csrf_token" value="<?php echo $h($token); ?>">
<div class="table-responsive"><table class="table table-bordered"><thead><tr><th></th><th><?php echo __('Reference'); ?></th><th><?php echo __('Title'); ?></th><th><?php echo __('Schedule'); ?></th><th><?php echo __('Action'); ?></th><th><?php echo __('Due'); ?></th></tr></thead><tbody>
<?php foreach ($list as $r) { ?><tr><td><input type="checkbox" name="ids[]" value="<?php echo (int) $r->id; ?>" aria-label="<?php echo $h(__('Select').' '.$r->title); ?>"></td><td><?php echo $h($r->identifier); ?></td><td><?php echo $h($r->title); ?></td><td><?php echo $h($r->code); ?></td><td><?php echo $h($r->disposal_action); ?></td><td><?php echo $h($r->due); ?></td></tr><?php } ?>
</tbody></table></div>
<div class="mb-2"><label class="form-label" for="title"><?php echo __('Manifest title'); ?></label><input class="form-control" id="title" name="title" maxlength="255"></div>
<div class="mb-2"><label class="form-label" for="type"><?php echo __('Type'); ?></label><select class="form-select" id="type" name="type"><option value="destroy"><?php echo __('Destroy'); ?></option><option value="transfer"><?php echo __('Transfer'); ?></option></select></div>
<div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="children" name="children" value="1"><label class="form-check-label" for="children"><?php echo __('Include everything below the selected records'); ?></label></div>
<button class="btn atom-btn-outline-success"><?php echo __('Create manifest'); ?></button></form>
