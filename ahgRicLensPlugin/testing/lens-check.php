<?php

/**
 * Contextual lens (#236), on in-memory SQLite with the real framework
 * RecordAccess and SearchAccessFilterService. Touches no real database and
 * does not boot Symfony; AtoM's ACL is stood in for by a small stub that lets
 * everyone read and nobody view drafts (the anonymous group's defaults), with
 * one actor denied, as AtoM denies donors.
 *   php ahgRicLensPlugin/testing/lens-check.php
 * Exits 1 on any failed expectation.
 */
$framework = getenv('ATOM_FRAMEWORK') ?: '/usr/share/nginx/archive/atom-framework';
require $framework.'/vendor/autoload.php';
require_once $framework.'/src/Services/Search/SearchAccessFilterService.php';
require_once $framework.'/src/Services/RecordAccess.php';
foreach (['LensError', 'LensVocabulary', 'LensDefinition', 'LensAccess', 'LensCatalogue', 'LensTraversal', 'LensManifest', 'LensStore', 'LensView'] as $class) {
    require_once dirname(__DIR__).'/lib/Lens/'.$class.'.php';
}

use AhgRicLens\Lens\LensAccess;
use AhgRicLens\Lens\LensCatalogue;
use AhgRicLens\Lens\LensDefinition;
use AhgRicLens\Lens\LensError;
use AhgRicLens\Lens\LensManifest;
use AhgRicLens\Lens\LensStore;
use AhgRicLens\Lens\LensTraversal;
use AhgRicLens\Lens\LensView;
use Illuminate\Database\Capsule\Manager as DB;

// AtoM's ACL as the anonymous group has it: read yes, viewDraft no; one actor denied.
class QubitAcl
{
    public static array $allow = ['read' => true, 'viewDraft' => false];
    public static array $deny = [];

    public static function check($resource, $action)
    {
        return !in_array((int) $resource->id, self::$deny, true) && (self::$allow[$action] ?? false);
    }
}
class QubitObject
{
    /** @var array<int, true> ids that are donors (actor rows that are not authority records) */
    public static array $donors = [];

    public static function getById($id)
    {
        $id = (int) $id;
        $class = isset(self::$donors[$id]) ? 'QubitDonor'
            : (DB::table('repository')->where('id', $id)->exists() ? 'QubitRepository'
            : (DB::table('actor')->where('id', $id)->exists() ? 'QubitActor'
            : (DB::table('term')->where('id', $id)->exists() ? 'QubitTerm' : 'QubitInformationObject')));
        $o = new $class();
        $o->id = $id;

        return $o;
    }
}
class QubitInformationObject extends QubitObject
{
}
class QubitActor extends QubitObject
{
}
class QubitDonor extends QubitActor
{
}
class QubitRepository extends QubitActor
{
}
class QubitTerm extends QubitObject
{
}

