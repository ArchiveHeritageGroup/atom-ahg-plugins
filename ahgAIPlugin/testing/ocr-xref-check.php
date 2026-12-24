<?php

/**
 * Vision OCR (#194) and grounded names / place-name check (#196), without a
 * database or the AI gateway: the model is a stub.
 *   php ahgAIPlugin/testing/ocr-xref-check.php
 * Exits 1 on any failed expectation. Needs the GD extension.
 */
$lib = dirname(__DIR__) . '/lib/Services/';
require_once $lib . 'VisionOcrService.php';
require_once $lib . 'GroundedEntityService.php';
require_once $lib . 'GazetteerService.php';

use AhgAIPlugin\Services\GazetteerService as Gz;
use AhgAIPlugin\Services\GroundedEntityService as Names;
use AhgAIPlugin\Services\VisionOcrService as Vision;

$checks = [];

// ---- #194 vision OCR -------------------------------------------------------
$v = new Vision(null, []);
$checks['remark about the image removed'] = 'The Boers retired.' === $v->clean("[Top of image is cut off]\nThe Boers retired.");
$checks['real bracketed byline kept'] = '[By Telegraph.-From Our Special Correspondent.]' === $v->clean('[By Telegraph.-From Our Special Correspondent.]');
$checks['bare role label removed'] = 'Ladysmith relieved' === $v->clean("assistant\nLadysmith relieved");

$tess = "General Buller crossed the Tugela yesterday\nThe garrison at Ladysmith was relieved";
$checks['good reading passes'] = [] === $v->problems("General Buller crossed the Tugela yesterday\nThe garrison at Ladysmith was relieved", $tess);
$checks['short reading flagged'] = in_array('much_shorter', $v->problems('General Buller', $tess), true);
$checks['dropped line flagged'] = in_array('dropped_line', $v->problems('General Buller crossed the Tugela yesterday', $tess), true);
$rep = str_repeat("The garrison at Ladysmith was relieved\n", 3);
$checks['repetition flagged'] = in_array('repeats_itself', $v->problems($rep, ''), true);

$tsv = "level\tpage_num\tblock_num\tpar_num\tline_num\tword_num\tleft\ttop\twidth\theight\tconf\ttext\n"
    . "5\t1\t1\t1\t1\t1\t10\t100\t50\t20\t95\tHello\n5\t1\t1\t1\t1\t2\t70\t100\t50\t20\t95\tworld\n"
    . "5\t1\t1\t1\t2\t1\t10\t1500\t50\t20\t95\tLower\n";
$p = Vision::parseTsv($tsv);
$checks['tsv words parsed'] = 3 === count($p['words']) && "Hello world\nLower" === $p['text'];
$checks['tesseract words per strip'] = 'Hello world' === Vision::tesseractText($p['words'], 0, 1200) && 'Lower' === Vision::tesseractText($p['words'], 1200, 2600);

// A 2,600 px page: solid grey "text" except a white gap at 1,171-1,249 px,
// the only place a cut can fall without splitting a line.
$img = imagecreatetruecolor(600, 2600);
imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
$ink = imagecolorallocate($img, 90, 90, 90);
imagefilledrectangle($img, 0, 0, 599, 1170, $ink);
imagefilledrectangle($img, 0, 1250, 599, 2599, $ink);
$file = tempnam(sys_get_temp_dir(), 'ocrchk') . '.png';
imagepng($img, $file);

$calls = [];
$reader = function (string $model, string $png) use (&$calls) {
    $calls[] = $model;
    // Strip 1 ("Hello world"): the small model drops a word, the big one reads it.
    if (1 === count($calls)) {
        return 'Hello';
    }
    if (2 === count($calls)) {
        return 'Hello world [image is blurry]';
    }

    // Strip 2 ("Lower"): both models miss it entirely.
    return '';
};
$words = [
    ['text' => 'Hello', 'x' => 10, 'y' => 100, 'width' => 50, 'height' => 20], ['text' => 'world', 'x' => 70, 'y' => 100, 'width' => 50, 'height' => 20],
    ['text' => 'mighty', 'x' => 130, 'y' => 100, 'width' => 50, 'height' => 20],
    ['text' => 'Lower', 'x' => 10, 'y' => 1500, 'width' => 50, 'height' => 20], ['text' => 'line', 'x' => 70, 'y' => 1500, 'width' => 50, 'height' => 20],
    ['text' => 'here', 'x' => 130, 'y' => 1500, 'width' => 50, 'height' => 20],
];
$vr = new Vision($reader, ['vision_model' => 'small', 'vision_fallback_model' => 'big']);
$r = $vr->read($file, $words);
@unlink($file);
$checks['page cut into 2 strips'] = 2 === count($r['strips']);
$checks['cut falls in the gap between lines'] = isset($r['strips'][0]) && $r['strips'][0]['y1'] >= 1170 && $r['strips'][0]['y1'] <= 1250;
$checks['failed strip re-read by the larger model'] = ['small', 'big', 'small', 'big'] === $calls;
$checks['second read kept, remark stripped'] = 'big' === ($r['strips'][0]['model'] ?? '') && !$r['strips'][0]['flagged'] && 'Hello world' === $r['strips'][0]['text'];
$checks['strip both models miss is flagged'] = !empty($r['strips'][1]['flagged']) && in_array('dropped_line', $r['strips'][1]['reasons'], true);
$checks['page text'] = $r['success'] && 'Hello world' === $r['text'];

