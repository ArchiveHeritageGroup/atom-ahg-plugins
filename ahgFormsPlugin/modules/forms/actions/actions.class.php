<?php

use AtomFramework\Http\Controllers\AhgController;
/**
 * Forms module actions.
 */
class formsActions extends AhgController
{
    /**
     * Dashboard / index.
     */
    public function executeIndex($request)
    {
        $this->checkAdmin();

        require_once $this->config('sf_root_dir') . '/plugins/ahgFormsPlugin/lib/Services/FormService.php';
        $service = new \ahgFormsPlugin\Services\FormService();

        $this->templates = $service->getTemplates();
        $this->stats = $service->getStatistics();
    }

    /**
     * List templates.
     */
    public function executeTemplates($request)
    {
        $this->checkAdmin();

        require_once $this->config('sf_root_dir') . '/plugins/ahgFormsPlugin/lib/Services/FormService.php';
        $service = new \ahgFormsPlugin\Services\FormService();

        $type = $request->getParameter('type');
        $this->templates = $service->getTemplates($type);
        $this->currentType = $type;
    }

    /**
     * Create new template.
     */
    public function executeTemplateCreate($request)
    {
        $this->checkAdmin();

        if ($request->isMethod('post')) {
            require_once $this->config('sf_root_dir') . '/plugins/ahgFormsPlugin/lib/Services/FormService.php';
            $service = new \ahgFormsPlugin\Services\FormService();

            $templateId = $service->createTemplate([
                'name' => $request->getParameter('name'),
                'description' => $request->getParameter('description'),
                'form_type' => $request->getParameter('form_type'),
                'config' => [
                    'layout' => $request->getParameter('layout', 'single'),
                ],
            ]);

            $this->redirect(['module' => 'forms', 'action' => 'builder', 'id' => $templateId]);
        }
    }

    /**
     * Edit template.
     */
    public function executeTemplateEdit($request)
    {
        $this->checkAdmin();

        require_once $this->config('sf_root_dir') . '/plugins/ahgFormsPlugin/lib/Services/FormService.php';
        $service = new \ahgFormsPlugin\Services\FormService();

        $this->template = $service->getTemplate((int) $request->getParameter('id'));
        $this->forward404Unless($this->template);

        if ($request->isMethod('post')) {
            $service->updateTemplate($this->template->id, [
                'name' => $request->getParameter('name'),
                'description' => $request->getParameter('description'),
                'config' => json_decode($request->getParameter('config_json'), true),
                'is_default' => $request->getParameter('is_default') ? true : false,
            ]);

            $this->redirect(['module' => 'forms', 'action' => 'templates']);
        }

        // #187: there is no templateEditSuccess.php view — the drag-drop builder is
        // the template editor. On GET, send the user there instead of 500ing.
        $this->redirect(['module' => 'forms', 'action' => 'builder', 'id' => $this->template->id]);
    }

    /**
     * Delete template.
     */
    public function executeTemplateDelete($request)
    {
        $this->checkAdmin();

        require_once $this->config('sf_root_dir') . '/plugins/ahgFormsPlugin/lib/Services/FormService.php';
        $service = new \ahgFormsPlugin\Services\FormService();

        $id = (int) $request->getParameter('id');
        // Delete only on POST, after the confirmation page (it deleted on a plain GET).
        if (!$request->isMethod('post')) {
            $template = \Illuminate\Database\Capsule\Manager::table('ahg_form_template')->where('id', $id)->first();
            $this->forward404Unless($template && !$template->is_system);
            $this->what = 'form template';
            $this->detail = $template->name;
            $this->back = ['module' => 'forms', 'action' => 'templates'];
            $this->setTemplate('deleteConfirm');

            return sfView::SUCCESS;
        }
        $service->deleteTemplate($id);

        $this->redirect(['module' => 'forms', 'action' => 'templates']);
    }

