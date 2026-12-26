<?php
$m = $sf_data->getRaw('mandate');
$links = $sf_data->getRaw('links');
$esc = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$token = class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::renderHiddenField() : '';
$targetHref = function ($l) {
    if (!$l->slug) {
        return null;
    }
    try {
        return 'function' === $l->target_type ? url_for('@function_view_override?slug='.$l->slug) : url_for('@actor_view_override?slug='.$l->slug);
    } catch (\Throwable $e) {
        return url_for(['module' => 'function' === $l->target_type ? 'function' : 'actor', 'slug' => $l->slug]);
    }
};
?>
<?php slot('title'); ?>
  <div class="multiline-header d-flex flex-column mb-3">
    <h1 class="mb-0" aria-describedby="heading-label"><?php echo $esc(__('View mandate')); ?></h1>
    <span class="small" id="heading-label"><?php echo $esc($m->title); ?></span>
  </div>
<?php end_slot(); ?>

<?php if ($sf_user->hasFlash('notice')) { ?><div class="alert alert-success"><?php echo $esc($sf_user->getFlash('notice')); ?></div><?php } ?>

<div class="section border-bottom" id="mandateArea">
  <h2 class="h5 mb-0 atom-section-header d-flex p-3 border-bottom text-primary"><?php echo $esc(__('Mandate')); ?></h2>
  <?php echo render_show(__('Title'), $esc($m->title)); ?>
  <?php echo render_show(__('Type'), $esc(__(ucfirst($m->mandate_type)))); ?>
  <?php echo render_show(__('Identifier or citation'), $esc($m->identifier)); ?>
  <?php echo render_show(__('Jurisdiction'), $esc($m->jurisdiction)); ?>
  <?php echo render_show(__('In force'), $esc(trim($m->in_force_from.($m->in_force_to ? ' - '.$m->in_force_to : '')))); ?>
  <?php if ($m->text_url) { ?>
    <?php echo render_show(__('Text'), '<a href="'.$esc($m->text_url).'" rel="noopener noreferrer" target="_blank">'.$esc($m->text_url).'</a>'); ?>
  <?php } ?>
  <?php echo render_show(__('Description'), nl2br($esc($m->description))); ?>
</div>

<?php foreach (['actor' => __('Authorises'), 'function' => __('Governs')] as $kind => $heading) { ?>
  <?php $rows = array_values(array_filter($links, fn ($l) => $l->target_type === $kind)); if (!$rows) { continue; } ?>
  <div class="section border-bottom" id="mandateLinks-<?php echo $kind; ?>">
    <h2 class="h5 mb-0 atom-section-header d-flex p-3 border-bottom text-primary"><?php echo $esc($heading); ?></h2>
    <?php foreach ($rows as $l) { ?>
      <?php
        $h = $targetHref($l);
        $value = $h ? '<a href="'.$esc($h).'">'.$esc($l->name ?: __('Untitled')).'</a>' : $esc($l->name);
        $dates = trim(($l->start_date ?: '').($l->end_date ? ' - '.$l->end_date : ''));
        $value .= $dates ? ' <span class="text-muted">('.$esc($dates).')</span>' : '';
        $value .= $l->note ? '<br><span class="small">'.$esc($l->note).'</span>' : '';
        if ($canEdit) {
            $value .= ' <form method="post" class="d-inline" action="'.$esc(url_for('@mandate_unlink')).'">'.$token
                .'<input type="hidden" name="link_id" value="'.(int) $l->id.'"><button class="btn btn-sm atom-btn-outline-danger">'.$esc(__('Remove link')).'</button></form>';
        }
      ?>
      <?php echo render_show('function' === $kind ? __('Function') : __('Authority record'), $value); ?>
    <?php } ?>
  </div>
<?php } ?>

<?php slot('after-content'); ?>
  <ul class="actions mb-3 nav gap-2">
    <?php if ($canEdit) { ?>
      <li><a class="btn atom-btn-outline-light" href="<?php echo $esc(url_for('@mandate_edit?id='.(int) $m->id)); ?>"><?php echo $esc(__('Edit')); ?></a></li>
      <li><a class="btn atom-btn-outline-light" href="<?php echo $esc(url_for('@mandate_link').'?mandate_id='.(int) $m->id); ?>"><?php echo $esc(__('Link to an agent or function')); ?></a></li>
    <?php } ?>
    <?php if ($canDelete) { ?>
      <li><form method="post" action="<?php echo $esc(url_for('@mandate_delete?id='.(int) $m->id)); ?>" data-ahg-confirm="<?php echo $esc(__('Delete this mandate and its links? The ISAAR text on authority records is not changed.')); ?>"><?php echo $token; ?><button class="btn atom-btn-outline-danger"><?php echo $esc(__('Delete')); ?></button></form></li>
    <?php } ?>
    <li><a class="btn atom-btn-outline-light" href="<?php echo $esc(url_for('@mandate_ric?id='.(int) $m->id)); ?>"><?php echo $esc(__('RiC-O export')); ?></a></li>
    <li><a class="btn atom-btn-outline-light" href="<?php echo $esc(url_for('@mandate_browse')); ?>"><?php echo $esc(__('Return to mandate list')); ?></a></li>
  </ul>
<?php end_slot(); ?>
