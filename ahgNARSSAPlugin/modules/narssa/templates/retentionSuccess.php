<?php $h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); ?>
<?php include_partial('narssa/head', ['title' => __('Assign retention')]); ?>
<form method="post" action="<?php echo url_for('@narssa_retention'); ?>"><input type="hidden" name="_ahg_csrf_token" value="<?php echo $h($token); ?>">
<div class="mb-2"><label class="form-label" for="record"><?php echo __('Record (web address or slug)'); ?></label><input class="form-control" id="record" name="record" required></div>
<div class="mb-2"><label class="form-label" for="schedule_id"><?php echo __('Retention schedule'); ?></label><select class="form-select" id="schedule_id" name="schedule_id">
<?php foreach ($sf_data->getRaw('schedules') as $s) { ?><option value="<?php echo (int) $s->id; ?>"><?php echo $h($s->code.' - '.$s->title.' ('.($s->active_period_years + $s->dormant_period_years).' years, '.$s->disposal_action.')'); ?></option><?php } ?>
</select></div>
<div class="mb-2"><label class="form-label" for="trigger_date"><?php echo __('Retention starts on'); ?></label><input class="form-control" type="date" id="trigger_date" name="trigger_date" required></div>
<div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="children" name="children" value="1"><label class="form-check-label" for="children"><?php echo __('Also everything below this record'); ?></label></div>
<button class="btn atom-btn-outline-success"><?php echo __('Assign'); ?></button></form>
