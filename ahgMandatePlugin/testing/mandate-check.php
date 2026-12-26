<?php

/**
 * Mandates as linked entities (#261), on in-memory SQLite. Touches no real
 * database and does not boot Symfony. Checks validation, links with dates to
 * agents and functions, ISAAR mentions, CSV import (idempotent) and the RiC-O
 * export (rico:Mandate, rico:authorizes).
 *   php ahgMandatePlugin/testing/mandate-check.php
 * Exits 1 on any failed expectation.
 */
$framework = getenv('ATOM_FRAMEWORK') ?: '/usr/share/nginx/archive/atom-framework';
require $framework.'/vendor/autoload.php';
require_once dirname(__DIR__).'/lib/Services/MandateService.php';

use AhgMandate\Services\MandateService;
use Illuminate\Database\Capsule\Manager as DB;

$db = new DB();
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
$db->setAsGlobal();
DB::unprepared(<<<'SQL'
CREATE TABLE slug (object_id INTEGER, slug TEXT);
CREATE TABLE actor (id INTEGER PRIMARY KEY, entity_type_id INTEGER);
CREATE TABLE actor_i18n (id INTEGER, culture TEXT, authorized_form_of_name TEXT, mandates TEXT);
CREATE TABLE function_object (id INTEGER PRIMARY KEY);
CREATE TABLE function_object_i18n (id INTEGER, culture TEXT, authorized_form_of_name TEXT);
CREATE TABLE mandate (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT, mandate_type TEXT, identifier TEXT, jurisdiction TEXT, in_force_from TEXT, in_force_to TEXT,
  text_url TEXT, description TEXT, source TEXT, created_by INTEGER, created_at TEXT, updated_at TEXT);
CREATE TABLE mandate_link (id INTEGER PRIMARY KEY AUTOINCREMENT, mandate_id INTEGER, object_id INTEGER, target_type TEXT, start_date TEXT, end_date TEXT,
  note TEXT, mention TEXT, created_by INTEGER, created_at TEXT);
INSERT INTO slug VALUES (20, 'national-archives'), (21, 'records-office'), (30, 'records-management');
INSERT INTO actor VALUES (20, 131), (21, 131);
INSERT INTO actor_i18n VALUES (20, 'en', 'National Archives', 'Archives Act 43 of 1996; Promotion of Access to Information Act'), (21, 'en', 'Records Office', NULL);
INSERT INTO function_object VALUES (30);
INSERT INTO function_object_i18n VALUES (30, 'en', 'Records management');
SQL);

$fails = 0;
$check = function (string $label, bool $ok) use (&$fails) {
    echo ($ok ? 'PASS ' : 'FAIL ').$label."\n";
    $fails += $ok ? 0 : 1;
};

$svc = new MandateService('en');
$errors = [];
$check('title is required', null === $svc->save(['title' => ' ', 'mandate_type' => 'legislation'], null, 1, $errors) && $errors);
$check('unknown type refused', null === $svc->save(['title' => 'X', 'mandate_type' => 'decree'], null, 1, $errors));
$check('non-web link refused', null === $svc->save(['title' => 'X', 'text_url' => 'javascript:alert(1)'], null, 1, $errors));
$check('bad date refused', null === $svc->save(['title' => 'X', 'in_force_from' => 'last year'], null, 1, $errors));
$act = $svc->save(['title' => 'Archives Act', 'mandate_type' => 'legislation', 'identifier' => 'Act 43 of 1996', 'jurisdiction' => 'ZA',
    'in_force_from' => '1997-01-01', 'text_url' => 'https://example.org/act43'], null, 1);
$check('mandate saved', $act > 0);

$check('target type of an actor', 'actor' === $svc->targetType(20));
$check('target type of a function', 'function' === $svc->targetType(30));
$check('target resolved by slug', 21 === $svc->resolveTarget('records-office'));
$check('function resolved by name', 30 === $svc->resolveTarget('Records management'));

