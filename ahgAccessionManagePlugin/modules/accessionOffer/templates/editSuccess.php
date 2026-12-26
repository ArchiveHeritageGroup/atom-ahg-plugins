<?php decorate_with('layout_1col'); ?>
<?php
  use AhgAccessionManage\Services\AccessionOfferService as S;

  $h = static function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
  $o = $sf_data->getRaw('offer');
  $errors = $sf_data->getRaw('errors');
  $donorNames = $sf_data->getRaw('donorNames');
  $schedules = $sf_data->getRaw('schedules');
  $templates = $sf_data->getRaw('templates');
  $accessionIdentifier = $sf_data->getRaw('accessionIdentifier');
  $isOffer = S::TYPE_OFFER === ($o->record_type ?? S::TYPE_OFFER);
  $v = static function ($k) use ($o) { return $o->{$k} ?? ''; };
  $err = static function ($k) use ($errors, $h) {
      return isset($errors[$k]) ? '<div class="invalid-feedback d-block">'.$h(__($errors[$k])).'</div>' : '';
  };
  $cls = static function ($k) use ($errors) { return isset($errors[$k]) ? ' is-invalid' : ''; };
  $outcomes = $isOffer ? S::OUTCOMES : array_intersect_key(S::OUTCOMES, array_flip(S::APPRAISAL_OUT_OUTCOMES));
  $action = !empty($o->id)
      ? url_for('@accession_offer_edit?id='.(int) $o->id)
      : url_for('@accession_offer_add').'?'.$h(http_build_query(array_filter(['record_type' => $o->record_type ?? '', 'accession_id' => $o->accession_id ?? ''])));
?>

<?php slot('title'); ?>
  <h1>
    <?php if ($isOffer): ?>
      <?php echo empty($o->id) ? __('Record an offer') : __('Edit offer'); ?>
    <?php else: ?>
      <?php echo __('Material not kept from accession %1%', ['%1%' => $h($accessionIdentifier ?: '#'.(int) $o->accession_id)]); ?>
    <?php endif; ?>
  </h1>
<?php end_slot(); ?>

<?php slot('content'); ?>
<?php if ($errors): ?>
  <div class="alert alert-danger"><?php echo __('The record was not saved. Correct the fields marked below.'); ?></div>
<?php endif; ?>

