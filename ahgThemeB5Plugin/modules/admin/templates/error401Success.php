<div class="text-center">
  <div id="content" class="d-inline-block mt-5 text-start" role="alert">
    <h1 class="h2 mb-0 p-3 border-bottom d-flex align-items-center">
      <i class="fas fa-fw fa-lg fa-lock me-3" aria-hidden="true"></i>
      <?php echo __('Sorry, you must log in to access that page'); ?>
    </h1>

    <div class="p-3">
      <p>
        <?php echo __('The requested page requires authentication.'); ?><br>
        <?php echo __('Please log in and try again.'); ?>
      </p>

      <p class="mb-0">
        <a href="<?php echo url_for('@homepage'); ?>" data-action="back"
          data-fallback-url="<?php echo url_for('@homepage'); ?>"><?php echo __('Back to previous page.'); ?></a><br>
        <?php echo link_to(__('Go to homepage.'), '@homepage'); ?>
      </p>
    </div>
  </div>
</div>
