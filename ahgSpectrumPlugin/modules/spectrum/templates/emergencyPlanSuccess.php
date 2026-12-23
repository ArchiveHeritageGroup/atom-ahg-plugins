<?php decorate_with('layout_1col') ?>
<?php foreach (['contacts', 'salvage', 'repositories', 'selectedRepository'] as $v) { $$v = $sf_data->getRaw($v); } ?>
<?php $priority = ['1' => __('1 - Save first'), '2' => __('2 - Save next'), '3' => __('3 - Save if time allows')]; ?>
<?php $csrf = htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES); ?>
<?php slot('title') ?>
  <h1><i class="fas fa-fire-extinguisher me-2" aria-hidden="true"></i><?php echo __('Emergency plan') ?></h1>
  <p class="lead mb-0"><?php echo __('Who to call, and which objects to save first, by location.') ?></p>
<?php end_slot() ?>

<p class="d-print-none">
  <a href="<?php echo url_for(['module' => 'spectrum', 'action' => 'dashboard']) ?>"><i class="fas fa-arrow-left me-1" aria-hidden="true"></i><?php echo __('Collections procedures dashboard') ?></a>
  <button type="button" class="btn btn-sm btn-outline-secondary ms-3" data-ahg-print><i class="fas fa-print me-1" aria-hidden="true"></i><?php echo __('Print') ?></button>
</p>
<p class="d-none d-print-block small"><?php echo __('Printed %1%', ['%1%' => date('Y-m-d H:i')]) ?></p>

<h2 class="h4"><?php echo __('Emergency contacts') ?></h2>
<?php if ($contacts): ?>
<table class="table table-sm align-middle">
  <caption class="visually-hidden"><?php echo __('Emergency contacts') ?></caption>
  <thead><tr>
    <th scope="col"><?php echo __('Name') ?></th><th scope="col"><?php echo __('Role') ?></th><th scope="col"><?php echo __('Organisation') ?></th>
    <th scope="col"><?php echo __('Phone') ?></th><th scope="col"><?php echo __('Other phone') ?></th><th scope="col"><?php echo __('Email') ?></th>
    <th scope="col" class="d-print-none"><span class="visually-hidden"><?php echo __('Actions') ?></span></th>
  </tr></thead>
  <tbody>
    <?php foreach ($contacts as $c): ?>
    <tr>
      <td><strong><?php echo esc_specialchars((string) $c->name) ?></strong><?php if ($c->contact_note): ?><div class="small text-muted"><?php echo esc_specialchars((string) $c->contact_note) ?></div><?php endif ?></td>
      <td><?php echo esc_specialchars((string) $c->role) ?></td>
      <td><?php echo esc_specialchars((string) $c->organisation) ?></td>
      <td class="text-nowrap"><?php echo esc_specialchars((string) $c->phone) ?></td>
      <td class="text-nowrap"><?php echo esc_specialchars((string) $c->alt_phone) ?></td>
      <td><?php echo esc_specialchars((string) $c->email) ?></td>
      <td class="d-print-none text-end">
        <form method="post" action="<?php echo url_for(['module' => 'spectrum', 'action' => 'emergencyPlan']) ?>">
          <input type="hidden" name="_ahg_csrf_token" value="<?php echo $csrf ?>">
          <input type="hidden" name="form_action" value="delete_contact">
          <input type="hidden" name="contact_id" value="<?php echo (int) $c->id ?>">
          <button type="submit" class="btn btn-sm btn-outline-danger"><?php echo __('Remove') ?><span class="visually-hidden"> <?php echo esc_specialchars((string) $c->name) ?></span></button>
        </form>
      </td>
    </tr>
    <?php endforeach ?>
  </tbody>
</table>
<?php else: ?>
<div class="alert alert-warning"><?php echo __('No emergency contacts yet. Add at least the salvage team lead and the fire service.') ?></div>
<?php endif ?>

