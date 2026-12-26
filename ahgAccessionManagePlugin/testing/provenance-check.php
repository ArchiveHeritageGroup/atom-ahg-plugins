<?php

/**
 * Provenance review check (ProvenanceProposalService, atom-ahg-plugins#259).
 *
 * Runs against a throwaway in-memory SQLite database holding the smallest
 * stand-ins for the base AtoM tables the service reads, so it needs no
 * server and touches no site. Checks: proposals from one and from several
 * accessions, confidential sources left out, nothing written before a
 * decision, accept / edit / decline recorded with reviewer and time, decline
 * empties a field that still holds the proposal word for word, and a later
 * accession change flags the description without changing it.
 *
 * Run:  php ahgAccessionManagePlugin/testing/provenance-check.php
 */
$autoload = null;
foreach ([dirname(__DIR__, 3).'/atom-framework/vendor/autoload.php',
          dirname(__DIR__, 4).'/atom-framework/vendor/autoload.php',
          '/usr/share/nginx/archive/atom-framework/vendor/autoload.php'] as $candidate) {
    if (file_exists($candidate)) {
        $autoload = $candidate;

        break;
    }
}
if (null === $autoload) {
    fwrite(STDERR, "cannot find atom-framework/vendor/autoload.php\n");
    exit(2);
}
require $autoload;
require dirname(__DIR__).'/lib/Services/ProvenanceProposalService.php';

use AhgAccessionManage\Services\ProvenanceProposalService as S;
use Illuminate\Database\Capsule\Manager as DB;

$db = new DB();
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
$db->setAsGlobal();

DB::unprepared(<<<'SQL'
CREATE TABLE object (id INTEGER PRIMARY KEY, updated_at TEXT);
CREATE TABLE slug (object_id INTEGER, slug TEXT);
CREATE TABLE relation (id INTEGER PRIMARY KEY, subject_id INTEGER, object_id INTEGER, type_id INTEGER);
CREATE TABLE accession (id INTEGER PRIMARY KEY, identifier TEXT, date TEXT, acquisition_type_id INTEGER, source_culture TEXT);
CREATE TABLE accession_i18n (id INTEGER, culture TEXT, title TEXT, archival_history TEXT, source_of_acquisition TEXT);
CREATE TABLE term_i18n (id INTEGER, culture TEXT, name TEXT);
CREATE TABLE actor (id INTEGER PRIMARY KEY, source_culture TEXT);
CREATE TABLE actor_i18n (id INTEGER, culture TEXT, authorized_form_of_name TEXT);
CREATE TABLE accession_caais_source (accession_id INTEGER, actor_id INTEGER, confidentiality TEXT);
CREATE TABLE information_object (id INTEGER PRIMARY KEY, source_culture TEXT);
CREATE TABLE information_object_i18n (id INTEGER, culture TEXT, archival_history TEXT, acquisition TEXT);
CREATE TABLE accession_provenance_decision (id INTEGER PRIMARY KEY AUTOINCREMENT, information_object_id INTEGER, field TEXT,
  decision TEXT, proposed_text TEXT, final_text TEXT, previous_text TEXT, source_hash TEXT, accession_ids TEXT, culture TEXT,
  reviewer_id INTEGER, reviewer_name TEXT, decided_at TEXT);

INSERT INTO term_i18n VALUES (500, 'en', 'Gift'), (501, 'en', 'Transfer');
INSERT INTO actor VALUES (20, 'en'), (21, 'en'), (22, 'en');
INSERT INTO actor_i18n VALUES (20, 'en', 'Jane Donor'), (21, 'en', 'Secret Donor'), (22, 'en', 'City Council');

INSERT INTO accession VALUES (10, '2026.001', '2026-03-01 00:00:00', 500, 'en'), (11, '2026.002', '2026-04-02', 501, 'en');
INSERT INTO accession_i18n VALUES (10, 'en', 'Farm papers', 'Kept by the family on the farm until 2025.', NULL),
                                  (11, 'en', 'Council minutes', 'Held in the council strongroom.', NULL);
INSERT INTO slug VALUES (10, 'acc-1'), (11, 'acc-2'), (100, 'desc-1'), (101, 'desc-2');
-- donors (169): accession 10 has Jane and a confidential donor; 11 has the council
INSERT INTO relation (subject_id, object_id, type_id) VALUES (10, 20, 169), (10, 21, 169), (11, 22, 169);
INSERT INTO accession_caais_source VALUES (10, 21, 'confidential');

-- description 100 made from accession 10: base copied the custodial history
INSERT INTO object VALUES (100, NULL), (101, NULL);
INSERT INTO information_object VALUES (100, 'en'), (101, 'en');
INSERT INTO information_object_i18n VALUES (100, 'en', 'Kept by the family on the farm until 2025.', NULL), (101, 'en', NULL, NULL);
INSERT INTO relation (subject_id, object_id, type_id) VALUES (100, 10, 167);
-- description 101 fed by both accessions
INSERT INTO relation (subject_id, object_id, type_id) VALUES (101, 10, 167), (101, 11, 167);
SQL);

