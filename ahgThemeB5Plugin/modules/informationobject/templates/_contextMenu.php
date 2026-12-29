<?php if ($sf_user->getAttribute('search-realm') && sfConfig::get('app_enable_institutional_scoping')) { ?>
  <?php include_component('repository', 'holdingsInstitution', ['resource' => QubitRepository::getById($sf_user->getAttribute('search-realm'))]); ?>
<?php } else { ?>
  <?php echo get_component('repository', 'logo'); ?>
<?php } ?>
<?php // #252: ahgDisplayPlugin's tree drops embargoed, classified, donor-restricted, ICIP and ODRL records as well as drafts; base's drops drafts only. ?>
<?php echo in_array('ahgDisplayPlugin', sfContext::getInstance()->getConfiguration()->getPlugins(), true)
    ? get_component('treeview', 'view')
    : get_component('informationobject', 'treeView'); ?>
<?php echo get_component('menu', 'staticPagesMenu'); ?>
<?php
// Check if a plugin is enabled
if (!function_exists('isPluginActive')) {
    function isPluginActive($pluginName) {
        static $plugins = null;
        if ($plugins === null) {
            try {
                $pluginNames = \Illuminate\Database\Capsule\Manager::table('atom_plugin')
                    ->where('is_enabled', 1)
                    ->pluck('name')
                    ->toArray();
                $plugins = array_flip($pluginNames);
            } catch (Exception $e) {
                $plugins = [];
            }
        }
        return isset($plugins[$pluginName]);
    }
}

