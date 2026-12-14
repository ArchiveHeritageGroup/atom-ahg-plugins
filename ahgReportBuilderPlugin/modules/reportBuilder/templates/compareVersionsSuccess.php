<?php decorate_with('layout_1col.php') ?>
<?php slot('title') ?>
<h1><i class="bi bi-arrows-angle-expand text-primary me-2" aria-hidden="true"></i><?php echo __('Compare versions'); ?></h1>
<?php end_slot() ?>

<?php slot('content') ?>
<?php
$rawReport = $sf_data->getRaw('report');
$rawDiff = $sf_data->getRaw('diff');
$show = static function ($v) {
    if (is_string($v) && is_array($decoded = json_decode($v, true))) {
        $v = $decoded;
    }
    if (is_array($v)) {
        $v = json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    $v = trim((string) $v);

    return '' === $v ? '-' : nl2br(htmlspecialchars($v));
};
$label = static function ($f) { return __(ucfirst(str_replace('_', ' ', $f))); };
$rows = [];
foreach ($rawDiff['report_diffs'] as $d) {
    $rows[] = [$label($d['field']), $d['version1_value'], $d['version2_value']];
}
foreach ($rawDiff['section_diffs'] as $d) {
    $section = __('Section %1%', ['%1%' => ($d['position'] ?? 0) + 1]);
    if ('added' === $d['type']) {
        $rows[] = [$section, __('Not in this version'), $d['section']['title'] ?? __('Added')];
    } elseif ('removed' === $d['type']) {
        $rows[] = [$section, $d['section']['title'] ?? __('Present'), __('Removed')];
    } elseif ('modified' === $d['type']) {
        foreach ($d['changes'] as $c) {
            $rows[] = [$section.' - '.$label($c['field']), $c['version1_value'], $c['version2_value']];
        }
    }
}
?>
<p><a href="<?php echo url_for(['module' => 'reportBuilder', 'action' => 'history', 'id' => $rawReport->id]); ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i><?php echo __('Version History'); ?></a></p>
<h2 class="h4"><?php echo htmlspecialchars($rawReport->name); ?></h2>

<?php if (!$rows): ?>
<div class="alert alert-info"><?php echo __('There is no difference between these versions.'); ?></div>
<?php else: ?>
<div class="table-responsive">
    <table class="table table-bordered">
        <thead>
            <tr>
                <th scope="col"><?php echo __('Changed'); ?></th>
                <th scope="col">v<?php echo (int) $rawDiff['version1']; ?></th>
                <th scope="col">v<?php echo (int) $rawDiff['version2']; ?> (<?php echo __('Current'); ?>)</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as [$what, $old, $new]): ?>
            <tr>
                <th scope="row"><?php echo htmlspecialchars($what); ?></th>
                <td><?php echo $show($old); ?></td>
                <td><?php echo $show($new); ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
<?php end_slot() ?>
