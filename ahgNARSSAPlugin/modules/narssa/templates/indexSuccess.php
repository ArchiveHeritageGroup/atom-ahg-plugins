<?php $h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); ?>
<?php include_partial('narssa/head', ['title' => __('NARSSA disposal')]); ?>
<p><a href="<?php echo url_for('@narssa_due'); ?>"><?php echo __('%1% record(s) due for disposal', ['%1%' => (int) $dueCount]); ?></a></p>
<div class="table-responsive"><table class="table table-bordered">
<thead><tr><th><?php echo __('Number'); ?></th><th><?php echo __('Title'); ?></th><th><?php echo __('Type'); ?></th><th><?php echo __('Status'); ?></th><th><?php echo __('Items'); ?></th><th><?php echo __('Approved'); ?></th><th><?php echo __('Disposed'); ?></th><th><?php echo __('Authority number'); ?></th></tr></thead><tbody>
<?php foreach ($sf_data->getRaw('manifests') as $m) { ?>
<tr><td><a href="<?php echo url_for('@narssa_manifest?id='.(int) $m->id); ?>"><?php echo $h($m->manifest_number); ?></a></td><td><?php echo $h($m->title); ?></td><td><?php echo $h($m->action_type); ?></td><td><?php echo $h($m->status); ?></td><td><?php echo (int) $m->items; ?></td><td><?php echo (int) $m->approved; ?></td><td><?php echo (int) $m->disposed; ?></td><td><?php echo $h($m->authority_number); ?></td></tr>
<?php } ?>
</tbody></table></div>
<h2><?php echo __('Settings'); ?></h2>
<form method="post" action="<?php echo url_for('@narssa_index'); ?>"><input type="hidden" name="_ahg_csrf_token" value="<?php echo $h($token); ?>">
<div class="mb-2"><label class="form-label" for="visibility"><?php echo __('Stubs are normally seen by'); ?></label>
<select class="form-select" id="visibility" name="visibility"><option value="staff"><?php echo __('Staff only'); ?></option><option value="public" <?php echo 'public' === $visibility ? 'selected' : ''; ?>><?php echo __('Public'); ?></option></select></div>
<div class="mb-2"><label class="form-label" for="shared_paths"><?php echo __('Shared storage paths'); ?></label>
<textarea class="form-control" id="shared_paths" name="shared_paths" rows="3" aria-describedby="shared_paths_help"><?php echo $h($sharedPaths); ?></textarea>
<div id="shared_paths_help" class="form-text"><?php echo __('One folder per line, for example the folder your uploads/r points to. Files under these folders are used by another system as well, so disposal refuses any record with files there and names the files. Leave empty if no storage is shared.'); ?></div></div>
<div class="mb-2"><label class="form-label" for="shared_mode"><?php echo __('Files on shared storage'); ?></label>
<select class="form-select" id="shared_mode" name="shared_mode" aria-describedby="shared_mode_help"><option value="refuse"><?php echo __('Refuse the item (default)'); ?></option><option value="handoff" <?php echo 'handoff' === $sharedMode ? 'selected' : ''; ?>><?php echo __('Hand off to the shared-storage owner to confirm'); ?></option></select>
<div id="shared_mode_help" class="form-text"><?php echo __('Hand-off: the owner checks each file and its checksum, then confirms or declines. Disposal reads every file again before deleting and refuses the item if anything changed.'); ?></div></div>
<div class="mb-2"><label class="form-label" for="shared_owner"><?php echo __('Shared-storage owner'); ?></label>
<select class="form-select" id="shared_owner" name="shared_owner" aria-describedby="shared_owner_help"><option value="0"></option>
<?php foreach ($sf_data->getRaw('users') as $u) { ?><option value="<?php echo (int) $u->id; ?>" <?php echo (int) $u->id === (int) $sharedOwner ? 'selected' : ''; ?>><?php echo $h($u->username.($u->email ? ' ('.$u->email.')' : '')); ?></option><?php } ?></select>
<div id="shared_owner_help" class="form-text"><?php echo __('The one user who may confirm or decline, on the page %1%. Being an administrator does not let anyone else confirm.', ['%1%' => '<a href="'.url_for('@narssa_handoff').'">'.$h(url_for('@narssa_handoff', true)).'</a>']); ?></div></div>
<?php if ($shared) { ?><div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="confirmed" name="confirmed" value="1" <?php echo $sharedAllowed ? 'checked' : ''; ?>><label class="form-check-label" for="confirmed"><?php echo __('Files are on storage outside this AtoM. No other system uses these files.'); ?></label></div><?php } ?>
<button class="btn atom-btn-outline-success"><?php echo __('Save'); ?></button></form>