    /**
     * Clone template.
     */
    public function executeTemplateClone($request)
    {
        $this->checkAdmin();

        require_once $this->config('sf_root_dir') . '/plugins/ahgFormsPlugin/lib/Services/FormService.php';
        $service = new \ahgFormsPlugin\Services\FormService();

        $sourceId = (int) $request->getParameter('id');
        $source = $service->getTemplate($sourceId);
        $this->forward404Unless($source);

        if ($request->isMethod('post')) {
            $name = trim((string) $request->getParameter('name')) ?: 'Copy of ' . $source->name;
            $newId = $service->cloneTemplate($sourceId, mb_substr($name, 0, 255));
            $this->redirect(['module' => 'forms', 'action' => 'builder', 'id' => $newId]);
        }

        $this->template = $source;
    }

    /**
     * Export template as JSON.
     */
    public function executeTemplateExport($request)
    {
        $this->checkAdmin();

        require_once $this->config('sf_root_dir') . '/plugins/ahgFormsPlugin/lib/Services/FormService.php';
        $service = new \ahgFormsPlugin\Services\FormService();

        $export = $service->exportTemplate((int) $request->getParameter('id'));

        $this->getResponse()->setHttpHeader('Content-Type', 'application/json');
        $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="form-template-' . $request->getParameter('id') . '.json"');

        return $this->renderText(json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Import template from JSON.
     */
    public function executeTemplateImport($request)
    {
        $this->checkAdmin();

        if ($request->isMethod('post')) {
            $file = $request->getFiles('import_file');

            if ($file && $file['tmp_name']) {
                $json = file_get_contents($file['tmp_name']);
                $data = json_decode($json, true);

                if (json_last_error() === JSON_ERROR_NONE) {
                    require_once $this->config('sf_root_dir') . '/plugins/ahgFormsPlugin/lib/Services/FormService.php';
                    $service = new \ahgFormsPlugin\Services\FormService();

                    $name = $request->getParameter('name') ?: null;
                    $templateId = $service->importTemplate($data, $name);

                    $this->getUser()->setFlash('notice', 'Template imported successfully!');
                    $this->redirect(['module' => 'forms', 'action' => 'builder', 'id' => $templateId]);
                } else {
                    $this->getUser()->setFlash('error', 'Invalid JSON file');
                }
            }
        }

        // #187: this action has no view (templateImportSuccess.php) — the import
        // is driven from the templates page. On GET, or any failed/no-file POST,
        // return there instead of rendering a non-existent template (was a 500).
        $this->redirect('@ahg_forms_templates');
    }

    /**
     * Form builder (drag-drop interface).
     */
    public function executeBuilder($request)
    {
        $this->checkAdmin();

        require_once $this->config('sf_root_dir') . '/plugins/ahgFormsPlugin/lib/Services/FormService.php';
        $service = new \ahgFormsPlugin\Services\FormService();

        $this->template = $service->getTemplate((int) $request->getParameter('id'));
        $this->forward404Unless($this->template);

        // Get fields for this template
        $this->fields = \Illuminate\Database\Capsule\Manager::table('ahg_form_field')
            ->where('template_id', $this->template->id)
            ->orderBy('sort_order')
            ->get();

        // Get available field types
        $this->fieldTypes = [
            'text' => 'Text Input',
            'textarea' => 'Text Area',
            'richtext' => 'Rich Text Editor',
            'date' => 'Date Picker',
            'daterange' => 'Date Range',
            'select' => 'Dropdown Select',
            'multiselect' => 'Multi-Select',
            'autocomplete' => 'Autocomplete',
            'checkbox' => 'Checkbox',
            'radio' => 'Radio Buttons',
            'file' => 'File Upload',
            'hidden' => 'Hidden Field',
            'heading' => 'Section Heading',
            'divider' => 'Divider',
        ];
    }

    /**
     * Add field to template (AJAX).
     */
    public function executeFieldAdd($request)
    {
        $this->checkAdmin();
        $this->getResponse()->setContentType('application/json');

        $templateId = (int) $request->getParameter('template_id');
        $fieldType = $request->getParameter('field_type');
        $label = $request->getParameter('label');
        $atomField = $request->getParameter('atom_field');

        // Get next sort order
        $maxSort = \Illuminate\Database\Capsule\Manager::table('ahg_form_field')
            ->where('template_id', $templateId)
            ->max('sort_order') ?? 0;

        $map = $atomField ? $this->resolveAtomFieldMapping($atomField) : null;

        $fieldId = \Illuminate\Database\Capsule\Manager::table('ahg_form_field')->insertGetId([
            'template_id' => $templateId,
            'field_name' => $map['field_name'] ?? strtolower(preg_replace('/[^a-zA-Z0-9]/', '_', $label)),
            // AtoM fields arrived as type "atom", which the form drew as plain text.
            'field_type' => $map['field_type'] ?? $fieldType,
            'label' => $label,
            'autocomplete_source' => $map['autocomplete_source'] ?? null,
            'sort_order' => $maxSort + 1,
            'is_required' => 0,
            'is_readonly' => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        // Persist the AtoM field link as a real mapping row (there is no
        // atom_field column on ahg_form_field — mappings live in
        // ahg_form_field_mapping).
        if ($map) {
            \Illuminate\Database\Capsule\Manager::table('ahg_form_field_mapping')->insert([
                'field_id' => $fieldId,
                'target_table' => $map['target_table'],
                'target_column' => $map['target_column'],
                'target_type_id' => $map['target_type_id'] ?? null,
                'transformation' => $map['transformation'] ?? null,
                'transformation_config' => $map['transformation_config'] ?? null,
                'is_i18n' => $map['is_i18n'],
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }

        return $this->renderText(json_encode(['success' => true, 'field_id' => $fieldId]));
    }

    /**
     * Resolve a builder "atom_field" key to an information_object mapping target.
     *
     * Known ISAD(G) i18n fields map to information_object_i18n; everything else
     * is treated as a core information_object column.
     */
    protected function resolveAtomFieldMapping(string $atomField): array
    {
        // The palette's level, extent, dates, creators and subjects mapped to columns
        // that do not exist (information_object.dates and so on), so whatever was
        // entered in them was never saved. These are the targets the system
        // templates use, which the submit service knows how to write.
        $known = [
            'title' => ['title', 'text', null, 'information_object_i18n', 'title', null, null, null, 1],
            'identifier' => ['identifier', 'text', null, 'information_object', 'identifier', null, null, null, 0],
            'level_of_description' => ['levelOfDescription', 'select', 'taxonomy:level_of_description', 'information_object', 'level_of_description_id', null, 'term_id', '{"taxonomy_id": 34}', 0],
            'scope_and_content' => ['scopeAndContent', 'textarea', null, 'information_object_i18n', 'scope_and_content', null, null, null, 1],
            'extent_and_medium' => ['extentAndMedium', 'textarea', null, 'information_object_i18n', 'extent_and_medium', null, null, null, 1],
            'dates' => ['date', 'daterange', null, 'event', 'date', 111, null, null, 0],
            'creators' => ['creators', 'autocomplete', 'actor:creator', 'event', 'actor', 111, null, null, 0],
            'subjects' => ['subjects', 'autocomplete', 'taxonomy:subject', 'object_term_relation', 'term', 35, null, null, 0],
        ];
        if (isset($known[$atomField])) {
            [$name, $type, $source, $table, $column, $typeId, $transform, $config, $i18n] = $known[$atomField];

            return ['field_name' => $name, 'field_type' => $type, 'autocomplete_source' => $source,
                'target_table' => $table, 'target_column' => $column, 'target_type_id' => $typeId,
                'transformation' => $transform, 'transformation_config' => $config, 'is_i18n' => $i18n];
        }

        // Any other ISAD(G) text field: its column on information_object_i18n.
        $column = strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $atomField));

        return ['target_table' => 'information_object_i18n', 'target_column' => $column, 'is_i18n' => 1];
    }

    /**
     * Get field data (AJAX).
     */
    public function executeFieldGet($request)
    {
        $this->checkAdmin();
        $this->getResponse()->setContentType('application/json');

        $fieldId = (int) $request->getParameter('field_id');
        $field = \Illuminate\Database\Capsule\Manager::table('ahg_form_field')
            ->where('id', $fieldId)
            ->first();

        if (!$field) {
            return $this->renderText(json_encode(['error' => 'Field not found']));
        }

        return $this->renderText(json_encode((array) $field));
    }

    /**
     * Update field (AJAX).
     */
    public function executeFieldUpdate($request)
    {
        $this->checkAdmin();
        $this->getResponse()->setContentType('application/json');

        $fieldId = (int) $request->getParameter('field_id');

        \Illuminate\Database\Capsule\Manager::table('ahg_form_field')
            ->where('id', $fieldId)
            ->update([
                'label' => $request->getParameter('label'),
                'field_name' => $request->getParameter('field_name'),
                'help_text' => $request->getParameter('help_text'),
                'placeholder' => $request->getParameter('placeholder'),
                'default_value' => $request->getParameter('default_value'),
                'is_required' => $request->getParameter('is_required') ? 1 : 0,
                'is_readonly' => $request->getParameter('is_readonly') ? 1 : 0,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

        return $this->renderText(json_encode(['success' => true]));
    }

    /**
     * Delete field (AJAX).
     */
    public function executeFieldDelete($request)
    {
        $this->checkAdmin();
        $this->getResponse()->setContentType('application/json');

        $fieldId = (int) $request->getParameter('field_id');

        \Illuminate\Database\Capsule\Manager::table('ahg_form_field')
            ->where('id', $fieldId)
            ->delete();

        return $this->renderText(json_encode(['success' => true]));
    }

    /**
     * Reorder fields (AJAX).
     */
    public function executeFieldReorder($request)
    {
        $this->checkAdmin();
        $this->getResponse()->setContentType('application/json');

        $data = json_decode($request->getContent(), true);
        $order = $data['order'] ?? [];

        foreach ($order as $item) {
            \Illuminate\Database\Capsule\Manager::table('ahg_form_field')
                ->where('id', $item['id'])
                ->update(['sort_order' => $item['sort']]);
        }

        return $this->renderText(json_encode(['success' => true]));
    }

    /**
     * Preview form template.
     */
    public function executePreview($request)
    {
        $this->checkAdmin();

        require_once $this->config('sf_root_dir') . '/plugins/ahgFormsPlugin/lib/Services/FormService.php';
        $service = new \ahgFormsPlugin\Services\FormService();

        $this->template = $service->getTemplate((int) $request->getParameter('id'));
        $this->forward404Unless($this->template);

        $this->fields = \Illuminate\Database\Capsule\Manager::table('ahg_form_field')
            ->where('template_id', $this->template->id)
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * Assignments list.
     */
    public function executeAssignments($request)
    {
        $this->checkAdmin();

        require_once $this->config('sf_root_dir') . '/plugins/ahgFormsPlugin/lib/Services/FormService.php';
        $service = new \ahgFormsPlugin\Services\FormService();

        $this->assignments = $service->getAssignments();
        $this->templates = $service->getTemplates();
    }

    /**
     * Create assignment.
     */
    public function executeAssignmentCreate($request)
    {
        $this->checkAdmin();

        if ($request->isMethod('post')) {
            require_once $this->config('sf_root_dir') . '/plugins/ahgFormsPlugin/lib/Services/FormService.php';
            $service = new \ahgFormsPlugin\Services\FormService();

            $service->createAssignment([
                'template_id' => (int) $request->getParameter('template_id'),
                'repository_id' => $request->getParameter('repository_id') ?: null,
                'level_of_description_id' => $request->getParameter('level_of_description_id') ?: null,
                'collection_id' => $request->getParameter('collection_id') ?: null,
                'priority' => (int) $request->getParameter('priority', 100),
                'inherit_to_children' => $request->getParameter('inherit_to_children') ? true : false,
            ]);

            $this->redirect(['module' => 'forms', 'action' => 'assignments']);
        }

        require_once $this->config('sf_root_dir') . '/plugins/ahgFormsPlugin/lib/Services/FormService.php';
        $service = new \ahgFormsPlugin\Services\FormService();

        $this->templates = $service->getTemplates();
    }

    /**
     * Delete assignment.
     */
    public function executeAssignmentDelete($request)
    {
        $this->checkAdmin();

        require_once $this->config('sf_root_dir') . '/plugins/ahgFormsPlugin/lib/Services/FormService.php';
        $service = new \ahgFormsPlugin\Services\FormService();

        $id = (int) $request->getParameter('id');
        if (!$request->isMethod('post')) {
            $a = \Illuminate\Database\Capsule\Manager::table('ahg_form_assignment as a')
                ->join('ahg_form_template as t', 't.id', '=', 'a.template_id')
                ->where('a.id', $id)->first(['t.name']);
            $this->forward404Unless($a);
            $this->what = 'form assignment';
            $this->detail = 'the assignment of ' . $a->name;
            $this->back = ['module' => 'forms', 'action' => 'assignments'];
            $this->setTemplate('deleteConfirm');

            return sfView::SUCCESS;
        }
        $service->deleteAssignment($id);

        $this->redirect(['module' => 'forms', 'action' => 'assignments']);
    }

    /**
     * API: Save fields (AJAX).
     */
    public function executeApiSaveFields($request)
    {
        $this->checkAdmin();

        $this->getResponse()->setHttpHeader('Content-Type', 'application/json');

        if (!$request->isMethod('post')) {
            return $this->renderText(json_encode(['error' => 'POST required']));
        }

        require_once $this->config('sf_root_dir') . '/plugins/ahgFormsPlugin/lib/Services/FormService.php';
        $service = new \ahgFormsPlugin\Services\FormService();

        $templateId = (int) $request->getParameter('id');
        $fields = json_decode($request->getContent(), true);

        if (!$fields) {
            return $this->renderText(json_encode(['error' => 'Invalid JSON']));
        }

        // Process field updates
        foreach ($fields as $fieldData) {
            if (isset($fieldData['id'])) {
                $service->updateField((int) $fieldData['id'], $fieldData);
            } else {
                $service->addField($templateId, $fieldData);
            }
        }

        return $this->renderText(json_encode(['success' => true]));
    }

    /**
     * API: Reorder fields (AJAX).
     */
    public function executeApiReorderFields($request)
    {
        $this->checkAdmin();

        $this->getResponse()->setHttpHeader('Content-Type', 'application/json');

        if (!$request->isMethod('post')) {
            return $this->renderText(json_encode(['error' => 'POST required']));
        }

        require_once $this->config('sf_root_dir') . '/plugins/ahgFormsPlugin/lib/Services/FormService.php';
        $service = new \ahgFormsPlugin\Services\FormService();

        $templateId = (int) $request->getParameter('id');
        $order = json_decode($request->getContent(), true);

        $service->reorderFields($templateId, $order);

        return $this->renderText(json_encode(['success' => true]));
    }

    /**
     * API: Get rendered form (AJAX).
     */
    public function executeApiGetForm($request)
    {
        $this->getResponse()->setHttpHeader('Content-Type', 'application/json');

        require_once $this->config('sf_root_dir') . '/plugins/ahgFormsPlugin/lib/Services/FormService.php';
        $service = new \ahgFormsPlugin\Services\FormService();

        $type = $request->getParameter('type');
        $objectId = (int) $request->getParameter('id');

        // Get repository/level context
        $repositoryId = null;
        $levelId = null;

        if ($type === 'informationobject' && $objectId) {
            $obj = \Illuminate\Database\Capsule\Manager::table('information_object')
                ->where('id', $objectId)
                ->first();
            if ($obj) {
                $repositoryId = $obj->repository_id;
                $levelId = $obj->level_of_description_id;
            }
        }

        $template = $service->resolveTemplate($type === 'informationobject' ? 'information_object' : $type, $repositoryId, $levelId);

        if (!$template) {
            return $this->renderText(json_encode(['error' => 'No template found']));
        }

        return $this->renderText(json_encode([
            'template_id' => $template->id,
            'template_name' => $template->name,
            'config' => $template->config,
            'fields' => $template->fields,
        ]));
    }

    /**
     * API: Autosave draft (AJAX).
     */
    public function executeApiAutosave($request)
    {
        $this->getResponse()->setHttpHeader('Content-Type', 'application/json');

        if (!$request->isMethod('post')) {
            return $this->renderText(json_encode(['error' => 'POST required']));
        }

        $data = json_decode($request->getContent(), true);

        if (!$data || !isset($data['template_id']) || !isset($data['object_type']) || !isset($data['form_data'])) {
            return $this->renderText(json_encode(['error' => 'Missing required fields']));
        }

        // SECURITY (review 3 Dec 2026): a draft is data entry, so it takes the
        // same rule as the form it comes from.
        if (!$this->getUser()->isAuthenticated() || !$this->canEditTarget(!empty($data['object_id']) ? (int) $data['object_id'] : null)) {
            $this->getResponse()->setStatusCode(403);

            return $this->renderText(json_encode(['error' => 'Not authorized']));
        }

        require_once $this->config('sf_root_dir') . '/plugins/ahgFormsPlugin/lib/Services/FormService.php';
        $service = new \ahgFormsPlugin\Services\FormService();

        $draftId = $service->saveDraft(
            (int) $data['template_id'],
            $data['object_type'],
            $data['object_id'] ?? null,
            $data['form_data']
        );

        return $this->renderText(json_encode([
            'success' => true,
            'draft_id' => $draftId,
            'saved_at' => date('Y-m-d H:i:s'),
        ]));
    }

    /**
     * Browse all form templates.
     */
    public function executeBrowse($request)
    {
        $this->checkAdmin();

        require_once $this->config('sf_root_dir') . '/plugins/ahgFormsPlugin/lib/Services/FormService.php';
        $service = new \ahgFormsPlugin\Services\FormService();

        // Get filter parameters
        $type = $request->getParameter('type');
        $search = $request->getParameter('search');

        // Get templates with optional filtering
        $query = \Illuminate\Database\Capsule\Manager::table('ahg_form_template')
            ->orderBy('name');

        if ($type) {
            $query->where('form_type', $type);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%')
                    ->orWhere('description', 'like', '%' . $search . '%');
            });
        }

        $this->templates = $query->get();

        // Get field counts for each template
        foreach ($this->templates as $template) {
            $template->field_count = \Illuminate\Database\Capsule\Manager::table('ahg_form_field')
                ->where('template_id', $template->id)
                ->count();
        }

        // Available form types for filtering
        $this->formTypes = [
            'information_object' => 'Information Object',
            'actor' => 'Authority Record',
            'repository' => 'Repository',
            'accession' => 'Accession',
            'deaccession' => 'Deaccession',
            'rights' => 'Rights',
        ];

        $this->currentType = $type;
        $this->currentSearch = $search;
    }

    /**
     * Template library.
     */
    public function executeLibrary($request)
    {
        $this->checkAdmin();

        // Pre-built templates available for installation
        $this->library = [
            [
                'id' => 'isadg-minimal',
                'name' => 'ISAD-G Minimal',
                'description' => 'Minimal ISAD(G) compliant form with essential fields only',
                'fields' => 8,
                'installed' => $this->isTemplateInstalled('ISAD-G Minimal'),
            ],
            [
                'id' => 'isadg-full',
                'name' => 'ISAD-G Full',
                'description' => 'Complete ISAD(G) form with all 26 elements across 7 areas',
                'fields' => 26,
                'installed' => $this->isTemplateInstalled('ISAD-G Full'),
            ],
            [
                'id' => 'dublin-core',
                'name' => 'Dublin Core Simple',
                'description' => 'Dublin Core 15 core elements',
                'fields' => 15,
                'installed' => $this->isTemplateInstalled('Dublin Core Simple'),
            ],
            [
                'id' => 'accession',
                'name' => 'Accession Standard',
                'description' => 'Standard accession registration form',
                'fields' => 15,
                'installed' => $this->isTemplateInstalled('Accession Standard'),
            ],
            [
                'id' => 'photo-collection',
                'name' => 'Photo Collection Item',
                'description' => 'Specialized form for photograph collections',
                'fields' => 19,
                'installed' => $this->isTemplateInstalled('Photo Collection Item'),
            ],
        ];
    }

    /**
     * Install template from library.
     */
    public function executeLibraryInstall($request)
    {
        $this->checkAdmin();

        // Templates are installed via SQL seed data
        // This action would re-run the relevant INSERT statements
        $this->getUser()->setFlash('notice', 'Library templates are installed automatically. Run the plugin installer to ensure all templates are present.');
        $this->redirect(['module' => 'forms', 'action' => 'library']);
    }

    /**
     * Render a blank data-entry form from a template (/forms/new/:templateId).
     */
    public function executeRenderNew($request)
    {
        $this->checkAuth();

        $root = $this->config('sf_root_dir') . '/plugins/ahgFormsPlugin/lib/Services/';
        require_once $root . 'FormService.php';
        require_once $root . 'FormRenderService.php';

        $service = new \ahgFormsPlugin\Services\FormService();
        $this->template = $service->getTemplate((int) $request->getParameter('templateId'));
        $this->forward404Unless($this->template);

        $this->formType = $this->routeType($this->template->form_type);
        $this->objectId = null;
        $this->record = null;

        $renderer = new \ahgFormsPlugin\Services\FormRenderService();
        $this->formHtml = $renderer->renderFields($this->template, []);
        $this->submitLabel = $this->submitLabelFor($this->template);

        $this->setTemplate('renderForm');
    }

    /**
     * Render a data-entry form prefilled from an existing record
     * (/forms/edit/:type/:id). Template is resolved from assignments.
     */
    public function executeRenderEdit($request)
    {
        $this->checkAuth();

        $root = $this->config('sf_root_dir') . '/plugins/ahgFormsPlugin/lib/Services/';
        require_once $root . 'FormService.php';
        require_once $root . 'FormRenderService.php';
        require_once $root . 'FormValueLoader.php';

        $type = $request->getParameter('type');
        $objectId = (int) $request->getParameter('id');
        $formType = ('accession' === $type) ? 'accession' : 'information_object';

        // Context for assignment resolution
        $repositoryId = null;
        $levelId = null;
        $this->record = null;

        if ('informationobject' === $type) {
            $obj = \Illuminate\Database\Capsule\Manager::table('information_object')
                ->where('id', $objectId)->first();
            $this->forward404Unless($obj);
            $repositoryId = $obj->repository_id;
            $levelId = $obj->level_of_description_id;
            $this->record = $obj;
        } else {
            $obj = \Illuminate\Database\Capsule\Manager::table('accession')
                ->where('id', $objectId)->first();
            $this->forward404Unless($obj);
            $this->record = $obj;
        }

        if (!$this->canEditTarget($objectId)) {
            $this->forward('admin', 'secure');
        }

        $service = new \ahgFormsPlugin\Services\FormService();
        $this->template = $service->resolveTemplate($formType, $repositoryId, $levelId, $objectId);

        if (!$this->template) {
            $this->getUser()->setFlash('error', 'No form template is assigned for this record type.');
            $this->redirect(['module' => 'forms', 'action' => 'index']);
        }

        // Attach slug so the Cancel button can return to the record.
        if ($this->record && !isset($this->record->slug)) {
            $this->record->slug = \Illuminate\Database\Capsule\Manager::table('slug')
                ->where('object_id', $objectId)
                ->value('slug');
        }

        $loader = new \ahgFormsPlugin\Services\FormValueLoader();
        $values = $loader->load((int) $this->template->id, $type, $objectId, $this->culture());

        $renderer = new \ahgFormsPlugin\Services\FormRenderService();
        $this->formType = $type;
        $this->objectId = $objectId;
        $this->formHtml = $renderer->renderFields($this->template, $values);
        $this->submitLabel = $this->submitLabelFor($this->template);

        $this->setTemplate('renderForm');
    }

    /**
     * Persist a submitted data-entry form (/forms/submit, POST).
     */
    public function executeSubmit($request)
    {
        $this->checkAuth();

        if (!$request->isMethod('post')) {
            $this->redirect(['module' => 'forms', 'action' => 'index']);
        }

        $templateId = (int) $request->getParameter('template_id');
        $type = $request->getParameter('type', 'informationobject');
        $objectId = $request->getParameter('object_id') ? (int) $request->getParameter('object_id') : null;

        if (!$this->canEditTarget($objectId)) {
            $this->forward('admin', 'secure');
        }
        $values = $request->getParameter('field', []);
        if (!is_array($values)) {
            $values = [];
        }

        $root = $this->config('sf_root_dir') . '/plugins/ahgFormsPlugin/lib/Services/';
        require_once $root . 'FormService.php';
        require_once $root . 'FormSubmitService.php';

        // Server-side required-field validation.
        $missing = $this->missingRequiredFields($templateId, $values);
        if (!empty($missing)) {
            $this->getUser()->setFlash('error', 'Please complete required fields: ' . implode(', ', $missing));
            if ($objectId) {
                $this->redirect(['module' => 'forms', 'action' => 'renderEdit', 'type' => $type, 'id' => $objectId]);
            }
            $this->redirect(['module' => 'forms', 'action' => 'renderNew', 'templateId' => $templateId]);
        }

        $submitter = new \ahgFormsPlugin\Services\FormSubmitService();
        $result = $submitter->submit($templateId, $type, $objectId, $values, $this->culture());

        $msg = 'create' === $result['action'] ? 'Record created successfully.' : 'Record updated successfully.';
        if (!empty($result['unmapped'])) {
            $msg .= ' Note: unmapped fields were not saved (' . implode(', ', $result['unmapped']) . ').';
        }
        $this->getUser()->setFlash('notice', $msg);

        $this->redirect($this->recordUrl($type, $result['id']));
    }

    /**
     * Compute the URL of a saved record for post-submit redirect.
     */
    protected function recordUrl(string $type, int $objectId): array
    {
        $slug = \Illuminate\Database\Capsule\Manager::table('slug')
            ->where('object_id', $objectId)
            ->value('slug');

        $module = ('accession' === $type) ? 'accession' : 'informationobject';

        if ($slug) {
            return ['module' => $module, 'slug' => $slug];
        }

        return ['module' => 'forms', 'action' => 'index'];
    }

    /**
     * Return labels of required fields that are empty in the submission.
     */
    protected function missingRequiredFields(int $templateId, array $values): array
    {
        $required = \Illuminate\Database\Capsule\Manager::table('ahg_form_field')
            ->where('template_id', $templateId)
            ->where('is_required', 1)
            ->whereNotIn('field_type', ['heading', 'divider'])
            ->get(['field_name', 'label']);

        $missing = [];
        foreach ($required as $field) {
            $val = $values[$field->field_name] ?? null;
            if (is_array($val)) {
                $val = implode('', array_map('strval', $val));
            }
            if (null === $val || '' === trim((string) $val)) {
                $missing[] = $field->label;
            }
        }

        return $missing;
    }

    /**
     * Map a template form_type to the route :type segment.
     */
    protected function routeType(string $formType): string
    {
        return ('accession' === $formType) ? 'accession' : 'informationobject';
    }

    /**
     * Resolve the submit button label from template config.
     */
    protected function submitLabelFor(object $template): string
    {
        $config = $template->config ?? null;
        if (is_object($config) && !empty($config->submitLabel)) {
            return $config->submitLabel;
        }

        return 'Save Record';
    }

    /**
     * Require an authenticated user (data entry is not admin-only).
     */
    protected function checkAuth(): void
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->forward('admin', 'secure');
        }
    }

    /**
     * Whether the user may edit this record, or create one when there is no id.
     * Signed in alone was not enough: any account could open, autosave and
     * submit over any description or accession (security review, 3 Dec 2026).
     */
    protected function canEditTarget(?int $objectId): bool
    {
        if (!$objectId) {
            return $this->getUser()->hasCredential(['administrator', 'editor', 'contributor'], false);
        }

        try {
            $object = \QubitObject::getById($objectId);

            return null !== $object && \AtomExtensions\Services\AclService::check($object, 'update');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Check if admin.
     */
    protected function checkAdmin(): void
    {
        if (!$this->getUser()->isAuthenticated() || !$this->getUser()->isAdministrator()) {
            $this->forward('admin', 'secure');
        }
    }

    /**
     * Check if a template is installed.
     */
    protected function isTemplateInstalled(string $name): bool
    {
        return \Illuminate\Database\Capsule\Manager::table('ahg_form_template')
            ->where('name', $name)
            ->exists();
    }
}
