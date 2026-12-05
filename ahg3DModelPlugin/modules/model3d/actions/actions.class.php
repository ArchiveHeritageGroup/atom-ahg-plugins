<?php

use AtomFramework\Http\Controllers\AhgController;
/**
 * ahg3DModel Actions
 * 
 * Handles 3D model CRUD operations, viewing, and IIIF 3D manifest generation
 * 
 * @package ahg3DModelPlugin
 * @subpackage actions
 * @author Johan Pieterse - The Archive and Heritage Group
 */
class model3dActions extends AhgController
{
    private $model3DService;
    private $db;

    public function boot(): void
    {
        // Use AhgCore for database access
        $corePluginPath = $this->config('sf_root_dir') . '/plugins/ahgCorePlugin/lib/Core/AhgDb.php';
        if (file_exists($corePluginPath)) {
            require_once $corePluginPath;
        }

        // Fallback to bootstrap if AhgCore not available
        if (!class_exists('AhgCore\\Core\\AhgDb')) {
            $bootstrapPath = $this->config('sf_root_dir') . '/atom-framework/bootstrap.php';
            if (file_exists($bootstrapPath)) {
                require_once $bootstrapPath;
            }
        }

        // Manually load the service file if not autoloaded
        $servicePath = $this->config('sf_root_dir') . '/atom-framework/src/Services/Model3DService.php';
        if (file_exists($servicePath)) {
            require_once $servicePath;
        }

        // Initialize database manager - use AhgDb if available
        $this->db = class_exists('AhgCore\\Core\\AhgDb')
            ? \AhgCore\Core\AhgDb::class
            : \Illuminate\Database\Capsule\Manager::class;

        // Initialize service
        if (class_exists('\AtomFramework\Services\Model3DService')) {
            $this->model3DService = new \AtomFramework\Services\Model3DService();
        }
    }

    /**
     * List all 3D models (admin view)
     */
    public function executeIndex($request)
    {
        // Check authentication
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('@homepage');
        }

        $db = $this->db;

        $page = max(1, (int)$request->getParameter('page', 1));
        $limit = 20;
        $offset = ($page - 1) * $limit;

