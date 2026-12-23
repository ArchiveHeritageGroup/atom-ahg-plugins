<?php
decorate_with('layout_1col');
use Illuminate\Database\Capsule\Manager as DB;

// Evidence thumbnails. A nonced <style> element, not a style attribute: the
// nonce covers elements and never attributes, so an attribute is dropped
// wherever the enforcing CSP header is on and the image would render at its
// natural size, full width of the column.
echo ahg_style_block(
    '.ahg-evidence-thumb {'
    .' max-height: 140px; max-width: 220px; height: auto; width: auto;'
    .' border: 1px solid rgba(0,0,0,.15); border-radius: .25rem;'
    .' object-fit: contain; background: #fff; }'
);

// Get workflow config for current procedure
$workflowConfig = DB::table('spectrum_workflow_config')
    ->where('procedure_type', $procedureType)
    ->where('is_active', 1)
    ->first();

$configData = $workflowConfig ? json_decode($workflowConfig->config_json, true) : null;
$steps = $configData['steps'] ?? [];
$states = $configData['states'] ?? [];
$transitions = $configData['transitions'] ?? [];

// Get current state for this object/procedure
$currentState = DB::table('spectrum_workflow_state')
    ->where('record_id', $resource->id)
    ->where('procedure_type', $procedureType)
    ->first();

$currentStateName = $currentState->current_state ?? ($configData['initial_state'] ?? 'pending');

// Get workflow history
$history = DB::table('spectrum_workflow_history')
    ->where('record_id', $resource->id)
    ->where('procedure_type', $procedureType)
    ->orderBy('created_at', 'desc')
    ->limit(20)
    ->get();

// Get available transitions from current state
$availableTransitions = [];
foreach ($transitions as $transKey => $transDef) {
    if (in_array($currentStateName, $transDef['from'])) {
        $availableTransitions[$transKey] = $transDef;
    }
}

// Get users for assignment - use username since authorized_form_of_name is empty
$users = DB::table('user')
    ->whereNotNull('username')
    ->where('username', '!=', '')
    ->select('id', 'username', 'email')
    ->orderBy('username')
    ->get();

// Fallback: if no users found, try alternate query
if ($users->isEmpty()) {
    $users = DB::table('actor')
        ->join('actor_i18n', 'actor.id', '=', 'actor_i18n.id')
        ->join('user', 'actor.id', '=', 'user.id')
        ->where('actor_i18n.culture', 'en')
        ->whereNotNull('actor_i18n.authorized_form_of_name')
        ->select('user.id', 'actor_i18n.authorized_form_of_name')
        ->orderBy('actor_i18n.authorized_form_of_name')
        ->get();
}
?>

<?php slot('title'); ?>
<h1><?php echo __('Collections Procedures Workflow'); ?>: <?php echo esc_entities($resource->title ?? $resource->slug); ?></h1>
<?php end_slot(); ?>

<nav aria-label="breadcrumb" class="mb-3">
  <ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="<?php echo url_for('@homepage'); ?>"><?php echo __('Home'); ?></a></li>
    <li class="breadcrumb-item"><a href="<?php echo url_for(['module' => 'informationobject', 'action' => 'index', 'slug' => $resource->slug]); ?>"><?php echo esc_entities($resource->title ?? $resource->slug); ?></a></li>
    <li class="breadcrumb-item"><a href="<?php echo url_for(['module' => 'spectrum', 'action' => 'index', 'slug' => $resource->slug]); ?>"><?php echo __('Collections Procedures'); ?></a></li>
    <li class="breadcrumb-item active"><?php echo __('Workflow'); ?></li>
  </ol>
</nav>

