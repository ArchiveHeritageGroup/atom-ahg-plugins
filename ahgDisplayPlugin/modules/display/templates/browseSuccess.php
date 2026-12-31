<?php decorate_with($sf_request->getParameter('view') === 'full' ? 'layout_1col' : 'layout_2col'); ?>
<?php use_helper('Date') ?>
<?php
// Get limit from action (respects hits_per_page setting)
$limit = (int) ($sf_data->getRaw('limit') ?: $sf_request->getParameter('limit', sfConfig::get('app_hits_per_page', 30)));
if ($limit < 10) $limit = 10;
if ($limit > 100) $limit = 100;

$page = (int) $sf_request->getParameter('page', 1);
$sort = $sf_request->getParameter('sort', 'date');
$sortDir = $sf_request->getParameter('dir', 'desc');
$viewMode = $sf_request->getParameter('view', 'card');
$typeFilter = $sf_request->getParameter('type');
$creatorFilter = $sf_request->getParameter('creator');
$placeFilter = $sf_request->getParameter('place');
$subjectFilter = $sf_request->getParameter('subject');
$genreFilter = $sf_request->getParameter('genre');
$levelFilter = $sf_request->getParameter('level');
$mediaFilter = $sf_request->getParameter('media');
$repoFilter = $sf_request->getParameter('repo');
$hasDigital = $sf_request->getParameter('hasDigital');
$parentId = $sf_request->getParameter('parent') ?: $sf_request->getParameter('ancestor');

// Get data from action
$total = $sf_data->getRaw('total') ?: 0;
$totalPages = $sf_data->getRaw('totalPages') ?: 1;
$parent = $sf_data->getRaw('parent');

// WCAG 2.4.2 (#213 F-09): every browse and search page was titled with the site name
// alone, so tabs and history entries could not be told apart.
$titleQuery = trim((string) $sf_request->getParameter('query', ''));
if ('' !== $titleQuery) {
    $pageTitle = __('Search results for "%1%" (%2%)', ['%1%' => $titleQuery, '%2%' => $total]);
} elseif ($parent) {
    $pageTitle = __('Browse %1%', ['%1%' => $parent->title ?: __('[Untitled]')]);
} else {
    $pageTitle = __('Browse collections');
}
// getTitle() is already escaped, so escape only the new part.
$sf_response->setTitle(esc_specialchars($pageTitle).' - '.$sf_response->getTitle(), false);
$digitalObjectCount = $sf_data->getRaw('digitalObjectCount') ?: 0;
$objects = $sf_data->getRaw('objects') ?: [];
$types = $sf_data->getRaw('types') ?: [];
$creators = $sf_data->getRaw('creators') ?: [];
$places = $sf_data->getRaw('places') ?: [];
$subjects = $sf_data->getRaw('subjects') ?: [];
$genres = $sf_data->getRaw('genres') ?: [];
$levels = $sf_data->getRaw('levels') ?: [];
$mediaTypes = $sf_data->getRaw('mediaTypes') ?: [];
$repositories = $sf_data->getRaw('repositories') ?: [];
$materialTypes = $sf_data->getRaw('materialTypes') ?: [];
$conditionGrades = $sf_data->getRaw('conditionGrades') ?: [];
$acquisitionMethods = $sf_data->getRaw('acquisitionMethods') ?: [];
$circulationStatuses = $sf_data->getRaw('circulationStatuses') ?: [];
$materialTypeFilter = $sf_request->getParameter('materialType');
$conditionGradeFilter = $sf_request->getParameter('conditionGrade');
$acquisitionMethodFilter = $sf_request->getParameter('acquisitionMethod');
$circulationStatusFilter = $sf_request->getParameter('circulationStatus');
$workTypes = $sf_data->getRaw('workTypes') ?: [];
$materialsList = $sf_data->getRaw('materialsList') ?: [];
$creationPlaces = $sf_data->getRaw('creationPlaces') ?: [];
$museumRepositories = $sf_data->getRaw('museumRepositories') ?: [];
$workTypeFilter = $sf_request->getParameter('workType');
$materialsFilter = $sf_request->getParameter('materials');
$creationPlaceFilter = $sf_request->getParameter('creationPlace');
$museumRepositoryFilter = $sf_request->getParameter('museumRepository');
  $languages = $sf_data->getRaw('languages') ?: [];
  $languageFilter = $sf_request->getParameter('language');

// Fuzzy search data from action
$didYouMean = $sf_data->getRaw('didYouMean');
$correctedQuery = $sf_data->getRaw('correctedQuery');
$originalQuery = $sf_data->getRaw('originalQuery');
$esAssistedSearch = $sf_data->getRaw('esAssistedSearch');

// Discovery integration data
$discoveryMode = $sf_data->getRaw('discoveryMode') ?: false;
$discoveryExpanded = $sf_data->getRaw('discoveryExpanded') ?: null;
$discoveryMeta = $sf_data->getRaw('discoveryMeta') ?: [];

// Why a result ranks where it does (#292): a button per result, opened on demand only.
$explainQuery = (string) ($sf_data->getRaw('queryFilter') ?? '');
$explainOn = $sf_data->getRaw('explainRankOn') && '' !== trim($explainQuery);
$explainBtn = function ($obj, $extra = '') use ($explainOn) {
    if (!$explainOn) {
        return '';
    }
    $title = $obj->title ?: __('Untitled');

    return '<button type="button" class="btn btn-outline-secondary btn-sm ahg-explain-rank'.$extra.'" data-id="'.(int) $obj->id.'" data-title="'.esc_entities($title).'" aria-haspopup="dialog" aria-label="'.esc_entities(__('Why is "%1%" here?', ['%1%' => $title])).'" title="'.__('Why is this result here?').'"><i class="fas fa-question-circle" aria-hidden="true"></i></button>';
};

// Separate broken records (no slug) - admin-only diagnostics
$isAdmin = $sf_user->isAuthenticated() && $sf_user->isAdministrator();
$brokenItems = [];
$validObjects = [];
foreach ($objects as $obj) {
    if (empty($obj->slug)) {
        $brokenItems[] = $obj;
    } else {
        $validObjects[] = $obj;
    }
}
$objects = $validObjects;

// Build filter params for URLs
$fp = [
    'type' => $typeFilter,
    'parent' => $parentId,
    'topLevel' => $sf_request->getParameter('topLevel'),
    'query' => $sf_request->getParameter('query'),
    'creator' => $creatorFilter,
    'subject' => $subjectFilter,
    'place' => $placeFilter,
    'genre' => $genreFilter,
    'level' => $levelFilter,
    'media' => $mediaFilter,
    'repo' => $repoFilter,
    'hasDigital' => $hasDigital,
    'view' => $viewMode,
    'limit' => $limit,
    'sort' => $sort,
    'dir' => $sortDir,
    'materialType' => $materialTypeFilter,
    'conditionGrade' => $conditionGradeFilter,
    'acquisitionMethod' => $acquisitionMethodFilter,
    'circulationStatus' => $circulationStatusFilter,
    'workType' => $workTypeFilter,
    'materials' => $materialsFilter,
    'creationPlace' => $creationPlaceFilter,
    'museumRepository' => $museumRepositoryFilter,
    'language' => $languageFilter,
];
// Vocabulary facets an administrator chose (#257), kept in links as vf[taxonomy]=term
$vocabFacets = $sf_data->getRaw('vocabFacets') ?: [];
$vocabFilters = $sf_data->getRaw('vocabFilters') ?: [];
foreach ($vocabFilters as $vfTid => $vfTerm) { $fp['vf[' . $vfTid . ']'] = $vfTerm; }
// Every active search parameter of this request (built once in the action) rides
// along, so page links and facet links keep the whole advanced search.
$fp = array_merge($fp, $sf_data->getRaw('searchParams') ?: []);

$typeConfig = [
  'archive' => ['icon' => 'fa-archive', 'color' => 'success', 'label' => 'Archive'],
  'museum' => ['icon' => 'fa-landmark', 'color' => 'warning', 'label' => 'Museum'],
  'gallery' => ['icon' => 'fa-palette', 'color' => 'info', 'label' => 'Gallery'],
  'library' => ['icon' => 'fa-book', 'color' => 'primary', 'label' => 'Library'],
  'dam' => ['icon' => 'fa-images', 'color' => 'danger', 'label' => 'Photo/DAM'],
];
$limitOptions = [10, 30, 50, 100];
$sortLabels = [
  'date' => 'Date modified',
  'title' => 'Title',
  'identifier' => 'Identifier',
  'refcode' => 'Reference code',
  'startdate' => 'Start date',
  'enddate' => 'End date',
];
if ($discoveryMode) {
  $sortLabels = array_merge(['relevance' => 'Relevance'], $sortLabels);
}

function buildUrl($fp, $add = [], $remove = [], $keepPage = false) {
    // Drop only unset filters. A bare array_filter() also discards '0', which
    // silently lost topLevel=0 ("do not restrict to top level") from every
    // pagination and facet link - page 2 reverted to top-level only and all
    // item-level records disappeared. Any filter whose valid value is 0 or '0'
    // was affected, not just topLevel.
    $active = array_filter(
        $fp,
        static fn ($v) => null !== $v && '' !== $v && [] !== $v
    );
    $params = array_merge(['module' => 'display', 'action' => 'browse'], $active, $add);
    foreach ($remove as $key) { unset($params[$key]); }
    if (!$keepPage && !isset($add['page'])) { unset($params['page']); }
    return url_for($params);
}

function getItemUrl($obj) {
    switch ($obj->object_type) {
        case 'library':
            return url_for(['module' => 'library', 'action' => 'index', 'slug' => $obj->slug]);
        case 'museum':
            return url_for(['module' => 'museum', 'action' => 'index', 'slug' => $obj->slug]);
        default:
            return url_for('@slug?slug=' . $obj->slug);
    }
}
?>