        // Get all 3D models with object info
        $this->models = $db::table('object_3d_model as m')
            ->leftJoin('object_3d_model_i18n as i18n', function($join) {
                $join->on('m.id', '=', 'i18n.model_id')
                     ->where('i18n.culture', '=', 'en');
            })
            ->leftJoin('information_object_i18n as ioi', function($join) {
                $join->on('m.object_id', '=', 'ioi.id')
                     ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->leftJoin('slug', function($join) {
                $join->on('m.object_id', '=', 'slug.object_id');
            })
            ->orderBy('m.created_at', 'desc')
            ->offset($offset)
            ->limit($limit)
            ->select(
                'm.*',
                'i18n.title',
                'i18n.description',
                'ioi.title as object_title',
                'slug.slug as object_slug'
            )
            ->get()
            ->toArray();

        // Total count for pagination
        $this->totalCount = $db::table('object_3d_model')->count();
        $this->currentPage = $page;
        $this->totalPages = ceil($this->totalCount / $limit);
    }

    /**
     * View a single 3D model
     */
    public function executeView($request)
    {
        $modelId = (int)$request->getParameter('id');
        $db = $this->db;

        // Get model with translations
        $this->model = $db::table('object_3d_model as m')
            ->leftJoin('object_3d_model_i18n as i18n', function($join) {
                $join->on('m.id', '=', 'i18n.model_id')
                     ->where('i18n.culture', '=', 'en');
            })
            ->where('m.id', $modelId)
            ->select('m.*', 'i18n.title', 'i18n.description', 'i18n.alt_text')
            ->first();

        if (!$this->model) {
            $this->forward404('3D model not found');
        }

        // Get hotspots
        $this->hotspots = $db::table('object_3d_hotspot as h')
            ->leftJoin('object_3d_hotspot_i18n as i18n', function($join) {
                $join->on('h.id', '=', 'i18n.hotspot_id')
                     ->where('i18n.culture', '=', 'en');
            })
            ->where('h.model_id', $modelId)
            ->where('h.is_visible', 1)
            ->orderBy('h.display_order')
            ->select('h.*', 'i18n.title', 'i18n.description')
            ->get()
            ->toArray();

        // Get object info
        $this->object = $db::table('information_object as io')
            ->leftJoin('information_object_i18n as ioi', function($join) {
                $join->on('io.id', '=', 'ioi.id')
                     ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->leftJoin('slug', 'io.id', '=', 'slug.object_id')
            ->where('io.id', $this->model->object_id)
            ->select('io.id', 'ioi.title', 'slug.slug')
            ->first();

        // Log view action
        $this->logAction($modelId, 'view');
    }

    /**
     * Embedded viewer (for iframes)
     */
    public function executeEmbed($request)
    {
        $modelId = (int)$request->getParameter('id');
        $db = $this->db;

        $this->model = $db::table('object_3d_model as m')
            ->leftJoin('object_3d_model_i18n as i18n', function($join) {
                $join->on('m.id', '=', 'i18n.model_id')
                     ->where('i18n.culture', '=', 'en');
            })
            ->where('m.id', $modelId)
            ->where('m.is_public', 1)
            ->select('m.*', 'i18n.title', 'i18n.description', 'i18n.alt_text')
            ->first();

        if (!$this->model) {
            $this->forward404('Model not found');
        }

        // Get hotspots
        $this->hotspots = $db::table('object_3d_hotspot as h')
            ->leftJoin('object_3d_hotspot_i18n as i18n', function($join) {
                $join->on('h.id', '=', 'i18n.hotspot_id')
                     ->where('i18n.culture', '=', 'en');
            })
            ->where('h.model_id', $modelId)
            ->where('h.is_visible', 1)
            ->orderBy('h.display_order')
            ->select('h.*', 'i18n.title', 'i18n.description')
            ->get()
            ->toArray();

        $this->viewerType = $request->getParameter('viewer', 'model-viewer');

        // Minimal layout for embed
        $this->setLayout(false);
    }

    /**
     * Upload a new 3D model
     */
    public function executeUpload($request)
    {
        // Check authentication
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('@homepage');
        }

        if (!$this->getUser()->hasCredential('administrator') && 
            !$this->getUser()->hasCredential('editor')) {
            $this->forward('default', 'secure');
        }

        $this->objectId = (int)$request->getParameter('object_id');
        $db = $this->db;

        // Get object info
        $this->object = $db::table('information_object as io')
            ->leftJoin('information_object_i18n as ioi', function($join) {
                $join->on('io.id', '=', 'ioi.id')
                     ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->leftJoin('slug', 'io.id', '=', 'slug.object_id')
            ->where('io.id', $this->objectId)
            ->select('io.id', 'ioi.title', 'slug.slug')
            ->first();

        if (!$this->object) {
            $this->forward404('Object not found');
        }

        // Get settings
        $this->maxFileSize = $this->getSetting('max_file_size_mb', 100);
        $this->allowedFormats = json_decode($this->getSetting('allowed_formats', '["glb","gltf","usdz"]'), true);

        // Handle POST
        if ($request->isMethod('post')) {
            $this->processUpload($request);
        }
    }

    /**
     * Process file upload
     */
    private function processUpload(sfWebRequest $request)
    {
        $db = $this->db;
        $uploadDir = $this->config('sf_upload_dir') . '/3d/' . $this->objectId;

        // Create directory
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        // Get uploaded file
        $file = $request->getFiles('model_file');
        if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
            $this->getUser()->setFlash('error', 'File upload failed');
            return;
        }

        // Validate extension
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $this->allowedFormats)) {
            $this->getUser()->setFlash('error', 'Invalid file format. Allowed: ' . implode(', ', $this->allowedFormats));
            return;
        }

        // Validate size
        $maxBytes = $this->maxFileSize * 1024 * 1024;
        if ($file['size'] > $maxBytes) {
            $this->getUser()->setFlash('error', 'File too large. Maximum: ' . $this->maxFileSize . 'MB');
            return;
        }

        // Generate unique filename
        $filename = uniqid() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $file['name']);
        $filePath = $uploadDir . '/' . $filename;

        // Move file
        if (!move_uploaded_file($file['tmp_name'], $filePath)) {
            $this->getUser()->setFlash('error', 'Failed to save file');
            return;
        }

        // Determine format
        $format = $ext;
        $mimeTypes = [
            'glb' => 'model/gltf-binary',
            'gltf' => 'model/gltf+json',
            'obj' => 'model/obj',
            'stl' => 'model/stl',
            'ply' => 'application/x-ply',
            'usdz' => 'model/vnd.usdz+zip',
        ];
        $mimeType = $mimeTypes[$ext] ?? 'application/octet-stream';

        // Check if first model for this object
        $existingCount = $db::table('object_3d_model')
            ->where('object_id', $this->objectId)
            ->count();
        $isPrimary = ($existingCount === 0) ? 1 : 0;

        // Insert record
        $modelId = $db::table('object_3d_model')->insertGetId([
            'object_id' => $this->objectId,
            'filename' => $filename,
            'original_filename' => $file['name'],
            'file_path' => '3d/' . $this->objectId . '/' . $filename,
            'file_size' => $file['size'],
            'mime_type' => $mimeType,
            'format' => $format,
            'auto_rotate' => 1,
            'rotation_speed' => 30,
            'camera_orbit' => '0deg 75deg 105%',
            'field_of_view' => '30deg',
            'exposure' => 1.0,
            'shadow_intensity' => 1.0,
            'shadow_softness' => 1.0,
            'background_color' => '#f5f5f5',
            'ar_enabled' => 1,
            'ar_scale' => 'auto',
            'ar_placement' => 'floor',
            'is_primary' => $isPrimary,
            'is_public' => $request->getParameter('is_public', 1),
            'display_order' => $existingCount,
            'created_by' => $this->getUser()->getUserId(),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        // Insert translation
        $title = $request->getParameter('title') ?: pathinfo($file['name'], PATHINFO_FILENAME);
        $db::table('object_3d_model_i18n')->insert([
            'model_id' => $modelId,
            'culture' => \AtomExtensions\Helpers\CultureHelper::getCulture(),
            'title' => $title,
            'description' => $request->getParameter('description'),
            'alt_text' => $request->getParameter('alt_text'),
        ]);

        // Log action
        $this->logAction($modelId, 'upload', ['filename' => $file['name'], 'size' => $file['size']]);

        $this->getUser()->setFlash('notice', '3D model uploaded successfully');
        $this->redirect(['module' => 'model3d', 'action' => 'view', 'id' => $modelId]);
    }

    /**
     * Edit 3D model settings
     */
    public function executeEdit($request)
    {
        // Check authentication
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('@homepage');
        }

        if (!$this->getUser()->hasCredential('administrator') && 
            !$this->getUser()->hasCredential('editor')) {
            $this->forward('default', 'secure');
        }

        $modelId = (int)$request->getParameter('id');
        $db = $this->db;

        // Get model
        $this->model = $db::table('object_3d_model as m')
            ->leftJoin('object_3d_model_i18n as i18n', function($join) {
                $join->on('m.id', '=', 'i18n.model_id')
                     ->where('i18n.culture', '=', 'en');
            })
            ->where('m.id', $modelId)
            ->select('m.*', 'i18n.title', 'i18n.description', 'i18n.alt_text')
            ->first();

        if (!$this->model) {
            $this->forward404('Model not found');
        }

        // Get hotspots
        $this->hotspots = $db::table('object_3d_hotspot as h')
            ->leftJoin('object_3d_hotspot_i18n as i18n', function($join) {
                $join->on('h.id', '=', 'i18n.hotspot_id')
                     ->where('i18n.culture', '=', 'en');
            })
            ->where('h.model_id', $modelId)
            ->orderBy('h.display_order')
            ->select('h.*', 'i18n.title', 'i18n.description')
            ->get()
            ->toArray();

        // Get object info
        $this->object = $db::table('information_object as io')
            ->leftJoin('information_object_i18n as ioi', function($join) {
                $join->on('io.id', '=', 'ioi.id')
                     ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->leftJoin('slug', 'io.id', '=', 'slug.object_id')
            ->where('io.id', $this->model->object_id)
            ->select('io.id', 'ioi.title', 'slug.slug')
            ->first();

        // Handle POST
        if ($request->isMethod('post')) {
            $this->processSave($request, $modelId);
        }
    }

    /**
     * Process model update
     */
    private function processSave(sfWebRequest $request, int $modelId)
    {
        $db = $this->db;
        
        // Capture old values for audit trail
        $oldValues = $this->captureModelValues($modelId);

        // These values are written into viewer attributes and script, so only the
        // shapes model-viewer understands are kept (e.g. "0deg 75deg 105%", "30deg", "#f5f5f5").
        $viewerValue = function (string $key, string $default) use ($request): string {
            $v = trim((string) $request->getParameter($key, $default));

            return preg_match('/^[0-9a-z.%+\- ]{1,64}$/i', $v) ? $v : $default;
        };
        $bg = (string) $request->getParameter('background_color', '#f5f5f5');
        $bg = preg_match('/^#[0-9a-f]{3,8}$/i', $bg) ? $bg : '#f5f5f5';
        $arScale = in_array($request->getParameter('ar_scale'), ['auto', 'fixed'], true) ? $request->getParameter('ar_scale') : 'auto';
        $arPlacement = in_array($request->getParameter('ar_placement'), ['floor', 'wall'], true) ? $request->getParameter('ar_placement') : 'floor';

        // Update model settings
        $db::table('object_3d_model')
            ->where('id', $modelId)
            ->update([
                'auto_rotate' => $request->getParameter('auto_rotate', 0) ? 1 : 0,
                'rotation_speed' => (int)$request->getParameter('rotation_speed', 30),
                'camera_orbit' => $viewerValue('camera_orbit', '0deg 75deg 105%'),
                'field_of_view' => $viewerValue('field_of_view', '30deg'),
                'exposure' => (float)$request->getParameter('exposure', 1.0),
                'shadow_intensity' => (float)$request->getParameter('shadow_intensity', 1.0),
                'shadow_softness' => (float)$request->getParameter('shadow_softness', 1.0),
                'background_color' => $bg,
                'ar_enabled' => $request->getParameter('ar_enabled', 0) ? 1 : 0,
                'ar_scale' => $arScale,
                'ar_placement' => $arPlacement,
                'is_primary' => $request->getParameter('is_primary', 0) ? 1 : 0,
                'is_public' => $request->getParameter('is_public', 0) ? 1 : 0,
                'updated_by' => $this->getUser()->getUserId(),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

        // Capture / provenance / technical / licensing metadata (Heratio parity).
        $nz = fn($k) => (($v = trim((string) $request->getParameter($k))) !== '') ? $v : null;
        $nzInt = fn($k) => (($v = $request->getParameter($k)) !== null && $v !== '') ? (int) $v : null;
        $nzDec = fn($k) => (($v = $request->getParameter($k)) !== null && $v !== '') ? (float) $v : null;
        $nzBool = fn($k) => in_array($request->getParameter($k), ['0', '1'], true) ? (int) $request->getParameter($k) : null;
        $db::table('object_3d_model')->where('id', $modelId)->update([
            'real_width' => $nzDec('real_width'), 'real_height' => $nzDec('real_height'), 'real_depth' => $nzDec('real_depth'),
            'dimension_unit' => $nz('dimension_unit'), 'scale_note' => $nz('scale_note'), 'coordinate_system' => $nz('coordinate_system'),
            'bounding_box' => $nz('bounding_box'), 'format_version' => $nz('format_version'), 'compression' => $nz('compression'),
            'is_lossless_master' => $nzBool('is_lossless_master'), 'pbr_maps' => $nz('pbr_maps'), 'texture_colorspace' => $nz('texture_colorspace'),
            'lod_levels' => $nzInt('lod_levels'), 'is_watertight' => $nzBool('is_watertight'), 'has_rig' => $nzBool('has_rig'),
            'capture_method' => $nz('capture_method'), 'capture_device' => $nz('capture_device'), 'capture_date' => $nz('capture_date'),
            'capture_operator' => $nz('capture_operator'), 'source_count' => $nzInt('source_count'), 'point_density' => $nz('point_density'),
            'accuracy_mm' => $nzDec('accuracy_mm'), 'processing_software' => $nz('processing_software'), 'processing_notes' => $nz('processing_notes'),
            'georeference' => $nz('georeference'), 'model_author' => $nz('model_author'), 'derivation_note' => $nz('derivation_note'),
            'model_license' => $nz('model_license'), 'model_license_holder' => $nz('model_license_holder'), 'attribution' => $nz('attribution'),
            'turntable_mp4_path' => $nz('turntable_mp4_path'),
        ]);

        // Update translations
        $db::table('object_3d_model_i18n')
            ->updateOrInsert(
                ['model_id' => $modelId, 'culture' => \AtomExtensions\Helpers\CultureHelper::getCulture()],
                [
                    'title' => $request->getParameter('title'),
                    'description' => $request->getParameter('description'),
                    'alt_text' => $request->getParameter('alt_text'),
                ]
            );

        // Clear manifest cache
        if (class_exists('\\Illuminate\\Database\\Capsule\\Manager')) {
            $db::table('iiif_3d_manifest')
                ->where('model_id', $modelId)
                ->delete();
        } else {
            $conn = \Propel::getConnection();
            $stmt = $conn->prepare('DELETE FROM iiif_3d_manifest WHERE model_id = ?');
            $stmt->execute([$modelId]);
        }

        // Log action
        $this->logAction($modelId, 'update');

        // Capture new values and log to central audit trail via AhgAuditService
        $newValues = $this->captureModelValues($modelId);
        $this->logToAuditService('update', $modelId, $oldValues, $newValues);

        $this->getUser()->setFlash('notice', 'Model settings updated');
        $this->redirect(['module' => 'model3d', 'action' => 'edit', 'id' => $modelId]);
    }

    /**
     * Delete a 3D model
     */
    public function executeDelete($request)
    {
        // Check authentication
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('@homepage');
        }

        if (!$this->getUser()->hasCredential('administrator')) {
            $this->forward('default', 'secure');
        }

        $modelId = (int)$request->getParameter('id');
        $db = $this->db;

        // Get model
        $model = $db::table('object_3d_model')->where('id', $modelId)->first();
        if (!$model) {
            $this->forward404('Model not found');
        }

        $objectId = $model->object_id;

        // Delete the file only if this plugin stored it (uploads/3d/...). A model
        // registered from an existing digital object points at that object's
        // master file, which must survive the removal of its 3D settings.
        $relative = \AtomFramework\Services\Model3DService::relativeUploadPath((string) $model->file_path);
        $filePath = $this->config('sf_upload_dir') . '/' . $relative;
        if (str_starts_with($relative, '3d/') && is_file($filePath)) {
            unlink($filePath);
        }

        // Delete poster if exists
        if ($model->poster_image) {
            $posterPath = $this->config('sf_upload_dir') . '/' . $model->poster_image;
            if (file_exists($posterPath)) {
                unlink($posterPath);
            }
        }

        // Log before delete
        $this->logAction($modelId, 'delete', ['filename' => $model->original_filename]);

        // Delete related records
        if (class_exists('\\Illuminate\\Database\\Capsule\\Manager')) {
            $hotspotIds = $db::table('object_3d_hotspot')
                ->where('model_id', $modelId)
                ->pluck('id');

            $db::table('object_3d_hotspot_i18n')
                ->whereIn('hotspot_id', $hotspotIds)
                ->delete();

            $db::table('object_3d_hotspot')
                ->where('model_id', $modelId)
                ->delete();

            $db::table('object_3d_texture')
                ->where('model_id', $modelId)
                ->delete();

            $db::table('object_3d_model_i18n')
                ->where('model_id', $modelId)
                ->delete();

            $db::table('iiif_3d_manifest')
                ->where('model_id', $modelId)
                ->delete();

            $db::table('object_3d_model')
                ->where('id', $modelId)
                ->delete();
        } else {
            $conn = \Propel::getConnection();
            $hotspotIds = [];
            $stmt = $conn->prepare('SELECT id FROM object_3d_hotspot WHERE model_id = ?');
            $stmt->execute([$modelId]);
            while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                $hotspotIds[] = $row['id'];
            }
            if (!empty($hotspotIds)) {
                $placeholders = implode(',', array_fill(0, count($hotspotIds), '?'));
                $stmt = $conn->prepare("DELETE FROM object_3d_hotspot_i18n WHERE hotspot_id IN ($placeholders)");
                $stmt->execute($hotspotIds);
            }
            $stmt = $conn->prepare('DELETE FROM object_3d_hotspot WHERE model_id = ?');
            $stmt->execute([$modelId]);
            $stmt = $conn->prepare('DELETE FROM object_3d_texture WHERE model_id = ?');
            $stmt->execute([$modelId]);
            $stmt = $conn->prepare('DELETE FROM object_3d_model_i18n WHERE model_id = ?');
            $stmt->execute([$modelId]);
            $stmt = $conn->prepare('DELETE FROM iiif_3d_manifest WHERE model_id = ?');
            $stmt->execute([$modelId]);
            $stmt = $conn->prepare('DELETE FROM object_3d_model WHERE id = ?');
            $stmt->execute([$modelId]);
        }

        $this->getUser()->setFlash('notice', '3D model deleted');
        // Get the slug for redirect
        $slug = $db::table('slug')->where('object_id', $objectId)->value('slug');
        // Use direct slug URL to avoid routing conflicts
        $this->redirect('/' . $slug);
    }

    /**
     * Generate IIIF 3D manifest
     */
    public function executeIiifManifest($request)
    {
        $modelId = (int)$request->getParameter('id');
        $db = $this->db;

        // Get model
        $model = $db::table('object_3d_model as m')
            ->leftJoin('object_3d_model_i18n as i18n', function($join) {
                $join->on('m.id', '=', 'i18n.model_id')
                     ->where('i18n.culture', '=', 'en');
            })
            ->where('m.id', $modelId)
            ->where('m.is_public', 1)
            ->select('m.*', 'i18n.title', 'i18n.description', 'i18n.alt_text')
            ->first();

        if (!$model) {
            $this->getResponse()->setStatusCode(404);
            return sfView::NONE;
        }

        // Get hotspots
        $hotspots = $db::table('object_3d_hotspot as h')
            ->leftJoin('object_3d_hotspot_i18n as i18n', function($join) {
                $join->on('h.id', '=', 'i18n.hotspot_id')
                     ->where('i18n.culture', '=', 'en');
            })
            ->where('h.model_id', $modelId)
            ->where('h.is_visible', 1)
            ->orderBy('h.display_order')
            ->select('h.*', 'i18n.title', 'i18n.description')
            ->get()
            ->toArray();

        // Build IIIF 3D manifest
        $baseUrl = $request->getUriPrefix();
        $modelUrl = \AtomFramework\Services\Model3DService::modelUrl($model, $baseUrl);
        $manifestId = $baseUrl . '/iiif/3d/' . $modelId . '/manifest.json';

        $manifest = [
            '@context' => [
                'http://iiif.io/api/presentation/3/context.json',
                'http://iiif.io/api/extension/3d/context.json'
            ],
            'id' => $manifestId,
            'type' => 'Manifest',
            'label' => ['en' => [$model->title ?: 'Untitled 3D Model']],
            'metadata' => [
                ['label' => ['en' => ['Format']], 'value' => ['en' => [strtoupper($model->format)]]],
                ['label' => ['en' => ['File Size']], 'value' => ['en' => [AhgCentralHelpers::formatBytes($model->file_size)]]],
            ],
            'items' => [
                [
                    'id' => $baseUrl . '/iiif/3d/' . $modelId . '/scene/1',
                    'type' => 'Scene',
                    'items' => [
                        [
                            'id' => $baseUrl . '/iiif/3d/' . $modelId . '/annotation/1',
                            'type' => 'Annotation',
                            'motivation' => 'painting',
                            'body' => [
                                'id' => $modelUrl,
                                'type' => 'Model',
                                'format' => $model->mime_type,
                            ],
                            'target' => $baseUrl . '/iiif/3d/' . $modelId . '/scene/1'
                        ]
                    ]
                ]
            ]
        ];

        // Add description
        if ($model->description) {
            $manifest['summary'] = ['en' => [$model->description]];
        }

        // Add hotspots as annotations
        if (!empty($hotspots)) {
            $annotations = [];
            foreach ($hotspots as $index => $hotspot) {
                $annotations[] = [
                    'id' => $baseUrl . '/iiif/3d/' . $modelId . '/hotspot/' . $hotspot->id,
                    'type' => 'Annotation',
                    'motivation' => 'commenting',
                    'body' => [
                        'type' => 'TextualBody',
                        'value' => $hotspot->title . ($hotspot->description ? ': ' . $hotspot->description : ''),
                        'format' => 'text/plain'
                    ],
                    'target' => [
                        'type' => 'PointSelector',
                        'x' => (float)$hotspot->position_x,
                        'y' => (float)$hotspot->position_y,
                        'z' => (float)$hotspot->position_z
                    ]
                ];
            }
            
            $manifest['annotations'] = [
                [
                    'id' => $baseUrl . '/iiif/3d/' . $modelId . '/annotations/1',
                    'type' => 'AnnotationPage',
                    'items' => $annotations
                ]
            ];
        }

        // Add viewer settings as extension
        $manifest['extensions'] = [
            'viewer' => [
                'autoRotate' => (bool)$model->auto_rotate,
                'rotationSpeed' => (int)$model->rotation_speed,
                'cameraOrbit' => $model->camera_orbit,
                'fieldOfView' => $model->field_of_view,
                'exposure' => (float)$model->exposure,
                'backgroundColor' => $model->background_color,
                'arEnabled' => (bool)$model->ar_enabled
            ]
        ];

        // Set headers
        $this->getResponse()->setContentType('application/json');
        $this->getResponse()->setHttpHeader('Access-Control-Allow-Origin', '*');
        $this->getResponse()->setHttpHeader('Access-Control-Allow-Methods', 'GET');

        // Output JSON
        echo json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        return sfView::NONE;
    }

    /**
     * Add a hotspot
     */
    public function executeAddHotspot($request)
    {
        if (!$request->isMethod('post')) {
            $this->getResponse()->setStatusCode(405);
            return sfView::NONE;
        }

        if (!$this->getUser()->isAuthenticated()) {
            $this->getResponse()->setStatusCode(401);
            return sfView::NONE;
        }

        // #185: hotspots are curation data — require staff, not just any login
        // (was an IDOR: any authed user could add hotspots to any model).
        if (!$this->getUser()->hasCredential(['editor', 'administrator'], false)) {
            $this->getResponse()->setStatusCode(403);
            return sfView::NONE;
        }

        $modelId = (int)$request->getParameter('id');
        $db = $this->db;

        // Get input
        $input = json_decode(file_get_contents('php://input'), true) ?: $request->getParameterHolder()->getAll();

        // Get next display order
        $maxOrder = $db::table('object_3d_hotspot')
            ->where('model_id', $modelId)
            ->max('display_order') ?? -1;

        // Hotspot colors
        $colors = [
            'annotation' => '#1a73e8',
            'info' => '#34a853',
            'link' => '#4285f4',
            'damage' => '#ea4335',
            'detail' => '#fbbc04',
        ];
        $hotspotType = isset($colors[$input['hotspot_type'] ?? '']) ? $input['hotspot_type'] : 'annotation';
        $color = $colors[$hotspotType];

        // Auto-link damage hotspots to condition assessment page if no explicit link.
        // A link must be http(s) or site-relative: javascript: URLs were accepted.
        $linkUrl = trim((string) ($input['link_url'] ?? '')) ?: null;
        if (null !== $linkUrl && !preg_match('#^(https?://|/(?!/))#i', $linkUrl)) {
            $this->getResponse()->setStatusCode(400);
            $this->getResponse()->setContentType('application/json');
            echo json_encode(['success' => false, 'error' => 'Link must start with http://, https:// or /']);

            return sfView::NONE;
        }
        $linkTarget = in_array($input['link_target'] ?? '_blank', ['_blank', '_self'], true) ? ($input['link_target'] ?? '_blank') : '_blank';
        if ($hotspotType === 'damage' && empty($linkUrl)) {
            $model = $db::table('object_3d_model')->where('id', $modelId)->first();
            if ($model) {
                $slug = $db::table('slug')->where('object_id', $model->object_id)->value('slug');
                if ($slug) {
                    $linkUrl = '/index.php/' . $slug . '/condition';
                }
            }
        }

        // Insert hotspot
        $hotspotId = $db::table('object_3d_hotspot')->insertGetId([
            'model_id' => $modelId,
            'hotspot_type' => $hotspotType,
            'position_x' => (float)($input['position_x'] ?? 0),
            'position_y' => (float)($input['position_y'] ?? 0),
            'position_z' => (float)($input['position_z'] ?? 0),
            'normal_x' => (float)($input['normal_x'] ?? 0),
            'normal_y' => (float)($input['normal_y'] ?? 1),
            'normal_z' => (float)($input['normal_z'] ?? 0),
            'color' => $color,
            'link_url' => $linkUrl,
            'link_target' => $linkTarget,
            'display_order' => $maxOrder + 1,
            'is_visible' => 1,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        // Insert translation
        $db::table('object_3d_hotspot_i18n')->insert([
            'hotspot_id' => $hotspotId,
            'culture' => \AtomExtensions\Helpers\CultureHelper::getCulture(),
            'title' => $input['title'] ?? '',
            'description' => $input['description'] ?? '',
        ]);

        // Log action
        $this->logAction($modelId, 'hotspot_add', ['hotspot_id' => $hotspotId]);

        // Clear manifest cache
        if (class_exists('\\Illuminate\\Database\\Capsule\\Manager')) {
            $db::table('iiif_3d_manifest')->where('model_id', $modelId)->delete();
        } else {
            $conn = \Propel::getConnection();
            $stmt = $conn->prepare('DELETE FROM iiif_3d_manifest WHERE model_id = ?');
            $stmt->execute([$modelId]);
        }

        $this->getResponse()->setContentType('application/json');
        echo json_encode(['success' => true, 'id' => $hotspotId, 'color' => $color]);

        return sfView::NONE;
    }

    /**
     * Delete a hotspot
     */
    public function executeDeleteHotspot($request)
    {
        if (!$request->isMethod('post')) {
            $this->getResponse()->setStatusCode(405);
            return sfView::NONE;
        }

        if (!$this->getUser()->isAuthenticated()) {
            $this->getResponse()->setStatusCode(401);
            return sfView::NONE;
        }

        // #185: require staff (was login-only IDOR — any authed user could delete
        // any hotspot by id).
        if (!$this->getUser()->hasCredential(['editor', 'administrator'], false)) {
            $this->getResponse()->setStatusCode(403);
            return sfView::NONE;
        }

        $hotspotId = (int)$request->getParameter('id');
        $db = $this->db;

        // Get hotspot for logging
        $hotspot = $db::table('object_3d_hotspot')->where('id', $hotspotId)->first();
        if (!$hotspot) {
            $this->getResponse()->setStatusCode(404);
            return sfView::NONE;
        }

        // Log action
        $this->logAction($hotspot->model_id, 'hotspot_delete', ['hotspot_id' => $hotspotId]);

        // Delete
        if (class_exists('\\Illuminate\\Database\\Capsule\\Manager')) {
            $db::table('object_3d_hotspot_i18n')->where('hotspot_id', $hotspotId)->delete();
            $db::table('object_3d_hotspot')->where('id', $hotspotId)->delete();

            // Clear manifest cache
            $db::table('iiif_3d_manifest')->where('model_id', $hotspot->model_id)->delete();
        } else {
            $conn = \Propel::getConnection();
            $stmt = $conn->prepare('DELETE FROM object_3d_hotspot_i18n WHERE hotspot_id = ?');
            $stmt->execute([$hotspotId]);
            $stmt = $conn->prepare('DELETE FROM object_3d_hotspot WHERE id = ?');
            $stmt->execute([$hotspotId]);

            // Clear manifest cache
            $stmt = $conn->prepare('DELETE FROM iiif_3d_manifest WHERE model_id = ?');
            $stmt->execute([$hotspot->model_id]);
        }

        $this->getResponse()->setContentType('application/json');
        echo json_encode(['success' => true]);

        return sfView::NONE;
    }

    /**
     * API: Get models for an object
     */
    /** #186: the information_object backing a 3D model is published (anon gate). */
    private function ioPublishedFor3d(int $ioId): bool
    {
        $db = $this->db;

        return $db::table('status')->where('object_id', $ioId)
            ->where('type_id', 158)->where('status_id', 160)->exists();
    }

    /**
     * #186: may the current viewer see this model's data? Staff always; a guest
     * only when the model is_public AND its IO is published — so the by-id JSON
     * read endpoints can't surface hotspots/bookmarks of a draft model.
     */
    private function modelVisibleToViewer(int $modelId): bool
    {
        if ($this->getUser()->isAuthenticated()) {
            return true;
        }
        $db = $this->db;
        $model = $db::table('object_3d_model')->where('id', $modelId)->first();
        if (!$model || (int) ($model->is_public ?? 0) !== 1) {
            return false;
        }

        return $this->ioPublishedFor3d((int) $model->object_id);
    }

    public function executeApiModels($request)
    {
        $objectId = (int)$request->getParameter('object_id');
        $db = $this->db;

        // #186: a guest only sees models of a PUBLISHED information_object.
        if (!$this->getUser()->isAuthenticated() && !$this->ioPublishedFor3d($objectId)) {
            $this->getResponse()->setContentType('application/json');
            $this->getResponse()->setHttpHeader('Access-Control-Allow-Origin', '*');
            echo json_encode(['models' => []]);

            return sfView::NONE;
        }

        $models = $db::table('object_3d_model as m')
            ->leftJoin('object_3d_model_i18n as i18n', function($join) {
                $join->on('m.id', '=', 'i18n.model_id')
                     ->where('i18n.culture', '=', 'en');
            })
            ->where('m.object_id', $objectId)
            ->where('m.is_public', 1)
            ->orderBy('m.is_primary', 'desc')
            ->orderBy('m.display_order')
            ->select('m.*', 'i18n.title', 'i18n.description', 'i18n.alt_text')
            ->get()
            ->toArray();

        $this->getResponse()->setContentType('application/json');
        $this->getResponse()->setHttpHeader('Access-Control-Allow-Origin', '*');
        echo json_encode(['models' => $models]);

        return sfView::NONE;
    }

    /**
     * API: Get hotspots for a model
     */
    public function executeApiHotspots($request)
    {
        $modelId = (int)$request->getParameter('model_id');
        $db = $this->db;

        if (!$this->modelVisibleToViewer($modelId)) {
            $this->getResponse()->setContentType('application/json');
            $this->getResponse()->setHttpHeader('Access-Control-Allow-Origin', '*');
            echo json_encode(['hotspots' => []]);

            return sfView::NONE;
        }

        $hotspots = $db::table('object_3d_hotspot as h')
            ->leftJoin('object_3d_hotspot_i18n as i18n', function($join) {
                $join->on('h.id', '=', 'i18n.hotspot_id')
                     ->where('i18n.culture', '=', 'en');
            })
            ->where('h.model_id', $modelId)
            ->where('h.is_visible', 1)
            ->orderBy('h.display_order')
            ->select('h.*', 'i18n.title', 'i18n.description')
            ->get()
            ->toArray();

        $this->getResponse()->setContentType('application/json');
        $this->getResponse()->setHttpHeader('Access-Control-Allow-Origin', '*');
        echo json_encode(['hotspots' => $hotspots]);

        return sfView::NONE;
    }

    /**
     * Save a camera bookmark (named viewpoint) for a model.
     */
    public function executeAddBookmark($request)
    {
        if (!$request->isMethod('post')) {
            $this->getResponse()->setStatusCode(405);
            return sfView::NONE;
        }
        if (!$this->getUser()->isAuthenticated()) {
            $this->getResponse()->setStatusCode(401);
            $this->getResponse()->setContentType('application/json');
            echo json_encode(['success' => false, 'error' => 'Authentication required']);
            return sfView::NONE;
        }
        // #186: bookmarks are shared per-model curation (no user_id), so require
        // staff — not just any login (was a login-only IDOR on any model).
        if (!$this->getUser()->hasCredential(['editor', 'administrator'], false)) {
            $this->getResponse()->setStatusCode(403);
            $this->getResponse()->setContentType('application/json');
            echo json_encode(['success' => false, 'error' => 'Forbidden']);
            return sfView::NONE;
        }

        $modelId = (int) $request->getParameter('id');
        $db = $this->db;
        $input = json_decode(file_get_contents('php://input'), true) ?: $request->getParameterHolder()->getAll();

        $orbit = trim((string) ($input['camera_orbit'] ?? ''));
        if ('' === $orbit) {
            $this->getResponse()->setStatusCode(400);
            $this->getResponse()->setContentType('application/json');
            echo json_encode(['success' => false, 'error' => 'camera_orbit required']);
            return sfView::NONE;
        }

        $maxOrder = $db::table('object_3d_camera_bookmark')->where('model_id', $modelId)->max('display_order') ?? -1;

        $id = $db::table('object_3d_camera_bookmark')->insertGetId([
            'model_id' => $modelId,
            'name' => mb_substr(trim((string) ($input['name'] ?? 'View')), 0, 120) ?: 'View',
            'camera_orbit' => mb_substr($orbit, 0, 64),
            'field_of_view' => !empty($input['field_of_view']) ? mb_substr((string) $input['field_of_view'], 0, 32) : null,
            'display_order' => $maxOrder + 1,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        $this->logAction($modelId, 'bookmark_add', ['bookmark_id' => $id]);

        $this->getResponse()->setContentType('application/json');
        echo json_encode(['success' => true, 'id' => $id]);

        return sfView::NONE;
    }

    /**
     * Delete a camera bookmark.
     */
    public function executeDeleteBookmark($request)
    {
        if (!$request->isMethod('post')) {
            $this->getResponse()->setStatusCode(405);
            return sfView::NONE;
        }
        if (!$this->getUser()->isAuthenticated()) {
            $this->getResponse()->setStatusCode(401);
            return sfView::NONE;
        }
        // #186: shared per-model curation — require staff (was login-only IDOR).
        if (!$this->getUser()->hasCredential(['editor', 'administrator'], false)) {
            $this->getResponse()->setStatusCode(403);
            return sfView::NONE;
        }

        $bookmarkId = (int) $request->getParameter('id');
        $db = $this->db;

        $bookmark = $db::table('object_3d_camera_bookmark')->where('id', $bookmarkId)->first();
        if (!$bookmark) {
            $this->getResponse()->setStatusCode(404);
            return sfView::NONE;
        }

        $this->logAction($bookmark->model_id, 'bookmark_delete', ['bookmark_id' => $bookmarkId]);
        $db::table('object_3d_camera_bookmark')->where('id', $bookmarkId)->delete();

        $this->getResponse()->setContentType('application/json');
        echo json_encode(['success' => true]);

        return sfView::NONE;
    }

    /**
     * API: Get camera bookmarks for a model (public, for the viewer).
     */
    public function executeApiBookmarks($request)
    {
        $modelId = (int) $request->getParameter('model_id');
        $db = $this->db;

        if (!$this->modelVisibleToViewer($modelId)) {
            $this->getResponse()->setContentType('application/json');
            $this->getResponse()->setHttpHeader('Access-Control-Allow-Origin', '*');
            echo json_encode(['bookmarks' => []]);

            return sfView::NONE;
        }

        $bookmarks = $db::table('object_3d_camera_bookmark')
            ->where('model_id', $modelId)
            ->orderBy('display_order')
            ->get(['id', 'name', 'camera_orbit', 'field_of_view'])
            ->toArray();

        $this->getResponse()->setContentType('application/json');
        $this->getResponse()->setHttpHeader('Access-Control-Allow-Origin', '*');
        echo json_encode(['bookmarks' => $bookmarks]);

        return sfView::NONE;
    }

    /**
     * Get a setting from viewer_3d_settings
     */
    private function getSetting(string $key, $default = null)
    {
        $db = $this->db;
        
        $setting = $db::table('viewer_3d_settings')
            ->where('setting_key', $key)
            ->first();

        return $setting ? $setting->setting_value : $default;
    }

    /**
     * Log an action
     */
    private function logAction(int $modelId, string $action, array $details = [])
    {
        $db = $this->db;
        
        // Get object_id
        $model = $db::table('object_3d_model')->where('id', $modelId)->first();
        $objectId = $model ? $model->object_id : null;

        $db::table('object_3d_audit_log')->insert([
            'model_id' => $modelId,
            'object_id' => $objectId,
            'user_id' => $this->getUser()->getUserId(),
            'user_name' => $this->getUser()->getUsername(),
            'action' => $action,
            'details' => !empty($details) ? json_encode($details) : null,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Capture model values for audit trail
     */
    private function captureModelValues(int $modelId): array
    {
        try {
            $db = $this->db;
            $model = $db::table('object_3d_model as m')
                ->leftJoin('object_3d_model_i18n as i18n', function($join) {
                    $join->on('m.id', '=', 'i18n.model_id')->where('i18n.culture', '=', 'en');
                })
                ->where('m.id', $modelId)
                ->select('m.*', 'i18n.title', 'i18n.description', 'i18n.alt_text')
                ->first();
            
            if (!$model) return [];
            
            return [
                'title' => $model->title ?? null,
                'description' => $model->description ?? null,
                'auto_rotate' => $model->auto_rotate ?? 0,
                'rotation_speed' => $model->rotation_speed ?? 30,
                'camera_orbit' => $model->camera_orbit ?? null,
                'is_public' => $model->is_public ?? 0,
                'ar_enabled' => $model->ar_enabled ?? 0,
            ];
        } catch (\Exception $e) {
            error_log("3D AUDIT CAPTURE ERROR: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Log to central audit trail via AhgAuditService
     */
    private function logToAuditService(string $action, int $modelId, array $oldValues, array $newValues): void
    {
        try {
            // Load AhgAuditService if available
            $auditServicePath = $this->config('sf_root_dir') . '/plugins/ahgAuditTrailPlugin/lib/Services/AhgAuditService.php';
            if (file_exists($auditServicePath)) {
                require_once $auditServicePath;
            }

            if (!class_exists('AhgAuditTrail\\Services\\AhgAuditService')) {
                return;
            }

            $db = $this->db;
            $model = $db::table('object_3d_model')->where('id', $modelId)->first();

            $changedFields = [];
            foreach ($newValues as $key => $newVal) {
                $oldVal = $oldValues[$key] ?? null;
                if ($newVal !== $oldVal) {
                    $changedFields[] = $key;
                }
            }

            \AhgAuditTrail\Services\AhgAuditService::logAction(
                $action,
                'Object3D',
                $model->object_id ?? $modelId,
                [
                    'title' => $newValues['title'] ?? null,
                    'module' => 'ahg3DModelPlugin',
                    'action_name' => 'edit',
                    'old_values' => $oldValues,
                    'new_values' => $newValues,
                    'changed_fields' => $changedFields,
                ]
            );
        } catch (\Exception $e) {
            error_log("3D AUDIT ERROR: " . $e->getMessage());
        }
    }

    /**
     * Serve a 3D model file with its own access control.
     *
     * 3D models are always masters, so the raw /uploads/r/* URL is gated behind
     * readMaster (#258) and 404s for anonymous users - the viewer then hangs on
     * "Loading 3D model...". This route decides access from the DESCRIPTION instead,
     * so a published record's model loads while a restricted record's does not.
     */
    public function executeFile($request)
    {
        $id = (int) $request->getParameter('id');

        require_once sfConfig::get('sf_plugins_dir') . '/ahg3DModelPlugin/lib/Model3DFileServer.php';
        $file = \Model3DFileServer::resolve($id, $this->getUser());

        return $this->sendModelFile($file);
    }

    /** /3d/model/:id - a model stored by the upload form, which has no digital object. */
    public function executeModelFile($request)
    {
        require_once sfConfig::get('sf_plugins_dir') . '/ahg3DModelPlugin/lib/Model3DFileServer.php';

        return $this->sendModelFile(\Model3DFileServer::resolveModel((int) $request->getParameter('id'), $this->getUser()));
    }

    private function sendModelFile(?array $file)
    {
        if (null === $file) {
            // One response for "not a 3D model", "no such object" and "not allowed",
            // so this cannot be used to probe what exists.
            $this->forward404();
        }

        $response = $this->getResponse();
        $response->setContentType($file['mime']);
        $response->setHttpHeader('Content-Disposition', 'inline; filename="' . rawurlencode($file['name']) . '"');
        $response->setHttpHeader('Cache-Control', 'private, max-age=3600');

        // Hand large models to nginx when the internal location from #258 exists;
        // a 23 MB readfile() through PHP ties up a worker for the whole download.
        if (sfConfig::get('app_iiif_internal_redirect', true) && isset($_SERVER['SERVER_SOFTWARE']) && false !== stripos($_SERVER['SERVER_SOFTWARE'], 'nginx')) {
            $webDir = rtrim((string) sfConfig::get('sf_web_dir'), '/');
            if (str_starts_with($file['path'], $webDir . '/')) {
                $response->setHttpHeader('X-Accel-Redirect', '/private/' . ltrim(substr($file['path'], strlen($webDir) + 1), '/'));
                $response->sendHttpHeaders();

                return sfView::NONE;
            }
        }

        $response->setHttpHeader('Content-Length', (string) filesize($file['path']));
        $response->sendHttpHeaders();
        readfile($file['path']);

        return sfView::NONE;
    }

}
