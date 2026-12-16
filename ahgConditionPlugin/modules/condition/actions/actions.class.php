<?php

use AtomFramework\Http\Controllers\AhgController;
require_once dirname(__FILE__).'/../../../lib/ConditionConstants.php';

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Condition Photo Annotation Actions
 * Handles photo management and annotation for condition reports
 */
class conditionActions extends AhgController
{
    /**
     * #183: condition assessment is internal collection-care work, but the module
     * had unauthenticated creates (photos?id=new) and login-only IDOR on
     * save/upload/delete/updateMeta/aiAssess (deletePhoto even ignored userId) +
     * unauthenticated reads. It is not a public-facing feature, so gate the WHOLE
     * module to authenticated collection-care staff (editor/administrator).
     */
    public function preExecute()
    {
        parent::preExecute();

        if (!$this->getUser()->isAuthenticated()
            || !$this->getUser()->hasCredential(['editor', 'administrator'], false)) {
            $this->forward('admin', 'secure');
        }
    }

    /**
     * Initialize AhgDb for Laravel Query Builder.
     */
    public function boot(): void
    {
        // For AJAX actions, start output buffering to prevent any stray output
        $ajaxActions = ['upload', 'deletePhoto', 'getAnnotation', 'saveAnnotation', 'listPhotos', 'updatePhotoMeta', 'aiAssess'];
        $action = $this->getActionName();
        if (in_array($action, $ajaxActions)) {
            ob_start();
            error_reporting(E_ERROR | E_PARSE); // Suppress notices/warnings for AJAX
        }

        // Load AhgDb class for Laravel Query Builder
        $ahgDbFile = $this->config('sf_plugins_dir') . '/ahgCorePlugin/lib/Core/AhgDb.php';
        if (file_exists($ahgDbFile)) {
            require_once $ahgDbFile;
        }
    }

