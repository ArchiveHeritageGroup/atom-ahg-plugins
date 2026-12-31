<?php
/**
 * Grid edit (#289) and rollback (#293) check: the pure planning only - grid
 * cells to changes, the raw values logged for rollback, and the rollback plan
 * with its conflict rules. No database, nothing written.
 *
 * Run: php ahgInformationObjectManagePlugin/testing/batch-grid-rollback-check.php
 */
require dirname(__DIR__).'/lib/Services/BatchEditService.php';

use AhgInformationObjectManage\Services\BatchEditService as B;

$fail = 0;
$n = 0;
function check(string $label, $got, $want): void
{
    global $fail, $n;
    ++$n;
    if ($got !== $want) {
        ++$fail;
        echo "FAIL {$label}\n  got:  ".var_export($got, true)."\n  want: ".var_export($want, true)."\n";
    }
}

$labels = ['level' => [1 => 'Fonds', 2 => 'File'], 'repository' => [], 'status' => [159 => 'Draft', 160 => 'Published'],
    'language' => ['en' => 'English'], 'eventType' => [111 => 'Creation']];
$snap = [
    'id' => 9, 'slug' => 'm', 'title' => 'Minutes', 'identifier' => 'A1', 'levelId' => 2, 'repositoryId' => null, 'pubStatusId' => 159,
    'accessConditions' => null, 'reproductionConditions' => null, 'languages' => ['en'],
    'terms' => ['subject' => [10 => 'Mining', 12 => 'Coal'], 'place' => [], 'genre' => []],
    'creators' => [],
    'events' => [['id' => 70, 'typeId' => 111, 'actorId' => null, 'date' => '1950', 'start' => '1950-01-01', 'end' => '1950-12-31']],
];
$fields = function (array $changes) { return array_column($changes, 'field'); };

// Grid row and plan
check('grid row', B::gridRow($snap), ['title' => 'Minutes', 'identifier' => 'A1', 'levelId' => '2', 'date' => '1950',
    'dateStart' => '1950-01-01', 'dateEnd' => '1950-12-31', 'subject' => 'Mining; Coal', 'place' => '', 'genre' => '']);
check('unchanged cells -> no change', B::gridPlan($snap, ['title' => 'Minutes', 'levelId' => 2,
    'date' => ['date' => '1950', 'start' => '1950-01-01', 'end' => '1950-12-31'], 'subject' => [10 => 'Mining', 12 => 'Coal']], $labels), []);
$plan = B::gridPlan($snap, ['title' => 'Minutes of meeting', 'identifier' => '', 'levelId' => 1,
    'date' => ['date' => '1951', 'start' => '1951-01-01', 'end' => '1951-12-31'], 'subject' => [10 => 'Mining', 11 => 'Labour']], $labels);
check('grid changed fields', $fields($plan), ['title', 'identifier', 'levelId', 'date', 'subject']);
$by = array_column($plan, null, 'field');
check('grid date keeps event id', $by['date']['value'], ['id' => 70, 'date' => '1951', 'start' => '1951-01-01', 'end' => '1951-12-31']);
check('grid subject add/remove', [$by['subject']['value'], $by['subject']['remove']], [[11], [12]]);
check('grid level names', [$by['levelId']['before'], $by['levelId']['after']], ['File', 'Fonds']);
$noDate = $snap;
$noDate['events'] = [];
check('empty date on record without one -> nothing', B::gridPlan($noDate, ['date' => ['date' => '', 'start' => '', 'end' => '']], $labels), []);
$new = B::gridPlan($noDate, ['date' => ['date' => 'c. 1900', 'start' => '1900-01-01', 'end' => '']], $labels);
check('new date has no event id', $new[0]['value']['id'], null);

