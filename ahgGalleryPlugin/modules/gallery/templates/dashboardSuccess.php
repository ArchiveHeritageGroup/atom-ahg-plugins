<?php use_helper('Text'); ?>
<?php slot('title'); ?><?php echo __('Gallery Dashboard'); ?><?php end_slot(); ?>

<div class="container-fluid py-4">
  <div class="row mb-4">
    <div class="col-12">
      <h1><i class="fas fa-palette me-2"></i><?php echo __('Gallery Management'); ?></h1>
      <p class="lead text-muted"><?php echo __('Manage artwork and gallery items using CCO cataloguing standards'); ?></p>
    </div>
  </div>

  <!-- Statistics Row -->
  <div class="row mb-4">
    <div class="col-md-3">
      <div class="card bg-primary text-white">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-center">
            <div>
              <h6 class="card-title mb-0"><?php echo __('Total Items'); ?></h6>
              <h2 class="mb-0"><?php echo $totalItems; ?></h2>
            </div>
            <i class="fas fa-palette fa-2x opacity-50"></i>
          </div>
        </div>
      </div>
    </div>
    <div class="col-md-3">
      <div class="card bg-success text-white">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-center">
            <div>
              <h6 class="card-title mb-0"><?php echo __('With Media'); ?></h6>
              <h2 class="mb-0"><?php echo $itemsWithMedia; ?></h2>
            </div>
            <i class="fas fa-image fa-2x opacity-50"></i>
          </div>
        </div>
      </div>
    </div>
    <div class="col-md-3">
      <div class="card bg-info text-white">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-center">
            <div>
              <h6 class="card-title mb-0"><?php echo __('Without Media'); ?></h6>
              <h2 class="mb-0"><?php echo $totalItems - $itemsWithMedia; ?></h2>
            </div>
            <i class="fas fa-image fa-2x opacity-50"></i>
          </div>
        </div>
      </div>
    </div>
    <div class="col-md-3">
      <div class="card bg-warning text-dark">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-center">
            <div>
              <h6 class="card-title mb-0"><?php echo __('Media Coverage'); ?></h6>
              <h2 class="mb-0"><?php echo $totalItems > 0 ? round(($itemsWithMedia / $totalItems) * 100) : 0; ?>%</h2>
            </div>
            <i class="fas fa-chart-pie fa-2x opacity-50"></i>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Value row: latest valuation per object -->
  <?php $vs = $sf_data->getRaw('valueSummary'); ?>
  <div class="row mb-4" id="gallery-value-summary">
    <div class="col-md-4">
      <div class="card border-success h-100">
        <div class="card-body">
          <h6 class="card-title text-muted mb-1"><?php echo __('Total current value'); ?></h6>
          <h3 class="mb-0"><?php echo esc_specialchars(GalleryService::formatTotals($vs['totals'])); ?></h3>
          <small class="text-muted"><?php echo __('Latest valuation of each item, %1% of %2% items valued', ['%1%' => $vs['valued'], '%2%' => $vs['items']]); ?></small>
        </div>
      </div>
    </div>
    <div class="col-md-4">
      <div class="card border-info h-100">
        <div class="card-body">
          <h6 class="card-title text-muted mb-1"><?php echo __('Last valuation date'); ?></h6>
          <h3 class="mb-0"><?php echo $vs['lastDate'] ? date('j M Y', strtotime($vs['lastDate'])) : '-'; ?></h3>
          <a href="<?php echo url_for(['module' => 'galleryReports', 'action' => 'valuations']); ?>" class="small"><?php echo __('Valuations report'); ?></a>
        </div>
      </div>
    </div>
    <div class="col-md-4">
      <div class="card border-secondary h-100">
        <div class="card-body">
          <h6 class="card-title text-muted mb-1"><?php echo __('Gallery items'); ?></h6>
          <h3 class="mb-0"><?php echo (int) $vs['items']; ?></h3>
          <a href="<?php echo url_for(['module' => 'galleryReports', 'action' => 'exportItemsXlsx']); ?>" class="small"><i class="fas fa-file-excel me-1"></i><?php echo __('Export items (Excel)'); ?></a>
        </div>
      </div>
    </div>
  </div>

  <!-- Actions and Recent Items -->
  <div class="row">
    <div class="col-md-4">
      <div class="card mb-4">
        <div class="card-header bg-dark text-white">
          <h5 class="mb-0"><i class="fas fa-bolt me-2"></i><?php echo __('Quick Actions'); ?></h5>
        </div>
        <div class="card-body">
          <a href="<?php echo url_for(['module' => 'gallery', 'action' => 'add']); ?>" class="btn btn-primary w-100 mb-2">
            <i class="fas fa-plus me-2"></i><?php echo __('Add new gallery item'); ?>
          </a>
          <a href="<?php echo url_for(['module' => 'gallery', 'action' => 'browse']); ?>" class="btn btn-outline-primary w-100 mb-2">
            <i class="fas fa-list me-2"></i><?php echo __('Browse all items'); ?>
          </a>
          <a href="<?php echo url_for(['module' => 'display', 'action' => 'browse', 'type' => 'gallery', 'showAdvanced' => 'true', 'topLevel' => '0']); ?>" class="btn btn-outline-secondary w-100 mb-2">
            <i class="fas fa-search me-2"></i><?php echo __('Advanced search'); ?>
          </a>
          <a href="<?php echo url_for(['module' => 'gallery', 'action' => 'artists']); ?>" class="btn btn-outline-secondary w-100 mb-2">
            <i class="fas fa-user-edit me-2"></i><?php echo __('Artists'); ?>
          </a>
          <?php if ($sf_user->hasCredential(['editor', 'administrator'], false)): ?>
          <a href="<?php echo url_for(['module' => 'gallery', 'action' => 'venues']); ?>" class="btn btn-outline-secondary w-100 mb-2">
            <i class="fas fa-building me-2"></i><?php echo __('Venues and spaces'); ?>
          </a>
          <?php endif; ?>
          <a href="<?php echo url_for(['module' => 'galleryReports', 'action' => 'index']); ?>" class="btn btn-outline-success w-100 mb-2">
            <i class="fas fa-chart-bar me-2"></i><?php echo __("Gallery Reports"); ?>
          </a>
          <a href="<?php echo url_for(['module' => 'galleryReports', 'action' => 'exportItemsXlsx']); ?>" class="btn btn-outline-success w-100">
            <i class="fas fa-file-excel me-2"></i><?php echo __('Export items (Excel)'); ?>
          </a>
        </div>
      </div>

      <div class="card">
        <div class="card-header bg-dark text-white">
          <h5 class="mb-0"><i class="fas fa-info-circle me-2"></i><?php echo __('About CCO'); ?></h5>
        </div>
        <div class="card-body">
          <p class="small"><?php echo __('Cataloguing Cultural Objects (CCO) is a standard for describing cultural works and their images.'); ?></p>
          <p class="small mb-0"><?php echo __('Fields include: work type, materials, techniques, dimensions, subjects, and provenance.'); ?></p>
        </div>
      </div>
    </div>

    <div class="col-md-8">
      <div class="card">
        <div class="card-header bg-dark text-white">
          <h5 class="mb-0"><i class="fas fa-clock me-2"></i><?php echo __('Recent Gallery Items'); ?></h5>
        </div>
        <div class="card-body p-0">
          <div class="table-responsive">
            <table class="table table-hover mb-0">
              <thead>
                <tr>
                  <th><?php echo __('Identifier'); ?></th>
                  <th><?php echo __('Title'); ?></th>
                  <th class="text-center"><?php echo __('Media'); ?></th>
                  <th><?php echo __('Actions'); ?></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($recentItems as $item): ?>
                <tr>
                  <td><code><?php echo esc_entities($item->identifier); ?></code></td>
                  <td>
                    <a href="<?php echo url_for(['module' => 'gallery', 'action' => 'index', 'slug' => $item->slug]); ?>">
                      <?php echo esc_entities($item->title ?: '[Untitled]'); ?>
                    </a>
                  </td>
                  <td class="text-center">
                    <?php if ($item->digital_object_id): ?>
                      <i class="fas fa-check-circle text-success"></i>
                    <?php else: ?>
                      <i class="fas fa-times-circle text-muted"></i>
                    <?php endif; ?>
                  </td>
                  <td>
                    <a href="<?php echo url_for(['module' => 'gallery', 'action' => 'edit', 'slug' => $item->slug]); ?>" class="btn btn-sm btn-outline-primary">
                      <i class="fas fa-edit"></i>
                    </a>
                  </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($recentItems)): ?>
                <tr>
                  <td colspan="4" class="text-center text-muted py-4">
                    <?php echo __('No gallery items yet. Add your first item to get started.'); ?>
                  </td>
                </tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
