<?php decorate_with('layout_1col') ?>
<?php foreach (['items', 'repositories', 'selectedRepository'] as $v) { $$v = $sf_data->getRaw($v); } ?>
<?php $spec = SpectrumProcedureRecordService::form('documentation_planning')['fields']; ?>
<?php slot('title') ?>
  <h1><i class="fas fa-list-check me-2" aria-hidden="true"></i><?php echo __('Documentation backlog') ?></h1>
  <p class="lead mb-0"><?php echo __('Open documentation work across the collection, highest priority and overdue first.') ?></p>
<?php end_slot() ?>

<p><a href="<?php echo url_for(['module' => 'spectrum', 'action' => 'dashboard']) ?>"><i class="fas fa-arrow-left me-1" aria-hidden="true"></i><?php echo __('Collections procedures dashboard') ?></a></p>
<?php $action = 'documentationBacklog'; include __DIR__.'/_repositoryFilter.php'; ?>

<?php if (!$items): ?>
<div class="alert alert-info"><?php echo __('No open documentation work. Plan it from an object\'s Documentation Planning procedure.') ?></div>
<?php else: ?>
<p><?php echo __('%1% open items, %2% overdue.', ['%1%' => count($items), '%2%' => count(array_filter($items, fn ($i) => (int) $i->overdue))]) ?></p>
<table class="table table-sm table-hover align-middle">
  <caption class="visually-hidden"><?php echo __('Open documentation plan items') ?></caption>
  <thead><tr>
    <th scope="col"><?php echo __('Priority') ?></th><th scope="col"><?php echo __('Target date') ?></th><th scope="col"><?php echo __('Object') ?></th>
    <th scope="col"><?php echo __('What needs doing') ?></th><th scope="col"><?php echo __('Assigned to') ?></th><th scope="col"><?php echo __('Status') ?></th>
  </tr></thead>
  <tbody>
    <?php foreach ($items as $i): ?>
    <tr>
      <td><span class="badge <?php echo ['high' => 'bg-danger', 'medium' => 'bg-warning text-dark', 'low' => 'bg-secondary'][$i->priority] ?? 'bg-secondary' ?>"><?php echo esc_specialchars(__($spec['priority'][3][$i->priority] ?? $i->priority)) ?></span></td>
      <td class="text-nowrap"><?php echo esc_specialchars((string) $i->target_date) ?><?php if ((int) $i->overdue): ?> <span class="badge bg-danger"><?php echo __('overdue') ?></span><?php endif ?></td>
      <td>
        <?php if ($i->identifier): ?><strong><?php echo esc_specialchars((string) $i->identifier) ?></strong> <?php endif ?>
        <?php if ($i->slug): ?><a href="<?php echo url_for(['module' => 'spectrum', 'action' => 'procedureRecord', 'slug' => $i->slug, 'type' => 'documentation_planning', 'id' => $i->id]) ?>"><?php echo esc_specialchars((string) ($i->title ?: $i->slug)) ?></a><?php else: ?><?php echo esc_specialchars((string) $i->title) ?><?php endif ?>
      </td>
      <td><?php echo esc_specialchars(__($spec['task'][3][$i->task] ?? $i->task)) ?><div class="small text-muted"><?php echo esc_specialchars(mb_strimwidth((string) $i->description, 0, 160, '...')) ?></div></td>
      <td><?php echo esc_specialchars((string) $i->assigned_to) ?></td>
      <td><?php echo esc_specialchars(__($spec['status'][3][$i->status] ?? $i->status)) ?></td>
    </tr>
    <?php endforeach ?>
  </tbody>
</table>
<?php endif ?>