$capsule = new DB();
$capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
$capsule->setAsGlobal();
$pdo = DB::connection()->getPdo();
foreach ([
    'information_object (id INTEGER PRIMARY KEY, parent_id INT, repository_id INT, level_of_description_id INT, lft INT, rgt INT)',
    'information_object_i18n (id INT, culture TEXT, title TEXT)',
    'actor (id INTEGER PRIMARY KEY, entity_type_id INT)',
    'actor_i18n (id INT, culture TEXT, authorized_form_of_name TEXT)',
    'repository (id INTEGER PRIMARY KEY)',
    'term (id INTEGER PRIMARY KEY, taxonomy_id INT)',
    'term_i18n (id INT, culture TEXT, name TEXT)',
    'slug (object_id INT, slug TEXT)',
    'status (object_id INT, type_id INT, status_id INT)',
    'event (id INTEGER PRIMARY KEY, object_id INT, actor_id INT, type_id INT, start_date TEXT, end_date TEXT)',
    'event_i18n (id INT, culture TEXT, date TEXT)',
    'object_term_relation (id INTEGER PRIMARY KEY, object_id INT, term_id INT)',
    'relation (id INTEGER PRIMARY KEY, subject_id INT, object_id INT, type_id INT)',
    'acl_user_group (user_id INT, group_id INT)',
    'security_classification (id INT, level INT)',
    'object_security_classification (object_id INT, classification_id INT, active INT)',
    'user_security_clearance (user_id INT, classification_id INT, expires_at TEXT)',
    'rights_embargo (id INTEGER PRIMARY KEY, object_id INT, status TEXT, embargo_type TEXT, start_date TEXT, end_date TEXT)',
    'ric_lens (id INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT UNIQUE, owner_id INT, visibility TEXT, current_revision INT, title TEXT, created_at TEXT, updated_at TEXT)',
    'ric_lens_revision (id INTEGER PRIMARY KEY AUTOINCREMENT, lens_id INT, revision INT, definition TEXT, created_by INT, created_at TEXT, UNIQUE (lens_id, revision))',
    'ric_lens_execution (id INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT UNIQUE, lens_id INT, revision INT, user_id INT, scope TEXT, status TEXT, stopped_by TEXT, limits_json TEXT, error_code TEXT, started_at TEXT, finished_at TEXT)',
    'ric_lens_result (id INTEGER PRIMARY KEY AUTOINCREMENT, execution_id INT UNIQUE, manifest TEXT, entity_keys TEXT, checksum TEXT, selected_count INT, context_count INT, assertion_count INT, created_at TEXT)',
] as $table) {
    $pdo->exec('CREATE TABLE '.$table);
}

const BASE = 'https://psis.example';
const REPO = 500;
const FONDS = 10;
const SERIES = 11;
const FILE_A = 12;
const DRAFT = 13;
const BEHIND = 14;   // published, but only reachable through the draft
const EMBARGO = 15;
const CLASSIFIED = 16;
const ALICE = 100;
const BOB = 101;     // reachable from the public records only by the spouse relation
const COUNCIL = 102;
const COMMITTEE = 103;
const DONOR = 104;   // AtoM's ACL denies it
const SECRET = 105;  // a person linked only to the draft and the embargoed record
const DURBAN = 400;

$records = [FONDS => [1, 'Council fonds', 'Fonds'], SERIES => [FONDS, 'Minutes series', 'Series'], FILE_A => [SERIES, 'Minutes 1950', 'File'],
    DRAFT => [SERIES, 'SECRET draft file', 'File'], BEHIND => [DRAFT, 'SECRET behind the draft', 'Item'], EMBARGO => [SERIES, 'SECRET embargoed item', 'Item'],
    CLASSIFIED => [SERIES, 'SECRET classified item', 'Item']];
DB::table('term_i18n')->insert([['id' => 700, 'culture' => 'en', 'name' => 'Fonds'], ['id' => 701, 'culture' => 'en', 'name' => 'Series'],
    ['id' => 702, 'culture' => 'en', 'name' => 'File'], ['id' => 703, 'culture' => 'en', 'name' => 'Item'], ['id' => 111, 'culture' => 'en', 'name' => 'Creation']]);