<div class="row">
    <div class="col-md-3">
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><?php echo __('Procedures'); ?></h5>
            </div>
            <ul class="list-group list-group-flush">
                <?php foreach ($procedures as $procId => $procDef): ?>
                <?php $isActive = $procedureType === $procId; ?>
                <li class="list-group-item <?php echo $isActive ? 'active' : ''; ?>">
                    <a href="<?php echo url_for(['module' => 'spectrum', 'action' => 'workflow', 'slug' => $resource->slug, 'procedure_type' => $procId]); ?>"
                       class="<?php echo $isActive ? 'text-white' : ''; ?> text-decoration-none d-block">
                        <i class="fa <?php echo $procDef['icon'] ?? 'fa-circle'; ?> me-2"></i>
                        <?php echo $procDef['label']; ?>
                    </a>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>

        <!-- Linked Record -->
        <div class="card mb-4 border-success">
            <div class="card-header bg-success text-white">
                <h6 class="mb-0"><i class="fas fa-link me-2"></i><?php echo __('Linked Record'); ?></h6>
            </div>
            <div class="card-body">
                <span class="badge bg-success mb-2"><i class="fas fa-cube me-1"></i><?php echo __('Item-Level Procedure'); ?></span>
                <h6 class="mb-1">
                    <a href="<?php echo url_for(['module' => 'informationobject', 'action' => 'index', 'slug' => $resource->slug]); ?>" class="text-decoration-none">
                        <?php echo esc_entities($resource->title ?? $resource->slug); ?>
                    </a>
                </h6>
                <?php if (!empty($resource->identifier)): ?>
                <small class="text-muted"><?php echo esc_entities($resource->identifier); ?></small>
                <?php endif; ?>
                <?php if (!empty($resource->repositoryName)): ?>
                <br><small class="text-muted"><i class="fas fa-university me-1"></i><?php echo esc_entities($resource->repositoryName); ?></small>
                <?php endif; ?>
            </div>
        </div>

        <a href="<?php echo url_for(['module' => 'informationobject', 'action' => 'index', 'slug' => $resource->slug]); ?>" class="btn btn-secondary w-100">
            <i class="fas fa-arrow-left me-1"></i> <?php echo __('Back to record'); ?>
        </a>
    </div>

    <div class="col-md-9">
        <?php if ($workflowConfig): ?>
        
        <!-- Current Status Card -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><?php echo esc_entities($workflowConfig->name); ?></h5>
                <span class="badge bg-primary fs-6"><?php echo ucwords(str_replace('_', ' ', $currentStateName)); ?></span>
            </div>
            <div class="card-body">
                <!-- Workflow progress = the state machine itself (what the
                     transition actions actually advance). The earlier version
                     stretched the 4 states over a separate 6-step list, so the
                     marker jumped (1→3→5) and never flowed. The named procedure
                     steps are reference metadata and are listed separately below. -->
                <?php if (!empty($states)): ?>
                <div class="mb-4">
                    <h6><?php echo __('Progress'); ?></h6>
                    <div class="d-flex flex-wrap gap-2 align-items-start">
                        <?php
                        $stateIndex = array_search($currentStateName, $states);
                        if ($stateIndex === false) { $stateIndex = 0; }
                        $stateLabels = $configData['state_labels'] ?? [];
                        $lastStateIndex = count($states) - 1;
                        foreach ($states as $sIndex => $stateKey):
                            if ($sIndex < $stateIndex || ($sIndex === $stateIndex && $sIndex === $lastStateIndex)) {
                                $stateStatus = 'completed';
                            } elseif ($sIndex === $stateIndex) {
                                $stateStatus = 'current';
                            } else {
                                $stateStatus = 'pending';
                            }
                            $badgeClass = match($stateStatus) {
                                'completed' => 'bg-success',
                                'current' => 'bg-warning text-dark',
                                default => 'bg-secondary'
                            };
                            $stateLabel = $stateLabels[$stateKey] ?? ucwords(str_replace('_', ' ', $stateKey));
                        ?>
                        <div class="text-center">
                            <span class="badge <?php echo $badgeClass; ?> d-block mb-1" data-ahg-style="min-width: 30px;">
                                <?php echo $sIndex + 1; ?>
                            </span>
                            <small class="d-block" data-ahg-style="max-width: 90px; font-size: 0.7rem;">
                                <?php echo esc_entities($stateLabel); ?>
                            </small>
                        </div>
                        <?php if ($sIndex < $lastStateIndex): ?>
                        <div class="d-flex align-items-center" data-ahg-style="margin-top: -15px;">
                            <i class="fas fa-arrow-right text-muted"></i>
                        </div>
                        <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Procedure steps checklist (per-record). Two modes: "checklist"
                     (tick any order) or "linear" (ordered ticking + can't finalise
                     the workflow until all steps are done). -->
                <?php if (!empty($steps)):
                    $stepStates = $stepStates ?? [];
                    $stepsLinear = !empty($configData['steps_linear']);
                    $totalSteps = count($steps);
                    $doneCount = 0;
                    foreach ($steps as $s) {
                        if (!empty($stepStates[$s['key']]) && $stepStates[$s['key']]->is_done) { $doneCount++; }
                    }
                ?>
                <div class="mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="mb-0">
                            <i class="fas fa-list-check me-1"></i><?php echo __('Procedure steps'); ?>
                            <span class="badge <?php echo $stepsLinear ? 'bg-info' : 'bg-light text-dark'; ?> ms-1" data-ahg-style="font-weight:normal;"><?php echo $stepsLinear ? __('Linear') : __('Checklist'); ?></span>
                        </h6>
                        <span class="badge <?php echo ($totalSteps > 0 && $doneCount === $totalSteps) ? 'bg-success' : 'bg-secondary'; ?>"><?php echo $doneCount; ?>/<?php echo $totalSteps; ?> <?php echo __('done'); ?></span>
                    </div>
                    <?php if ($stepsLinear): ?>
                    <p class="small text-muted mb-2"><i class="fas fa-lock me-1"></i><?php echo __('Linear mode: complete steps in order; the workflow cannot be finalised until all steps are done.'); ?></p>
                    <?php endif; ?>
                    <?php if ($canEdit): ?>
                    <form method="post" action="<?php echo url_for(['module' => 'spectrum', 'action' => 'workflowSteps', 'slug' => $resource->slug]); ?>">
