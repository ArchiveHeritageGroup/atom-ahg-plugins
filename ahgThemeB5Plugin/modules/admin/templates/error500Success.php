<div class="text-center">
  <div id="content" class="d-inline-block mt-5 text-start" role="alert">
    <h1 class="h2 mb-0 p-3 border-bottom d-flex align-items-center">
      <i class="fas fa-fw fa-lg fa-exclamation-circle me-3" aria-hidden="true"></i>
      <?php echo __('Sorry, an internal server error occurred'); ?>
    </h1>

    <div class="p-3">
      <p>
        <?php echo __('The server encountered an unexpected condition.'); ?><br>
        <?php echo __('Please try again later or contact the administrator.'); ?>
      </p>

      <p class="mb-0">
        <a href="<?php echo url_for('@homepage'); ?>" data-action="back"
          data-fallback-url="<?php echo url_for('@homepage'); ?>"><?php echo __('Back to previous page.'); ?></a><br>
        <?php echo link_to(__('Go to homepage.'), '@homepage'); ?>
      </p>
    </div>
  </div>
</div>