$level = ['Fonds' => 700, 'Series' => 701, 'File' => 702, 'Item' => 703];
foreach ($records as $id => [$parent, $title, $lvl]) {
    DB::table('information_object')->insert(['id' => $id, 'parent_id' => $parent, 'repository_id' => FONDS === $id ? REPO : null, 'level_of_description_id' => $level[$lvl], 'lft' => $id * 10, 'rgt' => $id * 10 + 1]);
    DB::table('information_object_i18n')->insert(['id' => $id, 'culture' => 'en', 'title' => $title]);
    DB::table('status')->insert(['object_id' => $id, 'type_id' => 158, 'status_id' => DRAFT === $id ? 159 : 160]);
    DB::table('slug')->insert(['object_id' => $id, 'slug' => 'io-'.$id]);
}
foreach ([REPO => [131, 'Archive'], ALICE => [132, 'Alice'], BOB => [132, 'Bob'], COUNCIL => [131, 'Council'], COMMITTEE => [131, 'Committee'], DONOR => [132, 'SECRET donor'], SECRET => [132, 'SECRET person']] as $id => [$type, $name]) {
    DB::table('actor')->insert(['id' => $id, 'entity_type_id' => $type]);
    DB::table('actor_i18n')->insert(['id' => $id, 'culture' => 'en', 'authorized_form_of_name' => $name]);
    DB::table('slug')->insert(['object_id' => $id, 'slug' => 'actor-'.$id]);
}
DB::table('repository')->insert(['id' => REPO]);
DB::table('term')->insert(['id' => DURBAN, 'taxonomy_id' => 42]);
DB::table('term_i18n')->insert(['id' => DURBAN, 'culture' => 'en', 'name' => 'Durban']);
DB::table('slug')->insert(['object_id' => DURBAN, 'slug' => 'durban']);
DB::table('event')->insert([
    ['id' => 200, 'object_id' => FONDS, 'actor_id' => COUNCIL, 'type_id' => 111, 'start_date' => '1940-01-01', 'end_date' => null],
    ['id' => 201, 'object_id' => FILE_A, 'actor_id' => ALICE, 'type_id' => 111, 'start_date' => null, 'end_date' => null],
    ['id' => 202, 'object_id' => DRAFT, 'actor_id' => SECRET, 'type_id' => 111, 'start_date' => null, 'end_date' => null],
    ['id' => 203, 'object_id' => EMBARGO, 'actor_id' => SECRET, 'type_id' => 111, 'start_date' => null, 'end_date' => null],
]);
DB::table('relation')->insert([
    ['id' => 300, 'subject_id' => COUNCIL, 'object_id' => COMMITTEE, 'type_id' => 198],  // is the superior of
    ['id' => 301, 'subject_id' => ALICE, 'object_id' => BOB, 'type_id' => 214],          // spouse
    ['id' => 302, 'subject_id' => COMMITTEE, 'object_id' => COUNCIL, 'type_id' => 200],  // controls: a cycle
    ['id' => 303, 'subject_id' => ALICE, 'object_id' => DONOR, 'type_id' => 209],        // associate of a donor
    ['id' => 304, 'subject_id' => FILE_A, 'object_id' => BOB, 'type_id' => 161],         // name access point
    ['id' => 305, 'subject_id' => COUNCIL, 'object_id' => ALICE, 'type_id' => 202],      // is the owner of: no RiC-O property
    ['id' => 306, 'subject_id' => SECRET, 'object_id' => ALICE, 'type_id' => 210],       // friend, from the secret person
]);
DB::table('object_term_relation')->insert([['id' => 600, 'object_id' => FILE_A, 'term_id' => DURBAN], ['id' => 601, 'object_id' => DRAFT, 'term_id' => DURBAN]]);
DB::table('security_classification')->insert(['id' => 1, 'level' => 3]);
DB::table('object_security_classification')->insert(['object_id' => CLASSIFIED, 'classification_id' => 1, 'active' => 1]);
DB::table('rights_embargo')->insert(['object_id' => EMBARGO, 'status' => 'active', 'embargo_type' => 'full', 'start_date' => '2000-01-01', 'end_date' => null]);
// The person behind the draft is restricted only by what links them; make them otherwise unreachable.
QubitAcl::$deny = [DONOR, SECRET];

$fails = 0;
$check = function (bool $ok, string $what) use (&$fails) {
    echo ($ok ? 'PASS ' : 'FAIL ').$what."\n";
    $fails += $ok ? 0 : 1;
};
$snapshot = function (): string {
    $out = '';
    foreach (DB::select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'ric_lens%' AND name NOT LIKE 'sqlite_%' ORDER BY name") as $t) {
        $out .= $t->name.json_encode(DB::table($t->name)->get()->all());
    }

    return hash('sha256', $out);
};
$before = $snapshot();

$rico = static fn (string $p) => 'https://www.ica.org/standards/RiC/ontology#'.$p;
$lens = static fn (array $over = []) => array_merge(['schemaVersion' => '1', 'title' => 'Test', 'seeds' => [BASE.'/io-'.FONDS], 'predicates' => [$rico('isOrWasIncludedIn')],
    'direction' => 'in', 'depth' => 3, 'assertionKinds' => ['documented'], 'reviewStatuses' => ['accepted']], $over);
