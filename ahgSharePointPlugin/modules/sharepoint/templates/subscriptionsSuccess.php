<?php
use AtomExtensions\SharePoint\Repositories\SharePointSubscriptionRepository as SubRepo;

$groups = $sf_data->getRaw('groups');
$title = __('SharePoint webhook subscriptions');
$stateClass = ['expired' => 'danger', 'due' => 'warning text-dark', 'ok' => 'success'];
?>
<h1><?php echo $title ?></h1>

<p class="lead text-muted"><?php echo __('Two subscriptions per ingest-enabled drive: driveItem (content) + list (metadata, including retention labels).') ?></p>
<p class="text-muted small"><?php echo __('Graph subscriptions last a few days. The renew task picks up any that expire within 12 hours; a drive whose subscriptions have expired receives no changes until they are renewed or recreated.') ?></p>

<?php if (!$groups): ?>
    <div class="alert alert-info">
        <?php echo __('No subscriptions yet. Run') ?>
        <code>php symfony sharepoint:subscribe --drive=&lt;id&gt;</code>
        <?php echo __('to create them.') ?>
    </div>
<?php else: ?>
    <?php foreach ($groups as $g): ?>
    <section class="mb-4" aria-labelledby="sp-sub-drive-<?php echo (int) $g['drive_id'] ?>">
        <h2 class="h5" id="sp-sub-drive-<?php echo (int) $g['drive_id'] ?>">
            <?php echo esc_entities(($g['site'] ?? '?').' / '.($g['drive'] ?? __('Drive %1%', ['%1%' => (int) $g['drive_id']]))) ?>
            <?php if ($g['tenant']): ?><small class="text-muted">(<?php echo esc_entities($g['tenant']) ?>)</small><?php endif ?>
        </h2>
        <table class="table table-sm table-striped align-middle">
            <thead>
                <tr>
                    <th scope="col"><?php echo __('Resource') ?></th>
                    <th scope="col"><?php echo __('Status') ?></th>
                    <th scope="col"><?php echo __('Time to expiry') ?></th>
                    <th scope="col"><?php echo __('Expires') ?></th>
                    <th scope="col"><?php echo __('Last renewed') ?></th>
                    <th scope="col"><?php echo __('Subscription ID') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($g['subscriptions'] as $sub): ?>
                <tr>
                    <td><code><?php echo esc_entities($sub['resource']) ?></code></td>
                    <td>
                        <?php $cls = 'active' === $sub['status'] ? 'success' : ('error' === $sub['status'] ? 'danger' : 'secondary') ?>
                        <span class="badge bg-<?php echo $cls ?>"><?php echo esc_entities($sub['status']) ?></span>
                    </td>
                    <td>
                        <span class="badge bg-<?php echo $stateClass[$sub['state']] ?>">
                        <?php echo $sub['seconds_left'] <= 0
                            ? __('expired %1% ago', ['%1%' => SubRepo::duration((int) $sub['seconds_left'])])
                            : __('in %1%', ['%1%' => SubRepo::duration((int) $sub['seconds_left'])]) ?>
                        </span>
                        <?php if ('due' === $sub['state']): ?><span class="small text-muted"><?php echo __('due for renewal') ?></span><?php endif ?>
                    </td>
                    <td class="small"><?php echo esc_entities($sub['expires_at']) ?></td>
                    <td class="small"><?php echo esc_entities($sub['last_renewed_at'] ?? '-') ?></td>
                    <td class="small text-muted"><?php echo esc_entities($sub['subscription_id']) ?></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </section>
    <?php endforeach ?>
<?php endif ?>
