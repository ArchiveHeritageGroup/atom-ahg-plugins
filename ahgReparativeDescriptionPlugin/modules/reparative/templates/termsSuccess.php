<?php
$h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$edit = $sf_data->getRaw('edit');
$csrf = '<input type="hidden" name="_ahg_csrf_token" value="'.$h($token).'">';
$action = url_for('@reparative_terms');
include_partial('reparative/nav', ['active' => 'terms']);
?>
<section class="card mb-4" aria-labelledby="rp-ai">
  <h2 class="card-header h5" id="rp-ai"><?php echo __('AI suggestions'); ?></h2>
  <div class="card-body">
    <p><?php echo __('Off by default. When on, a reviewer can ask for a suggested revision of one field. The request goes only through the AHG AI gateway, never for a record excluded from AI use, and the answer is stored in the history as a suggestion. Nothing is applied by itself. The scan never uses AI.'); ?></p>
    <form method="post" action="<?php echo $action; ?>">
      <?php echo $csrf; ?><input type="hidden" name="do" value="ai">
      <div class="form-check mb-2">
        <input class="form-check-input" type="checkbox" id="rp-ai-on" name="ai" value="1"<?php echo $aiOn ? ' checked' : ''; ?>>
        <label class="form-check-label" for="rp-ai-on"><?php echo __('Allow AI suggestions'); ?></label>
      </div>
      <button type="submit" class="btn btn-primary"><?php echo __('Save'); ?></button>
    </form>
  </div>
</section>

<section class="card mb-4" aria-labelledby="rp-term-form">
  <h2 class="card-header h5" id="rp-term-form"><?php echo $edit ? __('Edit term') : __('Add a term'); ?></h2>
  <div class="card-body">
    <form method="post" action="<?php echo $action; ?>">
      <?php echo $csrf; ?><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?php echo (int) ($edit->id ?? 0); ?>">
      <div class="row g-2">
        <div class="col-md-5">
          <label for="rp-term" class="form-label"><?php echo __('Word or phrase'); ?></label>
          <input id="rp-term" name="term" class="form-control" required maxlength="255" value="<?php echo $h($edit->term ?? ''); ?>" aria-describedby="rp-term-help">
          <div id="rp-term-help" class="form-text"><?php echo __('Matches whole words, any letter case. End with * to match word endings, for example handicap*.'); ?></div>
        </div>
        <div class="col-md-2">
          <label for="rp-language" class="form-label"><?php echo __('Language code'); ?></label>
          <input id="rp-language" name="language" class="form-control" value="<?php echo $h($edit->language ?? 'en'); ?>">
        </div>
        <div class="col-md-3">
          <label for="rp-cat" class="form-label"><?php echo __('Category'); ?></label>
          <input id="rp-cat" name="category" class="form-control" value="<?php echo $h($edit->category ?? ''); ?>">
        </div>
        <div class="col-md-2">
          <label for="rp-sev" class="form-label"><?php echo __('Severity'); ?></label>
          <select id="rp-sev" name="severity" class="form-select">
            <?php foreach (['low', 'medium', 'high'] as $s) { ?><option value="<?php echo $s; ?>"<?php echo $s === ($edit->severity ?? 'medium') ? ' selected' : ''; ?>><?php echo $h(__(ucfirst($s))); ?></option><?php } ?>
          </select>
        </div>
        <div class="col-md-6">
          <label for="rp-expl" class="form-label"><?php echo __('Why it is flagged'); ?></label>
          <textarea id="rp-expl" name="explanation" class="form-control" rows="3"><?php echo $h($edit->explanation ?? ''); ?></textarea>
        </div>
        <div class="col-md-6">
          <label for="rp-alt" class="form-label"><?php echo __('Alternatives (one per line)'); ?></label>
          <textarea id="rp-alt" name="alternatives" class="form-control" rows="3"><?php echo $h($edit->alternatives ?? ''); ?></textarea>
        </div>
        <div class="col-12">
          <label for="rp-src" class="form-label"><?php echo __('Source of the guidance'); ?></label>
          <input id="rp-src" name="source_citation" class="form-control" value="<?php echo $h($edit->source_citation ?? ''); ?>">
        </div>
      </div>
      <button type="submit" class="btn btn-primary mt-3"><?php echo __('Save term'); ?></button>
      <?php if ($edit) { ?><a class="btn btn-link mt-3" href="<?php echo $action; ?>"><?php echo __('Cancel'); ?></a><?php } ?>
    </form>
  </div>
</section>

<h2 class="h5"><?php echo __('Terms'); ?></h2>
<p><?php echo __('The starter list is a small starting point, not an authoritative list. Review it with the communities concerned and with subject experts. Changes take effect at the next scan.'); ?></p>
<div class="table-responsive">
<table class="table table-bordered table-sm">
  <thead><tr><th scope="col"><?php echo __('Term'); ?></th><th scope="col"><?php echo __('Language'); ?></th><th scope="col"><?php echo __('Category'); ?></th><th scope="col"><?php echo __('Severity'); ?></th><th scope="col"><?php echo __('List'); ?></th><th scope="col"><?php echo __('Source'); ?></th><th scope="col"><?php echo __('Actions'); ?></th></tr></thead>
  <tbody>
  <?php foreach ($sf_data->getRaw('terms') as $t) { ?>
    <tr<?php echo $t->is_active ? '' : ' class="text-muted"'; ?>>
      <td><?php echo $h($t->term); ?><?php echo $t->is_active ? '' : ' ('.$h(__('inactive')).')'; ?></td>
      <td><?php echo $h($t->language); ?></td>
      <td><?php echo $h($t->category); ?></td>
      <td><?php echo $h(__(ucfirst($t->severity))); ?></td>
      <td><?php echo $h($t->pack); ?></td>
      <td class="small"><?php echo $h($t->source_citation); ?></td>
      <td>
        <a class="btn btn-sm btn-outline-primary" href="<?php echo $action.'?edit='.(int) $t->id; ?>"><?php echo __('Edit'); ?><span class="visually-hidden"> <?php echo $h($t->term); ?></span></a>
        <form method="post" action="<?php echo $action; ?>" class="d-inline">
          <?php echo $csrf; ?><input type="hidden" name="do" value="toggle"><input type="hidden" name="id" value="<?php echo (int) $t->id; ?>"><input type="hidden" name="active" value="<?php echo $t->is_active ? 0 : 1; ?>">
          <button type="submit" class="btn btn-sm btn-outline-secondary"><?php echo $t->is_active ? __('Switch off') : __('Switch on'); ?><span class="visually-hidden"> <?php echo $h($t->term); ?></span></button>
        </form>
      </td>
    </tr>
  <?php } ?>
  </tbody>
</table>
</div>
