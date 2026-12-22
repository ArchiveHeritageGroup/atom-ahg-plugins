<?php
use AhgPortableExportPlugin\Services\Release\PortableReleaseService as PRS;

$s = sfOutputEscaper::unescape($seriesRow);
$r = sfOutputEscaper::unescape($release);
$changes = sfOutputEscaper::unescape($changes);
$versions = sfOutputEscaper::unescape($versions);
$n = (int) $r->version_number;
$fileUrl = function ($f) use ($s, $n) { return url_for('@portable_release_file?key='.$s->series_key.'&version=v'.$n.'&file='.$f); };
$ref = function ($x) { return '#'.(int) $x['id'].($x['identifier'] ? ' ('.esc_entities($x['identifier']).')' : ''); };
?>
<div class="container py-4">
  <h1 class="h3"><?php echo esc_entities($s->title) ?> <span class="text-muted">v<?php echo $n ?></span></h1>
  <?php if ($n < $newest): ?>
    <div class="alert alert-info"><?php echo __('A newer version exists.') ?> <a href="<?php echo url_for('@portable_release_landing?key='.$s->series_key.'&version=v'.(int) $newest) ?>"><?php echo __('Go to v%1%', ['%1%' => (int) $newest]) ?></a></div>
  <?php endif; ?>
  <?php if ($withheld): ?>
    <div class="alert alert-warning"><?php echo __('This version is withheld pending review. Its citation remains valid, but the package and change list are not available.') ?></div>
  <?php endif; ?>
  <?php if ($s->description): ?><p><?php echo esc_entities($s->description) ?></p><?php endif; ?>

  <dl class="row">
    <dt class="col-sm-3"><?php echo __('Cite as') ?></dt><dd class="col-sm-9"><?php echo esc_entities($s->creator_name.' ('.date('Y', strtotime((string) ($r->released_at ?: $r->approved_at))).'). '.$s->title.' (v'.$n.'). '.$s->publisher.'. https://doi.org/'.$r->version_doi) ?></dd>
    <dt class="col-sm-3"><?php echo __('Version DOI') ?></dt><dd class="col-sm-9"><a href="https://doi.org/<?php echo esc_entities($r->version_doi) ?>"><?php echo esc_entities($r->version_doi) ?></a></dd>
    <dt class="col-sm-3"><?php echo __('Concept DOI (newest version)') ?></dt><dd class="col-sm-9"><a href="https://doi.org/<?php echo esc_entities($s->concept_doi) ?>"><?php echo esc_entities($s->concept_doi) ?></a></dd>
    <?php if ($r->released_at): ?><dt class="col-sm-3"><?php echo __('Released') ?></dt><dd class="col-sm-9"><?php echo esc_entities(substr($r->released_at, 0, 10)) ?></dd><?php endif; ?>
    <dt class="col-sm-3"><?php echo __('Records') ?></dt><dd class="col-sm-9"><?php echo number_format((int) $r->record_count) ?></dd>
    <?php if ($s->license): ?><dt class="col-sm-3"><?php echo __('Licence') ?></dt><dd class="col-sm-9"><?php echo esc_entities($s->license) ?></dd><?php endif; ?>
    <dt class="col-sm-3">SHA-256</dt><dd class="col-sm-9 text-break"><code><?php echo esc_entities($r->package_sha256) ?></code></dd>
  </dl>

  <?php if (!$withheld): ?>
    <p>
      <a class="btn atom-btn-white" href="<?php echo $fileUrl('package') ?>"><i class="bi bi-download me-1" aria-hidden="true"></i><?php echo __('Download package') ?> (<?php echo number_format($r->package_bytes / 1048576, 1) ?> MB)</a>
      <a class="btn atom-btn-white" href="<?php echo $fileUrl('manifest') ?>"><?php echo __('Manifest') ?></a>
      <?php if ($changes['changelog_available']): ?><a class="btn atom-btn-white" href="<?php echo $fileUrl('changelog') ?>"><?php echo __('Changelog') ?></a><?php endif; ?>
    </p>

    <h2 class="h5 mt-4"><?php echo __('What changed in this version') ?></h2>
    <?php if ($r->release_notes): ?><p><?php echo nl2br(esc_entities($r->release_notes)) ?></p><?php endif; ?>
    <?php if (!empty($changes['first_release'])): ?>
      <p><?php echo __('First release.') ?></p>
    <?php else: ?>
      <p><?php echo __('Added: %1%. Withdrawn: %2%. Changed: %3%.', ['%1%' => count($changes['added'] ?? []), '%2%' => count($changes['removed'] ?? []) + (int) $changes['removed_unlisted'], '%3%' => count($changes['changed'] ?? [])]) ?></p>
      <?php if (!empty($changes['removed'])): ?>
        <h3 class="h6"><?php echo __('Withdrawn records') ?></h3>
        <ul><?php foreach (array_slice($changes['removed'], 0, 50) as $x): ?><li><?php echo $ref($x) ?></li><?php endforeach; ?></ul>
      <?php endif; ?>
      <?php if ($changes['removed_unlisted'] > 0): ?><p class="text-muted"><?php echo __('Withdrawn records not listed: %1%.', ['%1%' => (int) $changes['removed_unlisted']]) ?></p><?php endif; ?>
      <?php if (!empty($changes['changed'])): ?>
        <h3 class="h6"><?php echo __('Changed records') ?></h3>
        <ul><?php foreach (array_slice($changes['changed'], 0, 50) as $x): ?><li><?php echo $ref($x) ?>: <?php echo esc_entities(implode(', ', $x['fields'])) ?></li><?php endforeach; ?></ul>
      <?php endif; ?>
      <?php if (count($changes['removed'] ?? []) > 50 || count($changes['changed'] ?? []) > 50): ?><p class="text-muted"><?php echo __('The changelog file has the complete list.') ?></p><?php endif; ?>
    <?php endif; ?>
    <?php if (!empty($changes['corrections'])): ?>
      <h3 class="h6"><?php echo __('Corrections') ?></h3>
      <ul><?php foreach ($changes['corrections'] as $c): ?>
        <li><strong><?php echo __(PRS::CORRECTION_TYPES[$c['type']] ?? $c['type']) ?></strong><?php echo $c['record_ref'] ? ' - '.esc_entities($c['record_ref']) : '' ?><?php echo $c['field'] ? ' - '.esc_entities($c['field']) : '' ?><?php if ('' !== (string) ($c['old_value'] ?? '') || '' !== (string) ($c['new_value'] ?? '')): ?>: <?php echo __('was') ?> "<?php echo esc_entities($c['old_value']) ?>", <?php echo __('now') ?> "<?php echo esc_entities($c['new_value']) ?>"<?php endif; ?>. <?php echo esc_entities($c['reason']) ?></li>
      <?php endforeach; ?></ul>
    <?php endif; ?>
  <?php endif; ?>

  <?php if (count($versions) > 1): ?>
    <h2 class="h5 mt-4"><?php echo __('All versions') ?></h2>
    <ul><?php foreach ($versions as $v): ?><li><a href="<?php echo url_for('@portable_release_landing?key='.$s->series_key.'&version=v'.(int) $v->version_number) ?>">v<?php echo (int) $v->version_number ?></a> - <?php echo esc_entities($v->version_doi) ?></li><?php endforeach; ?></ul>
  <?php endif; ?>
</div>
