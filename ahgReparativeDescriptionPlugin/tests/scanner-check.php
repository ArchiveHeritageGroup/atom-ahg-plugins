<?php

/**
 * Offline check of the term scanner and the starter list. No database.
 *
 *   php ahgReparativeDescriptionPlugin/tests/scanner-check.php
 */
require dirname(__DIR__).'/lib/TermScanner.php';

use AhgReparative\TermScanner;

$failures = 0;
function check(string $label, bool $ok): void
{
    global $failures;
    echo ($ok ? 'PASS ' : 'FAIL ').$label."\n";
    $failures += $ok ? 0 : 1;
}

$terms = [
    ['id' => 1, 'term' => 'Hottentot*'],
    ['id' => 2, 'term' => 'slave'],
    ['id' => 3, 'term' => 'illegal alien*'],
    ['id' => 4, 'term' => 'non-European*'],
];
$s = new TermScanner();
$hits = fn (string $text) => array_map(static fn ($m) => $m['term_id'].':'.$m['matched'], $s->scan($text, $terms));

check('flags a listed term in a description', ['1:Hottentots'] === $hits('Photographs of Hottentots near the mission.'));
check('not flagged inside a quoted former title', [] === $hits('Album titled "The Hottentot Venus" (1810), retained as published.'));
check('not flagged inside curly quotes', [] === $hits('Poster: “Europeans and non-Europeans”.'));
check('not flagged when followed by [sic]', [] === $hits('Entered as Hottentot [sic] in the register.'));
check('not flagged after "formerly known as"', [] === $hits('The farm, formerly known as Hottentot Kloof, was sold.'));
check('flagged again after the sentence ends', ['1:Hottentot'] === $hits('The farm, formerly known as Kloof. A Hottentot settlement.'));
check('whole words only (slavery is not slave; slave-trade is)', ['2:slave'] === $hits('Records on slavery and the slave-trade era.'));
check('slavery alone not matched', [] === $hits('Records on slavery.'));
check('case-insensitive, phrase spacing tolerant', ['3:Illegal  Aliens'] === $hits('Letters about Illegal  Aliens, 1960.'));
check('stem matches word endings', ['4:non-Europeans'] === $hits('Entrance for non-Europeans only.'));
check('HTML is stripped before matching', ['2:slave'] === $hits('<p>The <em>slave</em> register</p>'));
check('context snippet carries the match', str_contains($s->scan('A long preamble. '.str_repeat('word ', 30).'Hottentot settlement and more words after it.', $terms)[0]['context'] ?? '', 'Hottentot'));
check('empty text gives nothing', [] === $s->scan('', $terms));
check('regex metacharacters in a term are literal', null !== TermScanner::toRegex('a+b (c)') && 1 === preg_match(TermScanner::toRegex('a+b (c)'), 'x a+b (c) y'));
check('an empty or bare * term is ignored', null === TermScanner::toRegex(' * '));

// Starter list in install.sql: every seeded term compiles and has a source.
$sql = file_get_contents(dirname(__DIR__).'/database/install.sql');
preg_match_all("/^\\('((?:[^']|'')+)', 'en', '[^']+', '(low|medium|high)',/m", $sql, $m);
check('starter list has entries', count($m[1]) >= 8);
$ok = true;
foreach ($m[1] as $t) {
    $ok = $ok && null !== TermScanner::toRegex(str_replace("''", "'", $t)) && false !== @preg_match(TermScanner::toRegex($t), '');
}
check('every starter term compiles', $ok);
check('every starter row names a source', substr_count($sql, "'starter')") === count($m[1]));
check('no ENUM columns', false === stripos($sql, 'ENUM('));

echo $failures ? "\n{$failures} check(s) FAILED\n" : "\nAll checks passed\n";
exit($failures ? 1 : 0);
