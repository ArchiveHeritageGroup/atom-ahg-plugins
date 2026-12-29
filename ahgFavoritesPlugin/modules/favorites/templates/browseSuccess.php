<?php decorate_with('layout_1col'); ?>

<?php
// Column widths, avatars and hidden panels are carried by these rules rather
// than style attributes.
//
// A CSP nonce applies to <style> and <script> elements, never to a style
// attribute. AtoM ships style-src with a nonce and no 'unsafe-hashes', so when
// the header is enforcing rather than report-only the browser drops every one of
// them - the table columns lose their widths and the layout collapses, silently,
// with nothing logged.
//
// fav-hidden is a plain display:none rather than Bootstrap's d-none because the
// script on this page reveals these elements by setting style.display, and
// d-none carries !important, which an inline style cannot override.
$n = sfConfig::get('csp_nonce', '');
?>


<?php slot('title'); ?>
  <h1><i class="fas fa-heart me-2"></i><?php echo __('My Favorites'); ?></h1>
<?php end_slot(); ?>

<?php slot('content'); ?>
<?php // Inside the slot: stock layout_1col renders slots only, so a <style> placed
      // before them was discarded on a stock AtoM theme and every .fav-* rule was lost. ?>
<style <?php echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>>
  .fav-w35  { width: 35px; }
  .fav-w50  { width: 50px; }
  .fav-w60  { width: 60px; }
  .fav-w100 { width: 100px; }
  .fav-w110 { width: 110px; }
  .fav-w130 { width: 130px; }
  .fav-w140 { width: 140px; }
  .fav-w150 { width: 150px; }
  .fav-avatar { width: 36px; height: 36px; }
  .fav-pl-search { padding-left: 2.5rem; }
  .fav-mw250 { max-width: 250px; }
  .fav-thumb { height: 120px; object-fit: cover; }
  .fav-toast { bottom: 20px; right: 20px; z-index: 1050; }
  .fav-hidden { display: none; }
</style>

<?php
  // Helper: generate URL for a favorite item (supports research types with direct URLs)
  function favItemUrl($favorite) {
      $researchTypes = ['research_journal', 'research_collection', 'research_project', 'research_bibliography', 'research_workspace', 'research_report'];
      if (in_array($favorite->object_type ?? '', $researchTypes) && !empty($favorite->slug) && str_starts_with($favorite->slug, '/')) {
          return $favorite->slug;
      }
      if (empty($favorite->slug)) {
          return '#'; // #252: record no longer available to this user
      }
      return url_for(['module' => 'informationobject', 'slug' => $favorite->slug]);
  }
  // Build base URL for pagination/filtering links
  $baseParams = [];
  if ($currentQuery) $baseParams['query'] = $currentQuery;
  if ($currentSort !== 'created_at') $baseParams['sort'] = $currentSort;
  if ($currentSortDir !== 'desc') $baseParams['sortDir'] = $currentSortDir;
  if ($currentFolderId) $baseParams['folder_id'] = $currentFolderId;
  if ($currentUnfiled) $baseParams['unfiled'] = 1;
  if ($viewMode !== 'table') $baseParams['view'] = $viewMode;

  $buildUrl = function($extra = []) use ($baseParams) {
      $p = array_merge($baseParams, $extra);
      return '/favorites' . ($p ? '?' . http_build_query($p) : '');
  };

  // Sort labels
  $sortOptions = [
      'created_at|desc' => __('Date Added (Newest)'),
      'created_at|asc' => __('Date Added (Oldest)'),
      'archival_description|asc' => __('Title (A-Z)'),
      'archival_description|desc' => __('Title (Z-A)'),
      'reference_code|asc' => __('Reference Code (A-Z)'),
  ];
  $currentSortKey = $currentSort . '|' . $currentSortDir;
?>

