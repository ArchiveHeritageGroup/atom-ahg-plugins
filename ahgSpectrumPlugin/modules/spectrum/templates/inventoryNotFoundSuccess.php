<?php decorate_with('layout_1col') ?>
<?php foreach (['items', 'repositories', 'selectedRepository'] as $v) { $$v = $sf_data->getRaw($v); } ?>
<?php slot('title') ?>
  <h1><i class="fas fa-circle-question me-2" aria-hidden="true"></i><?php echo __('Objects not found') ?></h1>
  <p class="lead mb-0"><?php echo __('Objects whose latest inventory check was "not found". Finding one in a later round takes it off this list.') ?></p>
<?php end_slot() ?>

<p><a href="<?php echo url_for(['module' => 'spectrum', 'action' => 'inventory']) ?>"><i class="fas fa-arrow-left me-1" aria-hidden="true"></i><?php echo __('Inventory rounds') ?></a></p>
<?php $action = 'inventoryNotFound'; include __DIR__.'/_repositoryFilter.php'; ?>

<?php if (!$items): ?>
<div class="alert alert-success"><?php echo __('Nothing is marked not found.') ?></div>
<?php else: ?>
<table class="table table-sm table-hover align-middle">
  <caption class="visually-hidden"><?php echo __('Objects not found, latest first') ?></caption>
  <thead><tr>
    <th scope="col"><?php echo __('Object') ?></th><th scope="col"><?php echo __('Round') ?></th><th scope="col"><?php echo __('Checked') ?></th><th scope="col"><?php echo __('Note') ?></th>
  </tr></thead>
  <tbody>
    <?php foreach ($items as $c): ?>
    <tr>
      <td><?php if ($c->identifier): ?><strong><?php echo esc_specialchars((string) $c->identifier) ?></strong> <?php endif ?>
        <?php if ($c->slug): ?><a href="<?php echo url_for(['module' => 'spectrum', 'action' => 'workflow', 'slug' => $c->slug, 'procedure_type' => 'inventory_control']) ?>"><?php echo esc_specialchars((string) ($c->title ?: $c->slug)) ?></a><?php else: ?><?php echo esc_specialchars((string) $c->title) ?><?php endif ?></td>
      <td><a href="<?php echo url_for(['module' => 'spectrum', 'action' => 'inventoryRound', 'id' => $c->round_id]) ?>"><?php echo esc_specialchars((string) $c->round_name) ?></a></td>
      <td class="text-nowrap"><small><?php echo esc_specialchars((string) $c->checked_at) ?></small></td>
      <td><?php echo esc_specialchars((string) $c->check_note) ?></td>
    </tr>
    <?php endforeach ?>
  </tbody>
</table>
<?php endif ?>
