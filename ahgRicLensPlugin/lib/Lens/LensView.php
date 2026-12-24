<?php

namespace AhgRicLens\Lens;

/**
 * One kept result, ready to show to its reader: its entities and statements,
 * read again from the catalogue by the identities its manifest names, for a
 * graph and for a table. It selects nothing.
 *
 * Each time it is shown, everything it names is checked again against this
 * reader's rights, and every statement against the catalogue as it is now. If
 * anything may no longer be read, or a statement has gone or changed, none of
 * it is shown and the reader is asked to run the lens again. That is blunt on
 * purpose: showing what is left would say, by the gap, what was withdrawn.
 */
final class LensView
{
    /** The most entities the picture draws; the table has them all. */
    public const DRAWN = 150;

    /** @var array<string, array{key: string, iri: string, label: string, class: string, depth: int, selected: bool, page: ?array}> by key */
    public array $nodes = [];

    /** @var list<array{id: string, subject: string, object: string, predicate: string, phrase: string, kind: string, status: string, certainty: ?string}> */
    public array $edges = [];

    /** @var array<string, mixed> */
    public array $manifest;

    public string $checksum;

    public function __construct(object $execution, LensDefinition $definition, LensCatalogue $catalogue, LensAccess $access, string $culture = 'en')
    {
        if (empty($execution->manifest)) {
            throw new LensError(LensError::NOT_AVAILABLE, 'This run kept no result.');
        }
        $this->manifest = json_decode($execution->manifest, true);
        $this->checksum = (string) $execution->checksum;
        $keys = json_decode((string) $execution->entity_keys, true) ?: [];
        if (!is_array($this->manifest) || LensManifest::checksum($this->manifest) !== $this->checksum) {
            throw new LensError(LensError::POLICY_CHANGED, 'This result does not match its checksum, so it is not shown. Run the lens again.');
        }

        $changed = false;
        $iris = array_merge($this->manifest['selected'], $this->manifest['contextOnly']);
        $byIri = [];
        foreach ($iris as $iri) {
            if (!isset($keys[$iri])) {
                $changed = true;
                break;
            }
            $byIri[$iri] = $keys[$iri];
        }
        if (!$changed && count($access->readable(array_values($byIri))) !== count($byIri)) {
            $changed = true;
        }
        if (!$changed) {
            $now = $catalogue->describe(array_column($this->manifest['assertions'], 'id'));
            foreach ($this->manifest['assertions'] as $a) {
                $s = $now[$a['id']] ?? null;
                if (null === $s || $s['predicate'] !== $a['predicate'] || $s['subject'] !== ($byIri[$a['subject']] ?? null) || $s['object'] !== ($byIri[$a['object']] ?? null)) {
                    $changed = true;
                    break;
                }
                $this->edges[] = ['id' => $a['id'], 'subject' => $s['subject'], 'object' => $s['object'], 'predicate' => $a['predicate'],
                    'phrase' => LensVocabulary::phrase($a['predicate']), 'kind' => $a['kind'], 'status' => $a['status'], 'certainty' => $s['certainty']];
            }
        }
        if ($changed) {
            $this->edges = [];

            throw new LensError(LensError::POLICY_CHANGED, 'The catalogue has changed since this lens was run, so its result is no longer shown. Run the lens again.');
        }

        // Only now, with every entity allowed, are names read.
        $all = array_values($byIri);
        $labels = $catalogue->labels($all, $culture);
        $classes = $catalogue->classes($all);
        $pages = $catalogue->pages($all);
        $selected = array_flip($this->manifest['selected']);
        $depths = $this->depths(array_values(array_intersect($catalogue->resolve($definition->data['seeds']), $all)), $all);
        foreach ($byIri as $iri => $key) {
            $this->nodes[$key] = ['key' => $key, 'iri' => $iri, 'label' => $labels[$key], 'class' => $classes[$key] ?? 'Thing', 'depth' => $depths[$key],
                'selected' => isset($selected[$iri]), 'page' => $pages[$key] ?? null];
        }
        uasort($this->nodes, static fn ($a, $b) => [$a['depth'], $a['iri']] <=> [$b['depth'], $b['iri']]);
    }

    public function partial(): bool
    {
        return 'partial' === $this->manifest['completeness'];
    }

    /**
     * Steps from the nearest starting point, over the result's own statements.
     *
     * @param list<string> $seeds keys
     * @param list<string> $all   keys
     *
     * @return array<string, int>
     */
    private function depths(array $seeds, array $all): array
    {
        $next = [];
        foreach ($this->edges as $e) {
            $next[$e['subject']][] = $e['object'];
            $next[$e['object']][] = $e['subject'];
        }
        $depth = array_fill_keys(array_intersect($seeds, $all), 0);
        for ($queue = array_keys($depth); [] !== $queue;) {
            $at = array_shift($queue);
            foreach ($next[$at] ?? [] as $to) {
                if (!isset($depth[$to])) {
                    $depth[$to] = $depth[$at] + 1;
                    $queue[] = $to;
                }
            }
        }
        $far = ([] === $depth ? 0 : max($depth)) + 1;
        foreach ($all as $key) {
            $depth[$key] ??= $far;
        }

        return $depth;
    }

