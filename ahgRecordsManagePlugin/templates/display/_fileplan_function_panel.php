<?php
/**
 * File plan and function panel (information object view), loaded via
 * extension.json display_panels (#258).
 *
 * Shows the file plan class a record was declared under and the ISDF function
 * it reaches through that class. Editors can declare the record under a class
 * here. Visitors see the panel only when the record has been declared; the
 * retention rule is shown to signed-in users only.
 *
 * Available: $resource (QubitInformationObject).
 */

use Illuminate\Database\Capsule\Manager as DB;

$objectId = isset($resource->id) ? (int) $resource->id : 0;
if ($objectId <= 1 || !class_exists('\AhgRecordsManage\Services\FunctionLinkService')) {
    return;
}

try {
    if (!DB::schema()->hasTable('rm_record_fileplan')) {
        return;
    }
    $fpUser = sfContext::getInstance()->getUser();
    $fpCanEdit = $fpUser->isAuthenticated() && $fpUser->hasCredential(['editor', 'administrator'], false);
    $fpSvc = new \AhgRecordsManage\Services\FunctionLinkService();
    $fpCtx = $fpSvc->contextForRecord($objectId);
    if (!$fpCtx && !$fpCanEdit) {
        return;
    }
    $fpCulture = $fpUser->getCulture() ?: 'en';
    $fpFunction = null;
    if ($fpCtx && $fpCtx['function_id']) {
        $fid = (int) $fpCtx['function_id'];
        $fpFunction = (object) [
            'name' => DB::table('function_object_i18n')->where('id', $fid)->where('culture', $fpCulture)->value('authorized_form_of_name')
                ?: DB::table('function_object_i18n')->where('id', $fid)->value('authorized_form_of_name'),
            'slug' => DB::table('slug')->where('object_id', $fid)->value('slug'),
        ];
    }
    $fpNodes = $fpCanEdit ? DB::table('rm_fileplan_node')->orderByRaw('COALESCE(lft, 999999)')->orderBy('code')
        ->get(['id', 'code', 'title', 'depth'])->all() : [];
} catch (\Throwable $e) {
    return;
}

$esc = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$fpToken = class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::renderHiddenField() : '';
$fpReturn = $esc($_SERVER['REQUEST_URI'] ?? '/');
?>
<section id="filePlanFunctionArea" class="border-bottom">
    <?php if (function_exists('render_b5_section_heading')) {
        echo render_b5_section_heading(__('File plan and function'));
    } else { ?>
        <h2 class="h5 mt-4 mb-3"><?php echo $esc(__('File plan and function')); ?></h2>
    <?php } ?>

    <?php if ($fpCtx) { ?>
        <div class="row mb-2">
            <div class="col-md-3 fw-bold"><?php echo $esc(__('File plan class')); ?></div>
            <div class="col-md-9">
                <?php echo implode(' &rsaquo; ', array_map(fn ($n) => '<code>'.$esc($n->code).'</code> '.$esc($n->title), $fpCtx['breadcrumb'])); ?>
            </div>
        </div>
        <div class="row mb-2">
            <div class="col-md-3 fw-bold"><?php echo $esc(__('Function')); ?></div>
            <div class="col-md-9">
                <?php if ($fpFunction && $fpFunction->slug) { ?>
                    <a href="<?php try { $fpHref = url_for('@function_view_override?slug='.$fpFunction->slug); } catch (\Throwable $e) { $fpHref = url_for(['module' => 'function', 'slug' => $fpFunction->slug]); } echo $esc($fpHref); ?>"><?php echo $esc($fpFunction->name ?: __('Untitled')); ?></a>
                <?php } elseif ($fpFunction) { ?>
                    <?php echo $esc($fpFunction->name); ?>
                <?php } else { ?>
                    <span class="text-muted"><?php echo $esc(__('This class is not linked to a function yet.')); ?></span>
                <?php } ?>
            </div>
        </div>
        <?php $r = $fpCtx['retention']; if ($fpUser->isAuthenticated() && ($r['retention_period'] || $r['disposal_action'] || $r['schedule'])) { ?>
            <div class="row mb-2">
                <div class="col-md-3 fw-bold"><?php echo $esc(__('Retention rule')); ?></div>
                <div class="col-md-9">
                    <?php echo $esc(trim(($r['retention_period'] ?? '').' '.($r['disposal_action'] ? '('.$r['disposal_action'].')' : ''))); ?>
                    <?php if ($r['disposal_class']) { ?><br><?php echo $esc(__('Disposal class')); ?>: <?php echo $esc($r['disposal_class']); ?><?php } ?>
                    <?php if ($r['schedule']) { ?><br><?php echo $esc(__('Retention schedule')); ?>: <?php echo $esc($r['schedule']['code'].' '.$r['schedule']['title']); ?><?php } ?>
                </div>
            </div>
        <?php } ?>
    <?php } ?>

    <?php if ($fpCanEdit && $fpNodes) { ?>
        <form method="post" action="<?php echo $esc(url_for(['module' => 'recordsManage', 'action' => 'declare'])); ?>" class="row g-2 align-items-end mb-3">
            <?php echo $fpToken; ?>
            <input type="hidden" name="object_id" value="<?php echo $objectId; ?>">
            <input type="hidden" name="return" value="<?php echo $fpReturn; ?>">
            <div class="col-md-6">
                <label class="form-label small" for="fp-node"><?php echo $esc($fpCtx ? __('Move to file plan class') : __('Declare under file plan class')); ?></label>
                <select name="fileplan_node_id" id="fp-node" class="form-select form-select-sm">
                    <?php foreach ($fpNodes as $n) { ?>
                        <option value="<?php echo (int) $n->id; ?>" <?php echo ($fpCtx && (int) $fpCtx['node']->id === (int) $n->id) ? 'selected' : ''; ?>><?php echo $esc(str_repeat('- ', (int) $n->depth).$n->code.' '.$n->title); ?></option>
                    <?php } ?>
                </select>
            </div>
            <div class="col-md-6">
                <button type="submit" name="do" value="declare" class="btn btn-sm atom-btn-outline-light"><?php echo $esc(__('Declare')); ?></button>
                <?php if ($fpCtx) { ?>
                    <button type="submit" name="do" value="undeclare" class="btn btn-sm atom-btn-outline-danger"><?php echo $esc(__('Remove declaration')); ?></button>
                <?php } ?>
            </div>
        </form>
    <?php } ?>
</section>
