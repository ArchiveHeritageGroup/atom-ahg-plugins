<?php
use AhgPortableExportPlugin\Services\Release\PortableReleaseService as PRS;

$s = sfOutputEscaper::unescape($seriesRow);
$versions = sfOutputEscaper::unescape($versions);
$freezes = sfOutputEscaper::unescape($freezes);
$pending = sfOutputEscaper::unescape($pending);
$exports = sfOutputEscaper::unescape($exports);
$targets = sfOutputEscaper::unescape($targets);
$csrf = htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES);
?>
<div class="container-fluid py-4">
  <a href="<?php echo url_for('@portable_release_index') ?>" class="btn btn-outline-secondary btn-sm mb-3"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i><?php echo __('Versioned releases') ?></a>
  <h1 class="h3"><?php echo esc_entities($s->title) ?></h1>
  <p class="mb-1"><?php echo __('Concept DOI') ?>: <code><?php echo esc_entities($s->concept_doi ?: __('assigned at the first freeze')) ?></code> <span class="text-muted">(<?php echo esc_entities($s->concept_doi_state) ?>)</span></p>
  <p class="text-muted"><?php echo esc_entities($s->creator_name.' - '.$s->publisher.($s->license ? ' - '.$s->license : '')) ?></p>
  <?php include_partial('portableRelease/flash', ['flashNotice' => $flashNotice, 'flashError' => $flashError, 'flashFailures' => $flashFailures]) ?>

  <?php if ($freezes): ?>
  <div class="card mb-4">
    <div class="card-header fw-semibold"><?php echo __('Recent freezes') ?></div>
    <div class="card-body small">
      <?php foreach ($freezes as $f): ?>
        <div class="mb-2"><?php echo __('Export') ?> #<?php echo (int) $f->export_id ?> - <span class="badge bg-secondary"><?php echo __(PRS::FREEZE_LABELS[$f->status] ?? $f->status) ?></span> <?php echo esc_entities($f->finished_at ?? $f->started_at ?? $f->created_at) ?>
          <?php if ('failed' === $f->status): ?><ul class="text-danger mb-0"><?php foreach (array_slice((array) json_decode((string) $f->failures, true), 0, 10) as $failure): ?><li><?php echo esc_entities($failure) ?></li><?php endforeach; ?></ul><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <div class="card mb-4">
    <div class="card-header fw-semibold"><?php echo __('Versions') ?></div>
    <div class="card-body">
      <?php if (!$versions): ?><p class="text-muted mb-0"><?php echo __('No versions yet.') ?></p><?php endif; ?>
      <?php foreach ($versions as $v): $vid = (int) $v->id; ?>
        <div class="border rounded p-3 mb-3">
          <div class="d-flex justify-content-between flex-wrap"><strong>v<?php echo (int) $v->version_number ?></strong><span class="badge bg-secondary"><?php echo __(PRS::STATUS_LABELS[$v->status] ?? $v->status) ?></span></div>
          <div class="small mt-2">
            <div><?php echo __('Version DOI') ?>: <code><?php echo esc_entities($v->version_doi) ?></code> (<?php echo esc_entities($v->doi_state) ?>)</div>
            <div><?php echo __('Records') ?>: <?php echo number_format((int) $v->record_count) ?> - <?php echo __('Files') ?>: <?php echo number_format((int) $v->file_count) ?> - <?php echo number_format($v->package_bytes / 1048576, 1) ?> MB</div>
            <div class="text-break">SHA-256: <code><?php echo esc_entities($v->package_sha256) ?></code></div>
            <?php if ($v->target_name): ?><div><?php echo __('Deposit') ?>: <?php echo esc_entities($v->target_name) ?> - <?php echo __(PRS::DEPOSIT_LABELS[$v->deposit_status] ?? (string) $v->deposit_status) ?><?php if ($v->external_url && 0 === strpos($v->external_url, 'https://')): ?> - <a href="<?php echo esc_entities($v->external_url) ?>" rel="noopener"><?php echo __('record') ?></a><?php endif; ?></div><?php endif; ?>
          </div>
          <?php if ($v->last_error): ?><div class="alert alert-danger small mt-2 mb-0"><?php echo esc_entities($v->last_error) ?></div><?php endif; ?>

          <?php if ('frozen' === $v->status): ?>
            <form method="post" action="<?php echo url_for('@portable_release_approve?id='.$vid) ?>" class="mt-3">
              <input type="hidden" name="_ahg_csrf_token" value="<?php echo $csrf ?>">
              <?php if (!$targets): ?>
                <p class="text-muted mb-0"><?php echo __('Add a deposit target before approving.') ?></p>
              <?php else: ?>
                <label class="form-label" for="target_<?php echo $vid ?>"><?php echo __('Deposit target') ?></label>
                <select class="form-select mb-2" id="target_<?php echo $vid ?>" name="target_id" required><?php foreach ($targets as $t): ?><option value="<?php echo (int) $t->id ?>"><?php echo esc_entities($t->name) ?></option><?php endforeach; ?></select>
                <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="confirm" value="1" id="confirm_<?php echo $vid ?>" required><label class="form-check-label" for="confirm_<?php echo $vid ?>"><?php echo __('I approve this deposit. Registered DOIs and published external deposits cannot be undone.') ?></label></div>
                <button class="btn atom-btn-white"><i class="bi bi-check-lg me-1" aria-hidden="true"></i><?php echo __('Approve and publish') ?></button>
              <?php endif; ?>
            </form>
          <?php elseif ('approved' === $v->status): ?>
            <form method="post" action="<?php echo url_for('@portable_release_retry?id='.$vid) ?>" class="mt-3"><input type="hidden" name="_ahg_csrf_token" value="<?php echo $csrf ?>"><button class="btn btn-sm atom-btn-white"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i><?php echo __('Retry publishing') ?></button></form>
          <?php elseif ('released' === $v->status): ?>
            <a class="btn btn-sm atom-btn-white mt-3" href="<?php echo url_for('@portable_release_landing?key='.$s->series_key.'&version=v'.(int) $v->version_number) ?>"><?php echo __('Public page') ?></a>
          <?php elseif ('abandoned' === $v->status): ?>
            <div class="small text-muted mt-2"><?php echo __('Abandoned') ?> <?php echo esc_entities($v->abandoned_at.': '.$v->abandon_reason) ?></div>
          <?php endif; ?>

          <?php if (in_array($v->status, ['frozen', 'approved'], true) && 'findable' !== $v->doi_state): ?>
            <details class="mt-3"><summary class="small"><?php echo __('Abandon this version') ?></summary>
              <form method="post" action="<?php echo url_for('@portable_release_abandon?id='.$vid) ?>" class="mt-2">
                <input type="hidden" name="_ahg_csrf_token" value="<?php echo $csrf ?>">
                <p class="form-text"><?php echo __('Use this when the version must not go public, for example when a record in it has become restricted. Its number is not reused, its corrections return to the pending list, and any unpublished draft deposit is deleted.') ?></p>
                <label class="form-label" for="abandon_reason_<?php echo $vid ?>"><?php echo __('Reason') ?></label>
                <textarea class="form-control mb-2" id="abandon_reason_<?php echo $vid ?>" name="reason" rows="2" maxlength="2000" required></textarea>
                <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="confirm_abandon" value="1" id="confirm_abandon_<?php echo $vid ?>" required><label class="form-check-label" for="confirm_abandon_<?php echo $vid ?>"><?php echo __('I understand this version can never be published.') ?></label></div>
                <button class="btn btn-sm btn-outline-danger"><i class="bi bi-slash-circle me-1" aria-hidden="true"></i><?php echo __('Abandon version') ?></button>
              </form>
            </details>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="row">
    <div class="col-lg-6 mb-4"><div class="card h-100">
      <div class="card-header fw-semibold"><?php echo __('Freeze the next version') ?></div>
      <div class="card-body">
        <form method="post" action="<?php echo url_for('@portable_release_freeze?id='.(int) $s->id) ?>">
          <input type="hidden" name="_ahg_csrf_token" value="<?php echo $csrf ?>">
          <div class="mb-3"><label class="form-label" for="export_id"><?php echo __('Completed export') ?></label>
            <select class="form-select" id="export_id" name="export_id" required><?php foreach ($exports as $x): ?><option value="<?php echo (int) $x->id ?>">#<?php echo (int) $x->id ?> - <?php echo esc_entities($x->title) ?> (<?php echo esc_entities($x->scope_type) ?>, <?php echo (int) $x->total_descriptions ?>)</option><?php endforeach; ?></select></div>
          <div class="mb-3"><label class="form-label" for="release_notes"><?php echo __('Release notes') ?></label><textarea class="form-control" id="release_notes" name="release_notes" rows="3" maxlength="10000"></textarea></div>
          <button class="btn atom-btn-white"><i class="bi bi-lock me-1" aria-hidden="true"></i><?php echo __('Check and freeze') ?></button>
        </form>
      </div>
    </div></div>
    <div class="col-lg-6 mb-4"><div class="card h-100">
      <div class="card-header fw-semibold"><?php echo __('Corrections for the next version') ?></div>
      <div class="card-body">
        <?php foreach ($pending as $c): ?>
          <div class="small border-bottom pb-1 mb-2"><strong><?php echo __(PRS::CORRECTION_TYPES[$c->correction_type] ?? $c->correction_type) ?></strong><?php echo $c->record_ref ? ' - '.esc_entities($c->record_ref) : '' ?>: <?php echo esc_entities($c->reason) ?></div>
        <?php endforeach; ?>
        <form method="post" action="<?php echo url_for('@portable_release_correction?id='.(int) $s->id) ?>">
          <input type="hidden" name="_ahg_csrf_token" value="<?php echo $csrf ?>">
          <p class="form-text"><?php echo __('Corrections are published in the changelog. Do not enter restricted or personal information.') ?></p>
          <div class="mb-2"><label class="form-label" for="correction_type"><?php echo __('Type') ?></label><select class="form-select" id="correction_type" name="correction_type" required><?php foreach (PRS::CORRECTION_TYPES as $code => $label): ?><option value="<?php echo $code ?>"><?php echo __($label) ?></option><?php endforeach; ?></select></div>
          <div class="mb-2"><label class="form-label" for="record_ref"><?php echo __('Record reference') ?></label><input class="form-control" id="record_ref" name="record_ref" maxlength="255"></div>
          <div class="mb-2"><label class="form-label" for="field_name"><?php echo __('Field or figure') ?></label><input class="form-control" id="field_name" name="field_name" maxlength="255"></div>
          <div class="row"><div class="col mb-2"><label class="form-label" for="old_value"><?php echo __('Was') ?></label><input class="form-control" id="old_value" name="old_value"></div><div class="col mb-2"><label class="form-label" for="new_value"><?php echo __('Now') ?></label><input class="form-control" id="new_value" name="new_value"></div></div>
          <div class="mb-3"><label class="form-label" for="reason"><?php echo __('Reason') ?></label><textarea class="form-control" id="reason" name="reason" rows="2" required></textarea></div>
          <button class="btn atom-btn-white"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i><?php echo __('Log correction') ?></button>
        </form>
      </div>
    </div></div>
  </div>
</div>
