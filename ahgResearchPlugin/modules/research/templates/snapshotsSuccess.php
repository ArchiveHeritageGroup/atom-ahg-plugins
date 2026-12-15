<?php decorate_with('layout_2col') ?>
<?php slot('sidebar') ?>
<?php include_partial('research/researchSidebar', ['active' => $sidebarActive, 'unreadNotifications' => $unreadNotifications ?? 0]) ?>
<?php end_slot() ?>
<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?php echo url_for(['module' => 'research', 'action' => 'dashboard']); ?>">Research</a></li>
        <li class="breadcrumb-item"><a href="<?php echo url_for(['module' => 'research', 'action' => 'viewProject', 'id' => $project->id]); ?>"><?php echo htmlspecialchars($project->title); ?></a></li>
        <li class="breadcrumb-item active">Snapshots</li>
    </ol>
</nav>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h2">Snapshots</h1>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createSnapshotModal"><i class="fas fa-camera me-1"></i> Create Snapshot</button>
</div>

<?php if (empty($snapshots)): ?>
    <div class="alert alert-info">No snapshots yet. Create one to freeze the current state of a collection.</div>
<?php else: ?>
<div class="table-responsive">
    <table class="table table-hover">
        <thead><tr><th>Title</th><th>Items</th><th>Hash</th><th>Status</th><th>Created</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($snapshots as $s): ?>
            <tr>
                <td><a href="<?php echo url_for(['module' => 'research', 'action' => 'viewSnapshot', 'id' => $s->id]); ?>"><?php echo htmlspecialchars($s->title); ?></a></td>
                <td><?php echo (int) $s->item_count; ?></td>
                <td><code class="small"><?php echo substr($s->hash_sha256 ?? '', 0, 12); ?>...</code></td>
                <td><span class="badge bg-<?php echo $s->status === 'active' ? 'success' : 'secondary'; ?>"><?php echo ucfirst($s->status); ?></span></td>
                <td><?php echo $s->created_at; ?></td>
                <td><a href="<?php echo url_for(['module' => 'research', 'action' => 'viewSnapshot', 'id' => $s->id]); ?>" class="btn btn-sm btn-outline-primary">View</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php if (count($snapshots) > 1): ?>
<form method="get" action="<?php echo url_for(['module' => 'research', 'action' => 'compareSnapshots']); ?>" class="row g-2 align-items-end mt-2">
    <div class="col-auto">
        <label class="form-label small mb-0" for="snapshot_a"><?php echo __('Compare'); ?></label>
        <select name="snapshot_a" id="snapshot_a" class="form-select form-select-sm">
            <?php foreach ($snapshots as $i => $s): ?><option value="<?php echo (int) $s->id; ?>"<?php echo 1 === $i ? ' selected' : ''; ?>><?php echo htmlspecialchars($s->title); ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="col-auto">
        <label class="form-label small mb-0" for="snapshot_b"><?php echo __('with'); ?></label>
        <select name="snapshot_b" id="snapshot_b" class="form-select form-select-sm">
            <?php foreach ($snapshots as $i => $s): ?><option value="<?php echo (int) $s->id; ?>"<?php echo 0 === $i ? ' selected' : ''; ?>><?php echo htmlspecialchars($s->title); ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="col-auto"><button type="submit" class="btn btn-sm btn-outline-primary"><i class="fas fa-code-compare me-1"></i><?php echo __('Compare snapshots'); ?></button></div>
</form>
<?php endif; ?>
<?php endif; ?>

<div class="modal fade" id="createSnapshotModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" action="<?php echo url_for(['module' => 'research', 'action' => 'createSnapshot', 'project_id' => $project->id]); ?>">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title">Create Snapshot</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <div class="mb-3"><label class="form-label">Title</label><input type="text" name="title" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="3"></textarea></div>
                    <div class="mb-3"><label class="form-label">Collection (optional - freezes collection)</label><select name="collection_id" id="snapshotCollectionId"></select></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Create</button></div>
            </div>
        </form>
    </div>
</div>

<link href="/plugins/ahgCorePlugin/web/css/vendor/tom-select.bootstrap5.min.css" rel="stylesheet">
<script src="/plugins/ahgCorePlugin/web/js/vendor/tom-select.complete.min.js" <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>></script>
<script <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>>
document.addEventListener('DOMContentLoaded', function() {
    var tsInit = false;
    document.getElementById('createSnapshotModal').addEventListener('shown.bs.modal', function() {
        if (!tsInit) {
            new TomSelect('#snapshotCollectionId', {
                valueField: 'id',
                labelField: 'title',
                searchField: ['title', 'identifier'],
                placeholder: 'Type to search archival descriptions...',
                loadThrottle: 300,
                maxItems: 1,
                load: function(query, callback) {
                    if (!query.length || query.length < 2) return callback();
                    fetch('/index.php/research/ajax/search-items?q=' + encodeURIComponent(query))
                        .then(function(r) { return r.json(); })
                        .then(function(j) { callback(j.items || []); })
                        .catch(function() { callback(); });
                },
                render: {
                    option: function(data, escape) {
                        var html = '<div class="py-1"><span class="fw-semibold">' + escape(data.title || 'Untitled') + '</span>';
                        if (data.identifier) html += ' <small class="text-muted">(' + escape(data.identifier) + ')</small>';
                        return html + '</div>';
                    },
                    item: function(data, escape) {
                        return '<div>' + escape(data.title || 'Untitled') + '</div>';
                    },
                    no_results: function() { return '<div class="no-results">No descriptions found</div>'; }
                }
            });
            tsInit = true;
        }
    });
});
</script>