<form method="post" action="<?php echo $action; ?>">
  <?php echo \AtomFramework\Services\CsrfService::renderHiddenField(); ?>

  <fieldset class="mb-3">
    <legend class="h5"><?php echo $isOffer ? __('The offer') : __('The material'); ?></legend>
    <?php if ($isOffer): ?>
      <div class="row g-3 mb-3">
        <div class="col-md-8">
          <label class="form-label" for="offeror_name"><?php echo __('Donor or offeror'); ?> *</label>
          <input class="form-control<?php echo $cls('offeror_name'); ?>" id="offeror_name" name="offeror_name" list="donor-names" value="<?php echo $h($v('offeror_name')); ?>">
          <datalist id="donor-names">
            <?php foreach ($donorNames as $n): ?><option value="<?php echo $h($n); ?>"><?php endforeach; ?>
          </datalist>
          <div class="form-text"><?php echo __('Choose an existing donor to link the offer to them, or type any name.'); ?></div>
          <?php echo $err('offeror_name'); ?>
        </div>
        <div class="col-md-4">
          <label class="form-label" for="offer_date"><?php echo __('Offer date'); ?> *</label>
          <input type="date" class="form-control<?php echo $cls('offer_date'); ?>" id="offer_date" name="offer_date" value="<?php echo $h($v('offer_date')); ?>">
          <?php echo $err('offer_date'); ?>
        </div>
      </div>
    <?php endif; ?>
    <div class="mb-3">
      <label class="form-label" for="description"><?php echo $isOffer ? __('What was offered') : __('Material not kept'); ?> *</label>
      <textarea class="form-control<?php echo $cls('description'); ?>" id="description" name="description" rows="3"><?php echo $h($v('description')); ?></textarea>
      <?php echo $err('description'); ?>
    </div>
    <div class="row g-3">
      <div class="col-md-6">
        <label class="form-label" for="extent"><?php echo __('Extent'); ?></label>
        <input class="form-control" id="extent" name="extent" value="<?php echo $h($v('extent')); ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label" for="material_dates"><?php echo __('Dates of the material'); ?></label>
        <input class="form-control" id="material_dates" name="material_dates" value="<?php echo $h($v('material_dates')); ?>">
      </div>
    </div>
  </fieldset>

  <fieldset class="mb-3">
    <legend class="h5"><?php echo __('Decision'); ?></legend>
    <div class="row g-3 mb-3">
      <div class="col-md-4">
        <label class="form-label" for="outcome"><?php echo __('Outcome'); ?></label>
        <select class="form-select<?php echo $cls('outcome'); ?>" id="outcome" name="outcome">
          <?php foreach ($outcomes as $k => $label): ?>
            <option value="<?php echo $k; ?>"<?php echo $v('outcome') === $k ? ' selected' : ''; ?>><?php echo __($label); ?></option>
          <?php endforeach; ?>
        </select>
        <?php echo $err('outcome'); ?>
      </div>
      <div class="col-md-4">
        <label class="form-label" for="decision_maker"><?php echo __('Decision-maker'); ?></label>
        <input class="form-control<?php echo $cls('decision_maker'); ?>" id="decision_maker" name="decision_maker" value="<?php echo $h($v('decision_maker')); ?>">
        <?php echo $err('decision_maker'); ?>
      </div>
      <div class="col-md-4">
        <label class="form-label" for="decided_at"><?php echo __('Decision date'); ?></label>
        <input type="date" class="form-control<?php echo $cls('decided_at'); ?>" id="decided_at" name="decided_at" value="<?php echo $h($v('decided_at')); ?>">
        <div class="form-text"><?php echo __('Left empty, today is used once an outcome is chosen.'); ?></div>
        <?php echo $err('decided_at'); ?>
      </div>
    </div>
    <div class="row g-3 mb-3">
      <div class="col-md-6">
        <label class="form-label" for="reason_code"><?php echo __('Reason'); ?></label>
        <select class="form-select<?php echo $cls('reason_code'); ?>" id="reason_code" name="reason_code">
          <option value=""></option>
          <?php foreach (S::REASONS as $k => $label): ?>
            <option value="<?php echo $k; ?>"<?php echo $v('reason_code') === $k ? ' selected' : ''; ?>><?php echo __($label); ?></option>
          <?php endforeach; ?>
        </select>
        <div class="form-text"><?php echo __('Required when the material is declined or referred.'); ?></div>
        <?php echo $err('reason_code'); ?>
      </div>
      <div class="col-md-6">
        <label class="form-label" for="referred_to"><?php echo __('Referred to'); ?></label>
        <input class="form-control<?php echo $cls('referred_to'); ?>" id="referred_to" name="referred_to" value="<?php echo $h($v('referred_to')); ?>">
        <?php echo $err('referred_to'); ?>
      </div>
    </div>
    <div class="mb-3">
      <label class="form-label" for="reason_note"><?php echo __('Reason note'); ?></label>
      <textarea class="form-control<?php echo $cls('reason_note'); ?>" id="reason_note" name="reason_note" rows="2"><?php echo $h($v('reason_note')); ?></textarea>
      <?php echo $err('reason_note'); ?>
    </div>
    <div class="row g-3">
      <div class="col-md-4">
        <label class="form-label" for="appraisal_template_id"><?php echo __('Appraisal criteria template'); ?></label>
        <select class="form-select" id="appraisal_template_id" name="appraisal_template_id">
          <option value=""></option>
          <?php foreach ($templates as $t): ?>
            <option value="<?php echo (int) $t->id; ?>"<?php echo (int) $v('appraisal_template_id') === (int) $t->id ? ' selected' : ''; ?>><?php echo $h($t->name); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-8">
        <label class="form-label" for="appraisal_criteria"><?php echo __('Appraisal criteria used'); ?></label>
        <textarea class="form-control" id="appraisal_criteria" name="appraisal_criteria" rows="2"><?php echo $h($v('appraisal_criteria')); ?></textarea>
      </div>
    </div>
  </fieldset>

  <?php if ($schedules): ?>
    <fieldset class="mb-3">
      <legend class="h5"><?php echo __('Retention'); ?></legend>
      <label class="form-label" for="retention_schedule_id"><?php echo __('Retention schedule'); ?></label>
      <select class="form-select" id="retention_schedule_id" name="retention_schedule_id">
        <option value=""></option>
        <?php foreach ($schedules as $s): ?>
          <option value="<?php echo (int) $s->id; ?>"<?php echo (int) $v('retention_schedule_id') === (int) $s->id ? ' selected' : ''; ?>><?php echo $h($s->code.' - '.$s->title); ?></option>
        <?php endforeach; ?>
      </select>
      <div class="form-text"><?php echo __('The disposal date is worked out from the decision date and the schedule.'); ?></div>
    </fieldset>
  <?php endif; ?>

  <button class="btn btn-primary" type="submit"><?php echo __('Save'); ?></button>
  <a class="btn btn-outline-secondary" href="<?php echo !empty($o->id) ? url_for('@accession_offer_view?id='.(int) $o->id) : url_for('@accession_offer_browse'); ?>"><?php echo __('Cancel'); ?></a>
</form>
<?php end_slot(); ?>
