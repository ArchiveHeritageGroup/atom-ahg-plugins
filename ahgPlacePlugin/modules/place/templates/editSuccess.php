<?php decorate_with('layout_1col'); ?>
<?php
// Values come raw from the action and are escaped here, once.
// No CSRF field is written by hand: ahgCorePlugin adds the framework token to
// every same-origin POST form, and a hand-written empty one would block it.
$place = $sf_data->getRaw('place');
$names = $sf_data->getRaw('names');
$authority = $sf_data->getRaw('authority');
$hierarchy = $sf_data->getRaw('hierarchy');
$types = $sf_data->getRaw('types');
$candidates = $sf_data->getRaw('candidates');
$lookupNotes = $sf_data->getRaw('lookupNotes');
$lookupQuery = $sf_data->getRaw('lookupQuery');
$error = $sf_data->getRaw('error');
$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$typeLabels = ['official' => __('Official'), 'former' => __('Former'), 'local' => __('Local'),
    'colonial' => __('Colonial'), 'indigenous' => __('Indigenous'), 'variant' => __('Variant')];
$self = url_for('@ahg_place_edit?slug='.$place->slug);
$parent = $place->parent_id ? (new \AhgPlacePlugin\Services\PlaceService())->place((int) $place->parent_id) : null;
?>

<?php slot('title'); ?>
  <h1><?php echo __('Place names, authority and position'); ?>: <?php echo $e($place->name); ?></h1>
<?php end_slot(); ?>

<?php slot('content'); ?>

<?php if ($sf_user->hasFlash('notice')) { ?>
  <div class="alert alert-success" role="status"><?php echo $e($sf_user->getFlash('notice')); ?></div>
<?php } ?>
<?php if ($error) { ?>
  <div class="alert alert-danger" role="alert"><?php echo $e($error); ?></div>
<?php } ?>

<p>
  <a href="<?php echo url_for(['module' => 'term', 'slug' => $place->slug]); ?>"><?php echo __('Back to the place'); ?></a>
  | <a href="<?php echo url_for('@ahg_place_rico?slug='.$place->slug); ?>"><?php echo __('RiC-O (JSON-LD)'); ?></a>
</p>

