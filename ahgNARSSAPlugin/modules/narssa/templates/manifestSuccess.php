<?php $h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); $m = $sf_data->getRaw('m'); $list = $sf_data->getRaw('items'); $why = $sf_data->getRaw('blocked'); $refused = $sf_data->getRaw('refusals');
$url = url_for('@narssa_manifest?id='.(int) $m->id);
$open = fn ($do) => '<input type="hidden" name="_ahg_csrf_token" value="'.$h($token).'"><input type="hidden" name="do" value="'.$do.'">'; ?>
<?php include_partial('narssa/head', ['title' => $m->manifest_number.' - '.$m->title]); ?>
<p><?php echo __('Status'); ?>: <strong><?php echo $h($m->status); ?></strong> | <?php echo __('Type'); ?>: <?php echo $h($m->action_type); ?><?php if ($m->authority_number) { ?> | <?php echo __('Disposal authority'); ?>: <?php echo $h($m->authority_number.' ('.$m->authority_date.')'); ?><?php } ?></p>
<p><a class="btn btn-sm atom-btn-white" href="<?php echo url_for('@narssa_export?id='.(int) $m->id.'&format=csv'); ?>"><?php echo __('Download CSV'); ?></a> <a class="btn btn-sm atom-btn-white" href="<?php echo url_for('@narssa_export?id='.(int) $m->id.'&format=pdf'); ?>"><?php echo __('Download PDF'); ?></a><?php if (in_array($m->status, ['submitted', 'replied'], true)) { ?> <a class="btn btn-sm atom-btn-white" href="<?php echo url_for('@narssa_export?id='.(int) $m->id.'&format=files'); ?>"><?php echo __('Files disposal would delete (CSV)'); ?></a><?php } ?><?php if ((int) array_sum(array_map(fn ($i) => 'disposed' === $i->disposal_status ? 1 : 0, $list))) { ?> <a class="btn btn-sm atom-btn-white" href="<?php echo url_for('@narssa_export?id='.(int) $m->id.'&format=certificate'); ?>"><?php echo __('Disposal certificate (PDF)'); ?></a><?php } ?><?php if ($m->letter_path) { ?> <a class="btn btn-sm atom-btn-white" href="<?php echo url_for('@narssa_letter?id='.(int) $m->id); ?>"><?php echo __('NARSSA letter'); ?></a><?php } ?></p>
<form method="post" enctype="multipart/form-data" action="<?php echo $url; ?>">
<?php if ('submitted' === $m->status) { echo $open('reply'); } ?>
<div class="table-responsive"><table class="table table-bordered"><thead><tr><th><?php echo __('Reference'); ?></th><th><?php echo __('Title'); ?></th><th><?php echo __('Dates'); ?></th><th><?php echo __('Schedule'); ?></th><th><?php echo __('Files'); ?></th><th><?php echo __('NARSSA decision'); ?></th><th><?php echo __('Disposal'); ?></th></tr></thead><tbody>
<?php foreach ($list as $i) { ?><tr><td><?php echo $h($i->reference); ?></td><td><?php echo $h($i->title); ?></td><td><?php echo $h($i->dates); ?></td><td><?php echo $h($i->schedule_code); ?></td><td><?php echo (int) $i->file_count; ?></td><td>
<?php if ('submitted' === $m->status) { ?>
<select class="form-select form-select-sm" name="item[<?php echo (int) $i->id; ?>][decision]" aria-label="<?php echo $h(__('Decision for').' '.$i->title); ?>" required><option value=""></option><option value="approved"><?php echo __('Approved'); ?></option><option value="refused"><?php echo __('Refused'); ?></option><option value="retained"><?php echo __('Retain permanently'); ?></option></select>
<input class="form-control form-control-sm" name="item[<?php echo (int) $i->id; ?>][reason]" aria-label="<?php echo $h(__('Reason for').' '.$i->title); ?>" placeholder="<?php echo __('Reason if not approved'); ?>">
<?php } else { echo $h($i->decision.($i->decision_reason ? ': '.$i->decision_reason : '')); } ?></td><td><?php echo $h($i->disposal_status.($i->disposal_error ? ': '.$i->disposal_error : '')); ?>
<?php if ('draft' === $m->status) { ?><button class="btn btn-sm atom-btn-white" form="rm<?php echo (int) $i->id; ?>"><?php echo __('Remove'); ?></button><?php } ?></td></tr><?php } ?>
</tbody></table></div>
<?php if ('submitted' === $m->status) { ?>
<h2><?php echo __("Record NARSSA's reply"); ?></h2>
<div class="mb-2"><label class="form-label" for="authority_number"><?php echo __('Disposal authority number'); ?></label><input class="form-control" id="authority_number" name="authority_number" maxlength="100"></div>
<div class="mb-2"><label class="form-label" for="authority_date"><?php echo __('Date of authority'); ?></label><input class="form-control" type="date" id="authority_date" name="authority_date"></div>
<div class="mb-2"><label class="form-label" for="letter"><?php echo __('NARSSA letter (PDF)'); ?></label><input class="form-control" type="file" id="letter" name="letter" accept="application/pdf"></div>
<button class="btn atom-btn-outline-success"><?php echo __('Save reply'); ?></button>
<?php } ?></form>
<?php if ('draft' === $m->status) { foreach ($list as $i) { ?><form method="post" id="rm<?php echo (int) $i->id; ?>" action="<?php echo $url; ?>"><?php echo $open('remove'); ?><input type="hidden" name="item" value="<?php echo (int) $i->id; ?>"></form><?php } ?>
<form method="post" action="<?php echo $url; ?>" class="mb-2"><?php echo $open('submit'); ?><button class="btn atom-btn-outline-success"><?php echo __('Lock list and mark as submitted'); ?></button></form>
<?php } ?>
<?php if (in_array($m->status, ['draft', 'submitted'], true)) { ?><form method="post" action="<?php echo $url; ?>"><?php echo $open('cancel'); ?><button class="btn atom-btn-outline-danger"><?php echo __('Cancel manifest'); ?></button></form><?php } ?>
<?php if ('transfer' === $m->action_type && in_array($m->status, ['submitted', 'replied'], true)) { ?><form method="post" action="<?php echo $url; ?>" class="mb-2"><?php echo $open('package'); ?><button class="btn atom-btn-white"><?php echo __('Build transfer package'); ?></button></form><?php } ?>
<?php if ('replied' === $m->status) { ?>
<h2><?php echo __('Dispose of approved items'); ?></h2>
<?php if ($refused) { ?><div class="alert alert-warning" role="alert"><p><?php echo $handoffMode
    ? __('These items have files on shared storage. Disposal sends them to the shared-storage owner (%1%) to confirm on %2% and deletes nothing until then. Once confirmed, run disposal again: every file is checked again first. You can also withhold an item to keep the record.', ['%1%' => $h($sf_data->getRaw('ownerName') ?: '?'), '%2%' => '<a href="'.url_for('@narssa_handoff').'">'.$h(url_for('@narssa_handoff', true)).'</a>'])
    : __('These items have files on shared storage and will be refused. Hand the deletion list to the owner of that storage, or withhold the item to keep the record.'); ?></p>
<?php foreach ($list as $i) { if (isset($refused[$i->id])) { ?>
<form method="post" action="<?php echo $url; ?>" class="mb-2"><?php echo $open('withhold'); ?><input type="hidden" name="item" value="<?php echo (int) $i->id; ?>">
<p class="mb-1"><strong><?php echo $h($i->reference.' '.$i->title); ?></strong>: <?php echo $h(implode(', ', array_slice($refused[$i->id], 0, 10)).(count($refused[$i->id]) > 10 ? ' ...' : '')); ?></p>
<label class="form-label" for="reason<?php echo (int) $i->id; ?>"><?php echo __('Reason for withholding'); ?></label>
<input class="form-control form-control-sm mb-1" id="reason<?php echo (int) $i->id; ?>" name="reason" maxlength="1000" required>
<button class="btn btn-sm atom-btn-white"><?php echo __('Withhold this item'); ?></button></form>
<?php } } ?></div><?php } ?>
<?php if ($why) { ?><div class="alert alert-warning"><?php echo $h($why); ?></div><?php } else { ?>
<div class="alert alert-danger"><?php echo __('This permanently removes the files and the description of every approved item. It cannot be undone. Files stay in backups until those expire.'); ?></div>
<form method="post" action="<?php echo $url; ?>"><?php echo $open('dispose'); ?>
<div class="mb-2"><label class="form-label" for="method"><?php echo __('Method'); ?></label><select class="form-select" id="method" name="method">
<?php foreach ('transfer' === $m->action_type ? ['transfer'] : ['secure_wipe', 'shredding', 'incineration', 'pulping', 'other'] as $x) { ?><option value="<?php echo $x; ?>"><?php echo $h(__(ucfirst(str_replace('_', ' ', $x)))); ?></option><?php } ?></select></div>
<?php if ('transfer' === $m->action_type) { ?><div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="received" name="received" value="1" required><label class="form-check-label" for="received"><?php echo __('NARSSA has received and checked the transfer'); ?></label></div><?php } ?>
<div class="mb-2"><label class="form-label" for="witness"><?php echo __('Witness'); ?></label><input class="form-control" id="witness" name="witness" maxlength="255"></div>
<div class="mb-2"><label class="form-label" for="visibility"><?php echo __('Stub is seen by'); ?></label><select class="form-select" id="visibility" name="visibility"><option value="staff"><?php echo __('Staff only'); ?></option><option value="public" <?php echo 'public' === $visibility ? 'selected' : ''; ?>><?php echo __('Public'); ?></option></select></div>
<div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="show_title" name="show_title" value="1"><label class="form-check-label" for="show_title"><?php echo __('Public stubs keep the original title (it may contain personal information)'); ?></label></div>
<div class="mb-2"><label class="form-label" for="confirm"><?php echo __('Type %1% to confirm', ['%1%' => $h($m->manifest_number)]); ?></label><input class="form-control" id="confirm" name="confirm" autocomplete="off" required></div>
<button class="btn atom-btn-outline-danger"><?php echo __('Dispose of approved items'); ?></button></form>
<?php } } ?>