<div class="container-fluid px-0">
  <div class="row g-3">

    <!-- Folder Sidebar -->
    <div class="col-lg-3 col-md-4">
      <div class="card shadow-sm mb-3">
        <div class="card-header bg-secondary text-white d-flex justify-content-between align-items-center py-2">
          <span><i class="fas fa-folder me-1"></i> <?php echo __('Folders'); ?></span>
          <button type="button" class="btn btn-sm btn-outline-light" data-bs-toggle="modal" data-bs-target="#newFolderModal" title="<?php echo __('New Folder'); ?>">
            <i class="fas fa-plus"></i>
          </button>
        </div>
        <div class="list-group list-group-flush">
          <!-- All Favourites -->
          <a href="/favorites" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center<?php echo (!$currentFolderId && !$currentUnfiled) ? ' active' : ''; ?>">
            <span><i class="fas fa-heart me-2"></i><?php echo __('All Favorites'); ?></span>
            <span class="badge bg-primary rounded-pill"><?php echo $total; ?></span>
          </a>

          <!-- Unfiled -->
          <a href="/favorites?unfiled=1" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center<?php echo $currentUnfiled ? ' active' : ''; ?>">
            <span><i class="fas fa-inbox me-2"></i><?php echo __('Unfiled'); ?></span>
            <span class="badge bg-secondary rounded-pill"><?php echo $unfiledCount; ?></span>
          </a>

          <?php if (!empty($folders)): ?>
            <li class="list-group-item px-3 py-1 bg-light"><small class="text-muted text-uppercase"><?php echo __('My Folders'); ?></small></li>
            <?php foreach ($folders as $folder): ?>
              <a href="/favorites?folder_id=<?php echo $folder->id; ?>"
                 class="list-group-item list-group-item-action d-flex justify-content-between align-items-center<?php echo ($currentFolderId == $folder->id) ? ' active' : ''; ?>"
                 <?php if ($folder->parent_id): ?>class="fav-pl-search"<?php endif; ?>>
                <span>
                  <i class="fas fa-folder<?php echo ($currentFolderId == $folder->id) ? '-open' : ''; ?> me-2"></i>
                  <?php echo esc_entities($folder->name); ?>
                  <?php if (!empty($folder->share_token)): ?>
                    <i class="fas fa-share-alt text-info ms-1" title="<?php echo __('Shared'); ?>"></i>
                  <?php endif; ?>
                </span>
                <span class="badge bg-secondary rounded-pill"><?php echo $folder->item_count; ?></span>
              </a>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>

      <?php if ($currentFolder): ?>
        <!-- Folder Actions -->
        <div class="card shadow-sm mb-3">
          <div class="card-body py-2">
            <h6 class="mb-2"><?php echo esc_entities($currentFolder->name); ?></h6>
            <?php if ($currentFolder->description): ?>
              <p class="text-muted small mb-2"><?php echo esc_entities($currentFolder->description); ?></p>
            <?php endif; ?>
            <div class="d-flex gap-1 flex-wrap">
              <a href="/index.php/research/mobile" class="btn btn-sm btn-outline-secondary" title="<?php echo __('Browse and annotate your collected records offline'); ?>">
                <i class="fas fa-laptop"></i> <?php echo __('Take offline'); ?>
              </a>
              <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editFolderModal">
                <i class="fas fa-edit"></i> <?php echo __('Edit'); ?>
              </button>
              <?php if (empty($currentFolder->share_token)): ?>
                <button type="button" class="btn btn-sm btn-outline-info" data-bs-toggle="modal" data-bs-target="#shareFolderModal">
                  <i class="fas fa-share-alt"></i> <?php echo __('Share'); ?>
                </button>
              <?php else: ?>
                <button type="button" class="btn btn-sm btn-info text-white" data-bs-toggle="modal" data-bs-target="#shareInfoModal">
                  <i class="fas fa-share-alt"></i> <?php echo __('Shared'); ?>
                </button>
              <?php endif; ?>
              <form action="/favorites/folder/<?php echo $currentFolder->id; ?>/delete" method="post" class="d-inline"
                    data-ahg-confirm="<?php echo __('Delete this folder? Items will be moved to Unfiled.'); ?>">
  <input type="hidden" name="_ahg_csrf_token" value="<?php echo htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES); ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger">
                  <i class="fas fa-trash"></i> <?php echo __('Delete'); ?>
                </button>
              </form>
            </div>
          </div>
        </div>
      <?php endif; ?>
    </div>

    <!-- Main Content -->
    <div class="col-lg-9 col-md-8">
      <div class="card shadow-sm">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
          <span>
            <i class="fas fa-heart me-2"></i>
            <?php if ($currentFolder): ?>
              <?php echo esc_entities($currentFolder->name); ?>
            <?php elseif ($currentUnfiled): ?>
              <?php echo __('Unfiled Favorites'); ?>
            <?php else: ?>
              <?php echo __('All Favorites'); ?>
            <?php endif; ?>
            <span class="badge bg-light text-primary ms-2"><?php echo $count; ?></span>
          </span>
          <div class="d-flex gap-2 align-items-center">
            <!-- Export Dropdown -->
            <?php if ($count > 0): ?>
              <div class="dropdown">
                <button class="btn btn-sm btn-outline-light dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                  <i class="fas fa-download me-1"></i><?php echo __('Export'); ?>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                  <?php
                    $exportBase = $currentFolderId
                      ? "/favorites/folder/{$currentFolderId}/export"
                      : '/favorites/export';
                  ?>
                  <li><a class="dropdown-item" href="<?php echo $exportBase; ?>/csv"><i class="fas fa-file-csv me-2 text-success"></i><?php echo __('CSV'); ?></a></li>
                  <li><a class="dropdown-item" href="<?php echo $exportBase; ?>/pdf"><i class="fas fa-file-pdf me-2 text-danger"></i><?php echo __('PDF'); ?></a></li>
                  <li><a class="dropdown-item" href="<?php echo $exportBase; ?>/bibtex"><i class="fas fa-book me-2 text-info"></i><?php echo __('BibTeX'); ?></a></li>
                  <li><a class="dropdown-item" href="<?php echo $exportBase; ?>/ris"><i class="fas fa-file-alt me-2 text-secondary"></i><?php echo __('RIS'); ?></a></li>
                  <li><a class="dropdown-item" href="<?php echo $exportBase; ?>/json"><i class="fas fa-code me-2 text-warning"></i><?php echo __('JSON'); ?></a></li>
                  <li><hr class="dropdown-divider"></li>
                  <li><a class="dropdown-item" href="<?php echo $exportBase; ?>/print" target="_blank"><i class="fas fa-print me-2"></i><?php echo __('Print'); ?></a></li>
                </ul>
              </div>
            <?php endif; ?>

            <!-- Import Button -->
            <button type="button" class="btn btn-sm btn-outline-light" data-bs-toggle="modal" data-bs-target="#importModal">
              <i class="fas fa-upload me-1"></i><?php echo __('Import'); ?>
            </button>

            <!-- View Toggle -->
            <div class="btn-group btn-group-sm">
              <a href="<?php echo $buildUrl(['view' => 'table']); ?>" class="btn <?php echo $viewMode === 'table' ? 'btn-light' : 'btn-outline-light'; ?>" title="<?php echo __('Table View'); ?>">
                <i class="fas fa-list"></i>
              </a>
              <a href="<?php echo $buildUrl(['view' => 'grid']); ?>" class="btn <?php echo $viewMode === 'grid' ? 'btn-light' : 'btn-outline-light'; ?>" title="<?php echo __('Grid View'); ?>">
                <i class="fas fa-th"></i>
              </a>
            </div>
            <?php if ($count > 0): ?>
              <form action="<?php echo url_for(['module' => 'favorites', 'action' => 'clear']); ?>" method="post"
                    data-ahg-confirm="<?php echo __('Are you sure you want to clear all favorites?'); ?>">
  <input type="hidden" name="_ahg_csrf_token" value="<?php echo htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES); ?>">
                <button type="submit" class="btn btn-sm btn-outline-light">
                  <i class="fas fa-trash-alt me-1"></i><?php echo __('Clear All'); ?>
                </button>
              </form>
            <?php endif; ?>
          </div>
        </div>

        <!-- Search + Sort Bar -->
        <div class="card-body border-bottom py-2">
          <form method="get" action="/favorites" class="row g-2 align-items-end">
            <?php if ($currentFolderId): ?>
              <input type="hidden" name="folder_id" value="<?php echo $currentFolderId; ?>">
            <?php elseif ($currentUnfiled): ?>
              <input type="hidden" name="unfiled" value="1">
            <?php endif; ?>
            <?php if ($viewMode !== 'table'): ?>
              <input type="hidden" name="view" value="<?php echo esc_entities($viewMode); ?>">
            <?php endif; ?>

            <div class="col-md-5">
              <div class="input-group input-group-sm">
                <input type="text" name="query" class="form-control" placeholder="<?php echo __('Search favorites...'); ?>"
                       value="<?php echo esc_entities($currentQuery); ?>">
                <button class="btn btn-outline-secondary" type="submit">
                  <i class="fas fa-search"></i>
                </button>
                <?php if ($currentQuery): ?>
                  <a href="<?php echo $buildUrl(['query' => null]); ?>" class="btn btn-outline-danger" title="<?php echo __('Clear search'); ?>">
                    <i class="fas fa-times"></i>
                  </a>
                <?php endif; ?>
              </div>
            </div>
            <div class="col-md-4">
              <select name="sort" class="form-select form-select-sm" data-ahg-call="favoritesSortChange" data-ahg-on="change" data-ahg-types="this">
                <?php foreach ($sortOptions as $key => $label): ?>
                  <option value="<?php echo $key; ?>" <?php echo ($key === $currentSortKey) ? 'selected' : ''; ?>>
                    <?php echo $label; ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <input type="hidden" name="sortDir" value="<?php echo esc_entities($currentSortDir); ?>">
            </div>
            <div class="col-md-3 text-end">
              <small class="text-muted">
                <?php echo __('%1% items', ['%1%' => $count]); ?>
              </small>
            </div>
          </form>
        </div>

        <!-- Bulk Action Bar (hidden until selection) -->
        <div id="bulkActionBar" class="card-body border-bottom py-2 bg-light fav-hidden" >
          <form method="post" action="/favorites/bulk" id="bulkForm">
  <input type="hidden" name="_ahg_csrf_token" value="<?php echo htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES); ?>">
            <div class="d-flex gap-2 align-items-center flex-wrap">
              <span id="selectedCount" class="text-muted small me-2">0 <?php echo __('selected'); ?></span>
              <button type="submit" name="bulk_action" value="remove" class="btn btn-sm btn-outline-danger"
                      data-ahg-confirm="<?php echo __('Remove selected favorites?'); ?>">
                <i class="fas fa-trash me-1"></i><?php echo __('Remove Selected'); ?>
              </button>
              <?php if (!empty($folders)): ?>
                <div class="input-group input-group-sm fav-mw250" >
                  <select name="target_folder_id" class="form-select form-select-sm">
                    <option value=""><?php echo __('Move to...'); ?></option>
                    <option value=""><?php echo __('Unfiled'); ?></option>
                    <?php foreach ($folders as $f): ?>
                      <option value="<?php echo $f->id; ?>"><?php echo esc_entities($f->name); ?></option>
                    <?php endforeach; ?>
                  </select>
                  <button type="submit" name="bulk_action" value="move" class="btn btn-sm btn-outline-primary">
                    <i class="fas fa-folder"></i> <?php echo __('Move'); ?>
                  </button>
                </div>
              <?php endif; ?>

              <?php if (!empty($researchEnabled)): ?>
                <button type="button" class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#sendToCollectionModal"
                        data-ahg-call="populateBulkIds" data-ahg-types="s" data-ahg-a0="collectionBulkIds">
                  <i class="fas fa-archive me-1"></i><?php echo __('Send to Collection'); ?>
                </button>
                <button type="button" class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#sendToProjectModal"
                        data-ahg-call="populateBulkIds" data-ahg-types="s" data-ahg-a0="projectBulkIds">
                  <i class="fas fa-project-diagram me-1"></i><?php echo __('Send to Project'); ?>
                </button>
              <?php endif; ?>
            </div>
            <div id="bulkIdsContainer"></div>
          </form>
        </div>

        <div class="card-body">
          <?php if (empty($favorites)): ?>
            <div class="alert alert-info mb-0">
              <i class="fas fa-info-circle me-2"></i>
              <?php if ($currentQuery): ?>
                <?php echo __('No favorites match your search.'); ?>
              <?php else: ?>
                <?php echo __('You have no favorites yet. Browse the archive and click the heart icon to add items.'); ?>
              <?php endif; ?>
            </div>
          <?php elseif ($viewMode === 'grid'): ?>
            <!-- Grid View -->
            <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-3">
              <?php foreach ($favorites as $favorite): ?>
                <div class="col">
                  <div class="card h-100 border">
                    <?php if (!empty($favorite->thumbnail_path)): ?>
                      <img src="<?php echo esc_entities($favorite->thumbnail_path); ?>" class="card-img-top" alt="" class="fav-thumb">
                    <?php endif; ?>
                    <div class="card-body">
                      <div class="d-flex justify-content-between align-items-start mb-2">
                        <div class="form-check">
                          <input type="checkbox" class="form-check-input bulk-checkbox" value="<?php echo $favorite->id; ?>">
                        </div>
                        <div>
                          <?php if (!empty($favorite->item_updated_since)): ?>
                            <span class="badge bg-warning text-dark me-1" title="<?php echo __('Updated since favourited'); ?>"><i class="fas fa-sync-alt"></i></span>
                          <?php endif; ?>
                          <?php if (!empty($favorite->has_digital_object)): ?>
                            <i class="fas fa-camera text-info me-1" title="<?php echo __('Has digital object'); ?>"></i>
                          <?php endif; ?>
                          <a href="<?php echo url_for(['module' => 'favorites', 'action' => 'remove', 'id' => $favorite->id]); ?>"
                             class="btn btn-sm btn-outline-danger" title="<?php echo __('Remove'); ?>"
                             data-ahg-confirm="<?php echo __('Remove from favorites?'); ?>">
                            <i class="fas fa-heart-broken"></i>
                          </a>
                        </div>
                      </div>
                      <h6 class="card-title">
                        <i class="<?php echo $favorite->type_icon ?? 'fas fa-file-alt'; ?> text-muted me-1"></i>
                        <a href="<?php echo favItemUrl($favorite); ?>" class="text-decoration-none fav-item-link" data-fav-id="<?php echo $favorite->id; ?>">
                          <?php echo esc_entities($favorite->title); ?>
                        </a>
                      </h6>
                      <?php if ($favorite->reference_code): ?>
                        <p class="card-text small text-muted mb-1">
                          <i class="fas fa-barcode me-1"></i><?php echo esc_entities($favorite->reference_code); ?>
                        </p>
                      <?php endif; ?>
                      <?php if ($favorite->level_of_description): ?>
                        <p class="card-text small text-muted mb-1">
                          <i class="fas fa-layer-group me-1"></i><?php echo esc_entities($favorite->level_of_description); ?>
                        </p>
                      <?php endif; ?>
                      <?php if (!empty($favorite->date_range)): ?>
                        <p class="card-text small text-muted mb-1">
                          <i class="fas fa-calendar-alt me-1"></i><?php echo esc_entities($favorite->date_range); ?>
                        </p>
                      <?php endif; ?>
                      <?php if (!empty($favorite->repository_name)): ?>
                        <p class="card-text small text-muted mb-1">
                          <i class="fas fa-building me-1"></i><?php echo esc_entities($favorite->repository_name); ?>
                        </p>
                      <?php endif; ?>
                      <p class="card-text small text-muted mb-0">
                        <i class="far fa-clock me-1"></i><?php echo date('Y-m-d', strtotime($favorite->created_at)); ?>
                      </p>
                    </div>
                    <?php if ($favorite->notes): ?>
                      <div class="card-footer bg-light small">
                        <i class="fas fa-sticky-note me-1"></i><?php echo esc_entities($favorite->notes); ?>
                      </div>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <!-- Table View -->
            <div class="table-responsive">
              <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                  <tr>
                    <th class="fav-w35">
                      <input type="checkbox" class="form-check-input" id="selectAll" title="<?php echo __('Select all'); ?>">
                    </th>
                    <th><?php echo __('Title'); ?></th>
                    <th class="fav-w140"><?php echo __('Reference Code'); ?></th>
                    <th class="text-center fav-w110" ><?php echo __('Level'); ?></th>
                    <th class="text-center col-optional col-dates fav-w130" ><?php echo __('Dates'); ?></th>
                    <th class="text-center col-optional col-repository fav-w150" ><?php echo __('Repository'); ?></th>
                    <th class="text-center fav-w50"  title="<?php echo __('Digital Object'); ?>"><i class="fas fa-camera"></i></th>
                    <th class="text-center fav-w110" ><?php echo __('Date Added'); ?></th>
                    <th class="text-center fav-w60" ><?php echo __('Status'); ?></th>
                    <th class="text-center fav-w60" ><?php echo __('Notes'); ?></th>
                    <th class="text-center fav-w100" ><?php echo __('Actions'); ?></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($favorites as $favorite): ?>
                    <tr>
                      <td>
                        <input type="checkbox" class="form-check-input bulk-checkbox" value="<?php echo $favorite->id; ?>">
                      </td>
                      <td>
                        <a href="<?php echo favItemUrl($favorite); ?>" class="text-decoration-none fav-item-link" data-fav-id="<?php echo $favorite->id; ?>">
                          <i class="<?php echo $favorite->type_icon ?? 'fas fa-file-alt'; ?> text-muted me-2"></i>
                          <?php echo esc_entities($favorite->title); ?>
                        </a>
                      </td>
                      <td class="small text-muted">
                        <?php echo esc_entities($favorite->reference_code ?? ''); ?>
                      </td>
                      <td class="text-center small text-muted">
                        <?php echo esc_entities($favorite->level_of_description ?? ''); ?>
                      </td>
                      <td class="text-center small text-muted col-optional col-dates">
                        <?php echo esc_entities($favorite->date_range ?? ''); ?>
                      </td>
                      <td class="text-center small text-muted col-optional col-repository">
                        <?php echo esc_entities($favorite->repository_name ?? ''); ?>
                      </td>
                      <td class="text-center">
                        <?php if (!empty($favorite->has_digital_object)): ?>
                          <i class="fas fa-camera text-info" title="<?php echo __('Has digital object'); ?>"></i>
                        <?php endif; ?>
                      </td>
                      <td class="text-center text-muted small">
                        <?php echo date('Y-m-d', strtotime($favorite->created_at)); ?>
                      </td>
                      <td class="text-center">
                        <?php if (!empty($favorite->item_updated_since)): ?>
                          <span class="badge bg-warning text-dark" title="<?php echo __('Item updated since favourited'); ?>"><?php echo __('Updated'); ?></span>
                        <?php elseif (empty($favorite->item_accessible)): ?>
                          <span class="badge bg-danger" title="<?php echo __('Item no longer accessible'); ?>"><?php echo __('Removed'); ?></span>
                        <?php endif; ?>
                      </td>
                      <td class="text-center">
                        <button type="button" class="btn btn-sm btn-outline-secondary notes-toggle"
                                data-fav-id="<?php echo $favorite->id; ?>"
                                title="<?php echo __('Notes'); ?>">
                          <i class="fas fa-sticky-note<?php echo $favorite->notes ? ' text-warning' : ''; ?>"></i>
                        </button>
                      </td>
                      <td class="text-center">
                        <a href="<?php echo favItemUrl($favorite); ?>"
                           class="btn btn-sm btn-outline-primary me-1 fav-item-link" data-fav-id="<?php echo $favorite->id; ?>" title="<?php echo __('View'); ?>">
                          <i class="fas fa-eye"></i>
                        </a>
                        <?php if (!empty($researchEnabled)): ?>
                          <button type="button" class="btn btn-sm btn-outline-info me-1 cite-btn" data-fav-id="<?php echo $favorite->id; ?>" title="<?php echo __('Cite'); ?>">
                            <i class="fas fa-quote-right"></i>
                          </button>
                        <?php endif; ?>
                        <a href="<?php echo url_for(['module' => 'favorites', 'action' => 'remove', 'id' => $favorite->id]); ?>"
                           class="btn btn-sm btn-outline-danger" title="<?php echo __('Remove'); ?>"
                           data-ahg-confirm="<?php echo __('Remove from favorites?'); ?>">
                          <i class="fas fa-heart-broken"></i>
                        </a>
                      </td>
                    </tr>
                    <!-- Expandable notes row -->
                    <tr class="notes-row fav-hidden" id="notes-row-<?php echo $favorite->id; ?>">
                      <td></td>
                      <td colspan="10">
                        <div class="input-group input-group-sm">
                          <input type="text" class="form-control notes-input" id="notes-input-<?php echo $favorite->id; ?>"
                                 placeholder="<?php echo __('Add a note...'); ?>"
                                 value="<?php echo esc_entities($favorite->notes ?? ''); ?>">
                          <button class="btn btn-outline-primary notes-save" data-fav-id="<?php echo $favorite->id; ?>" type="button">
                            <i class="fas fa-save"></i> <?php echo __('Save'); ?>
                          </button>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>

        <!-- Pagination -->
        <?php if (isset($pager) && $pager->haveToPaginate()): ?>
          <div class="card-footer">
            <?php echo get_partial('default/pager', ['pager' => $pager]); ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

  </div>