// Museum/CCO specific links for authenticated users
if (isset($resource)) {
  // Get raw resource to bypass sfOutputEscaperObjectDecorator (instanceof fails on wrapped objects)
  $rawResource = isset($sf_data) ? $sf_data->getRaw('resource') : $resource;
  $resourceSlug = null;
  if ($rawResource instanceof QubitInformationObject) {
    $resourceSlug = $rawResource->slug;
  } elseif (is_object($rawResource) && property_exists($rawResource, 'slug')) {
    $resourceSlug = $rawResource->slug;
  } elseif (is_object($resource) && method_exists($resource, '__call')) {
    // Fallback for escaped objects - access slug via method call
    try { $resourceSlug = $resource->slug; } catch (Exception $e) {
        \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);}
  }
  
  // Check which plugins are enabled
  $hasCco = isPluginActive('ahgProvenancePlugin');
  $hasCondition = isPluginActive('ahgConditionPlugin');
  $hasSpectrum = isPluginActive('ahgSpectrumPlugin');
  $hasGrap = isPluginActive('ahgHeritageAccountingPlugin');
  $hasOais = isPluginActive('ahgPreservationPlugin');
  $hasResearch = isPluginActive('ahgResearchPlugin');
  $hasDisplay = isPluginActive('ahgDisplayPlugin');
  $hasHeritage = isPluginActive('ahgHeritagePlugin');
  $hasAudit = isPluginActive('ahgAuditTrailPlugin');
  $hasAiCondition = isPluginActive('ahgAiConditionPlugin');
  $isAdminUser = $sf_user->hasCredential('administrator');

  // Only show section if user is authenticated and at least one plugin is enabled
  if ($sf_user->isAuthenticated() && $resourceSlug && ($hasCco || $hasCondition || $hasSpectrum || $hasGrap || $hasOais || $hasResearch || $hasDisplay || $hasHeritage || $hasAudit || $hasAiCondition)) {
?>
<?php // The marker class is what stops ahgProvenancePlugin's injector adding a
      // SECOND Collections Management block. Its guard looks for
      // 'ahg-collections-management' in the response; the theme rendered the same
      // block without it, so the injector could not tell it was already there and
      // Provenance appeared twice. ?>
<section class="sidebar-widget ahg-collections-management">
  <h2 class="h4"><?php echo __('Collections Management'); ?></h2>
  <ul class="list-unstyled">
    <?php if ($hasCco): ?>
    <li><a href="<?php echo url_for(['module' => 'provenance', 'action' => 'view', 'slug' => $resourceSlug]); ?>"><i class="fas fa-sitemap fa-fw me-2"></i><?php echo __('Provenance'); ?></a></li>
    <?php endif; ?>
    <?php if ($hasCondition): ?>
    <li><a href="<?php echo url_for('@condition_check_by_slug?slug=' . $resourceSlug); ?>"><i class="fas fa-clipboard-check fa-fw me-2"></i><?php echo __('Condition assessment'); ?></a></li>
    <?php endif; ?>
    <?php if ($hasAiCondition): ?>
    <li><a href="<?php echo url_for('@ai_condition_history?slug=' . $resourceSlug); ?>"><i class="fas fa-robot fa-fw me-2"></i><?php echo __('AI condition history'); ?></a></li>
    <?php endif; ?>
    <?php if ($hasSpectrum): ?>
    <li><a href="<?php echo url_for('@spectrum_index?slug=' . $resourceSlug); ?>"><i class="fas fa-tasks fa-fw me-2"></i><?php echo __('Collections Procedures data'); ?></a></li>
    <li><a href="<?php echo url_for('@spectrum_condition_report?slug=' . $resourceSlug); ?>"><i class="fas fa-file-medical fa-fw me-2"></i><?php echo __('Condition report'); ?></a></li>
    <li><a href="<?php echo url_for('@spectrum_security_compliance?slug=' . $resourceSlug); ?>"><i class="fas fa-shield-alt fa-fw me-2"></i><?php echo __('Security compliance'); ?></a></li>
    <?php endif; ?>
    <?php if ($hasHeritage): ?>
    <li><a href="<?php echo url_for('@heritage_contribute?slug=' . $resourceSlug); ?>"><i class="fas fa-hand-holding-heart fa-fw me-2"></i><?php echo __('Contribute knowledge'); ?></a></li>
    <li><a href="<?php echo url_for('@heritage_request_access?slug=' . $resourceSlug); ?>"><i class="fas fa-key fa-fw me-2"></i><?php echo __('Request access'); ?></a></li>
    <?php endif; ?>
    <?php if ($hasAudit && $isAdminUser): ?>
    <li><a href="<?php echo url_for('@auditTrail_entityHistory?entity_type=QubitInformationObject&entity_id=' . (int) $rawResource->id); ?>"><i class="fas fa-history fa-fw me-2"></i><?php echo __('Change history'); ?></a></li>
    <?php endif; ?>
    <?php // AI-extracted text waiting for review on this record (IIIF plugin, admin only).
      $aiDrafts = 0;
      if ($isAdminUser && isPluginActive('ahgIiifPlugin')) {
          try {
              $aiDrafts = \Illuminate\Database\Capsule\Manager::table('iiif_ai_extract')->where('object_id', (int) $rawResource->id)->where('status', 'draft')->count();
          } catch (Exception $e) {
              \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
          }
      } ?>
    <?php if ($aiDrafts > 0): ?>
    <li><a href="<?php echo url_for('@iiif_ai_extract_review?id=' . (int) $rawResource->id); ?>"><i class="fas fa-spell-check fa-fw me-2"></i><?php echo __('Review AI extraction'); ?> <span class="badge bg-warning text-dark rounded-pill ms-1"><?php echo $aiDrafts; ?></span></a></li>
    <?php endif; ?>
    <?php if ($hasGrap): ?>
    <?php // Route via the record rather than straight to the add form: the action
          // shows the existing asset, or lists them where there is more than one,
          // and only offers creation when the record has none. ?>
    <li><a href="/heritage/object/<?php echo $resource->slug; ?>"><i class="fas fa-landmark fa-fw me-2"></i><?php echo __('Heritage Assets'); ?></a></li>
    <?php endif; ?>
    <?php if ($hasOais): ?>
    <li><a href="/admin/preservation/packages/?object_id=<?php echo $resource->id; ?>"><i class="fas fa-archive fa-fw me-2"></i><?php echo __('Preservation Packages'); ?></a></li>
    <?php endif; ?>
    <?php if ($hasResearch): ?>
    <li><a href="<?php echo url_for(['module' => 'research', 'action' => 'cite', 'slug' => $resourceSlug]); ?>"><i class="fas fa-quote-right fa-fw me-2"></i><?php echo __('Cite this Record'); ?></a></li>
    <?php // Approved researchers can collect and request the record from here; the
          // research plugin's partials check approval again before acting. ?>
    <?php if ($sf_user->isAuthenticated() && \Illuminate\Database\Capsule\Manager::table('research_researcher')->where('user_id', $sf_user->getAttribute('user_id'))->where('status', 'approved')->exists()): ?>
    <li class="mt-2"><?php include_partial('research/addToCollectionButton', ['objectId' => $resource->id]); ?></li>
    <li><?php include_partial('research/requestButton', ['objectId' => $resource->id]); ?></li>
    <?php endif; ?>
    <?php endif; ?>
  </ul>
</section>
<?php
  }
}
?>
<!-- EXTENDED RIGHTS CONTEXT MENU (Only if plugin enabled) -->

