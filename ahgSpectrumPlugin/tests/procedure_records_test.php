<?php

/**
 * Museum collection procedures plugin: checks that need no database (#248).
 *
 *   php ahgSpectrumPlugin/tests/procedure_records_test.php
 *
 * - every record form against database/install.sql: its table exists and every field is a column
 * - validate(): required fields, real dates, decimals, list values, own links, lengths, totals
 * - the prefills that start a conservation treatment or a deaccession from another record
 * - the seeded workflows: valid JSON whose transitions use only declared states
 * - the procedure catalogue lists every procedure that has a record form or a workflow
 *
 * The screens themselves are covered by a browser test run against a test site.
 */

require_once __DIR__.'/../lib/SpectrumProcedureRecordService.class.php';
require_once __DIR__.'/../lib/ahgSpectrumWorkflowService.class.php';

use SpectrumProcedureRecordService as S;

$passed = 0;
$failed = 0;
function check(string $label, $got, $want = true): void
{
    global $passed, $failed;
    if ($got === $want) { ++$passed; printf("  PASS  %s\n", $label); return; }
    ++$failed;
    printf("  FAIL  %s\n        expected: %s\n        actual:   %s\n", $label, var_export($want, true), var_export($got, true));
}

// ---- forms against install.sql ------------------------------------------------
$sql = file_get_contents(__DIR__.'/../database/install.sql');
$columns = [];
preg_match_all('/CREATE TABLE IF NOT EXISTS `(spectrum_[a-z_]+)` \((.*?)\n\) ENGINE/s', $sql, $m, PREG_SET_ORDER);
foreach ($m as [, $table, $body]) {
    preg_match_all('/^\s+`([a-z_]+)` /m', $body, $c);
    $columns[$table] = $c[1];
}
$forms = S::forms();
check('nine record forms', count($forms), 9);
foreach ($forms as $type => $f) {
    $cols = $columns[$f['table']] ?? null;
    check("$type: table {$f['table']} is created in install.sql", null !== $cols);
    $cols = $cols ?? [];
    $missing = array_values(array_diff(array_keys($f['fields']), $cols));
    check("$type: every field is a column", $missing, []);
    foreach (['object_id', 'created_at', 'created_by'] as $col) {
        check("$type: has $col", in_array($col, $cols, true));
    }
    if (!empty($f['updated'])) {
        check("$type: has updated_at and updated_by", in_array('updated_at', $cols, true) && in_array('updated_by', $cols, true));
    }
    $bad = [];
    foreach ($f['fields'] as $name => $spec) {
        if (!in_array($spec[1], S::KINDS, true) || !in_array($spec[2] ?? '', ['', 'required'], true)
            || ('select' === $spec[1] && empty($spec[3]))) {
            $bad[] = $name;
        }
    }
    check("$type: field kinds and lists are valid", $bad, []);
    $computed = array_keys($f['sum'] ?? []);
    check("$type: list columns are fields or totals", array_values(array_diff($f['list'], array_keys($f['fields']), $computed)), []);
    check("$type: totals are columns", array_values(array_diff($computed, $cols)), []);
    check("$type: date column is a field", isset($f['fields'][$f['date']]));
    if ($f['number']) {
        check("$type: number column is a field", isset($f['fields'][$f['number'][0]]));
    }
    if (isset($f['from'])) {
        check("$type: start-from methods exist", method_exists(S::class, $f['from']['options']) && method_exists(S::class, $f['from']['prefill']));
    }
    if (isset($f['row_link'])) {
        $target = $forms[$f['row_link']['type']] ?? null;
        check("$type: row link starts a form that accepts it", ($target['from']['param'] ?? null) === $f['row_link']['param']);
    }
}
$prefixes = array_filter(array_map(fn ($f) => $f['number'][1] ?? null, $forms));
check('number prefixes are unique', count($prefixes), count(array_unique($prefixes)));
foreach (['spectrum_emergency_contact', 'spectrum_inventory_round', 'spectrum_inventory_check'] as $t) {
    check("install.sql creates $t", isset($columns[$t]));
}

