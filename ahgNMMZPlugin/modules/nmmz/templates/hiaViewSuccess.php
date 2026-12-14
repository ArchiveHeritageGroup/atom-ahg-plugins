<?php
$hia = $sf_data->getRaw('hia'); // escaped once, on output
$words = static fn ($v) => ucfirst(str_replace('_', ' ', (string) $v));
$groups = [
    'Project' => [
        'Project type' => $hia->project_type,
        'Description' => $hia->project_description,
        'Location' => $hia->project_location,
        'Province' => $hia->province,
        'District' => $hia->district,
    ],
    'Developer' => [
        'Name' => $hia->developer_name,
        'Contact' => $hia->developer_contact,
        'Email' => $hia->developer_email,
    ],
    'Assessment' => [
        'Assessor' => $hia->assessor_name,
        'Qualification' => $hia->assessor_qualification,
        'Assessment date' => $hia->assessment_date,
        'Impact level' => $words($hia->impact_level),
        'Impact' => $hia->impact_description,
        'Heritage resources found' => $hia->heritage_resources_found,
        'Mitigation measures' => $hia->mitigation_measures,
        'Monitoring plan' => $hia->monitoring_plan,
    ],
    'Decision' => [
        'Status' => $words($hia->status),
        'Recommendation' => $words($hia->recommendation),
        'Conditions' => $hia->conditions,
        'Decision date' => $hia->decision_date,
        'Validity (months)' => $hia->validity_period_months,
        'Notes' => $hia->notes,
    ],
];
?>
<div class="container-fluid">
    <div class="row mb-4">
        <div class="col">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="<?php echo url_for(['module' => 'nmmz', 'action' => 'index']); ?>">NMMZ</a></li>
                    <li class="breadcrumb-item"><a href="<?php echo url_for(['module' => 'nmmz', 'action' => 'hia']); ?>">Heritage Impact Assessments</a></li>
                    <li class="breadcrumb-item active"><?php echo htmlspecialchars($hia->reference_number); ?></li>
                </ol>
            </nav>
            <h1><i class="fas fa-clipboard-check me-2" aria-hidden="true"></i><?php echo htmlspecialchars($hia->project_name); ?></h1>
        </div>
    </div>
    <div class="row">
        <?php foreach ($groups as $heading => $rows): ?>
        <div class="col-lg-6">
            <div class="card mb-4">
                <div class="card-header"><h2 class="h5 mb-0"><?php echo $heading; ?></h2></div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <?php foreach ($rows as $label => $value): ?>
                        <dt class="col-sm-4"><?php echo $label; ?></dt>
                        <dd class="col-sm-8"><?php echo '' === trim((string) $value) ? '-' : nl2br(htmlspecialchars((string) $value)); ?></dd>
                        <?php endforeach; ?>
                    </dl>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