<style <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>>
.ctx-hidden { display: none; }
.ctx-zone-scroll { max-height: 250px; overflow-y: auto; }
.ctx-prewrap { white-space: pre-wrap; }
</style>
<!-- AI Tools Section (NER, Summarize, Translate, Handwriting) -->
<?php if (isset($resource) && $sf_user->isAuthenticated() && isPluginActive('ahgAIPlugin')): ?>
<?php
  // Check for PDF and approved entities for PDF overlay feature
  $hasPdfForOverlay = false;
  $approvedEntityCount = 0;
  try {
      $hasPdfForOverlay = Illuminate\Database\Capsule\Manager::table('digital_object')
          ->where('object_id', $resource->id)
          ->where('mime_type', 'LIKE', '%pdf%')
          ->exists();
      $approvedEntityCount = Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
          ->where('object_id', $resource->id)
          ->whereIn('status', ['approved', 'linked'])
          ->count();
  } catch (Exception $e) {
      \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);}
?>
<section class="sidebar-widget">
  <h2 class="h4"><?php echo __('AI Tools'); ?></h2>
  <ul class="list-unstyled">
    <li>
      <a href="#" id="nerExtractBtn" data-object-id="<?php echo $resource->id; ?>">
        <i class="bi bi-cpu me-1"></i><?php echo __('Extract Entities (NER)'); ?>
      </a>
    </li>
    <?php if ($hasPdfForOverlay && $approvedEntityCount > 0): ?>
    <li>
      <a href="<?php echo url_for(['module' => 'ai', 'action' => 'pdfOverlay', 'id' => $resource->id]); ?>">
        <i class="bi bi-file-earmark-pdf me-1"></i><?php echo __('View PDF Entities'); ?>
        <span class="badge bg-success rounded-pill ms-1"><?php echo $approvedEntityCount; ?></span>
      </a>
    </li>
    <?php endif; ?>
    <li>
      <a href="#" id="aiSummarizeBtn" data-object-id="<?php echo $resource->id; ?>">
        <i class="bi bi-file-text me-1"></i><?php echo __('Generate Summary'); ?>
      </a>
    </li>
    <?php
    $hasDigitalObj = false;
    try { $hasDigitalObj = Illuminate\Database\Capsule\Manager::table('digital_object')->where('object_id', $resource->id)->exists(); } catch (Exception $e) {
        \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);}
    if ($hasDigitalObj): ?>
    <li>
      <a href="#" id="aiDescribeBtn" data-object-id="<?php echo $resource->id; ?>">
        <i class="bi bi-eye me-1"></i><?php echo __('Describe Object/Image'); ?>
      </a>
    </li>
    <?php endif; ?>
    <?php if (isPluginActive('ahgTranslationPlugin')): ?>
    <li><?php include_partial('translation/translateModal', ['objectId' => $resource->id]); ?></li>
    <?php endif; ?>
    <li class="mt-2">
      <a href="/ner/review">
        <i class="bi bi-list-check me-1"></i><?php echo __('Review Dashboard'); ?>
      </a>
    </li>
    <?php /* Handwriting Recognition - commented out for now
    <li class="mt-2" style="list-style:none; margin-left:-1rem;"><span class="fw-semibold text-secondary"><?php echo __('Handwriting Recognition'); ?></span></li>
    <li>
      <a href="#" data-ahg-call="extractHandwriting" data-ahg-types="x,s" data-ahg-a0="<?php echo $resource->id ?>" data-ahg-a1="all" data-ahg-prevent="1">
        <i class="bi bi-pencil me-1"></i><?php echo __('Extract All (HTR)'); ?>
      </a>
    </li>
    <li>
      <a href="#" data-ahg-call="extractHandwriting" data-ahg-types="x,s" data-ahg-a0="<?php echo $resource->id ?>" data-ahg-a1="date" data-ahg-prevent="1">
        <i class="bi bi-calendar-event me-1"></i><?php echo __('Extract Dates'); ?>
      </a>
    </li>
    <li>
      <a href="#" data-ahg-call="extractHandwriting" data-ahg-types="x,s" data-ahg-a0="<?php echo $resource->id ?>" data-ahg-a1="digits" data-ahg-prevent="1">
        <i class="bi bi-123 me-1"></i><?php echo __('Extract Digits'); ?>
      </a>
    </li>
    <li>
      <a href="#" data-ahg-call="extractHandwriting" data-ahg-types="x,s" data-ahg-a0="<?php echo $resource->id ?>" data-ahg-a1="letters" data-ahg-prevent="1">
        <i class="bi bi-alphabet me-1"></i><?php echo __('Extract Letters'); ?>
      </a>
    </li>
    */ ?>
  </ul>
  <div id="summaryResult" class="mt-2 ctx-hidden"></div>
  <div id="describeResult" class="mt-2 ctx-hidden"></div>
  <div id="htrResult" class="mt-2 ctx-hidden"></div>