$refused = function (array $data, string $code) {
    try {
        LensDefinition::parse($data, BASE);
    } catch (LensError $e) {
        return $e->errorCode === $code;
    }

    return false;
};
$catalogue = new LensCatalogue(BASE);
$visitor = static fn () => new LensAccess(null, false);
$run = function (array $data, ?LensAccess $access = null, array $limits = []) use ($visitor) {
    $definition = LensDefinition::parse($data, BASE);
    $access ??= $visitor();

    return (new LensTraversal(new LensCatalogue(BASE), $access, array_merge($definition->limits($access->isVisitor()), $limits)))->run($definition);
};
$names = function (LensTraversal $t) use ($catalogue) {
    return implode('|', $catalogue->labels(array_keys($t->nodes)));
};

// A13: the definition is refused, never ignored.
$check($refused($lens(['colour' => 'red']), LensError::INVALID), 'unknown field refused');
$check($refused($lens(['predicates' => [$rico('isOwnedBy')]]), LensError::INVALID), 'unknown relation refused');
$check($refused($lens(['predicates' => [$rico('hasOrHadMainLanguage')]]), LensError::UNSUPPORTED), 'RiC-O 1.2 relation refused as unsupported');
$check($refused($lens(['schemaVersion' => '2']), LensError::UNSUPPORTED), 'version 2 (time and place) refused as unsupported');
$check($refused($lens(['temporal' => []]), LensError::UNSUPPORTED), 'a condition on time refused, not dropped');
$check($refused($lens(['depth' => 4]), LensError::INVALID), 'depth 4 refused');
$check($refused($lens(['depth' => '2']), LensError::INVALID), 'depth as text refused');
$check($refused($lens(['direction' => 'sideways']), LensError::INVALID), 'unknown direction refused');
$check($refused($lens(['limits' => ['rows' => 5]]), LensError::INVALID), 'unknown limit refused');
$check($refused($lens(['limits' => ['nodes' => 5000]]), LensError::INVALID), 'limit past the ceiling refused');
$check($refused($lens(['assertionKinds' => ['guessed']]), LensError::INVALID), 'unknown assertion kind refused');
$check($refused($lens(['entityTypes' => [$rico('Mechanism')]]), LensError::INVALID), 'unknown entity type refused');
$check($refused($lens(['catalogues' => ['https://other.example']]), LensError::UNSUPPORTED), 'another catalogue refused');
$check($refused($lens(['seeds' => ['javascript:alert(1)']]), LensError::INVALID), 'a seed that is not an IRI refused');
$check(LensDefinition::parse($lens(['id' => 'x', 'creator' => 'Someone']), BASE)->data === LensDefinition::parse($lens(), BASE)->data, 'id and creator are kept by the server, not taken from what was sent');

// Arrangement, as a visitor: drafts, embargoes, classification and what lies behind them never appear.
$t = $run($lens());
$label = $names($t);
$check(['io:10', 'io:11', 'io:12'] === array_keys($t->nodes), 'arrangement holds the fonds, series and public file, in order');
$check(!str_contains($label, 'SECRET'), 'no restricted record named in the arrangement');
$check(!isset($t->nodes['io:'.BEHIND]), 'a published record behind a draft is not reached (A03)');
$check(null === $t->stopped, 'complete within what the visitor may read');
$check(2 === count($t->edges), 'two arrangement relations, none to a hidden record');
foreach ($t->edges as $e) {
    $check(isset($t->nodes[$e['subject']], $t->nodes[$e['object']]), 'no dangling edge '.$e['id']);
}

