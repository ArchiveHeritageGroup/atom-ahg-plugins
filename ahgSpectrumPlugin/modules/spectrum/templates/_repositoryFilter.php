<?php // Repository filter for the procedure lists. Expects $action, $repositories and $selectedRepository. ?>
<form method="get" class="row g-2 align-items-end mb-3 d-print-none" action="<?php echo url_for(['module' => 'spectrum', 'action' => $action]) ?>">
  <div class="col-auto">
    <label class="form-label" for="repository"><?php echo __('Repository') ?></label>
    <select class="form-select form-select-sm" id="repository" name="repository">
      <option value=""><?php echo __('All repositories') ?></option>
      <?php foreach ($repositories as $repo): ?>
      <option value="<?php echo (int) $repo->id ?>"<?php echo (string) $repo->id === (string) $selectedRepository ? ' selected' : '' ?>><?php echo esc_specialchars((string) $repo->authorized_form_of_name) ?></option>
      <?php endforeach ?>
    </select>
  </div>
  <div class="col-auto"><button type="submit" class="btn btn-sm btn-outline-secondary"><?php echo __('Filter') ?></button></div>
</form>