</div>

<!-- New Folder Modal -->
<div class="modal fade" id="newFolderModal" tabindex="-1" aria-labelledby="newFolderModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="/favorites/folder/create">
  <input type="hidden" name="_ahg_csrf_token" value="<?php echo htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES); ?>">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="newFolderModalLabel"><i class="fas fa-folder-plus me-2"></i><?php echo __('New Folder'); ?></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label for="folderName" class="form-label"><?php echo __('Folder Name'); ?> *</label>
            <input type="text" class="form-control" id="folderName" name="folder_name" required maxlength="255">
          </div>
          <div class="mb-3">
            <label for="folderDescription" class="form-label"><?php echo __('Description'); ?></label>
            <textarea class="form-control" id="folderDescription" name="folder_description" rows="2"></textarea>
          </div>
          <?php if (!empty($folders)): ?>
            <div class="mb-3">
              <label for="parentFolder" class="form-label"><?php echo __('Parent Folder'); ?></label>
              <select class="form-select" id="parentFolder" name="parent_id">
                <option value=""><?php echo __('None (top level)'); ?></option>
                <?php foreach ($folders as $f): ?>
                  <?php if (!$f->parent_id): // Only show top-level folders as parents ?>
                    <option value="<?php echo $f->id; ?>"><?php echo esc_entities($f->name); ?></option>
                  <?php endif; ?>
                <?php endforeach; ?>
              </select>
            </div>
          <?php endif; ?>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?php echo __('Cancel'); ?></button>
          <button type="submit" class="btn btn-primary"><i class="fas fa-folder-plus me-1"></i><?php echo __('Create Folder'); ?></button>
        </div>
      </div>
    </form>
  </div>
