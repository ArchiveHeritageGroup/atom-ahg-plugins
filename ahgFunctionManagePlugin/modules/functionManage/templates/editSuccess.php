<?php decorate_with('layout_1col.php'); ?>

<?php slot('title'); ?>
  <div class="multiline-header d-flex flex-column mb-3">
    <h1 class="mb-0" aria-describedby="heading-label">
      <?php echo $isNew ? __('Add new function') : __('Edit function'); ?>
    </h1>
    <?php if (!$isNew) { ?>
      <span class="small" id="heading-label">
        <?php echo esc_specialchars($func['authorizedFormOfName'] ?: __('Untitled')); ?>
      </span>
    <?php } ?>
  </div>
<?php end_slot(); ?>

<?php slot('content'); ?>

  <?php if (!empty($errors)) { ?>
    <div class="alert alert-danger">
      <ul class="mb-0">
        <?php foreach ($sf_data->getRaw('errors') as $error) { ?>
          <li><?php echo $error; ?></li>
        <?php } ?>
      </ul>
    </div>
  <?php } ?>

  <form method="post" action="<?php echo $isNew ? url_for('@function_add_override') : url_for('@function_edit_override?slug=' . $func['slug']); ?>" id="editForm">

    <?php echo $form->renderHiddenFields(); ?>

    <div class="accordion mb-3">

      <div class="accordion-item">
        <h2 class="accordion-header" id="identity-heading">
          <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#identity-collapse" aria-expanded="true" aria-controls="identity-collapse">
            <?php echo __('Identity area'); ?>
          </button>
        </h2>
        <div id="identity-collapse" class="accordion-collapse collapse show" aria-labelledby="identity-heading">
          <div class="accordion-body">

            <?php $rawTypes = $sf_data->getRaw('functionTypes'); ?>
            <div class="mb-3">
              <label for="typeId" class="form-label"><?php echo __('Type'); ?></label>
              <select class="form-select" id="typeId" name="typeId">
                <option value=""><?php echo __('- Select -'); ?></option>
                <?php foreach ($rawTypes as $type) { ?>
                  <option value="<?php echo $type->id; ?>"
                          <?php echo ($type->id == $func['typeId']) ? 'selected' : ''; ?>>
                    <?php echo esc_specialchars($type->name ?? __('Type %1%', ['%1%' => $type->id])); ?>
                  </option>
                <?php } ?>
              </select>
            </div>

            <div class="mb-3">
              <label for="authorizedFormOfName" class="form-label">
                <?php echo __('Authorized form of name'); ?>
                <span class="form-required" title="<?php echo __('This is a mandatory field.'); ?>">*</span>
              </label>
              <input type="text" class="form-control" id="authorizedFormOfName" name="authorizedFormOfName"
                     value="<?php echo esc_specialchars($func['authorizedFormOfName']); ?>" required>
            </div>

            <div class="mb-3">
              <label for="parallelNames" class="form-label"><?php echo __('Parallel form(s) of name'); ?></label>
              <textarea class="form-control" id="parallelNames" name="parallelNames" rows="2" aria-describedby="parallelNames-help"><?php echo esc_specialchars(implode("\n", (array) sfOutputEscaper::unescape($func['parallelNames'] ?? []))); ?></textarea>
              <div id="parallelNames-help" class="form-text"><?php echo __('One per line.'); ?></div>
            </div>

            <div class="mb-3">
              <label for="otherNames" class="form-label"><?php echo __('Other form(s) of name'); ?></label>
              <textarea class="form-control" id="otherNames" name="otherNames" rows="2" aria-describedby="otherNames-help"><?php echo esc_specialchars(implode("\n", (array) sfOutputEscaper::unescape($func['otherNames'] ?? []))); ?></textarea>
              <div id="otherNames-help" class="form-text"><?php echo __('One per line.'); ?></div>
            </div>

            <div class="mb-3">
              <label for="classification" class="form-label"><?php echo __('Classification'); ?></label>
              <input type="text" class="form-control" id="classification" name="classification"
                     value="<?php echo esc_specialchars($func['classification']); ?>">
            </div>

            <div class="mb-3">
              <label for="dates" class="form-label"><?php echo __('Dates'); ?></label>
              <input type="text" class="form-control" id="dates" name="dates"
                     value="<?php echo esc_specialchars($func['dates']); ?>">
            </div>

            <div class="mb-3">
              <label for="description" class="form-label"><?php echo __('Description'); ?></label>
              <textarea class="form-control" id="description" name="description" rows="4"><?php echo esc_specialchars($func['description']); ?></textarea>
            </div>

          </div>
        </div>
      </div>

      <div class="accordion-item">
        <h2 class="accordion-header" id="context-heading">
          <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#context-collapse" aria-expanded="false" aria-controls="context-collapse">
            <?php echo __('Context area'); ?>
          </button>
        </h2>
        <div id="context-collapse" class="accordion-collapse collapse" aria-labelledby="context-heading">
          <div class="accordion-body">

            <div class="mb-3">
              <label for="history" class="form-label"><?php echo __('History'); ?></label>
              <textarea class="form-control" id="history" name="history" rows="4"><?php echo esc_specialchars($func['history']); ?></textarea>
            </div>

            <div class="mb-3">
              <label for="legislation" class="form-label"><?php echo __('Legislation'); ?></label>
              <textarea class="form-control" id="legislation" name="legislation" rows="4"><?php echo esc_specialchars($func['legislation']); ?></textarea>
            </div>

          </div>
        </div>
      </div>

      <div class="accordion-item">
        <h2 class="accordion-header" id="control-heading">
          <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#control-collapse" aria-expanded="false" aria-controls="control-collapse">
            <?php echo __('Control area'); ?>
          </button>
        </h2>
        <div id="control-collapse" class="accordion-collapse collapse" aria-labelledby="control-heading">
          <div class="accordion-body">

            <div class="mb-3">
              <label for="descriptionIdentifier" class="form-label"><?php echo __('Description identifier'); ?></label>
              <input type="text" class="form-control" id="descriptionIdentifier" name="descriptionIdentifier"
                     value="<?php echo esc_specialchars($func['descriptionIdentifier']); ?>">
            </div>

            <div class="mb-3">
              <label for="institutionIdentifier" class="form-label"><?php echo __('Institution identifier'); ?></label>
              <textarea class="form-control" id="institutionIdentifier" name="institutionIdentifier" rows="2"><?php echo esc_specialchars($func['institutionIdentifier']); ?></textarea>
            </div>

            <div class="mb-3">
              <label for="rules" class="form-label"><?php echo __('Rules and/or conventions used'); ?></label>
              <textarea class="form-control" id="rules" name="rules" rows="3"><?php echo esc_specialchars($func['rules']); ?></textarea>
            </div>

            <div class="mb-3">
              <label for="maintenanceNotes" class="form-label"><?php echo __('Maintenance notes'); ?></label>
              <textarea class="form-control" id="maintenanceNotes" name="maintenanceNotes" rows="3"><?php echo esc_specialchars($func['maintenanceNotes'] ?? ''); ?></textarea>
            </div>

            <?php $rawStatuses = $sf_data->getRaw('descriptionStatuses'); ?>
            <div class="mb-3">
              <label for="descriptionStatusId" class="form-label"><?php echo __('Status'); ?></label>
              <select class="form-select" id="descriptionStatusId" name="descriptionStatusId">
                <option value=""><?php echo __('- Select -'); ?></option>
                <?php foreach ($rawStatuses as $status) { ?>
                  <option value="<?php echo $status->id; ?>"
                          <?php echo ($status->id == $func['descriptionStatusId']) ? 'selected' : ''; ?>>
                    <?php echo esc_specialchars($status->name ?? ''); ?>
                  </option>
                <?php } ?>
              </select>
            </div>

            <?php $rawDetails = $sf_data->getRaw('descriptionDetails'); ?>
            <div class="mb-3">
              <label for="descriptionDetailId" class="form-label"><?php echo __('Level of detail'); ?></label>
              <select class="form-select" id="descriptionDetailId" name="descriptionDetailId">
                <option value=""><?php echo __('- Select -'); ?></option>
                <?php foreach ($rawDetails as $detail) { ?>
                  <option value="<?php echo $detail->id; ?>"
                          <?php echo ($detail->id == $func['descriptionDetailId']) ? 'selected' : ''; ?>>
                    <?php echo esc_specialchars($detail->name ?? ''); ?>
                  </option>
                <?php } ?>
              </select>
            </div>

            <div class="mb-3">
              <label for="revisionHistory" class="form-label"><?php echo __('Dates of creation, revision and deletion'); ?></label>
              <textarea class="form-control" id="revisionHistory" name="revisionHistory" rows="3"><?php echo esc_specialchars($func['revisionHistory']); ?></textarea>
            </div>

            <div class="mb-3">
              <label for="sources" class="form-label"><?php echo __('Sources'); ?></label>
              <textarea class="form-control" id="sources" name="sources" rows="3"><?php echo esc_specialchars($func['sources']); ?></textarea>
            </div>

            <div class="mb-3">
              <label for="sourceStandard" class="form-label"><?php echo __('Source standard'); ?></label>
              <input type="text" class="form-control" id="sourceStandard" name="sourceStandard"
                     value="<?php echo esc_specialchars($func['sourceStandard']); ?>">
            </div>

          </div>
        </div>
      </div>

    </div>

    <ul class="actions mb-3 nav gap-2">
      <?php if (!$isNew) { ?>
        <li><?php echo link_to(__('Cancel'), '@function_view_override?slug=' . $func['slug'], ['class' => 'btn atom-btn-outline-light', 'role' => 'button']); ?></li>
        <li><input class="btn atom-btn-outline-success" type="submit" value="<?php echo __('Save'); ?>"></li>
      <?php } else { ?>
        <li><?php echo link_to(__('Cancel'), '@function_browse_override', ['class' => 'btn atom-btn-outline-light', 'role' => 'button']); ?></li>
        <li><input class="btn atom-btn-outline-success" type="submit" value="<?php echo __('Create'); ?>"></li>
      <?php } ?>
    </ul>

  </form>

  <?php if (!$isNew) { ?>
  <?php
    $rawFunc = $sf_data->getRaw('func');
    $relTypes = $sf_data->getRaw('isdfRelationTypes');
    $relAction = url_for('@function_relations?slug='.$rawFunc['slug']);
    $esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $year = static fn ($d) => $d ? (preg_match('/^(\d{4})-01-01$/', (string) $d, $m) ? $m[1] : (string) $d) : '';

    // One row per relation, in the shape the forms need.
    $rows = ['function' => [], 'agent' => [], 'resource' => []];
    foreach ($rawFunc['relatedFunctions'] ?? [] as $r) {
        $rows['function'][] = ['id' => $r->relationId, 'label' => $r->name, 'slug' => $r->slug, 'typeId' => $r->type_id,
            'description' => $r->relationDescription, 'date' => $r->relationDate, 'start' => $r->start_date, 'end' => $r->end_date];
    }
    foreach ($rawFunc['relatedActors'] ?? [] as $r) {
        $mine = ($r->subject_id == $rawFunc['id']);
        $rows['agent'][] = ['id' => $r->relation_id, 'label' => $mine ? $r->object_name : $r->subject_name, 'slug' => $mine ? $r->object_slug : $r->subject_slug,
            'typeId' => null, 'description' => $r->relationDescription, 'date' => $r->relationDate, 'start' => $r->start_date, 'end' => $r->end_date];
    }
    foreach ($rawFunc['relatedResources'] ?? [] as $r) {
        $rows['resource'][] = ['id' => $r->relationId, 'label' => $r->title ?: $r->identifier, 'slug' => $r->slug, 'typeId' => null,
            'description' => $r->relationDescription, 'date' => $r->relationDate, 'start' => $r->start_date, 'end' => $r->end_date];
    }

    $kinds = [
        'function' => ['heading' => __('Related functions'), 'target' => __('Function (slug or exact authorized form of name)'), 'description' => __('Description of relationship'), 'add' => __('Add related function')],
        'agent' => ['heading' => __('Related authority records'), 'target' => __('Authority record (slug or exact authorized form of name)'), 'description' => __('Nature of relationship'), 'add' => __('Add related authority record')],
        'resource' => ['heading' => __('Related resources'), 'target' => __('Archival description (slug or exact title)'), 'description' => __('Nature of relationship'), 'add' => __('Add related resource')],
    ];

    $fields = function (string $kind, string $prefix, array $row) use ($kinds, $relTypes, $esc, $year) {
        $html = '<div class="row g-2">';
        $html .= '<div class="col-md-6"><label class="form-label small" for="'.$prefix.'-target">'.$esc($kinds[$kind]['target']).'</label>'
            .'<input type="text" class="form-control form-control-sm" id="'.$prefix.'-target" name="target" required value="'.$esc($row['slug'] ?? '').'"></div>';
        if ('function' === $kind) {
            $html .= '<div class="col-md-6"><label class="form-label small" for="'.$prefix.'-type">'.$esc(__('Category of relationship')).'</label>'
                .'<select class="form-select form-select-sm" id="'.$prefix.'-type" name="type_id"><option value=""></option>';
            foreach ($relTypes as $t) {
                $html .= '<option value="'.(int) $t->id.'"'.((int) $t->id === (int) ($row['typeId'] ?? 0) ? ' selected' : '').'>'.$esc($t->name).'</option>';
            }
            $html .= '</select></div>';
        }
        $html .= '<div class="col-12"><label class="form-label small" for="'.$prefix.'-desc">'.$esc($kinds[$kind]['description']).'</label>'
            .'<textarea class="form-control form-control-sm" id="'.$prefix.'-desc" name="description" rows="2">'.$esc($row['description'] ?? '').'</textarea></div>';
        $html .= '<div class="col-md-4"><label class="form-label small" for="'.$prefix.'-date">'.$esc(__('Date')).'</label>'
            .'<input type="text" class="form-control form-control-sm" id="'.$prefix.'-date" name="date" value="'.$esc($row['date'] ?? '').'"></div>';
        $html .= '<div class="col-md-4"><label class="form-label small" for="'.$prefix.'-start">'.$esc(__('Start')).'</label>'
            .'<input type="text" class="form-control form-control-sm" id="'.$prefix.'-start" name="start_date" placeholder="YYYY" value="'.$esc($year($row['start'] ?? '')).'"></div>';
        $html .= '<div class="col-md-4"><label class="form-label small" for="'.$prefix.'-end">'.$esc(__('End')).'</label>'
            .'<input type="text" class="form-control form-control-sm" id="'.$prefix.'-end" name="end_date" placeholder="YYYY" value="'.$esc($year($row['end'] ?? '')).'"></div>';

        return $html.'</div>';
    };
  ?>
  <section class="mb-3" id="relationshipsArea" aria-labelledby="relationships-heading">
    <h2 class="h5" id="relationships-heading"><?php echo __('Relationships area'); ?></h2>
    <p class="form-text"><?php echo __('Each relationship is saved on its own, with its own Save or Delete button. Dates: a year (YYYY), YYYY-MM or YYYY-MM-DD; use the Date field for the date as it should be displayed.'); ?></p>

    <?php foreach ($kinds as $kind => $k) { ?>
      <div class="card mb-3">
        <div class="card-header"><h3 class="h6 mb-0"><?php echo $esc($k['heading']); ?></h3></div>
        <div class="card-body">
          <?php foreach ($rows[$kind] as $row) { $p = 'rel-'.$kind.'-'.(int) $row['id']; ?>
            <div class="border rounded p-2 mb-2">
              <p class="mb-1 fw-bold"><?php echo $esc($row['label'] ?: __('Untitled')); ?></p>
              <form method="post" action="<?php echo $relAction; ?>">
                <?php echo \AtomFramework\Services\CsrfService::renderHiddenField(); ?>
                <input type="hidden" name="kind" value="<?php echo $kind; ?>">
                <input type="hidden" name="relation_id" value="<?php echo (int) $row['id']; ?>">
                <?php echo $fields($kind, $p, $row); ?>
                <button type="submit" class="btn btn-sm atom-btn-outline-success mt-2"><?php echo __('Save'); ?></button>
              </form>
              <form method="post" action="<?php echo $relAction; ?>" class="mt-1">
                <?php echo \AtomFramework\Services\CsrfService::renderHiddenField(); ?>
                <input type="hidden" name="kind" value="<?php echo $kind; ?>">
                <input type="hidden" name="relation_id" value="<?php echo (int) $row['id']; ?>">
                <input type="hidden" name="do" value="delete">
                <button type="submit" class="btn btn-sm atom-btn-outline-danger"><?php echo __('Delete'); ?></button>
              </form>
            </div>
          <?php } ?>

          <form method="post" action="<?php echo $relAction; ?>" class="border-top pt-2">
            <?php echo \AtomFramework\Services\CsrfService::renderHiddenField(); ?>
            <input type="hidden" name="kind" value="<?php echo $kind; ?>">
            <?php echo $fields($kind, 'rel-'.$kind.'-new', []); ?>
            <button type="submit" class="btn btn-sm atom-btn-outline-light mt-2"><?php echo $esc($k['add']); ?></button>
          </form>
        </div>
      </div>
    <?php } ?>
  </section>
  <?php } ?>

<?php end_slot(); ?>
