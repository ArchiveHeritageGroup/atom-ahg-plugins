<?php

/**
 * Offers and appraisal-out decisions (#262), on in-memory SQLite. Touches no
 * real database and does not boot Symfony.
 *   php ahgAccessionManagePlugin/testing/offer-check.php
 * Exits 1 on any failed expectation.
 */
$framework = getenv('ATOM_FRAMEWORK') ?: '/usr/share/nginx/archive/atom-framework';
require $framework.'/vendor/autoload.php';
require_once dirname(__DIR__).'/lib/Services/AccessionOfferService.php';

use AhgAccessionManage\Services\AccessionOfferService as S;
use Illuminate\Database\Capsule\Manager as DB;

$db = new DB();
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
$db->setAsGlobal();
DB::unprepared(<<<'SQL'
CREATE TABLE actor_i18n (id INTEGER, culture TEXT, authorized_form_of_name TEXT);
CREATE TABLE donor (id INTEGER PRIMARY KEY);
CREATE TABLE accession (id INTEGER PRIMARY KEY, identifier TEXT);
CREATE TABLE slug (object_id INTEGER, slug TEXT);
CREATE TABLE accession_appraisal_template (id INTEGER PRIMARY KEY, name TEXT);
CREATE TABLE retention_schedule (id INTEGER PRIMARY KEY, code TEXT, title TEXT, active_period_years INT,
  dormant_period_years INT, disposal_action TEXT, is_active INT);
CREATE TABLE accession_offer (id INTEGER PRIMARY KEY AUTOINCREMENT, record_type TEXT NOT NULL DEFAULT 'offer',
  accession_id INT, offeror_actor_id INT, offeror_name TEXT, offer_date TEXT, description TEXT NOT NULL,
  extent TEXT, material_dates TEXT, outcome TEXT NOT NULL DEFAULT 'pending', reason_code TEXT, reason_note TEXT,
  referred_to TEXT, decision_maker TEXT, decided_by INT, decided_at TEXT, appraisal_template_id INT,
  appraisal_criteria TEXT, retention_schedule_id INT, disposal_due TEXT, created_by INT, created_at TEXT, updated_at TEXT);
INSERT INTO actor_i18n VALUES (501, 'en', 'Jane Mokoena');
INSERT INTO donor VALUES (501);
INSERT INTO accession VALUES (900, 'ACC-2026-1');
INSERT INTO slug VALUES (900, 'acc-2026-1');
INSERT INTO accession_appraisal_template VALUES (1, 'Archival Appraisal');
INSERT INTO retention_schedule VALUES (7, 'ACQ-01', 'Acquisition decisions', 5, 2, 'destroy', 1);
SQL);

$fail = 0;
$check = static function (string $what, bool $ok) use (&$fail) {
    echo ($ok ? 'PASS ' : 'FAIL ').$what."\n";
    $fail += $ok ? 0 : 1;
};
$refused = static function (S $s, array $d) {
    try {
        $s->save($d, null, 1);

        return [];
    } catch (InvalidArgumentException $e) {
        return json_decode($e->getMessage(), true);
    }
};

$s = new S();
$check('installed', $s->installed());

$base = ['record_type' => 'offer', 'offeror_name' => 'Jane Mokoena', 'offer_date' => '2026-03-01',
    'description' => 'Farm diaries 1920-1950', 'extent' => '3 boxes', ];

// Declining without a reason is refused.
$e = $refused($s, $base + ['outcome' => 'declined', 'decision_maker' => 'Acquisitions committee', 'decided_at' => '2026-04-01']);
$check('decline without reason refused', isset($e['reason_code']));
$e = $refused($s, $base + ['outcome' => 'declined', 'reason_code' => 'other', 'decision_maker' => 'X', 'decided_at' => '2026-04-01']);
$check('reason "other" needs a note', isset($e['reason_note']));
$e = $refused($s, $base + ['outcome' => 'declined', 'reason_code' => 'duplicate', 'decision_maker' => '', 'decided_at' => '2026-04-01']);
$check('decline without decision-maker refused', isset($e['decision_maker']));
$e = $refused($s, $base + ['outcome' => 'referred', 'reason_code' => 'better_home', 'decision_maker' => 'X', 'decided_at' => '2026-04-01']);
$check('referral needs a repository', isset($e['referred_to']));
$e = $refused($s, ['record_type' => 'appraisal_out', 'description' => 'x', 'outcome' => 'declined', 'reason_code' => 'duplicate', 'decision_maker' => 'X']);
$check('appraisal-out needs an accession', isset($e['accession_id']));
$e = $refused($s, ['record_type' => 'appraisal_out', 'accession_id' => 900, 'description' => 'x', 'outcome' => 'accepted', 'decision_maker' => 'X']);
$check('appraisal-out cannot be "accepted"', isset($e['outcome']));
$check('nothing saved by refusals', 0 === DB::table('accession_offer')->count());

// A valid decline: donor linked, schedule applied.
$id = $s->save($base + ['outcome' => 'declined', 'reason_code' => 'duplicate', 'reason_note' => 'Copies held',
    'decision_maker' => 'Acquisitions committee', 'decided_at' => '2026-04-01', 'retention_schedule_id' => '7',
    'appraisal_template_id' => '1', 'appraisal_criteria' => 'Evidential value low', ], null, 3);
