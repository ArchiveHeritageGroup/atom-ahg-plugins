<?php
use AhgPortableExportPlugin\Services\Release\PortableReleaseService as PRS;

$series = sfOutputEscaper::unescape($series);
$exports = sfOutputEscaper::unescape($exports);
$targets = sfOutputEscaper::unescape($targets);
$repositories = sfOutputEscaper::unescape($repositories);
$csrf = htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES);
?>
<div class="container-fluid py-4">
  <a href="<?php echo url_for('@portable_export_index') ?>" class="btn btn-outline-secondary btn-sm mb-3"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i><?php echo __('Portable Export') ?></a>
  <h1 class="h3"><?php echo __('Versioned releases') ?></h1>
  <p class="text-muted"><?php echo __('Turn a read-only Portable Export into numbered, citable versions. Each version is frozen, checked, approved by an administrator and then given its own DOI; a concept DOI always points to the newest version.') ?></p>
  <?php include_partial('portableRelease/flash', ['flashNotice' => $flashNotice, 'flashError' => $flashError, 'flashFailures' => $flashFailures]) ?>

  <div class="card mb-4">
    <div class="card-header fw-semibold"><?php echo __('Release series') ?></div>
    <div class="card-body">
      <?php if (!$series): ?>
        <p class="text-muted mb-0"><?php echo __('No release series yet.') ?></p>
      <?php else: ?>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
          <caption class="visually-hidden"><?php echo __('Release series, newest first') ?></caption>
          <thead><tr><th scope="col"><?php echo __('Title') ?></th><th scope="col"><?php echo __('Concept DOI') ?></th><th scope="col"><?php echo __('Scope') ?></th><th scope="col"><?php echo __('Versions') ?></th></tr></thead>
          <tbody>
          <?php foreach ($series as $s): ?>
            <tr>
              <td><a href="<?php echo url_for('@portable_release_series?id='.(int) $s->id) ?>"><?php echo esc_entities($s->title) ?></a></td>
              <td><code><?php echo esc_entities($s->concept_doi ?: __('assigned at the first freeze')) ?></code></td>
              <td><?php echo esc_entities($s->scope_type) ?></td>
              <td><?php echo (int) $s->versions ?><?php echo $s->newest ? ' (v'.(int) $s->newest.')' : '' ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      <?php endif; ?>
    </div>
  </div>

  <div class="row">
    <div class="col-lg-6 mb-4"><div class="card h-100">
      <div class="card-header fw-semibold"><?php echo __('New release series') ?></div>
      <div class="card-body">
        <?php if (!$exports): ?>
          <p class="text-muted mb-0"><?php echo __('Build a read-only Portable Export without master files first. Only those can become public releases.') ?></p>
        <?php else: ?>
        <form method="post" action="<?php echo url_for('@portable_release_series_store') ?>">
          <input type="hidden" name="_ahg_csrf_token" value="<?php echo $csrf ?>">
          <div class="mb-2"><label class="form-label" for="export_id"><?php echo __('Completed export') ?></label>
            <select class="form-select" id="export_id" name="export_id" required><?php foreach ($exports as $x): ?><option value="<?php echo (int) $x->id ?>">#<?php echo (int) $x->id ?> - <?php echo esc_entities($x->title) ?> (<?php echo esc_entities($x->scope_type) ?>, <?php echo (int) $x->total_descriptions ?>)</option><?php endforeach; ?></select>
            <div class="form-text"><?php echo __('Every later version must come from an export of the same scope.') ?></div></div>
          <div class="mb-2"><label class="form-label" for="title"><?php echo __('Title') ?></label><input class="form-control" id="title" name="title" maxlength="500" required></div>
          <div class="mb-2"><label class="form-label" for="description"><?php echo __('Description') ?></label><textarea class="form-control" id="description" name="description" rows="3" maxlength="10000"></textarea></div>
          <div class="mb-2"><label class="form-label" for="creator_name"><?php echo __('Creator (as cited)') ?></label><input class="form-control" id="creator_name" name="creator_name" maxlength="500" required></div>
          <div class="mb-2"><label class="form-label" for="publisher"><?php echo __('Publisher') ?></label><input class="form-control" id="publisher" name="publisher" maxlength="500" value="<?php echo esc_entities($defaultPublisher) ?>" required></div>
          <div class="mb-3"><label class="form-label" for="license"><?php echo __('Licence') ?></label><input class="form-control" id="license" name="license" maxlength="64" placeholder="CC-BY-4.0"><div class="form-text"><?php echo __('Required for a Zenodo deposit.') ?></div></div>
          <button class="btn atom-btn-white"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i><?php echo __('Create series') ?></button>
        </form>
        <?php endif; ?>
      </div>
    </div></div>

    <div class="col-lg-6 mb-4"><div class="card h-100">
      <div class="card-header fw-semibold"><?php echo __('Deposit targets') ?></div>
      <div class="card-body">
        <?php foreach ($targets as $t): ?>
          <form method="post" action="<?php echo url_for('@portable_release_target_toggle?id='.(int) $t->id) ?>" class="d-flex justify-content-between align-items-center border-bottom py-1">
            <input type="hidden" name="_ahg_csrf_token" value="<?php echo $csrf ?>">
            <span><?php echo esc_entities($t->name) ?> <span class="text-muted small">(<?php echo esc_entities(__(PRS::TARGET_TYPES[$t->target_type] ?? $t->target_type)) ?><?php echo $t->repository_id ? ', '.esc_entities($repositories[$t->repository_id] ?? '#'.$t->repository_id) : '' ?>)</span>
              <?php if (!$t->is_active): ?><span class="badge bg-secondary"><?php echo __('Off') ?></span><?php endif; ?></span>
            <button class="btn btn-sm btn-outline-secondary"><?php echo $t->is_active ? __('Switch off') : __('Switch on') ?></button>
          </form>
        <?php endforeach; ?>
        <form method="post" action="<?php echo url_for('@portable_release_target_store') ?>" class="mt-3">
          <input type="hidden" name="_ahg_csrf_token" value="<?php echo $csrf ?>">
          <div class="mb-2"><label class="form-label" for="t_name"><?php echo __('Name') ?></label><input class="form-control" id="t_name" name="name" maxlength="255" required></div>
          <div class="mb-2"><label class="form-label" for="t_type"><?php echo __('Type') ?></label><select class="form-select" id="t_type" name="target_type"><?php foreach (PRS::TARGET_TYPES as $code => $label): ?><option value="<?php echo $code ?>"><?php echo __($label) ?></option><?php endforeach; ?></select>
            <div class="form-text"><?php echo __('This institution\'s repository keeps the package on this site and serves it from the public release page. Zenodo needs its address, an API token and, optionally, a community.') ?></div></div>
          <div class="mb-2"><label class="form-label" for="t_url"><?php echo __('Zenodo address') ?></label><input class="form-control" id="t_url" name="base_url" placeholder="https://zenodo.org"></div>
          <div class="mb-2"><label class="form-label" for="t_token"><?php echo __('Zenodo API token') ?></label><input class="form-control" id="t_token" name="api_token" type="password" autocomplete="off"><div class="form-text"><?php echo __('Stored encrypted.') ?></div></div>
          <div class="mb-2"><label class="form-label" for="t_comm"><?php echo __('Zenodo community') ?></label><input class="form-control" id="t_comm" name="community" maxlength="100"></div>
          <div class="mb-3"><label class="form-label" for="t_repo"><?php echo __('Only for repository') ?></label><select class="form-select" id="t_repo" name="repository_id"><option value=""><?php echo __('Any repository') ?></option><?php foreach ($repositories as $rid => $rname): ?><option value="<?php echo (int) $rid ?>"><?php echo esc_entities($rname) ?></option><?php endforeach; ?></select></div>
          <button class="btn atom-btn-white"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i><?php echo __('Add target') ?></button>
        </form>
      </div>
    </div></div>
  </div>
</div>
