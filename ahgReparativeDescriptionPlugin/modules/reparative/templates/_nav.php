<?php $active = $active ?? ''; ?>
<h1><?php echo __('Reparative description review'); ?></h1>
<nav aria-label="<?php echo __('Reparative description review'); ?>" class="mb-3">
  <ul class="nav nav-tabs">
    <li class="nav-item"><a class="nav-link<?php echo 'queue' === $active ? ' active" aria-current="page' : ''; ?>" href="<?php echo url_for('@reparative_index'); ?>"><?php echo __('Review queue'); ?></a></li>
    <?php if ($sf_user->hasGroup(100)) { ?>
    <li class="nav-item"><a class="nav-link<?php echo 'terms' === $active ? ' active" aria-current="page' : ''; ?>" href="<?php echo url_for('@reparative_terms'); ?>"><?php echo __('Term list and settings'); ?></a></li>
    <?php } ?>
  </ul>
</nav>
<?php foreach (['notice' => 'success', 'error' => 'danger'] as $flash => $class) { ?>
  <?php if ($sf_user->hasFlash($flash)) { ?>
    <div class="alert alert-<?php echo $class; ?>" role="<?php echo 'error' === $flash ? 'alert' : 'status'; ?>"><?php echo htmlspecialchars((string) $sf_user->getFlash($flash), ENT_QUOTES, 'UTF-8'); ?></div>
  <?php } ?>
<?php } ?>
