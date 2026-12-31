<?php
/* NER in Afrikaans, isiZulu and Sesotho: per-language switches (catalogue#295). */
?>
<div class="container-fluid px-4 py-3 ner-languages">
  <h1 class="h3 mb-3"><i class="fas fa-language me-2" aria-hidden="true"></i><?php echo __('Named-entity recognition languages') ?></h1>

  <?php if ($sf_user->hasFlash('notice')): ?><div class="alert alert-success" role="status"><?php echo $sf_user->getFlash('notice') ?></div><?php endif ?>
  <?php if (!empty($formError)): ?><div class="alert alert-danger" role="alert"><?php echo esc_entities($formError) ?></div><?php endif ?>

  <p><?php echo __('Each catalogue field sent for named-entity recognition is checked for its language. Fields in a language switched on below go to that language\'s route on the AHG AI gateway; everything else goes to the English route, as before. Entities found in any language arrive in the same review queue, marked with their language.') ?></p>
  <div class="alert alert-warning">
    <strong><?php echo __('Measure accuracy before switching a language on.') ?></strong>
    <?php echo __('Run the accuracy measurement on a sample of your own records in that language (see the user guide), and record the result in the note. A language with poor accuracy fills the review queue with wrong proposals.') ?>
  </div>

  <form method="post" action="<?php echo url_for(['module' => 'ai', 'action' => 'nerLanguages']) ?>">
    <?php echo \AtomFramework\Services\CsrfService::renderHiddenField() ?>
    <?php foreach ($languages as $code => $name): $s = $settings[$code]; ?>
      <fieldset class="card card-body mb-3 col-lg-8">
        <legend class="h5"><?php echo esc_entities($name) ?> <span class="text-muted small">(<?php echo $code ?>)</span></legend>
        <div class="form-check mb-3">
          <input class="form-check-input" type="checkbox" name="enabled_<?php echo $code ?>" id="enabled_<?php echo $code ?>" value="1" <?php echo $s['enabled'] ? 'checked' : '' ?>>
          <label class="form-check-label" for="enabled_<?php echo $code ?>"><?php echo __('Send %1% fields to the route below', ['%1%' => esc_entities($name)]) ?></label>
        </div>
        <div class="mb-3">
          <label class="form-label" for="route_<?php echo $code ?>"><?php echo __('Gateway route') ?></label>
          <input class="form-control" type="text" name="route_<?php echo $code ?>" id="route_<?php echo $code ?>" value="<?php echo esc_entities($s['route']) ?>" aria-describedby="route_help_<?php echo $code ?>">
          <div class="form-text" id="route_help_<?php echo $code ?>"><?php echo __('A path on the AHG AI gateway, for example /ner/extract. The language code is always sent with the text.') ?></div>
        </div>
        <div class="mb-3">
          <label class="form-label" for="model_<?php echo $code ?>"><?php echo __('Model') ?></label>
          <input class="form-control" type="text" name="model_<?php echo $code ?>" id="model_<?php echo $code ?>" value="<?php echo esc_entities($s['model']) ?>" maxlength="100" aria-describedby="model_help_<?php echo $code ?>">
          <div class="form-text" id="model_help_<?php echo $code ?>"><?php echo __('The model name the route should use. Leave empty for the route\'s default.') ?></div>
        </div>
        <div>
          <label class="form-label" for="measured_<?php echo $code ?>"><?php echo __('Accuracy measured') ?></label>
          <input class="form-control" type="text" name="measured_<?php echo $code ?>" id="measured_<?php echo $code ?>" value="<?php echo esc_entities($s['measured']) ?>" maxlength="500" placeholder="<?php echo __('e.g. 31 Dec 2026, 120 fields, precision 0.81, recall 0.74') ?>">
        </div>
      </fieldset>
    <?php endforeach ?>
    <button type="submit" class="btn btn-primary"><?php echo __('Save') ?></button>
  </form>
</div>