<input type="hidden" name="_ahg_csrf_token" value="<?php echo htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES); ?>">
                        <input type="hidden" name="procedure_type" value="<?php echo esc_entities($procedureType); ?>">
                        <?php foreach ($steps as $index => $step):
                            $st = $stepStates[$step['key']] ?? null;
                            $done = $st && $st->is_done;
                            // In linear mode, only "done" steps and the first not-done
                            // step are actionable; later steps are locked until their
                            // predecessor is complete.
                            $locked = $stepsLinear && ($index > $doneCount);
                        ?>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="steps_done[]" value="<?php echo esc_entities($step['key']); ?>" id="step_<?php echo esc_entities($step['key']); ?>" <?php echo $done ? 'checked' : ''; ?> <?php echo $locked ? 'disabled' : ''; ?>>
                            <label class="form-check-label <?php echo $locked ? 'text-muted' : ''; ?>" for="step_<?php echo esc_entities($step['key']); ?>">
                                <?php echo esc_entities($step['name']); ?>
                                <?php if ($locked): ?><i class="fas fa-lock text-muted ms-1" data-ahg-style="font-size:0.7rem;"></i><?php endif; ?>
                                <?php if ($done && $st->completed_at): ?>
                                <small class="text-muted">- <?php echo esc_entities(substr((string) $st->completed_at, 0, 10)); ?></small>
                                <?php endif; ?>
                                <?php
                                // Evidence already attached to this step. Shown
                                // beside the tick rather than in a separate list,
                                // because "what is this based on" belongs next to
                                // "is it done".
                                $stepEvidence = $evidenceByStep[$step['key']] ?? [];
                                ?>
                                <?php if ($stepEvidence): ?>
                                <span class="badge bg-light text-dark ms-1 fw-normal">
                                    <i class="fas fa-paperclip"></i> <?php echo count($stepEvidence); ?>
                                </span>
                                <?php endif; ?>
                            </label>
                            <?php if ($stepEvidence): ?>
                            <ul class="list-unstyled small ms-4 mb-1">
                                <?php foreach ($stepEvidence as $ev): ?>
                                <?php
                                // Show a picture as a picture. Evidence for a step is
                                // usually the thing you want to look at - a signed
                                // receipt, a condition photograph - and a filename
                                // tells you nothing about whether the right file was
                                // attached.
                                //
                                // Raster formats only, matching the allowlist in
                                // executeEvidenceDownload; SVG stays a download,
                                // because an inline SVG is a document that can carry
                                // script and this file came from a user.
                                $previewable = in_array(
                                    strtolower((string) $ev->mime_type),
                                    ['image/png', 'image/jpeg', 'image/gif', 'image/webp'],
                                    true
                                );
                                $href = url_for(['module' => 'spectrum', 'action' => 'evidenceDownload', 'id' => $ev->id]);
                                ?>
                                <li class="mb-2">
                                    <a href="<?php echo $href; ?>">
                                        <i class="fas fa-file me-1"></i><?php echo esc_entities($ev->caption ?: $ev->original_name); ?>
                                    </a>
                                    <span class="text-muted">
                                        <?php echo esc_entities(ucfirst((string) $ev->evidence_type)); ?>
                                        <?php if ($ev->size_bytes): ?>&middot; <?php echo esc_entities(round($ev->size_bytes / 1024).' KB'); ?><?php endif; ?>
                                    </span>
                                    <?php if ($previewable): ?>
                                    <div class="mt-1">
                                        <a href="<?php echo $href.'?inline=1'; ?>" target="_blank" rel="noopener">
                                            <img class="ahg-evidence-thumb"
                                                 src="<?php echo $href.'?inline=1'; ?>"
                                                 alt="<?php echo esc_entities($ev->caption ?: $ev->original_name); ?>">
                                        </a>
                                    </div>
                                    <?php endif; ?>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                        <button type="submit" class="btn btn-sm btn-outline-primary mt-2"><i class="fas fa-save me-1"></i><?php echo __('Save steps'); ?></button>
                    </form>
                    <?php if ('valuation' === $procedureType): ?>
                    <p class="mt-2 mb-0">
                        <a class="btn btn-sm btn-outline-secondary"
                           href="<?php echo url_for(['module' => 'spectrum', 'action' => 'valuation', 'slug' => $resource->slug]); ?>">
                            <i class="fas fa-coins me-1"></i><?php echo __('Record or review valuations'); ?>
                        </a>
                    </p>
                    <?php endif; ?>
                    <?php
                    // Procedure record forms (23 Dec 2026): object exit, conservation, loss and damage, insurance.
                    $recordForms = [
                        'object_exit' => ['fa-sign-out-alt', __('Record or review object exits')],
                        'conservation' => ['fa-tools', __('Record or review conservation treatments')],
                        'loss_damage' => ['fa-exclamation-triangle', __('Report or review loss and damage')],
                        'insurance' => ['fa-shield-alt', __('Record or review insurance and indemnity')],
                        'emergency_planning' => ['fa-fire-extinguisher', __('Record or review salvage details')],
                        'documentation_planning' => ['fa-list-check', __('Plan or review documentation work')],
                        'collections_review' => ['fa-scale-balanced', __('Record or review collections reviews')],
                        'deaccession' => ['fa-box-archive', __('Record or review deaccession')],
                        'use_of_collections' => ['fa-hands-holding', __('Record or review use of this object')],
                    ];
                    ?>
                    <?php if ('inventory_control' === $procedureType): ?>
                    <?php
                    // #246: the object's last inventory result, and the rounds page.
                    $lastCheck = DB::table('spectrum_inventory_check as c')
                        ->join('spectrum_inventory_round as r', 'r.id', '=', 'c.round_id')
                        ->where('c.object_id', $resource->id)
                        ->orderByDesc('c.checked_at')->orderByDesc('c.id')
                        ->select('c.result', 'c.checked_at', 'c.location_found', 'r.id as round_id', 'r.name as round_name')
                        ->first();
                    ?>
                    <p class="mt-2 mb-0">
                        <?php if ($lastCheck): ?>
                        <span class="badge <?php echo 'found' === $lastCheck->result ? 'bg-success' : 'bg-danger'; ?>"><?php echo 'found' === $lastCheck->result ? __('Found') : __('Not found'); ?></span>
                        <?php echo __('in %1% on %2%', ['%1%' => esc_specialchars((string) $lastCheck->round_name), '%2%' => esc_specialchars(substr((string) $lastCheck->checked_at, 0, 10))]); ?>
                        <?php if ($lastCheck->location_found): ?> - <?php echo esc_specialchars((string) $lastCheck->location_found); ?><?php endif; ?>
                        <?php else: ?>
                        <span class="text-muted"><?php echo __('Not checked in any inventory round yet.'); ?></span>
                        <?php endif; ?>
                        <a class="btn btn-sm btn-outline-secondary ms-2" href="<?php echo url_for(['module' => 'spectrum', 'action' => 'inventory']); ?>"><i class="fas fa-clipboard-list me-1" aria-hidden="true"></i><?php echo __('Inventory rounds'); ?></a>
                    </p>
                    <?php endif; ?>
                    <?php if (isset($recordForms[$procedureType])): ?>
                    <p class="mt-2 mb-0">
                        <a class="btn btn-sm btn-outline-secondary"
                           href="<?php echo url_for(['module' => 'spectrum', 'action' => 'procedureRecord', 'slug' => $resource->slug, 'type' => $procedureType]); ?>">
                            <i class="fas <?php echo $recordForms[$procedureType][0]; ?> me-1" aria-hidden="true"></i><?php echo $recordForms[$procedureType][1]; ?>
                        </a>
                    </p>
                    <?php endif; ?>

                    <?php
                    // Attach supporting evidence to a step.
                    //
                    // Deliberately a plain multipart form rather than an async
                    // uploader: the file has to survive validation server-side
                    // and be reported honestly if it is refused, and there is no
                    // useful partial success to show.
                    ?>
                    <div class="mt-3 p-2 border rounded bg-light">
                        <form method="post" enctype="multipart/form-data"
                              action="<?php echo url_for(['module' => 'spectrum', 'action' => 'evidenceUpload', 'slug' => $resource->slug]); ?>">
                            <input type="hidden" name="_ahg_csrf_token" value="<?php echo htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES); ?>">
                            <input type="hidden" name="procedure_type" value="<?php echo esc_entities($procedureType); ?>">
                            <div class="small fw-bold mb-2"><i class="fas fa-paperclip me-1"></i><?php echo __('Attach evidence'); ?></div>
                            <div class="row g-2 align-items-end">
                                <div class="col-md-3">
                                    <label class="form-label small mb-1"><?php echo __('Step'); ?></label>
                                    <select class="form-select form-select-sm" name="step_key">
                                        <option value=""><?php echo __('The procedure as a whole'); ?></option>
                                        <?php foreach ($steps as $step): ?>
                                        <option value="<?php echo esc_entities($step['key']); ?>"><?php echo esc_entities($step['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label small mb-1"><?php echo __('Kind'); ?></label>
                                    <select class="form-select form-select-sm" name="evidence_type">
                                        <?php foreach (SpectrumEvidenceService::TYPES as $k => $label): ?>
                                        <option value="<?php echo esc_entities($k); ?>"><?php echo esc_entities($label); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small mb-1"><?php echo __('Description'); ?></label>
                                    <input type="text" class="form-control form-control-sm" name="caption" maxlength="255">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small mb-1"><?php echo __('File'); ?></label>
                                    <input type="file" class="form-control form-control-sm" name="evidence[]" multiple required>
                                </div>
                                <div class="col-md-1">
                                    <button type="submit" class="btn btn-sm btn-outline-primary w-100"><?php echo __('Add'); ?></button>
                                </div>
                            </div>
                        </form>
                    </div>

                    <div class="mt-2">
                        <form method="post" action="<?php echo url_for(['module' => 'spectrum', 'action' => 'workflowStepsMode', 'slug' => $resource->slug]); ?>" class="d-inline">
<input type="hidden" name="_ahg_csrf_token" value="<?php echo htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES); ?>">
                            <input type="hidden" name="procedure_type" value="<?php echo esc_entities($procedureType); ?>">
                            <button type="submit" class="btn btn-sm btn-link text-muted p-0" data-ahg-confirm="<?php echo __('Switch step mode for this procedure?'); ?>">
                                <i class="fas fa-exchange-alt me-1"></i><?php echo $stepsLinear ? __('Switch to checklist mode (any order)') : __('Switch to linear mode (ordered + gated)'); ?>
                            </button>
                        </form>
                    </div>
                    <?php else: ?>
                    <ul class="list-unstyled small mb-0">
                        <?php foreach ($steps as $step):
                            $done = !empty($stepStates[$step['key']]) && $stepStates[$step['key']]->is_done;
                        ?>
                        <li><i class="fas <?php echo $done ? 'fa-check-square text-success' : 'fa-square text-muted'; ?> me-1"></i><?php echo esc_entities($step['name']); ?></li>
                        <?php endforeach; ?>
                    </ul>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
                <!-- Available Actions -->
                <?php if ($canEdit && !empty($availableTransitions)): ?>
                <div class="mb-3">
                    <h6><?php echo __('Available Actions'); ?></h6>
                    <form method="post" action="<?php echo url_for(['module' => 'spectrum', 'action' => 'workflowTransition', 'slug' => $resource->slug]); ?>" class="row g-3">
<input type="hidden" name="_ahg_csrf_token" value="<?php echo htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES); ?>">
                        <input type="hidden" name="procedure_type" value="<?php echo esc_entities($procedureType); ?>">
                        <input type="hidden" name="from_state" value="<?php echo esc_entities($currentStateName); ?>">
                        
                        <div class="col-md-4">
                            <label class="form-label"><?php echo __('Action'); ?></label>
                            <select name="transition_key" class="form-select" required>
                                <option value=""><?php echo __('Select action...'); ?></option>
                                <?php foreach ($availableTransitions as $transKey => $transDef): ?>
                                <?php $isRestart = ($transKey === 'restart'); ?>
                                <option value="<?php echo esc_entities($transKey); ?>" data-to-state="<?php echo esc_entities($transDef['to']); ?>">
                                    <?php if ($isRestart): ?>
                                        &#x21bb; <?php echo __('Restart'); ?> &rarr; <?php echo ucwords(str_replace('_', ' ', $transDef['to'])); ?>
                                    <?php else: ?>
                                        <?php echo ucwords(str_replace('_', ' ', $transKey)); ?> &rarr; <?php echo ucwords(str_replace('_', ' ', $transDef['to'])); ?>
                                    <?php endif; ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-4">
                            <label class="form-label"><?php echo __('Assign to'); ?></label>
                            <select name="assigned_to" class="form-select">
                                <option value=""><?php echo __('Unassigned'); ?></option>
                                <?php foreach ($users as $user): ?>
                                <option value="<?php echo $user->id; ?>">
                                    <?php echo esc_entities($user->username); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-12">
                            <label class="form-label"><?php echo __('Notes'); ?></label>
                            <textarea name="note" class="form-control" rows="3" placeholder="<?php echo __('Optional - describe reason for this action...'); ?>"></textarea>
                        </div>
                        
                        <div class="col-12">
                            <?php
                            $hasRestart = isset($availableTransitions['restart']);
                            $hasOnlyRestart = $hasRestart && count($availableTransitions) === 1;
                            ?>
                            <button type="submit" class="btn <?php echo $hasOnlyRestart ? 'btn-warning' : 'btn-primary'; ?>">
                                <?php if ($hasOnlyRestart): ?>
                                <i class="fas fa-redo me-1"></i> <?php echo __('Restart Procedure'); ?>
                                <?php else: ?>
                                <i class="fas fa-play me-1"></i> <?php echo __('Execute Action'); ?>
                                <?php endif; ?>
                            </button>
                        </div>
                    </form>
                </div>
                <?php elseif (!$canEdit): ?>
                <div class="alert alert-info">
                    <?php echo __('You do not have permission to modify this workflow.'); ?>
                </div>
                <?php else: ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle me-2"></i>
                    <?php echo __('This procedure has been completed.'); ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- History -->
        <div class="card">
            <div class="card-header">
                <h6 class="mb-0"><?php echo __('Activity History'); ?></h6>
            </div>
            <div class="card-body">
                <?php if ($history->isEmpty()): ?>
                <div class="alert alert-info mb-0">
                    <?php echo __('No activity recorded yet. Use the actions above to start the workflow.'); ?>
                </div>
                <?php else: ?>
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th><?php echo __('Date'); ?></th>
                            <th><?php echo __('Action'); ?></th>
                            <th><?php echo __('From'); ?></th>
                            <th><?php echo __('To'); ?></th>
                            <th><?php echo __('Notes'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($history as $event): ?>
                        <tr>
                            <td><small><?php echo esc_entities($event->created_at); ?></small></td>
                            <td>
                                <?php if ($event->transition_key === 'restart'): ?>
                                <span class="text-warning"><i class="fas fa-redo me-1"></i><?php echo __('Restart'); ?></span>
                                <?php else: ?>
                                <?php echo ucwords(str_replace('_', ' ', $event->transition_key)); ?>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge bg-secondary"><?php echo ucwords(str_replace('_', ' ', $event->from_state)); ?></span></td>
                            <td><span class="badge bg-primary"><?php echo ucwords(str_replace('_', ' ', $event->to_state)); ?></span></td>
                            <td><small><?php echo esc_entities($event->note ?? ''); ?></small></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
        
        <?php else: ?>
        <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle me-2"></i>
            <?php echo __('No workflow configuration found for this procedure type.'); ?>
            <br><small><?php echo __('An administrator needs to configure workflow steps for: '); ?><?php echo esc_entities($procedureType); ?></small>
        </div>
        <?php endif; ?>
    </div>
</div>