</section>

<!-- NER Results Modal -->
<div class="modal fade" id="nerModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title"><i class="bi bi-cpu me-2"></i>Extracted Entities</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" id="nerModalBody"></div>
      <div class="modal-footer">
        <span id="nerProcessingTime" class="text-muted small me-auto"></span>
        <a href="/ner/review" class="btn btn-success ctx-hidden" id="nerReviewBtn">Review & Link</a>
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<!-- HTR Results Modal -->
<div class="modal fade" id="htrModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-info text-white">
        <h5 class="modal-title"><i class="bi bi-pencil me-2"></i>Handwriting Recognition (HTR)</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" id="htrModalBody"></div>
      <div class="modal-footer">
        <span id="htrProcessingTime" class="text-muted small me-auto"></span>
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
<script <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>>
// AI, OCR and HTR output and server errors are text: escape before inserting (audit, Dec 2026).
function ctxEsc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); }
function extractEntities(objectId) {
  var modal = new bootstrap.Modal(document.getElementById('nerModal'));
  modal.show();
  document.getElementById('nerModalBody').innerHTML = '<div class="text-center py-4"><div class="spinner-border text-primary"></div><p class="mt-2">Extracting...</p></div>';
  document.getElementById('nerReviewBtn').classList.add('ctx-hidden');

  fetch('/ner/extract/' + objectId, { method: 'POST' })
    .then(function(r) { return r.json(); })
    .then(function(data) {
      if (!data.success) {
        document.getElementById('nerModalBody').innerHTML = '<div class="alert alert-danger">' + ctxEsc(data.error || 'Failed') + '</div>';
        return;
      }
      var html = '';
      var cfg = { PERSON: {icon:'bi-person-fill',color:'primary',label:'People'}, ORG: {icon:'bi-building',color:'success',label:'Organizations'}, GPE: {icon:'bi-geo-alt-fill',color:'info',label:'Places'}, DATE: {icon:'bi-calendar',color:'warning',label:'Dates'} };
      var total = 0;
      for (var type in data.entities) {
        var items = data.entities[type];
        if (items && items.length) {
          total += items.length;
          var c = cfg[type] || {icon:'bi-tag',color:'secondary',label:type};
          html += '<div class="mb-3"><h6 class="text-'+c.color+'"><i class="'+c.icon+' me-1"></i>'+ctxEsc(c.label)+' <span class="badge bg-'+c.color+'">'+items.length+'</span></h6><div class="d-flex flex-wrap gap-2">';
          for (var i=0; i<items.length; i++) { html += '<span class="badge bg-'+c.color+' bg-opacity-75 fs-6 fw-normal">'+ctxEsc(items[i])+'</span>'; }
          html += '</div></div>';
        }
      }
      if (total === 0) { html = '<div class="alert alert-info">No entities found</div>'; }
      else { document.getElementById('nerReviewBtn').classList.remove('ctx-hidden'); }
      document.getElementById('nerModalBody').innerHTML = html;
      document.getElementById('nerProcessingTime').textContent = 'Found ' + total + ' entities in ' + (data.processing_time_ms||0) + 'ms';
    })
    .catch(function(err) {
      document.getElementById('nerModalBody').innerHTML = '<div class="alert alert-danger">Error: ' + err.message + '</div>';
    });
}

