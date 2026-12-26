<?php

/**
 * A function's agents (with dates), records and RiC-O export (#258), on
 * in-memory SQLite. Touches no real database and does not boot Symfony.
 *   php ahgFunctionManagePlugin/testing/function-context-check.php
 * Exits 1 on any failed expectation.
 */
$framework = getenv('ATOM_FRAMEWORK') ?: '/usr/share/nginx/archive/atom-framework';
require $framework.'/vendor/autoload.php';
$plugins = dirname(__DIR__, 2);
require_once $plugins.'/ahgCorePlugin/lib/Services/I18nService.php';
require_once $plugins.'/ahgCorePlugin/lib/Services/RelationService.php';
require_once dirname(__DIR__).'/lib/Services/FunctionContextService.php';

use AhgFunctionManage\Services\FunctionContextService;
use Illuminate\Database\Capsule\Manager as DB;

$db = new DB();
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
$db->setAsGlobal();
// RelationService stamps rows with MySQL's NOW().
DB::connection()->getPdo()->sqliteCreateFunction('NOW', fn () => date('Y-m-d H:i:s'), 0);
DB::unprepared(<<<'SQL'
CREATE TABLE object (id INTEGER PRIMARY KEY AUTOINCREMENT, class_name TEXT, created_at TEXT, updated_at TEXT, serial_number INTEGER);
CREATE TABLE slug (object_id INTEGER, slug TEXT);
CREATE TABLE actor (id INTEGER PRIMARY KEY, entity_type_id INTEGER);
CREATE TABLE actor_i18n (id INTEGER, culture TEXT, authorized_form_of_name TEXT);
CREATE TABLE function_object (id INTEGER PRIMARY KEY, description_identifier TEXT);
CREATE TABLE function_object_i18n (id INTEGER, culture TEXT, authorized_form_of_name TEXT, description TEXT, history TEXT);
CREATE TABLE information_object (id INTEGER PRIMARY KEY, identifier TEXT);
CREATE TABLE information_object_i18n (id INTEGER, culture TEXT, title TEXT);
CREATE TABLE relation (id INTEGER PRIMARY KEY, subject_id INTEGER, object_id INTEGER, type_id INTEGER, start_date TEXT, end_date TEXT, source_culture TEXT);
CREATE TABLE relation_i18n (id INTEGER, culture TEXT, description TEXT, date TEXT);
INSERT INTO object (id, class_name) VALUES (10, 'QubitFunctionObject'), (20, 'QubitActor'), (21, 'QubitActor'), (30, 'QubitInformationObject'), (31, 'QubitInformationObject'), (40, 'QubitRelation');
INSERT INTO slug VALUES (10, 'finance'), (20, 'treasury'), (21, 'auditor'), (30, 'budget-1990'), (31, 'secret');
INSERT INTO actor VALUES (20, 131), (21, 132);
INSERT INTO actor_i18n VALUES (20, 'en', 'Treasury'), (21, 'en', 'Auditor-General');
INSERT INTO function_object VALUES (10, 'F1');
INSERT INTO function_object_i18n VALUES (10, 'en', 'Finance', 'Managing money', 'Since 1910');
INSERT INTO information_object VALUES (30, 'B/1'), (31, 'S/1');
INSERT INTO information_object_i18n VALUES (30, 'en', 'Budget 1990'), (31, 'en', 'Secret file');
INSERT INTO relation VALUES (40, 10, 30, NULL, NULL, NULL, 'en');
SQL);

$fails = 0;
$check = function (string $label, bool $ok) use (&$fails) {
    echo ($ok ? 'PASS ' : 'FAIL ').$label."\n";
    $fails += $ok ? 0 : 1;
};

$ctx = new FunctionContextService('en');
$check('dates normalised', '1990-01-01' === FunctionContextService::normaliseDate('1990')
    && '1990-05-01' === FunctionContextService::normaliseDate('1990-05') && null === FunctionContextService::normaliseDate('soon'));
$check('actor resolved by slug', 20 === $ctx->resolveActor('treasury'));
$check('actor resolved by exact name', 21 === $ctx->resolveActor('Auditor-General'));
$check('unknown actor not resolved', null === $ctx->resolveActor('Nobody'));

$rel = $ctx->linkAgent(10, 20, '1910', '1994-04-26', '', 'Main finance body');
$check('agent linked with a relation row', $rel > 0 && 1 === DB::table('relation')->where('id', $rel)->where('subject_id', 10)->where('object_id', 20)->count());
$check('linking to a missing actor is refused', null === $ctx->linkAgent(10, 99, null, null));
$agents = $ctx->agentsForFunction(10);
$check('function lists its agent with dates', 1 === count($agents) && 'Treasury' === $agents[0]->name
    && '1910-01-01' === $agents[0]->start_date && '1994-04-26' === $agents[0]->end_date && 'Main finance body' === $agents[0]->description);
$check('records are not listed as agents', 1 === count($agents));
$fns = $ctx->functionsForActor(20);
$check('agent lists its function with dates', 1 === count($fns) && 'Finance' === $fns[0]->name && '1910-01-01' === $fns[0]->start_date);

$records = $ctx->recordsForFunction(10, fn (array $ids) => array_values(array_diff($ids, [31])));
$check('related description listed as a record', 1 === count($records) && 30 === $records[0]->id && 'related' === $records[0]->via);

$doc = $ctx->exportRicO(10, 'https://example.org', fn (array $ids) => $ids);
$graph = [];
foreach ($doc['@graph'] as $n) {
    $graph[$n['@id']] = $n;
}
$act = $graph['https://example.org/finance#activity'] ?? null;
$check('function exported as rico:ActivityType', 'rico:ActivityType' === ($graph['https://example.org/finance']['@type'] ?? null));
$check('activity has the function as its type', $act && 'rico:Activity' === $act['@type'] && ['@id' => 'https://example.org/finance'] === $act['rico:hasActivityType']);
$check('agent performs the activity', [['@id' => 'https://example.org/treasury']] === ($act['rico:isOrWasPerformedBy'] ?? null)
    && 'rico:CorporateBody' === $graph['https://example.org/treasury']['@type']);
$perf = array_values(array_filter($doc['@graph'], fn ($n) => 'rico:PerformanceRelation' === $n['@type']));
$check('dated performance relation', 1 === count($perf) && '1910-01-01' === $perf[0]['rico:beginningDate'] && '1994-04-26' === $perf[0]['rico:endDate']);
$check('record documents the activity', ['@id' => 'https://example.org/finance#activity'] === ($graph['https://example.org/budget-1990']['rico:documents'] ?? null));

$check('unlink refuses a link of another function', !$ctx->unlinkAgent(11, $rel));
$check('unlink removes the link and its object row', $ctx->unlinkAgent(10, $rel)
    && 0 === DB::table('relation')->where('id', $rel)->count() && 0 === DB::table('object')->where('id', $rel)->count());
$check('unlink never removes a record link', !$ctx->unlinkAgent(10, 40) && 1 === DB::table('relation')->where('id', 40)->count());

echo $fails ? "\n{$fails} failed\n" : "\nall passed\n";
exit($fails ? 1 : 0);