// Staff who may view drafts see the draft and what lies behind it; the embargo and classification still hold.
QubitAcl::$allow['viewDraft'] = true;
$staff = $run($lens(), new LensAccess(7, true));
QubitAcl::$allow['viewDraft'] = false;
$check(isset($staff->nodes['io:'.DRAFT], $staff->nodes['io:'.BEHIND]), 'staff with viewDraft reach the draft and below');
$check(!isset($staff->nodes['io:'.EMBARGO]) && !isset($staff->nodes['io:'.CLASSIFIED]), 'viewDraft lifts neither the embargo nor the classification');

// A02: governance with a cycle, several seeds, stable order.
$gov = $lens(['seeds' => [BASE.'/actor-'.COUNCIL, BASE.'/actor-'.COMMITTEE], 'direction' => 'both', 'depth' => 3,
    'predicates' => [$rico('hasOrHadSubordinate'), $rico('isOrWasControllerOf'), $rico('hasCreator'), $rico('hasOrHadHolder')]]);
$g1 = $run($gov);
$g2 = $run($gov);
$check(null === $g1->stopped, 'cyclic governance lens ends');
$check(array_keys($g1->nodes) === array_keys($g2->nodes) && array_keys($g1->edges) === array_keys($g2->edges), 'the same catalogue gives the same result');
$check(isset($g1->nodes['io:'.FONDS], $g1->nodes['repo:'.REPO]) && isset($g1->edges[BASE.'/relation/300'], $g1->edges[BASE.'/relation/302']), 'governance reaches the fonds, its holder and both relations of the cycle');
$check(!isset($g1->edges[BASE.'/relation/305']), 'a relation with no RiC-O property (is the owner of) is left out');
$check(BASE.'/relation/302' === $g1->edges[BASE.'/relation/302']['id'] && 'actor:103' === $g1->edges[BASE.'/relation/302']['subject'], 'controls reads from the controller');

// Relations of a person: the donor (ACL) and the secret person never appear, nor anything only they lead to.
$rel = $lens(['seeds' => [BASE.'/actor-'.ALICE], 'direction' => 'both', 'depth' => 2,
    'predicates' => [$rico('hasOrHadSpouse'), $rico('isAgentAssociatedWithAgent'), $rico('knows'), $rico('hasCreator'), $rico('hasOrHadSubject')]]);
$r = $run($rel);
$check(isset($r->nodes['actor:'.BOB], $r->nodes['io:'.FILE_A]), 'spouse and created file found');
$check(!isset($r->nodes['actor:'.DONOR]) && !isset($r->nodes['actor:'.SECRET]), 'denied actors never admitted (A04)');
$check(!str_contains($names($r), 'SECRET'), 'no restricted name in the relations of a person');
$check(!isset($r->nodes['io:'.DRAFT]) && !isset($r->nodes['io:'.EMBARGO]), 'records only reached through hidden ends stay hidden');
$check(isset($r->edges[BASE.'/relation/304']), 'name access point read as hasOrHadSubject');

// Places and depth 0.
$p = $run($lens(['seeds' => [BASE.'/durban'], 'direction' => 'in', 'depth' => 1, 'predicates' => [$rico('hasOrHadSubject')]]));
$check(['term:400', 'io:12'] === array_keys($p->nodes), 'a place reaches only the public description that names it');
$z = $run($lens(['depth' => 0]));
$check(['io:10'] === array_keys($z->nodes) && [] === $z->edges, 'depth 0 gives the seeds only');
$hidden = $run($lens(['seeds' => [BASE.'/io-'.DRAFT, BASE.'/io-'.FILE_A], 'depth' => 0]));
$check(['io:12'] === array_keys($hidden->nodes), 'a starting point the reader may not read is left out without a word');
$inferred = $run($lens(['assertionKinds' => ['inferred']]));
$check(['io:10'] === array_keys($inferred->nodes), 'a lens counting only inferred assertions follows nothing here');

// Selection and context.
$people = $run($lens(['seeds' => [BASE.'/io-'.FONDS], 'direction' => 'both', 'depth' => 3, 'predicates' => [$rico('isOrWasIncludedIn'), $rico('hasCreator')], 'entityTypes' => [$rico('Person')]]));
$check($people->nodes['actor:'.ALICE]['selected'] && !$people->nodes['io:'.FILE_A]['selected'] && !isset($people->nodes['actor:'.COUNCIL]), 'people selected, the way to them kept as context, the rest dropped');

