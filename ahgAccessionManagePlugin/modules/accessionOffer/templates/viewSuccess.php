<?php decorate_with('layout_1col'); ?>
<?php
  use AhgAccessionManage\Services\AccessionOfferService as S;

  $h = static function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
  $o = $sf_data->getRaw('offer');
  $canEdit = (bool) $sf_data->getRaw('canEdit');
  $isOffer = S::TYPE_OFFER === $o->record_type;
  $ref = ($isOffer ? 'OFF-' : 'AOUT-').(int) $o->id;
  $rows = [
      __('Donor or offeror') => $o->offeror_name,
      __('Offer date') => $o->offer_date,
      __('Material') => $o->description,
      __('Extent') => $o->extent,
      __('Dates of the material') => $o->material_dates,
      __('Outcome') => __(S::OUTCOMES[$o->outcome] ?? $o->outcome),
      __('Reason') => $o->reason_code ? __(S::REASONS[$o->reason_code] ?? $o->reason_code) : null,
      __('Reason note') => $o->reason_note,
      __('Referred to') => $o->referred_to,
      __('Decision-maker') => $o->decision_maker,
      __('Decision date') => $o->decided_at,
      __('Appraisal criteria template') => $o->appraisal_template,
      __('Appraisal criteria used') => $o->appraisal_criteria,
      __('Retention schedule') => $o->retention_schedule ? $o->retention_schedule->code.' - '.$o->retention_schedule->title : null,
      __('Disposal due') => $o->disposal_due,
  ];
?>

<?php slot('title'); ?>
  <h1><?php echo $h($ref); ?>
    <small class="text-muted fs-5"><?php echo $isOffer ? __('Offer') : __('Material not kept'); ?></small></h1>
<?php end_slot(); ?>

<?php slot('content'); ?>
<?php foreach (['notice' => 'success', 'error' => 'danger'] as $flash => $cls): ?>
  <?php if ($sf_user->hasFlash($flash)): ?>
    <div class="alert alert-<?php echo $cls; ?>"><?php echo $h($sf_user->getFlash($flash)); ?></div>
  <?php endif; ?>
<?php endforeach; ?>

<dl class="row">
  <?php foreach ($rows as $label => $value): ?>
    <?php if (null !== $value && '' !== $value): ?>
      <dt class="col-sm-3"><?php echo $h($label); ?></dt>
      <dd class="col-sm-9"><?php echo nl2br($h($value)); ?></dd>
    <?php endif; ?>
  <?php endforeach; ?>
  <?php if ($o->accession_id): ?>
    <dt class="col-sm-3"><?php echo $isOffer ? __('Became accession') : __('Accession'); ?></dt>
    <dd class="col-sm-9">
      <a href="<?php echo $o->accession_slug ? url_for('@accession_view_override?slug='.$o->accession_slug) : '#'; ?>">
        <?php echo $h($o->accession_identifier ?: '#'.$o->accession_id); ?></a>
    </dd>
  <?php endif; ?>
</dl>

<div class="d-flex flex-wrap gap-2">
  <a class="btn btn-sm btn-outline-secondary" href="<?php echo url_for('@accession_offer_browse'); ?>"><?php echo __('Back to list'); ?></a>
  <?php if ($canEdit): ?>
    <a class="btn btn-sm btn-primary" href="<?php echo url_for('@accession_offer_edit?id='.(int) $o->id); ?>"><?php echo __('Edit'); ?></a>
    <?php if ($isOffer && !$o->accession_id && in_array($o->outcome, S::ACCEPTED_OUTCOMES, true)): ?>
      <form method="post" action="<?php echo url_for('@accession_offer_create_accession?id='.(int) $o->id); ?>" class="d-inline">
        <?php echo \AtomFramework\Services\CsrfService::renderHiddenField(); ?>
        <button class="btn btn-sm btn-success" type="submit"><i class="fas fa-archive me-1"></i><?php echo __('Create accession from this offer'); ?></button>
      </form>
    <?php endif; ?>
    <?php if ($isOffer && $o->accession_id): ?>
      <a class="btn btn-sm btn-outline-primary" href="<?php echo url_for('@accession_offer_browse').'?accession_id='.(int) $o->accession_id; ?>"><?php echo __('Material not kept from this accession'); ?></a>
    <?php endif; ?>
  <?php endif; ?>
  <a class="btn btn-sm btn-outline-secondary" href="<?php echo url_for('@accession_offer_rico?id='.(int) $o->id); ?>"><?php echo __('RiC-O (JSON-LD)'); ?></a>
</div>
<?php end_slot(); ?>
