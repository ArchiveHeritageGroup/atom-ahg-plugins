<?php
$rows = $sf_data->getRaw('rows');
$functions = $sf_data->getRaw('functions');
$esc = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$token = class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::renderHiddenField() : '';
$action = $esc(url_for(['module' => 'recordsManage', 'action' => 'functionMapping']));
$fnHref = function ($id) {
    $slug = \Illuminate\Database\Capsule\Manager::table('slug')->where('object_id', (int) $id)->value('slug');
    if (!$slug) {
        return null;
    }
    try {
        return url_for('@function_view_override?slug='.$slug);
    } catch (\Throwable $e) {
        return url_for(['module' => 'function', 'slug' => $slug]);
    }
};
$labels = [
    'linked' => __('Linked to an existing function'),
    'created' => __('Function created from the class'),
    'kept_apart' => __('Kept apart'),
    'unlinked' => __('Link removed (kept apart)'),
];
?>
<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h2 mb-0"><?php echo $esc(__('File plan classes and functions')); ?></h1>
        <a class="btn btn-sm atom-btn-outline-light" href="<?php echo $esc(url_for(['module' => 'recordsManage', 'action' => 'filePlan'])); ?>"><?php echo $esc(__('Back to the file plan')); ?></a>
    </div>

    <?php if ($sf_user->hasFlash('success')) { ?><div class="alert alert-success"><?php echo $esc($sf_user->getFlash('success')); ?></div><?php } ?>
    <?php if ($sf_user->hasFlash('error')) { ?><div class="alert alert-danger"><?php echo $esc($sf_user->getFlash('error')); ?></div><?php } ?>

    <p class="text-muted"><?php echo $esc(__('Each file plan class can point at one ISDF function. Merge a class with an existing function, create a function from the class, or keep them apart. A class without its own link belongs to the function of the nearest linked class above it. Nothing in the class itself is changed or removed.')); ?></p>

    <form method="post" action="<?php echo $action; ?>" class="mb-3">
        <?php echo $token; ?>
        <button type="submit" name="do" value="exact" class="btn btn-sm atom-btn-outline-light"><?php echo $esc(__('Link all classes with exactly one matching function')); ?></button>
    </form>

    <div class="table-responsive">
    <table class="table table-sm table-hover align-middle">
        <thead class="table-light"><tr>
            <th><?php echo $esc(__('Class')); ?></th>
            <th><?php echo $esc(__('Function')); ?></th>
            <th><?php echo $esc(__('Last decision')); ?></th>
            <th><?php echo $esc(__('Change')); ?></th>
        </tr></thead>
        <tbody>
        <?php if (empty($rows)) { ?>
            <tr><td colspan="4" class="text-center text-muted py-4"><?php echo $esc(__('The file plan has no classes yet.')); ?></td></tr>
        <?php } ?>
        <?php foreach ($rows as $row) { $n = $row->node; ?>
            <tr>
                <td><span data-ahg-style="padding-left: <?php echo (int) $n->depth * 18; ?>px"><code><?php echo $esc($n->code); ?></code> <?php echo $esc($n->title); ?></span>
                    <span class="badge bg-light text-dark"><?php echo $esc($n->node_type); ?></span></td>
                <td>
                    <?php if ($row->function) { $h = $fnHref($row->function->id); ?>
                        <?php echo $h ? '<a href="'.$esc($h).'">'.$esc($row->function->name).'</a>' : $esc($row->function->name); ?>
                    <?php } elseif ($row->dangling) { ?>
                        <span class="text-danger"><?php echo $esc(__('Linked function no longer exists')); ?></span>
                    <?php } elseif ($row->inherited) { ?>
                        <span class="text-muted"><?php echo $esc(__('From the class above')); ?>: <?php echo $esc($row->inherited->name); ?></span>
                    <?php } else { ?>
                        <span class="text-muted">-</span>
                    <?php } ?>
                    <?php if ($row->matches) { ?>
                        <div class="small text-muted"><?php echo $esc(__('Exact match')); ?>: <?php echo $esc(implode('; ', array_map(fn ($f) => $f->name, $row->matches))); ?></div>
                    <?php } ?>
                </td>
                <td class="small"><?php echo $row->decision ? $esc(($labels[$row->decision->decision] ?? $row->decision->decision).' - '.$row->decision->decided_at) : '-'; ?></td>
                <td>
                    <form method="post" action="<?php echo $action; ?>" class="d-flex flex-wrap gap-1 align-items-center">
                        <?php echo $token; ?>
                        <input type="hidden" name="node_id" value="<?php echo (int) $n->id; ?>">
                        <label class="visually-hidden" for="fn-<?php echo (int) $n->id; ?>"><?php echo $esc(__('Function')); ?></label>
                        <select name="function_id" id="fn-<?php echo (int) $n->id; ?>" class="form-select form-select-sm w-auto">
                            <?php $pre = $row->function->id ?? ($row->matches[0]->id ?? 0); ?>
                            <?php foreach ($functions as $f) { ?>
                                <option value="<?php echo (int) $f->id; ?>" <?php echo $pre === $f->id ? 'selected' : ''; ?>><?php echo $esc($f->name.($f->identifier ? ' ('.$f->identifier.')' : '')); ?></option>
                            <?php } ?>
                        </select>
                        <?php if ($functions) { ?><button type="submit" name="do" value="link" class="btn btn-sm atom-btn-outline-light"><?php echo $esc(__('Link')); ?></button><?php } ?>
                        <?php if ($canCreate && !$row->function) { ?><button type="submit" name="do" value="create" class="btn btn-sm atom-btn-outline-light"><?php echo $esc(__('Create function')); ?></button><?php } ?>
                        <button type="submit" name="do" value="apart" class="btn btn-sm atom-btn-outline-light"><?php echo $esc(__('Keep apart')); ?></button>
                    </form>
                </td>
            </tr>
        <?php } ?>
        </tbody>
    </table>
    </div>
</div>
