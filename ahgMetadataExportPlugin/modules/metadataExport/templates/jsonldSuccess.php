<h1><?php echo __('Bulk JSON-LD export') ?></h1>

<nav aria-label="breadcrumb">
  <ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="<?php echo url_for('metadataExport/index') ?>"><?php echo __('Metadata Export') ?></a></li>
    <li class="breadcrumb-item active" aria-current="page"><?php echo __('Bulk JSON-LD export') ?></li>
  </ol>
</nav>

<?php if ($sf_user->hasFlash('error')): ?>
  <div class="alert alert-danger" role="alert"><?php echo $sf_user->getFlash('error') ?></div>
<?php endif; ?>

<div class="row">
  <div class="col-md-8">
    <form action="<?php echo url_for('metadataExport/jsonld') ?>" method="post">
      <input type="hidden" name="_ahg_csrf_token" value="<?php echo htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES) ?>">

      <fieldset class="mb-3">
        <legend class="form-label fs-6 fw-bold"><?php echo __('What to export') ?></legend>
        <?php foreach (['descriptions' => __('Archival descriptions'), 'authorities' => __('Authority records'), 'repositories' => __('Archival institutions')] as $value => $label): ?>
          <div class="form-check">
            <input class="form-check-input" type="radio" name="type" id="type_<?php echo $value ?>" value="<?php echo $value ?>"<?php echo 'descriptions' === $value ? ' checked' : '' ?>>
            <label class="form-check-label" for="type_<?php echo $value ?>"><?php echo $label ?></label>
          </div>
        <?php endforeach; ?>
      </fieldset>

      <fieldset class="mb-3">
        <legend class="form-label fs-6 fw-bold"><?php echo __('Vocabulary') ?></legend>
        <div class="form-check">
          <input class="form-check-input" type="radio" name="vocabulary" id="vocabulary_schema" value="schema-org" checked>
          <label class="form-check-label" for="vocabulary_schema"><?php echo __('schema.org (web publishing and search engines)') ?></label>
        </div>
        <div class="form-check">
          <input class="form-check-input" type="radio" name="vocabulary" id="vocabulary_rico" value="rico">
          <label class="form-check-label" for="vocabulary_rico"><?php echo __('Records in Contexts (RiC-O)') ?></label>
        </div>
      </fieldset>

      <div class="mb-3">
        <label for="repository_id" class="form-label"><?php echo __('Repository (descriptions only)') ?></label>
        <select name="repository_id" id="repository_id" class="form-select" aria-describedby="repository_help">
          <option value=""><?php echo __('All repositories') ?></option>
          <?php foreach ($repositories as $repo): ?>
            <option value="<?php echo (int) $repo->id ?>"><?php echo $repo->authorizedFormOfName ?? $repo->slug ?></option>
          <?php endforeach; ?>
        </select>
        <div id="repository_help" class="form-text"><?php echo __('Leave as all repositories for the whole catalogue.') ?></div>
      </div>

      <?php if ($isStaff): ?>
        <div class="mb-3 form-check">
          <input type="checkbox" name="include_drafts" value="1" id="include_drafts" class="form-check-input" aria-describedby="drafts_help">
          <label class="form-check-label" for="include_drafts"><?php echo __('Include draft descriptions') ?></label>
          <div id="drafts_help" class="form-text"><?php echo __('Leave this off for a file you will publish.') ?></div>
        </div>
      <?php endif; ?>

      <div class="d-flex justify-content-between">
        <a href="<?php echo url_for('metadataExport/index') ?>" class="btn btn-secondary"><?php echo __('Back') ?></a>
        <button type="submit" class="btn btn-primary"><?php echo __('Download JSON-LD') ?></button>
      </div>
    </form>
  </div>

  <div class="col-md-4">
    <div class="card">
      <div class="card-header"><h2 class="card-title h5 mb-0"><?php echo __('About this export') ?></h2></div>
      <div class="card-body small">
        <p><?php echo __('You get one .jsonld file holding every matching record as a node of one graph. Descriptions link to their parent, creators and institution, so the hierarchy survives.') ?></p>
        <?php if ($isStaff): ?>
          <p><?php echo __('As an editor you may export any description. Without the draft option only published descriptions are included.') ?></p>
        <?php else: ?>
          <p><?php echo __('Only published descriptions you are allowed to see are included.') ?></p>
        <?php endif; ?>
        <p><?php echo __('Up to %1% records per download. For larger exports an administrator can run:', ['%1%' => $limit]) ?></p>
        <pre class="bg-light p-2"><code>php symfony metadata:export-jsonld --type=descriptions --vocabulary=rico --output=/exports/catalogue.jsonld</code></pre>
        <p><?php echo __('A single record is also available on demand, for example /index.php/linkedData/record?slug=SLUG, and with &amp;vocabulary=rico for RiC-O.') ?></p>
      </div>
    </div>
  </div>
</div>
