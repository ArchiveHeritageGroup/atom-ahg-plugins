<?php
$paia = $sf_data->getRaw('paia'); // escaped once, on output
$label = static function ($v) { return __(ucfirst(str_replace('_', ' ', $v))); };
$forms = ['copy' => __('Copy of record'), 'inspect' => __('Inspection of record'), 'both' => __('Copy and Inspection')];
$rows = [
    __('Section') => $paiaTypes[$paia->paia_section]['code'] ?? $paia->paia_section,
    __('Received Date') => $paia->received_date,
    __('Due Date') => $paia->due_date,
    __('Completed') => $paia->completed_date,
    __('Preferred Format') => $forms[$paia->access_form] ?? $paia->access_form,
    __('Full Name') => $paia->requestor_name,
    __('Email Address') => $paia->requestor_email,
    __('Phone Number') => $paia->requestor_phone,
    __('ID Number') => $paia->requestor_id_number,
    __('Address') => $paia->requestor_address,
    __('Records requested') => $paia->record_description,
];
?>
<div class="container-fluid py-4">
    <div class="d-flex align-items-center mb-4">
        <a href="<?php echo url_for(['module' => 'privacyAdmin', 'action' => 'paiaList']); ?>" class="btn btn-outline-secondary btn-sm me-3" aria-label="<?php echo __('Back'); ?>">
            <i class="fas fa-arrow-left" aria-hidden="true"></i>
        </a>
        <h1 class="h2 mb-0"><?php echo esc_entities($paia->reference_number); ?></h1>
        <span class="badge bg-secondary fs-6 ms-3"><?php echo $label($paia->status); ?></span>
    </div>

    <div class="row">
        <div class="col-lg-7">
            <div class="card mb-4">
                <div class="card-header"><h2 class="h5 mb-0"><?php echo __('Request Details'); ?></h2></div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <?php foreach ($rows as $name => $value): ?>
                        <?php if ('' === (string) $value) { continue; } ?>
                        <dt class="col-sm-4"><?php echo $name; ?></dt>
                        <dd class="col-sm-8"><?php echo nl2br(esc_entities($value)); ?></dd>
                        <?php endforeach; ?>
                    </dl>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <form method="post" action="<?php echo url_for(['module' => 'privacyAdmin', 'action' => 'paiaView', 'id' => $paia->id]); ?>" class="card mb-4">
                <div class="card-header"><h2 class="h5 mb-0"><?php echo __('Progress'); ?></h2></div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label" for="paia-status"><?php echo __('Status'); ?></label>
                        <select class="form-select" name="status" id="paia-status">
                            <?php foreach ($statuses as $s): ?>
                            <option value="<?php echo $s; ?>"<?php echo $s === $paia->status ? ' selected' : ''; ?>><?php echo $label($s); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="paia-reason"><?php echo __('Reason for the outcome'); ?></label>
                        <textarea class="form-control" name="outcome_reason" id="paia-reason" rows="3"><?php echo esc_entities($paia->outcome_reason); ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="paia-grounds"><?php echo __('Grounds for refusal (section)'); ?></label>
                        <input class="form-control" name="refusal_grounds" id="paia-grounds" maxlength="100" value="<?php echo esc_entities($paia->refusal_grounds); ?>">
                    </div>
                    <div class="row mb-3">
                        <div class="col">
                            <label class="form-label" for="paia-deposit"><?php echo __('Request fee'); ?></label>
                            <input class="form-control" type="number" step="0.01" min="0" name="fee_deposit" id="paia-deposit" value="<?php echo esc_entities($paia->fee_deposit); ?>">
                        </div>
                        <div class="col">
                            <label class="form-label" for="paia-access"><?php echo __('Access fee'); ?></label>
                            <input class="form-control" type="number" step="0.01" min="0" name="fee_access" id="paia-access" value="<?php echo esc_entities($paia->fee_access); ?>">
                        </div>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="fee_paid" id="paia-paid" value="1"<?php echo $paia->fee_paid ? ' checked' : ''; ?>>
                        <label class="form-check-label" for="paia-paid"><?php echo __('Fees paid'); ?></label>
                    </div>
                    <button type="submit" class="btn btn-primary"><?php echo __('Save'); ?></button>
                </div>
            </form>
        </div>
    </div>
</div>
