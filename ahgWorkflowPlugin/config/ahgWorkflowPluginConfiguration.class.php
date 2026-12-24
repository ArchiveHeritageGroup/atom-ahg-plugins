<?php

class ahgWorkflowPluginConfiguration extends sfPluginConfiguration
{
    public static $summary = 'Configurable approval workflow system for archival submissions';
    public static $version = '1.0.0';

    public function contextLoadFactories(sfEvent $event)
    {
        $context = $event->getSubject();
        $context->getConfiguration()->loadHelpers(['Asset', 'Url']);
    }

    public function initialize()
    {
        // Remove this plugin's rows for a deleted description.
        $this->dispatcher->connect('ahg.information_object.deleted', [$this, 'onDescriptionDeleted']);


        // Navigation entry, contributed by the plugin rather than named by the
        // theme.
        //
        // These modules were reachable only because ahgThemeB5Plugin hardcodes
        // them in its own admin menu, so on a stock AtoM install - which is what
        // the published bundles target - the plugin installed, worked, and had
        // nowhere to click from. ahgCorePlugin renders these into AtoM's own
        // quick-links menu when the theme is absent, so the entry now follows
        // the plugin and disappears with it. Issue #292.
        if (class_exists('AhgNav')) {
            AhgNav::register('manage', 'workflow_dashboard', [
                'route' => ['module' => 'workflow', 'action' => 'dashboard'],
                'label' => 'Workflow dashboard',
                'credentials' => ['editor', 'administrator'],
                'weight' => 400,
            ]);
            AhgNav::register('manage', 'workflow_admin', [
                'route' => ['module' => 'workflow', 'action' => 'admin'],
                'label' => 'Workflows and diagrams',
                'credentials' => ['administrator'],
                'weight' => 401,
            ]);
            AhgNav::register('manage', 'workflow_spectrumDashboard', [
                'route' => ['module' => 'workflow', 'action' => 'spectrumDashboard'],
                'label' => 'Collections Procedures compliance',
                'credentials' => ['editor', 'administrator'],
                'weight' => 402,
            ]);
            AhgNav::register('manage', 'workflow_spectrumChain', [
                'route' => ['module' => 'workflow', 'action' => 'spectrumChain'],
                'label' => 'Collections Procedures chain rules',
                'credentials' => ['administrator'],
                'weight' => 403,
            ]);
        }
        $this->dispatcher->connect('context.load_factories', [$this, 'contextLoadFactories']);
        $this->dispatcher->connect('routing.load_configuration', [$this, 'addRoutes']);

        // "Submit for review" / open task on the record page (no theme change).
        require_once __DIR__ . '/../lib/Listeners/WorkflowRecordInjector.php';
        $this->dispatcher->connect('response.filter_content', ['\\AhgWorkflowPlugin\\Listeners\\WorkflowRecordInjector', 'filter']);

        $enabledModules = sfConfig::get('sf_enabled_modules');
        $enabledModules[] = 'workflow';
        sfConfig::set('sf_enabled_modules', $enabledModules);
    }

