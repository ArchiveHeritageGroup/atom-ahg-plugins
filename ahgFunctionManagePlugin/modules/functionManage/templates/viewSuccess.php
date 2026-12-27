<?php decorate_with('layout_1col.php'); ?>

<?php slot('title'); ?>
  <div class="multiline-header d-flex flex-column mb-3">
    <h1 class="mb-0" aria-describedby="heading-label">
      <?php echo __('View function'); ?>
    </h1>
    <span class="small" id="heading-label">
      <?php echo esc_specialchars($func['authorizedFormOfName'] ?: __('Untitled')); ?>
    </span>
  </div>
<?php end_slot(); ?>

<div class="section border-bottom" id="identityArea">

  <h2 class="h5 mb-0 atom-section-header d-flex p-3 border-bottom text-primary"><?php echo __('Identity area'); ?></h2>

  <?php echo render_show(__('Type'), render_value_inline($func['typeName'])); ?>
  <?php echo render_show(__('Authorized form of name'), render_value_inline($func['authorizedFormOfName'])); ?>
  <?php
    $rawFuncNames = $sf_data->getRaw('func');
    $parallelNames = $rawFuncNames['parallelNames'] ?? [];
    $otherNames = $rawFuncNames['otherNames'] ?? [];
  ?>
  <?php if (!empty($parallelNames)) { ?>
    <?php echo render_show(__('Parallel form(s) of name'), render_value_inline(implode('; ', $parallelNames))); ?>
  <?php } ?>
  <?php if (!empty($otherNames)) { ?>
    <?php echo render_show(__('Other form(s) of name'), render_value_inline(implode('; ', $otherNames))); ?>
  <?php } ?>
  <?php echo render_show(__('Classification'), render_value_inline($func['classification'])); ?>
  <?php echo render_show(__('Dates'), render_value_inline($func['dates'])); ?>
  <?php echo render_show(__('Description'), render_value($func['description'])); ?>

</div>

<div class="section border-bottom" id="contextArea">

  <h2 class="h5 mb-0 atom-section-header d-flex p-3 border-bottom text-primary"><?php echo __('Context area'); ?></h2>

  <?php echo render_show(__('History'), render_value($func['history'])); ?>
  <?php echo render_show(__('Legislation'), render_value($func['legislation'])); ?>

</div>

<?php
  $rawFunc = $sf_data->getRaw('func');
  $relatedActors = $rawFunc['relatedActors'] ?? [];
  $relatedFunctions = $rawFunc['relatedFunctions'] ?? [];
  $relatedResources = $rawFunc['relatedResources'] ?? [];
