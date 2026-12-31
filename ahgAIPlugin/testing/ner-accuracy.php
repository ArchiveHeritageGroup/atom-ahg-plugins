<?php
/**
 * NER accuracy measurement for one language (catalogue#295). Run it on a
 * sample of your own records before switching a language on at
 * /ai/ner/languages, and write the result into that page's note.
 *
 * Gold sample: one JSON object per line (JSON Lines), checked by a person:
 *   {"id": "rec-1", "language": "zu", "text": "Isithombe senkosi uCetshwayo eYulundi ngo-1879.",
 *    "entities": [{"type": "PERSON", "value": "Cetshwayo"}, {"type": "GPE", "value": "Ulundi"}, {"type": "DATE", "value": "1879"}]}
 *
 * Score answers already saved (no gateway, no database):
 *   php testing/ner-accuracy.php gold.jsonl --answers=answers.jsonl
 * Ask the gateway (one call per line, during GPU hours only), save and score:
 *   php testing/ner-accuracy.php gold.jsonl --gateway --route=/ner/extract-zu --model=zu-ner-v1 --save=answers.jsonl [--limit=200]
 *
 * Answers file: one line per gold line, {"id": ..., "entities": [{"type": ..., "value": ...}]}.
 * A match is the same type and the same value (trimmed, case ignored).
 * --types=PERSON,ORG,GPE,DATE limits the types scored.
 */
require_once __DIR__.'/../lib/Services/NerLanguageRouter.php';

$gold = $argv[1] ?? '';
$opt = [];
foreach (array_slice($argv, 2) as $a) {
    if (preg_match('/^--([a-z]+)(?:=(.*))?$/', $a, $m)) {
        $opt[$m[1]] = $m[2] ?? true;
    }
}
if (!is_file($gold)) {
    fwrite(STDERR, "usage: php ner-accuracy.php gold.jsonl (--answers=file | --gateway --route=/ner/... [--model=...] [--save=file]) [--limit=N] [--types=A,B]\n");
    exit(2);
}

$rows = [];
foreach (file($gold, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $n => $line) {
    $r = json_decode($line, true);
    if (!is_array($r) || !isset($r['text'], $r['entities'])) {
        fwrite(STDERR, 'gold line '.($n + 1)." is not {\"text\":...,\"entities\":[...]} - skipped\n");
        continue;
    }
    $r['id'] = (string) ($r['id'] ?? ($n + 1));
    $rows[] = $r;
}
$rows = array_slice($rows, 0, (int) ($opt['limit'] ?? 200));
$types = isset($opt['types']) ? array_map('strtoupper', explode(',', $opt['types'])) : null;

$answers = [];
if (isset($opt['answers'])) {
    foreach (file($opt['answers'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $a = json_decode($line, true);
        if (is_array($a) && isset($a['id'])) {
            $answers[(string) $a['id']] = $a['entities'] ?? [];
        }
    }
} elseif (isset($opt['gateway'])) {
    $route = (string) ($opt['route'] ?? ahgNerLanguageRouter::DEFAULT_ROUTE);
    if (!ahgNerLanguageRouter::validRoute($route)) {
        fwrite(STDERR, "--route must be a gateway path such as /ner/extract\n");
        exit(2);
    }
    $h = (int) date('G');
    if ($h < 6 || $h >= 18) {
        fwrite(STDERR, "GPU hours are 06:00-18:00; not calling the gateway now.\n");
        exit(2);
    }
    define('ATOM_ROOT', realpath(__DIR__.'/../../..'));
    require_once ATOM_ROOT.'/atom-framework/bootstrap.php';
    $client = \AtomFramework\Services\AI\AiGatewayClient::fromSettings();
    $save = isset($opt['save']) ? fopen($opt['save'], 'w') : null;
    foreach ($rows as $r) {
        $body = ['text' => $r['text'], 'language' => $r['language'] ?? null];
        if (!empty($opt['model'])) {
            $body['model'] = $opt['model'];
        }
        $res = $client->service($route, array_filter($body, static fn ($v) => null !== $v), 120);
        $found = [];
        foreach ((array) ($res['data']['entities_v2'] ?? []) as $e) {
            $found[] = ['type' => $e['type'] ?? '', 'value' => $e['value'] ?? ''];
        }
        if ([] === $found) {
            foreach ((array) ($res['data']['entities'] ?? []) as $type => $values) {
                foreach ((array) $values as $v) {
                    $found[] = ['type' => $type, 'value' => $v];
                }
            }
        }
        if (200 !== (int) $res['status']) {
            fwrite(STDERR, "{$r['id']}: gateway {$res['status']} {$res['error']}\n");
        }
        $answers[$r['id']] = $found;
        $save && fwrite($save, json_encode(['id' => $r['id'], 'entities' => $found], JSON_UNESCAPED_UNICODE)."\n");
    }
    $save && fclose($save);
} else {
    fwrite(STDERR, "give --answers=file or --gateway\n");
    exit(2);
}

$key = static fn ($e) => strtoupper(trim((string) ($e['type'] ?? ''))).'|'.mb_strtolower(trim((string) ($e['value'] ?? '')));
$keep = static fn ($e) => null === $types || in_array(strtoupper((string) ($e['type'] ?? '')), $types, true);
$tally = [];
$detected = 0;
foreach ($rows as $r) {
    if (isset($r['language']) && ahgNerLanguageRouter::detect($r['text']) === $r['language']) {
        ++$detected;
    }
    $want = array_unique(array_map($key, array_filter($r['entities'], $keep)));
    $got = array_unique(array_map($key, array_filter($answers[$r['id']] ?? [], $keep)));
    foreach (['ALL', ...array_map(static fn ($k) => strstr($k, '|', true), array_merge($want, $got))] as $t) {
        $tally[$t] ??= ['tp' => 0, 'fp' => 0, 'fn' => 0];
    }
    foreach ($got as $k) {
        $hit = in_array($k, $want, true) ? 'tp' : 'fp';
        ++$tally['ALL'][$hit];
        ++$tally[strstr($k, '|', true)][$hit];
    }
    foreach (array_diff($want, $got) as $k) {
        ++$tally['ALL']['fn'];
        ++$tally[strstr($k, '|', true)]['fn'];
    }
}

printf("%d lines, language detected correctly on %d (%.0f%%)\n", count($rows), $detected, count($rows) ? 100 * $detected / count($rows) : 0);
printf("%-10s %6s %6s %6s %9s %7s %6s\n", 'type', 'tp', 'fp', 'fn', 'precision', 'recall', 'F1');
uksort($tally, static fn ($a, $b) => ('ALL' === $a) <=> ('ALL' === $b) ?: strcmp($a, $b));
foreach ($tally as $t => $c) {
    $p = $c['tp'] + $c['fp'] ? $c['tp'] / ($c['tp'] + $c['fp']) : 0;
    $rc = $c['tp'] + $c['fn'] ? $c['tp'] / ($c['tp'] + $c['fn']) : 0;
    $f = $p + $rc ? 2 * $p * $rc / ($p + $rc) : 0;
    printf("%-10s %6d %6d %6d %9.2f %7.2f %6.2f\n", $t, $c['tp'], $c['fp'], $c['fn'], $p, $rc, $f);
}