$l1 = $svc->link($act, 20, '1997', null, null, 'Archives Act 43 of 1996', 1);
$l2 = $svc->link($act, 21, '2001-04-01', '2010-03-31', 'Delegated office', null, 1);
$l3 = $svc->link($act, 30, null, null, null, null, 1);
$check('linking to something that is neither agent nor function is refused', null === $svc->link($act, 999, null, null, null, null, 1));
$links = $svc->linksForMandate($act);
$agents = array_values(array_filter($links, fn ($l) => 'actor' === $l->target_type));
$check('the Act lists both agents, with dates', 2 === count($agents)
    && '1997-01-01' === $agents[0]->start_date && '2001-04-01' === $agents[1]->start_date && '2010-03-31' === $agents[1]->end_date);
$check('the Act lists the function it governs', 1 === count(array_filter($links, fn ($l) => 'function' === $l->target_type)));
$check('first agent page lists the Act', 'Archives Act' === ($svc->linksForTarget(20)[0]->title ?? null));
$check('second agent page lists the Act with dates', '2010-03-31' === ($svc->linksForTarget(21)[0]->end_date ?? null));

$mentions = $svc->mentions(20);
$check('ISAAR text split into mentions', 2 === count($mentions));
$check('a mention already turned into a link is flagged', $mentions[0]['linked'] && !$mentions[1]['linked']);

$csv = tempnam(sys_get_temp_dir(), 'mand');
file_put_contents($csv, "\xEF\xBB\xBFtitle,type,identifier,jurisdiction,in_force_from\nArchives Act,legislation,Act 43 of 1996,ZA,1997\nRecords Policy,policy,,,2020\nBad,decree,,,\n");
$r = $svc->importCsv($csv, 'test', 1);
$check('CSV import adds the new row and skips the existing one', 1 === $r['created'] && 1 === $r['skipped'] && 1 === count($r['errors']));
$r = $svc->importCsv($csv, 'test', 1);
$check('importing the same list again adds nothing', 0 === $r['created'] && 2 === $r['skipped']);
unlink($csv);

$dir = sys_get_temp_dir().'/mandcheck'.getmypid();
@mkdir($dir.'/ahgNARSSAPlugin/data/mandates', 0777, true);
@mkdir($dir.'/ahgOtherPlugin/data/mandates', 0777, true);
touch($dir.'/ahgNARSSAPlugin/data/mandates/za.csv');
touch($dir.'/ahgOtherPlugin/data/mandates/x.csv');
$check('starter lists come from enabled plugins only', ['ahgNARSSAPlugin/za.csv'] === array_keys($svc->starterLists($dir, ['ahgNARSSAPlugin'])));
array_map('unlink', glob($dir.'/*/data/mandates/*.csv'));

$doc = $svc->exportRicO($act, 'https://example.org');
$graph = [];
foreach ($doc['@graph'] as $n) {
    $graph[$n['@id']] = $n;
}
$m = $graph["https://example.org/mandate/{$act}"];
$check('exported as rico:Mandate', 'rico:Mandate' === $m['@type'] && 'Archives Act' === $m['rico:title']);
$check('rico:authorizes both agents', [['@id' => 'https://example.org/national-archives'], ['@id' => 'https://example.org/records-office']] === $m['rico:authorizes']);
$check('agents typed as corporate bodies', 'rico:CorporateBody' === $graph['https://example.org/records-office']['@type']);
$rels = array_values(array_filter($doc['@graph'], fn ($n) => 'rico:MandateRelation' === $n['@type']));
$check('dated mandate relations', 2 === count($rels) && '2010-03-31' === ($rels[1]['rico:endDate'] ?? null));
$check('regulates the function activity', [['@id' => 'https://example.org/records-management#activity']] === $m['rico:regulatesOrRegulated']);

$check('unlink removes one link', null !== $svc->unlink($l2) && 2 === count($svc->linksForMandate($act)));
$check('delete removes the mandate and its links', $svc->delete($act) && 0 === DB::table('mandate_link')->where('mandate_id', $act)->count());

echo $fails ? "\n{$fails} failed\n" : "\nall passed\n";
exit($fails ? 1 : 0);