function generateSummary(objectId) {
  var btn = document.getElementById('aiSummarizeBtn');
  var resultDiv = document.getElementById('summaryResult');

  btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Generating...';
  resultDiv.classList.add('ctx-hidden');

  fetch('/ner/summarize/' + objectId, { method: 'POST' })
    .then(function(r) { return r.json(); })
    .then(function(data) {
      btn.innerHTML = '<i class="bi bi-file-text me-1"></i>Generate Summary';

      if (!data.success) {
        resultDiv.innerHTML = '<div class="alert alert-danger py-2 small"><i class="bi bi-exclamation-circle me-1"></i>' + ctxEsc(data.error || 'Failed') + '</div>';
        resultDiv.classList.remove('ctx-hidden');
        return;
      }

      var savedMsg = data.saved ? 'Saved to Scope & Content' : 'Generated (not saved)';
      resultDiv.innerHTML = '<div class="alert alert-success py-2 small"><i class="bi bi-check-circle me-1"></i>' + savedMsg + '</div>' +
        '<div class="card"><div class="card-body py-2 small">' + data.summary + '</div></div>' +
        '<button class="btn btn-sm btn-outline-secondary mt-2" id="summaryRefreshBtn"><i class="bi bi-arrow-clockwise me-1"></i>Refresh</button>';
      var rb = document.getElementById('summaryRefreshBtn');
      if (rb) rb.addEventListener('click', function() { location.reload(); });
      resultDiv.classList.remove('ctx-hidden');
    })
    .catch(function(err) {
      btn.innerHTML = '<i class="bi bi-file-text me-1"></i>Generate Summary';
      resultDiv.innerHTML = '<div class="alert alert-danger py-2 small">' + err.message + '</div>';
      resultDiv.classList.remove('ctx-hidden');
    });
}

function describeObject(objectId) {
  var btn = document.getElementById('aiDescribeBtn');
  var resultDiv = document.getElementById('describeResult');

  btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Analysing...';
  resultDiv.classList.add('ctx-hidden');

  fetch('/ai/describe/' + objectId, { method: 'POST' })
    .then(function(r) { return r.json(); })
    .then(function(data) {
      btn.innerHTML = '<i class="bi bi-eye me-1"></i>Describe Object/Image';

      if (!data.success) {
        resultDiv.innerHTML = '<div class="alert alert-danger py-2 small"><i class="bi bi-exclamation-circle me-1"></i>' + ctxEsc(data.error || 'Failed') + '</div>';
        resultDiv.classList.remove('ctx-hidden');
        return;
      }

      resultDiv.innerHTML = '<div class="alert alert-info py-2 small"><i class="bi bi-eye me-1"></i><strong>Visual Description:</strong></div>' +
        '<div class="card"><div class="card-body py-2 small ctx-prewrap">' + data.description + '</div></div>';
      resultDiv.classList.remove('ctx-hidden');
    })
    .catch(function(err) {
      btn.innerHTML = '<i class="bi bi-eye me-1"></i>Describe Object/Image';
      resultDiv.innerHTML = '<div class="alert alert-danger py-2 small">' + err.message + '</div>';
      resultDiv.classList.remove('ctx-hidden');
    });
}

// Attach event listeners (CSP-safe, no inline onclick)
document.addEventListener('DOMContentLoaded', function() {
  var nerBtn = document.getElementById('nerExtractBtn');
  if (nerBtn) {
    nerBtn.addEventListener('click', function(e) {
      e.preventDefault();
      extractEntities(nerBtn.getAttribute('data-object-id'));
    });
  }
  var sumBtn = document.getElementById('aiSummarizeBtn');
  if (sumBtn) {
    sumBtn.addEventListener('click', function(e) {
      e.preventDefault();
      generateSummary(sumBtn.getAttribute('data-object-id'));
    });
  }
  var descBtn = document.getElementById('aiDescribeBtn');
  if (descBtn) {
    descBtn.addEventListener('click', function(e) {
      e.preventDefault();
      describeObject(descBtn.getAttribute('data-object-id'));
    });
  }
  var piiBtn = document.getElementById('piiScanBtn');
  if (piiBtn) {
    piiBtn.addEventListener('click', function(e) {
      e.preventDefault();
      scanForPii(piiBtn.getAttribute('data-object-id'));
    });
  }
});

