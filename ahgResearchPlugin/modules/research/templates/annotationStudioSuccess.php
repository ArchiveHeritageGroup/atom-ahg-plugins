<?php decorate_with('layout_2col') ?>
<?php slot('sidebar') ?>
<?php include_partial('research/researchSidebar', ['active' => $sidebarActive, 'unreadNotifications' => $unreadNotifications ?? 0]) ?>
<?php end_slot() ?>
<?php $nonce = sfConfig::get('csp_nonce', ''); $nonceAttr = $nonce ? preg_replace('/^nonce=/', 'nonce="', $nonce).'"' : ''; ?>
<meta name="csp-nonce" content="<?php echo htmlspecialchars(preg_replace('/^nonce=/', '', $nonce)); ?>">

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?php echo url_for(['module' => 'research', 'action' => 'dashboard']); ?>">Research</a></li>
        <?php if (!empty($objectSlug)): ?>
            <li class="breadcrumb-item"><a href="/<?php echo htmlspecialchars($objectSlug); ?>"><?php echo htmlspecialchars($objectTitle); ?></a></li>
        <?php endif; ?>
        <li class="breadcrumb-item active">Annotation Studio</li>
    </ol>
</nav>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0">Annotation Studio: <?php echo htmlspecialchars($objectTitle); ?></h1>
    <div class="d-flex gap-2">
        <a href="<?php echo url_for(['module' => 'research', 'action' => 'exportAnnotationsIIIF', 'object_id' => $objectId]); ?>" class="btn btn-sm btn-outline-secondary"><i class="fas fa-download me-1"></i>Export IIIF</a>
        <button class="btn btn-sm btn-outline-info" data-bs-toggle="modal" data-bs-target="#importIiifModal"><i class="fas fa-file-import me-1"></i>Import IIIF</button>
        <?php if (!empty($objectSlug)): ?>
            <a href="/<?php echo htmlspecialchars($objectSlug); ?>" class="btn btn-sm btn-outline-primary" target="_blank"><i class="fas fa-external-link-alt me-1"></i>View Record</a>
        <?php endif; ?>
    </div>
</div>

<?php
    $has3D = !empty($has3DModel) && !empty($model3D);
    $hasImage = !empty($imageUrl);
    $defaultMode = ($has3D && !$hasImage) ? '3d' : 'image';
?>

<?php if ($has3D && $hasImage): ?>
<div class="btn-group btn-group-sm mb-2" id="annotation-mode-toggle">
    <button class="btn btn-outline-primary active" data-mode="image">
        <i class="fas fa-image me-1"></i>2D Image
    </button>
    <button class="btn btn-outline-primary" data-mode="3d">
        <i class="fas fa-cube me-1"></i>3D Model
    </button>
</div>
<?php endif; ?>

<?php if ($hasImage): ?>
<!-- Image Annotation Canvas -->
<div class="row" id="annotation-image-panel">
    <div class="col-lg-9">
        <div class="card">
            <!-- Drawing Toolbar -->
            <div class="card-header p-2">
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <div class="btn-group" role="group">
                        <button type="button" class="tool-btn btn btn-sm btn-primary active" data-tool="select" title="Select (V)"><i class="fas fa-mouse-pointer"></i></button>
                        <button type="button" class="tool-btn btn btn-sm btn-secondary" data-tool="rect" title="Rectangle (R)"><i class="far fa-square"></i></button>
                        <button type="button" class="tool-btn btn btn-sm btn-secondary" data-tool="circle" title="Circle (C)"><i class="far fa-circle"></i></button>
                        <button type="button" class="tool-btn btn btn-sm btn-secondary" data-tool="arrow" title="Arrow (A)"><i class="fas fa-long-arrow-alt-right"></i></button>
                        <button type="button" class="tool-btn btn btn-sm btn-secondary" data-tool="freehand" title="Freehand (F)"><i class="fas fa-pencil-alt"></i></button>
                        <button type="button" class="tool-btn btn btn-sm btn-secondary" data-tool="text" title="Text (T)"><i class="fas fa-font"></i></button>
                        <button type="button" class="tool-btn btn btn-sm btn-secondary" data-tool="marker" title="Marker (M)"><i class="fas fa-map-marker-alt"></i></button>
                    </div>
                    <div class="d-flex align-items-center gap-1 ms-2">
                        <label class="form-label mb-0 small">Color:</label>
                        <input type="color" id="annColor" value="#FF0000" class="border rounded" data-ahg-style="width:32px;height:26px;padding:1px;cursor:pointer;">
                    </div>
                    <div class="btn-group ms-2" role="group">
                        <button type="button" class="btn btn-sm btn-outline-info" id="toggleAnnotations" title="Show/Hide Annotations"><i class="fas fa-eye"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-danger" id="deleteSelected" title="Delete Selected"><i class="fas fa-trash"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-warning" id="undoLast" title="Undo Last"><i class="fas fa-undo"></i></button>
                    </div>
                    <div class="btn-group ms-2" role="group">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="zoomIn" title="Zoom In"><i class="fas fa-search-plus"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="zoomOut" title="Zoom Out"><i class="fas fa-search-minus"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="zoomFit" title="Fit to View"><i class="fas fa-expand"></i></button>
                    </div>
                    <?php if (sfProjectConfiguration::getActive()->isPluginEnabled('ahgAiConditionPlugin')): ?>
                    <button type="button" class="btn btn-sm btn-success ms-2" id="aiConditionScan" title="AI Condition Scan">
                        <i class="fas fa-robot me-1"></i>AI Scan
                    </button>
                    <button type="button" class="btn btn-sm btn-warning ms-1" id="contributeTrainingBtn" title="Contribute annotations as training data for the AI model">
                        <i class="fas fa-graduation-cap me-1"></i>Train
                    </button>
                    <?php endif ?>
                    <span class="ms-auto small text-muted" id="statusText">Loading...</span>
                </div>
            </div>
            <!-- Canvas Area -->
            <div class="card-body p-0" id="canvasWrapper" data-ahg-style="background:#1a1a2e;overflow:auto;min-height:500px;display:flex;justify-content:center;align-items:center;padding:20px !important;">
                <canvas id="annotationCanvas"></canvas>
            </div>
            <div class="card-footer py-1 d-flex justify-content-between small text-muted">
                <span id="canvasInfo">-</span>
                <span id="annotationCount">0 annotations</span>
            </div>
        </div>
    </div>

    <!-- Right panel: Annotations list + Create form -->
    <div class="col-lg-3">
        <!-- Save drawn annotations -->
        <div class="card mb-3">
            <div class="card-header py-2"><h6 class="mb-0"><i class="fas fa-save me-1"></i>Save Drawn Annotation</h6></div>
            <div class="card-body py-2">
                <p class="small text-muted mb-2">Draw a shape on the image, then save it as a W3C annotation.</p>
                <div class="mb-2">
                    <label class="form-label form-label-sm mb-1">Motivation</label>
                    <select id="newMotivation" class="form-select form-select-sm">
                        <option value="commenting">Commenting</option>
                        <option value="describing">Describing</option>
                        <option value="classifying">Classifying</option>
                        <option value="tagging">Tagging</option>
                        <option value="highlighting">Highlighting</option>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label form-label-sm mb-1">Note</label>
                    <textarea id="newBody" class="form-control form-control-sm" rows="2" placeholder="Annotation text..."></textarea>
                </div>
                <div class="mb-2">
                    <label class="form-label form-label-sm mb-1">Visibility</label>
                    <select id="newVisibility" class="form-select form-select-sm">
                        <option value="private">Private</option>
                        <option value="shared">Shared</option>
                        <option value="public">Public</option>
                    </select>
                </div>
                <button id="saveAnnotationBtn" class="btn btn-primary btn-sm w-100"><i class="fas fa-plus me-1"></i>Save Selected Region</button>
            </div>
        </div>

        <!-- Existing annotations -->
        <div class="card">
            <div class="card-header py-2 d-flex justify-content-between align-items-center">
                <h6 class="mb-0"><i class="fas fa-list me-1"></i>Annotations (<?php echo count($annotations); ?>)</h6>
            </div>
            <div class="card-body py-0 px-0" data-ahg-style="max-height:400px;overflow-y:auto;">
                <?php if (empty($annotations)): ?>
                    <p class="text-muted small text-center py-3 mb-0">No annotations yet. Draw on the image and save.</p>
                <?php else: ?>
                    <?php foreach ($annotations as $ann): ?>
                    <?php
                        // Unescape from sfOutputEscaperObjectDecorator (Symfony HTML-encodes string properties)
                        $rawBody = sfOutputEscaper::unescape($ann->body_json ?? null);
                        if (is_string($rawBody)) {
                            $body = json_decode($rawBody, true) ?: [];
                        } elseif (is_object($rawBody)) {
                            $body = json_decode(json_encode($rawBody), true) ?: [];
                        } elseif (is_array($rawBody)) {
                            $body = $rawBody;
                        } else {
                            $body = [];
                        }
                        $bodyText = $body['value'] ?? $body['text'] ?? '';
                        $targets = [];
                        try {
                            $targets = \Illuminate\Database\Capsule\Manager::table('research_annotation_target')
                                ->where('annotation_id', $ann->id)->orderBy('id')->get()->toArray();
                        } catch (\Exception $e) {
                            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);}
                        $hasFragment = false;
                        $selectorData = [];
                        foreach ($targets as $t) {
                            if (($t->selector_type ?? '') === 'FragmentSelector') {
                                $hasFragment = true;
                                $selectorData = is_string($t->selector_json ?? null) ? json_decode($t->selector_json, true) : [];
                                break;
                            }
                        }
                    ?>
                    <div class="border-bottom p-2 annotation-list-item <?php echo $hasFragment ? 'has-region' : ''; ?>"
                         data-annotation-id="<?php echo (int) $ann->id; ?>"
                         data-selector="<?php echo htmlspecialchars(json_encode($selectorData)); ?>"
                         data-ahg-style="cursor:pointer;font-size:0.85em;">
                        <div class="d-flex justify-content-between align-items-start">
                            <span class="badge bg-info" data-ahg-style="font-size:0.7em;"><?php echo htmlspecialchars($ann->motivation ?? 'commenting'); ?></span>
                            <div class="d-flex gap-1">
                                <button class="btn btn-link btn-sm p-0 text-warning edit-ann-btn" data-id="<?php echo (int) $ann->id; ?>" data-body="<?php echo htmlspecialchars($bodyText); ?>" data-motivation="<?php echo htmlspecialchars($ann->motivation ?? 'commenting'); ?>" title="Edit"><i class="fas fa-edit" data-ahg-style="font-size:0.75em;"></i></button>
                                <button class="btn btn-link btn-sm p-0 text-danger delete-ann-btn" data-id="<?php echo (int) $ann->id; ?>" title="Delete"><i class="fas fa-trash" data-ahg-style="font-size:0.75em;"></i></button>
                            </div>
                        </div>
                        <div class="mt-1 text-truncate"><?php echo htmlspecialchars($bodyText ?: '(no text)'); ?></div>
                        <?php if ($hasFragment): ?>
                            <small class="text-success"><i class="fas fa-vector-square me-1"></i>Has region</small>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        <?php if (sfProjectConfiguration::getActive()->isPluginEnabled('ahgAiConditionPlugin')): ?>
        <!-- AI Condition Results -->
        <div class="card mt-3" id="aiResultsCard" class="d-none">
            <div class="card-header py-2 bg-success text-white"><h6 class="mb-0"><i class="fas fa-robot me-1"></i>AI Condition Results</h6></div>
            <div class="card-body py-2" id="aiResultsBody">
                <!-- Populated by JS after AI scan -->
            </div>
        </div>
        <?php endif ?>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($has3D): ?>
