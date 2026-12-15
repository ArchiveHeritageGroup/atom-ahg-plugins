<?php use_helper('Date') ?>

<div class="container-fluid px-4 py-3">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0"><i class="fas fa-chart-bar me-2"></i>Usage Statistics</h1>
        <div class="d-flex gap-2">
            <?php $statRepos = $sf_data->getRaw('repositories'); if (count($statRepos)): ?>
            <div class="dropdown">
                <button class="btn btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="fas fa-university me-1"></i>By institution
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <?php foreach ($statRepos as $r): ?>
                    <li><a class="dropdown-item" href="<?php echo url_for(['module' => 'statistics', 'action' => 'repository', 'id' => $r->id]) ?>?start=<?php echo urlencode($startDate) ?>&amp;end=<?php echo urlencode($endDate) ?>"><?php echo esc_entities($r->name) ?></a></li>
                    <?php endforeach ?>
                </ul>
            </div>
            <?php endif ?>
            <a href="<?php echo url_for(['module' => 'statistics', 'action' => 'downloads']) ?>?start=<?php echo urlencode($startDate) ?>&amp;end=<?php echo urlencode($endDate) ?>" class="btn btn-outline-secondary">
                <i class="fas fa-file-download me-1"></i>Downloads
            </a>
            <a href="<?php echo url_for("statistics/export?type=views&start={$startDate}&end={$endDate}") ?>" class="btn btn-outline-secondary">
                <i class="fas fa-download me-1"></i>Export CSV
            </a>
            <a href="<?php echo url_for('statistics/admin') ?>" class="btn btn-outline-primary">
                <i class="fas fa-cog me-1"></i>Settings
            </a>
        </div>
    </div>

    <!-- Date Filter -->
    <div class="card mb-4">
        <div class="card-body py-2">
            <form method="get" class="row g-3 align-items-center">
                <div class="col-auto">
                    <label class="form-label mb-0">Period:</label>
                </div>
                <div class="col-auto">
                    <input type="date" name="start" class="form-control form-control-sm" value="<?php echo $startDate ?>">
                </div>
                <div class="col-auto">to</div>
                <div class="col-auto">
                    <input type="date" name="end" class="form-control form-control-sm" value="<?php echo $endDate ?>">
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-sm btn-primary">Apply</button>
                </div>
                <div class="col-auto">
                    <a href="<?php echo url_for('statistics/dashboard?start=' . date('Y-m-d', strtotime('-7 days')) . '&end=' . date('Y-m-d')) ?>" class="btn btn-sm btn-outline-secondary">7 days</a>
                    <a href="<?php echo url_for('statistics/dashboard?start=' . date('Y-m-d', strtotime('-30 days')) . '&end=' . date('Y-m-d')) ?>" class="btn btn-sm btn-outline-secondary">30 days</a>
                    <a href="<?php echo url_for('statistics/dashboard?start=' . date('Y-m-d', strtotime('-90 days')) . '&end=' . date('Y-m-d')) ?>" class="btn btn-sm btn-outline-secondary">90 days</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card bg-primary text-white h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-subtitle mb-1 text-white-50">Total Views</h6>
                            <h2 class="card-title mb-0"><?php echo number_format($stats['total_views']) ?></h2>
                        </div>
                        <i class="fas fa-eye fa-2x opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-success text-white h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-subtitle mb-1 text-white-50">Downloads</h6>
                            <h2 class="card-title mb-0"><?php echo number_format($stats['total_downloads']) ?></h2>
                        </div>
                        <i class="fas fa-download fa-2x opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-info text-white h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-subtitle mb-1 text-white-50">Unique Visitors</h6>
                            <h2 class="card-title mb-0"><?php echo number_format($stats['unique_visitors']) ?></h2>
                        </div>
                        <i class="fas fa-users fa-2x opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-secondary text-white h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="card-subtitle mb-1 text-white-50">Countries</h6>
                            <h2 class="card-title mb-0"><?php echo number_format($stats['countries']) ?></h2>
                        </div>
                        <i class="fas fa-globe fa-2x opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Charts Row -->
    <div class="row mb-4">
        <div class="col-lg-8">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="fas fa-chart-line me-2"></i>Views Over Time</h5>
                    <a href="<?php echo url_for("statistics/views?start={$startDate}&end={$endDate}") ?>" class="btn btn-sm btn-outline-secondary">Details</a>
                </div>
                <div class="card-body">
                    <canvas id="viewsChart" height="250"></canvas>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="fas fa-globe me-2"></i>Top Countries</h5>
                    <a href="<?php echo url_for("statistics/geographic?start={$startDate}&end={$endDate}") ?>" class="btn btn-sm btn-outline-secondary">All</a>
                </div>
                <div class="card-body p-0">
                    <div class="list-group list-group-flush">
                        <?php foreach ($geoStats as $geo): ?>
                            <div class="list-group-item d-flex justify-content-between align-items-center">
                                <span>
                                    <?php echo esc_entities($geo->country_name ?? $geo->country_code ?? 'Unknown') ?>
                                </span>
                                <span class="badge bg-primary rounded-pill"><?php echo number_format($geo->total) ?></span>
                            </div>
                        <?php endforeach ?>
                        <?php if (empty($geoStats)): ?>
                            <div class="list-group-item text-muted text-center">No geographic data</div>
                        <?php endif ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Top Items Row -->
    <div class="row">
        <div class="col-lg-6 mb-4">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="fas fa-trophy me-2"></i>Top Viewed Items</h5>
                    <a href="<?php echo url_for("statistics/topItems?type=view&start={$startDate}&end={$endDate}") ?>" class="btn btn-sm btn-outline-secondary">View All</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>#</th>
                                    <th>Title</th>
                                    <th class="text-end">Views</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($topItems as $idx => $item): ?>
                                    <tr>
                                        <td><?php echo $idx + 1 ?></td>
                                        <td>
                                            <?php if ($item->slug): ?>
                                                <a href="<?php echo url_for(['slug' => $item->slug, 'module' => 'informationobject']) ?>" target="_blank">
                                                    <?php echo esc_entities(mb_substr($item->title ?? "#{$item->object_id}", 0, 40)) ?>
                                                </a>
                                            <?php else: ?>
                                                <?php echo esc_entities(mb_substr($item->title ?? "#{$item->object_id}", 0, 40)) ?>
                                            <?php endif ?>
                                        </td>
                                        <td class="text-end"><?php echo number_format($item->total) ?></td>
                                    </tr>
                                <?php endforeach ?>
                                <?php if (empty($topItems)): ?>
                                    <tr><td colspan="3" class="text-center text-muted">No data</td></tr>
                                <?php endif ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-6 mb-4">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="fas fa-download me-2"></i>Top Downloads</h5>
                    <a href="<?php echo url_for("statistics/topItems?type=download&start={$startDate}&end={$endDate}") ?>" class="btn btn-sm btn-outline-secondary">View All</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>#</th>
                                    <th>Title</th>
                                    <th class="text-end">Downloads</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($topDownloads as $idx => $item): ?>
                                    <tr>
                                        <td><?php echo $idx + 1 ?></td>
                                        <td>
                                            <?php if ($item->slug): ?>
                                                <a href="<?php echo url_for(['slug' => $item->slug, 'module' => 'informationobject']) ?>" target="_blank">
                                                    <?php echo esc_entities(mb_substr($item->title ?? "#{$item->object_id}", 0, 40)) ?>
                                                </a>
                                            <?php else: ?>
                                                <?php echo esc_entities(mb_substr($item->title ?? "#{$item->object_id}", 0, 40)) ?>
                                            <?php endif ?>
                                        </td>
                                        <td class="text-end"><?php echo number_format($item->total) ?></td>
                                    </tr>
                                <?php endforeach ?>
                                <?php if (empty($topDownloads)): ?>
                                    <tr><td colspan="3" class="text-center text-muted">No data</td></tr>
                                <?php endif ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="/plugins/ahgCorePlugin/web/js/vendor/chart.min.js"></script>
<script <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>>
document.addEventListener('DOMContentLoaded', function() {
    const viewsData = <?php echo json_encode($viewsData) ?>;

    if (viewsData.length > 0) {
        const ctx = document.getElementById('viewsChart').getContext('2d');
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: viewsData.map(d => d.period),
                datasets: [{
                    label: 'Total Views',
                    data: viewsData.map(d => d.total),
                    borderColor: 'rgb(13, 110, 253)',
                    backgroundColor: 'rgba(13, 110, 253, 0.1)',
                    fill: true,
                    tension: 0.3
                }, {
                    label: 'Unique Visitors',
                    data: viewsData.map(d => d.unique_visitors),
                    borderColor: 'rgb(25, 135, 84)',
                    backgroundColor: 'rgba(25, 135, 84, 0.1)',
                    fill: true,
                    tension: 0.3
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' }
                },
                scales: {
                    y: { beginAtZero: true }
                }
            }
        });
    }
});
</script>
