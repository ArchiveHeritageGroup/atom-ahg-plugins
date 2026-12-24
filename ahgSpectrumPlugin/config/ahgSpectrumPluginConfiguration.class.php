<?php
class ahgSpectrumPluginConfiguration extends sfPluginConfiguration
{
    public static $summary = 'Spectrum 5.1 Museum Procedures Plugin';
    public static $version = '1.1.5';
    public static $dependencies = [];
    public static $dependents = [];

    public function initialize()
    {
        // Remove this plugin's rows for a deleted description.
        $this->dispatcher->connect('ahg.information_object.deleted', [$this, 'onDescriptionDeleted']);


        // Show where a record physically is, on the record itself.
        //
        // spectrum_location and spectrum_movement have always held building,
        // room, shelf, every move with its reason and handler, and a planned
        // return date - and none of it appeared on a description. You had to
        // know these screens existed and go to them. See LocationInjector.
        require_once __DIR__.'/../lib/Listeners/LocationInjector.php';
        $this->dispatcher->connect('response.filter_content', ['\AhgSpectrum\Listeners\LocationInjector', 'filter']);

        // Outcome handlers: what a procedure produces when it reaches a state.
        //
        // Required explicitly, and the interface before the class that implements
        // it, because nested lib/ directories are not reliably picked up by the
        // autoload cache here - the Listeners above are required for the same
        // reason. A handler that fails to load would otherwise turn into a
        // silently skipped outcome rather than an error.
        require_once __DIR__.'/../lib/Outcomes/SpectrumOutcomeHandler.class.php';
        require_once __DIR__.'/../lib/Outcomes/HeritageRevaluationOutcome.class.php';
        require_once __DIR__.'/../lib/Outcomes/ConservationRecordOutcome.class.php';

        // Navigation contributed to the theme. The theme renders whatever is
        // registered and knows nothing about this plugin: previously it named
        // '@spectrum_my_tasks' directly and called ahgSpectrumWorkflowService
        // itself, so a site with the theme but without this plugin fatalled.
        if (class_exists('AhgNav')) {
            AhgNav::register('user', 'spectrum_my_tasks', [
                'route' => '@spectrum_my_tasks',
                'label' => 'My Tasks',
                'icon' => 'fas fa-clipboard-list',
                'section' => 'Tasks',
                'weight' => 10,
                'badge' => static function () {
                    if (!class_exists('ahgSpectrumWorkflowService')) {
                        return null;
                    }

                    return ahgSpectrumWorkflowService::countOpenTasksForUser(
                        sfContext::getInstance()->getUser()->getUserID()
                    );
                },
            ]);
            AhgNav::register('user', 'spectrum_dashboard', [
                'route' => '@spectrum_dashboard',
                'label' => 'Workflow Dashboard',
                'icon' => 'fas fa-tachometer-alt',
                'section' => 'Tasks',
                'weight' => 20,
            ]);
        }
        $this->dispatcher->connect('routing.load_configuration', [$this, 'addRoutes']);

        // Standing notice for outstanding procedure tasks. Registered here so it
        // exists only while this plugin is enabled.
        require_once __DIR__.'/../lib/Listeners/TaskNoticeInjector.php';
        $this->dispatcher->connect('response.filter_content', ['\AhgSpectrumPlugin\Listeners\TaskNoticeInjector', 'filter']);
        
        // Enable modules
        $enabledModules = sfConfig::get('sf_enabled_modules', []);
        $enabledModules[] = 'spectrum';
        $enabledModules[] = 'spectrumReports';
        $enabledModules[] = 'spectrumApi';
        sfConfig::set('sf_enabled_modules', array_unique($enabledModules));
    }