<!-- 3D Model Annotation Panel -->
<div id="annotation-3d-panel" class="row" data-ahg-style="<?php echo $hasImage ? 'display:none;' : ''; ?>">
    <div class="col-lg-9">
        <div class="card">
            <div class="card-header p-2">
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <div class="btn-group btn-group-sm" role="group">
                        <button type="button" class="btn btn-sm btn-primary active" id="btn3dSelect" title="Orbit mode - rotate the model">
                            <i class="fas fa-sync-alt me-1"></i>Orbit
                        </button>
                        <button type="button" class="btn btn-sm btn-secondary" id="btn3dPlace" title="Freeze model and click to place annotation">
                            <i class="fas fa-map-marker-alt me-1"></i>Freeze &amp; Place
                        </button>
                    </div>
                    <div class="d-flex align-items-center gap-1 ms-2">
                        <label class="form-label mb-0 small">Color:</label>
                        <input type="color" id="ann3dColor" value="#1a73e8" class="border rounded" data-ahg-style="width:32px;height:26px;padding:1px;cursor:pointer;">
                    </div>
                    <small class="text-muted ms-2" id="status3dText">Click <i class="fas fa-map-marker-alt"></i> then click on the model surface to place an annotation</small>
                    <span class="ms-auto small text-muted" id="annotation3dCount">0 3D annotations</span>
                </div>
            </div>
            <div class="card-body p-0" data-ahg-style="position:relative;">
                <model-viewer
                    id="annotation-model-viewer"
                    src="<?php echo htmlspecialchars('/' . ltrim($model3D->file_path, '/') . $model3D->filename); ?>"
                    camera-controls touch-action="pan-y"
                    <?php echo $model3D->auto_rotate ? 'auto-rotate' : ''; ?>
                    shadow-intensity="<?php echo htmlspecialchars($model3D->shadow_intensity ?? '1'); ?>"
                    data-ahg-style="width:100%;height:600px;background:<?php echo htmlspecialchars($model3D->background_color ?? '#1a1a2e'); ?>;border-radius:0 0 8px 8px;">
                </model-viewer>
            </div>
            <div class="card-footer py-1 d-flex justify-content-between small text-muted">
                <span><?php echo htmlspecialchars($model3D->original_filename ?? $model3D->filename); ?> (<?php echo strtoupper($model3D->format ?? 'glb'); ?>)</span>
                <span id="hit3dInfo">-</span>
            </div>
        </div>
    </div>
    <div class="col-lg-3">
        <!-- Save 3D annotation form -->
        <div class="card mb-3">
            <div class="card-header py-2"><h6 class="mb-0"><i class="fas fa-cube me-1"></i>Save 3D Annotation</h6></div>
            <div class="card-body py-2">
                <p class="small text-muted mb-2">Click a point on the 3D model, then save as a W3C annotation.</p>
                <div class="mb-2">
                    <label class="form-label form-label-sm mb-1">Motivation</label>
                    <select id="new3dMotivation" class="form-select form-select-sm">
                        <option value="commenting">Commenting</option>
                        <option value="describing">Describing</option>
                        <option value="classifying">Classifying</option>
                        <option value="tagging">Tagging</option>
                        <option value="highlighting">Highlighting</option>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label form-label-sm mb-1">Note</label>
                    <textarea id="new3dBody" class="form-control form-control-sm" rows="2" placeholder="Annotation text..."></textarea>
                </div>
                <div class="mb-2">
                    <label class="form-label form-label-sm mb-1">Visibility</label>
                    <select id="new3dVisibility" class="form-select form-select-sm">
                        <option value="private">Private</option>
                        <option value="shared">Shared</option>
                        <option value="public">Public</option>
                    </select>
                </div>
                <button id="save3dAnnotationBtn" class="btn btn-primary btn-sm w-100" disabled><i class="fas fa-plus me-1"></i>Save 3D Point</button>
            </div>
        </div>
        <!-- Existing 3D annotations list -->
        <div class="card">
            <div class="card-header py-2">
                <h6 class="mb-0"><i class="fas fa-list me-1"></i>3D Annotations</h6>
            </div>
            <div class="card-body py-0 px-0" data-ahg-style="max-height:400px;overflow-y:auto;" id="annotations3dList">
                <?php
                    $has3dAnnotations = false;
                    if (!empty($annotations)):
                        foreach ($annotations as $ann):
                            $targets3d = [];
                            try {
                                $targets3d = \Illuminate\Database\Capsule\Manager::table('research_annotation_target')
                                    ->where('annotation_id', $ann->id)->orderBy('id')->get()->toArray();
                            } catch (\Exception $e) {
                                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);}
                            $is3d = false;
                            $sel3dData = [];
                            foreach ($targets3d as $t3d) {
                                if (($t3d->selector_type ?? '') === 'PointSelector3D') {
                                    $is3d = true;
                                    $sel3dData = is_string($t3d->selector_json ?? null) ? json_decode($t3d->selector_json, true) : [];
                                    break;
                                }
                            }
                            if (!$is3d) continue;
                            $has3dAnnotations = true;
                            $rawBody3d = sfOutputEscaper::unescape($ann->body_json ?? null);
                            if (is_string($rawBody3d)) {
                                $body3d = json_decode($rawBody3d, true) ?: [];
                            } elseif (is_object($rawBody3d)) {
                                $body3d = json_decode(json_encode($rawBody3d), true) ?: [];
                            } else {
                                $body3d = is_array($rawBody3d) ? $rawBody3d : [];
                            }
                            $bodyText3d = $body3d['value'] ?? $body3d['text'] ?? '';
                ?>
                <div class="border-bottom p-2 annotation-3d-list-item"
                     data-annotation-id="<?php echo (int) $ann->id; ?>"
                     data-selector="<?php echo htmlspecialchars(json_encode(array_merge(['type' => 'PointSelector3D'], $sel3dData))); ?>"
                     data-ahg-style="cursor:pointer;font-size:0.85em;">
                    <div class="d-flex justify-content-between align-items-start">
                        <span>
                            <span class="badge bg-info" data-ahg-style="font-size:0.7em;"><?php echo htmlspecialchars($ann->motivation ?? 'commenting'); ?></span>
                            <i class="fas fa-cube text-primary ms-1" data-ahg-style="font-size:0.7em;" title="3D annotation"></i>
                        </span>
                        <div class="d-flex gap-1">
                            <button class="btn btn-link btn-sm p-0 text-warning edit-ann-btn" data-id="<?php echo (int) $ann->id; ?>" data-body="<?php echo htmlspecialchars($bodyText3d); ?>" data-motivation="<?php echo htmlspecialchars($ann->motivation ?? 'commenting'); ?>" title="Edit"><i class="fas fa-edit" data-ahg-style="font-size:0.75em;"></i></button>
                            <button class="btn btn-link btn-sm p-0 text-danger delete-ann-btn" data-id="<?php echo (int) $ann->id; ?>" title="Delete"><i class="fas fa-trash" data-ahg-style="font-size:0.75em;"></i></button>
                        </div>
                    </div>
                    <div class="mt-1 text-truncate ann-title"><?php echo htmlspecialchars($bodyText3d ?: '(no text)'); ?></div>
                    <small class="text-primary"><i class="fas fa-cube me-1"></i>3D point</small>
                </div>
                <?php
                        endforeach;
                    endif;
                    if (!$has3dAnnotations):
                ?>
                <p class="text-muted small text-center py-3 mb-0">No 3D annotations yet.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (!$hasImage && !$has3D): ?>
