<?php

use Illuminate\Database\Capsule\Manager as DB;

class WorkflowService
{
    /** @var WorkflowEventService|null */
    protected ?WorkflowEventService $eventService = null;

    /**
     * Get or create the event service instance.
     */
    public function getEventService(): WorkflowEventService
    {
        if ($this->eventService === null) {
            require_once __DIR__ . '/WorkflowEventService.php';
            $this->eventService = new WorkflowEventService();
        }
        return $this->eventService;
    }

    // =========================================================================
    // WORKFLOW DEFINITIONS
    // =========================================================================

    /**
     * Get all workflows, optionally filtered.
     */
    public function getWorkflows(array $filters = []): array
    {
        $query = DB::table('ahg_workflow');

        if (isset($filters['is_active'])) {
            $query->where('is_active', $filters['is_active']);
        }
        if (!empty($filters['scope_type'])) {
            $query->where('scope_type', $filters['scope_type']);
        }
        if (!empty($filters['scope_id'])) {
            $query->where('scope_id', $filters['scope_id']);
        }
        // Spectrum#A filter
        if (!empty($filters['spectrum_procedure'])) {
            $query->where('spectrum_procedure', $filters['spectrum_procedure']);
        }

        return $query->orderBy('name')->get()->toArray();
    }

    /**
     * Get a single workflow by ID with its steps.
     */
    public function getWorkflow(int $id): ?object
    {
        $workflow = DB::table('ahg_workflow')->where('id', $id)->first();
        if ($workflow) {
            $workflow->steps = $this->getWorkflowSteps($id);
        }
        return $workflow;
    }

    /**
     * Get workflow applicable to an object based on scope hierarchy.
     * Checks: collection -> repository -> global (in that order)
     */
    public function getApplicableWorkflow(int $objectId, string $objectType = 'information_object'): ?object
    {
        // Get object info to determine scope
        $object = DB::table('information_object')
            ->where('id', $objectId)
            ->select('id', 'repository_id', 'parent_id', 'lft', 'rgt')
            ->first();

        if (!$object) {
            return null;
        }

        // Check for collection-level workflow (parent hierarchy)
        if ($object->parent_id) {
            $ancestors = DB::table('information_object')
                ->where('lft', '<', $object->lft)
                ->where('rgt', '>', $object->rgt)
                ->orderBy('lft', 'desc')
                ->pluck('id')
                ->toArray();

            foreach ($ancestors as $ancestorId) {
                $workflow = DB::table('ahg_workflow')
                    ->where('scope_type', 'collection')
                    ->where('scope_id', $ancestorId)
                    ->where('is_active', 1)
                    ->where('applies_to', $objectType)
                    ->first();
                if ($workflow) {
                    $workflow->steps = $this->getWorkflowSteps($workflow->id);
                    return $workflow;
                }
            }
        }

        // Check for repository-level workflow
        if ($object->repository_id) {
            $workflow = DB::table('ahg_workflow')
                ->where('scope_type', 'repository')
                ->where('scope_id', $object->repository_id)
                ->where('is_active', 1)
                ->where('applies_to', $objectType)
                ->first();
            if ($workflow) {
                $workflow->steps = $this->getWorkflowSteps($workflow->id);
                return $workflow;
            }
        }

        // Fall back to global default workflow
        $workflow = DB::table('ahg_workflow')
            ->where('scope_type', 'global')
            ->where('is_active', 1)
            ->where('is_default', 1)
            ->where('applies_to', $objectType)
            ->first();

        if ($workflow) {
            $workflow->steps = $this->getWorkflowSteps($workflow->id);
        }

        return $workflow;
    }

