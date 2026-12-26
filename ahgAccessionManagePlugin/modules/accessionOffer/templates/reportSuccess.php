<?php decorate_with('layout_1col'); ?>
<?php
  use AhgAccessionManage\Services\AccessionOfferService as S;

  $h = static function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
  $rows = $sf_data->getRaw('rows');
  $from = $sf_data->getRaw('from');
  $to = $sf_data->getRaw('to');
  $type = $sf_data->getRaw('type');
  $grand = array_sum(array_map(static function ($r) { return (int) $r->total; }, $rows));
  $query = static function (array $extra) use ($from, $to, $type) {
      return http_build_query(array_filter(['date_from' => $from, 'date_to' => $to, 'record_type' => $type] + $extra));
  };
?>

<?php slot('title'); ?>
  <h1><?php echo __('Offers by outcome and reason'); ?></h1>
<?php end_slot(); ?>

<?php slot('content'); ?>
<form method="get" action="<?php echo url_for('@accession_offer_report'); ?>" class="row g-2 mb-3 align-items-end">
  <div class="col-md-3">
    <label class="form-label small" for="date_from"><?php echo __('Date from'); ?></label>
    <input type="date" class="form-control form-control-sm" id="date_from" name="date_from" value="<?php echo $h($from); ?>">
  </div>
  <div class="col-md-3">
    <label class="form-label small" for="date_to"><?php echo __('Date to'); ?></label>
    <input type="date" class="form-control form-control-sm" id="date_to" name="date_to" value="<?php echo $h($to); ?>">
  </div>
  <div class="col-md-3">
    <label class="form-label small" for="record_type"><?php echo __('Type'); ?></label>
    <select class="form-select form-select-sm" id="record_type" name="record_type">
      <option value=""><?php echo __('Offers and material not kept'); ?></option>
      <option value="offer"<?php echo 'offer' === $type ? ' selected' : ''; ?>><?php echo __('Offers'); ?></option>
      <option value="appraisal_out"<?php echo 'appraisal_out' === $type ? ' selected' : ''; ?>><?php echo __('Material not kept'); ?></option>
    </select>
  </div>
  <div class="col-md-3 d-flex gap-2">
    <button class="btn btn-sm btn-primary" type="submit"><?php echo __('Show'); ?></button>
    <a class="btn btn-sm btn-outline-secondary" href="<?php echo url_for('@accession_offer_report').'?'.$h($query(['format' => 'csv'])); ?>"><?php echo __('CSV'); ?></a>
  </div>
</form>

<p class="text-muted small"><?php echo __('Dated by the decision date, or by the offer date while an offer is still pending.'); ?></p>

<table class="table table-sm table-striped">
  <thead>
    <tr>
      <th><?php echo __('Type'); ?></th>
      <th><?php echo __('Outcome'); ?></th>
      <th><?php echo __('Reason'); ?></th>
      <th class="text-end"><?php echo __('Count'); ?></th>
    </tr>
  </thead>
  <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><?php echo 'offer' === $r->record_type ? __('Offer') : __('Material not kept'); ?></td>
        <td><?php echo __(S::OUTCOMES[$r->outcome] ?? $r->outcome); ?></td>
        <td><?php echo $r->reason_code ? __(S::REASONS[$r->reason_code] ?? $r->reason_code) : ''; ?></td>
        <td class="text-end">
          <a href="<?php echo url_for('@accession_offer_browse').'?'.$h(http_build_query(array_filter([
              'record_type' => $r->record_type, 'outcome' => $r->outcome, 'reason_code' => $r->reason_code,
              'date_from' => $from, 'date_to' => $to, ]))); ?>"><?php echo (int) $r->total; ?></a>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?>
      <tr><td colspan="4" class="text-muted"><?php echo __('Nothing recorded in this period.'); ?></td></tr>
    <?php endif; ?>
  </tbody>
  <tfoot>
    <tr><th colspan="3"><?php echo __('Total'); ?></th><th class="text-end"><?php echo $grand; ?></th></tr>
  </tfoot>
</table>
<?php end_slot(); ?>