<!-- No image available - text-only mode -->
<div class="alert alert-warning">
    <i class="fas fa-exclamation-triangle me-2"></i>No digital object image found for this record. You can still create text annotations below.
</div>
<div class="row">
    <div class="col-lg-8">
        <div class="card mb-4">
            <div class="card-header"><h5 class="mb-0">Annotations (<?php echo count($annotations); ?>)</h5></div>
            <div class="card-body">
                <?php if (empty($annotations)): ?>
                    <p class="text-muted">No annotations yet.</p>
                <?php else: ?>
                    <?php foreach ($annotations as $ann): ?>
                    <?php
                        $rawBody2 = sfOutputEscaper::unescape($ann->body_json ?? null);
                        $body = is_string($rawBody2) ? json_decode($rawBody2, true) ?: [] : (is_object($rawBody2) ? json_decode(json_encode($rawBody2), true) ?: [] : ($rawBody2 ?? []));
                    ?>
                    <div class="border rounded p-2 mb-2">
                        <span class="badge bg-info"><?php echo htmlspecialchars($ann->motivation ?? 'commenting'); ?></span>
                        <span class="ms-2"><?php echo htmlspecialchars($body['value'] ?? $body['text'] ?? ''); ?></span>
                        <button class="btn btn-sm btn-link text-danger float-end delete-ann-btn" data-id="<?php echo (int) $ann->id; ?>"><i class="fas fa-trash"></i></button>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Create Annotation</h5></div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label">Motivation</label>
                    <select id="newMotivation" class="form-select form-select-sm">
                        <option value="commenting">Commenting</option>
                        <option value="describing">Describing</option>
                        <option value="classifying">Classifying</option>
                        <option value="tagging">Tagging</option>
                        <option value="highlighting">Highlighting</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Body Text</label>
                    <textarea id="newBody" class="form-control" rows="3" placeholder="Enter annotation..."></textarea>
                </div>
                <button id="createTextAnnotationBtn" class="btn btn-primary w-100"><i class="fas fa-plus me-1"></i>Create</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Edit Annotation Modal -->
<div class="modal fade" id="editAnnotationModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Edit Annotation</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <input type="hidden" id="editAnnotationId">
                <div class="mb-3">
                    <label class="form-label">Motivation</label>
                    <select id="editMotivation" class="form-select form-select-sm">
                        <option value="commenting">Commenting</option>
                        <option value="describing">Describing</option>
                        <option value="classifying">Classifying</option>
                        <option value="tagging">Tagging</option>
                        <option value="highlighting">Highlighting</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Body Text</label>
                    <textarea id="editAnnotationBody" class="form-control" rows="4"></textarea>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="button" id="saveEditAnnotation" class="btn btn-primary">Save</button></div>
        </div>
    </div>
</div>

<!-- IIIF Import Modal -->
<div class="modal fade" id="importIiifModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Import IIIF Annotations</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <p class="text-muted">Upload a W3C Web Annotation JSON-LD file.</p>
                <div class="mb-3">
                    <label class="form-label">JSON-LD File</label>
                    <input type="file" id="iiifFile" class="form-control" accept=".json,.jsonld">
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="button" id="importIiifBtn" class="btn btn-primary">Import</button></div>
        </div>
    </div>
</div>

<!-- Fabric.js -->
<script src="/plugins/ahgCorePlugin/web/js/vendor/fabric.min.js" <?php echo $nonceAttr; ?>></script>
<?php if ($has3D): ?>
<script type="module" src="/plugins/ahgCorePlugin/web/js/vendor/model-viewer.min.js" <?php echo $nonceAttr; ?>></script>
<?php endif; ?>