// Show alert at top of page
function showTopAlert(message, type) {
  type = type || 'danger';
  var wrapper = document.getElementById('wrapper');
  if (!wrapper) wrapper = document.querySelector('.container-xxl');
  if (!wrapper) return;

  // Remove any existing top alerts
  var existing = document.getElementById('js-top-alert');
  if (existing) existing.remove();

  var alertHtml = '<div id="js-top-alert" class="alert alert-' + type + ' alert-dismissible fade show" role="alert">' +
    '<i class="bi bi-exclamation-circle me-2"></i>' + message +
    '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>' +
    '</div>';
  wrapper.insertAdjacentHTML('afterbegin', alertHtml);

  // Scroll to top to show the alert
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

function extractHandwriting(objectId, mode) {
  var modal = new bootstrap.Modal(document.getElementById('htrModal'));
  var modalBody = document.getElementById('htrModalBody');
  var modeLabels = {
    'all': 'Extract All (HTR)',
    'date': 'Extract Dates',
    'digits': 'Extract Digits',
    'letters': 'Extract Letters',
    'stub': 'Test (Stub)'
  };

  modal.show();
  modalBody.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-info"></div><p class="mt-2">' + modeLabels[mode] + '...</p><p class="small text-muted">Using zone detection for better accuracy</p></div>';
  document.getElementById('htrProcessingTime').textContent = '';

  fetch('/ner/htr/' + objectId, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ mode: mode, use_zones: true })
  })
    .then(function(r) { return r.json(); })
    .then(function(data) {
      if (!data.success) {
        modalBody.innerHTML = '<div class="alert alert-danger"><i class="bi bi-exclamation-circle me-2"></i>' + ctxEsc(data.error || 'HTR extraction failed') + '</div>';
        return;
      }

      var html = '';
      var zonesDetected = data.zones_detected || 0;
      var resultCount = data.count || 0;

      // Show zone detection status
      if (data.use_zones && zonesDetected > 0) {
        html += '<div class="alert alert-success"><i class="bi bi-grid-3x3 me-2"></i>Detected ' + zonesDetected + ' text zone(s) - extracted ' + resultCount + ' item(s)</div>';
      } else if (resultCount > 0) {
        html += '<div class="alert alert-success"><i class="bi bi-check-circle me-2"></i>Extracted ' + resultCount + ' item(s)</div>';
      } else {
        html += '<div class="alert alert-warning"><i class="bi bi-exclamation-circle me-2"></i>No text detected</div>';
      }

      // Show zone details if available
      if (data.zones && data.zones.length > 0) {
        html += '<div class="mb-3">';
        html += '<h6 class="text-info"><i class="bi bi-bounding-box me-1"></i>Detected Zones:</h6>';
        html += '<div class="border rounded p-2 bg-light ctx-zone-scroll">';
        html += '<table class="table table-sm table-striped mb-0">';
        html += '<thead><tr><th>#</th><th>Text</th><th>Position</th></tr></thead><tbody>';
        for (var i = 0; i < data.zones.length; i++) {
          var zone = data.zones[i];
          var bbox = zone.bbox || {};
          html += '<tr>';
          html += '<td><span class="badge bg-secondary">' + (zone.zone_id + 1) + '</span></td>';
          html += '<td><strong>' + ctxEsc(zone.text || 'N/A') + '</strong></td>';
          html += '<td class="small text-muted">x:' + (bbox.x || 0) + ' y:' + (bbox.y || 0) + ' ' + (bbox.w || 0) + 'x' + (bbox.h || 0) + '</td>';
          html += '</tr>';
        }
        html += '</tbody></table></div></div>';
      }

      // Show combined results as badges
      if (data.results && data.results.length > 0) {
        html += '<div class="mb-3">';
        html += '<h6 class="text-primary"><i class="bi bi-list-ul me-1"></i>Extracted Text:</h6>';
        html += '<div class="d-flex flex-wrap gap-2">';
        for (var j = 0; j < data.results.length; j++) {
          html += '<span class="badge bg-info bg-opacity-75 fs-6 fw-normal">' + data.results[j] + '</span>';
        }
        html += '</div></div>';
      }

      // Show full combined text
      if (data.text) {
        html += '<div class="mb-3">';
        html += '<h6 class="text-secondary"><i class="bi bi-file-text me-1"></i>Combined Text:</h6>';
        html += '<div class="border rounded p-2 bg-light"><pre class="mb-0 ctx-prewrap">' + ctxEsc(data.text) + '</pre></div>';
        html += '</div>';
      }

      // Show image path for debugging
      if (data.image_path) {
        html += '<div class="small text-muted"><i class="bi bi-image me-1"></i><strong>Image:</strong> ' + data.image_path + '</div>';
      }

      modalBody.innerHTML = html;

      var timeInfo = 'Processed in ' + (data.processing_time_ms || 0) + 'ms';
      if (data.use_zones) timeInfo += ' (zone detection enabled)';
      document.getElementById('htrProcessingTime').textContent = timeInfo;
    })
    .catch(function(err) {
      modalBody.innerHTML = '<div class="alert alert-danger"><i class="bi bi-exclamation-circle me-2"></i>' + (err.message || 'HTR extraction failed') + '</div>';
    });
}