<?php slot('title'); ?>
  <div class="multiline-header d-flex align-items-center mb-3">
    <i class="fas fa-folder-open fa-2x text-muted me-3"></i>
    <div class="flex-grow-1">
      <h1 class="mb-0 text-success"><?php echo __('Showing %1% results', ['%1%' => $total]); ?></h1>
      <span class="small text-muted">
        <?php if ($parent): ?><?php echo __('in'); ?> <?php echo esc_entities($parent->title ?: '[Untitled]') ?><?php else: ?><?php echo __('GLAM Browser'); ?><?php endif ?>
      </span>
    </div>
    <!-- Semantic Search Button -->
    <button type="button" class="btn btn-primary ms-3" id="openSemanticSearchBtn">
      <i class="fas fa-brain me-1"></i>
      <span class="d-none d-md-inline"><?php echo __('Semantic Search'); ?></span>
      <span class="d-md-none"><?php echo __('Search'); ?></span>
    </button>
  </div>
  <script <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>>
  function openSemanticModal() {
    var modal = document.getElementById('semanticSearchModal');
    var backdrop = document.getElementById('semanticSearchBackdrop');
    if (!modal || !backdrop) { console.error('Modal not found'); return; }
    modal.style.display = 'block';
    backdrop.style.display = 'block';
    setTimeout(function() {
      modal.classList.add('show');
      backdrop.classList.add('show');
    }, 10);
    document.body.classList.add('modal-open');
    var input = document.getElementById('semantic-query-input');
    if (input) setTimeout(function() { input.focus(); }, 100);
  }
  function closeSemanticModal() {
    var modal = document.getElementById('semanticSearchModal');
    var backdrop = document.getElementById('semanticSearchBackdrop');
    if (!modal || !backdrop) return;
    modal.classList.remove('show');
    backdrop.classList.remove('show');
    setTimeout(function() {
      modal.style.display = 'none';
      backdrop.style.display = 'none';
    }, 150);
    document.body.classList.remove('modal-open');
  }
  // Wire the open/close buttons here rather than with inline onclick= handlers,
  // which CSP (script-src without unsafe-inline) blocks - that is why the modal
  // buttons did nothing in the console errors.
  function wireSemanticButtons() {
    var openBtn = document.getElementById('openSemanticSearchBtn');
    if (openBtn) { openBtn.addEventListener('click', openSemanticModal); }
    document.querySelectorAll('.js-close-semantic').forEach(function(b) {
      b.addEventListener('click', closeSemanticModal);
    });
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', wireSemanticButtons);
  } else {
    wireSemanticButtons();
  }
  </script>
<?php end_slot(); ?>