$o = $s->get($id);
$check('declined saved', 'declined' === $o->outcome && 'duplicate' === $o->reason_code);
$check('donor resolved', 501 === (int) $o->offeror_actor_id);
$check('decided_by recorded', 3 === (int) $o->decided_by);
$check('disposal due = decision + 7 years', '2033-04-01' === $o->disposal_due);
$check('schedule and template shown', 'ACQ-01' === $o->retention_schedule->code && 'Archival Appraisal' === $o->appraisal_template);

$free = $s->save(['record_type' => 'offer', 'offeror_name' => 'Unknown caller', 'offer_date' => '2025-06-10',
    'description' => 'Photographs', 'outcome' => 'pending', ], null, 3);
$check('free-text offeror unlinked', null === $s->get($free)->offeror_actor_id);
$check('pending has no decision', null === $s->get($free)->decided_at);

// Search by donor and date.
$r = $s->search(['donor' => 'mokoena']);
$check('search by donor', 1 === $r['total'] && (int) $r['rows'][0]->id === $id);
$r = $s->search(['date_from' => '2026-03-15', 'date_to' => '2026-04-30']);
$check('search by decision date', 1 === $r['total']);
$r = $s->search(['date_from' => '2026-02-01', 'date_to' => '2026-03-02']);
$check('search by offer date', 1 === $r['total']);
$r = $s->search(['date_from' => '2027-01-01']);
$check('search outside range', 0 === $r['total']);
$r = $s->search(['donor' => 'mokoena', 'outcome' => 'declined', 'date_from' => '2026-01-01', 'date_to' => '2026-12-31']);
$check('donor + date + outcome', 1 === $r['total']);

// Appraisal-out inside an accession uses the same fields.
$out = $s->save(['record_type' => 'appraisal_out', 'accession_id' => 900, 'description' => 'Duplicate prints',
    'outcome' => 'declined', 'reason_code' => 'duplicate', 'decision_maker' => 'Archivist', 'decided_at' => '2026-05-01', ], null, 3);
$check('appraisal-out saved', 'appraisal_out' === $s->get($out)->record_type && 900 === (int) $s->get($out)->accession_id);
$check('due by 2033-04-01 finds it', $s->search(['due_by' => '2033-04-01'])['total'] >= 1);
$check('due by 2033-03-31 does not', 0 === $s->search(['due_by' => '2033-03-31'])['total']);
$check('appraisal-out listed by accession', 1 === $s->search(['accession_id' => 900])['total']);

// Outcome report.
$rep = $s->outcomeReport('2026-01-01', '2026-12-31');
$map = [];
foreach ($rep as $row) {
    $map[$row->record_type.'/'.$row->outcome.'/'.$row->reason_code] = (int) $row->total;
}
$check('report counts declined offer by reason', 1 === ($map['offer/declined/duplicate'] ?? 0));
$check('report counts appraisal-out', 1 === ($map['appraisal_out/declined/duplicate'] ?? 0));
$check('report period excludes 2025 pending offer', !isset($map['offer/pending/']));
$check('report type filter', 1 === count($s->outcomeReport('2026-01-01', '2026-12-31', 'appraisal_out')));

// Editing the decision to accepted clears reason requirements but keeps the note.
$s->save($base + ['outcome' => 'accepted', 'decision_maker' => 'Committee', 'decided_at' => '2026-04-02'], $id, 4);
$o = $s->get($id);
$check('re-decided as accepted', 'accepted' === $o->outcome && null === $o->reason_code && 4 === (int) $o->decided_by);

// RiC-O: activity with the decision even when nothing is acquired.
$rico = $s->toRico($s->get($out), 'https://example.org/index.php');
$a = $rico['@graph'][0];
$check('rico Activity', 'rico:Activity' === $a['@type']);
$check('rico performer + date', 'Archivist' === $a['rico:isOrWasPerformedBy']['rico:name'] && '2026-05-01' === $a['rico:isAssociatedWithDate']['rico:normalizedDateValue']);
$check('rico reason in note', false !== strpos($a['rico:descriptiveNote'], 'Duplicates existing holdings'));
$check('rico appraisal-out part of accession', str_ends_with($a['rico:affectsOrAffected']['rico:isOrWasIncludedIn']['@id'], '/accession/acc-2026-1'));
$declined = $s->save($base + ['outcome' => 'withdrawn', 'decision_maker' => 'Donor', 'decided_at' => '2026-06-01'], null, 3);
$a = $s->toRico($s->get($declined), 'https://example.org/index.php')['@graph'][0];
$check('rico without accession has no result', !isset($a['rico:resultsOrResultedIn']));

// Accepting into an accession is refused unless accepted.
try {
    $s->createAccession($free, 1);
    $check('pending offer cannot become accession', false);
} catch (InvalidArgumentException $e) {
    $check('pending offer cannot become accession', true);
}

$check('donor names', ['Jane Mokoena'] === $s->donorNames());

exit($fail ? 1 : 0);