function scanForPii(objectId) {
  var btn = document.getElementById('piiScanBtn');
  var resultDiv = document.getElementById('piiResult');

  btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Scanning...';
  resultDiv.classList.add('ctx-hidden');

  // Use NER extract endpoint - PII entities are PERSON type
  fetch('/ner/extract/' + objectId, { method: 'POST' })
    .then(function(r) { return r.json(); })
    .then(function(data) {
      btn.innerHTML = '<i class="bi bi-shield-exclamation me-1"></i>Scan for PII';

      if (!data.success) {
        resultDiv.innerHTML = '<div class="alert alert-danger py-2 small">' + ctxEsc(data.error || 'Scan failed') + '</div>';
        resultDiv.classList.remove('ctx-hidden');
        return;
      }

      // Check for PII-relevant entities (PERSON, EMAIL, PHONE, ID numbers)
      var piiTypes = ['PERSON', 'EMAIL', 'PHONE', 'CARDINAL', 'NORP'];
      var piiFound = [];
      var piiCount = 0;

      for (var type in data.entities) {
        if (piiTypes.indexOf(type) !== -1 && data.entities[type] && data.entities[type].length > 0) {
          piiCount += data.entities[type].length;
          piiFound.push({type: type, items: data.entities[type]});
        }
      }

      if (piiCount === 0) {
        resultDiv.innerHTML = '<div class="alert alert-success py-2 small"><i class="bi bi-check-circle me-1"></i>No PII detected</div>';
      } else {
        var html = '<div class="alert alert-warning py-2 small"><i class="bi bi-exclamation-triangle me-1"></i><strong>' + piiCount + ' potential PII items found</strong></div>';
        html += '<div class="small">';
        for (var i = 0; i < piiFound.length; i++) {
          html += '<div class="mb-1"><strong>' + piiFound[i].type + ':</strong> ';
          html += piiFound[i].items.slice(0, 5).join(', ');
          if (piiFound[i].items.length > 5) html += '...';
          html += '</div>';
        }
        html += '</div>';
        html += '<a href="/admin/privacy/redaction/' + objectId + '" class="btn btn-sm btn-warning mt-2"><i class="bi bi-eraser me-1"></i>Review & Redact</a>';
        resultDiv.innerHTML = html;
      }
      resultDiv.classList.remove('ctx-hidden');
    })
    .catch(function(err) {
      btn.innerHTML = '<i class="bi bi-shield-exclamation me-1"></i>Scan for PII';
      resultDiv.innerHTML = '<div class="alert alert-danger py-2 small">' + err.message + '</div>';
      resultDiv.classList.remove('ctx-hidden');
    });
}

</script>
<?php endif; ?>

<!-- Privacy & PII Section -->
<?php if (isset($resource) && $sf_user->isAuthenticated() && isPluginActive('ahgPrivacyPlugin')): ?>
<section class="sidebar-widget">
  <h2 class="h4"><?php echo __('Privacy & PII'); ?></h2>
  <ul class="list-unstyled">
    <?php // "Scan for PII" runs AI NER (ahgNerService) - only show when the AI plugin is enabled. ?>
    <?php if (isPluginActive('ahgAIPlugin')): ?>
    <li>
      <a href="#" id="piiScanBtn" data-object-id="<?php echo $resource->id; ?>">
        <i class="fas fa-user-shield fa-fw me-2"></i><?php echo __('Scan for PII'); ?>
      </a>
    </li>
    <?php endif; ?>
    <?php if ($resource->digitalObjectsRelatedByobjectId->count() > 0): ?>
    <li>
      <?php echo link_to('<i class="fas fa-eraser fa-fw me-2"></i>' . __('Visual Redaction'), ['module' => 'privacyAdmin', 'action' => 'visualRedactionEditor', 'id' => $resource->id]); ?>
    </li>
    <?php endif; ?>
    <li>
      <a href="/privacy">
        <i class="fas fa-shield-alt fa-fw me-2"></i><?php echo __('Privacy Dashboard'); ?>
      </a>
    </li>
  </ul>
  <div id="piiResult" class="mt-2 ctx-hidden"></div>
