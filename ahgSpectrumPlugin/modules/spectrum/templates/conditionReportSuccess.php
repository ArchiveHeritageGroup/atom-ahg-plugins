<?php
  // Raw values: every value below is printed through esc_specialchars, so the escaped
  // copies Symfony hands the template would come out escaped twice (&amp;amp;).
  $resource = $sf_data->getRaw('resource');
  $conditionData = $sf_data->getRaw('conditionData');
?>
<h1 class="h3 mb-4"><i class="fas fa-heartbeat me-2"></i><?php echo __('Condition Report'); ?></h1>

<?php if (!empty($resource)): ?>
  <p class="text-muted"><?php echo esc_specialchars($resource->title ?? $resource->slug ?? ''); ?></p>
<?php endif; ?>

<?php if (!empty($conditionData)): ?>
  <div class="card">
    <div class="card-body">
      <dl class="row mb-0">
        <dt class="col-sm-3"><?php echo __('Check date'); ?></dt>
        <dd class="col-sm-9"><?php echo esc_specialchars((string) ($conditionData->check_date ?? '-')); ?></dd>
        <dt class="col-sm-3"><?php echo __('Condition'); ?></dt>
        <?php
          // spectrum_condition_check has no condition_grade, condition or notes column; the
          // page read those and always showed "-". The check screens write these columns.
          $condition = (string) ($conditionData->overall_condition ?: $conditionData->condition_rating ?: '');
          $conditionNote = (string) ($conditionData->condition_note ?: $conditionData->condition_description ?: $conditionData->condition_notes ?: '');
        ?>
        <dd class="col-sm-9"><?php echo esc_specialchars('' !== $condition ? ucfirst($condition) : '-'); ?></dd>
        <?php if ('' !== trim($conditionNote)): ?>
          <dt class="col-sm-3"><?php echo __('Notes'); ?></dt>
          <dd class="col-sm-9"><?php echo nl2br(esc_specialchars($conditionNote)); ?></dd>
        <?php endif; ?>
        <?php $recommended = trim((string) ($conditionData->recommended_treatment ?? '') ?: (string) ($conditionData->recommendations ?? '')); ?>
        <?php if ('' !== $recommended): ?>
          <dt class="col-sm-3"><?php echo __('Recommended treatment'); ?></dt>
          <dd class="col-sm-9"><?php echo nl2br(esc_specialchars($recommended)); ?></dd>
          <?php if (!empty($conditionData->treatment_priority)): ?>
            <dt class="col-sm-3"><?php echo __('Priority'); ?></dt>
            <dd class="col-sm-9"><?php echo esc_specialchars((string) $conditionData->treatment_priority); ?></dd>
          <?php endif; ?>
        <?php endif; ?>
      </dl>
      <?php if ('' !== $recommended && $sf_user->isAuthenticated()): ?>
        <a class="btn btn-primary mt-3" href="<?php echo url_for(['module' => 'spectrum', 'action' => 'procedureRecord', 'slug' => $resource->slug, 'type' => 'conservation', 'from_check' => $conditionData->id]); ?>">
          <i class="fas fa-tools me-1" aria-hidden="true"></i><?php echo __('Start conservation treatment'); ?>
        </a>
      <?php endif; ?>
    </div>
  </div>
<?php else: ?>
  <div class="alert alert-secondary">
    <i class="fas fa-info-circle me-2"></i><?php echo __('No condition check has been recorded for this object yet.'); ?>
  </div>
<?php endif; ?>
