<?php $values = $sf_data->getRaw('values'); ?>
<h1><?php echo __('Discussion settings') ?></h1>

<?php if ($sf_user->hasFlash('notice')): ?>
  <div class="alert alert-success" role="status"><?php echo $sf_user->getFlash('notice') ?></div>
<?php endif; ?>

<form method="post" action="<?php echo url_for('@ahg_discussion_settings') ?>">
  <input type="hidden" name="_ahg_csrf_token" value="<?php echo htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES) ?>">
  <div class="form-check mb-2">
    <input class="form-check-input" type="checkbox" name="discussion_researchers_enabled" id="discussion_researchers_enabled" value="1"<?php echo $values['discussion_researchers_enabled'] ? ' checked' : '' ?> aria-describedby="researchers-help">
    <label class="form-check-label" for="discussion_researchers_enabled"><?php echo __('Researchers may take part in discussions') ?></label>
    <div id="researchers-help" class="form-text"><?php echo __('Signed-in users who are not staff. Off by default. Guests never see discussions.') ?></div>
  </div>
  <div class="form-check mb-3">
    <input class="form-check-input" type="checkbox" name="discussion_email_notifications" id="discussion_email_notifications" value="1"<?php echo $values['discussion_email_notifications'] ? ' checked' : '' ?>>
    <label class="form-check-label" for="discussion_email_notifications"><?php echo __('Email people when they are mentioned or a discussion they took part in has a new post') ?></label>
  </div>
  <button type="submit" class="btn btn-primary"><?php echo __('Save') ?></button>
</form>