<script <?php echo $nonceAttr; ?>>
document.addEventListener('DOMContentLoaded', function() {
    var objectId = <?php echo (int) $objectId; ?>;
    var imageUrl = <?php echo json_encode($imageUrl ?? ''); ?>;
    var has3DModel = <?php echo json_encode($has3D); ?>;
    var modelId = <?php echo json_encode($has3D ? (int) $model3D->id : null); ?>;
    var currentMode = <?php echo json_encode($defaultMode); ?>;

    // Text-only mode (no image)
    var textOnlyBtn = document.getElementById('createTextAnnotationBtn');
    if (textOnlyBtn) {
        textOnlyBtn.addEventListener('click', function() {
            var bodyText = document.getElementById('newBody').value.trim();
            if (!bodyText) { alert('Please enter annotation text.'); return; }
            fetch('/research/annotation-v2/create', {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    motivation: document.getElementById('newMotivation').value,
                    body: { type: 'TextualBody', value: bodyText, format: 'text/plain' },
                    visibility: 'private',
                    targets: [{ source_type: 'information_object', source_id: objectId }]
                })
            }).then(function(r) { return r.json(); }).then(function(d) {
                if (d.success) location.reload();
                else alert(d.error || 'Error');
            }).catch(function(err) { alert('Network error: ' + err.message); });
        });
    }

    // If no image, skip canvas setup but continue for 3D init
    var skipCanvas = !imageUrl;

    // ========================
    // FABRIC.JS CANVAS SETUP
    // ========================
    var canvas = null;
    if (!skipCanvas) {
    var canvasEl = document.getElementById('annotationCanvas');
    var wrapper = document.getElementById('canvasWrapper');
    canvas = new fabric.Canvas(canvasEl, { selection: true, preserveObjectStacking: true });
    var currentTool = 'select';
    var currentColor = '#FF0000';
    var isDrawing = false;
    var startPoint = null;
    var tempShape = null;
    var lastDrawnShape = null;
    var annotationsVisible = true;
    var imageLoaded = false;
    var originalSize = { width: 0, height: 0 };
    var scale = 1;
    var MIN_CANVAS_WIDTH = 600;
    var MIN_CANVAS_HEIGHT = 300;

    function setStatus(text) {
        var el = document.getElementById('statusText');
        if (el) el.textContent = text;
    }

    function updateCount() {
        var objs = canvas.getObjects().filter(function(o) { return o.annotationData; });
        var el = document.getElementById('annotationCount');
        if (el) el.textContent = objs.length + ' drawn';
    }

    // Load image - upscale small images so drawing is practical
    function loadImage() {
        setStatus('Loading image...');
        var maxWidth = wrapper.clientWidth - 40;
        var maxHeight = Math.max(wrapper.clientHeight - 40, 400);
        if (maxWidth < 400) maxWidth = 600;

        fabric.Image.fromURL(imageUrl + (imageUrl.indexOf('?') >= 0 ? '&' : '?') + '_t=' + Date.now(), function(fabricImg) {
            if (!fabricImg || !fabricImg.width) {
                setStatus('Failed to load image');
                return;
            }
            originalSize = { width: fabricImg.width, height: fabricImg.height };

            // Compute scale: fit to container, but UPSCALE small images
            var scaleX = maxWidth / fabricImg.width;
            var scaleY = maxHeight / fabricImg.height;
            scale = Math.min(scaleX, scaleY);

            // Ensure minimum canvas dimensions for usability
            var canvasW = Math.round(fabricImg.width * scale);
            var canvasH = Math.round(fabricImg.height * scale);
            if (canvasW < MIN_CANVAS_WIDTH && fabricImg.width < MIN_CANVAS_WIDTH) {
                scale = MIN_CANVAS_WIDTH / fabricImg.width;
                canvasW = MIN_CANVAS_WIDTH;
                canvasH = Math.round(fabricImg.height * scale);
            }
            if (canvasH < MIN_CANVAS_HEIGHT && fabricImg.height < MIN_CANVAS_HEIGHT) {
                var newScale = MIN_CANVAS_HEIGHT / fabricImg.height;
                if (newScale > scale) {
                    scale = newScale;
                    canvasW = Math.round(fabricImg.width * scale);
                    canvasH = MIN_CANVAS_HEIGHT;
                }
            }
            if (scale < 0.1) scale = 0.1;

            canvas.setWidth(canvasW);
            canvas.setHeight(canvasH);

            fabricImg.set({ scaleX: scale, scaleY: scale, left: 0, top: 0, originX: 'left', originY: 'top' });
            canvas.setBackgroundImage(fabricImg, function() {
                canvas.renderAll();
                imageLoaded = true;
                document.getElementById('canvasInfo').textContent = originalSize.width + 'x' + originalSize.height + ' at ' + Math.round(scale * 100) + '%';
                setStatus('Ready - select a tool to annotate');
                loadExistingRegions();
            });
        }, { crossOrigin: 'anonymous' });
    }

    // Load existing annotations with FragmentSelector regions onto canvas
    function loadExistingRegions() {
        var items = document.querySelectorAll('.annotation-list-item.has-region');
        items.forEach(function(item) {
            var annId = item.dataset.annotationId;
            var selectorStr = item.dataset.selector || '{}';
            var sel;
            try { sel = JSON.parse(selectorStr); } catch(e) { return; }
            var xywh = sel.value || '';
            // -?\d+ rather than \d+: a shape drawn from right to left, or one
            // whose bounding box starts above or left of the origin, stores a
            // negative coordinate. The stricter pattern refused to match it and
            // returned early, so that annotation simply never appeared - listed
            // in the sidebar, absent from the image, with nothing logged.
            var match = xywh.match(/xywh=pixel:(-?\d+),(-?\d+),(-?\d+),(-?\d+)/);
            if (!match) return;

            var shapeType = sel.shapeType || 'rect';
            var sd = sel.shapeData || {};
            var color = sd.stroke || '#00BFFF';
            var sw = sd.strokeWidth || 2;
            var obj = null;

            if (shapeType === 'circle' || shapeType === 'ellipse') {
                // Recreate ellipse from stored rx/ry or compute from bounding box
                var rx = sd.rx ? sd.rx * scale : (parseInt(match[3]) * scale) / 2;
                var ry = sd.ry ? sd.ry * scale : (parseInt(match[4]) * scale) / 2;
                obj = new fabric.Ellipse({
                    left: parseInt(match[1]) * scale,
                    top: parseInt(match[2]) * scale,
                    rx: rx, ry: ry,
                    stroke: color, strokeWidth: sw,
                    fill: 'rgba(' + hexToRgb(color) + ',0.15)',
                    selectable: true, evented: true
                });
            } else if (shapeType === 'arrow' && sd.x1 !== undefined) {
                // Recreate arrow from stored endpoints
                var x1 = sd.x1 * scale, y1 = sd.y1 * scale;
                var x2 = sd.x2 * scale, y2 = sd.y2 * scale;
                var angle = Math.atan2(y2 - y1, x2 - x1);
                var line = new fabric.Line([x1, y1, x2, y2], {
                    stroke: color, strokeWidth: sw, fill: null,
                    selectable: false, evented: false
                });
                var head = new fabric.Triangle({
                    left: x2, top: y2, width: 15, height: 15,
                    fill: color, angle: (angle * 180) / Math.PI + 90,
                    originX: 'center', originY: 'center',
                    selectable: false, evented: false
                });
                obj = new fabric.Group([line, head], { selectable: true, evented: true });
            } else if (shapeType === 'text' && sd.text) {
                obj = new fabric.IText(sd.text, {
                    left: parseInt(match[1]) * scale,
                    top: parseInt(match[2]) * scale,
                    fontSize: sd.fontSize || 16,
                    fill: color, backgroundColor: 'rgba(255,255,255,0.9)',
                    padding: 5, selectable: true, evented: true
                });
            } else if (shapeType === 'marker') {
                var idx = sd.markerIndex || '?';
                var c = new fabric.Circle({ radius: 14, fill: color, originX: 'center', originY: 'center' });
                var n = new fabric.Text(String(idx), { fontSize: 14, fill: '#FFF', fontWeight: 'bold', originX: 'center', originY: 'center' });
                obj = new fabric.Group([c, n], {
                    left: parseInt(match[1]) * scale,
                    top: parseInt(match[2]) * scale,
                    selectable: true, evented: true
                });
            } else {
                // Default: rectangle
                obj = new fabric.Rect({
                    left: parseInt(match[1]) * scale,
                    top: parseInt(match[2]) * scale,
                    width: parseInt(match[3]) * scale,
                    height: parseInt(match[4]) * scale,
                    stroke: color, strokeWidth: sw,
                    fill: 'rgba(' + hexToRgb(color) + ',0.15)',
                    selectable: true, evented: true
                });
            }

            if (obj) {
                obj.annotationData = {
                    id: 'saved_' + annId,
                    type: shapeType,
                    label: 'Saved annotation #' + annId,
                    color: color,
                    savedAnnotationId: annId
                };
                canvas.add(obj);
            }
        });
        canvas.renderAll();
        updateCount();
    }

    // Tool selection
    function setTool(tool) {
        currentTool = tool;
        var cursors = { select: 'default', rect: 'crosshair', circle: 'crosshair', arrow: 'crosshair', freehand: 'crosshair', text: 'text', marker: 'crosshair' };
        canvas.defaultCursor = cursors[tool] || 'default';
        canvas.hoverCursor = tool === 'select' ? 'move' : cursors[tool];
        canvas.isDrawingMode = (tool === 'freehand');
        if (tool === 'freehand') {
            canvas.freeDrawingBrush.color = currentColor;
            canvas.freeDrawingBrush.width = 3;
        }
        setStatus('Tool: ' + tool);
    }

    // Toolbar clicks
    document.querySelectorAll('.tool-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            setTool(btn.dataset.tool);
            document.querySelectorAll('.tool-btn').forEach(function(b) {
                b.classList.remove('active', 'btn-primary');
                b.classList.add('btn-secondary');
            });
            btn.classList.remove('btn-secondary');
            btn.classList.add('active', 'btn-primary');
        });
    });

    document.getElementById('annColor').addEventListener('change', function(e) {
        currentColor = e.target.value;
    });

    // Canvas mouse events
    canvas.on('mouse:down', function(e) {
        if (currentTool === 'select' || currentTool === 'freehand') return;
        var pointer = canvas.getPointer(e.e);
        isDrawing = true;
        startPoint = pointer;
        if (currentTool === 'text') {
            var text = prompt('Enter annotation text:');
            if (text) {
                var label = new fabric.IText(text, {
                    left: pointer.x, top: pointer.y, fontSize: 16,
                    fill: currentColor, backgroundColor: 'rgba(255,255,255,0.9)',
                    padding: 5, selectable: true, evented: true
                });
                label.annotationData = { id: 'ann_' + Date.now(), type: 'text', label: text, color: currentColor, created_at: new Date().toISOString() };
                canvas.add(label);
                lastDrawnShape = label;
                updateCount();
            }
            isDrawing = false;
        } else if (currentTool === 'marker') {
            var notes = prompt('Enter marker note:');
            var idx = canvas.getObjects().filter(function(o) { return o.annotationData; }).length + 1;
            var circle = new fabric.Circle({ radius: 14, fill: currentColor, originX: 'center', originY: 'center' });
            var number = new fabric.Text(idx.toString(), { fontSize: 14, fill: '#FFF', fontWeight: 'bold', originX: 'center', originY: 'center' });
            var marker = new fabric.Group([circle, number], { left: pointer.x, top: pointer.y, selectable: true, evented: true });
            marker.annotationData = { id: 'ann_' + Date.now(), type: 'marker', label: 'Marker ' + idx, notes: notes || '', color: currentColor, created_at: new Date().toISOString() };
            canvas.add(marker);
            lastDrawnShape = marker;
            updateCount();
            isDrawing = false;
        }
    });

    canvas.on('mouse:move', function(e) {
        if (!isDrawing) return;
        var pointer = canvas.getPointer(e.e);
        if (tempShape) canvas.remove(tempShape);
        tempShape = createShape(startPoint, pointer, true);
        if (tempShape) canvas.add(tempShape);
    });

    canvas.on('mouse:up', function(e) {
        if (!isDrawing) return;
        var pointer = canvas.getPointer(e.e);
        isDrawing = false;
        if (tempShape) { canvas.remove(tempShape); tempShape = null; }
        var w = Math.abs(pointer.x - startPoint.x), h = Math.abs(pointer.y - startPoint.y);
        if (w < 5 && h < 5) return;
        var shape = createShape(startPoint, pointer, false);
        if (!shape) return;
        shape.annotationData = {
            id: 'ann_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8),
            type: currentTool,
            label: currentTool + ' annotation',
            color: currentColor,
            created_at: new Date().toISOString()
        };
        canvas.add(shape);
        canvas.setActiveObject(shape);
        lastDrawnShape = shape;
        updateCount();
        setStatus('Shape drawn - enter note text and click Save');
    });

    // Freehand path completed
    canvas.on('path:created', function(e) {
        if (e.path) {
            e.path.annotationData = {
                id: 'ann_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8),
                type: 'freehand',
                label: 'freehand annotation',
                color: currentColor,
                created_at: new Date().toISOString()
            };
            lastDrawnShape = e.path;
            updateCount();
            setStatus('Freehand drawn - enter note text and click Save');
        }
    });

    function createShape(start, end, isTemp) {
        var opts = {
            stroke: currentColor, strokeWidth: isTemp ? 1 : 3,
            fill: isTemp ? 'rgba(255,0,0,0.1)' : 'rgba(' + hexToRgb(currentColor) + ',0.15)',
            strokeDashArray: isTemp ? [5, 5] : null,
            selectable: !isTemp, evented: !isTemp
        };
        if (currentTool === 'rect') {
            return new fabric.Rect({ left: Math.min(start.x, end.x), top: Math.min(start.y, end.y), width: Math.abs(end.x - start.x), height: Math.abs(end.y - start.y), ...opts });
        } else if (currentTool === 'circle') {
            return new fabric.Ellipse({ left: Math.min(start.x, end.x), top: Math.min(start.y, end.y), rx: Math.abs(end.x - start.x) / 2, ry: Math.abs(end.y - start.y) / 2, ...opts });
        } else if (currentTool === 'arrow') {
            var angle = Math.atan2(end.y - start.y, end.x - start.x);
            var line = new fabric.Line([start.x, start.y, end.x, end.y], { ...opts, fill: null });
            var head = new fabric.Triangle({ left: end.x, top: end.y, width: 15, height: 15, fill: currentColor, angle: (angle * 180) / Math.PI + 90, originX: 'center', originY: 'center', selectable: false, evented: false });
            return new fabric.Group([line, head], { selectable: !isTemp, evented: !isTemp });
        }
        return null;
    }

    function hexToRgb(hex) {
        var r = parseInt(hex.slice(1, 3), 16);
        var g = parseInt(hex.slice(3, 5), 16);
        var b = parseInt(hex.slice(5, 7), 16);
        return r + ',' + g + ',' + b;
    }

    // Get the shape to save.
    //
    // The shape just drawn wins over the canvas's active object. Clicking an
    // annotation in the sidebar calls canvas.setActiveObject() on the shape it
    // was loaded as, and drawing afterwards does not clear that selection - so
    // preferring "active" saved the OLD annotation's geometry for the NEW one.
    // Every annotation after the first then stored the first one's region, and
    // they all rendered stacked in the same place: the studio looked like it was
    // showing only the first annotation, however many had been saved.
    //
    // An already-saved shape is never a candidate: it carries savedAnnotationId,
    // and re-saving its region as a new annotation is what produced the duplicate
    // regions in the first place.
    function getShapeForSave() {
        if (lastDrawnShape
            && canvas.getObjects().indexOf(lastDrawnShape) !== -1
            && !(lastDrawnShape.annotationData && lastDrawnShape.annotationData.savedAnnotationId)) {
            return lastDrawnShape;
        }

        var active = canvas.getActiveObject();
        if (active && active.annotationData && !active.annotationData.savedAnnotationId) {
            return active;
        }

        return null;
    }

    // Action buttons
    document.getElementById('toggleAnnotations').addEventListener('click', function() {
        annotationsVisible = !annotationsVisible;
        canvas.getObjects().filter(function(o) { return o.annotationData; }).forEach(function(o) { o.visible = annotationsVisible; });
        canvas.renderAll();
        setStatus(annotationsVisible ? 'Annotations visible' : 'Annotations hidden');
    });

    document.getElementById('deleteSelected').addEventListener('click', function() {
        var objs = canvas.getActiveObjects();
        if (!objs.length) { alert('Select an annotation shape first.'); return; }
        objs.forEach(function(o) { if (o.annotationData) canvas.remove(o); });
        canvas.discardActiveObject();
        lastDrawnShape = null;
        updateCount();
    });

    document.getElementById('undoLast').addEventListener('click', function() {
        var objs = canvas.getObjects().filter(function(o) { return o.annotationData; });
        if (!objs.length) return;
        canvas.remove(objs[objs.length - 1]);
        lastDrawnShape = null;
        updateCount();
    });

    document.getElementById('zoomIn').addEventListener('click', function() { zoom(1.25); });
    document.getElementById('zoomOut').addEventListener('click', function() { zoom(0.8); });
    document.getElementById('zoomFit').addEventListener('click', function() {
        if (!imageLoaded) return;
        canvas.setZoom(1);
        canvas.setWidth(Math.round(originalSize.width * scale));
        canvas.setHeight(Math.round(originalSize.height * scale));
        canvas.renderAll();
    });

    function zoom(factor) {
        var z = canvas.getZoom() * factor;
        if (z < 0.1 || z > 5) return;
        canvas.setZoom(z);
        canvas.setWidth(Math.round(originalSize.width * scale * z));
        canvas.setHeight(Math.round(originalSize.height * scale * z));
    }

    // Keyboard shortcuts
    document.addEventListener('keydown', function(e) {
        if (['INPUT', 'TEXTAREA', 'SELECT'].includes(e.target.tagName)) return;
        var keyMap = { v: 'select', r: 'rect', c: 'circle', a: 'arrow', f: 'freehand', t: 'text', m: 'marker' };
        if (keyMap[e.key]) {
            setTool(keyMap[e.key]);
            document.querySelectorAll('.tool-btn').forEach(function(b) {
                b.classList.remove('active', 'btn-primary'); b.classList.add('btn-secondary');
            });
            var activeBtn = document.querySelector('.tool-btn[data-tool="' + keyMap[e.key] + '"]');
            if (activeBtn) { activeBtn.classList.remove('btn-secondary'); activeBtn.classList.add('active', 'btn-primary'); }
        }
        if (e.key === 'Delete' || e.key === 'Backspace') {
            var objs = canvas.getActiveObjects();
            objs.forEach(function(o) { if (o.annotationData) canvas.remove(o); });
            canvas.discardActiveObject();
            lastDrawnShape = null;
            updateCount();
        }
    });

    // Save drawn annotation as W3C annotation with FragmentSelector
    document.getElementById('saveAnnotationBtn').addEventListener('click', function() {
        var bodyText = document.getElementById('newBody').value.trim();
        if (!bodyText) { alert('Please enter annotation text.'); return; }

        var shape = getShapeForSave();
        var targets = [{ source_type: 'information_object', source_id: objectId }];

        // If a shape exists, compute its bounding box + store shape geometry
        if (shape) {
            var bound = shape.getBoundingRect();
            var x = Math.round(bound.left / scale);
            var y = Math.round(bound.top / scale);
            var w = Math.round(bound.width / scale);
            var h = Math.round(bound.height / scale);

            var shapeType = (shape.annotationData && shape.annotationData.type) || 'rect';
            var shapeData = {
                stroke: shape.stroke || shape.annotationData.color || currentColor,
                strokeWidth: shape.strokeWidth || 3
            };

            // Store shape-specific geometry for faithful reconstruction
            if (shapeType === 'circle' || shapeType === 'ellipse') {
                shapeData.rx = Math.round((shape.rx || w / 2) / scale);
                shapeData.ry = Math.round((shape.ry || h / 2) / scale);
            } else if (shapeType === 'arrow') {
                // Extract line endpoints from group children
                var objs = shape.getObjects ? shape.getObjects() : [];
                var line = objs.find(function(o) { return o.type === 'line'; });
                if (line) {
                    shapeData.x1 = Math.round((shape.left + line.x1) / scale);
                    shapeData.y1 = Math.round((shape.top + line.y1) / scale);
                    shapeData.x2 = Math.round((shape.left + line.x2) / scale);
                    shapeData.y2 = Math.round((shape.top + line.y2) / scale);
                }
            } else if (shapeType === 'text') {
                shapeData.text = shape.text || '';
                shapeData.fontSize = shape.fontSize || 16;
            } else if (shapeType === 'marker') {
                shapeData.markerIndex = canvas.getObjects().filter(function(o) {
                    return o.annotationData && o.annotationData.type === 'marker';
                }).indexOf(shape) + 1;
            }

            targets = [{
                source_type: 'information_object',
                source_id: objectId,
                selector_type: 'FragmentSelector',
                selector_json: {
                    value: 'xywh=pixel:' + x + ',' + y + ',' + w + ',' + h,
                    conformsTo: 'http://www.w3.org/TR/media-frags/',
                    shapeType: shapeType,
                    shapeData: shapeData
                }
            }];
        }

        var btn = this;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Saving...';

        fetch('/research/annotation-v2/create', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                motivation: document.getElementById('newMotivation').value,
                body: { type: 'TextualBody', value: bodyText, format: 'text/plain' },
                visibility: document.getElementById('newVisibility').value,
                targets: targets
            })
        }).then(function(r) { return r.json(); }).then(function(d) {
            if (d.success) {
                // Mark the shape as saved so it shows as "saved" color
                if (shape) {
                    shape.set({ stroke: '#00BFFF', fill: 'rgba(0,191,255,0.15)' });
                    shape.annotationData.savedAnnotationId = String(d.id);
                    canvas.renderAll();
                }
                lastDrawnShape = null;
                // Clear the form
                document.getElementById('newBody').value = '';
                location.reload();
            } else {
                alert(d.error || 'Error creating annotation');
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-plus me-1"></i>Save Selected Region';
            }
        }).catch(function(err) {
            alert('Network error: ' + err.message);
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-plus me-1"></i>Save Selected Region';
        });
    });

    // Click annotation in sidebar to highlight on canvas
    document.querySelectorAll('.annotation-list-item').forEach(function(item) {
        item.addEventListener('click', function(e) {
            if (e.target.closest('.edit-ann-btn') || e.target.closest('.delete-ann-btn')) return;
            var annId = item.dataset.annotationId;
            var obj = canvas.getObjects().find(function(o) {
                return o.annotationData && o.annotationData.savedAnnotationId === annId;
            });
            if (obj) {
                canvas.setActiveObject(obj);
                canvas.renderAll();
                setStatus('Selected annotation #' + annId);
            }
        });
    });

    // Load the image
    loadImage();
    } // end if (!skipCanvas)

    // Common buttons (edit/delete) for both modes — always bind
    bindDeleteButtons();
    bindEditButtons();

    function bindDeleteButtons() {
        document.querySelectorAll('.delete-ann-btn').forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                e.stopPropagation();
                if (!confirm('Delete this annotation?')) return;
                var annId = this.dataset.id;
                fetch('/research/annotation-v2/create', {
                    method: 'POST', headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ delete_annotation: true, annotation_id: parseInt(annId) })
                }).then(function(r) { return r.json(); }).then(function(d) {
                    if (d.success) location.reload();
                    else alert(d.error || 'Error deleting annotation');
                }).catch(function(err) { alert('Network error: ' + err.message); });
            });
        });
    }

    function bindEditButtons() {
        document.querySelectorAll('.edit-ann-btn').forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                e.stopPropagation();
                document.getElementById('editAnnotationId').value = this.dataset.id;
                document.getElementById('editAnnotationBody').value = this.dataset.body;
                document.getElementById('editMotivation').value = this.dataset.motivation;
                new bootstrap.Modal(document.getElementById('editAnnotationModal')).show();
            });
        });

        var saveEditBtn = document.getElementById('saveEditAnnotation');
        if (saveEditBtn) {
            saveEditBtn.addEventListener('click', function() {
                var annId = document.getElementById('editAnnotationId').value;
                fetch('/research/annotation-v2/create', {
                    method: 'POST', headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        update_annotation: true,
                        annotation_id: parseInt(annId),
                        body: { type: 'TextualBody', value: document.getElementById('editAnnotationBody').value, format: 'text/plain' },
                        motivation: document.getElementById('editMotivation').value
                    })
                }).then(function(r) { return r.json(); }).then(function(d) {
                    if (d.success) location.reload();
                    else alert(d.error || 'Error updating');
                }).catch(function(err) { alert('Network error: ' + err.message); });
            });
        }
    }

    // IIIF import
    var importBtn = document.getElementById('importIiifBtn');
    if (importBtn) {
        importBtn.addEventListener('click', function() {
            var fileInput = document.getElementById('iiifFile');
            if (!fileInput.files.length) { alert('Please select a file.'); return; }
            var reader = new FileReader();
            reader.onload = function(e) {
                try {
                    var jsonData = JSON.parse(e.target.result);
                    fetch('/research/annotations/import/' + objectId, {
                        method: 'POST', headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify(jsonData)
                    }).then(function(r) { return r.json(); }).then(function(d) {
                        if (d.success) { alert('Imported ' + (d.count || 0) + ' annotation(s).'); location.reload(); }
                        else alert(d.error || 'Import error');
                    }).catch(function(err) { alert('Network error: ' + err.message); });
                } catch (ex) { alert('Invalid JSON file.'); }
            };
            reader.readAsText(fileInput.files[0]);
        });
    }
    // AI Condition Scan
    var aiScanBtn = document.getElementById('aiConditionScan');
    if (aiScanBtn) {
        aiScanBtn.addEventListener('click', function() {
            var btn = this;
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Scanning...';

            // Export canvas image as base64
            var dataUrl = canvas.toDataURL({format: 'jpeg', quality: 0.85});
            var base64 = dataUrl.replace(/^data:image\/\w+;base64,/, '');

            fetch('/index.php/aiCondition/apiSubmit', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    image: base64,
                    object_id: objectId,
                    confidence: 0.25
                })
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-robot me-1"></i>AI Scan';

                var card = document.getElementById('aiResultsCard');
                var body = document.getElementById('aiResultsBody');
                card.style.display = '';

                if (data.success === false) {
                    body.innerHTML = '<div class="alert alert-danger py-1 small mb-0">' + String(data.error || 'Scan failed').replace(/[&<>"']/g, function (c) { return '&#' + c.charCodeAt(0) + ';'; }) + '</div>';
                    return;
                }

                var result = data.result || data;
                var grade = result.condition_grade || 'unknown';
                var score = result.overall_score != null ? parseFloat(result.overall_score).toFixed(1) : '?';
                var damages = result.damages || [];
                var gradeColors = {excellent:'success', good:'primary', fair:'warning', poor:'danger', critical:'dark'};
                var html = '<div class="d-flex justify-content-between align-items-center mb-2">'
                    + '<span class="badge bg-' + (gradeColors[grade]||'secondary') + '">' + grade.toUpperCase() + '</span>'
                    + '<strong>' + score + '/100</strong></div>';

                if (damages.length) {
                    html += '<div class="small">';
                    var dmgColors = {tear:'#e74c3c',stain:'#8B4513',foxing:'#D2691E',fading:'#BDB76B',water_damage:'#4682B4',mold:'#2E8B57',pest_damage:'#8B0000',abrasion:'#CD853F',brittleness:'#DEB887',loss:'#FF6347',discoloration:'#DAA520',warping:'#6A5ACD',cracking:'#A0522D',delamination:'#BC8F8F',corrosion:'#B8860B'};
                    damages.forEach(function(d) {
                        var conf = d.confidence != null ? (d.confidence * 100).toFixed(0) : '?';
                        var color = dmgColors[d.damage_type] || '#6c757d';
                        html += '<div class="d-flex justify-content-between py-1 border-bottom">'
                            + '<span><span data-ahg-style="display:inline-block;width:10px;height:10px;border-radius:50%;background:' + color + ';margin-right:4px;"></span>' + (d.damage_type||'').replace(/_/g,' ') + '</span>'
                            + '<span class="text-muted">' + conf + '%</span></div>';

                        // Draw bounding box on canvas
                        if (d.bbox_x != null && bgImage) {
                            var scaleX = bgImage.scaleX || 1;
                            var scaleY = bgImage.scaleY || 1;
                            var rect = new fabric.Rect({
                                left: bgImage.left + d.bbox_x * scaleX,
                                top: bgImage.top + d.bbox_y * scaleY,
                                width: d.bbox_w * scaleX,
                                height: d.bbox_h * scaleY,
                                fill: 'transparent',
                                stroke: color,
                                strokeWidth: 2,
                                selectable: false,
                                evented: false,
                                aiDamage: true
                            });
                            var label = new fabric.Text((d.damage_type||'').replace(/_/g,' ') + ' ' + conf + '%', {
                                left: bgImage.left + d.bbox_x * scaleX,
                                top: bgImage.top + d.bbox_y * scaleY - 14,
                                fontSize: 11, fill: '#fff', fontFamily: 'sans-serif',
                                backgroundColor: color, padding: 2,
                                selectable: false, evented: false, aiDamage: true
                            });
                            canvas.add(rect);
                            canvas.add(label);
                        }
                    });
                    html += '</div>';
                    canvas.renderAll();
                } else {
                    html += '<p class="small text-muted mb-0">No damage detected.</p>';
                }

                if (result.recommendations) {
                    var recText = Array.isArray(result.recommendations) ? result.recommendations.join('; ') : String(result.recommendations);
                    html += '<hr class="my-2"><div class="small text-muted">' + recText.substring(0, 200) + '</div>';
                }

                html += '<a href="/index.php/ai-condition/assess?object_id=' + objectId + '" class="btn btn-sm btn-outline-success w-100 mt-2"><i class="fas fa-external-link-alt me-1"></i>Full Assessment</a>';
                body.innerHTML = html;
            })
            .catch(function(err) {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-robot me-1"></i>AI Scan';
                document.getElementById('aiResultsCard').style.display = '';
                document.getElementById('aiResultsBody').innerHTML = '<div class="alert alert-danger py-1 small mb-0">Network error: ' + err.message + '</div>';
            });
        });
    }

    // --- Contribute to Training Button ---
    var trainBtn = document.getElementById('contributeTrainingBtn');
    if (trainBtn) {
        trainBtn.addEventListener('click', function() {
            if (!canvas) { alert('Canvas not loaded'); return; }

            // Get all rectangle/shape objects from the canvas as bounding box annotations
            var objects = canvas.getObjects();
            var annotations = [];
            objects.forEach(function(obj) {
                if (obj.type === 'rect' || obj.type === 'group' || obj.type === 'path') {
                    var bound = obj.getBoundingRect();
                    annotations.push({
                        damage_type: obj.damageType || obj.label || 'tear',
                        bbox: {
                            x1: Math.round(bound.left),
                            y1: Math.round(bound.top),
                            x2: Math.round(bound.left + bound.width),
                            y2: Math.round(bound.top + bound.height)
                        }
                    });
                }
            });

            if (!annotations.length) {
                alert('Draw bounding boxes on the image first, then click Train to contribute them as training data.');
                return;
            }

            if (!confirm('Submit ' + annotations.length + ' annotation(s) as training data for the AI damage detection model?')) return;

            trainBtn.disabled = true;
            trainBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Sending...';

            // Get canvas image as base64
            var dataUrl = canvas.toDataURL({format: 'jpeg', quality: 0.85});
            var base64 = dataUrl.split(',')[1];

            fetch('/index.php/aiCondition/apiContribute', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    image_base64: base64,
                    annotations: annotations,
                    source: 'annotation_studio',
                    object_id: objectId || null
                })
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                trainBtn.disabled = false;
                trainBtn.innerHTML = '<i class="fas fa-graduation-cap me-1"></i>Train';
                if (data.success !== false) {
                    trainBtn.classList.remove('btn-warning');
                    trainBtn.classList.add('btn-outline-warning');
                    trainBtn.innerHTML = '<i class="fas fa-check me-1"></i>Contributed';
                    alert('Training data submitted successfully. It will be reviewed by an administrator.');
                } else {
                    alert(data.error || 'Failed to submit training data.');
                }
            })
            .catch(function(err) {
                trainBtn.disabled = false;
                trainBtn.innerHTML = '<i class="fas fa-graduation-cap me-1"></i>Train';
                alert('Network error: ' + err.message);
            });
        });
    }

    // ========================
    // MODE TOGGLE (2D / 3D)
    // ========================
    var load3DAnnotationsFn = null; // set by init3DAnnotationSystem
    var modeToggle = document.getElementById('annotation-mode-toggle');
    if (modeToggle) {
        modeToggle.querySelectorAll('button').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var mode = btn.dataset.mode;
                currentMode = mode;
                modeToggle.querySelectorAll('button').forEach(function(b) { b.classList.remove('active'); });
                btn.classList.add('active');

                var canvasRow = document.getElementById('annotation-image-panel');
                var panel3d = document.getElementById('annotation-3d-panel');

                if (mode === '3d') {
                    if (canvasRow) canvasRow.style.display = 'none';
                    if (panel3d) { panel3d.style.display = ''; if (load3DAnnotationsFn) load3DAnnotationsFn(); }
                } else {
                    if (canvasRow) canvasRow.style.display = '';
                    if (panel3d) panel3d.style.display = 'none';
                }
            });
        });
    }

    // ========================
    // 3D ANNOTATION SYSTEM
    // ========================
    var mv = document.getElementById('annotation-model-viewer');
    if (mv && has3DModel) {
        // CRITICAL: model-viewer.min.js is loaded as type="module" (deferred).
        // DOMContentLoaded may fire BEFORE the custom element is registered,
        // so mv.surfaceFromPoint won't exist yet. Wait for registration.
        function init3DAnnotationSystem() {
        var placing3D = false;
        var pending3DHit = null;
        var hotspotCounter = 0;

        // Mode buttons
        var btn3dPlace = document.getElementById('btn3dPlace');
        var btn3dSelect = document.getElementById('btn3dSelect');
        var status3d = document.getElementById('status3dText');

        function enterPlaceMode() {
            placing3D = true;
            btn3dPlace.classList.remove('btn-secondary');
            btn3dPlace.classList.add('btn-primary', 'active');
            btn3dSelect.classList.remove('btn-primary', 'active');
            btn3dSelect.classList.add('btn-secondary');
            mv.removeAttribute('auto-rotate');
            mv.removeAttribute('camera-controls');
            // Inject crosshair cursor into shadow DOM
            var shadow = mv.shadowRoot;
            if (shadow) {
                var cs = shadow.getElementById('ann-cursor-override');
                if (!cs) { cs = document.createElement('style'); cs.id = 'ann-cursor-override'; shadow.appendChild(cs); }
                cs.textContent = ':host, canvas { cursor: crosshair !important; }';
            }
            if (status3d) status3d.innerHTML = '<i class="fas fa-map-marker-alt me-1 text-primary"></i>Click on the model to place a point';
        }

        function enterOrbitMode() {
            placing3D = false;
            btn3dSelect.classList.remove('btn-secondary');
            btn3dSelect.classList.add('btn-primary', 'active');
            btn3dPlace.classList.remove('btn-primary', 'active');
            btn3dPlace.classList.add('btn-secondary');
            mv.setAttribute('camera-controls', '');
            // Restore default cursor
            var shadow = mv.shadowRoot;
            if (shadow) {
                var cs = shadow.getElementById('ann-cursor-override');
                if (cs) cs.textContent = '';
            }
            if (status3d) status3d.innerHTML = 'Orbit mode — drag to rotate, scroll to zoom';
        }

        if (btn3dPlace) btn3dPlace.addEventListener('click', enterPlaceMode);
        if (btn3dSelect) btn3dSelect.addEventListener('click', enterOrbitMode);

        // Click handler — positionAndNormalFromPoint expects raw clientX/clientY
        mv.addEventListener('click', function(e) {
            if (!placing3D) return;

            // API expects raw client coordinates (it calls getNDC internally)
            var hit = mv.positionAndNormalFromPoint(e.clientX, e.clientY);

            if (!hit || !hit.position) {
                if (status3d) status3d.innerHTML = '<i class="fas fa-exclamation-triangle me-1 text-warning"></i>Missed the surface — click directly on the model';
                return;
            }

            // Use model-viewer's native toString() for data attributes (exact format: "Xm Ym Zm")
            var posStr = hit.position.toString();
            var nrmStr = hit.normal ? hit.normal.toString() : '0m 1m 0m';

            pending3DHit = {
                x: hit.position.x,
                y: hit.position.y,
                z: hit.position.z,
                normalX: hit.normal ? hit.normal.x : 0,
                normalY: hit.normal ? hit.normal.y : 1,
                normalZ: hit.normal ? hit.normal.z : 0,
                positionStr: posStr,
                normalStr: nrmStr
            };

            // Remove previous temp hotspot
            var prevTemp = mv.querySelector('#temp-hotspot');
            if (prevTemp) prevTemp.remove();

            // Add temporary hotspot
            var tempBtn = document.createElement('button');
            tempBtn.id = 'temp-hotspot';
            tempBtn.className = 'hotspot hotspot-temp';
            tempBtn.slot = 'hotspot-temp';
            tempBtn.dataset.position = posStr;
            tempBtn.dataset.normal = nrmStr;
            var color3d = document.getElementById('ann3dColor')?.value || '#1a73e8';
            tempBtn.style.setProperty('--hotspot-color', color3d);
            tempBtn.innerHTML = '<div class="hotspot-annotation">New annotation</div>';
            mv.appendChild(tempBtn);

            // Enable save button
            var saveBtn3d = document.getElementById('save3dAnnotationBtn');
            if (saveBtn3d) saveBtn3d.disabled = false;

            var hitInfo = document.getElementById('hit3dInfo');
            if (hitInfo) hitInfo.textContent = 'Point: (' + pending3DHit.x.toFixed(3) + ', ' + pending3DHit.y.toFixed(3) + ', ' + pending3DHit.z.toFixed(3) + ')';

            if (status3d) status3d.innerHTML = '<i class="fas fa-check-circle me-1 text-success"></i>Point placed — enter note and click Save 3D Point';
        });

        // Save 3D annotation
        var save3dBtn = document.getElementById('save3dAnnotationBtn');
        if (save3dBtn) {
            save3dBtn.addEventListener('click', function() {
                var bodyText = document.getElementById('new3dBody').value.trim();
                if (!bodyText) { alert('Please enter annotation text.'); return; }
                if (!pending3DHit) { alert('Click on the 3D model to place a point first.'); return; }

                var color3d = document.getElementById('ann3dColor')?.value || '#1a73e8';
                var btn = this;
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Saving...';

                fetch('/research/annotation-v2/create', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        motivation: document.getElementById('new3dMotivation').value,
                        body: { type: 'TextualBody', value: bodyText, format: 'text/plain' },
                        visibility: document.getElementById('new3dVisibility').value,
                        targets: [{
                            source_type: 'information_object',
                            source_id: objectId,
                            selector_type: 'PointSelector3D',
                            selector_json: {
                                x: pending3DHit.x,
                                y: pending3DHit.y,
                                z: pending3DHit.z,
                                normalX: pending3DHit.normalX,
                                normalY: pending3DHit.normalY,
                                normalZ: pending3DHit.normalZ,
                                modelId: modelId,
                                hotspotType: 'annotation',
                                color: color3d
                            }
                        }]
                    })
                }).then(function(r) { return r.json(); }).then(function(d) {
                    if (d.success) {
                        location.reload();
                    } else {
                        alert(d.error || 'Error creating 3D annotation');
                        btn.disabled = false;
                        btn.innerHTML = '<i class="fas fa-plus me-1"></i>Save 3D Point';
                    }
                }).catch(function(err) {
                    alert('Network error: ' + err.message);
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-plus me-1"></i>Save 3D Point';
                });
            });
        }

        // Load existing 3D annotations as hotspots on the model
        function loadExisting3DAnnotations() {
            // Remove any previously loaded annotation hotspots (but not temp)
            mv.querySelectorAll('.hotspot-saved').forEach(function(h) { h.remove(); });

            var items = document.querySelectorAll('.annotation-3d-list-item');
            var count = 0;
            items.forEach(function(el) {
                var selectorStr = el.dataset.selector;
                if (!selectorStr) return;
                var selector;
                try { selector = JSON.parse(selectorStr); } catch(e) { return; }
                if (selector.type !== 'PointSelector3D') return;

                count++;
                var annId = el.dataset.annotationId;
                var btn = document.createElement('button');
                btn.className = 'hotspot hotspot-saved';
                btn.slot = 'hotspot-ann-' + annId;
                btn.dataset.position = (selector.x || 0) + 'm ' + (selector.y || 0) + 'm ' + (selector.z || 0) + 'm';
                btn.dataset.normal = (selector.normalX || 0) + 'm ' + (selector.normalY || 1) + 'm ' + (selector.normalZ || 0) + 'm';
                btn.style.setProperty('--hotspot-color', selector.color || '#1a73e8');
                var title = el.querySelector('.ann-title')?.textContent || '';
                btn.innerHTML = '<div class="hotspot-annotation">' + title + '</div>';

                // Click hotspot to highlight in sidebar
                btn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    document.querySelectorAll('.annotation-3d-list-item').forEach(function(i) { i.style.backgroundColor = ''; });
                    el.style.backgroundColor = '#e8f0fe';
                    el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                });

                mv.appendChild(btn);
            });

            var countEl = document.getElementById('annotation3dCount');
            if (countEl) countEl.textContent = count + ' 3D annotation' + (count !== 1 ? 's' : '');
        }

        // Click sidebar item to fly to hotspot
        document.querySelectorAll('.annotation-3d-list-item').forEach(function(item) {
            item.addEventListener('click', function(e) {
                if (e.target.closest('.edit-ann-btn') || e.target.closest('.delete-ann-btn')) return;
                var selectorStr = item.dataset.selector;
                if (!selectorStr) return;
                var selector;
                try { selector = JSON.parse(selectorStr); } catch(e) { return; }
                // Highlight in sidebar
                document.querySelectorAll('.annotation-3d-list-item').forEach(function(i) { i.style.backgroundColor = ''; });
                item.style.backgroundColor = '#e8f0fe';
            });
        });

        // Expose for mode toggle
        load3DAnnotationsFn = loadExisting3DAnnotations;

        // Auto-load 3D annotations if 3D is the default mode
        if (currentMode === '3d') {
            mv.addEventListener('load', function() {
                loadExisting3DAnnotations();
            });
            if (mv.loaded) loadExisting3DAnnotations();
        }
        } // end init3DAnnotationSystem

        // Wait for model-viewer custom element to be registered before init
        if (customElements.get('model-viewer')) {
            init3DAnnotationSystem();
        } else {
            customElements.whenDefined('model-viewer').then(init3DAnnotationSystem);
        }
    }
});
</script>

