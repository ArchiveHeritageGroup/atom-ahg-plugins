<?php decorate_with('layout_1col') ?>
<?php $rounds = $sf_data->getRaw('rounds'); ?>
<?php slot('title') ?>
  <h1><i class="fas fa-clipboard-list me-2" aria-hidden="true"></i><?php echo __('Inventory rounds') ?></h1>
  <p class="lead mb-0"><?php echo __('Count the collection, and mark what was found and what was not.') ?></p>
<?php end_slot() ?>

<p>
  <a href="<?php echo url_for(['module' => 'spectrum', 'action' => 'dashboard']) ?>"><i class="fas fa-arrow-left me-1" aria-hidden="true"></i><?php echo __('Collections procedures dashboard') ?></a>
  <a class="btn btn-sm btn-outline-danger ms-3" href="<?php echo url_for(['module' => 'spectrum', 'action' => 'inventoryNotFound']) ?>"><i class="fas fa-circle-question me-1" aria-hidden="true"></i><?php echo __('Objects not found') ?></a>
</p>

<?php if ($rounds): ?>
<table class="table table-sm table-hover align-middle">
  <caption class="visually-hidden"><?php echo __('Inventory rounds, open first') ?></caption>
  <thead><tr>
    <th scope="col"><?php echo __('Round') ?></th><th scope="col"><?php echo __('Scope') ?></th><th scope="col"><?php echo __('Started') ?></th>
    <th scope="col"><?php echo __('Closed') ?></th><th scope="col"><?php echo __('Found') ?></th><th scope="col"><?php echo __('Not found') ?></th>
  </tr></thead>
  <tbody>
    <?php foreach ($rounds as $r): ?>
    <tr>
      <td><a href="<?php echo url_for(['module' => 'spectrum', 'action' => 'inventoryRound', 'id' => $r->id]) ?>"><?php echo esc_specialchars((string) $r->name) ?></a>
        <?php if ('open' === $r->status): ?><span class="badge bg-success ms-1"><?php echo __('open') ?></span><?php endif ?></td>
      <td><?php echo esc_specialchars((string) $r->scope) ?></td>
      <td><?php echo esc_specialchars((string) $r->started_on) ?></td>
      <td><?php echo esc_specialchars((string) $r->closed_on) ?></td>
      <td><?php echo (int) $r->found_count ?></td>
      <td><?php if ((int) $r->not_found_count): ?><span class="badge bg-danger"><?php echo (int) $r->not_found_count ?></span><?php else: ?>0<?php endif ?></td>
    </tr>
    <?php endforeach ?>
  </tbody>
</table>
<?php else: ?>
<div class="alert alert-info"><?php echo __('No inventory round yet.') ?></div>
<?php endif ?>

<h2 class="h5 mt-4"><?php echo __('Start a round') ?></h2>
<form method="post" class="row g-2" action="<?php echo url_for(['module' => 'spectrum', 'action' => 'inventory']) ?>">
  <input type="hidden" name="_ahg_csrf_token" value="<?php echo htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES) ?>">
  <div class="col-md-4"><label class="form-label" for="r_name"><?php echo __('Name') ?> <span class="text-danger" aria-hidden="true">*</span></label><input class="form-control" id="r_name" name="name" required aria-required="true" maxlength="255"></div>
  <div class="col-md-4"><label class="form-label" for="r_scope"><?php echo __('Scope') ?></label><input class="form-control" id="r_scope" name="scope" maxlength="255"></div>
  <div class="col-md-2"><label class="form-label" for="r_start"><?php echo __('Started on') ?></label><input class="form-control" id="r_start" name="started_on" type="date" value="<?php echo date('Y-m-d') ?>"></div>
  <div class="col-md-12"><label class="form-label" for="r_note"><?php echo __('Note') ?></label><textarea class="form-control" id="r_note" name="round_note" rows="2"></textarea></div>
  <div class="col-12"><button type="submit" class="btn btn-primary"><?php echo __('Start round') ?></button></div>
</form>
