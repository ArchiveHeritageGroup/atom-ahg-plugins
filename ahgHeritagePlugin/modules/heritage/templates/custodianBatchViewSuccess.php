<?php
decorate_with('layout_2col');
$job = $sf_data->getRaw('job'); // escaped once, on output
$items = $sf_data->getRaw('items');
$rows = [
    'Type' => $job->job_type,
    'Status' => ucfirst((string) $job->status),
    'Started by' => $job->username,
    'Created' => $job->created_at,
    'Started' => $job->started_at,
    'Completed' => $job->completed_at,
    'Items' => sprintf('%d of %d processed, %d successful, %d failed, %d skipped', $job->processed_items, $job->total_items, $job->successful_items, $job->failed_items, $job->skipped_items),
    'Message' => $job->progress_message,
    'Error' => $job->error_message,
];
$pages = (int) ceil($itemTotal / $perPage);
?>
<?php slot('title'); ?>
<h1 class="h3"><i class="fas fa-layer-group me-2" aria-hidden="true"></i><?php echo esc_specialchars($job->job_name ?: 'Job #'.$job->id); ?></h1>
<?php end_slot(); ?>

<?php slot('sidebar'); ?>
<?php include_partial('heritage/adminSidebar', ['active' => 'batch']); ?>
<?php end_slot(); ?>

<p><a href="<?php echo url_for(['module' => 'heritage', 'action' => 'custodianBatch']); ?>" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left me-1" aria-hidden="true"></i>Batch Operations</a></p>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <dl class="row mb-0">
            <?php foreach ($rows as $label => $value): ?>
            <?php if ('' === (string) $value) { continue; } ?>
            <dt class="col-sm-3"><?php echo $label; ?></dt>
            <dd class="col-sm-9"><?php echo esc_specialchars((string) $value); ?></dd>
            <?php endforeach; ?>
        </dl>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-transparent"><h2 class="h5 mb-0">Records (<?php echo number_format($itemTotal); ?>)</h2></div>
    <?php if (0 === count($items)): ?>
    <div class="card-body text-muted">No records are listed for this job.</div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table mb-0">
            <thead><tr><th scope="col">Record</th><th scope="col">Status</th><th scope="col">Processed</th><th scope="col">Error</th></tr></thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                <tr>
                    <td><?php $name = esc_specialchars((string) ($item->title ?: 'Record '.$item->object_id)); ?><?php if ($item->slug): ?><a href="<?php echo url_for(['module' => 'informationobject', 'slug' => $item->slug]); ?>"><?php echo $name; ?></a><?php else: ?><?php echo $name; ?><?php endif; ?></td>
                    <td><?php echo esc_specialchars(ucfirst((string) $item->status)); ?></td>
                    <td><?php echo esc_specialchars((string) $item->processed_at); ?></td>
                    <td><?php echo esc_specialchars((string) $item->error_message); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($pages > 1): ?>
    <div class="card-footer d-flex justify-content-between">
        <?php if ($page > 1): ?><a href="?page=<?php echo $page - 1; ?>">Previous</a><?php else: ?><span></span><?php endif; ?>
        <span>Page <?php echo $page; ?> of <?php echo $pages; ?></span>
        <?php if ($page < $pages): ?><a href="?page=<?php echo $page + 1; ?>">Next</a><?php else: ?><span></span><?php endif; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>
