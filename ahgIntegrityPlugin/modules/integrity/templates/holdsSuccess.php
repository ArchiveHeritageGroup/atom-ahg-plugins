<?php
$holds = $sf_data->getRaw('holds') ?: [];
$filterStatus = $sf_data->getRaw('filterStatus') ?: '';
$releases = $sf_data->getRaw('releases') ?: [];
$userId = (int) $sf_data->getRaw('userId');
$token = (string) $sf_data->getRaw('token');
?>

<main id="content" class="container-xxl py-4">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h1><i class="fas fa-lock me-2"></i><?php echo __('Legal Holds'); ?></h1>
    <div>
      <a href="<?php echo url_for(['module' => 'integrity', 'action' => 'index']); ?>" class="btn btn-outline-secondary btn-sm me-1">
        <i class="fas fa-arrow-left me-1"></i><?php echo __('Dashboard'); ?>
      </a>
      <button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#placeHoldModal">
        <i class="fas fa-plus me-1"></i><?php echo __('Place Hold'); ?>
      </button>
    </div>
  </div>

  <form class="row g-2 mb-3" method="get" action="<?php echo url_for(['module' => 'integrity', 'action' => 'holds']); ?>">
    <div class="col-auto">
      <select name="status" class="form-select form-select-sm" data-ahg-submit-form="1">
        <option value=""><?php echo __('All statuses'); ?></option>
        <option value="active" <?php echo $filterStatus === 'active' ? 'selected' : ''; ?>>active</option>
        <option value="released" <?php echo $filterStatus === 'released' ? 'selected' : ''; ?>>released</option>
      </select>
    </div>
  </form>

  <p class="text-muted small"><?php echo __('A held record, and everything above and below it, cannot be disposed of or deleted on its record pages. Releasing a hold needs a reason and the approval of a second administrator.'); ?></p>

  <div class="card">
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
          <thead class="table-light">
            <tr>
              <th><?php echo __('ID'); ?></th><th><?php echo __('IO ID'); ?></th><th><?php echo __('Reason'); ?></th>
              <th><?php echo __('Placed By'); ?></th><th><?php echo __('Placed At'); ?></th>
              <th><?php echo __('Status'); ?></th><th><?php echo __('Released By'); ?></th><th><?php echo __('Actions'); ?></th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($holds)): ?>
              <tr><td colspan="8" class="text-muted text-center py-3"><?php echo __('No legal holds.'); ?></td></tr>
            <?php else: ?>
              <?php foreach ($holds as $h): ?>
                <tr>
                  <td><?php echo $h->id; ?></td>
                  <td><?php echo $h->information_object_id; ?></td>
                  <td class="text-truncate" data-ahg-style="max-width:300px"><?php echo htmlspecialchars($h->reason); ?></td>
                  <td><?php echo htmlspecialchars($h->placed_by); ?></td>
                  <td><?php echo $h->placed_at; ?></td>
                  <td><span class="badge <?php echo $h->status === 'active' ? 'bg-danger' : 'bg-secondary'; ?>"><?php echo $h->status; ?></span></td>
                  <td><?php echo htmlspecialchars($h->released_by ?? "\xE2\x80\x94"); ?></td>
                  <td>
                    <?php $last = isset($releases[$h->id]) ? $releases[$h->id]->first() : null; ?>
                    <?php if ($h->status === 'active' && $last && 'pending' === $last->status): ?>
                      <div class="small mb-1"><?php echo __('Release requested by %1% on %2%: %3%', ['%1%' => htmlspecialchars($last->requested_by), '%2%' => $last->requested_at, '%3%' => htmlspecialchars($last->reason)]); ?></div>
                      <?php if ((int) $last->requested_by_id !== $userId): ?>
                        <button type="button" class="btn btn-sm btn-warning" data-hold="<?php echo $h->id; ?>" data-release="<?php echo $last->id; ?>" data-decision="approve"><?php echo __('Approve release'); ?></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-hold="<?php echo $h->id; ?>" data-release="<?php echo $last->id; ?>" data-decision="refuse"><?php echo __('Refuse'); ?></button>
                      <?php else: ?>
                        <div class="small text-muted mb-1"><?php echo __('Waiting for another administrator'); ?></div>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-hold="<?php echo $h->id; ?>" data-release="<?php echo $last->id; ?>" data-decision="refuse"><?php echo __('Withdraw'); ?></button>
                      <?php endif; ?>
                    <?php elseif ($h->status === 'active'): ?>
                      <?php if ($last): ?><div class="small text-muted mb-1"><?php echo __('Last request %1% by %2%', ['%1%' => $last->status, '%2%' => htmlspecialchars($last->decided_by ?? '')]); ?></div><?php endif; ?>
                      <button type="button" class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#releaseHoldModal" data-hold-id="<?php echo $h->id; ?>"><i class="fas fa-unlock me-1" aria-hidden="true"></i><?php echo __('Request release'); ?></button>
                    <?php elseif ($last): ?>
                      <div class="small"><?php echo htmlspecialchars($last->reason); ?></div>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</main>

