<?php decorate_with('layout_1col'); ?>

<?php slot('title'); ?>
<h1><i class="fas fa-tasks me-2"></i><?php echo __('Collections Procedures Workflow Dashboard'); ?></h1>
<?php end_slot(); ?>

<div class="row">
    <!-- Sidebar -->
    <div class="col-md-3">
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><?php echo __('Filter'); ?></h5>
            </div>
            <div class="card-body">
                <form method="get" action="">
                    <div class="mb-3">
                        <label class="form-label"><?php echo __('Repository'); ?></label>
                        <select name="repository" class="form-select">
                            <option value=""><?php echo __('All repositories'); ?></option>
                            <?php foreach ($repositories as $repo): ?>
                            <option value="<?php echo $repo->id; ?>" <?php echo $selectedRepository == $repo->id ? 'selected' : ''; ?>>
                                <?php echo esc_entities($repo->authorized_form_of_name); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-filter me-1"></i><?php echo __('Apply Filter'); ?>
                    </button>
                </form>
            </div>
        </div>
        
        <div class="card mb-4">
            <div class="card-header bg-success text-white">
                <h5 class="mb-0"><?php echo __('Quick Links'); ?></h5>
            </div>
            <div class="card-body">
                <a href="<?php echo url_for(['module' => 'spectrum', 'action' => 'myTasks']); ?>" class="btn btn-outline-primary w-100 mb-2">
                    <i class="fas fa-clipboard-list me-1"></i><?php echo __('My Tasks'); ?>
                    <?php
                    // Counted via the shared per-procedure helper so this tile,
                    // the admin-menu badge and the My Tasks page always agree.
                    if ($sf_user->isAuthenticated()) {
                        $taskCount = ahgSpectrumWorkflowService::countOpenTasksForUser(
                            (int) $sf_user->getAttribute('user_id')
                        );
                        if ($taskCount > 0) {
                            echo '<span class="badge bg-danger ms-1">' . $taskCount . '</span>';
                        }
                    }
                    ?>
                </a>
                <a href="<?php echo url_for(['module' => 'spectrum', 'action' => 'general']); ?>" class="btn btn-outline-info w-100 mb-2">
                    <i class="fas fa-building me-1"></i><?php echo __('General Procedures'); ?>
                </a>
                <a href="<?php echo url_for(['module' => 'spectrum', 'action' => 'dataQuality']); ?>" class="btn btn-outline-success w-100 mb-2">
                    <i class="fas fa-check-circle me-1"></i><?php echo __('Data Quality Dashboard'); ?>
                </a>
                <a href="<?php echo url_for('@spectrum_outcomes'); ?>" class="btn btn-outline-secondary w-100 mb-2">
                    <i class="fas fa-gavel me-1"></i><?php echo __('Outcome proposals'); ?>
                </a>
                <a href="<?php echo url_for('@spectrum_loan_dashboard'); ?>" class="btn btn-outline-secondary w-100 mb-2">
                    <i class="fas fa-exchange-alt me-1"></i><?php echo __('Loans'); ?>
                </a>
                <a href="<?php echo url_for(['module' => 'spectrum', 'action' => 'conditionAdmin']); ?>" class="btn btn-outline-secondary w-100 mb-2">
                    <i class="fas fa-clipboard-check me-1"></i><?php echo __('Condition checks'); ?>
                </a>
                <a href="<?php echo url_for(['module' => 'spectrum', 'action' => 'conditionRisk']); ?>" class="btn btn-outline-secondary w-100 mb-2">
                    <i class="fas fa-exclamation-triangle me-1"></i><?php echo __('Condition risk'); ?>
                </a>
                <a href="<?php echo url_for(['module' => 'spectrum', 'action' => 'inventory']); ?>" class="btn btn-outline-secondary w-100 mb-2">
                    <i class="fas fa-clipboard-list me-1" aria-hidden="true"></i><?php echo __('Inventory rounds'); ?>
                </a>
                <a href="<?php echo url_for(['module' => 'spectrum', 'action' => 'documentationBacklog']); ?>" class="btn btn-outline-secondary w-100 mb-2">
                    <i class="fas fa-list-check me-1" aria-hidden="true"></i><?php echo __('Documentation backlog'); ?>
                </a>
                <a href="<?php echo url_for(['module' => 'spectrum', 'action' => 'emergencyPlan']); ?>" class="btn btn-outline-danger w-100 mb-2">
                    <i class="fas fa-fire-extinguisher me-1" aria-hidden="true"></i><?php echo __('Emergency plan'); ?>
                </a>
            </div>
        </div>
        
        <div class="card">
            <div class="card-header"><h5 class="mb-0"><?php echo __('Status Legend'); ?></h5></div>
            <ul class="list-group list-group-flush small">
                <li class="list-group-item d-flex align-items-center py-1"><span class="badge bg-light text-dark me-2">&nbsp;</span> <?php echo __('Pending / Proposed / Requested'); ?></li>
                <li class="list-group-item d-flex align-items-center py-1"><span class="badge bg-info me-2">&nbsp;</span> <?php echo __('Received / Documented / Reported'); ?></li>
                <li class="list-group-item d-flex align-items-center py-1"><span class="badge bg-primary me-2">&nbsp;</span> <?php echo __('In Progress / Examining / Investigating'); ?></li>
                <li class="list-group-item d-flex align-items-center py-1"><span class="badge bg-warning text-dark me-2">&nbsp;</span> <?php echo __('Review / Under Review / Assessed'); ?></li>
                <li class="list-group-item d-flex align-items-center py-1"><span class="badge bg-cyan me-2" data-ahg-style="background-color: #17a2b8 !important;">&nbsp;</span> <?php echo __('Approved / Scheduled / Quoted'); ?></li>
                <li class="list-group-item d-flex align-items-center py-1"><span class="badge bg-success me-2">&nbsp;</span> <?php echo __('Completed / Resolved / Accessioned'); ?></li>
                <li class="list-group-item d-flex align-items-center py-1"><span class="badge bg-secondary me-2">&nbsp;</span> <?php echo __('Disposed / Closed'); ?></li>
            </ul>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="col-md-9">
        <!-- Overall Completion Card -->
        <div class="card mb-4 bg-info text-white">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-3 text-center">
                        <div class="rounded-circle bg-white text-info d-inline-flex align-items-center justify-content-center" data-ahg-style="width: 100px; height: 100px;">
                            <span class="h3 mb-0"><?php echo $overallCompletion['percentage']; ?>%</span>
                        </div>
                    </div>
                    <div class="col-md-9">
                        <h3><?php echo __('Overall Workflow Completion'); ?></h3>
                        <p class="mb-0"><?php echo $overallCompletion['completed']; ?> <?php echo __('of'); ?> <?php echo $overallCompletion['total']; ?> <?php echo __('procedures completed'); ?></p>
                        <div class="progress mt-2" data-ahg-style="height: 10px;">
                            <div class="progress-bar bg-white" data-ahg-style="width: <?php echo $overallCompletion['percentage']; ?>%"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Statistics Row -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card text-center">
                    <div class="card-body">
                        <h2 class="text-primary"><?php echo $workflowStats['total_objects']; ?></h2>
                        <small class="text-muted"><?php echo __('Total Objects'); ?></small>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card text-center">
                    <div class="card-body">
                        <h2 class="text-success"><?php echo $workflowStats['completed_procedures']; ?></h2>
                        <small class="text-muted"><?php echo __('Completed'); ?></small>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card text-center">
                    <div class="card-body">
                        <h2 class="text-warning"><?php echo $workflowStats['in_progress_procedures']; ?></h2>
                        <small class="text-muted"><?php echo __('In Progress'); ?></small>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card text-center">
                    <div class="card-body">
                        <h2 class="text-secondary"><?php echo $workflowStats['pending_procedures']; ?></h2>
                        <small class="text-muted"><?php echo __('Pending'); ?></small>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Procedure Status Overview -->
        <div class="card mb-4">
            <div class="card-header"><h5 class="mb-0"><?php echo __('Procedure Status Overview'); ?></h5></div>
            <div class="card-body">
                <?php if (empty($procedureStatusCounts)): ?>
                <p class="text-muted mb-0"><?php echo __('No workflow data yet. Start workflows from individual object pages.'); ?></p>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th><?php echo __('Procedure'); ?></th>
                                <th class="text-center"><?php echo __('Pending'); ?></th>
                                <th class="text-center"><?php echo __('In Progress'); ?></th>
                                <th class="text-center"><?php echo __('Completed'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($procedures as $procKey => $procDef): ?>
                            <?php $counts = $procedureStatusCounts[$procKey] ?? []; ?>
                            <tr>
                                <td><i class="<?php echo $procDef['icon'] ?? 'fa fa-circle'; ?> me-2"></i><?php echo $procDef['label']; ?></td>
                                <td class="text-center"><span class="badge bg-secondary"><?php echo $counts['pending'] ?? 0; ?></span></td>
                                <td class="text-center">
                                    <?php 
                                    $inProgress = 0;
                                    foreach ($counts as $state => $count) {
                                        if (!in_array($state, ['pending', 'completed', 'verified', 'closed', 'confirmed'])) {
                                            $inProgress += $count;
                                        }
                                    }
                                    ?>
                                    <span class="badge bg-primary"><?php echo $inProgress; ?></span>
                                </td>
                                <td class="text-center">
                                    <?php $completed = ($counts['completed'] ?? 0) + ($counts['verified'] ?? 0) + ($counts['closed'] ?? 0) + ($counts['confirmed'] ?? 0); ?>
                                    <span class="badge bg-success"><?php echo $completed; ?></span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
        
        <?php $renewals = $sf_data->getRaw('insuranceRenewals'); ?>
        <?php if (null !== $renewals): ?>
        <!-- Insurance renewals (#239) -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><?php echo __('Insurance renewals'); ?></h5>
                <?php $overdue = count(array_filter($renewals, fn ($r) => (int) $r->days_left < 0)); ?>
                <span>
                    <?php if ($overdue): ?><span class="badge bg-danger"><?php echo __('%1% overdue', ['%1%' => $overdue]); ?></span><?php endif; ?>
                    <span class="badge bg-secondary"><?php echo __('%1% due within 60 days or overdue', ['%1%' => count($renewals)]); ?></span>
                </span>
            </div>
            <div class="card-body">
                <?php if (!$renewals): ?>
                <p class="text-muted text-center mb-0"><em><?php echo __('No insurance or indemnity is due for renewal in the next 60 days.'); ?></em></p>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm table-hover">
                        <caption class="visually-hidden"><?php echo __('Insurance and indemnity due for renewal, soonest first'); ?></caption>
                        <thead>
                            <tr>
                                <th scope="col"><?php echo __('Due'); ?></th>
                                <th scope="col"><?php echo __('Object'); ?></th>
                                <th scope="col"><?php echo __('Cover'); ?></th>
                                <th scope="col"><?php echo __('Policy or scheme'); ?></th>
                                <th scope="col"><?php echo __('Insurer'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $cover = ['insurance' => __('Insurance'), 'indemnity' => __('Government indemnity'), 'self_insured' => __('Self-insured')]; ?>
                            <?php foreach ($renewals as $r): ?>
                            <?php $left = (int) $r->days_left; ?>
                            <tr>
                                <td class="text-nowrap">
                                    <?php echo esc_specialchars(substr((string) $r->due_date, 0, 10)); ?><br>
                                    <?php if ($left < 0): ?>
                                    <span class="badge bg-danger"><?php echo __('%1% days overdue', ['%1%' => -$left]); ?></span>
                                    <?php elseif (0 === $left): ?>
                                    <span class="badge bg-warning text-dark"><?php echo __('today'); ?></span>
                                    <?php else: ?>
                                    <small class="text-muted"><?php echo __('in %1% days', ['%1%' => $left]); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($r->slug): ?>
                                    <a href="<?php echo url_for(['module' => 'spectrum', 'action' => 'procedureRecord', 'slug' => $r->slug, 'type' => 'insurance', 'id' => $r->id]); ?>"><?php echo esc_specialchars((string) ($r->title ?: $r->slug)); ?></a>
                                    <?php else: ?>
                                    <?php echo esc_specialchars((string) ($r->title ?: '#'.$r->object_id)); ?>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_specialchars($cover[$r->cover_type] ?? (string) $r->cover_type); ?></td>
                                <td><?php echo esc_specialchars((string) ($r->policy_number ?: $r->indemnity_scheme ?: '')); ?></td>
                                <td><?php echo esc_specialchars((string) ($r->insurer ?? '')); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Recent Activity -->
        <div class="card">
            <div class="card-header"><h5 class="mb-0"><?php echo __('Recent Activity'); ?></h5></div>
            <div class="card-body">
                <?php if (empty($recentActivity)): ?>
                <p class="text-muted text-center mb-0"><em><?php echo __('No recent workflow activity.'); ?></em></p>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm table-hover">
                        <thead>
                            <tr>
                                <th><?php echo __('Date'); ?></th>
                                <th><?php echo __('Object'); ?></th>
                                <th><?php echo __('Procedure'); ?></th>
                                <th><?php echo __('Action'); ?></th>
                                <th><?php echo __('User'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentActivity as $activity): ?>
                            <tr>
                                <td><small><?php echo date('Y-m-d H:i', strtotime($activity->created_at)); ?></small></td>
                                <td>
                                    <a href="<?php echo url_for(['module' => 'museum', 'action' => 'index', 'slug' => $activity->slug]); ?>">
                                        <?php echo esc_entities($activity->object_title ?? $activity->slug); ?>
                                    </a>
                                </td>
                                <td><?php echo ucwords(str_replace('_', ' ', $activity->procedure_type)); ?></td>
                                <td>
                                    <span class="badge bg-secondary"><?php echo ucwords(str_replace('_', ' ', $activity->from_state)); ?></span>
                                    <i class="fas fa-arrow-right mx-1"></i>
                                    <span class="badge bg-primary"><?php echo ucwords(str_replace('_', ' ', $activity->to_state)); ?></span>
                                </td>
                                <td><small><?php echo esc_entities($activity->user_name ?? ''); ?></small></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
