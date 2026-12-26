<?php decorate_with('layout_1col'); ?>
<?php
  use AhgAccessionManage\Services\AccessionOfferService as S;

  $h = static function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
  $f = $sf_data->getRaw('filters');
  $res = $sf_data->getRaw('result');
  $page = (int) $sf_data->getRaw('page');
  $limit = (int) $sf_data->getRaw('limit');
  $canEdit = (bool) $sf_data->getRaw('canEdit');
  $pages = max(1, (int) ceil($res['total'] / $limit));
  $badge = ['pending' => 'secondary', 'accepted' => 'success', 'accepted_in_part' => 'info',
      'declined' => 'danger', 'referred' => 'warning', 'withdrawn' => 'dark', ];
?>

<?php slot('title'); ?>
  <div class="d-flex justify-content-between align-items-center flex-wrap">
    <h1><?php echo __('Offers and appraisal decisions'); ?></h1>
    <div class="d-flex gap-2">
      <a class="btn btn-sm btn-outline-secondary" href="<?php echo url_for('@accession_offer_report'); ?>">
        <i class="fas fa-chart-bar me-1"></i><?php echo __('Outcome report'); ?></a>
      <?php if ($canEdit): ?>
        <a class="btn btn-sm btn-primary" href="<?php echo url_for('@accession_offer_add'); ?>">
          <i class="fas fa-plus me-1"></i><?php echo __('Record an offer'); ?></a>
      <?php endif; ?>
    </div>
  </div>
<?php end_slot(); ?>

<?php slot('content'); ?>
<?php if ($sf_user->hasFlash('notice')): ?>
  <div class="alert alert-success"><?php echo $h($sf_user->getFlash('notice')); ?></div>
<?php endif; ?>

<form method="get" action="<?php echo url_for('@accession_offer_browse'); ?>" class="row g-2 mb-3 align-items-end">
  <div class="col-md-3">
    <label class="form-label small" for="donor"><?php echo __('Donor or offeror'); ?></label>
    <input class="form-control form-control-sm" id="donor" name="donor" value="<?php echo $h($f['donor']); ?>">
  </div>
  <div class="col-md-2">
    <label class="form-label small" for="date_from"><?php echo __('Date from'); ?></label>
    <input type="date" class="form-control form-control-sm" id="date_from" name="date_from" value="<?php echo $h($f['date_from']); ?>">
  </div>
  <div class="col-md-2">
    <label class="form-label small" for="date_to"><?php echo __('Date to'); ?></label>
    <input type="date" class="form-control form-control-sm" id="date_to" name="date_to" value="<?php echo $h($f['date_to']); ?>">
  </div>
  <div class="col-md-2">
    <label class="form-label small" for="due_by"><?php echo __('Disposal due by'); ?></label>
    <input type="date" class="form-control form-control-sm" id="due_by" name="due_by" value="<?php echo $h($f['due_by'] ?? ''); ?>">
  </div>
  <div class="col-md-2">
    <label class="form-label small" for="outcome"><?php echo __('Outcome'); ?></label>
    <select class="form-select form-select-sm" id="outcome" name="outcome">
      <option value=""><?php echo __('Any'); ?></option>
      <?php foreach (S::OUTCOMES as $k => $label): ?>
        <option value="<?php echo $k; ?>"<?php echo $f['outcome'] === $k ? ' selected' : ''; ?>><?php echo __($label); ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-2">
    <label class="form-label small" for="record_type"><?php echo __('Type'); ?></label>
    <select class="form-select form-select-sm" id="record_type" name="record_type">
      <option value=""><?php echo __('Any'); ?></option>
      <option value="offer"<?php echo 'offer' === $f['record_type'] ? ' selected' : ''; ?>><?php echo __('Offer'); ?></option>
      <option value="appraisal_out"<?php echo 'appraisal_out' === $f['record_type'] ? ' selected' : ''; ?>><?php echo __('Material not kept'); ?></option>
    </select>
  </div>
  <?php if ($f['accession_id']): ?>
    <input type="hidden" name="accession_id" value="<?php echo (int) $f['accession_id']; ?>">
  <?php endif; ?>
  <div class="col-md-1">
    <button class="btn btn-sm btn-primary w-100" type="submit"><?php echo __('Search'); ?></button>
  </div>
</form>

<?php if ($f['accession_id'] && $canEdit): ?>
  <p>
    <a class="btn btn-sm btn-outline-primary" href="<?php echo url_for('@accession_offer_add?record_type=appraisal_out&accession_id='.(int) $f['accession_id']); ?>">
      <i class="fas fa-minus-circle me-1"></i><?php echo __('Record material not kept from this accession'); ?></a>
  </p>
<?php endif; ?>

<p class="text-muted small"><?php echo __('%1% records', ['%1%' => (int) $res['total']]); ?></p>

<div class="table-responsive">
  <table class="table table-sm table-striped align-middle">
    <thead>
      <tr>
        <th><?php echo __('Ref'); ?></th>
        <th><?php echo __('Donor or offeror'); ?></th>
        <th><?php echo __('Material'); ?></th>
        <th><?php echo __('Offer date'); ?></th>
        <th><?php echo __('Outcome'); ?></th>
        <th><?php echo __('Reason'); ?></th>
        <th><?php echo __('Decided by'); ?></th>
        <th><?php echo __('Decision date'); ?></th>
        <th><?php echo __('Disposal due'); ?></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($res['rows'] as $r): ?>
        <tr>
          <td><a href="<?php echo url_for('@accession_offer_view?id='.(int) $r->id); ?>">
            <?php echo ('offer' === $r->record_type ? 'OFF-' : 'AOUT-').(int) $r->id; ?></a></td>
          <td><?php echo $h($r->offeror_name); ?></td>
          <td><?php echo $h(mb_strimwidth((string) $r->description, 0, 80, '...')); ?></td>
          <td><?php echo $h($r->offer_date); ?></td>
          <td><span class="badge bg-<?php echo $badge[$r->outcome] ?? 'secondary'; ?>"><?php echo __(S::OUTCOMES[$r->outcome] ?? $r->outcome); ?></span></td>
          <td><?php echo $r->reason_code ? __(S::REASONS[$r->reason_code] ?? $r->reason_code) : ''; ?></td>
          <td><?php echo $h($r->decision_maker); ?></td>
          <td><?php echo $h($r->decided_at); ?></td>
          <td><?php echo $h($r->disposal_due ?? ''); ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$res['rows']): ?>
        <tr><td colspan="9" class="text-muted"><?php echo __('No records found.'); ?></td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<?php if ($pages > 1): ?>
  <nav><ul class="pagination pagination-sm">
    <?php for ($p = 1; $p <= $pages; ++$p): ?>
      <li class="page-item<?php echo $p === $page ? ' active' : ''; ?>">
        <a class="page-link" href="<?php echo url_for('@accession_offer_browse').'?'.$h(http_build_query(array_filter($f) + ['page' => $p])); ?>"><?php echo $p; ?></a>
      </li>
    <?php endfor; ?>
  </ul></nav>
<?php endif; ?>
<?php end_slot(); ?>
