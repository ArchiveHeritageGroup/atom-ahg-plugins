<?php decorate_with('layout_1col') ?>
<?php $round = $sf_data->getRaw('round'); $checks = $sf_data->getRaw('checks'); ?>
<?php $csrf = htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES); ?>
<?php $url = url_for(['module' => 'spectrum', 'action' => 'inventoryRound', 'id' => $round->id]); ?>
<?php $found = count(array_filter($checks, fn ($c) => 'found' === $c->result)); ?>
<?php slot('title') ?>
  <h1><i class="fas fa-clipboard-list me-2" aria-hidden="true"></i><?php echo esc_specialchars((string) $round->name) ?></h1>
  <p class="lead mb-0"><?php echo esc_specialchars(trim($round->scope.' - '.__('started %1%', ['%1%' => $round->started_on]), ' -')) ?>
    <?php if ('closed' === $round->status): ?><span class="badge bg-secondary"><?php echo __('closed %1%', ['%1%' => esc_specialchars((string) $round->closed_on)]) ?></span><?php endif ?></p>
<?php end_slot() ?>

<p><a href="<?php echo url_for(['module' => 'spectrum', 'action' => 'inventory']) ?>"><i class="fas fa-arrow-left me-1" aria-hidden="true"></i><?php echo __('Inventory rounds') ?></a></p>
<p><?php echo __('%1% found, %2% not found.', ['%1%' => $found, '%2%' => count($checks) - $found]) ?></p>

<?php if ('open' === $round->status): ?>
<form method="post" class="card card-body mb-4" action="<?php echo $url ?>">
  <input type="hidden" name="_ahg_csrf_token" value="<?php echo $csrf ?>">
  <div class="row g-2 align-items-end">
    <div class="col-md-4">
      <label class="form-label" for="code"><?php echo __('Scan or type the object number, item barcode or slug') ?></label>
      <input class="form-control form-control-lg" id="code" name="code" required aria-required="true" autofocus autocomplete="off">
    </div>
    <div class="col-md-3"><label class="form-label" for="location_found"><?php echo __('Where it was') ?></label><input class="form-control" id="location_found" name="location_found" maxlength="255"></div>
    <div class="col-md-3"><label class="form-label" for="check_note"><?php echo __('Note') ?></label><input class="form-control" id="check_note" name="check_note"></div>
    <div class="col-md-2 d-grid gap-1">
      <button type="submit" name="form_action" value="found" class="btn btn-success"><?php echo __('Found') ?></button>
      <button type="submit" name="form_action" value="not_found" class="btn btn-outline-danger"><?php echo __('Not found') ?></button>
    </div>
  </div>
  <small class="text-muted mt-2"><?php echo __('A scanner that ends with Enter marks the item found. Checking the same item again in this round replaces the earlier check.') ?></small>
</form>
<?php endif ?>

<?php if ($checks): ?>
<table class="table table-sm table-hover align-middle">
  <caption class="visually-hidden"><?php echo __('Checks in this round, not found first') ?></caption>
  <thead><tr>
    <th scope="col"><?php echo __('Result') ?></th><th scope="col"><?php echo __('Object') ?></th><th scope="col"><?php echo __('Where it was') ?></th>
    <th scope="col"><?php echo __('Note') ?></th><th scope="col"><?php echo __('Checked') ?></th><th scope="col"><span class="visually-hidden"><?php echo __('Actions') ?></span></th>
  </tr></thead>
  <tbody>
    <?php foreach ($checks as $c): ?>
    <tr>
      <td><span class="badge <?php echo 'found' === $c->result ? 'bg-success' : 'bg-danger' ?>"><?php echo 'found' === $c->result ? __('Found') : __('Not found') ?></span></td>
      <td><?php if ($c->identifier): ?><strong><?php echo esc_specialchars((string) $c->identifier) ?></strong> <?php endif ?>
        <?php if ($c->slug): ?><a href="<?php echo url_for(['module' => 'spectrum', 'action' => 'workflow', 'slug' => $c->slug, 'procedure_type' => 'inventory_control']) ?>"><?php echo esc_specialchars((string) ($c->title ?: $c->slug)) ?></a><?php else: ?><?php echo esc_specialchars((string) $c->title) ?><?php endif ?></td>
      <td><?php echo esc_specialchars((string) $c->location_found) ?></td>
      <td><?php echo esc_specialchars((string) $c->check_note) ?></td>
      <td class="text-nowrap"><small><?php echo esc_specialchars((string) $c->checked_at) ?></small></td>
      <td class="text-end">
        <?php if ('open' === $round->status): ?>
        <form method="post" action="<?php echo $url ?>">
          <input type="hidden" name="_ahg_csrf_token" value="<?php echo $csrf ?>">
          <input type="hidden" name="check_id" value="<?php echo (int) $c->id ?>">
          <button type="submit" name="form_action" value="undo" class="btn btn-sm btn-outline-secondary"><?php echo __('Undo') ?><span class="visually-hidden"> <?php echo esc_specialchars((string) ($c->identifier ?: $c->title)) ?></span></button>
        </form>
        <?php endif ?>
      </td>
    </tr>
    <?php endforeach ?>
  </tbody>
</table>
<?php endif ?>

<form method="post" action="<?php echo $url ?>" class="mt-3">
  <input type="hidden" name="_ahg_csrf_token" value="<?php echo $csrf ?>">
  <?php if ('open' === $round->status): ?>
  <button type="submit" name="form_action" value="close" class="btn btn-outline-secondary"><?php echo __('Close round') ?></button>
  <?php else: ?>
  <button type="submit" name="form_action" value="reopen" class="btn btn-outline-secondary"><?php echo __('Reopen round') ?></button>
  <?php endif ?>
</form>