</div>

<?php if ($currentFolder): ?>
<!-- Edit Folder Modal -->
<div class="modal fade" id="editFolderModal" tabindex="-1" aria-labelledby="editFolderModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="/favorites/folder/<?php echo $currentFolder->id; ?>/edit">
  <input type="hidden" name="_ahg_csrf_token" value="<?php echo htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES); ?>">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="editFolderModalLabel"><i class="fas fa-edit me-2"></i><?php echo __('Edit Folder'); ?></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label for="editFolderName" class="form-label"><?php echo __('Folder Name'); ?> *</label>
            <input type="text" class="form-control" id="editFolderName" name="folder_name"
                   value="<?php echo esc_entities($currentFolder->name); ?>" required maxlength="255">
          </div>
          <div class="mb-3">
            <label for="editFolderDescription" class="form-label"><?php echo __('Description'); ?></label>
            <textarea class="form-control" id="editFolderDescription" name="folder_description" rows="2"><?php echo esc_entities($currentFolder->description ?? ''); ?></textarea>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?php echo __('Cancel'); ?></button>
          <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i><?php echo __('Save Changes'); ?></button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Share Folder Modal -->
<div class="modal fade" id="shareFolderModal" tabindex="-1" aria-labelledby="shareFolderModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="/favorites/folder/<?php echo $currentFolder->id; ?>/share" id="shareFolderForm">
  <input type="hidden" name="_ahg_csrf_token" value="<?php echo htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES); ?>">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="shareFolderModalLabel"><i class="fas fa-share-alt me-2"></i><?php echo __('Share Folder'); ?></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <p class="text-muted"><?php echo __('Generate a link to share this folder with others. They will see a read-only view of the items.'); ?></p>
          <div class="mb-3">
            <label for="expiresInDays" class="form-label"><?php echo __('Link expires in'); ?></label>
            <select class="form-select" id="expiresInDays" name="expires_in_days">
              <option value="7"><?php echo __('7 days'); ?></option>
              <option value="30" selected><?php echo __('30 days'); ?></option>
              <option value="90"><?php echo __('90 days'); ?></option>
              <option value="365"><?php echo __('1 year'); ?></option>
            </select>
          </div>
          <div class="mb-3">
            <label for="shareEmails" class="form-label"><?php echo __('Email recipients'); ?> <small class="text-muted">(<?php echo __('optional'); ?>)</small></label>
            <textarea class="form-control" id="shareEmails" name="emails" rows="2"
                      placeholder="<?php echo __('Enter email addresses, one per line or comma-separated...'); ?>"></textarea>
            <small class="text-muted"><?php echo __('Recipients will receive an email with the share link. Leave empty to only generate a link.'); ?></small>
          </div>
          <div class="mb-3">
            <label for="shareMessage" class="form-label"><?php echo __('Personal message'); ?> <small class="text-muted">(<?php echo __('optional'); ?>)</small></label>
            <textarea class="form-control" id="shareMessage" name="message" rows="2"
                      placeholder="<?php echo __('Add a note for the recipients...'); ?>"></textarea>
          </div>
          <div id="shareResultArea" class="mt-3 fav-hidden" >
            <div class="alert alert-success mb-2" id="shareSuccessAlert" class="fav-hidden">
              <i class="fas fa-check-circle me-1"></i><span id="shareSuccessText"></span>
            </div>
            <label class="form-label"><?php echo __('Share Link'); ?></label>
            <div class="input-group">
              <input type="text" id="shareUrlInput" class="form-control" readonly>
              <button type="button" class="btn btn-outline-primary" id="shareCopyBtn">
                <i class="fas fa-copy"></i>
              </button>
            </div>
            <small class="text-muted mt-1 d-block" id="shareExpiresText"></small>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?php echo __('Close'); ?></button>
          <button type="submit" class="btn btn-primary" id="shareSubmitBtn">
            <i class="fas fa-share-alt me-1"></i><?php echo __('Share'); ?>
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<?php if (!empty($currentFolder->share_token)): ?>
<!-- Share Info Modal (when already shared) -->
<div class="modal fade" id="shareInfoModal" tabindex="-1" aria-labelledby="shareInfoModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="shareInfoModalLabel"><i class="fas fa-share-alt me-2"></i><?php echo __('Folder is Shared'); ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label"><?php echo __('Share Link'); ?></label>
          <div class="input-group">
            <?php
              $shareBaseUrl = '';
              try { $shareBaseUrl = sfContext::getInstance()->getRequest()->getUriPrefix(); } catch (Exception $e) {
                  \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);}
            ?>
            <input type="text" class="form-control" readonly value="<?php echo $shareBaseUrl; ?>/favorites/shared/<?php echo esc_entities($currentFolder->share_token); ?>">
            <button type="button" class="btn btn-outline-primary" data-ahg-copy="prev">
              <i class="fas fa-copy"></i>
            </button>
          </div>
        </div>
        <?php if ($currentFolder->share_expires_at): ?>
          <p class="text-muted small"><?php echo __('Expires: %1%', ['%1%' => $currentFolder->share_expires_at]); ?></p>
        <?php endif; ?>
      </div>
      <div class="modal-footer">
        <form action="/favorites/folder/<?php echo $currentFolder->id; ?>/revoke-share" method="post" class="d-inline">
  <input type="hidden" name="_ahg_csrf_token" value="<?php echo htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES); ?>">
          <button type="submit" class="btn btn-danger" data-ahg-confirm="<?php echo __('Revoke sharing? The link will no longer work.'); ?>">
            <i class="fas fa-ban me-1"></i><?php echo __('Revoke Sharing'); ?>
          </button>
        </form>
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?php echo __('Close'); ?></button>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>
<?php endif; ?>

