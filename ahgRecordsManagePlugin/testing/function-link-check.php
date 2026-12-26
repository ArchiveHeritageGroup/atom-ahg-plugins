<?php

/**
 * File plan classes and ISDF functions as one function entity (#258), on
 * in-memory SQLite. Touches no real database and does not boot Symfony.
 * Checks inheritance down the file plan, record declaration, the retention
 * rule, and that the mapping step keeps every class and logs every decision.
 *   php ahgRecordsManagePlugin/testing/function-link-check.php
 * Exits 1 on any failed expectation.
 */
$framework = getenv('ATOM_FRAMEWORK') ?: '/usr/share/nginx/archive/atom-framework';
require $framework.'/vendor/autoload.php';
require_once dirname(__DIR__).'/lib/Services/FunctionLinkService.php';

use AhgRecordsManage\Services\FunctionLinkService;
use Illuminate\Database\Capsule\Manager as DB;

$db = new DB();
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
$db->setAsGlobal();
DB::unprepared(<<<'SQL'
CREATE TABLE function_object (id INTEGER PRIMARY KEY, description_identifier TEXT, source_culture TEXT);
CREATE TABLE function_object_i18n (id INTEGER, culture TEXT, authorized_form_of_name TEXT, classification TEXT);
CREATE TABLE information_object (id INTEGER PRIMARY KEY, identifier TEXT);
CREATE TABLE rm_fileplan_node (id INTEGER PRIMARY KEY, parent_id INTEGER, function_object_id INTEGER, node_type TEXT, code TEXT, title TEXT,
  description TEXT, disposal_class_id INTEGER, retention_period TEXT, disposal_action TEXT, status TEXT, depth INTEGER DEFAULT 0, lft INTEGER, rgt INTEGER, updated_at TEXT);
CREATE TABLE rm_email_capture (id INTEGER PRIMARY KEY, fileplan_node_id INTEGER, information_object_id INTEGER);
CREATE TABLE rm_record_fileplan (id INTEGER PRIMARY KEY, information_object_id INTEGER UNIQUE, fileplan_node_id INTEGER, declared_by INTEGER, declared_at TEXT);
CREATE TABLE rm_function_mapping (id INTEGER PRIMARY KEY, fileplan_node_id INTEGER UNIQUE, decision TEXT, function_object_id INTEGER,
  previous_function_object_id INTEGER, decided_by INTEGER, decided_at TEXT);
CREATE TABLE retention_schedule (id INTEGER PRIMARY KEY, code TEXT, title TEXT, active_period_years INTEGER, dormant_period_years INTEGER, disposal_action TEXT, legal_basis TEXT);
INSERT INTO function_object VALUES (10, 'F1', 'en'), (11, NULL, 'en'), (12, NULL, 'en');
INSERT INTO function_object_i18n VALUES (10, 'en', 'Finance', NULL), (11, 'en', 'Human resources', 'HR'), (12, 'en', 'Legal', NULL);
INSERT INTO information_object VALUES (1, NULL), (100, 'A'), (101, 'B'), (102, 'C');
INSERT INTO rm_fileplan_node (id, parent_id, function_object_id, node_type, code, title, retention_period, disposal_action, depth, lft) VALUES
  (1, NULL, NULL, 'function', 'F1', 'Finance', NULL, NULL, 0, 1),
  (2, 1, NULL, 'series', 'F1/1', 'Budgets', '7 years', 'destroy', 1, 2),
  (3, NULL, NULL, 'function', 'HR', 'Staffing', NULL, NULL, 0, 4),
  (4, NULL, NULL, 'function', 'ADM', 'Administration', NULL, NULL, 0, 6),
  (5, NULL, 99, 'function', 'OLD', 'Old link', NULL, NULL, 0, 8);
INSERT INTO rm_email_capture VALUES (1, 3, 102);
INSERT INTO retention_schedule VALUES (1, 'F1/1', 'Budgets', 5, 2, 'destroy', 'Act 1');
SQL);

$fails = 0;
$check = function (string $label, bool $ok) use (&$fails) {
    echo ($ok ? 'PASS ' : 'FAIL ').$label."\n";
    $fails += $ok ? 0 : 1;
};