    public function addRoutes(sfEvent $event)
    {
        $router = new \AtomFramework\Routing\RouteLoader('workflow');

        // Dashboard
        $router->any('workflow_dashboard', '/workflow', 'dashboard');
        $router->any('workflow_index', '/workflow/dashboard', 'dashboard');

        // My Tasks
        $router->any('workflow_my_tasks', '/workflow/my-tasks', 'myTasks');

        // Task Pool
        $router->any('workflow_pool', '/workflow/pool', 'pool');

        // Task actions
        $router->any('workflow_claim_task', '/workflow/task/:id/claim', 'claimTask', ['id' => '\d+']);
        $router->any('workflow_release_task', '/workflow/task/:id/release', 'releaseTask', ['id' => '\d+']);
        $router->any('workflow_approve_task', '/workflow/task/:id/approve', 'approveTask', ['id' => '\d+']);
        $router->any('workflow_reject_task', '/workflow/task/:id/reject', 'rejectTask', ['id' => '\d+']);
        $router->any('workflow_resubmit_task', '/workflow/task/:id/resubmit', 'resubmitTask', ['id' => '\d+']);
        $router->any('workflow_view_task', '/workflow/task/:id', 'viewTask', ['id' => '\d+']);

        // History
        $router->any('workflow_history', '/workflow/history', 'history');
        $router->any('workflow_object_history', '/workflow/history/:object_id', 'objectHistory', ['object_id' => '\d+']);

        // Admin: Workflow configuration
        $router->any('workflow_admin', '/workflow/admin', 'admin');
        $router->any('workflow_create', '/workflow/admin/create', 'createWorkflow');
        $router->any('workflow_edit', '/workflow/admin/edit/:id', 'editWorkflow', ['id' => '\d+']);
        $router->any('workflow_delete', '/workflow/admin/delete/:id', 'deleteWorkflow', ['id' => '\d+']);

        // Step management
        $router->any('workflow_add_step', '/workflow/admin/:workflow_id/step/add', 'addStep', ['workflow_id' => '\d+']);
        $router->any('workflow_edit_step', '/workflow/admin/step/:id/edit', 'editStep', ['id' => '\d+']);
        $router->any('workflow_delete_step', '/workflow/admin/step/:id/delete', 'deleteStep', ['id' => '\d+']);
        $router->any('workflow_reorder_steps', '/workflow/admin/:workflow_id/steps/reorder', 'reorderSteps', ['workflow_id' => '\d+']);

        // Start workflow (triggered when submitting item)
        $router->any('workflow_start', '/workflow/start/:object_id', 'startWorkflow', ['object_id' => '\d+']);

        // V2.0: Timeline (#172)
        $router->any('workflow_timeline', '/workflow/timeline/:object_id', 'timeline', ['object_id' => '\d+']);

        // V2.0: Queues (#173)
        $router->any('workflow_queues', '/workflow/queues', 'queues');

        // V2.0: My Work / Team Work (#173)
        $router->any('workflow_my_work', '/workflow/my-work', 'myWork');
        $router->any('workflow_team_work', '/workflow/team-work', 'teamWork');

        // V2.0: Overdue dashboard (#174)
        $router->any('workflow_overdue', '/workflow/overdue', 'overdue');

        // V2.0: Bulk operations (#175)
        $router->any('workflow_bulk_preview', '/workflow/bulk/preview', 'bulkPreview');
        $router->any('workflow_bulk_execute', '/workflow/bulk/execute', 'bulkExecute');

        // Publish Gates (#176)
        $router->any('workflow_publish_readiness', '/workflow/publish-readiness/:object_id', 'publishReadiness', ['object_id' => '\d+']);
        $router->any('workflow_publish_simulate', '/workflow/publish-simulate/:object_id', 'publishSimulate', ['object_id' => '\d+']);
        $router->any('workflow_publish_execute', '/workflow/publish-execute/:object_id', 'publishExecute', ['object_id' => '\d+']);
        $router->any('workflow_gate_admin', '/workflow/admin/gates', 'gateAdmin');
        $router->any('workflow_gate_rule_edit', '/workflow/admin/gates/:id/edit', 'gateRuleEdit', ['id' => '\d+']);
        $router->any('workflow_gate_rule_delete', '/workflow/admin/gates/:id/delete', 'gateRuleDelete', ['id' => '\d+']);

        // Change Summary (#177)
        $router->any('workflow_change_summary', '/workflow/change-summary', 'changeSummary');

        // API endpoints for AJAX
        $router->any('workflow_api_stats', '/workflow/api/stats', 'apiStats');
        $router->any('workflow_api_tasks', '/workflow/api/tasks', 'apiTasks');
        $router->any('workflow_api_sla', '/workflow/api/sla', 'apiSlaStatus');

        $router->register($event->getSubject());
    }

    /**
     * A description was deleted. Its open workflow tasks. Workflow history stays.
     */
    public function onDescriptionDeleted(sfEvent $event)
    {
        $id = (int) ($event['id'] ?? 0);
        if ($id <= 0) {
            return;
        }
        try {
            if (\Illuminate\Database\Capsule\Manager::schema()->hasTable('ahg_workflow_task')) {
                \Illuminate\Database\Capsule\Manager::table('ahg_workflow_task')->where('object_id', $id)->delete();
            }
            // Per-object procedure compliance is derived state with no FK; it outlived
            // the description. ahg_workflow_history is kept on purpose (audit record).
            if (\Illuminate\Database\Capsule\Manager::schema()->hasTable('ahg_spectrum_object_compliance')) {
                \Illuminate\Database\Capsule\Manager::table('ahg_spectrum_object_compliance')->where('object_id', $id)->where('object_type', 'information_object')->delete();
            }
        } catch (\Throwable $e) {
            error_log('ahgWorkflowPlugin.delete_cleanup_failed: '.$id.': '.$e->getMessage());
        }
    }
}
