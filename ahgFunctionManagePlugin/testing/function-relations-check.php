<?php

/**
 * Function relations as base AtoM's ISDF form manages them (related functions,
 * authority records and resources), and RelationService::delete removing the
 * relation's `object` row. In-memory SQLite: touches no real database and does
 * not boot Symfony.
 *   php ahgFunctionManagePlugin/testing/function-relations-check.php
 * Exits 1 on any failed expectation.
 */
$framework = getenv('ATOM_FRAMEWORK') ?: '/usr/share/nginx/archive/atom-framework';
require $framework.'/vendor/autoload.php';
$plugins = dirname(__DIR__, 2);
foreach (['I18nService', 'ObjectService', 'OtherNameService', 'NoteService', 'RelationService'] as $class) {
    require_once $plugins.'/ahgCorePlugin/lib/Services/'.$class.'.php';
}
require_once dirname(__DIR__).'/lib/Services/FunctionCrudService.php';

use AhgCore\Services\RelationService;
use AhgFunctionManage\Services\FunctionCrudService as F;
use Illuminate\Database\Capsule\Manager as DB;

$db = new DB();
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
$db->setAsGlobal();
DB::connection()->getPdo()->sqliteCreateFunction('NOW', fn () => date('Y-m-d H:i:s'), 0);
DB::unprepared(<<<'SQL'
CREATE TABLE object (id INTEGER PRIMARY KEY AUTOINCREMENT, class_name TEXT, created_at TEXT, updated_at TEXT, serial_number INTEGER);
CREATE TABLE slug (object_id INTEGER, slug TEXT);
CREATE TABLE other_name (id INTEGER PRIMARY KEY, object_id INTEGER, type_id INTEGER);
CREATE TABLE other_name_i18n (id INTEGER, culture TEXT, name TEXT);
CREATE TABLE actor (id INTEGER PRIMARY KEY);
CREATE TABLE actor_i18n (id INTEGER, culture TEXT, authorized_form_of_name TEXT);
CREATE TABLE repository (id INTEGER PRIMARY KEY);
CREATE TABLE user (id INTEGER PRIMARY KEY);
CREATE TABLE donor (id INTEGER PRIMARY KEY);
CREATE TABLE rights_holder (id INTEGER PRIMARY KEY);
CREATE TABLE function_object (id INTEGER PRIMARY KEY);
CREATE TABLE function_object_i18n (id INTEGER, culture TEXT, authorized_form_of_name TEXT);
CREATE TABLE information_object (id INTEGER PRIMARY KEY, identifier TEXT);
CREATE TABLE information_object_i18n (id INTEGER, culture TEXT, title TEXT);
CREATE TABLE term (id INTEGER PRIMARY KEY, taxonomy_id INTEGER);
CREATE TABLE term_i18n (id INTEGER, culture TEXT, name TEXT);
CREATE TABLE relation (id INTEGER PRIMARY KEY, subject_id INTEGER, object_id INTEGER, type_id INTEGER, start_date TEXT, end_date TEXT, source_culture TEXT);
CREATE TABLE relation_i18n (id INTEGER, culture TEXT, description TEXT, date TEXT);
INSERT INTO object (id, class_name) VALUES (1, 'QubitInformationObject'), (10, 'QubitFunctionObject'), (11, 'QubitFunctionObject'),
  (20, 'QubitActor'), (21, 'QubitRepository'), (30, 'QubitInformationObject'), (162, 'QubitTerm'), (500, 'QubitRelation');
INSERT INTO slug VALUES (10, 'finance'), (11, 'audit'), (20, 'treasury'), (21, 'archives'), (30, 'budget-1990');
INSERT INTO actor VALUES (20), (21);
INSERT INTO repository VALUES (21);
INSERT INTO actor_i18n VALUES (20, 'en', 'Treasury'), (21, 'en', 'Archives');
INSERT INTO function_object VALUES (10), (11);
INSERT INTO function_object_i18n VALUES (10, 'en', 'Finance'), (11, 'en', 'Audit');
INSERT INTO information_object VALUES (1, NULL), (30, 'B/1');
INSERT INTO information_object_i18n VALUES (30, 'en', 'Budget 1990');
INSERT INTO term VALUES (162, 61), (5, 35);
INSERT INTO relation VALUES (500, 11, 20, NULL, NULL, NULL, 'en');
INSERT INTO relation_i18n VALUES (500, 'en', 'untouched', NULL);
SQL);

$fails = 0;
$check = function (string $label, bool $ok) use (&$fails) {
    echo ($ok ? 'PASS ' : 'FAIL ').$label."\n";
    $fails += $ok ? 0 : 1;
};

