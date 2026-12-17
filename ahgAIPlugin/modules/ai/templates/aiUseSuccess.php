<?php
/* "AI use" for one record (catalogue#334, AI4LAM principle 4). */
$choice = $rule ? $rule->mode : 'follow';
$lower = $rule ? (bool) $rule->include_descendants : true;
$sources = [
    'record' => __('this record\'s own setting'),
    'parent' => __('a setting on a higher level'),
    'icip' => __('indigenous cultural and intellectual property (ICIP) protection on this record or a higher level'),
    'error' => __('the check could not be completed'),
];
?>
<div class="container-fluid px-4 py-3 ai-use">
  <div class="d-flex flex-wrap align-items-baseline mb-3 gap-2">
    <h1 class="h3 mb-0 flex-grow-1"><i class="fas fa-robot me-2" aria-hidden="true"></i><?php echo __('AI use') ?></h1>
    <?php if ('' !== $recordSlug): ?>
      <a href="/<?php echo esc_entities($recordSlug) ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left me-1" aria-hidden="true"></i><?php echo __('Back to record') ?></a>
    <?php endif ?>
  </div>
  <p class="text-muted mb-3"><?php echo __('Record') ?>: <strong><?php echo esc_entities($recordTitle) ?></strong></p>

  <?php if ($sf_user->hasFlash('notice')): ?><div class="alert alert-success" role="status"><?php echo $sf_user->getFlash('notice') ?></div><?php endif ?>
  <?php if (!empty($formError)): ?><div class="alert alert-danger" role="alert"><?php echo esc_entities($formError) ?></div><?php endif ?>

  <div class="alert <?php echo $why['excluded'] ? 'alert-warning' : 'alert-info' ?>">
    <strong><?php echo $why['excluded'] ? __('AI tools may not use this record.') : __('AI tools may use this record.') ?></strong>
    <?php if (!empty($why['source'])): ?>
      <?php echo __('This comes from %1%', ['%1%' => $sources[$why['source']] ?? esc_entities($why['source'])]) ?><?php if ($sourceTitle): ?> (<?php echo esc_entities($sourceTitle) ?>)<?php endif ?>.
      <?php if (!empty($why['reason'])): ?><br><?php echo __('Reason') ?>: <?php echo esc_entities($why['reason']) ?><?php endif ?>
    <?php else: ?>
      <?php echo __('No setting on this record or above it, and no ICIP protection.') ?>
    <?php endif ?>
  </div>

  <p class="small text-muted"><?php echo __('Excluded records are not summarised, translated, transcribed, described or indexed by AI tools, are not used by the chatbot or Collection Assistant, and their text is not given to outside AI agents. Text already in the record stays. Records with indigenous cultural and intellectual property (ICIP) protection are excluded unless you allow AI here.') ?></p>

  <form method="post" action="<?php echo url_for(['module' => 'ai', 'action' => 'aiUse', 'id' => $objectId]) ?>" class="card card-body mb-4 col-lg-8">
    <?php echo \AtomFramework\Services\CsrfService::renderHiddenField() ?>
    <fieldset class="mb-3">
      <legend class="h6"><?php echo __('Setting for this record') ?></legend>
      <div class="form-check">
        <input class="form-check-input" type="radio" name="ai_choice" id="ai_choice_follow" value="follow" <?php echo 'follow' === $choice ? 'checked' : '' ?>>
        <label class="form-check-label" for="ai_choice_follow"><?php echo __('No setting here: follow higher levels and ICIP protection') ?></label>
      </div>
      <div class="form-check">
        <input class="form-check-input" type="radio" name="ai_choice" id="ai_choice_exclude" value="exclude" <?php echo 'exclude' === $choice ? 'checked' : '' ?>>
        <label class="form-check-label" for="ai_choice_exclude"><?php echo __('Exclude this record from AI processing') ?></label>
      </div>
      <div class="form-check">
        <input class="form-check-input" type="radio" name="ai_choice" id="ai_choice_allow" value="allow" <?php echo 'allow' === $choice ? 'checked' : '' ?>>
        <label class="form-check-label" for="ai_choice_allow"><?php echo __('Allow AI on this record (for example, the community has agreed)') ?></label>
      </div>
    </fieldset>
    <div class="form-check mb-3">
      <input class="form-check-input" type="checkbox" name="include_descendants" id="include_descendants" value="1" <?php echo $lower ? 'checked' : '' ?>>
      <label class="form-check-label" for="include_descendants"><?php echo __('Also apply to its lower levels (series, files, items)') ?></label>
    </div>
    <div class="mb-3">
      <label for="ai_reason" class="form-label"><?php echo __('Reason') ?> <span class="text-muted small"><?php echo __('(required to exclude or allow; kept in the history below)') ?></span></label>
      <textarea class="form-control" name="reason" id="ai_reason" rows="3"><?php echo $rule ? esc_entities($rule->reason) : '' ?></textarea>
    </div>
    <div><button type="submit" class="btn btn-primary"><?php echo __('Save') ?></button></div>
  </form>

  <?php if ($history): ?>
  <h2 class="h5"><?php echo __('History') ?></h2>
  <table class="table table-sm table-bordered">
    <thead><tr><th scope="col"><?php echo __('When') ?></th><th scope="col"><?php echo __('Change') ?></th><th scope="col"><?php echo __('By') ?></th><th scope="col"><?php echo __('Reason') ?></th></tr></thead>
    <tbody>
    <?php foreach ($history as $h): ?>
      <tr>
        <td><?php echo esc_entities($h->set_at) ?></td>
        <td><?php echo 'cleared' === $h->action ? __('Setting removed') : ('exclude' === $h->mode ? __('Excluded') : __('Allowed')).($h->include_descendants ? ' '.__('(with lower levels)') : '') ?></td>
        <td><?php echo esc_entities($h->username ?? '') ?></td>
        <td><?php echo esc_entities($h->reason) ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>
</div>