    /**
     * The picture as SVG: starting points in the middle, each further step on
     * a ring further out. Every entity is a link to its own page, so the
     * picture can be walked with the keyboard; the table carries everything.
     */
    public function svg(callable $href): string
    {
        $drawn = array_slice($this->nodes, 0, self::DRAWN, true);
        $rings = [];
        foreach ($drawn as $key => $n) {
            $rings[$n['depth']][] = $key;
        }
        ksort($rings);
        $size = 760;
        $centre = $size / 2;
        $gap = count($rings) > 1 ? ($centre - 70) / (count($rings) - 1 + (isset($rings[0]) && 1 === count($rings[0]) ? 0 : 1)) : 0;
        $at = [];
        $ring = 0;
        foreach ($rings as $keys) {
            $radius = (1 === count($keys) && 0 === $ring) ? 0 : $gap * ($ring + (isset($rings[0]) && 1 === count($rings[0]) ? 0 : 1));
            foreach ($keys as $i => $key) {
                $angle = 2 * M_PI * $i / max(1, count($keys)) - M_PI / 2 + $ring * 0.35;
                $at[$key] = [round($centre + $radius * cos($angle), 1), round($centre + $radius * sin($angle), 1)];
            }
            ++$ring;
        }

        $e = static fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $out = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$size.' '.$size.'" class="ric-lens-graph" role="group" aria-labelledby="ric-lens-graph-title ric-lens-graph-desc">';
        $out .= '<title id="ric-lens-graph-title">Graph of the lens result</title>';
        $out .= '<desc id="ric-lens-graph-desc">'.$e(count($drawn).' entities and the relations between them. The table below lists every entity and relation of the same result.').'</desc>';
        $out .= '<defs><marker id="ric-lens-arrow" viewBox="0 0 10 10" refX="10" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path d="M0,0 L10,5 L0,10 z" fill="#4a4a4a"/></marker></defs>';
        $out .= '<g class="ric-lens-edges">';
        foreach ($this->edges as $edge) {
            if (!isset($at[$edge['subject']], $at[$edge['object']])) {
                continue;
            }
            [$x1, $y1] = $at[$edge['subject']];
            [$x2, $y2] = $at[$edge['object']];
            $len = max(1.0, hypot($x2 - $x1, $y2 - $y1));
            $x2s = round($x2 - ($x2 - $x1) * 16 / $len, 1);
            $y2s = round($y2 - ($y2 - $y1) * 16 / $len, 1);
            $out .= '<line x1="'.$x1.'" y1="'.$y1.'" x2="'.$x2s.'" y2="'.$y2s.'" stroke="#4a4a4a" stroke-width="1.2" marker-end="url(#ric-lens-arrow)">'
                .'<title>'.$e($this->nodes[$edge['subject']]['label'].' '.$edge['phrase'].' '.$this->nodes[$edge['object']]['label']).'</title></line>';
        }
        $out .= '</g><g class="ric-lens-nodes">';
        foreach ($drawn as $key => $n) {
            [$x, $y] = $at[$key];
            $fill = match (true) {
                in_array($n['class'], ['RecordSet', 'Record', 'RecordPart', 'RecordResource'], true) => '#10373E',
                in_array($n['class'], ['Person', 'Family', 'CorporateBody', 'Agent', 'Group'], true) => '#653332',
                'Place' === $n['class'] => '#2F5D1E',
                'Activity' === $n['class'] => '#5B3F8C',
                default => '#4a4a4a',
            };
            $shape = match (true) {
                in_array($n['class'], ['RecordSet', 'Record', 'RecordPart', 'RecordResource'], true) => '<rect x="'.($x - 12).'" y="'.($y - 12).'" width="24" height="24" rx="3"',
                'Place' === $n['class'] => '<polygon points="'.$x.','.($y - 14).' '.($x + 14).','.$y.' '.$x.','.($y + 14).' '.($x - 14).','.$y.'"',
                'Activity' === $n['class'] => '<polygon points="'.($x - 14).','.$y.' '.($x - 7).','.($y - 12).' '.($x + 7).','.($y - 12).' '.($x + 14).','.$y.' '.($x + 7).','.($y + 12).' '.($x - 7).','.($y + 12).'"',
                default => '<circle cx="'.$x.'" cy="'.$y.'" r="13"',
            };
            $style = $n['selected'] ? ' fill="'.$fill.'" stroke="#262626" stroke-width="1.5"' : ' fill="#ffffff" stroke="'.$fill.'" stroke-width="2" stroke-dasharray="4 3"';
            $label = mb_strlen($n['label']) > 28 ? mb_substr($n['label'], 0, 27)."\u{2026}" : $n['label'];
            $text = '<text x="'.$x.'" y="'.($y + 28).'" text-anchor="middle" font-size="11" fill="#262626">'.$e($label).'</text>';
            $name = $n['label'].' ('.(LensVocabulary::ENTITY_TYPES[$n['class']] ?? $n['class']).($n['selected'] ? '' : ', context').')';
            $link = $href($n);
            $body = $shape.$style.'/>'.$text;
            $out .= null !== $link
                ? '<a href="'.$e($link).'" aria-label="'.$e($name).'"><title>'.$e($name).'</title>'.$body.'</a>'
                : '<g role="img" aria-label="'.$e($name).'"><title>'.$e($name).'</title>'.$body.'</g>';
        }

        return $out.'</g></svg>';
    }
}