$silent = new Vision(fn () => null, []);
$f2 = tempnam(sys_get_temp_dir(), 'ocrchk') . '.png';
imagepng($img, $f2);
$checks['unanswered gateway is a failure'] = !$silent->read($f2, $words)['success'];
@unlink($f2);

// ---- #196 grounded names ---------------------------------------------------
$text = 'Gen. Buller and Lord Roberts reached Colenso. Reuter reports from Ladysmith.';
$kept = Names::grounded(['people' => ['Gen. Buller', 'Lord Roberts', 'Sir Redvers Buller'], 'places' => ['Colenso', 'Ladysmith, Natal'], 'organisations' => ['Reuter', 7 => ['x']]], $text);
$values = array_column($kept, 'value');
$checks['printed names kept'] = ['Gen. Buller', 'Lord Roberts', 'Colenso', 'Reuter'] === $values;
$checks['model canonical guess dropped'] = !in_array('Sir Redvers Buller', $values, true) && !in_array('Ladysmith, Natal', $values, true);
$checks['answer found inside prose'] = ['people' => ['A']] === Names::parseAnswer("Here you are:\n```json\n{\"people\":[\"A\"]}\n```");

$groups = Names::group([
    [1, 'person', 'Gen. Buller'], [2, 'person', 'General Buller'], [3, 'person', 'Buller'],
    [4, 'person', 'A. Joubert'], [5, 'person', 'Joubert'],
    [6, 'place', 'Ladysmith'], [7, 'place', 'Ladysmlth'], [8, 'place', 'LADYSMITH'],
]);
$by = [];
foreach ($groups as $g) {
    $by[$g['name']] = $g;
}
$checks['titles dropped for grouping'] = isset($by['General Buller']) && 3 === count($by['General Buller']['items']);
$checks['A. Joubert is not Joubert'] = isset($by['A. Joubert'], $by['Joubert']);
$checks['one-letter OCR slip merged'] = isset($by['Ladysmith']) && 3 === count($by['Ladysmith']['items']) && in_array('Ladysmlth', $by['Ladysmith']['variants'], true);
$checks['display name not in capitals'] = !isset($by['LADYSMITH']);

// ---- #196 gazetteer --------------------------------------------------------
$checks['spelling key'] = 'swartkop' === Gz::key("Zwart-Kop's") && 'colenso' === Gz::key('Colenso');
$line = "1024312\tLadysmith\tLadysmith\tLadysmit,Ladysmith Natal\t-28.55\t29.78\tP\tPPL\tZA\n";
$rowsFor = Gz::rowsFor($line, 'geonames');
$checks['geonames line: one row per spelling'] = 3 === count($rowsFor) && 'ladysmith' === $rowsFor[0]['name_key'] && 'ZA' === $rowsFor[0]['country_code'];
$checks['not a place line skipped'] = [] === Gz::rowsFor("# comment\n", 'geonames');

$gz = new Gz(['colenso' => ['Colenso', 'catalogue place', '', 'place access point'], 'frere' => ['Frere', 'catalogue place', '', 'place access point'],
    'ladysmith' => ['Ladysmith', 'catalogue place', '', 'place access point']], false);
$rows = $gz->check([
    ['name' => 'Colenso', 'variants' => ['Colenso'], 'items' => [1, 2]],
    ['name' => 'Frere Camp', 'variants' => ['Frere Camp'], 'items' => [3]],
    ['name' => 'Ladysmlth', 'variants' => ['Ladysmlth'], 'items' => [4]],
    ['name' => 'Xanadu', 'variants' => ['Xanadu'], 'items' => [5]],
]);
$st = array_column($rows, 'status', 'name');
$checks['found by spelling'] = 'found' === $st['Colenso'];
$checks['found by name part'] = 'found' === $st['Frere Camp'];
$checks['possible misspelling'] = 'possible misspelling' === $st['Ladysmlth'] && 'Ladysmith' === array_column($rows, 'match', 'name')['Ladysmlth'];
$checks['not in gazetteer'] = 'not in gazetteer' === $st['Xanadu'];
$checks['misspellings listed first'] = 'Ladysmlth' === $rows[0]['name'];

$failed = 0;
foreach ($checks as $name => $ok) {
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n";
    $failed += $ok ? 0 : 1;
}
echo count($checks) - $failed . '/' . count($checks) . " passed\n";
exit($failed ? 1 : 0);