$svc = new FunctionLinkService();
$check('unlinked class has no function', null === $svc->functionForNode(2));
$check('a link to a deleted function is ignored', null === $svc->functionForNode(5));

$rows = $svc->mappingRows();
$byNode = [];
foreach ($rows as $r) {
    $byNode[(int) $r->node->id] = $r;
}
$check('every class appears in the mapping', 5 === count($rows));
$check('name match suggested', 1 === count($byNode[1]->matches) && 10 === $byNode[1]->matches[0]->id);
$check('classification-equals-code match suggested', 1 === count($byNode[3]->matches) && 11 === $byNode[3]->matches[0]->id);
$check('no suggestion without an exact match', [] === $byNode[4]->matches);

$check('link exact matches links two classes', 2 === $svc->linkExactMatches(7));
$check('class linked to function', 10 === (int) DB::table('rm_fileplan_node')->where('id', 1)->value('function_object_id'));
$check('child class inherits the function', 10 === ($svc->functionForNode(2)['function_id'] ?? null));
$check('decision logged', 'linked' === DB::table('rm_function_mapping')->where('fileplan_node_id', 1)->value('decision'));

$check('declare a record', $svc->declare(100, 2, 7));
$check('declaring the root is refused', !$svc->declare(1, 2, 7));
$check('declaring under a missing class is refused', !$svc->declare(101, 999, 7));
$ctx = $svc->contextForRecord(100);
$check('record reaches its function through the class', 10 === $ctx['function_id']);
$check('breadcrumb is the path down the file plan', ['F1', 'F1/1'] === array_map(fn ($n) => $n->code, $ctx['breadcrumb']));
$check('retention rule from the class', '7 years' === $ctx['retention']['retention_period'] && 'destroy' === $ctx['retention']['disposal_action']);
$check('retention schedule matched by code', 'F1/1' === ($ctx['retention']['schedule']['code'] ?? null));
$check('declared email counts as a record of its function', [102] === $svc->recordIdsForFunction(11));
$check('records of a function include inherited classes', [100] === $svc->recordIdsForFunction(10));
$pos = $svc->positionsForFunction(10);
$check('file plan positions list the linked class and the class below it', [1, 2] === array_map(fn ($p) => (int) $p['node']->id, $pos)
    && $pos[0]['direct'] && !$pos[1]['direct'] && '7 years' === $pos[1]['retention']['retention_period']);

$check('re-declaring moves the record', $svc->declare(100, 1, 7) && 1 === DB::table('rm_record_fileplan')->count()
    && 1 === (int) DB::table('rm_record_fileplan')->value('fileplan_node_id'));

$newId = $svc->createFromNode(4, function (array $data) {
    DB::table('function_object')->insert(['id' => 13, 'description_identifier' => $data['descriptionIdentifier'], 'source_culture' => 'en']);
    DB::table('function_object_i18n')->insert(['id' => 13, 'culture' => 'en', 'authorized_form_of_name' => $data['authorizedFormOfName'], 'classification' => $data['classification']]);

    return 13;
}, 7);
$check('function created from a class carries its title and code', 13 === $newId
    && 'Administration' === DB::table('function_object_i18n')->where('id', 13)->value('authorized_form_of_name')
    && 'ADM' === DB::table('function_object')->where('id', 13)->value('description_identifier'));
$check('class linked to the created function', 13 === (int) DB::table('rm_fileplan_node')->where('id', 4)->value('function_object_id'));

$check('keep apart removes only the link', $svc->keepApart(3, 7)
    && null === DB::table('rm_fileplan_node')->where('id', 3)->value('function_object_id')
    && 'Staffing' === DB::table('rm_fileplan_node')->where('id', 3)->value('title'));
$log = DB::table('rm_function_mapping')->where('fileplan_node_id', 3)->first();
$check('the replaced link is kept in the log', 'unlinked' === $log->decision && 11 === (int) $log->previous_function_object_id);
$check('linking to a missing function is refused', !$svc->link(3, 999, 7));
$check('no class was lost', 5 === DB::table('rm_fileplan_node')->count());

echo $fails ? "\n{$fails} failed\n" : "\nall passed\n";
exit($fails ? 1 : 0);