<?php slot('sidebar'); ?>
  <nav aria-label="<?php echo __('Filter results'); ?>">
  <div class="card mb-3 glam-filter-header">
    <div class="card-body py-2 text-white text-center">
      <i class="fas fa-filter"></i> <?php echo __('Narrow your results by:'); ?>
    </div>
  </div>

  <!-- GLAM Type Facet - OPEN by default -->
  <?php if (!empty($types)): ?>
  <div class="card mb-2">
    <div class="card-header bg-light py-2 cursor-pointer" role="button" tabindex="0" aria-expanded="true" aria-controls="facetType" data-bs-toggle="collapse" data-bs-target="#facetType">
      <strong><?php echo __('GLAM Type'); ?></strong> <i class="fas fa-chevron-down float-end"></i>
    </div>
    <div class="collapse show" id="facetType">
      <ul class="list-group list-group-flush">
        <li class="list-group-item d-flex justify-content-between align-items-center py-1 <?php echo !$typeFilter ? 'active' : '' ?>">
          <a href="<?php echo buildUrl($fp, [], ['type']) ?>" class="text-decoration-none small <?php echo !$typeFilter ? 'text-white' : '' ?>">
            <?php echo __('All'); ?>
          </a>
        </li>
        <?php foreach ($types as $type): ?>
          <?php $cfg = $typeConfig[$type->object_type] ?? ['icon' => 'fa-question', 'color' => 'secondary', 'label' => ucfirst($type->object_type)]; ?>
          <?php $isActive = $typeFilter === $type->object_type; ?>
          <li class="list-group-item d-flex justify-content-between align-items-center py-1 <?php echo $isActive ? 'active' : '' ?>">
            <a href="<?php echo $isActive ? buildUrl($fp, [], ['type']) : buildUrl($fp, ['type' => $type->object_type]) ?>" class="text-decoration-none small <?php echo $isActive ? 'text-white' : '' ?>">
              <i class="fas <?php echo $cfg['icon'] ?> text-<?php echo $isActive ? 'white' : $cfg['color'] ?>"></i>
              <?php echo $cfg['label'] ?>
            </a>
            <span class="badge bg-<?php echo $isActive ? 'light text-dark' : 'secondary' ?> rounded-pill"><?php echo $type->count ?></span>
          </li>
        <?php endforeach ?>
      </ul>
    </div>
  </div>
  <?php endif ?>

  <!-- Creator Facet - CLOSED by default -->
  <?php if (!empty($creators)): ?>
  <div class="card mb-2">
    <div class="card-header bg-light py-2 cursor-pointer" role="button" tabindex="0" aria-expanded="false" aria-controls="facetCreator" data-bs-toggle="collapse" data-bs-target="#facetCreator">
      <strong><?php echo __('Creator'); ?></strong> <i class="fas fa-chevron-down float-end"></i>
    </div>
    <div class="collapse" id="facetCreator">
      <ul class="list-group list-group-flush">
        <li class="list-group-item d-flex justify-content-between align-items-center py-1 <?php echo !$creatorFilter ? 'active' : '' ?>">
          <a href="<?php echo buildUrl($fp, [], ['creator']) ?>" class="text-decoration-none small <?php echo !$creatorFilter ? 'text-white' : '' ?>">
            <?php echo __('All'); ?>
          </a>
        </li>
        <?php foreach ($creators as $creator): ?>
          <?php $isActive = $creatorFilter == $creator->id; ?>
          <li class="list-group-item d-flex justify-content-between align-items-center py-1 <?php echo $isActive ? 'active' : '' ?>">
            <a href="<?php echo $isActive ? buildUrl($fp, [], ['creator']) : buildUrl($fp, ['creator' => $creator->id]) ?>" class="text-decoration-none small text-truncate facet-link <?php echo $isActive ? 'text-white' : '' ?>">
              <?php echo esc_entities($creator->name) ?>
            </a>
            <span class="badge bg-<?php echo $isActive ? 'light text-dark' : 'secondary' ?> rounded-pill"><?php echo $creator->count ?></span>
          </li>
        <?php endforeach ?>
      </ul>
    </div>
  </div>
  <?php endif ?>

  <!-- Place Facet - CLOSED by default -->
  <?php if (!empty($places)): ?>
  <div class="card mb-2">
    <div class="card-header bg-light py-2 cursor-pointer" role="button" tabindex="0" aria-expanded="false" aria-controls="facetPlace" data-bs-toggle="collapse" data-bs-target="#facetPlace">
      <strong><?php echo __('Place'); ?></strong> <i class="fas fa-chevron-down float-end"></i>
    </div>
    <div class="collapse" id="facetPlace">
      <ul class="list-group list-group-flush">
        <li class="list-group-item d-flex justify-content-between align-items-center py-1 <?php echo !$placeFilter ? 'active' : '' ?>">
          <a href="<?php echo buildUrl($fp, [], ['place']) ?>" class="text-decoration-none small <?php echo !$placeFilter ? 'text-white' : '' ?>">
            <?php echo __('All'); ?>
          </a>
        </li>
        <?php foreach ($places as $place): ?>
          <?php $isActive = $placeFilter == $place->id; ?>
          <li class="list-group-item d-flex justify-content-between align-items-center py-1 <?php echo $isActive ? 'active' : '' ?>">
            <a href="<?php echo $isActive ? buildUrl($fp, [], ['place']) : buildUrl($fp, ['place' => $place->id]) ?>" class="text-decoration-none small text-truncate facet-link <?php echo $isActive ? 'text-white' : '' ?>">
              <?php echo esc_entities($place->name) ?>
            </a>
            <span class="badge bg-<?php echo $isActive ? 'light text-dark' : 'secondary' ?> rounded-pill"><?php echo $place->count ?></span>
          </li>
        <?php endforeach ?>
      </ul>
    </div>
  </div>
  <?php endif ?>

  <!-- Subject Facet - CLOSED by default -->
  <?php if (!empty($subjects)): ?>
  <div class="card mb-2">
    <div class="card-header bg-light py-2 cursor-pointer" role="button" tabindex="0" aria-expanded="false" aria-controls="facetSubject" data-bs-toggle="collapse" data-bs-target="#facetSubject">
      <strong><?php echo __('Subject'); ?></strong> <i class="fas fa-chevron-down float-end"></i>
    </div>
    <div class="collapse" id="facetSubject">
      <ul class="list-group list-group-flush">
        <li class="list-group-item d-flex justify-content-between align-items-center py-1 <?php echo !$subjectFilter ? 'active' : '' ?>">
          <a href="<?php echo buildUrl($fp, [], ['subject']) ?>" class="text-decoration-none small <?php echo !$subjectFilter ? 'text-white' : '' ?>">
            <?php echo __('All'); ?>
          </a>
        </li>
        <?php foreach ($subjects as $subject): ?>
          <?php $isActive = $subjectFilter == $subject->id; ?>
          <li class="list-group-item d-flex justify-content-between align-items-center py-1 <?php echo $isActive ? 'active' : '' ?>">
            <a href="<?php echo $isActive ? buildUrl($fp, [], ['subject']) : buildUrl($fp, ['subject' => $subject->id]) ?>" class="text-decoration-none small text-truncate facet-link <?php echo $isActive ? 'text-white' : '' ?>">
              <?php echo esc_entities($subject->name) ?>
            </a>
            <span class="badge bg-<?php echo $isActive ? 'light text-dark' : 'secondary' ?> rounded-pill"><?php echo $subject->count ?></span>
          </li>
        <?php endforeach ?>
      </ul>
    </div>
  </div>
  <?php endif ?>

  <!-- Genre Facet - CLOSED by default -->
  <?php if (!empty($genres)): ?>
  <div class="card mb-2">
    <div class="card-header bg-light py-2 cursor-pointer" role="button" tabindex="0" aria-expanded="false" aria-controls="facetGenre" data-bs-toggle="collapse" data-bs-target="#facetGenre">
      <strong><?php echo __('Genre'); ?></strong> <i class="fas fa-chevron-down float-end"></i>
    </div>
    <div class="collapse" id="facetGenre">
      <ul class="list-group list-group-flush">
        <li class="list-group-item d-flex justify-content-between align-items-center py-1 <?php echo !$genreFilter ? 'active' : '' ?>">
          <a href="<?php echo buildUrl($fp, [], ['genre']) ?>" class="text-decoration-none small <?php echo !$genreFilter ? 'text-white' : '' ?>">
            <?php echo __('All'); ?>
          </a>
        </li>
        <?php foreach ($genres as $genre): ?>
          <?php $isActive = $genreFilter == $genre->id; ?>
          <li class="list-group-item d-flex justify-content-between align-items-center py-1 <?php echo $isActive ? 'active' : '' ?>">
            <a href="<?php echo $isActive ? buildUrl($fp, [], ['genre']) : buildUrl($fp, ['genre' => $genre->id]) ?>" class="text-decoration-none small text-truncate facet-link <?php echo $isActive ? 'text-white' : '' ?>">
              <?php echo esc_entities($genre->name) ?>
            </a>
            <span class="badge bg-<?php echo $isActive ? 'light text-dark' : 'secondary' ?> rounded-pill"><?php echo $genre->count ?></span>
          </li>
        <?php endforeach ?>
      </ul>
    </div>
  </div>
  <?php endif ?>

  <!-- Vocabulary facets chosen in GLAM browse settings (#257) - CLOSED by default unless in use -->
  <?php foreach ($vocabFacets as $vfTid => $vf): ?>
  <?php if (empty($vf['terms'])) { continue; } $vfKey = 'vf[' . $vfTid . ']'; $vfActive = $vocabFilters[$vfTid] ?? null; ?>
  <div class="card mb-2">
    <div class="card-header bg-light py-2 cursor-pointer" role="button" tabindex="0" aria-expanded="<?php echo $vfActive ? 'true' : 'false' ?>" aria-controls="facetVocab<?php echo (int) $vfTid ?>" data-bs-toggle="collapse" data-bs-target="#facetVocab<?php echo (int) $vfTid ?>">
      <strong><?php echo esc_entities($vf['name']) ?></strong> <i class="fas fa-chevron-down float-end"></i>
    </div>
    <div class="collapse<?php echo $vfActive ? ' show' : '' ?>" id="facetVocab<?php echo (int) $vfTid ?>">
      <ul class="list-group list-group-flush">
        <li class="list-group-item d-flex justify-content-between align-items-center py-1 <?php echo !$vfActive ? 'active' : '' ?>">
          <a href="<?php echo buildUrl($fp, [], [$vfKey]) ?>" class="text-decoration-none small <?php echo !$vfActive ? 'text-white' : '' ?>">
            <?php echo __('All'); ?>
          </a>
        </li>
        <?php foreach ($vf['terms'] as $vfTerm): ?>
          <?php $isActive = $vfActive == $vfTerm->id; ?>
          <li class="list-group-item d-flex justify-content-between align-items-center py-1 <?php echo $isActive ? 'active' : '' ?>">
            <a href="<?php echo $isActive ? buildUrl($fp, [], [$vfKey]) : buildUrl($fp, [$vfKey => $vfTerm->id]) ?>" class="text-decoration-none small text-truncate facet-link <?php echo $isActive ? 'text-white' : '' ?>">
              <?php echo esc_entities($vfTerm->name) ?>
            </a>
            <span class="badge bg-<?php echo $isActive ? 'light text-dark' : 'secondary' ?> rounded-pill"><?php echo $vfTerm->count ?></span>
          </li>
        <?php endforeach ?>
      </ul>
    </div>
  </div>
  <?php endforeach ?>

  <!-- Level Facet - CLOSED by default -->
  <?php if (!empty($levels)): ?>
  <div class="card mb-2">
    <div class="card-header bg-light py-2 cursor-pointer" role="button" tabindex="0" aria-expanded="false" aria-controls="facetLevel" data-bs-toggle="collapse" data-bs-target="#facetLevel">
      <strong><?php echo __('Level of description'); ?></strong> <i class="fas fa-chevron-down float-end"></i>
    </div>
    <div class="collapse" id="facetLevel">
      <ul class="list-group list-group-flush">
        <li class="list-group-item d-flex justify-content-between align-items-center py-1 <?php echo !$levelFilter ? 'active' : '' ?>">
          <a href="<?php echo buildUrl($fp, [], ['level']) ?>" class="text-decoration-none small <?php echo !$levelFilter ? 'text-white' : '' ?>">
            <?php echo __('All'); ?>
          </a>
        </li>
        <?php foreach ($levels as $level): ?>
          <?php $isActive = $levelFilter == $level->id; ?>
          <li class="list-group-item d-flex justify-content-between align-items-center py-1 <?php echo $isActive ? 'active' : '' ?>">
            <a href="<?php echo $isActive ? buildUrl($fp, [], ['level']) : buildUrl($fp, ['level' => $level->id]) ?>" class="text-decoration-none small <?php echo $isActive ? 'text-white' : '' ?>">
              <?php echo esc_entities($level->name) ?>
            </a>
            <span class="badge bg-<?php echo $isActive ? 'light text-dark' : 'secondary' ?> rounded-pill"><?php echo $level->count ?></span>
          </li>
        <?php endforeach ?>
      </ul>
    </div>
  </div>
  <?php endif ?>

  <!-- Media Type Facet - CLOSED by default -->
  <?php if (!empty($mediaTypes)): ?>
  <div class="card mb-2">
    <div class="card-header bg-light py-2 cursor-pointer" role="button" tabindex="0" aria-expanded="false" aria-controls="facetMedia" data-bs-toggle="collapse" data-bs-target="#facetMedia">
      <strong><?php echo __('Media type'); ?></strong> <i class="fas fa-chevron-down float-end"></i>
    </div>
    <div class="collapse" id="facetMedia">
      <ul class="list-group list-group-flush">
        <li class="list-group-item d-flex justify-content-between align-items-center py-1 <?php echo !$mediaFilter ? 'active' : '' ?>">
          <a href="<?php echo buildUrl($fp, [], ['media']) ?>" class="text-decoration-none small <?php echo !$mediaFilter ? 'text-white' : '' ?>">
            <?php echo __('All'); ?>
          </a>
        </li>
        <?php foreach ($mediaTypes as $media): ?>
          <?php $isActive = $mediaFilter === $media->media_type; ?>
          <li class="list-group-item d-flex justify-content-between align-items-center py-1 <?php echo $isActive ? 'active' : '' ?>">
            <a href="<?php echo $isActive ? buildUrl($fp, [], ['media']) : buildUrl($fp, ['media' => $media->media_type]) ?>" class="text-decoration-none small <?php echo $isActive ? 'text-white' : '' ?>">
              <i class="fas fa-<?php echo match($media->media_type) { 'image' => 'image', 'video' => 'video', 'audio' => 'music', 'application' => 'file-alt', default => 'file' } ?>"></i>
              <?php echo ucfirst($media->media_type) ?>
            </a>
            <span class="badge bg-<?php echo $isActive ? 'light text-dark' : 'secondary' ?> rounded-pill"><?php echo $media->count ?></span>
          </li>
        <?php endforeach ?>
      </ul>
    </div>
  </div>
  <?php endif ?>

  <!-- Library + Museum Facets - auto-hide when empty (irrelevant sectors) -->
  <?php
  $libraryFacets = [
      ['var' => $materialTypes,       'label' => __('Material type'),      'param' => 'materialType',      'selected' => $materialTypeFilter,      'id' => 'facetMaterial'],
      ['var' => $conditionGrades,     'label' => __('Condition'),          'param' => 'conditionGrade',    'selected' => $conditionGradeFilter,    'id' => 'facetCondition'],
      ['var' => $acquisitionMethods,  'label' => __('Acquisition method'), 'param' => 'acquisitionMethod', 'selected' => $acquisitionMethodFilter, 'id' => 'facetAcquisition'],
      ['var' => $circulationStatuses, 'label' => __('Circulation status'), 'param' => 'circulationStatus', 'selected' => $circulationStatusFilter, 'id' => 'facetCirculation'],
      ['var' => $workTypes,           'label' => __('Work type'),          'param' => 'workType',          'selected' => $workTypeFilter,          'id' => 'facetWorkType'],
      ['var' => $materialsList,       'label' => __('Materials'),          'param' => 'materials',         'selected' => $materialsFilter,         'id' => 'facetMaterials'],
      ['var' => $creationPlaces,      'label' => __('Place of creation'),  'param' => 'creationPlace',     'selected' => $creationPlaceFilter,     'id' => 'facetCreationPlace'],
      ['var' => $museumRepositories,  'label' => __('Museum repository'),  'param' => 'museumRepository',  'selected' => $museumRepositoryFilter,  'id' => 'facetMuseumRepository'],
  ];
  foreach ($libraryFacets as $lf):
      if (empty($lf['var'])) continue;
  ?>
  <div class="card mb-2">
    <div class="card-header bg-light py-2 cursor-pointer" role="button" tabindex="0" aria-expanded="false" aria-controls="<?php echo $lf['id'] ?>" data-bs-toggle="collapse" data-bs-target="#<?php echo $lf['id'] ?>">
      <strong><?php echo esc_entities($lf['label']) ?></strong> <i class="fas fa-chevron-down float-end"></i>
    </div>
    <div class="collapse" id="<?php echo $lf['id'] ?>">
      <ul class="list-group list-group-flush">
        <li class="list-group-item d-flex justify-content-between align-items-center py-1 <?php echo empty($lf['selected']) ? 'active' : '' ?>">
          <a href="<?php echo buildUrl($fp, [], [$lf['param']]) ?>" class="text-decoration-none small <?php echo empty($lf['selected']) ? 'text-white' : '' ?>">
            <?php echo __('All'); ?>
          </a>
        </li>
        <?php foreach ($lf['var'] as $row): ?>
          <?php $isActive = ($lf['selected'] ?? '') === $row->id; ?>
          <li class="list-group-item d-flex justify-content-between align-items-center py-1 <?php echo $isActive ? 'active' : '' ?>">
            <a href="<?php echo $isActive ? buildUrl($fp, [], [$lf['param']]) : buildUrl($fp, [$lf['param'] => $row->id]) ?>" class="text-decoration-none small <?php echo $isActive ? 'text-white' : '' ?>">
              <span class="facet-link text-truncate" title="<?php echo esc_entities(ucfirst(str_replace('_', ' ', $row->name))) ?>">
                <?php echo esc_entities(ucfirst(str_replace('_', ' ', $row->name))) ?>
              </span>
            </a>
            <span class="badge bg-<?php echo $isActive ? 'light text-dark' : 'secondary' ?> rounded-pill"><?php echo $row->count ?></span>
          </li>
        <?php endforeach ?>
      </ul>
    </div>
  </div>
  <?php endforeach ?>

  <!-- Repository Facet - CLOSED by default -->
  <?php if (!empty($repositories)): ?>
  <div class="card mb-2">
    <div class="card-header bg-light py-2 cursor-pointer" role="button" tabindex="0" aria-expanded="false" aria-controls="facetRepo" data-bs-toggle="collapse" data-bs-target="#facetRepo">
      <strong><?php echo __('Repository'); ?></strong> <i class="fas fa-chevron-down float-end"></i>
    </div>
    <div class="collapse" id="facetRepo">
      <ul class="list-group list-group-flush">
        <li class="list-group-item d-flex justify-content-between align-items-center py-1 <?php echo !$repoFilter ? 'active' : '' ?>">
          <a href="<?php echo buildUrl($fp, [], ['repo']) ?>" class="text-decoration-none small <?php echo !$repoFilter ? 'text-white' : '' ?>">
            <?php echo __('All'); ?>
          </a>
        </li>
        <?php foreach ($repositories as $repo): ?>
          <?php $isActive = $repoFilter == $repo->id; ?>
          <li class="list-group-item d-flex justify-content-between align-items-center py-1 <?php echo $isActive ? 'active' : '' ?>">
            <a href="<?php echo $isActive ? buildUrl($fp, [], ['repo']) : buildUrl($fp, ['repo' => $repo->id]) ?>" class="text-decoration-none small text-truncate facet-link <?php echo $isActive ? 'text-white' : '' ?>">
              <?php echo esc_entities($repo->name) ?>
            </a>
            <span class="badge bg-<?php echo $isActive ? 'light text-dark' : 'secondary' ?> rounded-pill"><?php echo $repo->count ?></span>
          </li>
        <?php endforeach ?>
      </ul>
    </div>
  </div>
  <?php endif ?>

  <!-- Language Facet - CLOSED by default (typically few distinct languages) -->
  <?php if (!empty($languages)): ?>
  <div class="card mb-2">
    <div class="card-header bg-light py-2 cursor-pointer" role="button" tabindex="0" aria-expanded="false" aria-controls="facetLang" data-bs-toggle="collapse" data-bs-target="#facetLang">
      <strong><?php echo __('Language'); ?></strong> <i class="fas fa-chevron-down float-end"></i>
    </div>
    <div class="collapse" id="facetLang">
      <ul class="list-group list-group-flush">
        <li class="list-group-item d-flex justify-content-between align-items-center py-1 <?php echo !$languageFilter ? 'active' : '' ?>">
          <a href="<?php echo buildUrl($fp, [], ['language']) ?>" class="text-decoration-none small <?php echo !$languageFilter ? 'text-white' : '' ?>">
            <?php echo __('All'); ?>
          </a>
        </li>
        <?php foreach ($languages as $lang): ?>
          <?php $isActive = $languageFilter === $lang->id; ?>
          <li class="list-group-item d-flex justify-content-between align-items-center py-1 <?php echo $isActive ? 'active' : '' ?>">
            <a href="<?php echo $isActive ? buildUrl($fp, [], ['language']) : buildUrl($fp, ['language' => $lang->id]) ?>" class="text-decoration-none small <?php echo $isActive ? 'text-white' : '' ?>">
              <?php $lang_labels = ['en' => 'English', 'af' => 'Afrikaans', 'afr' => 'Afrikaans', 'zu' => 'Zulu', 'xho' => 'Xhosa', 'nso' => 'Northern Sotho', 'sot' => 'Sotho', 'tsn' => 'Tswana', 'ven' => 'Venda', 'tso' => 'Tsonga', 'ssw' => 'Swazi', 'nto' => 'Ndebele', 'de' => 'German', 'fr' => 'French', 'es' => 'Spanish', 'pt' => 'Portuguese', 'nl' => 'Dutch', 'it' => 'Italian', 'ru' => 'Russian', 'zh' => 'Chinese', 'ja' => 'Japanese', 'ko' => 'Korean', 'ar' => 'Arabic', 'he' => 'Hebrew', 'hi' => 'Hindi', 'la' => 'Latin', 'el' => 'Greek', 'fa' => 'Persian']; echo esc_entities($lang_labels[$lang->name] ?? strtoupper($lang->name)); ?>
            </a>
            <span class="badge bg-<?php echo $isActive ? 'light text-dark' : 'secondary' ?> rounded-pill"><?php echo $lang->count ?></span>
          </li>
        <?php endforeach ?>
      </ul>
    </div>
  </div>
  <?php endif ?>
  </nav>
<?php end_slot(); ?>

<?php slot('before-content'); ?>
<style <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>>
/* Semantic-search modal backdrop: hidden by default via this (nonce'd) stylesheet.
   It must NOT rely on an inline data-ahg-style="display:none" attribute - CSP style-src
   drops inline style attributes, which left this transparent full-screen backdrop
   (position:fixed, z-index:1050) covering the page and swallowing every click, so
   browse loaded but was completely unresponsive. The open/close JS toggles
   element.style.display (a CSSOM write, which CSP does allow) over this rule. */
#semanticSearchBackdrop { display: none; }
/* Resizable table columns */
.table-resizable th { position: relative; min-width: 50px; }
.table-resizable th .resize-handle { position: absolute; right: 0; top: 0; bottom: 0; width: 8px; cursor: col-resize; background: transparent; z-index: 10; }
.table-resizable th .resize-handle:hover, .table-resizable th .resize-handle.resizing { background: rgba(29, 106, 82, 0.3); }
.table-resizable th.resizing { user-select: none; }
/* GLAM Browse utilities */
.glam-filter-header { background-color: var(--bs-primary, #1d6a52); }
.cursor-pointer { cursor: pointer; }
.facet-link { max-width: 180px; }
.browse-table { font-size: 0.95rem; }
.col-thumb { width: 420px; }
.col-identifier { width: 120px; }
.col-level { width: 140px; }
.col-actions { width: 80px; }
.browse-thumb-lg { width: 400px; height: 400px; object-fit: cover; }
.browse-placeholder-lg { width: 400px; height: 400px; }
.grid-img-wrapper { height: 120px; overflow: hidden; }
.grid-img { max-height: 120px; object-fit: cover; }
.full-img-bg { background: #f8f9fa; min-height: 400px; }
.full-img { width: 100%; height: 100%; object-fit: contain; position: absolute; top: 0; left: 0; }
.card-img-browse { max-height: 150px; object-fit: contain; }
.browse-hidden { display: none; }
/* WCAG 1.4.3 (#213 F-06): the theme draws the active facet item light grey, so the white
   "All" link sat at 1.3:1. AHG green with white text is about 12:1. */
[id^="facet"] .list-group-item.active { background-color: #10373E; border-color: #10373E; }
[id^="facet"] .list-group-item.active > a:not(.btn) { color: #fff !important; }
</style>
  <!-- Active Filters -->
  <div class="d-flex flex-wrap gap-2 mb-3">
    <?php if ($topLevelOnly): ?>
      <a href="<?php echo buildUrl($fp, ['topLevel' => '0'], []) ?>" class="badge bg-primary p-2 text-decoration-none text-white">
        <?php echo __("Only top-level descriptions"); ?> <i class="fas fa-times ms-1"></i>
      </a>
    <?php endif ?>
    <?php if ($typeFilter): $cfg = $typeConfig[$typeFilter] ?? ['icon' => 'fa-tag', 'color' => 'secondary', 'label' => ucfirst($typeFilter)]; ?>
      <a href="<?php echo buildUrl($fp, [], ['type']) ?>" class="badge bg-<?php echo $cfg['color'] ?> p-2 text-decoration-none text-white">
        <i class="fas <?php echo $cfg['icon'] ?>"></i> <?php echo $cfg['label'] ?> <i class="fas fa-times ms-1"></i>
      </a>
    <?php endif ?>
    <?php if ($creatorFilter): $name = ''; foreach($creators as $c) if($c->id == $creatorFilter) $name = $c->name; ?>
      <a href="<?php echo buildUrl($fp, [], ['creator']) ?>" class="badge bg-info p-2 text-decoration-none text-white">
        <?php echo __('Creator'); ?>: <?php echo esc_entities($name) ?> <i class="fas fa-times ms-1"></i>
      </a>
    <?php endif ?>
    <?php if ($levelFilter): $name = ''; foreach($levels as $l) if($l->id == $levelFilter) $name = $l->name; ?>
      <a href="<?php echo buildUrl($fp, [], ['level']) ?>" class="badge bg-secondary p-2 text-decoration-none text-white">
        <?php echo __('Level'); ?>: <?php echo esc_entities($name) ?> <i class="fas fa-times ms-1"></i>
      </a>
    <?php endif ?>
    <?php if ($repoFilter): $name = ''; foreach($repositories as $r) if($r->id == $repoFilter) $name = $r->name; ?>
      <a href="<?php echo buildUrl($fp, [], ['repo']) ?>" class="badge bg-dark p-2 text-decoration-none text-white">
        <?php echo __('Repository'); ?>: <?php echo esc_entities($name) ?> <i class="fas fa-times ms-1"></i>
      </a>
    <?php endif ?>
    <?php if ($hasDigital): ?>
      <a href="<?php echo buildUrl($fp, [], ['hasDigital']) ?>" class="badge bg-info p-2 text-decoration-none text-white">
        <?php echo __('With digital objects'); ?> <i class="fas fa-times ms-1"></i>
      </a>
    <?php endif ?>
    <?php if ($parent): ?>
      <a href="<?php echo buildUrl($fp, [], ['parent']) ?>" class="badge bg-dark p-2 text-decoration-none text-white">
        <i class="fas fa-folder"></i> <?php echo esc_entities($parent->title ?: '[Untitled]') ?> <i class="fas fa-times ms-1"></i>
      </a>
    <?php endif ?>
    <?php if ($languageFilter): ?>
      <?php $lang_labels = ['en' => 'English', 'af' => 'Afrikaans', 'afr' => 'Afrikaans', 'zu' => 'Zulu', 'xho' => 'Xhosa', 'nso' => 'Northern Sotho', 'sot' => 'Sotho', 'tsn' => 'Tswana', 'ven' => 'Venda', 'tso' => 'Tsonga', 'ssw' => 'Swazi', 'nto' => 'Ndebele', 'de' => 'German', 'fr' => 'French', 'es' => 'Spanish', 'pt' => 'Portuguese', 'nl' => 'Dutch', 'it' => 'Italian', 'ru' => 'Russian', 'zh' => 'Chinese', 'ja' => 'Japanese', 'ko' => 'Korean', 'ar' => 'Arabic', 'he' => 'Hebrew', 'hi' => 'Hindi', 'la' => 'Latin', 'el' => 'Greek', 'fa' => 'Persian']; $langName = $lang_labels[$languageFilter] ?? strtoupper($languageFilter); ?>
      <a href="<?php echo buildUrl($fp, [], ['language']) ?>" class="badge bg-info p-2 text-decoration-none text-white">
        <?php echo __('Language'); ?>: <?php echo esc_entities($langName) ?> <i class="fas fa-times ms-1"></i>
      </a>
    <?php endif ?>
  </div>
  <?php if (!empty($lowerLevelCount)): ?>
    <div class="alert alert-info d-flex flex-wrap align-items-center gap-2" role="status">
      <span><?php echo __('%1% result(s) at lower levels.', ['%1%' => number_format($lowerLevelCount)]); ?></span>
      <a class="btn btn-sm btn-primary" href="<?php echo buildUrl($fp, ['topLevel' => '0'], []) ?>"><?php echo __('Show all levels'); ?></a>
    </div>
  <?php endif ?>

  <?php // Fuzzy search alerts ?>
  <?php if ($correctedQuery && $originalQuery !== $correctedQuery): ?>
    <div class="alert alert-success d-flex align-items-center mb-3" role="alert">
      <i class="fas fa-spell-check me-2"></i>
      <div>
        <?php echo __('Showing results for'); ?> <strong><?php echo esc_entities($correctedQuery); ?></strong>.
        <a href="<?php echo buildUrl($fp, ['query' => $originalQuery, 'noCorrect' => 1]); ?>" class="alert-link ms-1">
          <?php echo __('Search instead for'); ?> <em><?php echo esc_entities($originalQuery); ?></em>
        </a>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($didYouMean): ?>
    <div class="alert alert-info d-flex align-items-center mb-3" role="alert">
      <i class="fas fa-lightbulb me-2"></i>
      <div>
        <?php echo __('Did you mean:'); ?>
        <a href="<?php echo buildUrl($fp, ['query' => $didYouMean]); ?>" class="alert-link fw-bold">
          <?php echo esc_entities($didYouMean); ?>
        </a>?
      </div>
    </div>
  <?php endif; ?>

  <?php if ($esAssistedSearch && !$discoveryMode): ?>
    <div class="alert alert-warning d-flex align-items-center mb-3" role="alert">
      <i class="fas fa-search me-2"></i>
      <div>
        <?php echo __('Showing fuzzy matches from search index. Results may be approximate.'); ?>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($discoveryMode): ?>
    <div class="alert alert-info d-flex align-items-start mb-3" role="alert">
      <i class="fas fa-brain me-2 mt-1"></i>
      <div>
        <strong><?php echo __('AI-powered search'); ?></strong>
        - <?php echo $total; ?> <?php echo __('results ranked by relevance'); ?>
        <?php if ($discoveryExpanded): ?>
          <div class="mt-1 small text-muted">
            <?php if (!empty($discoveryExpanded['synonyms'])): ?>
              <span class="me-2"><i class="fas fa-plus-circle"></i> <?php echo __('Synonyms'); ?>: <?php echo esc_entities(implode(', ', array_slice($discoveryExpanded['synonyms'], 0, 5))); ?></span>
            <?php endif; ?>
            <?php if (!empty($discoveryExpanded['entityTerms'])): ?>
              <span class="me-2"><i class="fas fa-user-tag"></i> <?php echo __('Entities'); ?>: <?php echo esc_entities(implode(', ', array_slice($discoveryExpanded['entityTerms'], 0, 5))); ?></span>
            <?php endif; ?>
            <?php if ($discoveryExpanded['dateRange']): ?>
              <span><i class="fas fa-calendar"></i> <?php echo esc_entities($discoveryExpanded['dateRange']['label'] ?? ''); ?></span>
            <?php endif; ?>
          </div>
        <?php endif; ?>
        <a href="<?php echo buildUrl($fp, ['discovery' => '0']); ?>" class="small text-muted"><?php echo __('Switch to classic search'); ?></a>
      </div>
    </div>
  <?php endif; ?>
<?php end_slot(); ?>

<?php slot('content'); ?>

  <?php if ($isAdmin && !empty($brokenItems)): ?>
  <div class="alert alert-danger alert-dismissible fade show mb-3" role="alert">
    <h6 class="alert-heading mb-2"><i class="fas fa-exclamation-triangle me-1"></i> Data integrity issues detected (<?php echo count($brokenItems); ?> record<?php echo count($brokenItems) > 1 ? 's' : ''; ?>) <span class="fw-normal text-muted">(Administrator view only)</span></h6>
    <p class="small mb-2">The following records have no slug and cannot be linked. They are excluded from browse results. Run <code>php symfony propel:generate-slugs</code> to fix, or delete if they are test data.</p>
    <table class="table table-sm table-bordered mb-0 small bg-white">
      <thead><tr><th>ID</th><th>Title</th><th>Identifier</th><th>Level</th><th>Type</th><th>Issue</th></tr></thead>
      <tbody>
        <?php foreach ($brokenItems as $broken): ?>
        <tr>
          <td><code><?php echo $broken->id; ?></code></td>
          <td><?php echo esc_entities($broken->title ?: '[Untitled]'); ?></td>
          <td><?php echo esc_entities($broken->identifier ?: '-'); ?></td>
          <td><?php echo esc_entities($broken->level_name ?: '-'); ?></td>
          <td><?php echo ucfirst($broken->object_type ?: '?'); ?></td>
          <td><span class="text-danger">Missing slug</span></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
  <?php endif; ?>

  <?php include_partial("displaySearch/glamAdvancedSearchEnhancements"); ?>
  <?php include_partial("displaySearch/glamAdvancedSearch"); ?>
  <!-- Toolbar -->
  <div class="d-flex flex-wrap gap-2 mb-3">
    <?php if ($sf_user->isAuthenticated()): ?>
    <a href="<?php echo url_for(array_merge(['module' => 'display', 'action' => 'print'], array_filter($fp))) ?>" target="_blank" class="btn btn-success btn-sm"><i class="fas fa-print"></i> <?php echo __('Print'); ?></a>
    <a href="<?php echo url_for(array_merge(['module' => 'display', 'action' => 'exportCsv'], array_filter($fp))) ?>" class="btn btn-success btn-sm"><i class="fas fa-download"></i> <?php echo __('CSV'); ?></a>
    <?php endif; ?>
    <?php if (!empty($citeKey)): ?>
    <form method="post" action="<?php echo url_for('@glam_cite') ?>" class="d-inline">
      <input type="hidden" name="key" value="<?php echo htmlspecialchars($citeKey, ENT_QUOTES) ?>">
      <input type="hidden" name="_ahg_csrf_token" value="<?php echo htmlspecialchars(\AtomFramework\Services\CsrfService::generateToken(), ENT_QUOTES) ?>">
      <button type="submit" class="btn btn-outline-success btn-sm" title="<?php echo __('A stable link and a citation for these results'); ?>"><i class="fas fa-quote-right" aria-hidden="true"></i> <?php echo __('Cite'); ?></button>
    </form>
    <?php endif; ?>
    <a href="<?php echo buildUrl($fp, ['view' => 'card']) ?>" class="btn btn-sm <?php echo $viewMode === 'card' ? 'btn-success' : 'btn-outline-success' ?>" title="<?php echo __('Card view'); ?>" aria-label="<?php echo __('Card view'); ?>"><i class="fas fa-th-large"></i></a>
    <a href="<?php echo buildUrl($fp, ['view' => 'grid']) ?>" class="btn btn-sm <?php echo $viewMode === 'grid' ? 'btn-success' : 'btn-outline-success' ?>" title="<?php echo __('Grid view'); ?>" aria-label="<?php echo __('Grid view'); ?>"><i class="fas fa-th"></i></a>
    <a href="<?php echo buildUrl($fp, ['view' => 'table']) ?>" class="btn btn-sm <?php echo $viewMode === 'table' ? 'btn-success' : 'btn-outline-success' ?>" title="<?php echo __('Table view'); ?>" aria-label="<?php echo __('Table view'); ?>"><i class="fas fa-list"></i></a>
    <a href="<?php echo buildUrl($fp, ['view' => 'full']) ?>" class="btn btn-sm <?php echo $viewMode === 'full' ? 'btn-success' : 'btn-outline-success' ?>" title="<?php echo __('Full width'); ?>" aria-label="<?php echo __('Full width'); ?>"><i class="fas fa-bars"></i></a>

    <!-- Top-level grouping toggle: when active, the result set is limited to
         IOs whose parent_id = 1 (root collections / fonds / record groups),
         so the browse reads as a top-level summary instead of every leaf. -->
    <a href="<?php echo buildUrl($fp, ['topLevel' => $topLevelOnly === '1' ? '0' : '1']) ?>"
       class="btn btn-sm <?php echo $topLevelOnly === '1' ? 'btn-success' : 'btn-outline-success' ?>"
       title="<?php echo __('Group by top level only'); ?>"
       aria-label="<?php echo __('Group by top level only'); ?>"
       role="button" data-ahg-toggle-link
       aria-pressed="<?php echo $topLevelOnly === '1' ? 'true' : 'false' ?>"><i class="fas fa-layer-group" aria-hidden="true"></i></a>

    <div class="dropdown">
      <button class="btn btn-success btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown"><?php echo $limit ?>/<?php echo __('page'); ?></button>
      <ul class="dropdown-menu">
        <?php foreach ($limitOptions as $opt): ?>
          <li><a class="dropdown-item <?php echo $limit == $opt ? 'active' : '' ?>" href="<?php echo buildUrl($fp, ['limit' => $opt]) ?>"><?php echo $opt ?></a></li>
        <?php endforeach ?>
      </ul>
    </div>
    
    <div class="dropdown ms-auto">
      <button class="btn btn-success btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown"><?php echo __('Sort'); ?>: <?php echo $sortLabels[$sort] ?? 'Title' ?></button>
      <ul class="dropdown-menu">
        <?php foreach ($sortLabels as $sortKey => $sortLabel): ?>
          <li><a class="dropdown-item <?php echo $sort === $sortKey ? 'active' : '' ?>" href="<?php echo buildUrl($fp, ['sort' => $sortKey]) ?>"><?php echo $sortLabel ?></a></li>
        <?php endforeach ?>
      </ul>
    </div>
    
    <div class="dropdown">
      <button class="btn btn-success btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown"><?php echo $sortDir === 'asc' ? __('Asc') : __('Desc') ?></button>
      <ul class="dropdown-menu">
        <li><a class="dropdown-item <?php echo $sortDir === 'asc' ? 'active' : '' ?>" href="<?php echo buildUrl($fp, ['dir' => 'asc']) ?>"><?php echo __('Ascending'); ?></a></li>
        <li><a class="dropdown-item <?php echo $sortDir === 'desc' ? 'active' : '' ?>" href="<?php echo buildUrl($fp, ['dir' => 'desc']) ?>"><?php echo __('Descending'); ?></a></li>
      </ul>
    </div>
  </div>

  <!-- Digital Objects Info -->
  <div class="d-flex justify-content-between align-items-center mb-3">
    <small class="text-muted"><?php echo $digitalObjectCount ?> <?php echo __('with digital objects'); ?></small>
    <?php if (!$hasDigital): ?>
      <a href="<?php echo buildUrl($fp, ['hasDigital' => 1]) ?>" class="btn btn-outline-success btn-sm"><i class="fas fa-image"></i> <?php echo __('With digital objects'); ?></a>
    <?php endif ?>
  </div>

  <!-- Results Info -->
  <div class="mb-3 text-muted small">
    <?php echo __('Results %1% to %2% of %3%', ['%1%' => min((($page - 1) * $limit) + 1, $total), '%2%' => min($page * $limit, $total), '%3%' => $total]); ?>
  </div>

  <!-- Results -->
  <?php if ($viewMode === 'table'): ?>
    <div class="table-responsive">
      <table class="table table-hover table-resizable browse-table">
        <thead class="table-light">
          <tr>
            <th class="col-thumb"><?php echo __('Image'); ?></th>
            <th><?php echo __('Title'); ?></th>
            <th class="col-identifier"><?php echo __('Identifier'); ?></th>
            <th class="col-level"><?php echo __('Level'); ?></th>
            <th class="col-level"><?php echo __('Type'); ?></th>
            <th class="col-actions"><?php echo __('Actions'); ?></th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($objects)): ?>
            <tr><td colspan="6" class="text-center text-muted py-5"><i class="fas fa-inbox fa-3x mb-3"></i><br><?php echo __('No results'); ?></td></tr>
          <?php else: ?>
            <?php foreach ($objects as $obj): $cfg = $typeConfig[$obj->object_type] ?? ['icon' => 'fa-file', 'color' => 'secondary']; ?>
              <tr>
                <td class="text-center p-2">
                  <?php if ($obj->thumbnail): ?>
                    <a href="<?php echo getItemUrl($obj) ?>"><img src="<?php echo $obj->thumbnail ?>" alt="<?php echo esc_entities($obj->title ?: __('Untitled')) ?>" class="rounded img-thumbnail browse-thumb-lg"></a>
                  <?php else: ?>
                    <a href="<?php echo getItemUrl($obj) ?>" aria-label="<?php echo esc_entities($obj->title ?: __('Untitled')) ?>"><div class="bg-light rounded d-flex align-items-center justify-content-center browse-placeholder-lg"><i class="fas <?php echo $cfg['icon'] ?> fa-5x text-<?php echo $cfg['color'] ?>"></i></div></a>
                  <?php endif ?>
                </td>
                <td class="align-middle">
                  <a href="<?php echo getItemUrl($obj) ?>" class="text-success text-decoration-none fw-semibold"><?php echo esc_entities($obj->title ?: '[Untitled]') ?></a>
                  <?php if ($obj->scope_and_content): ?>
                    <p class="text-muted mb-1 small"><?php echo esc_entities(mb_substr($obj->scope_and_content, 0, 200)) ?>...</p>
                  <?php endif ?>
                  <?php if ($obj->child_count > 0): ?>
                    <a href="<?php echo buildUrl($fp, ['parent' => $obj->id]) ?>" class="text-muted small"><i class="fas fa-folder"></i> <?php echo $obj->child_count ?></a>
                  <?php endif ?>
                </td>
                <td class="align-middle small"><?php echo esc_entities($obj->identifier ?: '-') ?></td>
                <td class="align-middle"><span class="badge bg-light text-dark small"><?php echo esc_entities($obj->level_name ?: '-') ?></span></td>
                <td class="align-middle"><span class="badge bg-<?php echo $cfg['color'] ?> small"><?php echo ucfirst($obj->object_type ?: '?') ?></span></td>
                <td class="align-middle">
                  <div class="d-flex flex-column gap-1">
                    <a href="<?php echo getItemUrl($obj) ?>" class="btn btn-outline-success btn-sm" aria-label="<?php echo __('View'); ?>"><i class="fas fa-eye"></i></a>
                    <button class="btn btn-outline-success btn-sm clipboard" data-clipboard-slug="<?php echo $obj->slug; ?>" data-clipboard-type="informationObject" data-tooltip="true" data-title="Add to clipboard" data-alt-title="Remove from clipboard" aria-label="<?php echo __('Add to clipboard'); ?>"><i class="fas fa-paperclip"></i></button>
                    <?php echo $explainBtn($obj); ?>
                  </div>
                </td>
              </tr>
            <?php endforeach ?>
          <?php endif ?>
        </tbody>
      </table>
    </div>
  <?php elseif ($viewMode === 'grid'): ?>
    <!-- GRID VIEW -->
    <?php if (empty($objects)): ?>
      <div class="text-center text-muted py-5"><i class="fas fa-inbox fa-4x mb-3"></i><h2 class="h4"><?php echo __('No results'); ?></h2></div>
    <?php else: ?>
      <div class="row row-cols-2 row-cols-md-4 row-cols-lg-6 g-3">
        <?php foreach ($objects as $obj): $cfg = $typeConfig[$obj->object_type] ?? ['icon' => 'fa-file', 'color' => 'secondary', 'label' => 'Unknown']; ?>
          <div class="col">
            <div class="card h-100 shadow-sm">
              <div class="card-img-top bg-light d-flex align-items-center justify-content-center grid-img-wrapper">
                <?php if ($obj->thumbnail): ?>
                  <a href="<?php echo getItemUrl($obj) ?>"><img src="<?php echo $obj->thumbnail ?>" alt="<?php echo esc_entities($obj->title ?: __('Untitled')) ?>" class="img-fluid grid-img"></a>
                <?php else: ?>
                  <a href="<?php echo getItemUrl($obj) ?>" aria-label="<?php echo esc_entities($obj->title ?: __('Untitled')) ?>"><i class="fas <?php echo $cfg['icon'] ?> fa-3x text-<?php echo $cfg['color'] ?>"></i></a>
                <?php endif ?>
              </div>
              <div class="card-body p-2">
                <a href="<?php echo getItemUrl($obj) ?>" class="text-success text-decoration-none small d-block text-truncate"><?php echo esc_entities($obj->title ?: '[Untitled]') ?></a>
                <?php echo $explainBtn($obj, ' mt-1'); ?>
              </div>
            </div>
          </div>
        <?php endforeach ?>
      </div>
    <?php endif ?>
  <?php elseif ($viewMode === 'full'): ?>
    <!-- FULL WIDTH VIEW -->
    <?php if (empty($objects)): ?>
      <div class="text-center text-muted py-5"><i class="fas fa-inbox fa-4x mb-3"></i><h2 class="h4"><?php echo __('No results'); ?></h2></div>
    <?php else: ?>
      <?php foreach ($objects as $obj): $cfg = $typeConfig[$obj->object_type] ?? ['icon' => 'fa-file', 'color' => 'secondary', 'label' => 'Unknown']; ?>
        <div class="card mb-3 shadow-sm">
          <div class="row g-0">
            <div class="col-12 col-md-6 position-relative overflow-hidden full-img-bg">
              <?php if ($obj->thumbnail): ?>
                <a href="<?php echo getItemUrl($obj) ?>" class="d-block w-100 h-100"><img src="<?php echo $obj->thumbnail ?>" alt="<?php echo esc_entities($obj->title ?: __('Untitled')) ?>" class="rounded full-img"></a>
              <?php else: ?>
                <a href="<?php echo getItemUrl($obj) ?>" class="d-flex align-items-center justify-content-center w-100 h-100" aria-label="<?php echo esc_entities($obj->title ?: __('Untitled')) ?>"><i class="fas <?php echo $cfg['icon'] ?> fa-5x text-<?php echo $cfg['color'] ?>"></i></a>
              <?php endif ?>
            </div>
            <div class="col-12 col-md-6">
              <div class="card-body">
                <h3 class="h4 card-title"><a href="<?php echo getItemUrl($obj) ?>" class="text-success text-decoration-none"><?php echo esc_entities($obj->title ?: '[Untitled]') ?></a></h3>
                <p class="card-text mb-2"><span class="badge bg-<?php echo $cfg['color'] ?>"><?php echo $cfg['label'] ?></span> <span class="badge bg-light text-dark"><?php echo esc_entities($obj->level_name ?: '-') ?></span></p>
                <?php if ($obj->identifier): ?><p class="card-text"><strong><?php echo __('Identifier'); ?>:</strong> <?php echo esc_entities($obj->identifier) ?></p><?php endif ?>
                <?php if ($obj->scope_and_content): ?><p class="card-text text-muted"><?php echo esc_entities(mb_substr($obj->scope_and_content, 0, 500)) ?>...</p><?php endif ?>
                <a href="<?php echo getItemUrl($obj) ?>" class="btn btn-success"><?php echo __('View'); ?></a>
                <?php echo $explainBtn($obj, ' ms-1'); ?>
              </div>
            </div>
          </div>
        </div>
      <?php endforeach ?>
    <?php endif ?>
  <?php else: ?>
    <!-- CARD VIEW (default) -->
    <?php if (empty($objects)): ?>
      <div class="text-center text-muted py-5"><i class="fas fa-inbox fa-4x mb-3"></i><h2 class="h4"><?php echo __('No results'); ?></h2></div>
    <?php else: ?>
      <?php foreach ($objects as $obj): $cfg = $typeConfig[$obj->object_type] ?? ['icon' => 'fa-file', 'color' => 'secondary', 'label' => 'Unknown']; ?>
        <div class="card mb-2 shadow-sm">
          <div class="row g-0">
            <div class="col-md-2 d-flex align-items-center justify-content-center p-2 bg-light">
              <?php if ($obj->thumbnail): ?>
                <a href="<?php echo getItemUrl($obj) ?>"><img src="<?php echo $obj->thumbnail ?>" alt="<?php echo esc_entities($obj->title ?: __('Untitled')) ?>" class="img-fluid rounded card-img-browse"></a>
              <?php else: ?>
                <a href="<?php echo getItemUrl($obj) ?>" aria-label="<?php echo esc_entities($obj->title ?: __('Untitled')) ?>"><i class="fas <?php echo $cfg['icon'] ?> fa-4x text-<?php echo $cfg['color'] ?>"></i></a>
              <?php endif ?>
            </div>
            <div class="col-md-9">
              <div class="card-body py-2">
                <h3 class="h6 card-title mb-1">
                  <a href="<?php echo getItemUrl($obj) ?>" class="text-success text-decoration-none"><?php echo esc_entities($obj->title ?: '[Untitled]') ?></a>
                </h3>
                <p class="card-text mb-1 small">
                  <span class="text-success"><?php echo esc_entities($obj->identifier ?: '') ?></span>
                  <?php if ($obj->level_name): ?><span class="mx-1">&middot;</span><?php echo esc_entities($obj->level_name) ?><?php endif ?>
                  <?php if ($obj->child_count > 0): ?><span class="mx-1">&middot;</span><a href="<?php echo buildUrl($fp, ['parent' => $obj->id]) ?>" class="text-decoration-underline"><i class="fas fa-folder" aria-hidden="true"></i> <?php echo $obj->child_count ?><span class="visually-hidden"> <?php echo __('child records'); ?></span></a><?php endif ?>
                </p>
                <?php if ($obj->scope_and_content): ?>
                  <p class="card-text text-muted small mb-1"><?php echo esc_entities(mb_substr($obj->scope_and_content, 0, 150)) ?>...</p>
                <?php endif ?>
                <span class="badge bg-<?php echo $cfg['color'] ?>"><?php echo $cfg['label'] ?></span>
              </div>
            </div>
            <div class="col-md-1 d-flex flex-column align-items-center justify-content-center border-start gap-1">
              <a href="<?php echo getItemUrl($obj) ?>" class="btn btn-outline-success btn-sm" aria-label="<?php echo __('View'); ?>"><i class="fas fa-eye"></i></a><button class="btn btn-outline-success btn-sm clipboard" data-clipboard-slug="<?php echo $obj->slug; ?>" data-clipboard-type="informationObject" data-tooltip="true" data-title="Add to clipboard" data-alt-title="Remove from clipboard" aria-label="<?php echo __('Add to clipboard'); ?>"><i class="fas fa-paperclip"></i></button><?php echo $explainBtn($obj); ?>
            </div>
          </div>
          <?php if ($discoveryMode && isset($discoveryMeta[$obj->id])): ?>
            <?php
              $meta = $discoveryMeta[$obj->id];
              $reasons = $meta['match_reasons'] ?? [];
              $score = $meta['score'] ?? 0;
              $highlights = $meta['highlights'] ?? [];
              $matchedEntities = $meta['matched_entities'] ?? [];
              $entityTypes = $meta['entity_types'] ?? '';
              $relationship = $meta['relationship'] ?? null;
              $fieldLabels = [
                'i18n.en.title' => 'Title', 'i18n.en.scopeAndContent' => 'Scope & Content',
                'i18n.en.archivalHistory' => 'Archival History',
                'subjects.i18n.en.name' => 'Subject', 'places.i18n.en.name' => 'Place',
                'creators.i18n.en.authorizedFormOfName' => 'Creator',
                'names.i18n.en.authorizedFormOfName' => 'Name',
              ];
            ?>
            <div class="card-footer bg-light border-top py-2 px-3">
              <div class="d-flex align-items-center flex-wrap gap-2 mb-1">
                <span class="text-muted small me-1"><i class="fas fa-chart-bar"></i> <?php echo __('Relevance'); ?>: <strong><?php echo round($score * 100); ?>%</strong></span>
                <span class="text-muted small">|</span>
                <?php foreach ($reasons as $reason):
                  $reasonLower = strtolower($reason);
                  if (strpos($reasonLower, 'keyword') !== false) { $rBg = 'success'; $rIcon = 'fa-search'; $rLabel = 'Keyword match'; }
                  elseif (strpos($reasonLower, 'entity') !== false) { $rBg = 'info'; $rIcon = 'fa-user-tag'; $rLabel = str_replace('ENTITY:', 'Entity: ', $reason); }
                  elseif (strpos($reasonLower, 'semantic') !== false) { $rBg = 'primary'; $rIcon = 'fa-brain'; $rLabel = 'Semantic match'; }
                  elseif (strpos($reasonLower, 'sibling') !== false) { $rBg = 'secondary'; $rIcon = 'fa-sitemap'; $rLabel = 'Related (sibling)'; }
                  elseif (strpos($reasonLower, 'child') !== false) { $rBg = 'secondary'; $rIcon = 'fa-level-down-alt'; $rLabel = 'Related (child)'; }
                  else { $rBg = 'dark'; $rIcon = 'fa-tag'; $rLabel = $reason; }
                ?>
                  <span class="badge text-bg-<?php echo $rBg; ?>"><i class="fas <?php echo $rIcon; ?> me-1"></i><?php echo esc_entities($rLabel); ?></span>
                <?php endforeach; ?>
              </div>
              <?php
                // Gather explanation lines from all strategies
                $explanations = [];

                // ES keyword highlights (matched text fragments with <em> tags)
                if (!empty($highlights)) {
                    foreach ($highlights as $field => $fragments) {
                        $label = $fieldLabels[$field] ?? ucfirst(preg_replace('/.*\./', '', $field));
                        $explanations[] = '<i class="fas fa-search text-success me-1"></i><strong>' . esc_entities($label) . ':</strong> ' . implode(' &hellip; ', array_slice($fragments, 0, 2));
                    }
                }

                // Entity matches (NER-detected entities)
                if (!empty($matchedEntities)) {
                    $typeMap = [];
                    $types = array_filter(explode(',', $entityTypes));
                    foreach ($matchedEntities as $i => $val) {
                        $t = trim($types[$i] ?? 'entity');
                        $typeMap[$t][] = $val;
                    }
                    foreach ($typeMap as $type => $vals) {
                        $typeLabel = ucfirst(str_replace('_', ' ', $type));
                        $explanations[] = '<i class="fas fa-user-tag text-info me-1"></i><strong>' . esc_entities($typeLabel) . ':</strong> ' . esc_entities(implode(', ', array_slice($vals, 0, 4)));
                    }
                }

                // Semantic (vector) match - show similarity context terms
                if (in_array('SEMANTIC', $reasons)) {
                    $simTerms = [];
                    if ($discoveryExpanded) {
                        foreach (($discoveryExpanded['keywords'] ?? []) as $kw) { $simTerms[] = $kw; }
                        foreach (($discoveryExpanded['synonyms'] ?? []) as $syn) { $simTerms[] = $syn; }
                        foreach (($discoveryExpanded['phrases'] ?? []) as $ph) { $simTerms[] = $ph; }
                    }
                    $simTerms = array_unique(array_filter($simTerms));
                    if (!empty($simTerms)) {
                        $termBadges = array_map(fn($t) => '<span class="badge bg-primary bg-opacity-25 text-primary fw-normal">' . esc_entities($t) . '</span>', array_slice($simTerms, 0, 8));
                        $explanations[] = '<i class="fas fa-brain text-primary me-1"></i>Semantic similarity: ' . implode(' ', $termBadges);
                    } else {
                        $explanations[] = '<i class="fas fa-brain text-primary me-1"></i>Matched by meaning - content is semantically similar to your query';
                    }
                }

                // Hierarchical relationship
                if ($relationship) {
                    $relType = $relationship['relationship_type'] ?? '';
                    $viaId = $relationship['via_object_id'] ?? 0;
                    if ($relType === 'sibling') {
                        $explanations[] = '<i class="fas fa-sitemap text-secondary me-1"></i>Related - sibling of a matching record';
                    } elseif ($relType === 'child') {
                        $explanations[] = '<i class="fas fa-level-down-alt text-secondary me-1"></i>Related - child of a matching record';
                    }
                }
              ?>
              <?php if (!empty($explanations)): ?>
                <div class="small text-muted mt-1">
                  <?php foreach ($explanations as $line): ?>
                    <div class="mb-0"><?php echo $line; ?></div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>
      <?php endforeach ?>
    <?php endif ?>
  <?php endif ?>

<?php end_slot(); ?>

<?php slot('after-content'); ?>
  <!-- Pagination -->
  <?php if ($totalPages > 1): ?>
    <nav class="mt-4">
      <ul class="pagination justify-content-center">
        <li class="page-item <?php echo $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?php echo buildUrl($fp, ['page' => $page - 1], [], true) ?>"><?php echo __('Previous'); ?></a></li>
        <?php for ($i = max(1, $page - 3); $i <= min($totalPages, $page + 3); $i++): ?>
          <li class="page-item <?php echo $i == $page ? 'active' : '' ?>"><a class="page-link" href="<?php echo buildUrl($fp, ['page' => $i], [], true) ?>"><?php echo $i ?></a></li>
        <?php endfor ?>
        <li class="page-item <?php echo $page >= $totalPages ? 'disabled' : '' ?>"><a class="page-link" href="<?php echo buildUrl($fp, ['page' => $page + 1], [], true) ?>"><?php echo __('Next'); ?></a></li>
      </ul>
    </nav>
  <?php endif ?>

  <!-- Semantic Search Modal -->
  <div class="modal-backdrop fade" id="semanticSearchBackdrop"></div>
<div class="modal fade" id="semanticSearchModal" tabindex="-1" aria-labelledby="semanticSearchModalLabel" aria-hidden="true" aria-modal="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title" id="semanticSearchModalLabel">
          <i class="fas fa-brain me-2"></i><?php echo __('Semantic Search'); ?>
        </h5>
        <button type="button" class="btn-close btn-close-white js-close-semantic" aria-label="<?php echo __('Close'); ?>"></button>
      </div>
      <form id="semantic-search-form" action="<?php echo url_for(['module' => 'display', 'action' => 'browse']); ?>" method="get">
        <div class="modal-body">
          <!-- Search Input -->
          <div class="mb-4">
            <label for="semantic-query-input" class="form-label fw-bold">
              <?php echo __('Search Query'); ?>
            </label>
            <div class="input-group input-group-lg">
              <span class="input-group-text"><i class="fas fa-search"></i></span>
              <input
                type="text"
                class="form-control"
                id="semantic-query-input"
                name="query"
                value="<?php echo htmlspecialchars($sf_request->getParameter('query', '')); ?>"
                placeholder="<?php echo __('Enter search terms...'); ?>"
                autofocus>
            </div>
          </div>

          <!-- Semantic Search Toggle -->
          <div class="card mb-4">
            <div class="card-body">
              <div class="form-check form-switch">
                <input
                  class="form-check-input"
                  type="checkbox"
                  id="modal-semantic-toggle"
                  name="semantic"
                  value="1"
                  <?php echo $sf_request->getParameter('semantic') == '1' ? 'checked' : ''; ?>>
                <label class="form-check-label fw-bold" for="modal-semantic-toggle">
                  <i class="fas fa-brain me-1 text-primary"></i>
                  <?php echo __('Enable Semantic Search'); ?>
                </label>
              </div>
              <p class="text-muted small mt-2 mb-0">
                <?php echo __('When enabled, your search will be expanded with synonyms and related terms. For example, searching for "archive" will also find "repository", "depot", "record office", etc.'); ?>
              </p>
            </div>
          </div>

          <!-- Query Expansion Preview -->
          <div id="expansion-preview" class="card bg-light browse-hidden">
            <div class="card-header">
              <i class="fas fa-expand-arrows-alt me-1"></i>
              <?php echo __('Query Expansion Preview'); ?>
            </div>
            <div class="card-body">
              <div id="expansion-loading" class="browse-hidden">
                <i class="fas fa-spinner fa-spin me-1"></i>
                <?php echo __('Loading expansions...'); ?>
              </div>
              <div id="expansion-content"></div>
            </div>
          </div>

          <!-- Hidden fields to preserve current filters -->
          <?php if ($typeFilter): ?><input type="hidden" name="type" value="<?php echo htmlspecialchars($typeFilter); ?>"><?php endif; ?>
          <?php if ($repoFilter): ?><input type="hidden" name="repo" value="<?php echo htmlspecialchars($repoFilter); ?>"><?php endif; ?>
          <?php if ($levelFilter): ?><input type="hidden" name="level" value="<?php echo htmlspecialchars($levelFilter); ?>"><?php endif; ?>
          <input type="hidden" name="view" value="<?php echo htmlspecialchars($viewMode); ?>">
          <input type="hidden" name="limit" value="<?php echo (int)$limit; ?>">
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary js-close-semantic">
            <i class="fas fa-times me-1"></i><?php echo __('Cancel'); ?>
          </button>
          <button type="submit" class="btn btn-primary">
            <i class="fas fa-search me-1"></i><?php echo __('Search'); ?>
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<script <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>>
document.addEventListener('DOMContentLoaded', function() {
  // aria-pressed is only valid on a button, so the toggle link has role="button";
  // a button also answers the Space key (WCAG 4.1.2, #213 F-30).
  document.querySelectorAll('[data-ahg-toggle-link]').forEach(function(a) {
    a.addEventListener('keydown', function(e) {
      if (' ' === e.key) { e.preventDefault(); a.click(); }
    });
  });
  var queryInput = document.getElementById('semantic-query-input');
  var semanticToggle = document.getElementById('modal-semantic-toggle');
  var expansionPreview = document.getElementById('expansion-preview');
  var expansionContent = document.getElementById('expansion-content');
  var expansionLoading = document.getElementById('expansion-loading');
  var debounceTimer = null;

  function updateExpansionPreview() {
    var query = queryInput.value.trim();
    var semanticEnabled = semanticToggle.checked;

    if (!query || !semanticEnabled) {
      expansionPreview.classList.add('browse-hidden');
      return;
    }

    expansionPreview.classList.remove('browse-hidden');
    expansionLoading.classList.remove('browse-hidden');
    expansionContent.innerHTML = '';

    fetch('<?php echo url_for(['module' => 'semanticSearchAdmin', 'action' => 'testExpand']); ?>?query=' + encodeURIComponent(query))
      .then(function(response) { return response.json(); })
      .then(function(data) {
        expansionLoading.classList.add('browse-hidden');
        if (data.success && Object.keys(data.expansions).length > 0) {
          var html = '';
          for (var term in data.expansions) {
            html += '<div class="mb-2"><strong>' + escapeHtml(term) + '</strong> <i class="fas fa-arrow-right text-muted mx-1"></i> ';
            html += data.expansions[term].map(function(s) {
              return '<span class="badge bg-secondary me-1">' + escapeHtml(s) + '</span>';
            }).join('');
            html += '</div>';
          }
          expansionContent.innerHTML = html;
        } else {
          expansionContent.innerHTML = '<span class="text-muted"><?php echo __('No expansions found for this query.'); ?></span>';
        }
      })
      .catch(function(error) {
        expansionLoading.classList.add('browse-hidden');
        expansionContent.innerHTML = '<span class="text-danger"><?php echo __('Error loading expansions'); ?></span>';
      });
  }

  function escapeHtml(text) {
    var div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
  }

  queryInput.addEventListener('input', function() {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(updateExpansionPreview, 500);
  });

  semanticToggle.addEventListener('change', updateExpansionPreview);

  // Store cached expansions for form submission
  var cachedExpansions = {};

  // Override updateExpansionPreview to cache results
  var originalUpdateExpansionPreview = updateExpansionPreview;
  updateExpansionPreview = function() {
    var query = queryInput.value.trim();
    var semanticEnabled = semanticToggle.checked;

    if (!query || !semanticEnabled) {
      expansionPreview.classList.add('browse-hidden');
      return;
    }

    expansionPreview.classList.remove('browse-hidden');
    expansionLoading.classList.remove('browse-hidden');
    expansionContent.innerHTML = '';

    fetch('<?php echo url_for(['module' => 'semanticSearchAdmin', 'action' => 'testExpand']); ?>?query=' + encodeURIComponent(query))
      .then(function(response) { return response.json(); })
      .then(function(data) {
        expansionLoading.classList.add('browse-hidden');
        if (data.success && Object.keys(data.expansions).length > 0) {
          // Cache the expansions
          cachedExpansions[query] = data.expansions;

          var html = '';
          for (var term in data.expansions) {
            html += '<div class="mb-2"><strong>' + escapeHtml(term) + '</strong> <i class="fas fa-arrow-right text-muted mx-1"></i> ';
            html += data.expansions[term].map(function(s) {
              return '<span class="badge bg-secondary me-1">' + escapeHtml(s) + '</span>';
            }).join('');
            html += '</div>';
          }
          expansionContent.innerHTML = html;
        } else {
          cachedExpansions[query] = null;
          expansionContent.innerHTML = '<span class="text-muted"><?php echo __('No expansions found for this query.'); ?></span>';
        }
      })
      .catch(function(error) {
        expansionLoading.classList.add('browse-hidden');
        expansionContent.innerHTML = '<span class="text-danger"><?php echo __('Error loading expansions'); ?></span>';
      });
  };

  // Helper function to get result count for a query
  function getResultCount(searchQuery, useSemantic) {
    var url = '<?php echo url_for(['module' => 'display', 'action' => 'browse']); ?>?query=' + encodeURIComponent(searchQuery) + '&limit=1';
    if (useSemantic) {
      url += '&semantic=1';
    }
    return fetch(url)
      .then(function(response) { return response.text(); })
      .then(function(html) {
        // Extract result count from the page
        var match = html.match(/Showing\s+(\d+)\s+results/i);
        return match ? parseInt(match[1]) : 0;
      })
      .catch(function() { return -1; });
  }

  // Form submission handler - expand query before submitting
  var searchForm = document.getElementById('semantic-search-form');
  searchForm.addEventListener('submit', function(e) {
    var query = queryInput.value.trim();
    var semanticEnabled = semanticToggle.checked;

    if (!semanticEnabled || !query) {
      return; // Let form submit normally
    }

    e.preventDefault();

    // Build expanded query
    var expandedQuery = query;
    var expansions = cachedExpansions[query];

    // If not cached, fetch first
    var fetchPromise = expansions !== undefined
      ? Promise.resolve({ expansions: expansions })
      : fetch('<?php echo url_for(['module' => 'semanticSearchAdmin', 'action' => 'testExpand']); ?>?query=' + encodeURIComponent(query))
          .then(function(r) { return r.json(); })
          .then(function(data) {
            cachedExpansions[query] = data.success ? data.expansions : null;
            return { expansions: cachedExpansions[query] };
          });

    fetchPromise.then(function(result) {
      var expandedTerms = [];
      if (result.expansions) {
        for (var term in result.expansions) {
          expandedTerms = expandedTerms.concat(result.expansions[term]);
        }
        if (expandedTerms.length > 0) {
          expandedQuery = query + ' ' + expandedTerms.join(' ');
        }
      }

      // Now get result counts for both queries
      // Submit form - server handles OR logic for semantic search
      searchForm.submit();
    });
  });

  var modal = document.getElementById('semanticSearchModal');
  modal.addEventListener('shown.bs.modal', function() {
    queryInput.focus();
    if (queryInput.value) {
      updateExpansionPreview();
    }
  });
});
</script>
<script <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>>
document.addEventListener('DOMContentLoaded', function() {
  var tables = document.querySelectorAll('.table-resizable');
  tables.forEach(function(table) {
    var headers = table.querySelectorAll('th');
    headers.forEach(function(th) {
      var handle = document.createElement('div');
      handle.className = 'resize-handle';
      th.appendChild(handle);
      var startX, startWidth;
      handle.addEventListener('mousedown', function(e) {
        startX = e.pageX;
        startWidth = th.offsetWidth;
        th.classList.add('resizing');
        handle.classList.add('resizing');
        document.addEventListener('mousemove', onMouseMove);
        document.addEventListener('mouseup', onMouseUp);
        e.preventDefault();
      });
      function onMouseMove(e) {
        var diff = e.pageX - startX;
        th.style.width = (startWidth + diff) + 'px';
        th.style.minWidth = (startWidth + diff) + 'px';
      }
      function onMouseUp() {
        th.classList.remove('resizing');
        handle.classList.remove('resizing');
        document.removeEventListener('mousemove', onMouseMove);
        document.removeEventListener('mouseup', onMouseUp);
      }
    });
  });
});
</script>
<?php if ($explainOn): ?>
<dialog id="ahg-explain-dialog" class="border rounded p-3" aria-labelledby="ahg-explain-title"
  data-url="<?php echo url_for(['module' => 'display', 'action' => 'explainRank']); ?>"
  data-query="<?php echo esc_entities($explainQuery); ?>"
  data-sort="<?php echo esc_entities((string) $sf_data->getRaw('sort')); ?>"
  data-loading="<?php echo __('Working it out...'); ?>"
  data-failed="<?php echo __('The explanation could not be loaded.'); ?>">
  <h2 class="h5" id="ahg-explain-title"><?php echo __('Why this result is here'); ?></h2>
  <p class="fw-semibold mb-2" id="ahg-explain-record"></p>
  <div id="ahg-explain-body" role="status" aria-live="polite"></div>
  <div class="text-end mt-2"><button type="button" class="btn btn-sm atom-btn-white" id="ahg-explain-close"><?php echo __('Close'); ?></button></div>
</dialog>
<script defer src="/plugins/ahgDisplayPlugin/web/js/explain-rank.js?v=1" <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>></script>
<?php endif; ?>
<?php end_slot(); ?>
