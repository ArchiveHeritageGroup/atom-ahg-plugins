<?php decorate_with('layout_1col'); ?>

<?php slot('title'); ?>
  <h1><?php echo __('Gallery Browse'); ?></h1>
<?php end_slot(); ?>

<?php slot('content'); ?>

<div class="container-fluid">
  <form method="get" action="<?php echo url_for(['module' => 'gallery', 'action' => 'browse']); ?>" class="row g-2 mb-3" role="search">
    <div class="col-sm-8 col-md-6">
      <label for="gallery-browse-query" class="visually-hidden"><?php echo __('Search gallery objects'); ?></label>
      <input type="search" id="gallery-browse-query" name="query" class="form-control" value="<?php echo esc_entities($sf_data->getRaw('query')); ?>" placeholder="<?php echo __('Title, object number, artist or medium'); ?>">
    </div>
    <div class="col-auto">
      <button type="submit" class="btn btn-primary"><i class="fas fa-search me-1" aria-hidden="true"></i><?php echo __('Search'); ?></button>
      <?php if ('' !== (string) $sf_data->getRaw('query')): ?>
        <a href="<?php echo url_for(['module' => 'gallery', 'action' => 'browse']); ?>" class="btn btn-outline-secondary"><?php echo __('Clear'); ?></a>
      <?php endif; ?>
    </div>
    <?php if ($sf_user->hasCredential(['administrator', 'editor'], false)): ?>
      <div class="col-auto ms-auto">
        <a href="<?php echo url_for(['module' => 'storageScan', 'action' => 'index']); ?>" class="btn btn-outline-secondary"><i class="fas fa-barcode me-1" aria-hidden="true"></i><?php echo __('Scan to find or move'); ?></a>
      </div>
    <?php endif; ?>
  </form>

  <div class="row mb-4">
    <div class="col">
      <?php if ('' !== (string) $sf_data->getRaw('query')): ?>
        <p class="text-muted"><?php echo __('%1% gallery objects match "%2%"', ['%1%' => $total, '%2%' => esc_entities($sf_data->getRaw('query'))]); ?></p>
      <?php else: ?>
        <p class="text-muted"><?php echo __('Showing %1% gallery objects', ['%1%' => $total]); ?></p>
      <?php endif; ?>
    </div>
  </div>

  <?php if (0 === (int) $total && '' !== (string) $sf_data->getRaw('query')): ?>
    <div class="alert alert-info"><?php echo __('No gallery objects match your search.'); ?></div>
  <?php endif; ?>

  <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-4 row-cols-xl-5 g-4">
    <?php foreach ($items as $item): ?>
      <div class="col">
        <div class="card h-100 shadow-sm">
          <a href="<?php echo url_for(['module' => 'gallery', 'action' => 'index', 'slug' => $item->slug]); ?>">
            <?php
              $thumbUrl = null;
              $is3D = false;
              
              // Check for thumbnail derivative
              if (!empty($item->thumb_path) && !empty($item->thumb_name)) {
                  $thumbUrl = $item->thumb_path . $item->thumb_name;
              }
              // Fallback to master for images
              elseif (!empty($item->master_path) && !empty($item->master_name)) {
                  $ext = strtolower(pathinfo($item->master_name, PATHINFO_EXTENSION));
                  if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
                      $thumbUrl = $item->master_path . $item->master_name;
                  }
                  $is3D = in_array($ext, ['glb', 'gltf', 'obj', 'stl', 'fbx', 'ply', 'dae']);
              }
            ?>
            <?php if ($thumbUrl): ?>
              <img src="<?php echo esc_entities($thumbUrl); ?>" 
                   class="card-img-top" 
                   alt="<?php echo esc_entities($item->title ?? ''); ?>"
                   data-ahg-style="height: 180px; object-fit: cover;">
            <?php elseif ($is3D): ?>
              <div class="card-img-top d-flex align-items-center justify-content-center bg-light" data-ahg-style="height: 180px;">
                <i class="fas fa-cube fa-4x text-primary"></i>
              </div>
            <?php else: ?>
              <div class="card-img-top d-flex align-items-center justify-content-center bg-light" data-ahg-style="height: 180px;">
                <i class="fas fa-image fa-4x text-muted"></i>
              </div>
            <?php endif; ?>
          </a>
          <div class="card-body">
            <h6 class="card-title text-truncate">
              <a href="<?php echo url_for(['module' => 'gallery', 'action' => 'index', 'slug' => $item->slug]); ?>" class="text-decoration-none">
                <?php echo esc_entities($item->title ?? $item->slug); ?>
              </a>
            </h6>
            <?php if (!empty($item->identifier)): ?>
              <p class="card-text small text-muted mb-0"><?php echo esc_entities($item->identifier); ?></p>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <?php if ($totalPages > 1): ?>
    <nav class="mt-4">
      <ul class="pagination justify-content-center">
        <?php if ($currentPage > 1): ?>
          <li class="page-item">
            <a class="page-link" href="<?php echo url_for(['module' => 'gallery', 'action' => 'browse', 'page' => $currentPage - 1, 'query' => $sf_data->getRaw('query') ?: null]); ?>">
              <i class="fas fa-chevron-left"></i>
            </a>
          </li>
        <?php endif; ?>
        
        <?php for ($i = max(1, $currentPage - 2); $i <= min($totalPages, $currentPage + 2); $i++): ?>
          <li class="page-item <?php echo $i == $currentPage ? 'active' : ''; ?>">
            <a class="page-link" href="<?php echo url_for(['module' => 'gallery', 'action' => 'browse', 'page' => $i, 'query' => $sf_data->getRaw('query') ?: null]); ?>">
              <?php echo $i; ?>
            </a>
          </li>
        <?php endfor; ?>
        
        <?php if ($currentPage < $totalPages): ?>
          <li class="page-item">
            <a class="page-link" href="<?php echo url_for(['module' => 'gallery', 'action' => 'browse', 'page' => $currentPage + 1, 'query' => $sf_data->getRaw('query') ?: null]); ?>">
              <i class="fas fa-chevron-right"></i>
            </a>
          </li>
        <?php endif; ?>
      </ul>
    </nav>
  <?php endif; ?>
</div>

<?php end_slot(); ?>