</section>
<?php endif; ?>

<?php if (isPluginActive('ahgExtendedRightsPlugin')): ?>
<?php include_partial('informationobject/extendedRightsContextMenu', ['resource' => $resource]); ?>
<?php endif; ?>

<?php if (isPluginActive('ahgResearchPlugin')): ?>
<?php include_partial('informationobject/researchToolsContextMenu', ['resource' => $resource]); ?>

<?php // Wikidata links for this description's creators and name access points (#209). ?>
<?php // The plugin, not the module name: ahgMuseumPlugin also enables an "authority"
      // module, without this partial, and every description page failed on a site
      // running the museum plugin without ahgAuthorityPlugin (WDB, 11 Nov 2026). ?>
<?php if (isPluginActive('ahgAuthorityPlugin')) { ?>
  <?php include_partial('authority/descriptionWikidata', ['ioId' => $resource->id]); ?>
<?php } ?>
<?php endif; ?>

<?php // Indigenous cultural & IP - manage cultural notices, TK labels, consent
      // and access restrictions for this record. Staff only. The object-icip
      // actions (executeObjectNotices etc.) already handle the writes; this is
      // the link into them from the record. ?>
<?php if (isPluginActive('ahgICIPPlugin') && $sf_user->isAuthenticated() && isset($resource->slug)): ?>
<section class="sidebar-section">
  <h2 class="h4"><?php echo __('Indigenous cultural & IP'); ?></h2>
  <ul class="list-unstyled">
    <li><a href="<?php echo url_for('/object/' . $resource->slug . '/icip'); ?>">
      <i class="fas fa-hands me-1"></i><?php echo __('Manage cultural notices & labels'); ?></a></li>
  </ul>
</section>
<?php endif; ?>

<?php
// ── QR code for this record ────────────────────────────────────────────────
// Scan to open this record on a phone: useful on a reading-room screen, and it
// is the same URL a printed label carries, so the two agree by construction.
//
// Generated on this server. Nothing is sent to a third party, and it works in
// an offline or air-gapped deployment - which the previous implementation,
// an <img> pointing at chart.googleapis.com, could not (and which now 404s).
if (isset($resource) && \AtomExtensions\Services\AhgSettingsService::getBool('show_record_qr', true)) {
    try {
        $qrRaw = $resource instanceof sfOutputEscaper ? sfOutputEscaper::unescape($resource) : $resource;
        $qrSlug = $qrRaw->slug ?? null;

        if ($qrSlug) {
            require_once sfConfig::get('sf_root_dir') . '/atom-framework/src/Services/QrCodeService.php';

            $qrBase = rtrim((string) sfConfig::get('app_siteBaseUrl', ''), '/');
            if ('' === $qrBase) {
                $qrBase = rtrim($sf_request->getUriPrefix(), '/');
            }
            $qrUrl = $qrBase . '/index.php/' . $qrSlug;

            $qrSvg = (new \AtomExtensions\Services\QrCodeService())->svg($qrUrl, 3, 2);
            ?>
            <section class="mb-3" aria-labelledby="record-qr-heading">
              <h3 id="record-qr-heading" class="h6"><?php echo __('Scan this record'); ?></h3>
              <div class="text-center p-2 bg-white border rounded">
                <?php echo $qrSvg; ?>
                <div class="small text-muted mt-1"><?php echo __('Scan to open on a phone'); ?></div>
              </div>
            </section>
            <?php
        }
    } catch (Throwable $e) {
        // A record view must not 500 because a QR could not be drawn - for
        // instance a slug longer than version 10 can encode. Log and move on.
        if (function_exists('error_log')) {
            error_log('record QR: ' . $e->getMessage());
        }
    }
}
?>