<div class="modal fade" id="placeHoldModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><?php echo __('Place Legal Hold'); ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label"><?php echo __('Information Object ID'); ?> *</label>
          <input type="number" id="holdIoId" class="form-control" required>
        </div>
        <div class="mb-3">
          <label class="form-label"><?php echo __('Reason'); ?> *</label>
          <textarea id="holdReason" class="form-control" rows="3" required></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?php echo __('Cancel'); ?></button>
        <button type="button" class="btn btn-danger" id="btnPlaceHold"><?php echo __('Place Hold'); ?></button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="releaseHoldModal" tabindex="-1" aria-labelledby="releaseHoldTitle">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="releaseHoldTitle"><?php echo __('Request release of a hold'); ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo __('Close'); ?>"></button>
      </div>
      <div class="modal-body">
        <label class="form-label" for="releaseReason"><?php echo __('Reason'); ?> *</label>
        <textarea id="releaseReason" class="form-control" rows="3" required></textarea>
        <p class="form-text"><?php echo __('The hold stays in force until another administrator approves.'); ?></p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?php echo __('Cancel'); ?></button>
        <button type="button" class="btn btn-warning" id="btnRequestRelease"><?php echo __('Send request'); ?></button>
      </div>
    </div>
  </div>
</div>

<script <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>>
var holdToken = <?php echo json_encode($token, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
var placeUrl = <?php echo json_encode(url_for('@integrity_api_hold_place'), JSON_HEX_TAG); ?>;
var releaseUrl = <?php echo json_encode(url_for('@integrity_api_hold_release?id=0'), JSON_HEX_TAG); ?>;
function holdPost(url, data) {
  fetch(url, {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-TOKEN': holdToken },
    body: new URLSearchParams(data).toString()
  }).then(function(r) { return r.json(); }).then(function(d) {
    if (d.success) { location.reload(); } else { alert(d.error || 'Failed'); }
  }).catch(function() { alert('Failed. Reload the page and try again.'); });
}
function holdReleaseUrl(id) { return releaseUrl.replace('/hold/0/', '/hold/' + id + '/'); }
document.getElementById('btnPlaceHold').addEventListener('click', function() {
  var ioId = document.getElementById('holdIoId').value;
  var reason = document.getElementById('holdReason').value;
  if (!ioId || !reason) { alert('Both fields required'); return; }
  holdPost(placeUrl, { information_object_id: ioId, reason: reason });
});
var releaseId = null;
document.getElementById('releaseHoldModal').addEventListener('show.bs.modal', function(e) {
  releaseId = e.relatedTarget.getAttribute('data-hold-id');
  document.getElementById('releaseReason').value = '';
});
document.getElementById('btnRequestRelease').addEventListener('click', function() {
  var reason = document.getElementById('releaseReason').value.trim();
  if (!reason) { alert('A reason is required'); return; }
  holdPost(holdReleaseUrl(releaseId), { reason: reason });
});
document.querySelectorAll('[data-decision]').forEach(function(btn) {
  btn.addEventListener('click', function() {
    if (!confirm(this.textContent.trim() + '?')) return;
    holdPost(holdReleaseUrl(this.getAttribute('data-hold')), { release_id: this.getAttribute('data-release'), decision: this.getAttribute('data-decision') });
  });
});
</script>
