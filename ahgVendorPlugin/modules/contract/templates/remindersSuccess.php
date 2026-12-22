<?php $priorityColors = ['low' => 'secondary', 'normal' => 'primary', 'high' => 'warning', 'urgent' => 'danger']; ?>
<div class="container-fluid py-3">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0"><?php echo __('Contract reminders') ?></h1>
    <a href="<?php echo url_for('@ahg_contract_browse') ?>" class="btn btn-outline-secondary"><?php echo __('Contracts') ?></a>
  </div>
  <?php if (empty($reminders)): ?>
  <p class="text-muted"><?php echo __('No open reminders. Add one from a contract page.') ?></p>
  <?php else: ?>
  <div class="table-responsive">
  <table class="table table-sm align-middle">
    <caption class="visually-hidden"><?php echo __('Open contract reminders, earliest first') ?></caption>
    <thead><tr>
      <th scope="col"><?php echo __('Date') ?></th><th scope="col"><?php echo __('Reminder') ?></th>
      <th scope="col"><?php echo __('Contract') ?></th><th scope="col"><?php echo __('With') ?></th>
      <th scope="col"><?php echo __('Priority') ?></th><th scope="col"><span class="visually-hidden"><?php echo __('Actions') ?></span></th>
    </tr></thead>
    <tbody>
    <?php foreach ($reminders as $r): $overdue = $r->reminder_date < date('Y-m-d'); ?>
      <tr>
        <td class="<?php echo $overdue ? 'text-danger fw-semibold' : '' ?>"><?php echo esc_entities($r->reminder_date) ?><?php if ($overdue): ?> <span class="badge bg-danger"><?php echo __('overdue') ?></span><?php endif; ?></td>
        <td><?php echo esc_entities($r->subject) ?><?php if ($r->is_recurring): ?> <span class="text-muted small">(<?php echo __($r->recurrence_pattern) ?>)</span><?php endif; ?></td>
        <td><a href="<?php echo url_for('@ahg_contract_view?id='.$r->contract_id) ?>"><?php echo esc_entities($r->contract_number) ?></a> <?php echo esc_entities($r->contract_title) ?></td>
        <td><?php echo esc_entities($r->counterparty_name) ?></td>
        <td><span class="badge text-bg-<?php echo $priorityColors[$r->priority] ?? 'secondary' ?>"><?php echo __(ucfirst((string) $r->priority)) ?></span></td>
        <td>
          <form method="post" action="<?php echo url_for('@ahg_contract_reminder_done?rid='.$r->id) ?>">
            <input type="hidden" name="_ahg_csrf_token" value="<?php echo htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES); ?>">
            <input type="hidden" name="back" value="reminders">
            <button type="submit" class="btn btn-sm btn-outline-success"><?php echo __('Done') ?></button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
</div>