// Defect A: delete removes the object row too, and only for a relation id.
$rel = RelationService::save(['subject_id' => 10, 'object_id' => 30, 'type_id' => null], 'en', ['description' => 'x']);
RelationService::delete($rel);
$check('relation delete removes relation, i18n and object rows',
    !DB::table('relation')->where('id', $rel)->exists() && !DB::table('relation_i18n')->where('id', $rel)->exists()
    && !DB::table('object')->where('id', $rel)->exists());
RelationService::delete(20);
$check('delete with a non-relation id leaves that object alone', DB::table('object')->where('id', 20)->exists());

// Kinds and target resolution.
$check('function, agent and resource kinds', F::isOfKind('function', 11) && F::isOfKind('agent', 20) && F::isOfKind('resource', 30));
$check('repository is not an authority record', !F::isOfKind('agent', 21));
$check('root description is not a resource', !F::isOfKind('resource', 1));
$check('target by slug', 11 === F::resolveRelationTarget('function', 'audit'));
$check('target by exact name', 20 === F::resolveRelationTarget('agent', 'Treasury') && 30 === F::resolveRelationTarget('resource', 'Budget 1990'));
$check('wrong kind not resolved', null === F::resolveRelationTarget('agent', 'budget-1990'));
$check('dates normalised', '1990-01-01' === F::normaliseRelationDate('1990') && '1990-05-01' === F::normaliseRelationDate('1990-05')
    && null === F::normaliseRelationDate('') && false === F::normaliseRelationDate('soon') && false === F::normaliseRelationDate('1990-02-30'));

// Add each kind, as base stores it: subject = function, type only on functions.
$fr = F::saveRelation(10, 'function', ['targetId' => 11, 'typeId' => 162, 'description' => 'Oversees', 'startDate' => '1990-01-01'], 'en');
$ar = F::saveRelation(10, 'agent', ['targetId' => 20, 'typeId' => 162, 'date' => 'c. 1990'], 'en');
$rr = F::saveRelation(10, 'resource', ['targetId' => 30], 'en');
$check('function relation stored with type and object row', $fr && 1 === DB::table('relation')->where(['id' => $fr, 'subject_id' => 10, 'object_id' => 11, 'type_id' => 162])->count()
    && 'QubitRelation' === DB::table('object')->where('id', $fr)->value('class_name'));
$check('agent relation has no type', $ar && null === DB::table('relation')->where('id', $ar)->value('type_id')
    && 'c. 1990' === DB::table('relation_i18n')->where('id', $ar)->value('date'));
$check('resource relation stored', $rr && 30 === (int) DB::table('relation')->where('id', $rr)->value('object_id'));
$check('self link refused', null === F::saveRelation(10, 'function', ['targetId' => 10], 'en'));
$check('wrong type taxonomy refused', null === F::saveRelation(10, 'function', ['targetId' => 11, 'typeId' => 5], 'en'));
$check('target of the wrong kind refused', null === F::saveRelation(10, 'agent', ['targetId' => 30], 'en'));

// Read back for the page.
$check('related lists read back', 1 === count(F::getRelatedFunctions(10)) && 1 === count(F::getRelatedResources(10))
    && 'Oversees' === F::getRelatedFunctions(10)[0]->relationDescription);

// Edit keeps direction; the reverse side sees it too.
$check('edit updates description', $fr === F::saveRelation(10, 'function', ['targetId' => 11, 'description' => 'Reviews'], 'en', $fr)
    && 'Reviews' === DB::table('relation_i18n')->where('id', $fr)->value('description'));
$check('edit from the other function keeps direction', $fr === F::saveRelation(11, 'function', ['targetId' => 10, 'description' => 'Back'], 'en', $fr)
    && 10 === (int) DB::table('relation')->where('id', $fr)->value('subject_id'));
$check('edit of another function\'s relation refused', null === F::saveRelation(10, 'agent', ['targetId' => 20], 'en', 500));

// Delete.
$check('delete of another function\'s relation refused', !F::deleteRelation(10, 'agent', 500) && DB::table('relation')->where('id', 500)->exists());
$check('delete with the wrong kind refused', !F::deleteRelation(10, 'agent', $rr));
$check('delete removes the relation and its object row', F::deleteRelation(10, 'resource', $rr)
    && !DB::table('relation')->where('id', $rr)->exists() && !DB::table('object')->where('id', $rr)->exists());
$check('other relations untouched', DB::table('relation')->whereIn('id', [$fr, $ar, 500])->count() === 3
    && 'untouched' === DB::table('relation_i18n')->where('id', 500)->value('description'));

exit($fails ? 1 : 0);
