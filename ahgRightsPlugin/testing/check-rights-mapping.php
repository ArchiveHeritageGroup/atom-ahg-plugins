<?php

/**
 * Database-free check of the rights form/view mapping in
 * Plugins\ahgRightsPlugin\Services\RightsService.
 *
 * Run: php ahgRightsPlugin/testing/check-rights-mapping.php
 * Exit code 0 = all checks passed.
 */

declare(strict_types=1);

require_once dirname(__DIR__).'/lib/Services/RightsService.php';

use Plugins\ahgRightsPlugin\Services\RightsService;

$failures = 0;
function check(string $label, bool $ok): void
{
    global $failures;
    echo ($ok ? 'ok   ' : 'FAIL ').$label.PHP_EOL;
    if (!$ok) {
        ++$failures;
    }
}

// Every column recordColumnsFromForm() may write must exist in install.sql.
$sql = file_get_contents(dirname(__DIR__).'/database/install.sql');
preg_match('/CREATE TABLE IF NOT EXISTS `rights_record` \((.*?)\) ENGINE/s', $sql, $m);
preg_match_all('/^\s+`([a-z_]+)`/m', $m[1] ?? '', $cols);
$realColumns = $cols[1];
check('rights_record columns parsed from install.sql', count($realColumns) > 20);

$form = [
    'object_id' => '42', 'basis' => 'license', 'rights_statement_id' => '',
    'copyright_status' => '', 'copyright_status_date' => '2020-01-02',
    'cc_license_id' => '7', 'license_identifier' => '  CC-BY  ', 'license_type' => 'cc',
    'start_date' => '2021-01-01', 'end_date' => '2030-01-01', 'end_date_open' => '1',
    'rights_note' => 'note', 'donor_name' => '',
];
$columns = RightsService::recordColumnsFromForm($form);
$unknown = array_diff(array_keys($columns), $realColumns);
check('only real rights_record columns are written ('.implode(',', $unknown).')', [] === $unknown);
check('object_id cast to int', 42 === $columns['object_id']);
check('copyright_status_date maps to copyright_determination_date', '2020-01-02' === $columns['copyright_determination_date']);
check('blank copyright_status defaults to unknown', 'unknown' === $columns['copyright_status']);
check('blank id becomes NULL', null === $columns['rights_statement_id']);
check('cc_license_id cast to int', 7 === $columns['cc_license_id']);
check('text trimmed', 'CC-BY' === $columns['license_identifier']);
check('blank text becomes NULL', null === $columns['donor_name']);
check('end_date_open clears end_date', null === $columns['end_date']);
check('license_type is not a column', !array_key_exists('license_type', $columns));
check('rights_note goes to i18n, not rights_record', !array_key_exists('rights_note', $columns));
check('blank basis defaults to copyright', 'copyright' === RightsService::recordColumnsFromForm(['object_id' => 1])['basis']);

// Grants from the parallel form arrays.
$grants = RightsService::grantsFromForm(['disseminate', '', 'render'], ['disallow', 'allow', ''], ['Donor', '', '']);
check('empty act rows skipped', 2 === count($grants));
check('restriction kept', 'disallow' === $grants[0]['restriction']);
check('blank restriction defaults to allow', 'allow' === $grants[1]['restriction']);
check('reason kept', 'Donor' === $grants[0]['restriction_reason']);
check('non-array form input tolerated', [] === RightsService::grantsFromForm(null, 'x', 5));

// Grants normalised for rights_grant / rights_grant_i18n.
preg_match('/CREATE TABLE IF NOT EXISTS `rights_grant` \((.*?)\) ENGINE/s', $sql, $g);
preg_match_all('/^\s+`([a-z_]+)`/m', $g[1] ?? '', $gcols);
$norm = RightsService::normaliseGrants($grants);
$unknownGrant = array_diff(array_keys($norm[0]), array_merge($gcols[1], ['restriction_note']));
check('normalised grant keys are rights_grant columns or the i18n note', [] === $unknownGrant);
check('restriction_reason stored as restriction_note', 'Donor' === $norm[0]['restriction_note']);

// View array for the templates.
$row = (object) [
    'id' => 5, 'object_id' => 42, 'basis' => 'copyright', 'end_date' => null,
    'copyright_holder' => '', 'donor_name' => 'A Donor', 'cc_license_id' => 3,
    'copyright_determination_date' => '2020-01-02',
    'rights_statement_name' => 'In Copyright', 'rights_statement_uri' => 'http://rs/InC',
    'cc_license_code' => 'CC-BY', 'cc_license_name' => 'Attribution', 'cc_license_uri' => 'http://cc',
];
$view = RightsService::recordToViewArray($row, [(object) ['act' => 'render', 'restriction' => 'allow', 'restriction_note' => 'r']]);
check('statement_name alias', 'In Copyright' === $view['statement_name']);
check('cc_code alias', 'CC-BY' === $view['cc_code']);
check('end_date_open derived', 1 === $view['end_date_open']);
check('rights_holder_name falls back to donor', 'A Donor' === $view['rights_holder_name']);
check('license_type derived from cc_license_id', 'cc' === $view['license_type']);
check('copyright_status_date alias', '2020-01-02' === $view['copyright_status_date']);
check('granted_rights carry restriction_reason', 'r' === $view['granted_rights'][0]['restriction_reason']);

// Restriction messages.
check('embargo message', 'This item is under embargo until 2030-01-01' === RightsService::restrictionMessage(['type' => 'embargo', 'until' => '2030-01-01']));
check('open embargo message', str_ends_with(RightsService::restrictionMessage(['type' => 'embargo', 'until' => null]), 'further notice'));
check('grant message', 'Disseminate not allowed: Donor' === RightsService::restrictionMessage(['type' => 'grant', 'act' => 'disseminate', 'reason' => 'Donor']));

echo PHP_EOL.($failures ? "$failures check(s) failed" : 'all checks passed').PHP_EOL;
exit($failures ? 1 : 0);