<!-- Import Modal -->
<div class="modal fade" id="importModal" tabindex="-1" aria-labelledby="importModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="/favorites/import" enctype="multipart/form-data">
  <input type="hidden" name="_ahg_csrf_token" value="<?php echo htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES); ?>">
      <?php if ($currentFolderId): ?>
        <input type="hidden" name="folder_id" value="<?php echo $currentFolderId; ?>">
      <?php endif; ?>
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="importModalLabel"><i class="fas fa-upload me-2"></i><?php echo __('Import Favorites'); ?></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label for="csvFile" class="form-label"><?php echo __('Upload CSV'); ?></label>
            <input type="file" class="form-control" id="csvFile" name="csv_file" accept=".csv">
            <small class="text-muted"><?php echo __('CSV must contain a "slug" or "reference_code" column.'); ?></small>
          </div>
          <div class="text-center text-muted my-2">- <?php echo __('or'); ?> -</div>
          <div class="mb-3">
            <label for="slugList" class="form-label"><?php echo __('Paste Slugs'); ?></label>
            <textarea class="form-control" id="slugList" name="slug_list" rows="4" placeholder="<?php echo __('One slug per line, or comma-separated...'); ?>"></textarea>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?php echo __('Cancel'); ?></button>
          <button type="submit" class="btn btn-primary"><i class="fas fa-upload me-1"></i><?php echo __('Import'); ?></button>
        </div>
      </div>
    </form>
  </div>