?>
<?php if (!empty($relatedActors) || !empty($relatedFunctions) || !empty($relatedResources) || $canEdit) { ?>
<div class="section border-bottom" id="relationshipsArea">

  <h2 class="h5 mb-0 atom-section-header d-flex p-3 border-bottom text-primary"><?php echo __('Relationships area'); ?></h2>

  <?php
    // Laid out as base AtoM's ISDF page does: one field per relationship with
    // the related record, its category (functions only), nature and dates.
    $relDates = static fn ($rel) => render_value_inline(Qubit::renderDateStartEnd($rel->relationDate ?? null, $rel->start_date ?? null, $rel->end_date ?? null));
    $relField = static function ($label, array $subs) {
        $html = '<div class="field '.render_b5_show_field_css_classes().'">'.render_b5_show_label($label)
            .'<div class="'.render_b5_show_value_css_classes().'">';
        foreach ($subs as $subLabel => $value) {
            $html .= render_show($subLabel, $value, ['isSubField' => true]);
        }

        return $html.'</div></div>';
    };
  ?>

  <?php foreach ($relatedFunctions as $rel) { ?>
    <?php
      $label = $rel->name ?: __('Untitled');
      $subs = [__('Authorized form of name') => $rel->slug ? link_to(esc_specialchars($label), '@function_view_override?slug=' . $rel->slug) : render_value_inline($label)];
      $subs[__('Category of relationship')] = render_value_inline($rel->typeName ?? '');
      $subs[__('Description of relationship')] = render_value($rel->relationDescription ?? '');
      $subs[__('Dates of relationship')] = $relDates($rel);
      echo $relField(__('Related function'), $subs);
    ?>
  <?php } ?>

  <?php foreach ($relatedActors as $rel) { ?>
    <?php
      // agentsForFunction() shape: name, slug, description, date_text.
      $subs = [__('Authorized form of name') => $rel->slug ? link_to(esc_specialchars($rel->name ?: __('Untitled')), '@actor_view_override?slug=' . $rel->slug) : render_value_inline($rel->name)];
      if (null !== $rel->description) {
          $subs[__('Nature of relationship')] = render_value($rel->description);
      }
      $subs[__('Dates of the relationship')] = render_value_inline(Qubit::renderDateStartEnd($rel->date_text ?? null, $rel->start_date ?? null, $rel->end_date ?? null));
      echo $relField(__('Related authority record'), $subs);
    ?>
  <?php } ?>

  <?php foreach ($relatedResources as $rel) { ?>
    <?php
      $label = $rel->title ?: ($rel->identifier ?: __('Untitled'));
      $subs = [__('Title') => $rel->slug ? link_to(esc_specialchars($label), '/' . $rel->slug) : render_value_inline($label)];
      $subs[__('Identifier')] = render_value_inline($rel->identifier ?? '');
      if (null !== $rel->relationDescription) {
          $subs[__('Nature of relationship')] = render_value($rel->relationDescription);
      }
      $subs[__('Dates of the relationship')] = $relDates($rel);
      echo $relField(__('Related resource'), $subs);
    ?>
  <?php } ?>

  <?php if ($canEdit) { ?>
    <form method="post" action="<?php echo url_for('@function_agents?slug=' . $func['slug']); ?>" class="row g-2 align-items-end p-3">
      <?php echo class_exists('\\AtomFramework\\Services\\CsrfService') ? \AtomFramework\Services\CsrfService::renderHiddenField() : ''; ?>
      <div class="col-md-4"><label class="form-label small" for="fa-actor"><?php echo __('Link an agent (authorised name or slug)'); ?></label>
        <input name="actor" id="fa-actor" class="form-control form-control-sm" required></div>
      <div class="col-md-2"><label class="form-label small" for="fa-start"><?php echo __('From (YYYY-MM-DD)'); ?></label>
        <input name="start_date" id="fa-start" class="form-control form-control-sm" pattern="\d{4}(-\d{2}(-\d{2})?)?"></div>
      <div class="col-md-2"><label class="form-label small" for="fa-end"><?php echo __('To (YYYY-MM-DD)'); ?></label>
        <input name="end_date" id="fa-end" class="form-control form-control-sm" pattern="\d{4}(-\d{2}(-\d{2})?)?"></div>
      <div class="col-md-2"><label class="form-label small" for="fa-desc"><?php echo __('Nature of relationship'); ?></label>
        <input name="description" id="fa-desc" class="form-control form-control-sm"></div>
      <div class="col-md-2"><button type="submit" name="do" value="link" class="btn btn-sm atom-btn-outline-light"><?php echo __('Link agent'); ?></button></div>
    </form>
    <?php foreach ($relatedActors as $rel) { ?>
      <form method="post" action="<?php echo url_for('@function_agents?slug=' . $func['slug']); ?>" class="d-inline ms-3">
        <?php echo class_exists('\\AtomFramework\\Services\\CsrfService') ? \AtomFramework\Services\CsrfService::renderHiddenField() : ''; ?>
        <input type="hidden" name="relation_id" value="<?php echo (int) $rel->relation_id; ?>">
        <button type="submit" name="do" value="unlink" class="btn btn-sm atom-btn-outline-danger"><?php echo __('Remove link to %1%', ['%1%' => esc_specialchars($rel->name ?: __('Untitled'))]); ?></button>
      </form>
    <?php } ?>
  <?php } ?>

</div>
<?php } ?>

<?php
  $rawRecords = $sf_data->getRaw('records');
  $rawPositions = $sf_data->getRaw('positions');
  $rawMandates = $sf_data->getRaw('mandates');
?>
<?php if (!empty($rawRecords)) { ?>
<div class="section border-bottom" id="functionRecordsArea">
  <h2 class="h5 mb-0 atom-section-header d-flex p-3 border-bottom text-primary"><?php echo __('Records'); ?></h2>
  <?php foreach ($rawRecords as $r) { ?>
    <?php
      $label = $r->title ?: ($r->identifier ?: __('Untitled'));
      $value = $r->slug ? link_to(esc_specialchars($label), '/' . $r->slug) : esc_specialchars($label);
      if ($r->identifier) {
          $value .= ' <span class="text-muted">' . esc_specialchars($r->identifier) . '</span>';
      }
      $via = ['related' => __('Related resource'), 'fileplan' => __('Declared under the file plan'), 'both' => __('Related resource; declared under the file plan')][$r->via] ?? '';
    ?>
    <?php echo render_show($via, $value); ?>
  <?php } ?>
</div>
<?php } ?>

