<?php
$lenses = $sf_data->getRaw('lenses');
$presets = $sf_data->getRaw('presets');
$userId = $sf_data->getRaw('userId');
$h = static fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$scope = ['private' => __('Only you'), 'staff' => __('Everyone signed in'), 'public' => __('Public')];
?>
<link rel="stylesheet" href="/plugins/ahgRicLensPlugin/web/css/ric-lens.css">
<div class="container-fluid py-4 ric-lens">
  <h1 class="h3"><?php echo __('Contextual lenses') ?></h1>
  <p class="lead"><?php echo __('Start from records, people, bodies or places, follow the relations you choose, and keep what that finds as a graph and a table.') ?></p>

  <?php include_partial('ricLens/help', ['topics' => ['what', 'access']]) ?>

  <?php if ($sf_user->isAuthenticated() && $sf_user->hasCredential(['administrator', 'editor'], false)): ?>
    <h2 class="h5 mt-4"><?php echo __('Make a lens') ?></h2>
    <ul class="list-unstyled row g-3">
      <?php foreach ($presets as $key => $preset): ?>
        <li class="col-md-6 col-xl-3">
          <div class="card h-100"><div class="card-body">
            <h3 class="h6"><a href="<?php echo url_for('@ric_lens_new').'?preset='.$h($key) ?>"><?php echo __($preset['label']) ?></a></h3>
            <p class="small mb-0"><?php echo __($preset['help']) ?></p>
          </div></div>
        </li>
      <?php endforeach ?>
    </ul>
  <?php endif ?>

  <h2 class="h5 mt-4"><?php echo __('Lenses you may open') ?></h2>
  <?php if ([] === $lenses): ?>
    <p><?php echo __('There are no lenses yet.') ?></p>
  <?php else: ?>
    <table class="table table-sm align-middle">
      <caption class="visually-hidden"><?php echo __('Lenses you may open') ?></caption>
      <thead><tr><th scope="col"><?php echo __('Title') ?></th><th scope="col"><?php echo __('Shared with') ?></th><th scope="col"><?php echo __('Revision') ?></th><th scope="col"><?php echo __('Yours') ?></th></tr></thead>
      <tbody>
      <?php foreach ($lenses as $lens): ?>
        <tr>
          <td><a href="<?php echo url_for('@ric_lens_show?lens='.$lens->uuid) ?>"><?php echo $h($lens->title) ?></a></td>
          <td><?php echo $h($scope[$lens->visibility] ?? $lens->visibility) ?></td>
          <td><?php echo (int) $lens->current_revision ?></td>
          <td><?php echo null !== $userId && (int) $lens->owner_id === (int) $userId ? __('Yes') : __('No') ?></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  <?php endif ?>
</div>