<section class="mb-4" aria-labelledby="names-h">
  <h2 id="names-h" class="h4"><?php echo __('Names'); ?></h2>
  <p class="text-muted small"><?php echo __('Dates are a year (1820), a year and month (1820-05) or a full date. Leave the end date empty for a name still in use. Language is an ISO code such as en, af, xh or zu. Every name is found by place search.'); ?></p>
  <div class="table-responsive">
  <table class="table table-sm align-middle">
    <thead><tr>
      <th scope="col"><?php echo __('Name'); ?></th><th scope="col"><?php echo __('Type'); ?></th>
      <th scope="col"><?php echo __('Language'); ?></th><th scope="col"><?php echo __('From'); ?></th>
      <th scope="col"><?php echo __('To'); ?></th><th scope="col"><?php echo __('Note'); ?></th><th scope="col"><span class="visually-hidden"><?php echo __('Actions'); ?></span></th>
    </tr></thead>
    <tbody>
    <?php foreach ($names as $i => $n) { $f = 'name-'.$i; ?>
      <tr>
        <td>
          <input form="<?php echo $f; ?>" class="form-control form-control-sm" name="name" value="<?php echo $e($n['name']); ?>" required aria-label="<?php echo __('Name'); ?>">
          <?php if ($n['preferred']) { ?><span class="badge bg-success"><?php echo __('Preferred'); ?></span><?php } ?>
        </td>
        <td><select form="<?php echo $f; ?>" class="form-select form-select-sm" name="name_type" aria-label="<?php echo __('Type'); ?>">
          <?php foreach ($types as $t) { ?><option value="<?php echo $t; ?>"<?php echo $t === $n['name_type'] ? ' selected' : ''; ?>><?php echo $typeLabels[$t]; ?></option><?php } ?>
        </select></td>
        <td><input form="<?php echo $f; ?>" class="form-control form-control-sm" name="name_language" size="4" value="<?php echo $e($n['language']); ?>" aria-label="<?php echo __('Language'); ?>"></td>
        <td><input form="<?php echo $f; ?>" class="form-control form-control-sm" name="date_from" size="10" value="<?php echo $e($n['date_from']); ?>" aria-label="<?php echo __('From'); ?>"></td>
        <td><input form="<?php echo $f; ?>" class="form-control form-control-sm" name="date_to" size="10" value="<?php echo $e($n['date_to']); ?>" aria-label="<?php echo __('To'); ?>"></td>
        <td><input form="<?php echo $f; ?>" class="form-control form-control-sm" name="note" value="<?php echo $e($n['note']); ?>" aria-label="<?php echo __('Note'); ?>"></td>
        <td class="text-nowrap">
          <form id="<?php echo $f; ?>" method="post" action="<?php echo $self; ?>" class="d-inline">
            <input type="hidden" name="form_action" value="save_name">
            <input type="hidden" name="other_name_id" value="<?php echo $n['preferred'] ? '' : (int) $n['other_name_id']; ?>">
            <button class="btn btn-sm atom-btn-outline-light"><?php echo __('Save'); ?></button>
          </form>
          <?php if (!$n['preferred']) { ?>
            <form method="post" action="<?php echo $self; ?>" class="d-inline">
              <input type="hidden" name="form_action" value="make_preferred">
              <input type="hidden" name="other_name_id" value="<?php echo (int) $n['other_name_id']; ?>">
              <button class="btn btn-sm atom-btn-outline-light"><?php echo __('Make preferred'); ?></button>
            </form>
            <form method="post" action="<?php echo $self; ?>" class="d-inline">
              <input type="hidden" name="form_action" value="delete_name">
              <input type="hidden" name="other_name_id" value="<?php echo (int) $n['other_name_id']; ?>">
              <button class="btn btn-sm atom-btn-outline-danger"><?php echo __('Remove'); ?></button>
            </form>
          <?php } ?>
        </td>
      </tr>
    <?php } ?>
    </tbody>
  </table>
  </div>

  <h3 class="h5"><?php echo __('Add a name'); ?></h3>
  <form method="post" action="<?php echo $self; ?>" class="row g-2 align-items-end">
    <input type="hidden" name="form_action" value="save_name">
    <input type="hidden" name="other_name_id" value="0">
    <div class="col-md-3"><label class="form-label" for="new-name"><?php echo __('Name'); ?></label><input id="new-name" class="form-control" name="name" required></div>
    <div class="col-md-2"><label class="form-label" for="new-type"><?php echo __('Type'); ?></label>
      <select id="new-type" class="form-select" name="name_type"><?php foreach ($types as $t) { ?><option value="<?php echo $t; ?>"<?php echo 'former' === $t ? ' selected' : ''; ?>><?php echo $typeLabels[$t]; ?></option><?php } ?></select></div>
    <div class="col-md-1"><label class="form-label" for="new-lang"><?php echo __('Language'); ?></label><input id="new-lang" class="form-control" name="name_language"></div>
    <div class="col-md-2"><label class="form-label" for="new-from"><?php echo __('From'); ?></label><input id="new-from" class="form-control" name="date_from"></div>
    <div class="col-md-2"><label class="form-label" for="new-to"><?php echo __('To'); ?></label><input id="new-to" class="form-control" name="date_to"></div>
    <div class="col-md-2"><button class="btn atom-btn-outline-light"><?php echo __('Add name'); ?></button></div>
  </form>
</section>