// Raw values logged
check('raw title', B::rawField($snap, 'title'), 'Minutes');
check('raw terms sorted ids', B::rawField($snap, 'subject'), [10, 12]);
check('raw date', B::rawField($snap, 'date'), ['id' => 70, 'date' => '1950', 'start' => '1950-01-01', 'end' => '1950-12-31']);
check('raw before of added event', B::rawField($snap, 'event'), null);
check('raw after terms', B::rawAfter($snap, $by['subject'], []), [10, 11]);
check('raw after empty identifier', B::rawAfter($snap, $by['identifier'], []), null);
check('raw after new date takes created id', B::rawAfter($noDate, $new[0], [88]), ['id' => 88, 'date' => 'c. 1900', 'start' => '1900-01-01', 'end' => '']);
check('raw after batch creators', B::rawAfter($snap, ['field' => 'creators', 'value' => [5]], [91]), [91]);

// Rollback: the record still holds what the batch wrote
$before = ['title' => 'Minutes', 'levelId' => 2, 'subject' => [10, 12], 'date' => ['id' => 70, 'date' => '1950', 'start' => '1950-01-01', 'end' => '1950-12-31'], 'event' => null];
$after = ['title' => 'Minutes of meeting', 'levelId' => 1, 'subject' => [10, 11], 'date' => ['id' => 70, 'date' => '1951', 'start' => '1951-01-01', 'end' => '1951-12-31'], 'event' => [71]];
$now = $snap;
$now['title'] = 'Minutes of meeting';
$now['levelId'] = 1;
$now['terms']['subject'] = [10 => 'Mining', 11 => 'Labour'];
$now['events'] = [['id' => 70, 'typeId' => 111, 'actorId' => null, 'date' => '1951', 'start' => '1951-01-01', 'end' => '1951-12-31'],
    ['id' => 71, 'typeId' => 111, 'actorId' => null, 'date' => '', 'start' => '1960-01-01', 'end' => '']];
[$changes, $conflicts] = B::rollbackPlan($now, $before, $after, '2026-12-31 10:00:00', '2026-12-31 10:00:00', $labels);
check('rollback no conflicts', $conflicts, []);
check('rollback fields', $fields($changes), ['title', 'levelId', 'subject', 'date', 'removeEvents']);
$rb = array_column($changes, null, 'field');
check('rollback title value', $rb['title']['value'], 'Minutes');
check('rollback level value', [$rb['levelId']['value'], $rb['levelId']['after']], [2, 'File']);
check('rollback subject re-add and remove', [$rb['subject']['value'], $rb['subject']['remove']], [[12], [11]]);
check('rollback date restored', $rb['date']['value'], $before['date']);
check('rollback removes added event', $rb['removeEvents']['value'], [71]);

// Rollback conflicts refuse the record
$edited = $now;
$edited['title'] = 'Someone changed it';
[$c2, $x2] = B::rollbackPlan($edited, $before, $after, '2026-12-31 10:00:00', '2026-12-31 10:00:00', $labels);
check('field changed -> conflict, no changes', [$c2, $x2], [[], ['Title has changed since the batch.']]);
[$c3, $x3] = B::rollbackPlan($now, $before, $after, '2026-12-31 10:00:00', '2026-12-31 11:05:00', $labels);
check('saved again -> conflict', [$c3, count($x3)], [[], 1]);
$gone = $now;
array_pop($gone['events']);
[, $x4] = B::rollbackPlan($gone, $before, $after, null, null, $labels);
check('added event removed -> conflict', $x4, ['An added date has been removed since the batch.']);
$newDate = ['date' => null];
[$c5] = B::rollbackPlan($now, $newDate, ['date' => ['id' => 70, 'date' => '1951', 'start' => '1951-01-01', 'end' => '1951-12-31']], null, null, $labels);
check('date created by grid is removed', [$c5[0]['field'], $c5[0]['value']], ['removeEvents', [70]]);
[$c6, $x6] = B::rollbackPlan(['identifier' => ''] + $now, ['identifier' => 'A1'], ['identifier' => null], null, null, $labels);
check('empty and null identifier are the same', [$x6, $c6[0]['value']], [[], 'A1']);

echo ($fail ? "{$fail} of {$n} checks FAILED" : "All {$n} checks passed")."\n";
exit($fail ? 1 : 0);
