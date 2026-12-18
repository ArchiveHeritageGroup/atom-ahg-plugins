<?php decorate_with('layout_1col.php') ?>
<?php slot('title') ?>
<h1><i class="fas fa-chart-column text-primary me-2" aria-hidden="true"></i><?php echo __('Preservation statistics'); ?></h1>
<?php end_slot() ?>

<?php slot('content') ?>
<?php
// Internal counts and tool names only; unescape so arrays stay arrays.
$stats = sfOutputEscaper::unescape($stats);
$tools = sfOutputEscaper::unescape($tools ?? []);
$clamAvAvailable = sfOutputEscaper::unescape($clamAvAvailable ?? false);
$n = fn ($k) => number_format((int) ($stats[$k] ?? 0));
$link = fn ($action, $label) => '<a href="'.url_for(['module' => 'preservation', 'action' => $action]).'">'.__($label).'</a>';
$rows = [
    // [label, value, detail, page]
    ['Digital objects', $n('total_objects'), $stats['total_size_formatted'] ?? '', null],
    ['Objects with a checksum', $n('objects_with_checksum'), ($stats['checksum_coverage'] ?? 0).'%', null],
    ['Checksums awaiting verification', $n('pending_verification'), '', null],
    ['Objects in formats at risk', $n('formats_at_risk'), '', $link('formats', 'Formats')],
    ['Fixity checks, last 30 days', $n('fixity_checks_30d'), __('%1% failed', ['%1%' => $n('fixity_failures_30d')]), $link('fixityLog', 'Fixity log')],
    ['Preservation events, last 30 days', $n('events_30d'), '', $link('events', 'Events')],
    ['Virus scans, last 30 days', $n('virus_scans_30d'), __('%1% clean, %2% infected', ['%1%' => $n('virus_clean_30d'), '%2%' => $n('virus_infected_30d')]), $link('virusScan', 'Virus scan')],
    ['Format conversions, last 30 days', $n('conversions_30d'), __('%1% completed, %2% failed', ['%1%' => $n('conversions_completed_30d'), '%2%' => $n('conversions_failed_30d')]), $link('conversion', 'Conversion')],
    ['Backup verifications, last 30 days', $n('backups_verified_30d'), __('%1% valid, %2% invalid', ['%1%' => $n('backups_valid_30d'), '%2%' => $n('backups_invalid_30d')]), $link('backup', 'Backups')],
];
$tool = fn ($ok) => $ok ? '<span class="badge bg-success">'.__('Available').'</span>' : '<span class="badge bg-secondary">'.__('Not installed').'</span>';
?>

<p><a class="btn btn-sm btn-outline-secondary" href="<?php echo url_for(['module' => 'preservation', 'action' => 'packages']); ?>"><i class="fas fa-arrow-left me-1" aria-hidden="true"></i><?php echo __('Back to packages'); ?></a></p>

<table class="table table-bordered table-striped">
  <caption><?php echo __('Preservation activity and coverage'); ?></caption>
  <thead class="table-light"><tr><th scope="col"><?php echo __('Measure'); ?></th><th scope="col" class="text-end"><?php echo __('Count'); ?></th><th scope="col"><?php echo __('Detail'); ?></th><th scope="col"><?php echo __('Page'); ?></th></tr></thead>
  <tbody>
  <?php foreach ($rows as [$label, $value, $detail, $page]): ?>
    <tr><th scope="row"><?php echo __($label); ?></th><td class="text-end"><?php echo $value; ?></td><td><?php echo esc_entities($detail); ?></td><td><?php echo $page ?? ''; ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>

<table class="table table-bordered w-auto">
  <caption><?php echo __('Preservation tools on this server'); ?></caption>
  <tbody>
    <tr><th scope="row"><?php echo __('Virus scanner (ClamAV)'); ?></th><td><?php echo $tool(!empty($clamAvAvailable)); ?></td></tr>
    <tr><th scope="row"><?php echo __('Format identification (Siegfried)'); ?></th><td><?php echo $tool(!empty($stats['siegfried_available'])); ?></td></tr>
    <?php foreach ($tools as $name => $info): ?>
    <tr><th scope="row"><?php echo esc_entities(ucfirst((string) $name)); ?></th><td><?php echo $tool(is_array($info) ? !empty($info['available']) : (bool) $info); ?></td></tr>
    <?php endforeach; ?>
  </tbody>
</table>
<?php end_slot() ?>