</div>

<?php if (!empty($researchEnabled)): ?>
<!-- Send to Collection Modal -->
<div class="modal fade" id="sendToCollectionModal" tabindex="-1" aria-labelledby="sendToCollectionModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="/favorites/send-to-collection" id="sendToCollectionForm">
  <input type="hidden" name="_ahg_csrf_token" value="<?php echo htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES); ?>">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="sendToCollectionModalLabel"><i class="fas fa-archive me-2"></i><?php echo __('Send to Collection'); ?></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label"><?php echo __('Select Collection'); ?></label>
            <select name="collection_id" class="form-select" id="collectionSelect">
              <option value=""><?php echo __('Loading...'); ?></option>
            </select>
          </div>
          <div class="form-check mb-3">
            <input type="checkbox" class="form-check-input" name="include_notes" value="1" checked id="includeNotesCheck">
            <label class="form-check-label" for="includeNotesCheck"><?php echo __('Include notes'); ?></label>
          </div>
          <div id="collectionBulkIds"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?php echo __('Cancel'); ?></button>
          <button type="submit" class="btn btn-success"><i class="fas fa-paper-plane me-1"></i><?php echo __('Send'); ?></button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Send to Project Modal -->
<div class="modal fade" id="sendToProjectModal" tabindex="-1" aria-labelledby="sendToProjectModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="/favorites/send-to-project" id="sendToProjectForm">
  <input type="hidden" name="_ahg_csrf_token" value="<?php echo htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES); ?>">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="sendToProjectModalLabel"><i class="fas fa-project-diagram me-2"></i><?php echo __('Send to Project'); ?></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label"><?php echo __('Select Project'); ?></label>
            <select name="project_id" class="form-select" id="projectSelect">
              <option value=""><?php echo __('Loading...'); ?></option>
            </select>
          </div>
          <div id="projectBulkIds"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?php echo __('Cancel'); ?></button>
          <button type="submit" class="btn btn-success"><i class="fas fa-paper-plane me-1"></i><?php echo __('Send'); ?></button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Cite / Send to Bibliography Modal -->
<div class="modal fade" id="citeModal" tabindex="-1" aria-labelledby="citeModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="/favorites/send-to-bibliography" id="citeForm">
  <input type="hidden" name="_ahg_csrf_token" value="<?php echo htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES); ?>">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="citeModalLabel"><i class="fas fa-quote-right me-2"></i><?php echo __('Cite / Add to Bibliography'); ?></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label"><?php echo __('Select Bibliography'); ?></label>
            <select name="bibliography_id" class="form-select" id="bibliographySelect">
              <option value=""><?php echo __('Loading...'); ?></option>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label"><?php echo __('Citation Style'); ?></label>
            <select name="style" class="form-select">
              <option value="chicago"><?php echo __('Chicago'); ?></option>
              <option value="apa"><?php echo __('APA'); ?></option>
              <option value="mla"><?php echo __('MLA'); ?></option>
              <option value="harvard"><?php echo __('Harvard'); ?></option>
            </select>
          </div>
          <input type="hidden" name="ids[]" id="citeFavId" value="">
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?php echo __('Cancel'); ?></button>
          <button type="submit" class="btn btn-info text-white"><i class="fas fa-quote-right me-1"></i><?php echo __('Add Citation'); ?></button>
        </div>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- Column Config Dropdown -->
