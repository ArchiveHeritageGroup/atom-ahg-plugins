<?php
$counts = $sf_data->getRaw('counts');
$totals = $counts['totals'];
$syncLabels = ['ok' => __('Synced'), 'error' => __('Sync error'), 'in_progress' => __('Syncing'), 'never' => __('Never synced')];
$syncClass = ['ok' => 'success', 'error' => 'danger', 'in_progress' => 'info', 'never' => 'secondary'];
$tile = function (string $label, $value, string $href, string $hint = '') {
    return '<div class="col-sm-6 col-lg-3"><a class="card h-100 text-decoration-none" href="'.$href.'"><div class="card-body">'
        .'<div class="text-muted small">'.esc_entities($label).'</div>'
        .'<div class="fs-2 fw-bold">'.(int) $value.'</div>'
        .($hint !== '' ? '<div class="small text-muted">'.esc_entities($hint).'</div>' : '')
        .'</div></a></div>';
};
?>
<h1><?php echo __('SharePoint') ?></h1>

<p><?php echo __('One-way integration: SharePoint document libraries are ingested into AtoM.') ?></p>

<h2 class="h5"><?php echo __('Overview') ?></h2>
<div class="row g-3 mb-4">
    <?php echo $tile(__('Tenants'), $totals['tenants'], url_for(['module' => 'sharepoint', 'action' => 'tenants']),
        __('%1% active, %2% disabled', ['%1%' => (int) ($totals['tenants_by_status']['active'] ?? 0), '%2%' => (int) ($totals['tenants_by_status']['disabled'] ?? 0)])) ?>
    <?php echo $tile(__('Drives'), $totals['drives'], url_for(['module' => 'sharepoint', 'action' => 'drives']),
        __('%1% enabled for ingest', ['%1%' => (int) $totals['ingest_enabled']])) ?>
    <?php echo $tile(__('Drives with sync errors'), $totals['sync']['error'], url_for(['module' => 'sharepoint', 'action' => 'drives']),
        __('%1% never synced', ['%1%' => (int) $totals['sync']['never']])) ?>
    <?php echo $tile(__('Active webhook subscriptions'), $counts['subscriptions']['active'], url_for(['module' => 'sharepoint', 'action' => 'subscriptions']),
        __('%1% expire within 24 hours', ['%1%' => (int) $counts['subscriptions']['expiring_24h']])) ?>
</div>

<?php if ($counts['tenants']): ?>
<h2 class="h5"><?php echo __('By tenant') ?></h2>
<div class="table-responsive mb-4">
<table class="table table-sm align-middle">
    <caption class="visually-hidden"><?php echo __('Drives and sync state per tenant') ?></caption>
    <thead>
        <tr>
            <th scope="col"><?php echo __('Tenant') ?></th>
            <th scope="col"><?php echo __('Status') ?></th>
            <th scope="col" class="text-end"><?php echo __('Drives') ?></th>
            <th scope="col" class="text-end"><?php echo __('Ingest enabled') ?></th>
            <?php foreach ($syncLabels as $label): ?>
                <th scope="col" class="text-end"><?php echo $label ?></th>
            <?php endforeach ?>
            <th scope="col"><?php echo __('Last token') ?></th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($counts['tenants'] as $t): ?>
        <tr>
            <th scope="row"><a href="<?php echo url_for(['module' => 'sharepoint', 'action' => 'tenantEdit', 'id' => $t['id']]) ?>"><?php echo esc_entities($t['name']) ?></a></th>
            <td>
                <span class="badge bg-<?php echo 'active' === $t['status'] ? 'success' : ('error' === $t['status'] ? 'danger' : 'secondary') ?>"><?php echo esc_entities(__($t['status'])) ?></span>
                <?php if ($t['has_error']): ?><span class="badge bg-danger"><?php echo __('last call failed') ?></span><?php endif ?>
            </td>
            <td class="text-end"><?php echo (int) $t['drives'] ?></td>
            <td class="text-end"><?php echo (int) $t['ingest_enabled'] ?></td>
            <?php foreach (array_keys($syncLabels) as $k): ?>
                <td class="text-end"><?php echo $t['sync'][$k] ? '<span class="badge bg-'.$syncClass[$k].'">'.(int) $t['sync'][$k].'</span>' : '0' ?></td>
            <?php endforeach ?>
            <td class="small"><?php echo esc_entities($t['last_token_at'] ?? __('never')) ?></td>
        </tr>
    <?php endforeach ?>
    </tbody>
</table>
</div>
<?php endif ?>

<div class="list-group" data-ahg-style="max-width: 40rem">
    <a class="list-group-item list-group-item-action" href="<?php echo url_for(['module' => 'sharepoint', 'action' => 'tenants']) ?>"><?php echo __('Tenants') ?></a>
    <a class="list-group-item list-group-item-action" href="<?php echo url_for(['module' => 'sharepoint', 'action' => 'drives']) ?>"><?php echo __('Drives') ?></a>
    <a class="list-group-item list-group-item-action" href="<?php echo url_for(['module' => 'sharepoint', 'action' => 'rules']) ?>"><?php echo __('Ingest rules') ?></a>
    <a class="list-group-item list-group-item-action" href="<?php echo url_for(['module' => 'sharepoint', 'action' => 'mappings']) ?>"><?php echo __('Mapping templates') ?></a>
    <a class="list-group-item list-group-item-action" href="<?php echo url_for(['module' => 'sharepoint', 'action' => 'userMappings']) ?>"><?php echo __('User mappings') ?></a>
    <a class="list-group-item list-group-item-action" href="<?php echo url_for(['module' => 'sharepoint', 'action' => 'events']) ?>"><?php echo __('Events') ?></a>
    <a class="list-group-item list-group-item-action" href="<?php echo url_for(['module' => 'sharepoint', 'action' => 'subscriptions']) ?>"><?php echo __('Webhook subscriptions') ?></a>
</div>
