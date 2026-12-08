<?php

use AtomFramework\Http\Controllers\AhgController;
class ioManageActions extends AhgController
{
    /**
     * Edit or create an information object.
     *
     * Detects the descriptive standard and forwards to the appropriate
     * standard plugin's module (DC, RAD, MODS, DACS). Falls through
     * to ISAD(G) template for the default standard.
     */
    public function executeEdit($request)
    {
        $culture = $this->culture();
        $this->form = new sfForm();
        $this->form->getValidatorSchema()->setOption('allow_extra_fields', true);

        // ACL - require editor/admin
        $user = $this->getUser();
        if (!$user->isAuthenticated()
            || !($user->hasGroup(\AtomExtensions\Constants\AclConstants::ADMINISTRATOR_ID) || $user->hasGroup(\AtomExtensions\Constants\AclConstants::EDITOR_ID))
        ) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }

        // Load IO data + detect standard
        $standard = \IoFormHelper::loadIoData($this, $request, $culture);

        // Dispatch by standard now happens in ahgCorePlugin's ahgIoForm module,
        // which is what the form routes point at. This action renders ISAD only
        // and is reached by forward, never directly - dispatching again here
        // would forward to itself for ISAD and loop.

        // ISAD(G) - load dropdowns and continue to editSuccess.php
        \IoFormHelper::loadDropdowns($this, $culture);