<details class="mb-4 d-print-none">
  <summary class="btn btn-sm btn-outline-primary"><?php echo __('Add a contact') ?></summary>
  <form method="post" class="row g-2 mt-2" action="<?php echo url_for(['module' => 'spectrum', 'action' => 'emergencyPlan']) ?>">
    <input type="hidden" name="_ahg_csrf_token" value="<?php echo $csrf ?>">
    <input type="hidden" name="form_action" value="add_contact">
    <?php foreach (['name' => [__('Name'), true], 'role' => [__('Role'), false], 'organisation' => [__('Organisation'), false], 'phone' => [__('Phone'), false], 'alt_phone' => [__('Other phone'), false], 'email' => [__('Email'), false], 'sort_order' => [__('Order'), false]] as $k => [$label, $req]): ?>
    <div class="col-md-3">
      <label class="form-label" for="c_<?php echo $k ?>"><?php echo $label ?><?php if ($req): ?> <span class="text-danger" aria-hidden="true">*</span><?php endif ?></label>
      <input class="form-control form-control-sm" id="c_<?php echo $k ?>" name="<?php echo $k ?>" type="<?php echo 'email' === $k ? 'email' : ('sort_order' === $k ? 'number' : 'text') ?>"<?php echo $req ? ' required aria-required="true"' : '' ?>>
    </div>
    <?php endforeach ?>
    <div class="col-md-6"><label class="form-label" for="c_note"><?php echo __('Note') ?></label><input class="form-control form-control-sm" id="c_note" name="contact_note"></div>
    <div class="col-12"><small class="text-muted"><?php echo __('A phone number or an email is needed.') ?></small> <button type="submit" class="btn btn-sm btn-primary ms-2"><?php echo __('Add contact') ?></button></div>
  </form>
</details>

<h2 class="h4"><?php echo __('Salvage priorities by location') ?></h2>
<?php $action = 'emergencyPlan'; include __DIR__.'/_repositoryFilter.php'; ?>
<?php if (!$salvage): ?>
<div class="alert alert-info"><?php echo __('No object has salvage details yet. Record them from an object\'s Emergency Planning procedure.') ?></div>
<?php endif ?>
<?php foreach ($salvage as $location => $rows): ?>
<h3 class="h5 mt-3"><?php echo esc_specialchars((string) $location) ?> <small class="text-muted">(<?php echo count($rows) ?>)</small></h3>
<table class="table table-sm table-bordered align-top">
  <caption class="visually-hidden"><?php echo __('Objects to save at %1%', ['%1%' => esc_specialchars((string) $location)]) ?></caption>
  <thead><tr>
    <th scope="col"><?php echo __('Priority') ?></th><th scope="col"><?php echo __('Object') ?></th>
    <th scope="col"><?php echo __('How to remove it') ?></th><th scope="col"><?php echo __('Handling') ?></th>
    <th scope="col"><?php echo __('Hazards') ?></th><th scope="col"><?php echo __('Responsible') ?></th>
  </tr></thead>
  <tbody>
    <?php foreach ($rows as $r): ?>
    <tr<?php echo 1 === (int) $r->salvage_priority ? ' class="table-danger"' : '' ?>>
      <td class="text-nowrap"><?php echo esc_specialchars($priority[(string) $r->salvage_priority] ?? (string) $r->salvage_priority) ?></td>
      <td>
        <?php if ($r->identifier): ?><strong><?php echo esc_specialchars((string) $r->identifier) ?></strong><br><?php endif ?>
        <?php if ($r->slug): ?><a href="<?php echo url_for(['module' => 'spectrum', 'action' => 'procedureRecord', 'slug' => $r->slug, 'type' => 'emergency_planning', 'id' => $r->id]) ?>"><?php echo esc_specialchars((string) ($r->title ?: $r->slug)) ?></a><?php else: ?><?php echo esc_specialchars((string) $r->title) ?><?php endif ?>
      </td>
      <td><?php echo nl2br(esc_specialchars((string) $r->salvage_method)) ?><?php if ($r->packing_materials): ?><div class="small"><?php echo __('Packing') ?>: <?php echo esc_specialchars((string) $r->packing_materials) ?></div><?php endif ?></td>
      <td><?php echo nl2br(esc_specialchars((string) $r->handling_instructions)) ?></td>
      <td><?php echo nl2br(esc_specialchars((string) $r->hazards)) ?></td>
      <td><?php echo esc_specialchars((string) $r->responsible_person) ?></td>
    </tr>
    <?php endforeach ?>
  </tbody>
</table>
<?php endforeach ?>

<script <?php $n = sfConfig::get('csp_nonce', ''); echo $n ? preg_replace('/^nonce=/', 'nonce="', $n).'"' : ''; ?>>
document.querySelectorAll('[data-ahg-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });
</script>
