<?php

namespace AhgRicLens\Lens;

/**
 * Following the relations a lens names (OpenRiC CDKR Document 02, section 4):
 * breadth first from its starting points, each entity expanded once at its
 * least depth, in a stable order (by IRI, then property, then the other end,
 * then the statement), so the same catalogue gives the same result. The read
 * check runs before a statement or an entity is admitted: what the reader may
 * not read is never walked through, counted or named. Past a limit it stops
 * and says which.
 */
class LensTraversal
{
    /** Entities stepped out from in one query. */
    private const CHUNK = 100;

    /** Far ends asked about at once, so a long list is read only as far as the limits need. */
    private const BATCH = 200;

    /** @var array<string, array{depth: int, parent: ?string, selected: bool}> by key, in the order reached */
    public array $nodes = [];

    /** @var array<string, array{id: string, subject: string, predicate: string, object: string, kind: string, status: string, certainty: ?string}> */
    public array $edges = [];

    /** The limit that stopped it (nodes, edges or seconds), or null when it followed everything it was asked to. */
    public ?string $stopped = null;

    /** @var array<string, string> key => RiC-O class */
    public array $classes = [];

    private float $until;

    /** @param array{nodes: int, edges: int, seconds: int} $limits */
    public function __construct(private LensCatalogue $catalogue, private LensAccess $access, private array $limits)
    {
    }

    public function run(LensDefinition $lens): self
    {
        $this->until = microtime(true) + $this->limits['seconds'];
        $resolved = $this->catalogue->resolve($lens->data['seeds']);
        // Starting points the reader may not read are left out without a word.
        $seeds = array_keys($this->access->readable(array_values($resolved)));
        $seeds = $this->ordered($seeds);
        $frontier = [];
        foreach ($seeds as $key) {
            if (count($this->nodes) >= $this->limits['nodes']) {
                $this->stopped = 'nodes';
                break;
            }
            $this->nodes[$key] = $frontier[$key] = ['depth' => 0, 'parent' => null, 'selected' => false];
        }

        // Every statement on PSIS is documented and accepted: AtoM keeps no other kind.
        $counts = $lens->counts('documented', 'accepted');
        $next = [];
        for ($depth = 1; $counts && $depth <= $lens->data['depth'] && [] !== $frontier && null === $this->stopped; ++$depth) {
            $next = [];
            foreach (array_chunk(array_keys($frontier), self::CHUNK) as $some) {
                $steps = $this->steps($lens, $some);
                if ($this->catalogue->overScanned) {
                    $this->stopped = 'edges';
                }
                foreach (array_chunk($steps, self::BATCH) as $batch) {
                    if ($this->overTime()) {
                        break 3;
                    }
                    $readable = $this->access->readable(array_column($batch, 'to'));
                    foreach ($batch as $step) {
                        if (!isset($readable[$step['to']]) || isset($this->edges[$step['id']])) {
                            continue;
                        }
                        if (count($this->edges) >= $this->limits['edges']) {
                            $this->stopped = 'edges';
                            break 4;
                        }
                        if (!isset($this->nodes[$step['to']]) && !isset($next[$step['to']])) {
                            if (count($this->nodes) + count($next) >= $this->limits['nodes']) {
                                // A readable entity that would not fit: the result is partial. No edge to it is kept.
                                $this->stopped ??= 'nodes';

                                continue;
                            }
                            $next[$step['to']] = ['depth' => $depth, 'parent' => $step['from'], 'selected' => false];
                        }
                        $this->edges[$step['id']] = ['id' => $step['id'], 'subject' => $step['subject'], 'predicate' => $step['predicate'],
                            'object' => $step['object'], 'kind' => 'documented', 'status' => 'accepted', 'certainty' => $step['certainty']];
                    }
                }
            }
            $this->nodes += $next;
            $frontier = $next;
        }
        // A run stopped part way through a step keeps what that step had admitted, so no kept edge dangles.
        $this->nodes += $next;

        return $this->select($lens);
    }

    /**
     * The steps out from these entities that the lens follows, in a stable order.
     *
     * @param list<string> $keys
     *
     * @return list<array{id: string, from: string, to: string, subject: string, predicate: string, object: string, certainty: ?string}>
     */
    private function steps(LensDefinition $lens, array $keys): array
    {
        $here = array_flip($keys);
        $direction = $lens->data['direction'];
        $steps = [];
        foreach ($this->catalogue->statements($keys, $lens->data['predicates']) as $s) {
            $both = 'both' === $direction || LensVocabulary::symmetric($s['predicate']);
            foreach ([[$s['subject'], $s['object'], 'out'], [$s['object'], $s['subject'], 'in']] as [$from, $to, $way]) {
                if (isset($here[$from]) && $from !== $to && ($both || $direction === $way)) {
                    $steps[] = $s + ['from' => $from, 'to' => $to];
                }
            }
        }
        $iris = $this->catalogue->iris(array_values(array_unique(array_merge(array_column($steps, 'from'), array_column($steps, 'to')))));
        usort($steps, static fn ($a, $b) => [$iris[$a['from']], $a['predicate'], $iris[$a['to']], $a['id']] <=> [$iris[$b['from']], $b['predicate'], $iris[$b['to']], $b['id']]);

        return $steps;
    }

    /** Mark what the lens selects, and keep the rest only where the way to a selected entity runs through it. */
    private function select(LensDefinition $lens): self
    {
        $this->classes = $this->catalogue->classes(array_keys($this->nodes));
        $keep = [];
        foreach (array_keys($this->nodes) as $key) {
            $this->nodes[$key]['selected'] = $lens->selects($this->classes[$key] ?? 'Thing');
            if ($this->nodes[$key]['selected']) {
                for ($at = $key; null !== $at && !isset($keep[$at]); $at = $this->nodes[$at]['parent']) {
                    $keep[$at] = true;
                }
            }
        }
        $this->nodes = array_intersect_key($this->nodes, $keep);
        $this->classes = array_intersect_key($this->classes, $keep);
        $this->edges = array_filter($this->edges, fn ($e) => isset($this->nodes[$e['subject']], $this->nodes[$e['object']]));

        return $this;
    }

    /** @param list<string> $keys @return list<string> */
    private function ordered(array $keys): array
    {
        $iris = $this->catalogue->iris($keys);
        usort($keys, static fn ($a, $b) => strcmp($iris[$a], $iris[$b]));

        return $keys;
    }

    private function overTime(): bool
    {
        if (microtime(true) > $this->until) {
            $this->stopped = 'seconds';
        }

        return 'seconds' === $this->stopped;
    }
}