<div class="dropdown position-fixed fav-toast" >
  <button class="btn btn-sm btn-secondary rounded-circle shadow" type="button" data-bs-toggle="dropdown" title="<?php echo __('Column Settings'); ?>" class="fav-avatar">
    <i class="fas fa-columns"></i>
  </button>
  <ul class="dropdown-menu dropdown-menu-end">
    <li><h6 class="dropdown-header"><?php echo __('Optional Columns'); ?></h6></li>
    <li>
      <label class="dropdown-item">
        <input type="checkbox" class="form-check-input me-2 col-toggle" data-col="col-dates" checked>
        <?php echo __('Dates'); ?>
      </label>
    </li>
    <li>
      <label class="dropdown-item">
        <input type="checkbox" class="form-check-input me-2 col-toggle" data-col="col-repository" checked>
        <?php echo __('Repository'); ?>
      </label>
    </li>
  </ul>
</div>

<script <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>>
(function() {
    // Select All checkbox
    var selectAll = document.getElementById('selectAll');
    if (selectAll) {
        selectAll.addEventListener('change', function() {
            var checkboxes = document.querySelectorAll('.bulk-checkbox');
            checkboxes.forEach(function(cb) { cb.checked = selectAll.checked; });
            updateBulkBar();
        });
    }

    // Individual checkboxes
    document.addEventListener('change', function(e) {
        if (e.target.classList.contains('bulk-checkbox')) {
            updateBulkBar();
        }
    });

    function updateBulkBar() {
        var checked = document.querySelectorAll('.bulk-checkbox:checked');
        var bar = document.getElementById('bulkActionBar');
        var countEl = document.getElementById('selectedCount');
        var container = document.getElementById('bulkIdsContainer');

        if (checked.length > 0) {
            bar.style.display = 'block';
            countEl.textContent = checked.length + ' <?php echo __('selected'); ?>';

            // Populate hidden inputs
            container.innerHTML = '';
            checked.forEach(function(cb) {
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'ids[]';
                input.value = cb.value;
                container.appendChild(input);
            });
        } else {
            bar.style.display = 'none';
        }
    }

    // Notes toggle
    document.querySelectorAll('.notes-toggle').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var favId = btn.getAttribute('data-fav-id');
            var row = document.getElementById('notes-row-' + favId);
            if (row) {
                // Computed, not inline: the row starts hidden by a class, so its inline
                // display is '' and an inline test took two clicks to open it.
                row.style.display = getComputedStyle(row).display === 'none' ? 'table-row' : 'none';
                if (row.style.display === 'table-row') {
                    var input = document.getElementById('notes-input-' + favId);
                    if (input) input.focus();
                }
            }
        });
    });

    // Notes save (AJAX)
    document.querySelectorAll('.notes-save').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var favId = btn.getAttribute('data-fav-id');
            var input = document.getElementById('notes-input-' + favId);
            if (!input) return;

            fetch('/favorites/notes/' + favId, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: 'notes=' + encodeURIComponent(input.value)
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.success) {
                    var toggleBtn = document.querySelector('.notes-toggle[data-fav-id="' + favId + '"] i');
                    if (toggleBtn) {
                        if (input.value) {
                            toggleBtn.classList.add('text-warning');
                        } else {
                            toggleBtn.classList.remove('text-warning');
                        }
                    }
                    input.classList.add('is-valid');
                    setTimeout(function() { input.classList.remove('is-valid'); }, 1500);
                }
            });
        });
    });

    // Sort select handler
    var sortSelect = document.querySelector('select[name="sort"]');
    if (sortSelect) {
        sortSelect.addEventListener('change', function() {
            var parts = this.value.split('|');
            var form = this.closest('form');
            var sortDirInput = form.querySelector('[name="sortDir"]');
            this.value = parts[0];
            sortDirInput.value = parts[1];
            form.submit();
        });
    }

    // Share folder form AJAX
    var shareForm = document.getElementById('shareFolderForm');
    if (shareForm) {
        shareForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var submitBtn = document.getElementById('shareSubmitBtn');
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i><?php echo __('Sharing...'); ?>';
            var formData = new URLSearchParams(new FormData(shareForm));
            fetch(shareForm.action, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: formData
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.success) {
                    document.getElementById('shareResultArea').style.display = 'block';
                    document.getElementById('shareUrlInput').value = data.url;
                    document.getElementById('shareExpiresText').textContent = '<?php echo __('Expires:'); ?> ' + data.expires_at;
                    submitBtn.style.display = 'none';

                    // Show email result
                    var successAlert = document.getElementById('shareSuccessAlert');
                    var successText = document.getElementById('shareSuccessText');
                    if (data.emails_sent && data.emails_sent > 0) {
                        successAlert.style.display = 'block';
                        successText.textContent = '<?php echo __('Link sent to'); ?> ' + data.emails_sent + ' <?php echo __('recipient(s)'); ?>';
                    } else if (data.email_errors && data.email_errors.length > 0) {
                        successAlert.className = 'alert alert-warning mb-2';
                        successAlert.style.display = 'block';
                        successText.textContent = '<?php echo __('Link generated but some emails could not be sent.'); ?>';
                    }

                    // Copy button
                    var copyBtn = document.getElementById('shareCopyBtn');
                    if (copyBtn) {
                        copyBtn.addEventListener('click', function() {
                            navigator.clipboard.writeText(document.getElementById('shareUrlInput').value);
                            this.innerHTML = '<i class="fas fa-check"></i>';
                            var self = this;
                            setTimeout(function() { self.innerHTML = '<i class="fas fa-copy"></i>'; }, 2000);
                        });
                    }
                } else {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = '<i class="fas fa-share-alt me-1"></i><?php echo __('Share'); ?>';
                    alert(data.message || '<?php echo __('Share failed.'); ?>');
                }
            })
            .catch(function() {
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="fas fa-share-alt me-1"></i><?php echo __('Share'); ?>';
            });
        });
    }

    // Column toggle (store in localStorage)
    document.querySelectorAll('.col-toggle').forEach(function(cb) {
        var colClass = cb.getAttribute('data-col');
        var stored = localStorage.getItem('fav_col_' + colClass);
        if (stored === 'hidden') {
            cb.checked = false;
            document.querySelectorAll('.' + colClass).forEach(function(el) { el.style.display = 'none'; });
        }
        cb.addEventListener('change', function() {
            var display = cb.checked ? '' : 'none';
            document.querySelectorAll('.' + colClass).forEach(function(el) { el.style.display = display; });
            localStorage.setItem('fav_col_' + colClass, cb.checked ? 'visible' : 'hidden');
        });
    });

    // Track last_viewed_at when clicking through to item
    document.querySelectorAll('.fav-item-link').forEach(function(link) {
        link.addEventListener('click', function() {
            var favId = link.getAttribute('data-fav-id');
            if (favId) {
                navigator.sendBeacon('/favorites/notes/' + favId + '?track_view=1');
            }
        });
    });

    // Cite button - populate modal
    document.querySelectorAll('.cite-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var favId = btn.getAttribute('data-fav-id');
            document.getElementById('citeFavId').value = favId;
            var modal = new bootstrap.Modal(document.getElementById('citeModal'));
            modal.show();
        });
    });

    // Populate bulk IDs into research modals
    window.populateBulkIds = function(containerId) {
        var container = document.getElementById(containerId);
        if (!container) return;
        container.innerHTML = '';
        var checked = document.querySelectorAll('.bulk-checkbox:checked');
        checked.forEach(function(cb) {
            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'ids[]';
            input.value = cb.value;
            container.appendChild(input);
        });
    };

    <?php if (!empty($researchEnabled)): ?>
    // Load research collections/projects/bibliographies via AJAX when modals open
    var collectionLoaded = false, projectLoaded = false, bibLoaded = false;

    var collectionModal = document.getElementById('sendToCollectionModal');
    if (collectionModal) {
        collectionModal.addEventListener('show.bs.modal', function() {
            if (collectionLoaded) return;
            fetch('/favorites/send-to-collection?list=1', {headers: {'X-Requested-With': 'XMLHttpRequest'}})
            .then(function(r) { return r.json(); })
            .then(function(data) {
                var sel = document.getElementById('collectionSelect');
                sel.innerHTML = '';
                (data.collections || []).forEach(function(c) {
                    var opt = document.createElement('option');
                    opt.value = c.id; opt.textContent = c.name;
                    sel.appendChild(opt);
                });
                if (!sel.options.length) sel.innerHTML = '<option value=""><?php echo __('No collections found'); ?></option>';
                collectionLoaded = true;
            }).catch(function(e) {
                var sel = document.getElementById('collectionSelect');
                if (sel) sel.innerHTML = '<option value=""><?php echo __('Error loading collections'); ?></option>';
                console.error('Collection fetch error:', e);
            });
        });
    }

    var projectModal = document.getElementById('sendToProjectModal');
    if (projectModal) {
        projectModal.addEventListener('show.bs.modal', function() {
            if (projectLoaded) return;
            fetch('/favorites/send-to-project?list=1', {headers: {'X-Requested-With': 'XMLHttpRequest'}})
            .then(function(r) { return r.json(); })
            .then(function(data) {
                var sel = document.getElementById('projectSelect');
                sel.innerHTML = '';
                (data.projects || []).forEach(function(p) {
                    var opt = document.createElement('option');
                    opt.value = p.id; opt.textContent = p.title || p.name;
                    sel.appendChild(opt);
                });
                if (!sel.options.length) sel.innerHTML = '<option value=""><?php echo __('No projects found'); ?></option>';
                projectLoaded = true;
            }).catch(function(e) {
                var sel = document.getElementById('projectSelect');
                if (sel) sel.innerHTML = '<option value=""><?php echo __('Error loading projects'); ?></option>';
                console.error('Project fetch error:', e);
            });
        });
    }

    var citeModal = document.getElementById('citeModal');
    if (citeModal) {
        citeModal.addEventListener('show.bs.modal', function() {
            if (bibLoaded) return;
            fetch('/favorites/send-to-bibliography?list=1', {headers: {'X-Requested-With': 'XMLHttpRequest'}})
            .then(function(r) { return r.json(); })
            .then(function(data) {
                var sel = document.getElementById('bibliographySelect');
                sel.innerHTML = '';
                (data.bibliographies || []).forEach(function(b) {
                    var opt = document.createElement('option');
                    opt.value = b.id; opt.textContent = b.name;
                    sel.appendChild(opt);
                });
                if (!sel.options.length) sel.innerHTML = '<option value=""><?php echo __('No bibliographies found'); ?></option>';
                bibLoaded = true;
            }).catch(function(e) {
                var sel = document.getElementById('bibliographySelect');
                if (sel) sel.innerHTML = '<option value=""><?php echo __('Error loading bibliographies'); ?></option>';
                console.error('Bibliography fetch error:', e);
            });
        });
    }
    <?php endif; ?>
})();
</script>