$fails = 0;
$n = 0;
function check(string $what, bool $ok): void
{
    global $fails, $n;
    ++$n;
    if (!$ok) {
        ++$fails;
    }
    echo ($ok ? 'PASS ' : 'FAIL ').$what."\n";
}
$io = fn (int $id) => DB::table('information_object_i18n')->where('id', $id)->first();

$s = new S('en');
check('installed() sees the decision table', $s->installed());

// One accession
$p = $s->proposals(100);
$ah = $p['fields']['archival_history'];
$aq = $p['fields']['acquisition'];
check('3.2.3 proposed from custodial history', 'Kept by the family on the farm until 2025.' === $ah['proposed']);
check('3.2.4 proposed from method, source and date', 'Gift from Jane Donor, 2026-03-01. Accession 2026.001.' === $aq['proposed']);
check('confidential source left out and counted', 1 === $p['accessions'][0]['withheld'] && false === strpos($aq['proposed'], 'Secret'));
check('both fields pending before any decision', 'pending' === $ah['state'] && 'pending' === $aq['state']);
check('base copy recognised as matching the proposal', true === $ah['matches_current']);
check('nothing written by proposals()', null === $io(100)->acquisition && 0 === DB::table(S::TABLE)->count());

// Decline 3.2.3: the base copy is emptied, decline recorded
check('decline returns declined', 'declined' === $s->decide(100, 'archival_history', 'decline', null, 7, 'archivist'));
check('declined field left empty', null === $io(100)->archival_history || '' === $io(100)->archival_history);
$d = DB::table(S::TABLE)->where('information_object_id', 100)->where('field', 'archival_history')->first();
check('decline kept with reviewer and time', 'declined' === $d->decision && 7 === (int) $d->reviewer_id && 'archivist' === $d->reviewer_name && '' !== (string) $d->decided_at);
check('decline keeps what the field held before', 'Kept by the family on the farm until 2025.' === $d->previous_text);

// Edit 3.2.4
check('edited text recorded as edited', 'edited' === $s->decide(100, 'acquisition', 'accept', "Donated by Jane Donor, 1 March 2026.\r\n", 7, 'archivist'));
check('edited text written to the description', 'Donated by Jane Donor, 1 March 2026.' === $io(100)->acquisition);
check('object.updated_at touched on write', null !== DB::table('object')->where('id', 100)->value('updated_at'));
$p = $s->proposals(100);
check('both fields now decided', 'decided' === $p['fields']['archival_history']['state'] && 'decided' === $p['fields']['acquisition']['state']);

// Accession changes later: flagged, not overwritten
DB::table('accession_i18n')->where('id', 10)->update(['archival_history' => 'Kept by the family until 2024, then by a neighbour.']);
$p = $s->proposals(100);
check('changed accession flags 3.2.3 as outdated', 'outdated' === $p['fields']['archival_history']['state']);
check('unrelated field stays decided', 'decided' === $p['fields']['acquisition']['state']);
check('description text not changed by the accession change', ('' === (string) $io(100)->archival_history) && 'Donated by Jane Donor, 1 March 2026.' === $io(100)->acquisition);

// Several accessions offer all their sources
$p = $s->proposals(101);
check('several accessions: 3.2.3 has a paragraph each',
    "Accession 2026.001: Kept by the family until 2024, then by a neighbour.\n\nAccession 2026.002: Held in the council strongroom." === $p['fields']['archival_history']['proposed']);
check('several accessions: 3.2.4 has a line each',
    "Gift from Jane Donor, 2026-03-01. Accession 2026.001.\nTransfer from City Council, 2026-04-02. Accession 2026.002." === $p['fields']['acquisition']['proposed']);
check('accept unchanged recorded as accepted', 'accepted' === $s->decide(101, 'acquisition', 'accept', $p['fields']['acquisition']['proposed'], 8, 'editor'));
check('accepted text written', $p['fields']['acquisition']['proposed'] === $io(101)->acquisition);
check('accession ids recorded', '10,11' === DB::table(S::TABLE)->where('information_object_id', 101)->value('accession_ids'));

// Decline where the field holds the archivist's own text: left alone
DB::table('information_object_i18n')->where('id', 101)->update(['archival_history' => 'Own wording.']);
$s->decide(101, 'archival_history', 'decline', null, 8, 'editor');
check('decline never wipes text that is not the proposal', 'Own wording.' === $io(101)->archival_history);

// Guards
$threw = false;
try {
    $s->decide(101, 'scope_and_content', 'accept', 'x', 1, 'x');
} catch (\InvalidArgumentException $e) {
    $threw = true;
}
check('unknown field refused', $threw);
$threw = false;
try {
    $s->decide(101, 'acquisition', 'accept', '   ', 1, 'x');
} catch (\InvalidArgumentException $e) {
    $threw = true;
}
check('empty accept refused', $threw);
check('history newest first', 'declined' === $s->history(101)[0]->decision);
check('no accession, nothing to propose', [] === (new S('en'))->sourcesFor(999));

echo "\n".($n - $fails)."/{$n} passed\n";
exit($fails ? 1 : 0);