        // Handle POST
        if ($request->isMethod('post')) {
            \IoFormHelper::handlePost($this, $request, $culture);
        }
    }

    /**
     * Delete an information object.
     */
    public function executeDelete($request)
    {
        $this->form = new sfForm();
        $culture = $this->culture();

        // ACL
        $user = $this->getUser();
        if (!$user->isAuthenticated()
            || !($user->hasGroup(\AtomExtensions\Constants\AclConstants::ADMINISTRATOR_ID) || $user->hasGroup(\AtomExtensions\Constants\AclConstants::EDITOR_ID))
        ) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }

        $slug = $request->getParameter('slug');
        $this->io = \AhgCore\Services\InformationObjectCrudService::getBySlug($slug, $culture);
        if (!$this->io) {
            $this->forward404();
        }

        // Check for children
        $this->hasChildren = \AhgCore\Services\NestedSetService::hasChildren($this->io['id']);

        // Loans that hold this record, listed as a warning. The loans keep their
        // rows (with the title and identifier saved on them), so loan history stays
        // readable after the record is gone.
        $this->loans = [];
        try {
            $db = \Illuminate\Database\Capsule\Manager::connection();
            if ($db->getSchemaBuilder()->hasTable('ahg_loan_object') && $db->getSchemaBuilder()->hasTable('ahg_loan')) {
                $this->loans = $db->table('ahg_loan_object as lo')
                    ->join('ahg_loan as l', 'l.id', '=', 'lo.loan_id')
                    ->where('lo.information_object_id', (int) $this->io['id'])
                    ->orderByDesc('l.id')
                    ->select('l.id', 'l.loan_number', 'l.loan_type', 'l.title', 'l.status', 'l.return_date')
                    ->get()->map(fn ($r) => (array) $r)->all();
            }
        } catch (\Throwable $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
        }

        if ($request->isMethod('delete')) {
            if ($this->hasChildren) {
                $this->errors = [__('Cannot delete: this description has child records. Delete or move children first.')];

                return;
            }

            $this->form->bind($request->getPostParameters());
            if ($this->form->isValid()) {
                $parentSlug = $this->io['parentSlug'];
                \AhgCore\Services\InformationObjectCrudService::delete($this->io['id']);

                if ($parentSlug) {
                    $this->redirect('/' . $parentSlug);
                } else {
                    $this->redirect('/');
                }
            }
        }
    }

    // ─── Treeview JSON API ────────────────────────────────────────────

    /**
     * Treeview data - returns JSON for sidebar treeview.
     *
     * Params: id (node ID), show (item|prevSiblings|nextSiblings), limit
     */
    public function executeTreeview($request)
    {
        $this->getResponse()->setContentType('application/json');

        $id = (int) $request->getParameter('id', 0);
        $show = $request->getParameter('show', 'item');
        $limit = max(1, min(50, (int) $request->getParameter('limit', 5)));
        $culture = $this->culture();
        $isAuth = $this->getUser()->isAuthenticated();
        $sort = $this->config('app_sort_treeview_informationobject', 'none');

        if (!$id) {
            return $this->renderText(json_encode(['error' => 'Missing id parameter']));
        }

        $svc = '\\AhgInformationObjectManage\\Services\\TreeviewService';

        switch ($show) {
            case 'prevSiblings':
                $result = $svc::getSiblings($id, 'previous', $culture, $isAuth, $limit, $sort);

                break;

            case 'nextSiblings':
                $result = $svc::getSiblings($id, 'next', $culture, $isAuth, $limit, $sort);

                break;

            case 'children':
                $result = $svc::getChildren($id, $culture, $isAuth, $limit, $sort);

                break;

            case 'ancestors':
                $result = ['items' => $svc::getAncestors($id, $culture, $isAuth)];

                break;

            case 'full':
                $result = $svc::getTreeViewData($id, $culture, $isAuth, $sort);

                break;

            case 'item':
            default:
                $result = $svc::getChildren($id, $culture, $isAuth, $limit, $sort);
        }

        return $this->renderText(json_encode($result));
    }

    /**
     * Full-width treeview - returns paginated flat list of all descendants.
     */
    public function executeTreeviewFull($request)
    {
        $this->getResponse()->setContentType('application/json');

        $rootId = (int) $request->getParameter('id', 0);
        $limit = max(1, min(10000, (int) $request->getParameter('limit', 8000)));
        $offset = max(0, (int) $request->getParameter('offset', 0));
        $culture = $this->culture();
        $isAuth = $this->getUser()->isAuthenticated();
        $sort = $this->config('app_sort_treeview_informationobject', 'none');

        if (!$rootId) {
            return $this->renderText(json_encode(['error' => 'Missing id parameter']));
        }

        $svc = '\\AhgInformationObjectManage\\Services\\TreeviewService';
        $result = $svc::getFullWidthTree($rootId, $culture, $isAuth, $limit, $offset, $sort);

        return $this->renderText(json_encode($result));
    }

    /**
     * Treeview sort - drag-drop move node after another.
     *
     * POST params: id (node to move), target (node to move after)
     */
    /**
     * Sort the records below a description: /informationobject/:slug/sortChildren (#205).
     * GET shows the form and, once a key is chosen, a preview; POST sorts.
     */
    public function executeSortChildren($request)
    {
        $user = $this->getUser();
        if (!$user->isAuthenticated()
            || !($user->hasGroup(\AtomExtensions\Constants\AclConstants::ADMINISTRATOR_ID) || $user->hasGroup(\AtomExtensions\Constants\AclConstants::EDITOR_ID))
        ) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }

        $this->resource = \QubitObject::getBySlug((string) $request->getParameter('slug'));
        if (!$this->resource instanceof \QubitInformationObject) {
            $this->forward404();
        }

        $svc = '\\AhgInformationObjectManage\\Services\\SortChildrenService';
        $culture = $this->culture();
        $this->key = in_array($request->getParameter('key'), $svc::KEYS, true) ? $request->getParameter('key') : null;
        $this->direction = 'desc' === $request->getParameter('direction') ? 'desc' : 'asc';
        $this->plan = null;
        $this->error = null;

        try {
            if ($this->key && $request->isMethod('post')) {
                $result = $svc::apply((int) $this->resource->id, $this->key, $this->direction, $culture);
                $message = $this->context->i18n->__('Sorted: %1% record(s) moved.', ['%1%' => $result['moved']]);
                if ($result['deferred'] > 0) {
                    $message .= ' '.$this->context->i18n->__('Run php symfony search:populate to update the search order.');
                }
                $this->getUser()->setFlash('notice', $message);
                $this->redirect(['module' => 'informationobject', 'slug' => $this->resource->slug]);
            }
            if ($this->key) {
                $this->plan = $svc::plan((int) $this->resource->id, $this->key, $this->direction, $culture);
            }
        } catch (\RuntimeException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function executeTreeviewSort($request)
    {
        $this->getResponse()->setContentType('application/json');

        // Require authenticated editor/admin
        $user = $this->getUser();
        if (!$user->isAuthenticated()
            || !($user->hasGroup(\AtomExtensions\Constants\AclConstants::ADMINISTRATOR_ID) || $user->hasGroup(\AtomExtensions\Constants\AclConstants::EDITOR_ID))
        ) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Unauthorized']));
        }

        // Only allow when sort mode is 'none' (manual)
        if ('none' !== $this->config('app_sort_treeview_informationobject', 'none')) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Drag-drop sorting only available in manual mode']));
        }

        $nodeId = (int) $request->getParameter('id', 0);
        $afterId = (int) $request->getParameter('target', 0);

        if (!$nodeId || !$afterId) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Missing id or target']));
        }

        $svc = '\\AhgInformationObjectManage\\Services\\TreeviewService';
        $success = $svc::moveAfter($nodeId, $afterId);

        return $this->renderText(json_encode(['success' => $success]));
    }

    // ─── AJAX proxy endpoints ─────────────────────────────────────────

    /**
     * Actor autocomplete - returns JSON [{id, name}].
     */
    public function executeActorAutocomplete($request)
    {
        $this->getResponse()->setContentType('application/json');

        $q = trim($request->getParameter('query', ''));
        $limit = max(1, min(50, (int) $request->getParameter('limit', 10)));
        $culture = $this->culture();

        if (strlen($q) < 2) {
            return $this->renderText(json_encode([]));
        }

        $results = \Illuminate\Database\Capsule\Manager::table('actor')
            ->join('actor_i18n', function ($j) use ($culture) {
                $j->on('actor.id', '=', 'actor_i18n.id')
                    ->where('actor_i18n.culture', '=', $culture);
            })
            ->where('actor_i18n.authorized_form_of_name', 'LIKE', '%' . $q . '%')
            ->where('actor.id', '!=', \QubitActor::ROOT_ID)
            ->select('actor.id', 'actor_i18n.authorized_form_of_name as name')
            ->orderBy('actor_i18n.authorized_form_of_name')
            ->limit($limit)
            ->get()
            ->all();

        $json = array_map(function ($r) {
            return ['id' => (int) $r->id, 'name' => $r->name];
        }, $results);

        return $this->renderText(json_encode($json));
    }

    /**
     * Repository autocomplete - returns JSON [{id, name}].
     */
    public function executeRepositoryAutocomplete($request)
    {
        $this->getResponse()->setContentType('application/json');

        $q = trim($request->getParameter('query', ''));
        $limit = max(1, min(50, (int) $request->getParameter('limit', 10)));
        $culture = $this->culture();

        if (strlen($q) < 2) {
            return $this->renderText(json_encode([]));
        }

        $results = \Illuminate\Database\Capsule\Manager::table('repository')
            ->join('actor_i18n', function ($j) use ($culture) {
                $j->on('repository.id', '=', 'actor_i18n.id')
                    ->where('actor_i18n.culture', '=', $culture);
            })
            ->where('actor_i18n.authorized_form_of_name', 'LIKE', '%' . $q . '%')
            ->select('repository.id', 'actor_i18n.authorized_form_of_name as name')
            ->orderBy('actor_i18n.authorized_form_of_name')
            ->limit($limit)
            ->get()
            ->all();

        $json = array_map(function ($r) {
            return ['id' => (int) $r->id, 'name' => $r->name];
        }, $results);

        return $this->renderText(json_encode($json));
    }

    /**
     * Term autocomplete - returns JSON [{id, name}].
     * Requires ?taxonomy=ID&query=text
     */
    public function executeTermAutocomplete($request)
    {
        $this->getResponse()->setContentType('application/json');

        $q = trim($request->getParameter('query', ''));
        $taxonomyId = (int) $request->getParameter('taxonomy', 0);
        $limit = max(1, min(50, (int) $request->getParameter('limit', 10)));
        $culture = $this->culture();

        if (strlen($q) < 2 || !$taxonomyId) {
            return $this->renderText(json_encode([]));
        }

        $results = \Illuminate\Database\Capsule\Manager::table('term')
            ->join('term_i18n', function ($j) use ($culture) {
                $j->on('term.id', '=', 'term_i18n.id')
                    ->where('term_i18n.culture', '=', $culture);
            })
            ->where('term.taxonomy_id', $taxonomyId)
            ->where('term_i18n.name', 'LIKE', '%' . $q . '%')
            ->select('term.id', 'term_i18n.name')
            ->orderBy('term_i18n.name')
            ->limit($limit)
            ->get()
            ->all();

        $json = array_map(function ($r) {
            return ['id' => (int) $r->id, 'name' => $r->name];
        }, $results);

        return $this->renderText(json_encode($json));
    }

    /**
     * Create a new access-point term, for editors and administrators only.
     *
     * WHY THIS IS GATED
     *
     * Access points exist so that a concept has one name. If anyone who can edit
     * a description can also invent vocabulary by typing, a collection ends up
     * with "Pretoria", "pretoria", "Pretoria, Gauteng" and "PTA" as four separate
     * place terms, and browsing by place stops meaning anything. That is the
     * exact problem controlled vocabulary is there to prevent.
     *
     * So contributors get lookup and no more; editors and administrators, who are
     * accountable for the vocabulary, can add to it. This mirrors the publication
     * split already in place: a contributor drafts, an editor commits.
     *
     * Restricted to the three access-point taxonomies. Without that, this
     * endpoint would be a way to inject terms into levels of description,
     * publication status or any other controlled list in the system.
     *
     * Deduplicates case-insensitively and returns the existing term rather than
     * erroring, so two people adding "Rock art" at the same time converge on one
     * term instead of creating two.
     */
    public function executeTermCreate($request)
    {
        $this->getResponse()->setContentType('application/json');

        if (!$request->isMethod('post')) {
            $this->getResponse()->setStatusCode(405);

            return $this->renderText(json_encode(['error' => 'POST required']));
        }

        $user = $this->context->user;

        if (!$user->isAuthenticated()
            || (!$user->hasCredential('administrator') && !$user->hasCredential('editor'))) {
            $this->getResponse()->setStatusCode(403);

            return $this->renderText(json_encode(['error' => 'Not permitted to create terms']));
        }

        $taxonomyId = (int) $request->getParameter('taxonomy', 0);
        $name = trim((string) $request->getParameter('name', ''));

        // Subject, place, genre. Nothing else.
        if (!in_array($taxonomyId, [35, 42, 78], true)) {
            $this->getResponse()->setStatusCode(400);

            return $this->renderText(json_encode(['error' => 'Taxonomy not open to term creation']));
        }

        if ('' === $name || mb_strlen($name) > 255) {
            $this->getResponse()->setStatusCode(400);

            return $this->renderText(json_encode(['error' => 'A name between 1 and 255 characters is required']));
        }

        $culture = $this->culture();

        // Already there under any casing: hand back what exists.
        $existing = \Illuminate\Database\Capsule\Manager::table('term')
            ->join('term_i18n', 'term.id', '=', 'term_i18n.id')
            ->where('term.taxonomy_id', $taxonomyId)
            ->whereRaw('LOWER(term_i18n.name) = ?', [mb_strtolower($name)])
            ->select('term.id', 'term_i18n.name')
            ->first();

        if ($existing) {
            return $this->renderText(json_encode([
                'id' => (int) $existing->id,
                'name' => $existing->name,
                'created' => false,
            ]));
        }

        try {
            // Propel, not a raw insert: a term needs its base object row, its
            // slug and its i18n row, and QubitTerm is what knows to create all
            // three. A direct insert fails under STRICT mode.
            $term = new \QubitTerm();
            $term->taxonomyId = $taxonomyId;
            $term->setName($name, ['culture' => $culture]);
            $term->save();
        } catch (\Exception $e) {
            $this->getResponse()->setStatusCode(500);

            return $this->renderText(json_encode(['error' => 'Could not create the term']));
        }

        return $this->renderText(json_encode([
            'id' => (int) $term->id,
            'name' => $name,
            'created' => true,
        ]));
    }

    /**
     * Generate identifier using Archive Standard scheme {REPO}/{FONDS}/{SEQ:4}.
     *
     * Expects query params: repositoryId, parentId
     * Returns JSON {identifier, scheme}.
     */
    public function executeGenerateIdentifier($request)
    {
        $this->getResponse()->setContentType('application/json');

        $culture = $this->culture();
        $repositoryId = (int) $request->getParameter('repositoryId', 0);
        $parentId = (int) $request->getParameter('parentId', 0);
        $sector = $request->getParameter('sector', 'archive');

        // Try sector-aware NumberingService first. Guard the require so we don't
        // re-include an already-autoloaded class (the unconditional require_once
        // collided -> "Cannot declare class ... already in use"); the class lives
        // under AtomExtensions\Services (NOT AtomFramework\); catch Throwable so any
        // failure degrades to the legacy logic instead of a 500.
        try {
            if (!class_exists('AtomExtensions\\Services\\NumberingService', false)) {
                require_once \sfConfig::get('sf_root_dir') . '/atom-framework/src/Services/NumberingService.php';
            }
            $service = \AtomExtensions\Services\NumberingService::getInstance();
            $identifier = $service->getNextReference($sector, [], $repositoryId ?: null);
            if (!empty($identifier)) {
                return $this->renderText(json_encode(['identifier' => $identifier]));
            }
        } catch (\Throwable $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // Fall through to legacy logic
        }

        $DB = \Illuminate\Database\Capsule\Manager::class;
        $rootId = \AhgCore\Services\InformationObjectCrudService::ROOT_ID;

        // 1. Resolve REPO code
        $repoCode = '';
        if ($repositoryId) {
            $repo = $DB::table('repository')
                ->where('id', $repositoryId)
                ->value('identifier');

            if (!$repo) {
                // Fallback: abbreviate the repository name
                $name = $DB::table('actor_i18n')
                    ->where('id', $repositoryId)
                    ->where('culture', $culture)
                    ->value('authorized_form_of_name');

                if ($name) {
                    // Use uppercase initials of each word, max 6 chars
                    $words = preg_split('/\s+/', trim($name));
                    $repo = '';
                    foreach ($words as $w) {
                        $repo .= strtoupper(mb_substr($w, 0, 1));
                    }
                    $repo = substr($repo, 0, 6);
                }
            }
            $repoCode = $repo ?: 'REPO';
        }

        if (!$repoCode) {
            // Repository is optional - fall back to a placeholder code rather than
            // forcing the user to select a repository before generating.
            $repoCode = 'REPO';
        }

        // 2. Resolve FONDS - walk up parent chain to find fonds-level ancestor
        $fondsCode = '';
        $effectiveParent = $parentId ?: $rootId;

        if ($effectiveParent && $effectiveParent != $rootId) {
            // Walk up from parent to find the fonds (child of root)
            $currentId = $effectiveParent;
            $visited = [];
            while ($currentId && $currentId != $rootId && !isset($visited[$currentId])) {
                $visited[$currentId] = true;
                $row = $DB::table('information_object')
                    ->where('id', $currentId)
                    ->select('identifier', 'parent_id')
                    ->first();

                if (!$row) {
                    break;
                }

                if ((int) $row->parent_id === $rootId) {
                    // This is the fonds-level ancestor
                    $fondsCode = $row->identifier ?: '';
                    break;
                }
                $currentId = (int) $row->parent_id;
            }
        }

        // 3. Sequence - count existing children of target parent + 1
        $childCount = $DB::table('information_object')
            ->where('parent_id', $effectiveParent)
            ->count();
        $seq = str_pad((string) ($childCount + 1), 4, '0', STR_PAD_LEFT);

        // 4. Build identifier
        if ($fondsCode) {
            $identifier = $repoCode . '/' . $fondsCode . '/' . $seq;
        } else {
            // Creating at fonds level (parent is root) - no fonds component
            $identifier = $repoCode . '/' . $seq;
        }

        return $this->renderText(json_encode(['identifier' => $identifier]));
    }

    // ─── Digital Object Actions ──────────────────────────────────────

    /**
     * Upload a digital object for an information object.
     *
     * GET: Shows upload form (requires ?io=<slug>).
     * POST: Processes file upload, delegates to QubitDigitalObject for
     *       file handling and derivative generation.
     */
    public function executeDoUpload($request)
    {
        $this->form = new sfForm();
        $this->form->getValidatorSchema()->setOption('allow_extra_fields', true);

        $culture = $this->culture();

        // ACL - require editor/admin
        $user = $this->getUser();
        if (!$user->isAuthenticated()
            || !($user->hasGroup(\AtomExtensions\Constants\AclConstants::ADMINISTRATOR_ID) || $user->hasGroup(\AtomExtensions\Constants\AclConstants::EDITOR_ID))
        ) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }

        // Resolve the information object
        $ioSlug = $request->getParameter('io', '');
        if (empty($ioSlug)) {
            $this->forward404();
        }

        $this->io = \AhgCore\Services\InformationObjectCrudService::getBySlug($ioSlug, $culture);
        if (!$this->io) {
            $this->forward404();
        }

        // Check if a digital object already exists
        $this->existingDo = \AhgInformationObjectManage\Services\DigitalObjectService::getByInformationObjectId($this->io['id']);

        // Max upload size for display
        $this->maxUploadSize = \AhgInformationObjectManage\Services\DigitalObjectService::formatFileSize(
            \AhgInformationObjectManage\Services\DigitalObjectService::getMaxUploadSize()
        );

        $this->errors = [];

        // Handle POST
        if ($request->isMethod('post')) {
            $this->form->bind($request->getPostParameters());

            if (!$this->form->isValid()) {
                $this->errors[] = __('Invalid form submission.');

                return;
            }

            // Check for uploaded file
            if (!isset($_FILES['file']) || $_FILES['file']['error'] === UPLOAD_ERR_NO_FILE) {
                $this->errors[] = __('Please select a file to upload.');

                return;
            }

            $file = $_FILES['file'];

            if ($file['error'] !== UPLOAD_ERR_OK) {
                $errorMessages = [
                    UPLOAD_ERR_INI_SIZE => __('The uploaded file exceeds the server limit.'),
                    UPLOAD_ERR_FORM_SIZE => __('The uploaded file exceeds the form limit.'),
                    UPLOAD_ERR_PARTIAL => __('The file was only partially uploaded.'),
                    UPLOAD_ERR_NO_TMP_DIR => __('Missing a temporary folder.'),
                    UPLOAD_ERR_CANT_WRITE => __('Failed to write file to disk.'),
                ];
                $this->errors[] = $errorMessages[$file['error']] ?? __('Unknown upload error.');

                return;
            }

            try {
                $ioId = (int) $this->io['id'];

                // If replacing, delete existing digital object first
                if ($this->existingDo && $request->getParameter('replace', '0') === '1') {
                    \AhgInformationObjectManage\Services\DigitalObjectService::delete($this->existingDo['id']);
                } elseif ($this->existingDo) {
                    $this->errors[] = __('A digital object already exists. Check "Replace existing" to overwrite.');

                    return;
                }

                // Move uploaded file to tmp directory
                $movedFile = \Qubit::moveUploadFile($file);
                $tmpFilePath = $movedFile['tmp_name'];

                // Create QubitDigitalObject via Propel (handles derivatives + filesystem).
                // Name the asset after the uploaded file, as base AtoM's uploader does;
                // QubitAsset($path) would take the temporary name (TMPxxxx.jpg).
                $do = new \QubitDigitalObject();
                $do->objectId = $ioId;
                $do->usageId = \QubitTerm::MASTER_ID;
                $do->assets[] = new \QubitAsset(basename((string) $file['name']), file_get_contents($tmpFilePath));
                $do->save();

                // Update search index
                $ioObject = \QubitInformationObject::getById($ioId);
                if ($ioObject) {
                    \QubitSearch::getInstance()->update($ioObject);
                }

                // Clean up tmp file if it still exists
                if (file_exists($tmpFilePath)) {
                    @unlink($tmpFilePath);
                }

                // Redirect to the IO view page
                $this->redirect('/' . $this->io['slug']);
            } catch (\Exception $e) {
                $this->errors[] = __('Upload failed: %1%', ['%1%' => $e->getMessage()]);
            }
        }
    }

    /**
     * Edit digital object metadata.
     *
     * GET: Shows metadata form (filename, mime type, size + editable fields).
     * POST: Updates altText, displayAsCompound, mediaTypeId via Laravel QB.
     */
    public function executeDoEdit($request)
    {
        $this->form = new sfForm();
        $this->form->getValidatorSchema()->setOption('allow_extra_fields', true);

        $culture = $this->culture();

        // ACL
        $user = $this->getUser();
        if (!$user->isAuthenticated()
            || !($user->hasGroup(\AtomExtensions\Constants\AclConstants::ADMINISTRATOR_ID) || $user->hasGroup(\AtomExtensions\Constants\AclConstants::EDITOR_ID))
        ) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }

        $doId = (int) $request->getParameter('id', 0);
        if (!$doId) {
            $this->forward404();
        }

        $svc = '\\AhgInformationObjectManage\\Services\\DigitalObjectService';

        $this->digitalObject = $svc::getById($doId);
        if (!$this->digitalObject) {
            $this->forward404();
        }

        // Get the information object for breadcrumb/redirect
        $ioId = $svc::getInformationObjectId($doId);
        $this->ioSlug = $ioId ? $svc::getIoSlug($ioId) : null;

        // Load properties
        $this->properties = $svc::getProperties($doId, $culture);

        // Load media types for dropdown
        $this->mediaTypes = $svc::getMediaTypes($culture);
        $this->mediaTypeName = $svc::getMediaTypeName($this->digitalObject['mediaTypeId'], $culture);
        $this->usageName = $svc::getUsageName($this->digitalObject['usageId'], $culture);

        // Load metadata from extended table
        $this->metadata = $svc::getMetadata($doId);

        // File size formatted
        $this->fileSizeFormatted = $svc::formatFileSize($this->digitalObject['byteSize']);

        // Thumbnail URL for preview
        $this->thumbnailUrl = null;
        if (!empty($this->digitalObject['derivatives']['thumbnail'])) {
            $thumbDo = $this->digitalObject['derivatives']['thumbnail'];
            $this->thumbnailUrl = '/' . ltrim($thumbDo['path'], '/') . $thumbDo['name'];
        }

        // Reference URL for preview
        $this->referenceUrl = null;
        if (!empty($this->digitalObject['derivatives']['reference'])) {
            $refDo = $this->digitalObject['derivatives']['reference'];
            $this->referenceUrl = '/' . ltrim($refDo['path'], '/') . $refDo['name'];
        }

        $this->errors = [];

        // Handle POST
        if ($request->isMethod('post')) {
            $this->form->bind($request->getPostParameters());
            if (!$this->form->isValid()) {
                $this->errors[] = __('Invalid form submission.');

                return;
            }

            // Update properties (altText, displayAsCompound)
            $svc::updateProperties($doId, [
                'altText' => $request->getParameter('altText', ''),
                'displayAsCompound' => (bool) $request->getParameter('displayAsCompound', 0),
            ], $culture);

            // Update media type via direct QB update
            $newMediaTypeId = $request->getParameter('mediaTypeId', '');
            if ($newMediaTypeId !== '') {
                \Illuminate\Database\Capsule\Manager::table('digital_object')
                    ->where('id', $doId)
                    ->update(['media_type_id' => (int) $newMediaTypeId ?: null]);
            }

            // Redirect back to IO
            if ($this->ioSlug) {
                $this->redirect('/' . $this->ioSlug);
            } else {
                $this->redirect('/');
            }
        }
    }

    /**
     * Delete a digital object and all its derivatives.
     *
     * GET: Shows confirmation page.
     * POST (sf_method=delete): Delegates to QubitDigitalObject::delete()
     *       which handles file cleanup, derivative removal, and index update.
     */
    public function executeDoDelete($request)
    {
        $this->form = new sfForm();
        $culture = $this->culture();

        // ACL
        $user = $this->getUser();
        if (!$user->isAuthenticated()
            || !($user->hasGroup(\AtomExtensions\Constants\AclConstants::ADMINISTRATOR_ID) || $user->hasGroup(\AtomExtensions\Constants\AclConstants::EDITOR_ID))
        ) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }

        $doId = (int) $request->getParameter('id', 0);
        if (!$doId) {
            $this->forward404();
        }

        $svc = '\\AhgInformationObjectManage\\Services\\DigitalObjectService';

        $this->digitalObject = $svc::getById($doId);
        if (!$this->digitalObject) {
            $this->forward404();
        }

        // Get the information object for redirect
        $ioId = $svc::getInformationObjectId($doId);
        $this->ioSlug = $ioId ? $svc::getIoSlug($ioId) : null;
        $this->fileSizeFormatted = $svc::formatFileSize($this->digitalObject['byteSize']);

        // Count derivatives
        $this->derivativeCount = 0;
        if (!empty($this->digitalObject['derivatives'])) {
            foreach ($this->digitalObject['derivatives'] as $d) {
                if ($d) {
                    ++$this->derivativeCount;
                }
            }
        }

        if ($request->isMethod('delete')) {
            $this->form->bind($request->getPostParameters());

            if ($this->form->isValid()) {
                $success = $svc::delete($doId);

                if ($success && $this->ioSlug) {
                    $this->redirect('/' . $this->ioSlug);
                } elseif ($success) {
                    $this->redirect('/');
                } else {
                    $this->errors = [__('Failed to delete the digital object.')];
                }
            }
        }
    }

}