<script <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>>
// Attach the CSRF token to this page's non-GET fetches. The framework rejects any
// mutating request without it, and this template issues its calls through plain
// fetch() with no token - so saving a note, sharing a folder and the bulk actions
// all returned {"error":"CSRF token validation failed"}. Wrapping once is safer
// than editing each call site, and it leaves GETs untouched.
(function () {
    if (window.__ahgCsrfFetchWrapped) { return; }
    window.__ahgCsrfFetchWrapped = true;

    var token = '<?php echo htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES); ?>';
    if (!token) { return; }

    var original = window.fetch;
    window.fetch = function (input, init) {
        init = init || {};
        var method = (init.method || (typeof input === 'object' && input && input.method) || 'GET').toUpperCase();
        var url = (typeof input === 'string') ? input : (input && input.url) || '';
        var sameOrigin = !/^https?:\/\//i.test(url) || 0 === url.indexOf(window.location.origin);

        if ('GET' !== method && 'HEAD' !== method && sameOrigin) {
            var headers = new Headers(init.headers || (typeof input === 'object' && input ? input.headers : undefined) || {});
            if (!headers.has('X-CSRF-TOKEN')) { headers.set('X-CSRF-TOKEN', token); }
            init.headers = headers;
        }
        return original.call(this, input, init);
    };
})();
</script>

<?php end_slot(); ?>
<?php // Sort options carry "field|direction"; split them into the two inputs the
      // listing reads. Called through data-ahg-call: an inline onchange is
      // blocked by the enforcing CSP.
echo ahg_script_block(<<<'JS'
function favoritesSortChange(sel) {
  var parts = sel.value.split('|');
  sel.form.querySelector('[name=sortDir]').value = parts[1];
  sel.value = parts[0];
  sel.form.submit();
}
JS); ?>
