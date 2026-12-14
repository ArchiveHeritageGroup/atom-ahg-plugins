<?php use_helper('Text'); ?>

<div class="container-fluid py-4">
    <div class="d-flex align-items-center mb-4">
        <a href="<?php echo url_for(['module' => 'privacyAdmin', 'action' => 'paiaList']); ?>" class="btn btn-outline-secondary btn-sm me-3">
            <i class="fas fa-arrow-left"></i>
        </a>
        <h1 class="h2 mb-0"><i class="fas fa-file-contract me-2"></i><?php echo __('New PAIA Request'); ?></h1>
    </div>

    <form method="post" action="<?php echo url_for(['module' => 'privacyAdmin', 'action' => 'paiaAdd']); ?>">
        <div class="row">
            <div class="col-lg-8">
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="mb-0"><?php echo __('Request Details'); ?></h5>
                    </div>
                    <div class="card-body">
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label"><?php echo __('PAIA Section'); ?> <span class="text-danger">*</span></label>
                                <select name="paia_section" class="form-select" required>
                                    <?php foreach ($paiaTypes as $code => $info): ?>
                                    <option value="<?php echo $code; ?>">
                                        <?php echo $info['code']; ?> - <?php echo $info['label']; ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label"><?php echo __('Received Date'); ?> <span class="text-danger">*</span></label>
                                <input type="date" name="received_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label"><?php echo __('Description of Records Requested'); ?> <span class="text-danger">*</span></label>
                            <textarea name="record_description" class="form-control" rows="4" required placeholder="<?php echo __('Describe the records being requested...'); ?>"></textarea>
                        </div>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="mb-0"><?php echo __('Requestor Information'); ?></h5>
                    </div>
                    <div class="card-body">
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label"><?php echo __('Full Name'); ?> <span class="text-danger">*</span></label>
                                <input type="text" name="requestor_name" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label"><?php echo __('Email Address'); ?></label>
                                <input type="email" name="requestor_email" class="form-control">
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label"><?php echo __('Phone Number'); ?></label>
                                <input type="tel" name="requestor_phone" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label"><?php echo __('ID Number'); ?></label>
                                <input type="text" name="requestor_id_number" class="form-control" placeholder="<?php echo __('SA ID or Passport'); ?>">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label"><?php echo __('Address'); ?></label>
                            <textarea name="requestor_address" class="form-control" rows="2"></textarea>
                        </div>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="mb-0"><?php echo __('Request Options'); ?></h5>
                    </div>
                    <div class="card-body">
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label"><?php echo __('Preferred Format'); ?></label>
                                <select name="access_form" class="form-select">
                                    <option value="copy"><?php echo __('Copy of record'); ?></option>
                                    <option value="inspect"><?php echo __('Inspection of record'); ?></option>
                                    <option value="both"><?php echo __('Copy and Inspection'); ?></option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label"><?php echo __('Fee Status'); ?></label>
                                <select name="fee_status" class="form-select">
                                    <option value="pending"><?php echo __('Pending'); ?></option>
                                    <option value="exempt"><?php echo __('Fee Exempt'); ?></option>
                                    <option value="paid"><?php echo __('Paid'); ?></option>
                                </select>
                            </div>
                        </div>

                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="fee_exemption_requested" id="fee_exemption_requested" value="1">
                                <label class="form-check-label" for="fee_exemption_requested">
                                    <?php echo __('Fee exemption requested (for personal use or public interest)'); ?>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card bg-light mb-4">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-info-circle me-2"></i><?php echo __('PAIA Information'); ?></h5>
                    </div>
                    <div class="card-body">
                        <p class="small"><?php echo __('The Promotion of Access to Information Act (PAIA) gives effect to the constitutional right of access to information.'); ?></p>
                        <hr>
                        <p class="small mb-1"><strong><?php echo __('Response Time:'); ?></strong></p>
                        <p class="small text-muted mb-2"><?php echo __('30 days (extendable by 30 days)'); ?></p>
                        <p class="small mb-1"><strong><?php echo __('Request Fee:'); ?></strong></p>
                        <p class="small text-muted mb-2"><?php echo __('R50.00 (may be waived)'); ?></p>
                        <p class="small mb-1"><strong><?php echo __('Access Fee:'); ?></strong></p>
                        <p class="small text-muted"><?php echo __('Varies based on format and volume'); ?></p>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-clipboard-list me-2"></i><?php echo __('PAIA Sections'); ?></h5>
                    </div>
                    <ul class="list-group list-group-flush small">
                        <?php foreach ($paiaTypes as $code => $info): ?>
                        <li class="list-group-item">
                            <strong><?php echo $info['code']; ?></strong> - <?php echo $info['label']; ?>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-between">
            <a href="<?php echo url_for(['module' => 'privacyAdmin', 'action' => 'paiaList']); ?>" class="btn btn-secondary">
                <i class="fas fa-arrow-left me-1"></i><?php echo __('Cancel'); ?>
            </a>
            <button type="submit" class="btn btn-warning">
                <i class="fas fa-save me-1"></i><?php echo __('Create PAIA Request'); ?>
            </button>
        </div>
    </form>
</div>