<?php if ($has3D): ?>
<!-- 3D Hotspot Styles for Annotation Studio -->
<style <?php echo $nonceAttr; ?>>
#annotation-model-viewer .hotspot {
    --hotspot-color: #1a73e8;
    display: block;
    width: 24px;
    height: 24px;
    border-radius: 50%;
    border: 2px solid white;
    background: var(--hotspot-color);
    cursor: pointer;
    box-shadow: 0 2px 4px rgba(0,0,0,0.3);
    position: relative;
    padding: 0;
    transition: transform 0.15s;
}
#annotation-model-viewer .hotspot:hover {
    transform: scale(1.3);
}
#annotation-model-viewer .hotspot-temp {
    animation: pulse3d 1.5s infinite;
}
@keyframes pulse3d {
    0%, 100% { box-shadow: 0 0 0 0 rgba(26,115,232,0.5); }
    50% { box-shadow: 0 0 0 8px rgba(26,115,232,0); }
}
#annotation-model-viewer .hotspot-annotation {
    display: none;
    position: absolute;
    background: white;
    color: #333;
    padding: 6px 10px;
    border-radius: 4px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.2);
    white-space: nowrap;
    bottom: 30px;
    left: 50%;
    transform: translateX(-50%);
    font-size: 12px;
    max-width: 200px;
    overflow: hidden;
    text-overflow: ellipsis;
    z-index: 10;
}
#annotation-model-viewer .hotspot:hover .hotspot-annotation {
    display: block;
}
.annotation-3d-list-item:hover {
    background-color: #f8f9fa;
}
</style>
<?php endif; ?>