<?php if (!empty($rawPositions)) { ?>
<div class="section border-bottom" id="filePlanArea">
  <h2 class="h5 mb-0 atom-section-header d-flex p-3 border-bottom text-primary"><?php echo __('File plan and retention'); ?></h2>
  <?php foreach ($rawPositions as $p) { ?>
    <?php
      $value = implode(' &rsaquo; ', array_map(fn ($n) => '<code>' . esc_specialchars($n->code) . '</code> ' . esc_specialchars($n->title), $p['breadcrumb']));
      if (empty($p['direct'])) {
          $value .= ' <span class="text-muted small">(' . __('through the class above') . ')</span>';
      }
      $r = $p['retention'];
      if ($showRetention && ($r['retention_period'] || $r['disposal_action'] || $r['schedule'] || $r['disposal_class'])) {
          $rule = trim(($r['retention_period'] ?? '') . ($r['disposal_action'] ? ' (' . $r['disposal_action'] . ')' : ''));
          if ($r['disposal_class']) {
              $rule .= '; ' . __('disposal class') . ' ' . $r['disposal_class'];
          }
          if ($r['schedule']) {
              $rule .= '; ' . __('retention schedule') . ' ' . $r['schedule']['code'] . ' ' . $r['schedule']['title']
                  . ' (' . $r['schedule']['active_period_years'] . '+' . $r['schedule']['dormant_period_years'] . ' ' . __('years') . ', ' . $r['schedule']['disposal_action'] . ')';
          }
          $value .= '<br><span class="small">' . __('Retention rule') . ': ' . esc_specialchars($rule) . '</span>';
      }
    ?>
    <?php echo render_show(__('File plan class'), $value); ?>
  <?php } ?>
</div>
<?php } ?>

<?php $mandatesOn = class_exists('\\AhgMandate\\Services\\MandateService'); ?>
<?php if (!empty($rawMandates) || ($mandatesOn && $canEdit)) { ?>
<div class="section border-bottom" id="functionMandatesArea">
  <h2 class="h5 mb-0 atom-section-header d-flex p-3 border-bottom text-primary"><?php echo __('Mandates'); ?></h2>
  <?php foreach ($rawMandates as $m) { ?>
    <?php
      $value = link_to(esc_specialchars($m->title), '@mandate_view?id=' . (int) $m->mandate_id);
      $dates = trim(($m->start_date ?: '') . ($m->end_date ? ' - ' . $m->end_date : ''));
      if ($dates) {
          $value .= ' <span class="text-muted">(' . esc_specialchars($dates) . ')</span>';
      }
    ?>
    <?php echo render_show(__('Governed by'), $value); ?>
  <?php } ?>
  <?php if ($mandatesOn && $canEdit) { ?>
    <p class="p-3 mb-0"><a class="btn btn-sm atom-btn-outline-light" href="<?php echo url_for('@mandate_link') . '?object_id=' . (int) $func['id']; ?>"><?php echo __('Link a mandate'); ?></a></p>
  <?php } ?>
</div>
<?php } ?>

<div class="section" id="controlArea">

  <h2 class="h5 mb-0 atom-section-header d-flex p-3 border-bottom text-primary"><?php echo __('Control area'); ?></h2>

  <?php echo render_show(__('Description identifier'), render_value_inline($func['descriptionIdentifier'])); ?>
  <?php echo render_show(__('Institution identifier'), render_value_inline($func['institutionIdentifier'])); ?>
  <?php echo render_show(__('Rules and/or conventions used'), render_value($func['rules'])); ?>
  <?php if (!empty($func['maintenanceNotes'])) { ?>
    <?php echo render_show(__('Maintenance notes'), render_value($func['maintenanceNotes'])); ?>
  <?php } ?>
  <?php echo render_show(__('Status'), render_value_inline($func['descriptionStatusName'])); ?>
  <?php echo render_show(__('Level of detail'), render_value_inline($func['descriptionDetailName'])); ?>
  <?php echo render_show(__('Dates of creation, revision and deletion'), render_value($func['revisionHistory'])); ?>
  <?php echo render_show(__('Sources'), render_value($func['sources'])); ?>

</div>

<?php slot('after-content'); ?>
  <ul class="actions mb-3 nav gap-2">
    <?php if ($canEdit) { ?>
      <li><?php echo link_to(__('Edit'), '@function_edit_override?slug=' . $func['slug'], ['class' => 'btn atom-btn-outline-light']); ?></li>
    <?php } ?>
    <?php if ($canDelete) { ?>
      <li><?php echo link_to(__('Delete'), '@function_delete_override?slug=' . $func['slug'], ['class' => 'btn atom-btn-outline-danger']); ?></li>
    <?php } ?>
    <?php if ($canCreate) { ?>
      <li><?php echo link_to(__('Add new'), '@function_add_override', ['class' => 'btn atom-btn-outline-light']); ?></li>
    <?php } ?>
    <li><?php echo link_to(__('RiC-O export'), '@function_ric?slug=' . $func['slug'], ['class' => 'btn atom-btn-outline-light']); ?></li>
    <li><?php echo link_to(__('Return to function list'), '@function_browse_override', ['class' => 'btn atom-btn-outline-light']); ?></li>
  </ul>
<?php end_slot(); ?>
