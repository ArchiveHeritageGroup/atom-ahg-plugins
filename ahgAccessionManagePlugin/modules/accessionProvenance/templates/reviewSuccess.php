<?php decorate_with('layout_1col'); ?>
<?php
$resource = $sf_data->getRaw('resource');
$p = $sf_data->getRaw('proposals');
$history = $sf_data->getRaw('history');
$installed = $sf_data->getRaw('installed');
$esc = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$block = fn ($v) => nl2br($esc($v));
$title = $resource->getTitle(['cultureFallback' => true]) ?: $resource->slug;
$labels = [
    'archival_history' => __('Archival history'),
    'acquisition' => __('Immediate source of acquisition or transfer'),
];
$states = [
    'pending' => ['bg-warning text-dark', __('Proposal - not yet reviewed')],
    'decided' => ['bg-success', __('Reviewed')],
    'outdated' => ['bg-danger', __('Accession changed since review - may be out of date')],
    'none' => ['bg-secondary', __('Nothing to propose')],
];
$decisionLabels = ['accepted' => __('Accepted'), 'edited' => __('Edited'), 'declined' => __('Declined')];
$withheld = array_sum(array_column($p['accessions'], 'withheld'));
?>

<?php slot('title'); ?>
  <h1><?php echo __('Provenance from accessions'); ?>
    <small class="text-muted fs-5"><?php echo $esc($title); ?></small></h1>
<?php end_slot(); ?>

<?php slot('before-content'); ?>
  <nav aria-label="<?php echo __('Breadcrumb'); ?>" class="mb-3">
    <ol class="breadcrumb">
      <li class="breadcrumb-item"><a href="<?php echo url_for(['module' => 'informationobject', 'slug' => $resource->slug]); ?>"><?php echo $esc($title); ?></a></li>
      <li class="breadcrumb-item active" aria-current="page"><?php echo __('Provenance review'); ?></li>
    </ol>
  </nav>
<?php end_slot(); ?>

<?php if (!$installed): ?>
  <div class="alert alert-warning"><?php echo __('Provenance review is not installed on this site yet. Ask an administrator to run the plugin installer.'); ?></div>
<?php endif; ?>

<?php if ([] === $p['accessions']): ?>
  <div class="alert alert-info"><?php echo __('This description is not linked to an accession, so there is nothing to propose.'); ?></div>
<?php else: ?>
  <p><?php echo __('These proposals come from the accession records linked to this description. Nothing is written to the description until you accept, edit or decline each one.'); ?></p>
  <ul>
    <?php foreach ($p['accessions'] as $a): ?>
      <li><a href="<?php echo url_for('@accession_view_override?slug='.$a['slug']); ?>"><?php echo $esc($a['identifier']); ?></a>
        <?php if ($a['title']): ?> - <?php echo $esc($a['title']); ?><?php endif; ?></li>
    <?php endforeach; ?>
  </ul>
  <?php if ($withheld > 0): ?>
    <div class="alert alert-secondary"><?php echo __('%1% source(s) marked confidential on the accession are left out of the proposal.', ['%1%' => (int) $withheld]); ?></div>
  <?php endif; ?>

  <?php foreach ($p['fields'] as $field => $f): ?>
    <?php [$badgeClass, $badgeText] = $states[$f['state']]; ?>
    <section class="card mb-4" aria-labelledby="prov-<?php echo $esc($field); ?>">
      <div class="card-header d-flex justify-content-between align-items-center">
        <h2 class="h5 mb-0" id="prov-<?php echo $esc($field); ?>">ISAD(G) <?php echo $esc($f['element']); ?> <?php echo $labels[$field]; ?></h2>
        <span class="badge <?php echo $badgeClass; ?>"><?php echo $badgeText; ?></span>
      </div>
      <div class="card-body">
        <h3 class="h6"><?php echo __('In the description now'); ?></h3>
        <div class="border rounded p-2 mb-3 bg-light"><?php echo '' === $f['current'] ? '<em>'.__('Empty').'</em>' : $block($f['current']); ?></div>

        <?php if (null !== $f['decision']): ?>
          <?php $d = $f['decision']; ?>
          <p class="small text-muted"><?php echo __('%1% by %2% on %3%.', [
              '%1%' => $decisionLabels[$d->decision] ?? $esc($d->decision),
              '%2%' => $esc($d->reviewer_name ?: __('unknown')),
              '%3%' => $esc($d->decided_at),
          ]); ?></p>
        <?php endif; ?>

        <?php if ('' !== $f['proposed'] && 'decided' !== $f['state']): ?>
          <?php if ('outdated' === $f['state']): ?>
            <div class="alert alert-warning"><?php echo __('The accession has changed since this was reviewed. The description has not been changed. Compare the new proposal below and decide again if needed.'); ?></div>
          <?php endif; ?>
          <?php if ($f['matches_current']): ?>
            <div class="alert alert-info"><?php echo __('The description already holds this text word for word (AtoM copies the accession custodial history when it creates a description from an accession), but it has not been reviewed. Declining empties the field.'); ?></div>
          <?php endif; ?>
          <form method="post" action="<?php echo url_for('@accession_provenance_review?slug='.$resource->slug); ?>">
            <input type="hidden" name="_ahg_csrf_token" value="<?php echo $esc(\AtomFramework\Services\CsrfService::generateToken()); ?>">
            <input type="hidden" name="field" value="<?php echo $esc($field); ?>">
            <label class="form-label fw-bold" for="text-<?php echo $esc($field); ?>"><?php echo __('Proposal (edit before accepting if needed)'); ?></label>
            <textarea class="form-control mb-2" rows="5" name="text" id="text-<?php echo $esc($field); ?>"><?php echo $esc($f['proposed']); ?></textarea>
            <button type="submit" name="op" value="accept" class="btn btn-success"<?php echo $installed ? '' : ' disabled'; ?>><?php echo __('Accept'); ?></button>
            <button type="submit" name="op" value="decline" class="btn btn-outline-danger"<?php echo $installed ? '' : ' disabled'; ?>><?php echo __('Decline'); ?></button>
          </form>
        <?php elseif ('decided' === $f['state']): ?>
          <details>
            <summary><?php echo __('Proposal that was reviewed'); ?></summary>
            <div class="border rounded p-2 mt-2"><?php echo $block($f['proposed']); ?></div>
          </details>
        <?php endif; ?>
      </div>
    </section>
  <?php endforeach; ?>
<?php endif; ?>

<?php if ([] !== $history): ?>
  <h2 class="h5"><?php echo __('Decisions'); ?></h2>
  <table class="table table-sm table-bordered">
    <thead><tr>
      <th scope="col"><?php echo __('When'); ?></th>
      <th scope="col"><?php echo __('Field'); ?></th>
      <th scope="col"><?php echo __('Decision'); ?></th>
      <th scope="col"><?php echo __('Reviewer'); ?></th>
      <th scope="col"><?php echo __('Text written'); ?></th>
    </tr></thead>
    <tbody>
      <?php foreach ($history as $h): ?>
        <tr>
          <td><?php echo $esc($h->decided_at); ?></td>
          <td><?php echo $esc(\AhgAccessionManage\Services\ProvenanceProposalService::FIELDS[$h->field] ?? ''); ?> <?php echo $labels[$h->field] ?? $esc($h->field); ?></td>
          <td><?php echo $decisionLabels[$h->decision] ?? $esc($h->decision); ?></td>
          <td><?php echo $esc($h->reviewer_name); ?></td>
          <td><?php echo null === $h->final_text ? '<em>'.__('None').'</em>' : $block($h->final_text); ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
