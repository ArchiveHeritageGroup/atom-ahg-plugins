<?php decorate_with('layout_1col.php'); ?>
<?php
// OCR engine choice and the strips the vision engine flagged (#194).
$settings = $sf_data->getRaw('settings');
$strips = $sf_data->getRaw('strips');
$counts = $sf_data->getRaw('counts');
$isAdmin = $sf_data->getRaw('isAdmin');
$gatewayReady = $sf_data->getRaw('gatewayReady');
$gpuHours = $sf_data->getRaw('gpuHours');
$e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$nonce = preg_replace('/^nonce=/', '', (string) sfConfig::get('csp_nonce', ''));
$reasonLabels = [
    'much_shorter' => __('much shorter than Tesseract'),
    'repeats_itself' => __('repeats a line'),
    'shares_few_words' => __('shares few words with Tesseract'),
    'dropped_line' => __('drops a line Tesseract found'),
];
?>
<?php slot('title'); ?>
<h1 class="h3 mb-1"><i class="fas fa-file-alt me-2" aria-hidden="true"></i><?php echo __('OCR engine and flagged strips'); ?></h1>
<?php end_slot(); ?>

<style <?php echo $nonce ? 'nonce="' . $e($nonce) . '"' : ''; ?>>
  .ocr-text { white-space: pre-wrap; max-height: 16rem; overflow: auto; font-size: .85rem; }
</style>

<section class="card mb-4">
  <h2 class="h5 card-header"><?php echo __('Engine'); ?></h2>
  <form method="post" action="<?php echo url_for('@ahg_ai_ocr'); ?>" class="card-body">
    <fieldset <?php echo $isAdmin ? '' : 'disabled'; ?>>
      <legend class="visually-hidden"><?php echo __('OCR engine settings'); ?></legend>
      <div class="form-check">
        <input class="form-check-input" type="radio" name="engine" id="eng-t" value="tesseract" <?php echo 'tesseract' === $settings['engine'] ? 'checked' : ''; ?>>
        <label class="form-check-label" for="eng-t"><?php echo __('Tesseract (default): read on this server, no AI.'); ?></label>
      </div>
      <div class="form-check mb-3">
        <input class="form-check-input" type="radio" name="engine" id="eng-v" value="vision" <?php echo 'vision' === $settings['engine'] ? 'checked' : ''; ?>>
        <label class="form-check-label" for="eng-v"><?php echo __('Vision model through the AI gateway, with Tesseract as cross-check. Strips that fail the check are listed below for a person to check. Tesseract text is kept at night (18:00-06:00), for records excluded from AI, and when the gateway cannot be reached.'); ?></label>
      </div>
      <div class="row g-3">
        <div class="col-md-4"><label class="form-label" for="ocr-model"><?php echo __('Vision model'); ?></label>
          <input class="form-control" id="ocr-model" name="vision_model" value="<?php echo $e($settings['vision_model']); ?>"></div>
        <div class="col-md-4"><label class="form-label" for="ocr-fallback"><?php echo __('Larger model for a second read'); ?></label>
          <input class="form-control" id="ocr-fallback" name="vision_fallback_model" value="<?php echo $e($settings['vision_fallback_model']); ?>"></div>
        <div class="col-md-2"><label class="form-label" for="ocr-timeout"><?php echo __('Timeout per strip (s)'); ?></label>
          <input class="form-control" id="ocr-timeout" name="vision_timeout" type="number" min="30" max="1800" value="<?php echo $e($settings['vision_timeout']); ?>"></div>
        <div class="col-md-2"><label class="form-label" for="ocr-lang"><?php echo __('Tesseract languages'); ?></label>
          <input class="form-control" id="ocr-lang" name="tesseract_lang" placeholder="eng" value="<?php echo $e($settings['tesseract_lang']); ?>"></div>
      </div>
      <?php if ($isAdmin): ?>
        <button type="submit" class="btn atom-btn-outline-success mt-3"><?php echo __('Save'); ?></button>
      <?php endif; ?>
    </fieldset>
    <p class="small text-muted mt-3 mb-0">
      <?php echo $gatewayReady ? __('AI gateway key: set.') : __('AI gateway key: not set, so the vision engine falls back to Tesseract.'); ?>
      <?php echo $gpuHours ? '' : __('It is outside GPU hours now (18:00-06:00): vision reads wait for the day.'); ?>
    </p>
  </form>
</section>

<h2 class="h5"><?php echo __('Flagged strips'); ?></h2>
<p class="text-muted small"><?php echo $e(__('%1% open, %2% checked, %3% strips passed the check.', ['%1%' => $counts['open'], '%2%' => $counts['checked'], '%3%' => $counts['passed']])); ?></p>
<?php if (!$strips): ?>
  <p><?php echo __('No flagged strips are waiting.'); ?></p>
<?php endif; ?>
<?php foreach ($strips as $s): ?>
  <article class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
      <span>
        <?php if ($s->slug): ?><a href="<?php echo url_for(['module' => 'informationobject', 'slug' => $s->slug]); ?>"><?php echo $e($s->title ?: $s->slug); ?></a><?php else: ?><?php echo $e('#' . $s->object_id); ?><?php endif; ?>
        - <?php echo $e(__('strip %1% (%2%-%3% px), read by %4%', ['%1%' => $s->strip_no, '%2%' => $s->y0, '%3%' => $s->y1, '%4%' => $s->model])); ?>
      </span>
      <form method="post" action="<?php echo url_for('@ahg_ai_ocr_check?id=' . $s->id); ?>">
        <button type="submit" class="btn btn-sm atom-btn-outline-success"><?php echo __('Mark checked'); ?></button>
      </form>
    </div>
    <div class="card-body">
      <p class="mb-2"><strong><?php echo __('Why:'); ?></strong>
        <?php echo $e(implode('; ', array_map(fn ($r) => $reasonLabels[$r] ?? $r, array_filter(explode(',', (string) $s->reasons))))); ?></p>
      <div class="row">
        <div class="col-md-6"><h3 class="h6"><?php echo __('Vision reading (stored)'); ?></h3><div class="border rounded p-2 ocr-text"><?php echo $e($s->vision_text); ?></div></div>
        <div class="col-md-6"><h3 class="h6"><?php echo __('Tesseract reading'); ?></h3><div class="border rounded p-2 ocr-text"><?php echo $e($s->tesseract_text); ?></div></div>
      </div>
    </div>
  </article>
<?php endforeach; ?>