    public function addRoutes(sfEvent $event)
    {
        $routing = $event->getSubject();

        // Spectrum core module
        $spectrum = new \AtomFramework\Routing\RouteLoader('spectrum');

        // Core spectrum routes
        $spectrum->any('spectrum_index', '/:slug/spectrum', 'index');
        $spectrum->any('spectrum_label', '/:slug/spectrum/label', 'label');
        $spectrum->any('spectrum_object_entry', '/:slug/spectrum/object-entry', 'objectEntry');
        $spectrum->any('spectrum_valuation', '/:slug/spectrum/valuation', 'valuation');
        $spectrum->any('spectrum_procedure_record', '/:slug/spectrum/record/:type', 'procedureRecord');
        $spectrum->any('spectrum_label_png', '/:slug/spectrum/label.png', 'labelPng');
        $spectrum->any('spectrum_workflow', '/spectrum/:slug/workflow', 'workflow');
        $spectrum->any('spectrum_workflow_update', '/spectrum/:slug/workflow/update', 'workflowUpdate');
        $spectrum->any('spectrum_workflow_transition', '/spectrum/:slug/workflow/transition', 'workflowTransition');
        $spectrum->any('spectrum_workflow_steps', '/spectrum/:slug/workflow/steps', 'workflowSteps');
        $spectrum->any('spectrum_workflow_steps_mode', '/spectrum/:slug/workflow/steps-mode', 'workflowStepsMode');

        // Evidence attached to a procedure step.
        //
        // Download is by evidence id and re-checks authorisation against the
        // record, rather than trusting the id. Files live outside the web root,
        // so this action is the only way to reach one.
        $spectrum->post('spectrum_evidence_upload', '/spectrum/:slug/workflow/evidence', 'evidenceUpload');
        $spectrum->any('spectrum_evidence_download', '/spectrum/evidence/:id/download', 'evidenceDownload', ['id' => '\d+']);
        $spectrum->post('spectrum_evidence_delete', '/spectrum/evidence/:id/delete', 'evidenceDelete', ['id' => '\d+']);

        // Outcome proposals raised by a procedure, and the decision on them.
        $spectrum->any('spectrum_outcomes', '/spectrum/outcomes', 'outcomes');
        $spectrum->post('spectrum_outcome_decide', '/spectrum/outcomes/:id/decide', 'outcomeDecide', ['id' => '\d+']);

        // Dashboard routes
        $spectrum->any('spectrum_dashboard', '/spectrum/dashboard', 'dashboard');
        $spectrum->any('spectrum_emergency_plan', '/spectrum/emergency-plan', 'emergencyPlan');
        $spectrum->any('spectrum_documentation_backlog', '/spectrum/documentation-backlog', 'documentationBacklog');
        $spectrum->any('spectrum_inventory', '/spectrum/inventory', 'inventory');
        $spectrum->any('spectrum_inventory_not_found', '/spectrum/inventory/not-found', 'inventoryNotFound');
        $spectrum->any('spectrum_inventory_round', '/spectrum/inventory/:id', 'inventoryRound', ['id' => '\d+']);
        $spectrum->any('spectrum_my_tasks', '/spectrum/my-tasks', 'myTasks');
        $spectrum->any('spectrum_grap_dashboard', '/:slug/spectrum/grap', 'grapDashboard');
        $spectrum->any('spectrum_loan_dashboard', '/spectrum/loans', 'loanDashboard');

        // General (institution-level) procedures
        $spectrum->any('spectrum_general', '/spectrum/general', 'general');
        $spectrum->any('spectrum_general_workflow', '/spectrum/general/workflow', 'generalWorkflow');
        $spectrum->any('spectrum_general_workflow_transition', '/spectrum/general/workflow/transition', 'generalWorkflowTransition');

        // Condition routes
        $spectrum->any('spectrum_condition_photos', '/:slug/spectrum/condition-photos', 'conditionPhotos');
        $spectrum->any('procedures_condition_photo_file', '/procedures/condition-photo/:id/file', 'conditionPhotoFile', ['id' => '\d+']);
        $spectrum->any('spectrum_condition_report', '/:slug/spectrum/condition-report', 'conditionReport');

        // Compliance routes
        $spectrum->any('spectrum_security_compliance', '/:slug/spectrum/security', 'securityCompliance');

        // Annotation routes
        $spectrum->any('spectrum_annotation_save', '/spectrum/annotation/save', 'annotationSave');
        $spectrum->any('spectrum_annotation_get', '/spectrum/annotation/get/:photo_id', 'annotationGet');

        // Photo management
        $spectrum->any('spectrum_photo_delete', '/spectrum/photo/delete/:photo_id', 'photoDelete');
        $spectrum->any('spectrum_photo_primary', '/spectrum/photo/primary/:photo_id', 'photoSetPrimary');
        $spectrum->any('spectrum_photo_rotate', '/spectrum/photo/rotate/:photo_id', 'photoRotate');
        $spectrum->any('spectrum_photo_update', '/spectrum/photo/update/:photo_id', 'photoUpdate');

        // Provenance
        $spectrum->any('spectrum_provenance_ajax', '/spectrum/provenance/ajax', 'provenanceAjax');

        // Admin routes
        $spectrum->any('spectrum_export', '/spectrum/export', 'export');

        $spectrum->register($routing);

        // Spectrum API module
        $spectrumApi = new \AtomFramework\Routing\RouteLoader('spectrumApi');
        $spectrumApi->any('spectrum_api_events', '/api/spectrum/events', 'eventApi');
        $spectrumApi->any('spectrum_api_object_events', '/api/spectrum/objects/:object_id/events', 'eventApi');
        $spectrumApi->any('spectrum_api_statistics', '/api/spectrum/statistics', 'statisticsApi');
        $spectrumApi->register($routing);

        // Spectrum Reports module
        $spectrumReports = new \AtomFramework\Routing\RouteLoader('spectrumReports');
        $spectrumReports->any('spectrum_reports_index', '/spectrumReports', 'index');
        $spectrumReports->any('spectrum_reports_loans', '/spectrumReports/loans', 'loans');
        $spectrumReports->any('spectrum_reports_conditions', '/spectrumReports/conditions', 'conditions');
        $spectrumReports->any('spectrum_reports_valuations', '/spectrumReports/valuations', 'valuations');
        $spectrumReports->any('spectrum_reports_movements', '/spectrumReports/movements', 'movements');
        $spectrumReports->any('spectrum_reports_acquisitions', '/spectrumReports/acquisitions', 'acquisitions');
        $spectrumReports->any('spectrum_reports_conservation', '/spectrumReports/conservation', 'conservation');
        $spectrumReports->any('spectrum_reports_object_entry', '/spectrumReports/objectEntry', 'objectEntry');
        $spectrumReports->register($routing);
    }