<section class="mb-4" aria-labelledby="auth-h">
  <h2 id="auth-h" class="h4"><?php echo __('Authority link and position'); ?></h2>

  <h3 class="h5"><?php echo __('Find a match'); ?></h3>
  <form method="post" action="<?php echo $self; ?>" class="row g-2 align-items-end mb-3">
    <input type="hidden" name="form_action" value="lookup">
    <div class="col-md-6"><label class="form-label" for="lookup-q"><?php echo __('Search GeoNames, Wikidata and the gazetteer for'); ?></label>
      <input id="lookup-q" class="form-control" name="query" value="<?php echo $e($lookupQuery); ?>"></div>
    <div class="col-md-2"><button class="btn atom-btn-outline-light"><?php echo __('Search'); ?></button></div>
  </form>

  <?php if (null !== $candidates) { ?>
    <?php foreach ($lookupNotes as $note) { ?><div class="alert alert-warning py-1 small"><?php echo $e($note); ?></div><?php } ?>
    <?php if (!$candidates) { ?>
      <p><?php echo __('No matches found.'); ?></p>
    <?php } else { ?>
      <table class="table table-sm">
        <thead><tr><th scope="col"><?php echo __('Match'); ?></th><th scope="col"><?php echo __('Source'); ?></th><th scope="col"><?php echo __('Position'); ?></th><th scope="col"><span class="visually-hidden"><?php echo __('Actions'); ?></span></th></tr></thead>
        <tbody>
        <?php foreach ($candidates as $c) { ?>
          <tr>
            <td><a href="<?php echo $e($c['uri']); ?>" target="_blank" rel="noopener"><?php echo $e($c['label']); ?></a>
              <?php if ($c['detail']) { ?><br><span class="small text-muted"><?php echo $e($c['detail']); ?></span><?php } ?></td>
            <td><?php echo $e($c['source']); ?></td>
            <td><?php echo null !== $c['lat'] ? $e($c['lat'].', '.$c['lng']) : '-'; ?></td>
            <td><form method="post" action="<?php echo $self; ?>">
              <input type="hidden" name="form_action" value="accept">
              <input type="hidden" name="query" value="<?php echo $e($lookupQuery); ?>">
              <input type="hidden" name="source" value="<?php echo $e($c['source']); ?>">
              <input type="hidden" name="candidate_id" value="<?php echo $e($c['id']); ?>">
              <button class="btn btn-sm atom-btn-outline-light"><?php echo __('Accept'); ?></button>
            </form></td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
    <?php } ?>
  <?php } ?>

  <h3 class="h5"><?php echo __('Enter or correct by hand'); ?></h3>
  <form method="post" action="<?php echo $self; ?>" class="row g-2">
    <input type="hidden" name="form_action" value="save_authority">
    <div class="col-md-6"><label class="form-label" for="a-geo"><?php echo __('GeoNames link'); ?></label><input id="a-geo" class="form-control" name="geonames_uri" value="<?php echo $e($authority->geonames_uri ?? ''); ?>"></div>
    <div class="col-md-6"><label class="form-label" for="a-wd"><?php echo __('Wikidata link'); ?></label><input id="a-wd" class="form-control" name="wikidata_uri" value="<?php echo $e($authority->wikidata_uri ?? ''); ?>"></div>
    <div class="col-md-3"><label class="form-label" for="a-lat"><?php echo __('Latitude'); ?></label><input id="a-lat" class="form-control" name="latitude" value="<?php echo $e(isset($authority->latitude) ? (float) $authority->latitude : ''); ?>"></div>
    <div class="col-md-3"><label class="form-label" for="a-lng"><?php echo __('Longitude'); ?></label><input id="a-lng" class="form-control" name="longitude" value="<?php echo $e(isset($authority->longitude) ? (float) $authority->longitude : ''); ?>"></div>
    <div class="col-md-12"><label class="form-label" for="a-geom"><?php echo __('Shape (WKT, optional)'); ?></label><textarea id="a-geom" class="form-control" name="geometry" rows="2"><?php echo $e($authority->geometry ?? ''); ?></textarea></div>
    <div class="col-12"><button class="btn atom-btn-outline-light"><?php echo __('Save'); ?></button>
      <?php if ($authority && $authority->source) { ?><span class="small text-muted ms-2"><?php echo __('Position from'); ?>: <?php echo $e($authority->source); ?>, <?php echo $e($authority->accepted_at); ?></span><?php } ?></div>
  </form>
</section>

<section class="mb-4" aria-labelledby="hier-h">
  <h2 id="hier-h" class="h4"><?php echo __('Within other places over time'); ?></h2>
  <p><?php echo __('Now within'); ?>: <?php echo $parent ? $e($parent->name) : __('(top level)'); ?> <span class="small text-muted"><?php echo __('(change this on the term edit page)'); ?></span></p>
  <?php if ($hierarchy) { ?>
    <table class="table table-sm">
      <thead><tr><th scope="col"><?php echo __('Within'); ?></th><th scope="col"><?php echo __('From'); ?></th><th scope="col"><?php echo __('To'); ?></th><th scope="col"><?php echo __('Note'); ?></th><th scope="col"><span class="visually-hidden"><?php echo __('Actions'); ?></span></th></tr></thead>
      <tbody>
      <?php foreach ($hierarchy as $h) { ?>
        <tr><td><?php echo $e($h['parent_name']); ?></td><td><?php echo $e($h['date_from']); ?></td><td><?php echo $e($h['date_to']); ?></td><td><?php echo $e($h['note']); ?></td>
          <td><form method="post" action="<?php echo $self; ?>"><input type="hidden" name="form_action" value="delete_parent"><input type="hidden" name="row_id" value="<?php echo (int) $h['id']; ?>"><button class="btn btn-sm atom-btn-outline-danger"><?php echo __('Remove'); ?></button></form></td></tr>
      <?php } ?>
      </tbody>
    </table>
  <?php } ?>
  <form method="post" action="<?php echo $self; ?>" class="row g-2 align-items-end">
    <input type="hidden" name="form_action" value="add_parent">
    <div class="col-md-4"><label class="form-label" for="h-parent"><?php echo __('Place (name or URL name)'); ?></label><input id="h-parent" class="form-control" name="parent_place" required></div>
    <div class="col-md-2"><label class="form-label" for="h-from"><?php echo __('From'); ?></label><input id="h-from" class="form-control" name="date_from"></div>
    <div class="col-md-2"><label class="form-label" for="h-to"><?php echo __('To'); ?></label><input id="h-to" class="form-control" name="date_to"></div>
    <div class="col-md-2"><label class="form-label" for="h-note"><?php echo __('Note'); ?></label><input id="h-note" class="form-control" name="note"></div>
    <div class="col-md-2"><button class="btn atom-btn-outline-light"><?php echo __('Add'); ?></button></div>
  </form>
</section>

<?php end_slot(); ?>