// ---- validate() --------------------------------------------------------------
$f = S::form('conservation');
[$e] = S::validate($f, []);
check('empty conservation form: both required fields named', $e, ['Start date', 'Conservator']);
[$e, $v] = S::validate($f, ['treatment_date' => '2026-12-10', 'conservator_name' => 'A', 'treatment_cost' => '1 250,50', 'workflow_state' => 'approved']);
check('valid conservation form passes', $e, []);
check('decimal with space and comma stored as 1250.50', $v['treatment_cost'], '1250.50');
[$e] = S::validate($f, ['treatment_date' => '2026-02-30', 'conservator_name' => 'A']);
check('impossible date refused', $e, ['Start date']);
[$e] = S::validate($f, ['treatment_date' => '10/12/2026', 'conservator_name' => 'A']);
check('date not in Y-m-d refused', $e, ['Start date']);
[$e] = S::validate($f, ['treatment_date' => '2026-12-10', 'conservator_name' => 'A', 'workflow_state' => 'lost']);
check('value not on the list refused', $e, ['State']);
[$e] = S::validate($f, ['treatment_date' => '2026-12-10', 'conservator_name' => 'A', 'treatment_cost' => 'ten']);
check('non-number cost refused', $e, ['Cost']);
[$e] = S::validate($f, ['treatment_date' => '2026-12-10', 'conservator_name' => 'A', 'conservation_reference' => str_repeat('x', 51)], [], ['conservation_reference' => 50]);
check('text longer than its column refused', $e, ['Reference']);
$ins = S::form('insurance');
$base = ['cover_type' => 'insurance', 'cover_start' => '2026-12-01'];
[$e] = S::validate($ins, $base + ['loan_out_id' => '7'], ['loan_out' => [3 => 'L-1'], 'valuation' => []]);
check("another object's loan refused", $e, ['For loan out']);
[$e, $v] = S::validate($ins, $base + ['loan_out_id' => '3'], ['loan_out' => [3 => 'L-1'], 'valuation' => []]);
check('own loan accepted, stored as a number', [$e, $v['loan_out_id']], [[], 3]);
$rev = S::form('collections_review');
[$e, $v] = S::validate($rev, ['review_date' => '2026-12-20', 'reviewer' => 'R', 'recommended_action' => 'retain', 'score_significance' => '3', 'score_use' => '4']);
check('review total is the sum of the scores given', [$e, $v['total_score']], [[], 7]);
[, $v] = S::validate($rev, ['review_date' => '2026-12-20', 'reviewer' => 'R', 'recommended_action' => 'retain']);
check('review with no scores has no total', $v['total_score'], null);
[$e] = S::validate($rev, ['review_date' => '2026-12-20', 'reviewer' => 'R', 'recommended_action' => 'retain', 'score_condition' => '6']);
check('score outside 1 to 5 refused', $e, ['Condition']);
[$e] = S::validate(S::form('deaccession'), ['deaccession_date' => '2026-12-20', 'deaccession_reason' => 'x', 'legal_requirements_met' => '0']);
check('yes/no answer "No" accepted', $e, []);

// ---- prefills ----------------------------------------------------------------
$p = S::conservationPrefill((object) ['condition_reference' => 'CC-1', 'check_date' => '2026-12-05 10:00:00', 'overall_condition' => 'poor',
    'condition_note' => 'Flaking paint', 'recommended_treatment' => 'Consolidate', 'treatment_priority' => 'high']);
check('conservation from a condition check', $p, ['report_reference' => 'CC-1', 'condition_before' => 'poor - Flaking paint',
    'treatment_proposal' => "Consolidate\n\nPriority: high", 'workflow_state' => 'proposed']);
$p = S::conservationPrefill((object) ['check_date' => '2026-12-05 10:00:00', 'recommendations' => 'Clean']);
check('a check with no reference is named by its date', [$p['report_reference'], $p['condition_before'], $p['treatment_proposal']], ['Condition check 2026-12-05', '', 'Clean']);
$p = S::deaccessionPrefill((object) ['review_reference' => 'RV-1', 'review_date' => '2026-12-20', 'reviewer' => 'R', 'total_score' => 6, 'rationale' => 'Duplicate of 1990.4']);
check('deaccession from a collections review', $p, ['proposal_date' => '2026-12-20',
    'deaccession_reason' => "Collections review RV-1 (2026-12-20, R, score 6): recommended deaccession.\n\nDuplicate of 1990.4", 'workflow_state' => 'proposed']);

// ---- seeded workflows ----------------------------------------------------------
preg_match_all("/SELECT '([a-z_]+)', '[^']+', '(\\{.*?\\})', 1, 1\\s+FROM DUAL WHERE NOT EXISTS/s", $sql, $w, PREG_SET_ORDER);
check('three workflows seeded only where missing', array_column($w, 1), ['emergency_planning', 'collections_review', 'use_of_collections']);
foreach ($w as [, $type, $json]) {
    $c = json_decode($json, true);
    check("$type: workflow JSON parses", is_array($c));
    $states = $c['states'] ?? [];
    $used = [];
    foreach ($c['transitions'] ?? [] as $t) {
        $used = array_merge($used, [$t['to']], $t['from']);
    }
    check("$type: transitions use declared states", array_values(array_diff(array_unique($used), $states)), []);
    check("$type: initial state declared", in_array($c['initial_state'] ?? null, $states, true));
    check("$type: every step has a key", count(array_filter($c['steps'] ?? [], fn ($s) => !empty($s['key']))), count($c['steps'] ?? []));
}

// ---- catalogue -----------------------------------------------------------------
$procs = array_keys(ahgSpectrumWorkflowService::getProcedures());
$needed = array_merge(array_keys($forms), array_column($w, 1));
check('catalogue lists every procedure with a form or workflow', array_values(array_diff($needed, $procs)), []);

printf("\n%d passed, %d failed\n", $passed, $failed);
exit($failed ? 1 : 0);