    /**
     * A description was deleted. Its procedure workflow state, notifications, evidence and outcome proposals. History stays.
     */
    public function onDescriptionDeleted(sfEvent $event)
    {
        $id = (int) ($event['id'] ?? 0);
        if ($id <= 0) {
            return;
        }
        try {
            if (\Illuminate\Database\Capsule\Manager::schema()->hasTable('spectrum_workflow_state')) {
                \Illuminate\Database\Capsule\Manager::table('spectrum_workflow_state')->where('record_id', $id)->delete();
            }
            if (\Illuminate\Database\Capsule\Manager::schema()->hasTable('spectrum_workflow_step_state')) {
                \Illuminate\Database\Capsule\Manager::table('spectrum_workflow_step_state')->where('record_id', $id)->delete();
            }
            if (\Illuminate\Database\Capsule\Manager::schema()->hasTable('spectrum_workflow_notification')) {
                \Illuminate\Database\Capsule\Manager::table('spectrum_workflow_notification')->where('record_id', $id)->delete();
            }
            // Evidence and outcome proposals are keyed by record_id with no FK, so
            // they outlived the description. Evidence goes through the service so
            // the stored file is removed with its row.
            if (\Illuminate\Database\Capsule\Manager::schema()->hasTable('spectrum_evidence')) {
                require_once __DIR__.'/../lib/SpectrumEvidenceService.class.php';
                $evidenceIds = \Illuminate\Database\Capsule\Manager::table('spectrum_evidence')->where('record_id', $id)->pluck('id');
                foreach ($evidenceIds as $evidenceId) {
                    \SpectrumEvidenceService::delete((int) $evidenceId);
                }
            }
            if (\Illuminate\Database\Capsule\Manager::schema()->hasTable('spectrum_outcome_proposal')) {
                \Illuminate\Database\Capsule\Manager::table('spectrum_outcome_proposal')->where('record_id', $id)->delete();
            }
            // Kept on purpose: spectrum_workflow_history, spectrum_procedure_history and
            // spectrum_conservation_treatment are the audit record of what was done.
        } catch (\Throwable $e) {
            error_log('ahgSpectrumPlugin.delete_cleanup_failed: '.$id.': '.$e->getMessage());
        }
    }
}