    /**
     * Create a new workflow.
     */
    public function createWorkflow(array $data): int
    {
        require_once __DIR__.'/SpectrumProcedureCatalog.php';
        $workflowId = DB::table('ahg_workflow')->insertGetId([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'scope_type' => $data['scope_type'] ?? 'global',
            'scope_id' => $data['scope_id'] ?? null,
            'trigger_event' => $data['trigger_event'] ?? 'submit',
            'applies_to' => $data['applies_to'] ?? 'information_object',
            'is_active' => $data['is_active'] ?? 1,
            'is_default' => $data['is_default'] ?? 0,
            'require_all_steps' => $data['require_all_steps'] ?? 1,
            'allow_parallel' => $data['allow_parallel'] ?? 0,
            'auto_archive_days' => $data['auto_archive_days'] ?? null,
            'notification_enabled' => $data['notification_enabled'] ?? 1,
            'spectrum_procedure' => SpectrumProcedureCatalog::normalize($data['spectrum_procedure'] ?? null),
            'created_by' => $data['created_by'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        $this->logAudit('create', 'Workflow', $workflowId, [], $data, $data['name']);
        return $workflowId;
    }

    /**
     * Update a workflow.
     */
    public function updateWorkflow(int $id, array $data): bool
    {
        require_once __DIR__.'/SpectrumProcedureCatalog.php';
        if (array_key_exists('spectrum_procedure', $data)) {
            $data['spectrum_procedure'] = SpectrumProcedureCatalog::normalize($data['spectrum_procedure']);
        }
        $oldValues = (array) (DB::table('ahg_workflow')->where('id', $id)->first() ?? []);
        $data['updated_at'] = date('Y-m-d H:i:s');
        $result = DB::table('ahg_workflow')->where('id', $id)->update($data) > 0;

        if ($result) {
            $newValues = (array) (DB::table('ahg_workflow')->where('id', $id)->first() ?? []);
            $this->logAudit('update', 'Workflow', $id, $oldValues, $newValues, $newValues['name'] ?? '');
        }

        return $result;
    }

    /**
     * Delete a workflow (soft delete by deactivating).
     */
    public function deleteWorkflow(int $id): bool
    {
        // Check for active tasks
        $activeTasks = DB::table('ahg_workflow_task')
            ->where('workflow_id', $id)
            ->whereNotIn('status', ['approved', 'rejected', 'cancelled'])
            ->count();

        if ($activeTasks > 0) {
            throw new Exception("Cannot delete workflow with {$activeTasks} active tasks");
        }

        return DB::table('ahg_workflow')->where('id', $id)->update([
            'is_active' => 0,
            'updated_at' => date('Y-m-d H:i:s'),
        ]) > 0;
    }

    // =========================================================================
    // WORKFLOW STEPS
    // =========================================================================

    /**
     * Get steps for a workflow.
     */
    public function getWorkflowSteps(int $workflowId): array
    {
        return DB::table('ahg_workflow_step')
            ->where('workflow_id', $workflowId)
            ->where('is_active', 1)
            ->orderBy('step_order')
            ->get()
            ->toArray();
    }

    /**
     * Get a single step.
     */
    public function getStep(int $id): ?object
    {
        return DB::table('ahg_workflow_step')->where('id', $id)->first();
    }

    /**
     * Add a step to a workflow.
     */
    public function addStep(int $workflowId, array $data): int
    {
        // Get next order
        $maxOrder = DB::table('ahg_workflow_step')
            ->where('workflow_id', $workflowId)
            ->max('step_order') ?? 0;

        return DB::table('ahg_workflow_step')->insertGetId([
            'workflow_id' => $workflowId,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'step_order' => $data['step_order'] ?? ($maxOrder + 1),
            'step_type' => $data['step_type'] ?? 'review',
            'action_required' => $data['action_required'] ?? 'approve_reject',
            'required_role_id' => $data['required_role_id'] ?? null,
            'required_clearance_level' => $data['required_clearance_level'] ?? null,
            'allowed_group_ids' => isset($data['allowed_group_ids']) ? json_encode($data['allowed_group_ids']) : null,
            'allowed_user_ids' => isset($data['allowed_user_ids']) ? json_encode($data['allowed_user_ids']) : null,
            'pool_enabled' => $data['pool_enabled'] ?? 1,
            'auto_assign_user_id' => $data['auto_assign_user_id'] ?? null,
            'escalation_days' => $data['escalation_days'] ?? null,
            'escalation_user_id' => $data['escalation_user_id'] ?? null,
            'notification_template' => $data['notification_template'] ?? 'default',
            'instructions' => $data['instructions'] ?? null,
            'checklist' => isset($data['checklist']) ? json_encode($data['checklist']) : null,
            'is_optional' => $data['is_optional'] ?? 0,
            'is_active' => $data['is_active'] ?? 1,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Update a step.
     */
    public function updateStep(int $id, array $data): bool
    {
        $data['updated_at'] = date('Y-m-d H:i:s');
        if (isset($data['allowed_group_ids']) && is_array($data['allowed_group_ids'])) {
            $data['allowed_group_ids'] = json_encode($data['allowed_group_ids']);
        }
        if (isset($data['allowed_user_ids']) && is_array($data['allowed_user_ids'])) {
            $data['allowed_user_ids'] = json_encode($data['allowed_user_ids']);
        }
        if (isset($data['checklist']) && is_array($data['checklist'])) {
            $data['checklist'] = json_encode($data['checklist']);
        }
        return DB::table('ahg_workflow_step')->where('id', $id)->update($data) > 0;
    }

    /**
     * Delete a step.
     */
    public function deleteStep(int $id): bool
    {
        // Check for active tasks using this step
        $activeTasks = DB::table('ahg_workflow_task')
            ->where('workflow_step_id', $id)
            ->whereNotIn('status', ['approved', 'rejected', 'cancelled'])
            ->count();

        if ($activeTasks > 0) {
            throw new Exception("Cannot delete step with {$activeTasks} active tasks");
        }

        return DB::table('ahg_workflow_step')->where('id', $id)->delete() > 0;
    }

    /**
     * Reorder steps.
     */
    public function reorderSteps(int $workflowId, array $stepIds): bool
    {
        foreach ($stepIds as $order => $stepId) {
            DB::table('ahg_workflow_step')
                ->where('id', $stepId)
                ->where('workflow_id', $workflowId)
                ->update(['step_order' => $order + 1]);
        }
        return true;
    }

    // =========================================================================
    // WORKFLOW TASKS
    // =========================================================================

    /**
     * Start a workflow for an object.
     */
    public function startWorkflow(int $objectId, int $submittedBy, string $objectType = 'information_object', ?int $workflowId = null): ?int
    {
        // Get applicable workflow
        $workflow = $workflowId
            ? $this->getWorkflow($workflowId)
            : $this->getApplicableWorkflow($objectId, $objectType);

        if (!$workflow || empty($workflow->steps)) {
            return null;
        }

        // Check if object is already in workflow
        $existingTask = DB::table('ahg_workflow_task')
            ->where('object_id', $objectId)
            ->where('object_type', $objectType)
            ->whereNotIn('status', ['approved', 'rejected', 'cancelled'])
            ->first();

        if ($existingTask) {
            throw new Exception('Object is already in an active workflow');
        }

        // Get first step
        $firstStep = $workflow->steps[0];

        // Create task for first step
        $taskId = DB::table('ahg_workflow_task')->insertGetId([
            'workflow_id' => $workflow->id,
            'workflow_step_id' => $firstStep->id,
            'object_id' => $objectId,
            'object_type' => $objectType,
            'status' => $firstStep->auto_assign_user_id ? 'claimed' : 'pending',
            'priority' => 'normal',
            'submitted_by' => $submittedBy,
            'assigned_to' => $firstStep->auto_assign_user_id ?? null,
            'claimed_at' => $firstStep->auto_assign_user_id ? date('Y-m-d H:i:s') : null,
            'due_date' => $firstStep->escalation_days
                ? date('Y-m-d', strtotime("+{$firstStep->escalation_days} days"))
                : null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        // Log history
        $this->addHistory($taskId, $workflow->id, $firstStep->id, $objectId, $objectType, 'started', null, 'pending', $submittedBy, 'Workflow started');

        // Send notification
        if ($workflow->notification_enabled) {
            $this->sendTaskNotification($taskId, 'task_assigned');
        }

        return $taskId;
    }

    /**
     * Get task by ID with full details.
     */
    public function getTask(int $id): ?object
    {
        $task = DB::table('ahg_workflow_task as t')
            ->join('ahg_workflow as w', 't.workflow_id', '=', 'w.id')
            ->join('ahg_workflow_step as s', 't.workflow_step_id', '=', 's.id')
            ->where('t.id', $id)
            ->select(
                't.*',
                'w.name as workflow_name',
                's.name as step_name',
                's.step_type',
                's.action_required',
                's.instructions',
                's.checklist'
            )
            ->first();

        if ($task) {
            // Get object info
            if ($task->object_type === 'information_object') {
                $task->object = DB::table('information_object as io')
                    ->leftJoin('information_object_i18n as ioi', function ($join) {
                        $join->on('io.id', '=', 'ioi.id')->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
                    })
                    ->leftJoin('slug', 'io.id', '=', 'slug.object_id')
                    ->where('io.id', $task->object_id)
                    ->select('io.id', 'io.identifier', 'ioi.title', 'slug.slug')
                    ->first();
            } elseif ($task->object_type === 'ahg_mention') {
                // Authority-resolution mention: resolve the entity value as the
                // title. No slug - viewTaskSuccess links to the review screen.
                $task->object = DB::table('ahg_mention as m')
                    ->join('ahg_ner_entity as n', 'n.id', '=', 'm.ner_entity_id')
                    ->where('m.id', $task->object_id)
                    ->select('m.id', 'm.entity_type', 'n.entity_value as title')
                    ->first();
            } elseif ($task->object_type === 'researcher_submission') {
                // Researcher submission: its own title. No slug - it is not a record yet.
                $task->object = DB::table('researcher_submission')
                    ->where('id', $task->object_id)
                    ->select('id', 'title')
                    ->first();
            }

            // Get user info
            if ($task->assigned_to) {
                $task->assigned_user = DB::table('user')
                    ->where('id', $task->assigned_to)
                    ->select('id', 'username', 'email')
                    ->first();
            }

            $task->submitted_user = DB::table('user')
                ->where('id', $task->submitted_by)
                ->select('id', 'username', 'email')
                ->first();

            // Get history
            $task->history = $this->getTaskHistory($id);
        }

        return $task;
    }

    /**
     * Get tasks for pool (unclaimed, matching user's role/clearance).
     */
    public function getPoolTasks(int $userId): array
    {
        $userInfo = $this->getUserRoleAndClearance($userId);

        $query = DB::table('ahg_workflow_task as t')
            ->join('ahg_workflow as w', 't.workflow_id', '=', 'w.id')
            ->join('ahg_workflow_step as s', 't.workflow_step_id', '=', 's.id')
            ->leftJoin('information_object_i18n as ioi', function ($join) {
                $join->on('t.object_id', '=', 'ioi.id')->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->where('t.status', 'pending')
            ->whereNull('t.assigned_to')
            ->where('s.pool_enabled', 1);

        // Filter by role if required
        $query->where(function ($q) use ($userInfo) {
            $q->whereNull('s.required_role_id')
              ->orWhereIn('s.required_role_id', $userInfo['roles']);
        });

        // Filter by clearance if required
        $query->where(function ($q) use ($userInfo) {
            $q->whereNull('s.required_clearance_level')
              ->orWhere('s.required_clearance_level', '<=', $userInfo['clearance_level']);
        });

        $tasks = $query->select(
            't.*',
            'w.name as workflow_name',
            's.name as step_name',
            's.step_type',
            'ioi.title as object_title'
        )
            ->orderBy('t.priority', 'desc')
            ->orderBy('t.created_at')
            ->get()
            ->toArray();

        return $this->decorateMentionTitles($tasks);
    }

    /**
     * Get tasks assigned to a user.
     */
    public function getMyTasks(int $userId, ?string $status = null): array
    {
        $query = DB::table('ahg_workflow_task as t')
            ->join('ahg_workflow as w', 't.workflow_id', '=', 'w.id')
            ->join('ahg_workflow_step as s', 't.workflow_step_id', '=', 's.id')
            ->leftJoin('information_object_i18n as ioi', function ($join) {
                $join->on('t.object_id', '=', 'ioi.id')->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->where('t.assigned_to', $userId);

        if ($status) {
            $query->where('t.status', $status);
        } else {
            $query->whereNotIn('t.status', ['approved', 'rejected', 'cancelled']);
        }

        $tasks = $query->select(
            't.*',
            'w.name as workflow_name',
            's.name as step_name',
            's.step_type',
            'ioi.title as object_title'
        )
            ->orderBy('t.priority', 'desc')
            ->orderBy('t.due_date')
            ->orderBy('t.created_at')
            ->get()
            ->toArray();

        return $this->decorateMentionTitles($tasks);
    }

    /**
     * Claim a task from the pool.
     */
    public function claimTask(int $taskId, int $userId): bool
    {
        $task = DB::table('ahg_workflow_task')->where('id', $taskId)->first();
        if (!$task || $task->status !== 'pending' || $task->assigned_to !== null) {
            return false;
        }

        // Verify user can claim this task
        if (!$this->canUserClaimTask($userId, $task->workflow_step_id)) {
            throw new Exception('You do not have permission to claim this task');
        }

        DB::table('ahg_workflow_task')->where('id', $taskId)->update([
            'status' => 'claimed',
            'assigned_to' => $userId,
            'claimed_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $this->addHistory($taskId, $task->workflow_id, $task->workflow_step_id, $task->object_id, $task->object_type, 'claimed', 'pending', 'claimed', $userId);

        return true;
    }

    /**
     * Release a claimed task back to pool.
     */
    public function releaseTask(int $taskId, int $userId, ?string $comment = null): bool
    {
        $task = DB::table('ahg_workflow_task')->where('id', $taskId)->first();
        if (!$task || $task->assigned_to !== $userId) {
            return false;
        }

        DB::table('ahg_workflow_task')->where('id', $taskId)->update([
            'status' => 'pending',
            'assigned_to' => null,
            'claimed_at' => null,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $this->addHistory($taskId, $task->workflow_id, $task->workflow_step_id, $task->object_id, $task->object_type, 'released', 'claimed', 'pending', $userId, $comment);

        return true;
    }

    /**
     * Approve a task (move to next step or complete workflow).
     */
    public function approveTask(int $taskId, int $userId, ?string $comment = null, ?array $checklistCompleted = null): bool
    {
        $task = DB::table('ahg_workflow_task')->where('id', $taskId)->first();
        if (!$task || $task->assigned_to !== $userId || !in_array($task->status, ['claimed', 'in_progress'])) {
            return false;
        }

        $workflow = $this->getWorkflow($task->workflow_id);
        $currentStep = $this->getStep($task->workflow_step_id);

        // Update current task
        DB::table('ahg_workflow_task')->where('id', $taskId)->update([
            'status' => 'approved',
            'decision' => 'approved',
            'decision_comment' => $comment,
            'decision_at' => date('Y-m-d H:i:s'),
            'decision_by' => $userId,
            'checklist_completed' => $checklistCompleted ? json_encode($checklistCompleted) : null,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $this->addHistory($taskId, $task->workflow_id, $task->workflow_step_id, $task->object_id, $task->object_type, 'approved', $task->status, 'approved', $userId, $comment);

        // Find next step
        $nextStep = DB::table('ahg_workflow_step')
            ->where('workflow_id', $task->workflow_id)
            ->where('step_order', '>', $currentStep->step_order)
            ->where('is_active', 1)
            ->orderBy('step_order')
            ->first();

        if ($nextStep) {
            // Create task for next step
            $newTaskId = DB::table('ahg_workflow_task')->insertGetId([
                'workflow_id' => $task->workflow_id,
                'workflow_step_id' => $nextStep->id,
                'object_id' => $task->object_id,
                'object_type' => $task->object_type,
                'status' => $nextStep->auto_assign_user_id ? 'claimed' : 'pending',
                'priority' => $task->priority,
                'submitted_by' => $task->submitted_by,
                'assigned_to' => $nextStep->auto_assign_user_id ?? null,
                'claimed_at' => $nextStep->auto_assign_user_id ? date('Y-m-d H:i:s') : null,
                'due_date' => $nextStep->escalation_days
                    ? date('Y-m-d', strtotime("+{$nextStep->escalation_days} days"))
                    : null,
                'previous_task_id' => $taskId,
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            if ($workflow->notification_enabled) {
                $this->sendTaskNotification($newTaskId, 'task_assigned');
            }
        } else {
            // Workflow complete - record completion and notify the submitter. This does
            // NOT change the object's publication status: publishing goes through the
            // Publish Gate (PublishGateService::executePublish).
            $this->addHistory($taskId, $task->workflow_id, null, $task->object_id, $task->object_type, 'completed', 'approved', 'completed', $userId, 'Workflow completed');

            if ($workflow->notification_enabled) {
                $this->sendCompletionNotification($task->submitted_by, $task->object_id, $task->object_type);
            }
        }

        return true;
    }

    /**
     * Reject a task.
     */
    public function rejectTask(int $taskId, int $userId, string $comment): bool
    {
        $task = DB::table('ahg_workflow_task')->where('id', $taskId)->first();
        if (!$task || $task->assigned_to !== $userId || !in_array($task->status, ['claimed', 'in_progress'])) {
            return false;
        }

        DB::table('ahg_workflow_task')->where('id', $taskId)->update([
            'status' => 'rejected',
            'decision' => 'rejected',
            'decision_comment' => $comment,
            'decision_at' => date('Y-m-d H:i:s'),
            'decision_by' => $userId,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $this->addHistory($taskId, $task->workflow_id, $task->workflow_step_id, $task->object_id, $task->object_type, 'rejected', $task->status, 'rejected', $userId, $comment);

        // Notify submitter
        $workflow = $this->getWorkflow($task->workflow_id);
        if ($workflow && $workflow->notification_enabled) {
            $this->sendTaskNotification($taskId, 'task_rejected');
        }

        return true;
    }

    /**
     * Return task to submitter for revision.
     */
    public function returnTask(int $taskId, int $userId, string $comment): bool
    {
        $task = DB::table('ahg_workflow_task')->where('id', $taskId)->first();
        if (!$task || $task->assigned_to !== $userId || !in_array($task->status, ['claimed', 'in_progress'])) {
            return false;
        }

        DB::table('ahg_workflow_task')->where('id', $taskId)->update([
            'status' => 'returned',
            'decision' => 'returned',
            'decision_comment' => $comment,
            'decision_at' => date('Y-m-d H:i:s'),
            'decision_by' => $userId,
            'retry_count' => DB::raw('retry_count + 1'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $this->addHistory($taskId, $task->workflow_id, $task->workflow_step_id, $task->object_id, $task->object_type, 'returned', $task->status, 'returned', $userId, $comment);

        // Notify submitter
        $workflow = $this->getWorkflow($task->workflow_id);
        if ($workflow && $workflow->notification_enabled) {
            $this->sendTaskNotification($taskId, 'task_returned');
        }

        return true;
    }

    /**
     * Resubmit a returned task.
     */
    public function resubmitTask(int $taskId, int $userId, ?string $comment = null): bool
    {
        $task = DB::table('ahg_workflow_task')->where('id', $taskId)->first();
        if (!$task || $task->submitted_by !== $userId || $task->status !== 'returned') {
            return false;
        }

        DB::table('ahg_workflow_task')->where('id', $taskId)->update([
            'status' => 'pending',
            'assigned_to' => null,
            'claimed_at' => null,
            'decision' => 'pending',
            'decision_comment' => null,
            'decision_at' => null,
            'decision_by' => null,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $this->addHistory($taskId, $task->workflow_id, $task->workflow_step_id, $task->object_id, $task->object_type, 'started', 'returned', 'pending', $userId, $comment ?? 'Resubmitted after revision');

        return true;
    }

    // =========================================================================
    // HISTORY & NOTIFICATIONS
    // =========================================================================

    /**
     * Get history for a task.
     */
    public function getTaskHistory(int $taskId): array
    {
        return DB::table('ahg_workflow_history as h')
            ->leftJoin('user as u', 'h.performed_by', '=', 'u.id')
            ->where('h.task_id', $taskId)
            ->select('h.*', 'u.username', 'u.email')
            ->orderBy('h.performed_at', 'desc')
            ->get()
            ->toArray();
    }

    /**
     * Get history for an object.
     */
    public function getObjectHistory(int $objectId, string $objectType = 'information_object'): array
    {
        return DB::table('ahg_workflow_history as h')
            ->leftJoin('user as u', 'h.performed_by', '=', 'u.id')
            ->leftJoin('ahg_workflow as w', 'h.workflow_id', '=', 'w.id')
            ->leftJoin('ahg_workflow_step as s', 'h.workflow_step_id', '=', 's.id')
            ->where('h.object_id', $objectId)
            ->where('h.object_type', $objectType)
            ->select('h.*', 'u.username', 'u.email', 'w.name as workflow_name', 's.name as step_name')
            ->orderBy('h.performed_at', 'desc')->orderBy('h.id', 'desc') // same-second steps in the order they happened
            ->get()
            ->toArray();
    }

    /**
     * Add history entry.
     */
    protected function addHistory(
        ?int $taskId,
        int $workflowId,
        ?int $stepId,
        int $objectId,
        string $objectType,
        string $action,
        ?string $fromStatus,
        ?string $toStatus,
        int $performedBy,
        ?string $comment = null
    ): int {
        return $this->getEventService()->emit($action, [
            'task_id' => $taskId,
            'workflow_id' => $workflowId,
            'step_id' => $stepId,
            'object_id' => $objectId,
            'object_type' => $objectType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'performed_by' => $performedBy,
            'comment' => $comment,
        ]);
    }

    /**
     * Queue a notification.
     */
    protected function queueNotification(int $userId, string $type, string $subject, string $body, ?int $taskId = null): int
    {
        // Check if workflow email notifications are enabled
        try {
            $enabled = \AtomExtensions\Services\AhgSettingsService::get('workflow_email_notifications');
            if ($enabled === 'false' || $enabled === '0') {
                return 0;
            }
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // setting not found - default to enabled
        }

        $this->sendAfterPage();

        return DB::table('ahg_workflow_notification')->insertGetId([
            'task_id' => $taskId,
            'user_id' => $userId,
            'notification_type' => $type,
            'subject' => $subject,
            'body' => $body,
            'status' => 'pending',
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Send the queued notices once this page or job is done. Sites rarely have the
     * workflow:process cron, and without it nothing would ever leave the queue.
     */
    private function sendAfterPage(): void
    {
        static $planned = false;
        if ($planned) {
            return;
        }
        $planned = true;
        register_shutdown_function(function () {
            try {
                if (function_exists('fastcgi_finish_request')) {
                    session_write_close();
                    fastcgi_finish_request();
                }
                $this->processPendingNotifications();
            } catch (\Throwable $e) {
                error_log('WorkflowService notifications: ' . $e->getMessage());
            }
        });
    }

    /**
     * Who hears about a new task. A step open to everyone would otherwise email every
     * account on the site, researchers included: then only the administrators are told.
     */
    private function usersToNotify(int $stepId): array
    {
        $users = $this->getEligibleUsersForStep($stepId);
        $step = $this->getStep($stepId);
        if ($step && (json_decode((string) $step->allowed_user_ids, true) || $step->required_role_id || $step->required_clearance_level)) {
            return $users;
        }
        $admins = DB::table('acl_user_group')->where('group_id', 100)->pluck('user_id')->all();

        return array_values(array_filter($users, static fn ($u) => in_array($u->id, $admins)));
    }

    /** An email cannot be masked, so where site names are restricted it only gives the reference. */
    private function titleForEmail(string $title, int $objectId, string $objectType): string
    {
        if ('information_object' !== $objectType
            || '1' !== (string) DB::table('ahg_settings')->where('setting_key', 'site_names_restricted')->value('setting_value')) {
            return $title;
        }

        return DB::table('information_object')->where('id', $objectId)->value('identifier') ?: 'Item ' . $objectId;
    }

    /**
     * Send task notification.
     */
    protected function sendTaskNotification(int $taskId, string $type): void
    {
        $task = $this->getTask($taskId);
        if (!$task) {
            return;
        }

        $objectTitle = $this->titleForEmail($task->object->title ?? "Object #{$task->object_id}", (int) $task->object_id, (string) $task->object_type);

        switch ($type) {
            case 'task_assigned':
                foreach ($this->usersToNotify((int) $task->workflow_step_id) as $user) {
                    $this->queueNotification(
                        $user->id,
                        $type,
                        "New workflow task: {$task->step_name}",
                        "A new task is available for '{$objectTitle}' in the {$task->workflow_name} workflow.\n\nStep: {$task->step_name}\n\nPlease review and claim this task.",
                        $taskId
                    );
                }
                break;

            case 'task_rejected':
            case 'task_returned':
                $this->queueNotification(
                    $task->submitted_by,
                    $type,
                    "Workflow task {$type}: {$objectTitle}",
                    "Your submission '{$objectTitle}' has been {$type} in the {$task->workflow_name} workflow.\n\nStep: {$task->step_name}\n\nComment: {$task->decision_comment}",
                    $taskId
                );
                break;
        }
    }

    /**
     * Send workflow completion notification.
     */
    protected function sendCompletionNotification(int $userId, int $objectId, string $objectType): void
    {
        $objectTitle = $this->titleForEmail((string) $this->getObjectTitle($objectId, $objectType), $objectId, $objectType);

        $this->queueNotification(
            $userId,
            'workflow_completed',
            "Workflow completed: {$objectTitle}",
            "Your submission '{$objectTitle}' has completed the approval workflow and is now approved.",
            null
        );
    }

    /**
     * Process pending notifications (call from cron).
     */
    public function processPendingNotifications(int $limit = 50): array
    {
        if (!class_exists('AhgCore\\Services\\EmailService')) {
            require_once \sfConfig::get('sf_plugins_dir') . '/ahgCorePlugin/lib/Services/EmailService.php';
        }

        // Old news is not sent: notices piled up for as long as email did not work
        DB::table('ahg_workflow_notification')->where('status', 'pending')
            ->where('created_at', '<', date('Y-m-d H:i:s', strtotime('-2 days')))
            ->update(['status' => 'expired', 'error_message' => 'Not sent within two days']);

        if (!\AhgCore\Services\EmailService::isEnabled()) {
            return ['sent' => 0, 'failed' => 0];
        }

        $notifications = DB::table('ahg_workflow_notification')
            ->where('status', 'pending')
            ->orderBy('created_at')
            ->limit($limit)
            ->get()
            ->toArray();

        $results = ['sent' => 0, 'failed' => 0];

        foreach ($notifications as $notification) {
            // Claim it, so two pages at the same moment do not both send it
            if (!DB::table('ahg_workflow_notification')->where('id', $notification->id)->where('status', 'pending')->update(['status' => 'sending'])) {
                continue;
            }
            $user = DB::table('user')->where('id', $notification->user_id)->first();
            if (!$user || !$user->email) {
                DB::table('ahg_workflow_notification')
                    ->where('id', $notification->id)
                    ->update([
                        'status' => 'failed',
                        'error_message' => 'User not found or no email',
                    ]);
                $results['failed']++;
                continue;
            }

            try {
                if (!$this->sendEmail($user->email, $notification->subject, $notification->body)) {
                    throw new Exception('The mail server did not accept it');
                }

                DB::table('ahg_workflow_notification')
                    ->where('id', $notification->id)
                    ->update([
                        'status' => 'sent',
                        'sent_at' => date('Y-m-d H:i:s'),
                    ]);
                $results['sent']++;
            } catch (Exception $e) {
                DB::table('ahg_workflow_notification')
                    ->where('id', $notification->id)
                    ->update([
                        'status' => 'failed',
                        'error_message' => $e->getMessage(),
                        'retry_count' => DB::raw('retry_count + 1'),
                    ]);
                $results['failed']++;
            }
        }

        return $results;
    }

    /** Through the site's own mail settings (AHG Settings > Email). */
    protected function sendEmail(string $to, string $subject, string $body): bool
    {
        $base = rtrim((string) \sfConfig::get('app_siteBaseUrl', ''), '/');

        return \AhgCore\Services\EmailService::send(
            $to,
            trim((string) preg_replace('/\s+/u', ' ', $subject)),
            $body . "\n\nOpen your workflow tasks at:\n" . $base . "/index.php/workflow\n\n" . \sfConfig::get('app_siteTitle', '')
        );
    }

    // =========================================================================
    // DASHBOARD & STATISTICS
    // =========================================================================

    /**
     * Get dashboard statistics.
     */
    public function getDashboardStats(?int $userId = null): array
    {
        $stats = [
            'total_workflows' => DB::table('ahg_workflow')->where('is_active', 1)->count(),
            'pending_tasks' => DB::table('ahg_workflow_task')->where('status', 'pending')->count(),
            'claimed_tasks' => DB::table('ahg_workflow_task')->where('status', 'claimed')->count(),
            'completed_today' => DB::table('ahg_workflow_task')
                ->where('status', 'approved')
                ->whereDate('decision_at', date('Y-m-d'))
                ->count(),
            'overdue_tasks' => DB::table('ahg_workflow_task')
                ->whereNotNull('due_date')
                ->where('due_date', '<', date('Y-m-d'))
                ->whereNotIn('status', ['approved', 'rejected', 'cancelled'])
                ->count(),
        ];

        if ($userId) {
            $stats['my_tasks'] = DB::table('ahg_workflow_task')
                ->where('assigned_to', $userId)
                ->whereNotIn('status', ['approved', 'rejected', 'cancelled'])
                ->count();
            $stats['my_submissions'] = DB::table('ahg_workflow_task')
                ->where('submitted_by', $userId)
                ->whereNotIn('status', ['approved', 'rejected', 'cancelled'])
                ->count();
        }

        return $stats;
    }

    /**
     * Get recent activity.
     */
    public function getRecentActivity(int $limit = 20): array
    {
        $rows = DB::table('ahg_workflow_history as h')
            ->leftJoin('user as u', 'h.performed_by', '=', 'u.id')
            ->leftJoin('ahg_workflow as w', 'h.workflow_id', '=', 'w.id')
            ->leftJoin('information_object_i18n as ioi', function ($join) {
                $join->on('h.object_id', '=', 'ioi.id')->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->select('h.*', 'u.username', 'w.name as workflow_name', 'ioi.title as object_title')
            ->orderBy('h.performed_at', 'desc')
            ->limit($limit)
            ->get()
            ->toArray();

        return $this->decorateMentionTitles($rows);
    }

    // =========================================================================
    // HELPER METHODS
    // =========================================================================

    /**
     * Check if user can claim a task based on step requirements.
     */
    public function canUserClaimTask(int $userId, int $stepId): bool
    {
        $step = $this->getStep($stepId);
        if (!$step) {
            return false;
        }

        $userInfo = $this->getUserRoleAndClearance($userId);

        // Check role requirement
        if ($step->required_role_id && !in_array($step->required_role_id, $userInfo['roles'])) {
            return false;
        }

        // Check clearance requirement
        if ($step->required_clearance_level && $userInfo['clearance_level'] < $step->required_clearance_level) {
            return false;
        }

        // Check allowed users
        if ($step->allowed_user_ids) {
            $allowedUsers = json_decode($step->allowed_user_ids, true) ?: [];
            if (!empty($allowedUsers) && !in_array($userId, $allowedUsers)) {
                return false;
            }
        }

        // Check allowed groups
        if ($step->allowed_group_ids) {
            $allowedGroups = json_decode($step->allowed_group_ids, true) ?: [];
            if (!empty($allowedGroups)) {
                $userGroups = DB::table('acl_user_group')->where('user_id', $userId)->pluck('group_id')->toArray();
                if (empty(array_intersect($allowedGroups, $userGroups))) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Get user's role IDs and security clearance level.
     */
    protected function getUserRoleAndClearance(int $userId): array
    {
        // Get roles
        $roles = DB::table('acl_user_group')
            ->where('user_id', $userId)
            ->pluck('group_id')
            ->toArray();

        // Get clearance level from ahgSecurityClearancePlugin
        $clearance = DB::table('user_security_clearance')
            ->join('security_classification', 'security_classification.id', '=', 'user_security_clearance.classification_id')
            ->where('user_security_clearance.user_id', $userId)
            ->where('security_classification.active', 1)
            ->orderBy('security_classification.level', 'desc')
            ->select('security_classification.level as clearance_level')
            ->first();

        return [
            'roles' => $roles,
            'clearance_level' => $clearance->clearance_level ?? 0,
        ];
    }

    /**
     * Get users eligible for a step.
     */
    protected function getEligibleUsersForStep(int $stepId): array
    {
        $step = $this->getStep($stepId);
        if (!$step) {
            return [];
        }

        $query = DB::table('user')->where('active', 1);

        // Filter by allowed users if specified
        if ($step->allowed_user_ids) {
            $allowedUsers = json_decode($step->allowed_user_ids, true) ?: [];
            if (!empty($allowedUsers)) {
                $query->whereIn('id', $allowedUsers);
            }
        }

        // Filter by role if required
        if ($step->required_role_id) {
            $userIds = DB::table('acl_user_group')
                ->where('group_id', $step->required_role_id)
                ->pluck('user_id')
                ->toArray();
            $query->whereIn('id', $userIds);
        }

        // Filter by clearance if required
        if ($step->required_clearance_level) {
            $clearedUserIds = DB::table('user_security_clearance')
                ->join('security_classification', 'security_classification.id', '=', 'user_security_clearance.classification_id')
                ->where('security_classification.level', '>=', $step->required_clearance_level)
                ->where('security_classification.active', 1)
                ->pluck('user_security_clearance.user_id')
                ->toArray();
            $query->whereIn('id', $clearedUserIds);
        }

        return $query->select('id', 'email', 'username')->get()->toArray();
    }

    // =========================================================================
    // ESCALATION
    // =========================================================================

    /**
     * Process overdue tasks: escalate to designated user or revert to originator.
     * Call from cron: php symfony workflow:check-escalations
     */
    public function processEscalations(): array
    {
        $results = ['escalated' => 0, 'reverted' => 0, 'errors' => 0];

        // Find tasks past their due date that haven't been escalated yet
        $overdueTasks = DB::table('ahg_workflow_task as t')
            ->join('ahg_workflow_step as s', 't.workflow_step_id', '=', 's.id')
            ->join('ahg_workflow as w', 't.workflow_id', '=', 'w.id')
            ->whereNotNull('t.due_date')
            ->where('t.due_date', '<', date('Y-m-d'))
            ->whereNotIn('t.status', ['approved', 'rejected', 'cancelled', 'escalated'])
            ->whereNull('t.escalated_at')
            ->select('t.*', 's.escalation_user_id', 's.name as step_name', 'w.name as workflow_name', 'w.notification_enabled')
            ->get();

        foreach ($overdueTasks as $task) {
            try {
                $escalateToUserId = $task->escalation_user_id ?: $task->submitted_by;
                $isRevert = empty($task->escalation_user_id);

                DB::table('ahg_workflow_task')->where('id', $task->id)->update([
                    'status' => 'claimed',
                    'assigned_to' => $escalateToUserId,
                    'claimed_at' => date('Y-m-d H:i:s'),
                    'escalated_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);

                $comment = $isRevert
                    ? "Task overdue - reverted to originator after {$task->due_date}"
                    : "Task overdue - escalated after {$task->due_date}";

                $this->addHistory(
                    $task->id,
                    $task->workflow_id,
                    $task->workflow_step_id,
                    $task->object_id,
                    $task->object_type,
                    'escalated',
                    $task->status,
                    'claimed',
                    $escalateToUserId,
                    $comment
                );

                // Send notification
                if ($task->notification_enabled) {
                    $objectTitle = $this->titleForEmail((string) $this->getObjectTitle($task->object_id, $task->object_type), (int) $task->object_id, (string) $task->object_type);
                    $this->queueNotification(
                        $escalateToUserId,
                        'task_escalated',
                        "Escalated: {$task->step_name} - {$objectTitle}",
                        $isRevert
                            ? "The task '{$task->step_name}' for '{$objectTitle}' in workflow '{$task->workflow_name}' was overdue and has been returned to you as the originator."
                            : "The task '{$task->step_name}' for '{$objectTitle}' in workflow '{$task->workflow_name}' was overdue and has been escalated to you for action.",
                        $task->id
                    );
                }

                $isRevert ? $results['reverted']++ : $results['escalated']++;
            } catch (\Exception $e) {
                error_log("WorkflowService ESCALATION ERROR task {$task->id}: " . $e->getMessage());
                $results['errors']++;
            }
        }

        return $results;
    }

    /**
     * Get object title for notifications.
     */
    protected function getObjectTitle(int $objectId, string $objectType): string
    {
        if ($objectType === 'information_object') {
            $title = DB::table('information_object_i18n')
                ->where('id', $objectId)
                ->where('culture', \AtomExtensions\Helpers\CultureHelper::getCulture())
                ->value('title');
            if ($title) {
                return $title;
            }
        } elseif ($objectType === 'ahg_mention') {
            // Authority-resolution mention: the task title is the NER entity value.
            $value = DB::table('ahg_mention as m')
                ->join('ahg_ner_entity as n', 'n.id', '=', 'm.ner_entity_id')
                ->where('m.id', $objectId)
                ->value('n.entity_value');
            if ($value) {
                return $value;
            }
        } elseif ($objectType === 'researcher_submission') {
            $title = DB::table('researcher_submission')->where('id', $objectId)->value('title');
            if ($title) {
                return $title;
            }
        }
        return "Object #{$objectId}";
    }

    /**
     * Backfill object_title on a task / history list for authority-resolution
     * mention rows. The list queries leftJoin information_object_i18n on
     * object_id, which is the wrong table for object_type = 'ahg_mention'
     * (and the id spaces can collide), so the title is recomputed here.
     *
     * @param array $rows array of task/history stdClass rows (each carrying
     *                    object_type + object_id)
     * @return array the same rows, mutated in place
     */
    protected function decorateMentionTitles(array $rows): array
    {
        foreach ($rows as $row) {
            // These lists join information_object_i18n on object_id, the wrong table
            // for these types (and ids can collide), so their titles are recomputed.
            if (in_array($row->object_type ?? '', ['ahg_mention', 'researcher_submission'], true)) {
                $row->object_title = $this->getObjectTitle((int) $row->object_id, $row->object_type);
            }
        }

        return $rows;
    }

    // =========================================================================
    // AUDIT LOGGING
    // =========================================================================

    // =========================================================================
    // V2.0: QUEUES (#173)
    // =========================================================================

    /**
     * Get all queues with task counts.
     */
    public function getQueues(bool $includeInactive = false): array
    {
        $query = DB::table('ahg_workflow_queue');
        if (!$includeInactive) {
            $query->where('is_active', 1);
        }
        $queues = $query->orderBy('sort_order')->get()->toArray();

        foreach ($queues as &$queue) {
            $queue->task_count = DB::table('ahg_workflow_task')
                ->where('queue_id', $queue->id)
                ->whereNotIn('status', ['approved', 'rejected', 'cancelled'])
                ->count();

            $queue->overdue_count = DB::table('ahg_workflow_task')
                ->where('queue_id', $queue->id)
                ->whereNotIn('status', ['approved', 'rejected', 'cancelled'])
                ->whereNotNull('due_date')
                ->where('due_date', '<', date('Y-m-d'))
                ->count();
        }
        unset($queue);

        return $queues;
    }

    /**
     * Get a single queue by ID.
     */
    public function getQueue(int $id): ?object
    {
        return DB::table('ahg_workflow_queue')->where('id', $id)->first();
    }

    /**
     * Get queue stats (counts, overdue, average age).
     */
    public function getQueueStats(): array
    {
        $queues = $this->getQueues();
        $stats = [];

        foreach ($queues as $queue) {
            $tasks = DB::table('ahg_workflow_task')
                ->where('queue_id', $queue->id)
                ->whereNotIn('status', ['approved', 'rejected', 'cancelled'])
                ->get();

            $totalAge = 0;
            foreach ($tasks as $t) {
                $totalAge += (time() - strtotime($t->created_at));
            }

            $stats[] = [
                'queue' => $queue,
                'count' => $queue->task_count,
                'overdue' => $queue->overdue_count,
                'unassigned' => DB::table('ahg_workflow_task')
                    ->where('queue_id', $queue->id)
                    ->whereNull('assigned_to')
                    ->whereNotIn('status', ['approved', 'rejected', 'cancelled'])
                    ->count(),
                'avg_age_days' => count($tasks) > 0
                    ? round($totalAge / count($tasks) / 86400, 1)
                    : 0,
            ];
        }

        return $stats;
    }

    /**
     * Move a task to a queue.
     */
    public function moveToQueue(int $taskId, int $queueId, int $userId): void
    {
        $task = DB::table('ahg_workflow_task')->where('id', $taskId)->first();
        if (!$task) {
            throw new Exception("Task {$taskId} not found");
        }

        $oldQueueId = $task->queue_id;

        DB::table('ahg_workflow_task')->where('id', $taskId)->update([
            'queue_id' => $queueId,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $this->getEventService()->emit('queue_changed', [
            'task_id' => $taskId,
            'workflow_id' => $task->workflow_id,
            'step_id' => $task->workflow_step_id,
            'object_id' => $task->object_id,
            'object_type' => $task->object_type,
            'performed_by' => $userId,
            'metadata' => ['old_queue_id' => $oldQueueId, 'new_queue_id' => $queueId],
        ]);

        // Apply SLA from new queue
        try {
            require_once __DIR__ . '/WorkflowSlaService.php';
            $slaService = new WorkflowSlaService();
            $slaService->applyPolicy($taskId, $userId);
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // SLA application is non-fatal
        }
    }

    // =========================================================================
    // V2.0: ASSIGNMENT MODEL (#173)
    // =========================================================================

    /**
     * Assign task to self (claim).
     */
    public function assignToMe(int $taskId, int $userId): void
    {
        $this->claimTask($taskId, $userId);
    }

    /**
     * Direct assignment to a specific user.
     */
    public function assignToUser(int $taskId, int $userId, int $performedBy): void
    {
        $task = DB::table('ahg_workflow_task')->where('id', $taskId)->first();
        if (!$task) {
            throw new Exception("Task {$taskId} not found");
        }

        $oldAssignee = $task->assigned_to;

        DB::table('ahg_workflow_task')->where('id', $taskId)->update([
            'assigned_to' => $userId,
            'status' => 'claimed',
            'claimed_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $this->getEventService()->emitReassignment(
            $taskId, $task->object_id, $performedBy, $oldAssignee, $userId,
            ['workflow_id' => $task->workflow_id, 'step_id' => $task->workflow_step_id, 'object_type' => $task->object_type]
        );

        // Notify assigned user
        $objectTitle = $this->titleForEmail((string) $this->getObjectTitle($task->object_id, $task->object_type), (int) $task->object_id, (string) $task->object_type);
        $this->queueNotification($userId, 'task_assigned', "Task assigned: {$objectTitle}", "You have been assigned a workflow task for '{$objectTitle}'.", $taskId);
    }

    /**
     * Pool assignment to a group (all group members see it).
     */
    public function assignToTeam(int $taskId, int $groupId, int $performedBy): void
    {
        $task = DB::table('ahg_workflow_task')->where('id', $taskId)->first();
        if (!$task) {
            throw new Exception("Task {$taskId} not found");
        }

        // Unassign from specific user, set pool_enabled on step
        DB::table('ahg_workflow_task')->where('id', $taskId)->update([
            'assigned_to' => null,
            'status' => 'pending',
            'claimed_at' => null,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        // Update step's allowed_group_ids to include this group
        $step = DB::table('ahg_workflow_step')->where('id', $task->workflow_step_id)->first();
        if ($step) {
            $groupIds = json_decode($step->allowed_group_ids ?? '[]', true) ?: [];
            if (!in_array($groupId, $groupIds)) {
                $groupIds[] = $groupId;
                DB::table('ahg_workflow_step')
                    ->where('id', $step->id)
                    ->update(['allowed_group_ids' => json_encode($groupIds)]);
            }
        }

        $this->getEventService()->emit('reassigned', [
            'task_id' => $taskId,
            'workflow_id' => $task->workflow_id,
            'step_id' => $task->workflow_step_id,
            'object_id' => $task->object_id,
            'object_type' => $task->object_type,
            'performed_by' => $performedBy,
            'metadata' => ['assignment_type' => 'team', 'group_id' => $groupId],
            'comment' => "Assigned to team (group #{$groupId})",
        ]);
    }

    /**
     * Unassign a task (release back to pool).
     */
    public function unassign(int $taskId, int $performedBy): void
    {
        $this->releaseTask($taskId, $performedBy, 'Unassigned by administrator');
    }

    // =========================================================================
    // V2.0: MY WORK / TEAM WORK (#173)
    // =========================================================================

    /**
     * Get all tasks assigned to a user across all queues, with SLA data.
     */
    public function getMyWork(int $userId, array $filters = []): array
    {
        $query = DB::table('ahg_workflow_task as t')
            ->leftJoin('ahg_workflow_queue as q', 't.queue_id', '=', 'q.id')
            ->leftJoin('ahg_workflow as w', 't.workflow_id', '=', 'w.id')
            ->leftJoin('ahg_workflow_step as s', 't.workflow_step_id', '=', 's.id')
            ->leftJoin('information_object_i18n as ioi', function ($join) {
                $join->on('t.object_id', '=', 'ioi.id')
                     ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->where('t.assigned_to', $userId)
            ->whereNotIn('t.status', ['approved', 'rejected', 'cancelled'])
            ->select(
                't.*',
                'q.name as queue_name', 'q.slug as queue_slug', 'q.color as queue_color', 'q.icon as queue_icon',
                'w.name as workflow_name',
                's.name as step_name',
                'ioi.title as object_title'
            );

        if (!empty($filters['queue_id'])) {
            $query->where('t.queue_id', $filters['queue_id']);
        }
        if (!empty($filters['status'])) {
            $query->where('t.status', $filters['status']);
        }
        if (!empty($filters['priority'])) {
            $query->where('t.priority', $filters['priority']);
        }

        $tasks = $query->orderByRaw("FIELD(t.priority, 'urgent', 'high', 'normal', 'low')")
            ->orderBy('t.due_date')
            ->get()
            ->toArray();

        $tasks = $this->decorateMentionTitles($tasks);

        // Attach SLA data
        require_once __DIR__ . '/WorkflowSlaService.php';
        $slaService = new WorkflowSlaService();
        foreach ($tasks as &$task) {
            $task->sla = (object) $slaService->computeForTask($task);
        }
        unset($task);

        return $tasks;
    }

    /**
     * Open tasks for the Bulk Operations page, optionally by queue and status.
     */
    public function getOpenTasks(array $filters = [], int $limit = 200): array
    {
        $query = DB::table('ahg_workflow_task as t')
            ->leftJoin('ahg_workflow_queue as q', 't.queue_id', '=', 'q.id')
            ->leftJoin('information_object_i18n as ioi', function ($join) {
                $join->on('t.object_id', '=', 'ioi.id')
                     ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->whereNotIn('t.status', ['approved', 'rejected', 'cancelled'])
            ->select('t.id', 't.status', 't.priority', 't.assigned_to', 'q.name as queue_name', 'ioi.title as object_title');

        if (!empty($filters['queue_id'])) {
            $query->where('t.queue_id', $filters['queue_id']);
        }
        if (!empty($filters['status'])) {
            $query->where('t.status', $filters['status']);
        }

        return $query->orderByRaw("FIELD(t.priority, 'urgent', 'high', 'normal', 'low')")
            ->orderBy('t.id')
            ->limit($limit)
            ->get()
            ->toArray();
    }

    /**
     * Get tasks for a team (by ACL group), with SLA data.
     */
    public function getTeamWork(int $groupId, array $filters = []): array
    {
        $userIds = DB::table('acl_user_group')
            ->where('group_id', $groupId)
            ->pluck('user_id')
            ->toArray();

        if (empty($userIds)) {
            return [];
        }

        $query = DB::table('ahg_workflow_task as t')
            ->leftJoin('ahg_workflow_queue as q', 't.queue_id', '=', 'q.id')
            ->leftJoin('ahg_workflow as w', 't.workflow_id', '=', 'w.id')
            ->leftJoin('ahg_workflow_step as s', 't.workflow_step_id', '=', 's.id')
            ->leftJoin('user as u', 't.assigned_to', '=', 'u.id')
            ->leftJoin('actor_i18n as ai', function ($join) {
                $join->on('u.id', '=', 'ai.id')
                     ->where('ai.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->leftJoin('information_object_i18n as ioi', function ($join) {
                $join->on('t.object_id', '=', 'ioi.id')
                     ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->whereIn('t.assigned_to', $userIds)
            ->whereNotIn('t.status', ['approved', 'rejected', 'cancelled'])
            ->select(
                't.*',
                'q.name as queue_name', 'q.slug as queue_slug', 'q.color as queue_color',
                'w.name as workflow_name',
                's.name as step_name',
                DB::raw('COALESCE(ai.authorized_form_of_name, u.username) as assignee_name'),
                'ioi.title as object_title'
            );

        if (!empty($filters['queue_id'])) {
            $query->where('t.queue_id', $filters['queue_id']);
        }

        $tasks = $query->orderByRaw("FIELD(t.priority, 'urgent', 'high', 'normal', 'low')")
            ->orderBy('t.due_date')
            ->get()
            ->toArray();

        $tasks = $this->decorateMentionTitles($tasks);

        require_once __DIR__ . '/WorkflowSlaService.php';
        $slaService = new WorkflowSlaService();
        foreach ($tasks as &$task) {
            $task->sla = (object) $slaService->computeForTask($task);
        }
        unset($task);

        return $tasks;
    }

    // =========================================================================
    // V2.0: PRIORITY & DUE DATE CHANGES
    // =========================================================================

    /**
     * Change task priority with audit event.
     */
    public function changePriority(int $taskId, string $newPriority, int $userId): void
    {
        $task = DB::table('ahg_workflow_task')->where('id', $taskId)->first();
        if (!$task) {
            throw new Exception("Task {$taskId} not found");
        }

        $oldPriority = $task->priority;

        DB::table('ahg_workflow_task')->where('id', $taskId)->update([
            'priority' => $newPriority,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $this->getEventService()->emitPriorityChange(
            $taskId, $task->object_id, $userId, $oldPriority, $newPriority,
            ['workflow_id' => $task->workflow_id, 'step_id' => $task->workflow_step_id, 'object_type' => $task->object_type]
        );
    }

    /**
     * Change task due date with audit event.
     */
    public function changeDueDate(int $taskId, string $newDueDate, int $userId, string $reason = ''): void
    {
        $task = DB::table('ahg_workflow_task')->where('id', $taskId)->first();
        if (!$task) {
            throw new Exception("Task {$taskId} not found");
        }

        $oldDate = $task->due_date;

        DB::table('ahg_workflow_task')->where('id', $taskId)->update([
            'due_date' => $newDueDate,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $this->getEventService()->emitDueDateChange(
            $taskId, $task->object_id, $userId, $oldDate, $newDueDate,
            ['workflow_id' => $task->workflow_id, 'step_id' => $task->workflow_step_id, 'object_type' => $task->object_type]
        );
    }

    // =========================================================================
    // AUDIT LOGGING
    // =========================================================================

    protected function logAudit(string $action, string $entityType, int $entityId, array $oldValues, array $newValues, ?string $title = null): void
    {
        try {
            $auditServicePath = sfConfig::get('sf_root_dir') . '/plugins/ahgAuditTrailPlugin/lib/Services/AhgAuditService.php';
            if (file_exists($auditServicePath)) {
                require_once $auditServicePath;
            }

            if (class_exists('AhgAuditTrail\\Services\\AhgAuditService')) {
                $changedFields = [];
                foreach ($newValues as $key => $val) {
                    if (($oldValues[$key] ?? null) !== $val) {
                        $changedFields[] = $key;
                    }
                }

                \AhgAuditTrail\Services\AhgAuditService::logAction(
                    $action,
                    $entityType,
                    $entityId,
                    [
                        'title' => $title,
                        'module' => 'ahgWorkflowPlugin',
                        'action_name' => $action,
                        'old_values' => $oldValues,
                        'new_values' => $newValues,
                        'changed_fields' => $changedFields,
                    ]
                );
            }
        } catch (Exception $e) {
            error_log("WorkflowService AUDIT ERROR: " . $e->getMessage());
        }
    }
}