    /**
     * Helper to return clean JSON response for AJAX actions.
     */
    protected function jsonResponse(array $data)
    {
        // Clear any buffered output
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        // Send JSON directly and exit to prevent any framework output
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data);
        exit;
    }

    /**
     * Display photos for a condition check
     */
    public function executePhotos($request)
    {
        $checkIdParam = $request->getParameter('id');
        $objectId = (int) $request->getParameter('object_id');
        
        // A new check starts on the form; it is created when the form is saved
        // (this used to insert an empty check on a plain GET).
        if ($checkIdParam === 'new' && $objectId) {
            $this->redirect('/condition/check/new/edit?object_id=' . $objectId);
        }
        
        $this->checkId = (int) $checkIdParam;

        if (!$this->checkId) {
            $this->forward404('Condition check ID required');
        }

        // Load service
        require_once dirname(__FILE__, 4).'/lib/Service/ConditionAnnotationService.php';
        $service = new \ahgConditionPlugin\Service\ConditionAnnotationService();

        $this->conditionCheck = $service->getConditionCheckWithObject($this->checkId);

        if (!$this->conditionCheck) {
            $this->forward404('Condition check not found');
        }

        $this->photos = $service->getPhotosForCheck($this->checkId);
        $this->stats = $service->getAnnotationStats($this->checkId);
        $this->canEdit = $this->getUser()->isAuthenticated() &&
                        (($this->getUser()->isAdministrator() || $this->getUser()->hasCredential('editor')) ||
                         $this->getUser()->hasGroup(ConditionConstants::EDITOR_GROUP_ID));

        // Get photo URL helper
        $this->service = $service;

        // AI condition scanning and training-data contribution are only offered
        // when BOTH the AI condition plugin is active AND the AI gateway key is
        // configured. Without the key every scan fails with "AI gateway API key
        // not configured", so showing the button leads nowhere - hide it. This is
        // the same isConfigured() check visionGenerate() makes before it errors.
        $this->aiEnabled = in_array('ahgAiConditionPlugin', sfProjectConfiguration::getActive()->getPlugins(), true)
            && \AtomFramework\Services\AI\AiGatewayClient::fromSettings()->isConfigured();
    }

    /**
     * Annotate a single photo
     */
    public function executeAnnotate($request)
    {
        $this->photoId = (int) $request->getParameter('id');

        if (!$this->photoId) {
            $this->forward404('Photo ID required');
        }

        require_once dirname(__FILE__, 4).'/lib/Service/ConditionAnnotationService.php';
        $service = new \ahgConditionPlugin\Service\ConditionAnnotationService();

        $this->photo = $service->getPhoto($this->photoId);

        if (!$this->photo) {
            $this->forward404('Photo not found');
        }

        $this->conditionCheck = $service->getConditionCheckWithObject((int) $this->photo->condition_check_id);
        $this->annotations = $service->getAnnotations($this->photoId);

        $this->canEdit = $this->getUser()->isAuthenticated() &&
                        (($this->getUser()->isAdministrator() || $this->getUser()->hasCredential('editor')) ||
                         $this->getUser()->hasGroup(ConditionConstants::EDITOR_GROUP_ID));

        $this->imageUrl = $this->getController()->genUrl('@condition_photo_file?id=' . $this->photo->id);
    }

    /**
     * Get annotations for a photo (AJAX)
     */
    public function executeGetAnnotation($request)
    {
        $this->getResponse()->setContentType('application/json');

        $photoId = (int) $request->getParameter('photo_id');

        // If requesting list of photos
        if ($request->getParameter('list')) {
            return $this->executeListPhotos($request);
        }

        if (!$photoId) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Missing photo_id']));
        }

        require_once dirname(__FILE__, 4).'/lib/Service/ConditionAnnotationService.php';
        $service = new \ahgConditionPlugin\Service\ConditionAnnotationService();

        $annotations = $service->getAnnotations($photoId);

        return $this->renderText(json_encode([
            'success' => true,
            'annotations' => $annotations
        ]));
    }

    /**
     * Save annotations for a photo (AJAX)
     */
    public function executeSaveAnnotation($request)
    {
        $this->getResponse()->setContentType('application/json');

        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Not authenticated']));
        }

        // Get JSON body
        $body = json_decode($request->getContent(), true);
        $photoId = (int) ($body['photo_id'] ?? $request->getParameter('photo_id'));
        $annotations = $body['annotations'] ?? [];

        if (!$photoId) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Missing photo_id']));
        }

        require_once dirname(__FILE__, 4).'/lib/Service/ConditionAnnotationService.php';
        $service = new \ahgConditionPlugin\Service\ConditionAnnotationService();

        $userId = (int) $this->getUser()->getAttribute('user_id');
        $result = $service->saveAnnotations($photoId, $annotations, $userId);

        return $this->renderText(json_encode([
            'success' => $result,
            'message' => $result ? 'Annotations saved' : 'Failed to save annotations'
        ]));
    }

    /**
     * Upload new photo
     */
    public function executeUpload($request)
    {
        try {
            if (!$this->getUser()->isAuthenticated()) {
                return $this->jsonResponse(['success' => false, 'error' => 'Not authenticated']);
            }

            $checkId = (int) ($request->getParameter('id') ?: $request->getParameter('condition_check_id'));

            if (!$checkId) {
                return $this->jsonResponse(['success' => false, 'error' => 'Missing condition check ID']);
            }

            if (!isset($_FILES['photo']) || $_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
                $uploadError = isset($_FILES['photo']) ? $_FILES['photo']['error'] : 'No file';
                return $this->jsonResponse(['success' => false, 'error' => 'Upload error: ' . $uploadError]);
            }

            require_once dirname(__FILE__, 4).'/lib/Service/ConditionAnnotationService.php';
            $service = new \ahgConditionPlugin\Service\ConditionAnnotationService();

            $photoType = $request->getParameter('photo_type', 'general');
            $caption = $request->getParameter('caption', '');
            $userId = (int) $this->getUser()->getAttribute('user_id');

            $photoId = $service->uploadPhoto(
                $checkId,
                $_FILES['photo'],
                $photoType,
                $caption,
                $userId
            );

            if ($photoId) {
                $photo = $service->getPhoto($photoId);
                return $this->jsonResponse([
                    'success' => true,
                    'photo_id' => $photoId,
                    'filename' => $photo->filename,
                    'thumbnail' => $photo->thumbnail ?? null
                ]);
            }

            return $this->jsonResponse(['success' => false, 'error' => 'Upload failed - check server logs']);
        } catch (\Exception $e) {
            return $this->jsonResponse(['success' => false, 'error' => 'Exception: ' . $e->getMessage()]);
        }
    }

    /**
     * Delete a photo
     */
    public function executeDeletePhoto($request)
    {
        // POST only (function test, 16 Dec 2026): a GET link could change or delete
        // a photo for a signed-in member of staff. The pages already send POST.
        if (!$request->isMethod('post')) {
            $this->getResponse()->setStatusCode(405);

            return $this->jsonResponse(['success' => false, 'error' => 'Method not allowed']);
        }

        try {
            if (!$this->getUser()->isAuthenticated()) {
                return $this->jsonResponse(['success' => false, 'error' => 'Not authenticated']);
            }

            $photoId = (int) $request->getParameter('id');

            if (!$photoId) {
                return $this->jsonResponse(['success' => false, 'error' => 'Missing photo_id']);
            }

            require_once dirname(__FILE__, 4).'/lib/Service/ConditionAnnotationService.php';
            $service = new \ahgConditionPlugin\Service\ConditionAnnotationService();

            $userId = (int) $this->getUser()->getAttribute('user_id');
            $result = $service->deletePhoto($photoId, $userId);

            return $this->jsonResponse([
                'success' => $result,
                'message' => $result ? 'Photo deleted' : 'Failed to delete photo'
            ]);
        } catch (\Exception $e) {
            return $this->jsonResponse(['success' => false, 'error' => 'Exception: ' . $e->getMessage()]);
        }
    }

    /**
     * View photo details
     */
    public function executeViewPhoto($request)
    {
        $this->photoId = (int) $request->getParameter('id');

        if (!$this->photoId) {
            $this->forward404('Photo ID required');
        }

        require_once dirname(__FILE__, 4).'/lib/Service/ConditionAnnotationService.php';
        $service = new \ahgConditionPlugin\Service\ConditionAnnotationService();

        $this->photo = $service->getPhoto($this->photoId);

        if (!$this->photo) {
            $this->forward404('Photo not found');
        }

        $this->conditionCheck = $service->getConditionCheckWithObject((int) $this->photo->condition_check_id);
        $this->annotations = $service->getAnnotations($this->photoId);
        $this->imageUrl = $this->getController()->genUrl('@condition_photo_file?id=' . $this->photo->id);

        // No template of its own: show the annotation page read-only.
        $this->canEdit = false;
        $this->setTemplate('annotate');
    }

    /**
     * Stream one condition photo (?thumb=1 for its thumbnail). Condition photos
     * are collection-care records: they go through this module's staff gate in
     * preExecute, not out of uploads/ as static files.
     */
    public function executePhotoFile($request)
    {
        require_once dirname(__FILE__, 4).'/lib/Service/ConditionAnnotationService.php';
        $service = new \ahgConditionPlugin\Service\ConditionAnnotationService();

        $photo = $service->getPhoto((int) $request->getParameter('id'));
        $path = $photo ? $service->photoFilePath($photo, (bool) $request->getParameter('thumb')) : null;
        if (!$path) {
            $this->forward404('Photo not found');
        }

        // Raster images only: an SVG shown inline can carry script.
        $type = (string) mime_content_type($path);
        if (!in_array($type, ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/tiff'], true)) {
            $this->forward404('Not an image');
        }

        $response = $this->getResponse();
        $response->clearHttpHeaders();
        $response->setContentType($type);
        $response->setHttpHeader('Content-Disposition', 'inline; filename="'.str_replace('"', '', basename($path)).'"');
        $response->setHttpHeader('Content-Length', (string) filesize($path));
        $response->setHttpHeader('Cache-Control', 'private, max-age=3600');
        $response->setHttpHeader('X-Content-Type-Options', 'nosniff');
        $response->sendHttpHeaders();
        readfile($path);

        return sfView::NONE;
    }

    /**
     * Export condition report with annotated images
     */
    public function executeExportReport($request)
    {
        $checkId = (int) $request->getParameter('id');

        if (!$checkId) {
            $this->forward404('Condition check ID required');
        }

        $format = $request->getParameter('format', 'pdf');

        require_once dirname(__FILE__, 4).'/lib/Service/ConditionAnnotationService.php';
        $service = new \ahgConditionPlugin\Service\ConditionAnnotationService();

        $this->conditionCheck = $service->getConditionCheckWithObject($checkId);

        if (!$this->conditionCheck) {
            $this->forward404('Condition check not found');
        }

        $this->photos = $service->getPhotosForCheck($checkId);
        $this->stats = $service->getAnnotationStats($checkId);

        // For now, render HTML report - PDF generation can be added later
        $this->setLayout(false);
        $this->setTemplate('exportReport');
    }

    /**
     * Get photos list for a condition check (AJAX)
     */
    public function executeListPhotos($request)
    {
        $this->getResponse()->setContentType('application/json');

        $checkId = (int) ($request->getParameter('condition_check_id') ?: $request->getParameter('id'));

        if (!$checkId) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Missing condition_check_id']));
        }

        require_once dirname(__FILE__, 4).'/lib/Service/ConditionAnnotationService.php';
        $service = new \ahgConditionPlugin\Service\ConditionAnnotationService();

        $photos = $service->getPhotosForCheck($checkId);

        // Add annotation count and URLs
        $result = [];
        foreach ($photos as $photo) {
            $annotations = json_decode($photo->annotation_data ?: '[]', true);
            $result[] = [
                'id' => $photo->id,
                'filename' => $photo->filename,
                'thumbnail' => $photo->thumbnail,
                'caption' => $photo->caption,
                'photo_type' => $photo->photo_type,
                'annotation_count' => is_array($annotations) ? count($annotations) : 0,
                'url' => $this->getController()->genUrl('@condition_photo_file?id=' . $photo->id),
                'thumbnail_url' => $this->getController()->genUrl('@condition_photo_file?id=' . $photo->id) . ($photo->thumbnail ? '?thumb=1' : ''),
            ];
        }

        return $this->renderText(json_encode([
            'success' => true,
            'photos' => $result
        ]));
    }

    /**
     * Update photo metadata
     */
    public function executeUpdatePhotoMeta($request)
    {
        // POST only (function test, 16 Dec 2026): a GET link could change or delete
        // a photo for a signed-in member of staff. The pages already send POST.
        if (!$request->isMethod('post')) {
            $this->getResponse()->setStatusCode(405);

            return $this->jsonResponse(['success' => false, 'error' => 'Method not allowed']);
        }

        $this->getResponse()->setContentType('application/json');

        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Not authenticated']));
        }

        $photoId = (int) $request->getParameter('id');
        $caption = $request->getParameter('caption', '');
        $photoType = $request->getParameter('photo_type', 'general');

        if (!$photoId) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Missing photo_id']));
        }

        require_once dirname(__FILE__, 4).'/lib/Service/ConditionAnnotationService.php';
        $service = new \ahgConditionPlugin\Service\ConditionAnnotationService();

        $result = $service->updatePhotoMeta($photoId, $caption, $photoType);

        return $this->renderText(json_encode([
            'success' => $result,
            'message' => $result ? 'Photo info updated' : 'Failed to update photo info'
        ]));
    }

    /**
     * AJAX autocomplete for objects with digital images
     */
    public function executeObjectAutocomplete($request)
    {
        $query = $request->getParameter('q', '');
        $results = [];

        if (strlen($query) >= 2) {
            $objects = DB::table('information_object as io')
                ->leftJoin('information_object_i18n as i18n', function ($join) {
                    $join->on('io.id', '=', 'i18n.id')
                        ->where('i18n.culture', '=', 'en');
                })
                ->leftJoin('slug', 'io.id', '=', 'slug.object_id')
                ->leftJoin('digital_object as do', 'io.id', '=', 'do.object_id')
                ->where(function ($q) use ($query) {
                    $q->where('i18n.title', 'LIKE', "%{$query}%")
                        ->orWhere('io.identifier', 'LIKE', "%{$query}%");
                })
                ->whereNotNull('do.id')
                ->select('io.id', 'io.identifier', 'i18n.title', 'slug.slug')
                ->limit(20)
                ->get();

            foreach ($objects as $obj) {
                $results[] = [
                    'id' => $obj->id,
                    'text' => ($obj->identifier ? "[{$obj->identifier}] " : '') . ($obj->title ?: 'Untitled'),
                    'identifier' => $obj->identifier,
                    'title' => $obj->title,
                    'slug' => $obj->slug,
                ];
            }
        }

        $this->getResponse()->setContentType('application/json');
        return $this->renderText(json_encode(['results' => $results]));
    }

    /**
     * Condition check overview for an object
     */
    public function executeConditionCheck($request)
    {
        $this->slug = $request->getParameter('slug');

        // Get resource by slug using Laravel
        $slugRecord = DB::table('slug')
            ->where('slug', $this->slug)
            ->first();

        if (!$slugRecord) {
            $this->forward404('Object not found');
        }

        $this->resource = DB::table('information_object')
            ->where('id', $slugRecord->object_id)
            ->first();

        if (!$this->resource) {
            $this->forward404('Object not found');
        }

        // Get title from i18n
        $i18n = DB::table('information_object_i18n')
            ->where('id', $this->resource->id)
            ->where('culture', \AtomExtensions\Helpers\CultureHelper::getCulture())
            ->first();

        $this->resourceTitle = $i18n->title ?? $this->slug;

        // Get condition checks for this object
        try {
            $this->conditions = DB::table('spectrum_condition_check')
                ->where('object_id', $this->resource->id)
                ->orderBy('check_date', 'desc')
                ->get()
                ->toArray();
        } catch (\Exception $e) {
            $this->conditions = [];
        }

        $this->latestCondition = !empty($this->conditions) ? $this->conditions[0] : null;
    }

    /**
     * Record or edit a condition check.
     *
     * There was no way to fill in a condition check: "Edit Condition Check" went back
     * to the object's list, and "New Condition Check" created an empty check
     * ("checked by System", rating pending) the moment the link was opened. A check
     * is now created only when this form is saved, and every assessment field the
     * table holds can be entered and corrected here.
     */
    public function executeEdit($request)
    {
        $idParam = $request->getParameter('id');
        $isNew = 'new' === $idParam;

        if ($isNew) {
            $objectId = (int) $request->getParameter('object_id');
            $this->check = null;
        } else {
            $this->check = DB::table('spectrum_condition_check')->where('id', (int) $idParam)->first();
            if (!$this->check) {
                $this->forward404('Condition check not found');
            }
            $objectId = (int) $this->check->object_id;
        }

        $this->object = DB::table('information_object as io')
            ->leftJoin('information_object_i18n as i', function ($j) {
                $j->on('i.id', '=', 'io.id')->where('i.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->leftJoin('slug as s', 's.object_id', '=', 'io.id')
            ->where('io.id', $objectId)
            ->select('io.id', 'io.identifier', 'i.title', 's.slug')
            ->first();
        if (!$this->object) {
            $this->forward404('Object not found');
        }

        $this->isNew = $isNew;
        $this->ratings = DB::table('condition_vocabulary')->where('vocabulary_type', 'condition')->where('is_active', 1)->orderBy('sort_order')->pluck('display_name', 'code')->all();
        $this->priorities = DB::table('condition_vocabulary')->where('vocabulary_type', 'priority')->where('is_active', 1)->orderBy('sort_order')->pluck('display_name', 'code')->all();
        $this->errors = [];

        $fields = ['check_date', 'check_reason', 'checked_by', 'overall_condition', 'completeness', 'condition_description',
            'hazards_noted', 'technical_assessment', 'recommendations', 'treatment_priority', 'next_check_date',
            'environment_recommendation', 'handling_recommendation', 'display_recommendation', 'storage_recommendation',
            'packing_recommendation', 'condition_note'];

        if ($request->isMethod('post')) {
            $data = [];
            foreach ($fields as $k) {
                $v = trim((string) $request->getParameter($k, ''));
                $data[$k] = '' === $v ? null : $v;
            }

            if (empty($data['check_date'])) {
                $this->errors['check_date'] = 'Enter the date of the check.';
            }
            if (empty($data['checked_by'])) {
                $this->errors['checked_by'] = 'Enter who carried out the check.';
            }
            if (empty($data['overall_condition']) || !isset($this->ratings[$data['overall_condition']])) {
                $this->errors['overall_condition'] = 'Choose the overall condition.';
            }
            if (!empty($data['treatment_priority']) && !isset($this->priorities[$data['treatment_priority']])) {
                $this->errors['treatment_priority'] = 'Choose a treatment priority from the list.';
            }
            if (!empty($data['next_check_date']) && !empty($data['check_date']) && $data['next_check_date'] < $data['check_date']) {
                $this->errors['next_check_date'] = 'The next check is before this check.';
            }

            if ($this->errors) {
                $this->values = $data;

                return sfView::SUCCESS;
            }

            // Mirrors kept in step: other screens and the exported report read
            // condition_rating and recommended_treatment rather than these fields.
            $data['condition_rating'] = $data['overall_condition'];
            $data['recommended_treatment'] = $data['recommendations'];
            $data['updated_at'] = date('Y-m-d H:i:s');

            if ($isNew) {
                $base = 'CC-' . date('Ymd', strtotime($data['check_date'])) . '-' . $objectId;
                $ref = $base;
                for ($n = 2; DB::table('spectrum_condition_check')->where('condition_check_reference', $ref)->exists(); ++$n) {
                    $ref = $base . '-' . $n;
                }
                $id = DB::table('spectrum_condition_check')->insertGetId($data + [
                    'object_id' => $objectId,
                    'condition_check_reference' => $ref,
                    'condition_reference' => $ref,
                    'photo_count' => 0,
                    'created_at' => date('Y-m-d H:i:s'),
                    'created_by' => $this->getUser()->getAttribute('user_id'),
                ]);
                $this->getUser()->setFlash('notice', 'Condition check ' . $ref . ' recorded.');
            } else {
                $id = (int) $this->check->id;
                DB::table('spectrum_condition_check')->where('id', $id)->update($data);
                $this->getUser()->setFlash('notice', 'Condition check updated.');
            }

            $this->redirect('/condition/check/' . $id . '/view');
        }

        if ($isNew) {
            $userId = (int) $this->getUser()->getAttribute('user_id');
            $user = DB::table('user')->where('id', $userId)->value('username');
            $this->values = ['check_date' => date('Y-m-d'), 'checked_by' => $user];
        } else {
            $this->values = [];
            foreach ($fields as $k) {
                $this->values[$k] = $this->check->{$k} ?? null;
            }
            $this->values['check_date'] = $this->check->check_date ? substr($this->check->check_date, 0, 10) : null;
        }
    }

    /**
     * Admin dashboard for condition management
     */
    public function executeAdmin($request)
    {
        // Read-only statistics over condition checks, which editors record; the
        // Reports page links it for editors. Same rule as the module's security.yml.
        if (!$this->getUser()->isAuthenticated()
            || !$this->getUser()->hasCredential(['editor', 'administrator'], false)) {
            $this->forward('admin', 'secure');
        }

        // Summary statistics
        try {
            $this->totalChecks = DB::table('spectrum_condition_check')->count();
            $this->recentChecks = DB::table('spectrum_condition_check')
                ->leftJoin('information_object_i18n as ioi', function ($j) {
                    $j->on('ioi.id', '=', 'spectrum_condition_check.object_id')
                      ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
                })
                ->orderBy('spectrum_condition_check.check_date', 'desc')
                ->limit(20)
                ->select([
                    'spectrum_condition_check.*',
                    'ioi.title as object_title',
                ])
                ->get();

            $this->byCondition = DB::table('spectrum_condition_check')
                ->selectRaw('overall_condition, COUNT(*) as count')
                ->groupBy('overall_condition')
                ->orderByDesc('count')
                ->get();

            // Photos and their annotations (a JSON list per photo) live in
            // spectrum_condition_photo. The old condition_photo/condition_annotation
            // tables do not exist; the failed count dropped into the catch below and
            // the whole dashboard read 0.
            $this->totalPhotos = DB::table('spectrum_condition_photo')->count();
            $this->totalAnnotations = (int) DB::table('spectrum_condition_photo')
                ->selectRaw('COALESCE(SUM(CASE WHEN JSON_VALID(annotations) THEN JSON_LENGTH(annotations) ELSE 0 END), 0) AS n')
                ->value('n');
        } catch (\Exception $e) {
            $this->totalChecks = 0;
            $this->recentChecks = collect();
            $this->byCondition = collect();
            $this->totalPhotos = 0;
            $this->totalAnnotations = 0;
        }
    }

    /**
     * AI Condition Assessment - analyze a photo via LLaVA and save results.
     * POST /condition/ai-assess (AJAX)
     * Params: photo_id, object_id, material_type (optional)
     */
    public function executeAiAssess($request)
    {
        if (!$request->isMethod('post')) {
            return $this->renderJson(['success' => false, 'error' => 'POST required']);
        }

        $user = $this->getContext()->getUser();
        if (!$user->isAuthenticated()) {
            return $this->renderJson(['success' => false, 'error' => 'Authentication required']);
        }

        $photoId = (int) $request->getParameter('photo_id');
        $objectId = (int) $request->getParameter('object_id');
        $materialType = $request->getParameter('material_type', 'unknown');

        if (!$photoId || !$objectId) {
            return $this->renderJson(['success' => false, 'error' => 'photo_id and object_id required']);
        }

        $userId = (int) $user->getAttribute('user_id');

        try {
            require_once dirname(__FILE__) . '/../../../lib/Service/ConditionAIService.php';
            $aiService = new \AhgCondition\Service\ConditionAIService();
            $result = $aiService->analyzeAndSave($objectId, $photoId, $materialType, $userId);

            return $this->renderJson($result);
        } catch (\Exception $e) {
            return $this->renderJson(['success' => false, 'error' => $e->getMessage()]);
        }
    }
}
