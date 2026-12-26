<?php
/**
 * Provenance from accessions (#259), on the description view page, loaded via
 * extension.json display_panels. Editors and administrators only; shows
 * nothing when the description has no linked accession with something to
 * propose.
 *
 * Available: $resource (QubitInformationObject).
 */
$objectId = isset($resource->id) ? (int) $resource->id : 0;
$user = sfContext::getInstance()->getUser();
if ($objectId <= 1 || !$user->isAuthenticated() || !$user->hasCredential(['editor', 'administrator'], false)) {
    return;
}

try {
    require_once dirname(__DIR__, 2).'/lib/Services/ProvenanceProposalService.php';
    $provSvc = new \AhgAccessionManage\Services\ProvenanceProposalService($user->getCulture());
    $prov = $provSvc->proposals($objectId);
} catch (\Throwable $e) {
    error_log('ahgAccessionManagePlugin provenance panel: '.$e->getMessage());

    return;
}

$provFields = array_filter($prov['fields'], fn ($f) => 'none' !== $f['state']);
if ([] === $prov['accessions'] || [] === $provFields) {
    return;
}

$provLabels = [
    'archival_history' => __('Archival history'),
    'acquisition' => __('Immediate source of acquisition or transfer'),
];
$provStates = [
    'pending' => ['bg-warning text-dark', __('Proposal - not yet reviewed')],
    'decided' => ['bg-success', __('Reviewed')],
    'outdated' => ['bg-danger', __('Accession changed - may be out of date')],
];
?>
<section class="card mb-3" aria-labelledby="provenance-panel-heading">
  <div class="card-header"><h2 class="h6 mb-0" id="provenance-panel-heading"><?php echo __('Provenance from accessions'); ?></h2></div>
  <div class="card-body">
    <ul class="list-unstyled mb-2">
      <?php foreach ($provFields as $field => $f): ?>
        <li>ISAD(G) <?php echo htmlspecialchars($f['element'], ENT_QUOTES, 'UTF-8'); ?> <?php echo $provLabels[$field]; ?>:
          <span class="badge <?php echo $provStates[$f['state']][0]; ?>"><?php echo $provStates[$f['state']][1]; ?></span></li>
      <?php endforeach; ?>
    </ul>
    <a class="btn btn-sm btn-outline-primary" href="<?php echo url_for('@accession_provenance_review?slug='.$resource->slug); ?>"><?php echo __('Review provenance proposals'); ?></a>
  </div>
</section>
