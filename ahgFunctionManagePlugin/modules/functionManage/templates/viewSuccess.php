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
<?php if (!empty($relatedActors) || !empty($relatedFunctions) || !empty($relatedResources)) { ?>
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
      $relatedName = ($rel->subject_id == $rawFunc['id']) ? $rel->object_name : $rel->subject_name;
      $relatedSlug = ($rel->subject_id == $rawFunc['id']) ? $rel->object_slug : $rel->subject_slug;
      $subs = [__('Authorized form of name') => $relatedSlug ? link_to(esc_specialchars($relatedName ?: __('Untitled')), '@actor_view_override?slug=' . $relatedSlug) : render_value_inline($relatedName)];
      if (null !== $rel->relationDescription) {
          $subs[__('Nature of relationship')] = render_value($rel->relationDescription);
      }
      $subs[__('Dates of the relationship')] = $relDates($rel);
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
    <li><?php echo link_to(__('Return to function list'), '@function_browse_override', ['class' => 'btn atom-btn-outline-light']); ?></li>
  </ul>
<?php end_slot(); ?>