// A07: limits give a labelled partial result without dangling edges.
$small = $run($lens(), null, ['nodes' => 2]);
$check('nodes' === $small->stopped && 2 === count($small->nodes), 'node limit gives a partial result');
foreach ($small->edges as $e) {
    $check(isset($small->nodes[$e['subject']], $small->nodes[$e['object']]), 'no dangling edge in the partial result');
}
$edgeLimit = $run($gov, null, ['edges' => 1]);
$check('edges' === $edgeLimit->stopped && 1 === count($edgeLimit->edges), 'edge limit gives a partial result');
$denied = $run($lens(['seeds' => [BASE.'/io-'.SERIES], 'direction' => 'in', 'depth' => 1]), null, ['nodes' => 2]);
$check(null === $denied->stopped, 'hidden records do not use up the limit nor mark the result partial');

// Visitor limits are lower.
$check(300 === LensDefinition::parse($lens(), BASE)->limits(true)['nodes'] && 1000 === LensDefinition::parse($lens(), BASE)->limits(false)['nodes'], 'a visitor runs under the lower limits');

// Stored results: kept, checked again each time they are shown.
$store = new LensStore(BASE);
$uuid = $store->create(LensDefinition::parse($lens(), BASE), 7);
$kept = $store->find($uuid);
$check(1 === (int) $kept->current_revision && 'private' === $kept->visibility, 'a new lens is private, revision 1');
$check(!LensStore::canView($kept, 8, true) && !LensStore::canView($kept, null, false), 'a private lens is not opened by others');
$store->share($kept, 'public', true);
$kept = $store->find($uuid);
$run1 = $store->execute($kept, $catalogue, $visitor());
$execution = $store->execution($run1);
$check('succeeded' === $execution->status && 3 === (int) $execution->selected_count, 'a visitor run is kept with its manifest');
$check(!str_contains($execution->manifest, 'SECRET') && !str_contains($execution->manifest, 'Minutes'), 'a manifest holds IRIs, no titles');
$check($execution->checksum === LensManifest::checksum(json_decode($execution->manifest, true)), 'the checksum is over the canonical manifest');
$check($store->execute($kept, $catalogue, $visitor()) === $run1, 'a visitor run is shown again within five minutes');
$view = new LensView($execution, $store->definition($kept), new LensCatalogue(BASE), $visitor());
$check(3 === count($view->nodes) && 'Council fonds' === $view->nodes['io:'.FONDS]['label'], 'the kept result shows, names read now');
$check(str_contains($view->svg(static fn ($n) => '/'.$n['page']['slug']), '<a href="/io-12"'), 'every drawn entity links to its page');

// A11: what was readable is withdrawn: the whole result is withheld.
DB::table('status')->where('object_id', FILE_A)->update(['status_id' => 159]);
try {
    new LensView($store->execution($run1), $store->definition($kept), new LensCatalogue(BASE), $visitor());
    $check(false, 'a result naming a now-draft record is withheld');
} catch (LensError $e) {
    $check(LensError::POLICY_CHANGED === $e->errorCode && !str_contains($e->getMessage(), 'Minutes'), 'a result naming a now-draft record is withheld, nothing named');
}
DB::table('status')->where('object_id', FILE_A)->update(['status_id' => 160]);
DB::table('rights_embargo')->insert(['object_id' => SERIES, 'status' => 'active', 'embargo_type' => 'full', 'start_date' => '2000-01-01', 'end_date' => null]);
try {
    new LensView($store->execution($run1), $store->definition($kept), new LensCatalogue(BASE), $visitor());
    $check(false, 'a result naming a now-embargoed record is withheld');
} catch (LensError $e) {
    $check(LensError::POLICY_CHANGED === $e->errorCode, 'a result naming a now-embargoed record is withheld');
}
DB::table('rights_embargo')->where('object_id', SERIES)->delete();
DB::table('information_object')->where('id', FILE_A)->update(['parent_id' => FONDS]);
try {
    new LensView($store->execution($run1), $store->definition($kept), new LensCatalogue(BASE), $visitor());
    $check(false, 'a result whose arrangement changed is withheld');
} catch (LensError $e) {
    $check(LensError::POLICY_CHANGED === $e->errorCode, 'a result whose arrangement changed is withheld');
}
DB::table('information_object')->where('id', FILE_A)->update(['parent_id' => SERIES]);
$check(3 === count((new LensView($store->execution($run1), $store->definition($kept), new LensCatalogue(BASE), $visitor()))->nodes), 'once restored, the result shows again');
$tampered = clone $store->execution($run1);
$tampered->manifest = str_replace('io-12', 'io-13', $tampered->manifest);
try {
    new LensView($tampered, $store->definition($kept), new LensCatalogue(BASE), $visitor());
    $check(false, 'a tampered manifest is refused');
} catch (LensError $e) {
    $check(true, 'a tampered manifest is refused');
}

