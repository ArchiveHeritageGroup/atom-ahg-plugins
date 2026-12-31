<?php
$h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
// Line breaks kept without an inline style attribute (CSP).
$p = fn ($v) => nl2br($h($v));
$m = $sf_data->getRaw('match');
$resource = $sf_data->getRaw('resource');
$review = $sf_data->getRaw('fieldReview');
$current = $sf_data->getRaw('currentText');
$csrf = '<input type="hidden" name="_ahg_csrf_token" value="'.$h($token).'">';
$reviewUrl = url_for(['module' => 'reparative', 'action' => 'review', 'id' => $m->id]);

// The field as plain text with every listed match on it marked.
$plain = $h(html_entity_decode(strip_tags($current), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
foreach ($sf_data->getRaw('fieldMatches') as $fm) {
    $plain = preg_replace('/'.preg_quote($h($fm->matched_text), '/').'/iu', '<mark>$0</mark>', $plain);
}
include_partial('reparative/nav', ['active' => 'queue']);
?>
<h2 class="h4">
  <?php echo $h($m->term); ?> - <?php echo $h(str_replace('_', ' ', $m->field)); ?> (<?php echo $h($m->culture); ?>)
</h2>
<p>
  <?php echo __('Description'); ?>:
  <a href="<?php echo url_for([$resource, 'module' => 'informationobject']); ?>"><?php echo $h($resource->getTitle(['cultureFallback' => true]) ?: $resource->slug); ?></a>
  - <?php echo __('Status'); ?>: <strong><?php echo $h(__(ucfirst($m->status))); ?></strong>
</p>

<div class="row">
  <div class="col-lg-7">
    <section class="card mb-3" aria-labelledby="rp-current">
      <h3 class="card-header h6" id="rp-current"><?php echo $review && $review->applied_at ? __('Current text (revised)') : __('Current text'); ?></h3>
      <div class="card-body"><p class="mb-0"><?php echo nl2br($plain); ?></p></div>
    </section>
    <?php if ($review && null !== $review->original_text) { ?>
    <section class="card mb-3" aria-labelledby="rp-original">
      <h3 class="card-header h6" id="rp-original"><?php echo __('Original text (kept as it was at the first decision)'); ?></h3>
      <div class="card-body"><p class="mb-0"><?php echo $p(html_entity_decode(strip_tags($review->original_text), ENT_QUOTES | ENT_HTML5, 'UTF-8')); ?></p></div>
    </section>
    <?php } ?>
    <?php if ($review && null !== $review->revised_text) { ?>
    <section class="card mb-3" aria-labelledby="rp-revised">
      <h3 class="card-header h6" id="rp-revised"><?php echo $review->applied_at ? __('Revision (applied to the description)') : __('Revision (not yet in the description)'); ?></h3>
      <div class="card-body">
        <p><?php echo $p($review->revised_text); ?></p>
        <?php if (!$review->applied_at) { ?>
        <form method="post" action="<?php echo url_for('@reparative_apply'); ?>">
          <?php echo $csrf; ?><input type="hidden" name="match_id" value="<?php echo (int) $m->id; ?>">
          <label for="rp-apply-reason" class="form-label"><?php echo __('Reason for changing the description (required)'); ?></label>
          <textarea id="rp-apply-reason" name="reason" class="form-control mb-2" rows="2" required></textarea>
          <button type="submit" class="btn btn-warning"><?php echo __('Apply revision to the description'); ?></button>
        </form>
        <?php } ?>
      </div>
    </section>
    <?php } ?>
    <?php if ($review && $review->content_note) { ?>
    <section class="card mb-3" aria-labelledby="rp-note">
      <h3 class="card-header h6" id="rp-note"><?php echo $review->note_public ? __('Context note (shown on the public page)') : __('Context note (staff only)'); ?></h3>
      <div class="card-body"><p class="mb-0"><?php echo $p($review->content_note); ?></p></div>
    </section>
    <?php } ?>
  </div>

  <div class="col-lg-5">
    <section class="card mb-3" aria-labelledby="rp-guidance">
      <h3 class="card-header h6" id="rp-guidance"><?php echo __('Guidance'); ?></h3>
      <div class="card-body">
        <p><strong><?php echo __('Category'); ?>:</strong> <?php echo $h($m->category); ?>; <strong><?php echo __('Severity'); ?>:</strong> <?php echo $h(__(ucfirst($m->severity))); ?></p>
        <?php if ($m->explanation) { ?><p><?php echo $h($m->explanation); ?></p><?php } ?>
        <?php if ($m->alternatives) { ?><p class="mb-1"><strong><?php echo __('Alternatives'); ?>:</strong></p><ul><?php foreach (preg_split('/\R/', $m->alternatives) as $a) { if ('' !== trim($a)) { ?><li><?php echo $h($a); ?></li><?php } } ?></ul><?php } ?>
        <?php if ($m->source_citation) { ?><p class="small text-muted mb-0"><?php echo __('Source'); ?>: <?php echo $h($m->source_citation); ?> (<?php echo $h($m->pack); ?>)</p><?php } ?>
      </div>
    </section>

    <section class="card mb-3" aria-labelledby="rp-decide">
      <h3 class="card-header h6" id="rp-decide"><?php echo __('Decision'); ?></h3>
      <div class="card-body">
        <form method="post" action="<?php echo $reviewUrl; ?>" class="mb-3">
          <?php echo $csrf; ?><input type="hidden" name="decision" value="revise">
          <label for="rp-revised-text" class="form-label"><?php echo __('Revised text for this field'); ?></label>
          <textarea id="rp-revised-text" name="revised_text" class="form-control mb-2" rows="6"><?php echo $h($review->revised_text ?? html_entity_decode(strip_tags($current), ENT_QUOTES | ENT_HTML5, 'UTF-8')); ?></textarea>
          <button type="submit" class="btn btn-primary"><?php echo __('Save revision'); ?></button>
          <div class="form-text"><?php echo __('Saving keeps the revision here. The description changes only when you apply it.'); ?></div>
        </form>

        <form method="post" action="<?php echo $reviewUrl; ?>" class="mb-3">
          <?php echo $csrf; ?><input type="hidden" name="decision" value="note">
          <label for="rp-content-note" class="form-label"><?php echo __('Context note'); ?></label>
          <textarea id="rp-content-note" name="content_note" class="form-control mb-2" rows="3"><?php echo $h($review->content_note ?? ''); ?></textarea>
          <div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" id="rp-note-public" name="note_public" value="1"<?php echo !empty($review->note_public) ? ' checked' : ''; ?>>
            <label class="form-check-label" for="rp-note-public"><?php echo __('Show on the public description page'); ?></label>
          </div>
          <button type="submit" class="btn btn-primary"><?php echo __('Save note'); ?></button>
        </form>

        <form method="post" action="<?php echo $reviewUrl; ?>">
          <?php echo $csrf; ?>
          <label for="rp-reason" class="form-label"><?php echo __('Reason (required to keep as is or dismiss)'); ?></label>
          <textarea id="rp-reason" name="reason" class="form-control mb-2" rows="2"></textarea>
          <div class="d-flex flex-wrap gap-2">
            <button type="submit" name="decision" value="keep" class="btn btn-outline-secondary"><?php echo __('Keep as is'); ?></button>
            <button type="submit" name="decision" value="dismiss" class="btn btn-outline-secondary"><?php echo __('Not a match (dismiss)'); ?></button>
            <button type="submit" name="decision" value="defer" class="btn btn-outline-secondary"><?php echo __('Defer'); ?></button>
            <?php if ('open' !== $m->status) { ?><button type="submit" name="decision" value="reopen" class="btn btn-outline-secondary"><?php echo __('Reopen'); ?></button><?php } ?>
          </div>
        </form>

        <?php if ($aiOn) { ?>
        <form method="post" action="<?php echo url_for(['module' => 'reparative', 'action' => 'suggest', 'id' => $m->id]); ?>" class="mt-3">
          <?php echo $csrf; ?>
          <button type="submit" class="btn btn-outline-info"><?php echo __('Ask for an AI suggestion'); ?></button>
          <div class="form-text"><?php echo __('Sends this field to the AHG AI gateway. The suggestion is added to the history; it is never applied by itself.'); ?></div>
        </form>
        <?php } ?>
      </div>
    </section>
  </div>
</div>

<section aria-labelledby="rp-history">
  <h3 class="h5" id="rp-history"><?php echo __('Decisions on this description'); ?></h3>
  <?php $decisions = $sf_data->getRaw('decisions'); ?>
  <?php if (!$decisions) { ?><p><?php echo __('None yet.'); ?></p><?php } else { ?>
  <div class="table-responsive">
  <table class="table table-bordered table-sm">
    <thead><tr><th scope="col"><?php echo __('When'); ?></th><th scope="col"><?php echo __('Who'); ?></th><th scope="col"><?php echo __('Field'); ?></th><th scope="col"><?php echo __('Decision'); ?></th><th scope="col"><?php echo __('Why'); ?></th><th scope="col"><?php echo __('Text'); ?></th></tr></thead>
    <tbody>
    <?php foreach ($decisions as $d) { ?>
      <tr>
        <td><?php echo $h($d->created_at); ?></td>
        <td><?php echo $h($d->username ?? $d->user_id); ?></td>
        <td><?php echo $h(str_replace('_', ' ', (string) $d->field)); ?></td>
        <td><?php echo $h('ai_suggest' === $d->action ? __('AI suggestion') : __(ucfirst($d->action))); ?></td>
        <td><?php echo $h($d->reason); ?></td>
        <td><?php if (null !== $d->after_text) { ?><details><summary><?php echo __('Show'); ?></summary><?php if (null !== $d->before_text) { ?><p class="mb-1"><strong><?php echo __('Before'); ?>:</strong></p><p><?php echo $p($d->before_text); ?></p><?php } ?><p class="mb-1"><strong><?php echo __('After'); ?>:</strong></p><p><?php echo $p($d->after_text); ?></p></details><?php } ?></td>
      </tr>
    <?php } ?>
    </tbody>
  </table>
  </div>
  <?php } ?>
</section>