// A staff result that named a draft is never shown to a visitor.
QubitAcl::$allow['viewDraft'] = true;
$staffRun = $store->execute($kept, $catalogue, new LensAccess(7, true));
QubitAcl::$allow['viewDraft'] = false;
$staffExecution = $store->execution($staffRun);
$check(!LensStore::mayOpenRun($staffExecution, $kept, null, false) && !LensStore::mayOpenRun($staffExecution, $kept, 8, true), 'a staff run opens for nobody else');
try {
    new LensView($staffExecution, $store->definition($kept), new LensCatalogue(BASE), $visitor());
    $check(false, 'a staff result naming a draft fails the visitor check');
} catch (LensError $e) {
    $check(LensError::POLICY_CHANGED === $e->errorCode, 'a staff result naming a draft fails the visitor check');
}

// A09 and A17: revisions are numbered, a stale edit conflicts, old runs stay distinct.
$check(2 === $store->revise($kept, 1, LensDefinition::parse($lens(['depth' => 1]), BASE), 7), 'revision 2 saved');
try {
    $store->revise($kept, 1, LensDefinition::parse($lens(['depth' => 2]), BASE), 8);
    $check(false, 'stale revision conflicts');
} catch (LensError $e) {
    $check(LensError::CONFLICT === $e->errorCode, 'stale revision conflicts, nothing lost');
}
$kept = $store->find($uuid);
$check(3 === $store->definition($kept, 1)->data['depth'] && 1 === $store->definition($kept)->data['depth'], 'old revision kept unchanged');
$check(1 === (int) $store->execution($run1)->revision, 'the old run still names revision 1');

// T02, A14: nothing a lens does writes to the catalogue.
$check($before === $snapshot(), 'no catalogue table changed');
$store->delete($kept);
$check(0 === DB::table('ric_lens_execution')->count() + DB::table('ric_lens_revision')->count() + DB::table('ric_lens')->count() + DB::table('ric_lens_result')->count(), 'deleting a lens deletes its revisions, runs and results');
$check($before === $snapshot(), 'still no catalogue table changed');

// Donors stay out of lenses for every reader (24 Dec 2026): an actor row that is a donor is never readable.
$check((new LensAccess(null, false))->mayRead('actor:100'), 'authority record 100 is readable (control)');
QubitObject::$donors[100] = true;
$check(!(new LensAccess(null, false))->mayRead('actor:100'), 'the same actor row as a donor is never readable');
$check(!(new LensAccess(1, true))->mayRead('actor:100'), 'not even for a signed-in reader');
unset(QubitObject::$donors[100]);
$check(LensStore::canEdit((object) ['owner_id' => 7, 'visibility' => 'private'], 7, true), 'an editor may change their own lens (control)');
$check(!LensStore::canEdit((object) ['owner_id' => 7, 'visibility' => 'private'], 7, false), 'an owner who is not an editor may not change it');

echo $fails ? "{$fails} FAILED\n" : "All checks passed\n";
exit($fails ? 1 : 0);
