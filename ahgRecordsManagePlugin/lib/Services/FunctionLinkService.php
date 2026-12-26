<?php

namespace AhgRecordsManage\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * FunctionLinkService - one function entity for the file plan (#258).
 *
 * The ISDF function (base function_object) is the only function store. A file
 * plan class points at it through rm_fileplan_node.function_object_id, and a
 * class without its own link inherits the nearest linked ancestor's function.
 * Records declared under a class (rm_record_fileplan, or a declared captured
 * email in rm_email_capture) therefore reach their function through the class.
 *
 * The mapping step never deletes or rewrites a class's own data: it only sets
 * function_object_id, and every decision is logged in rm_function_mapping
 * (with the link it replaced), so the step can be reviewed and reversed.
 *
 * Retention and disposal stay on the class (retention_period, disposal_action,
 * disposal_class_id) and, where ahgExtendedRightsPlugin is installed, on the
 * retention schedule whose code is the class code. Through the class link they
 * hang off the function, so appraisal works on one tree.
 *
 * @package ahgRecordsManagePlugin
 */
class FunctionLinkService
{
    public const DECISIONS = ['linked', 'created', 'kept_apart', 'unlinked'];

    private ?array $nodes = null;

    private static function ts(): string
    {
        return date('Y-m-d H:i:s');
    }

    private function ready(): bool
    {
        return DB::schema()->hasTable('rm_fileplan_node');
    }

    /** id => node, loaded once per service instance. */
    private function nodes(): array
    {
        if (null === $this->nodes) {
            $this->nodes = [];
            if ($this->ready()) {
                foreach (DB::table('rm_fileplan_node')->get() as $n) {
                    $this->nodes[(int) $n->id] = $n;
                }
            }
        }

        return $this->nodes;
    }

    private function forget(): void
    {
        $this->nodes = null;
    }

    private function functionExists(int $functionId): bool
    {
        return $functionId > 0 && DB::table('function_object')->where('id', $functionId)->exists();
    }

    /**
     * The function a class belongs to: its own link, else the nearest linked
     * ancestor's. A link to a function that no longer exists is skipped.
     *
     * @return array{function_id:int, via_node_id:int}|null
     */
    public function functionForNode(int $nodeId): ?array
    {
        $nodes = $this->nodes();
        $seen = [];
        $id = $nodeId;
        while ($id && isset($nodes[$id]) && !isset($seen[$id])) {
            $seen[$id] = true;
            $fid = (int) ($nodes[$id]->function_object_id ?? 0);
            if ($fid && $this->functionExists($fid)) {
                return ['function_id' => $fid, 'via_node_id' => $id];
            }
            $id = (int) ($nodes[$id]->parent_id ?? 0);
        }

        return null;
    }

    /** Code path from the top of the file plan down to this class. */
    public function breadcrumb(int $nodeId): array
    {
        $nodes = $this->nodes();
        $crumbs = [];
        $seen = [];
        $id = $nodeId;
        while ($id && isset($nodes[$id]) && !isset($seen[$id])) {
            $seen[$id] = true;
            array_unshift($crumbs, $nodes[$id]);
            $id = (int) ($nodes[$id]->parent_id ?? 0);
        }

        return $crumbs;
    }

    /** The class a record was declared under, or null. */
    public function classForRecord(int $objectId): ?object
    {
        if (!$this->ready() || $objectId <= 0) {
            return null;
        }
        $nodeId = null;
        if (DB::schema()->hasTable('rm_record_fileplan')) {
            $nodeId = DB::table('rm_record_fileplan')->where('information_object_id', $objectId)->value('fileplan_node_id');
        }
        if (!$nodeId && DB::schema()->hasTable('rm_email_capture')) {
            $nodeId = DB::table('rm_email_capture')->where('information_object_id', $objectId)
                ->whereNotNull('fileplan_node_id')->value('fileplan_node_id');
        }

        return $nodeId ? ($this->nodes()[(int) $nodeId] ?? null) : null;
    }

    /**
     * The file plan context of a record: its class, the path to it, and the
     * function it reaches through the class.
     *
     * @return array{node:object, breadcrumb:array, function_id:?int, retention:array}|null
     */
    public function contextForRecord(int $objectId): ?array
    {
        $node = $this->classForRecord($objectId);
        if (!$node) {
            return null;
        }
        $fn = $this->functionForNode((int) $node->id);

        return [
            'node' => $node,
            'breadcrumb' => $this->breadcrumb((int) $node->id),
            'function_id' => $fn['function_id'] ?? null,
            'retention' => $this->retentionRule((int) $node->id),
        ];
    }

    /** Declare a record under a class (one class per record; re-declaring moves it). */
    public function declare(int $objectId, int $nodeId, ?int $userId): bool
    {
        if ($objectId <= 1 || !isset($this->nodes()[$nodeId])
            || !DB::table('information_object')->where('id', $objectId)->exists()) {
            return false;
        }
        $row = ['fileplan_node_id' => $nodeId, 'declared_by' => $userId, 'declared_at' => self::ts()];
        if (DB::table('rm_record_fileplan')->where('information_object_id', $objectId)->exists()) {
            DB::table('rm_record_fileplan')->where('information_object_id', $objectId)->update($row);
        } else {
            DB::table('rm_record_fileplan')->insert($row + ['information_object_id' => $objectId]);
        }

        return true;
    }

    public function undeclare(int $objectId): bool
    {
        return DB::table('rm_record_fileplan')->where('information_object_id', $objectId)->delete() > 0;
    }

    /** Every class whose function (own or inherited) is this function. */
    public function nodeIdsForFunction(int $functionId): array
    {
        $out = [];
        foreach (array_keys($this->nodes()) as $id) {
            $fn = $this->functionForNode($id);
            if ($fn && $fn['function_id'] === $functionId) {
                $out[] = $id;
            }
        }

        return $out;
    }

    /**
     * File plan positions of a function: every class that belongs to it (linked
     * directly, or below a linked class), each with its path, its retention rule
     * and whether the link is its own.
     */
    public function positionsForFunction(int $functionId): array
    {
        $out = [];
        foreach ($this->nodeIdsForFunction($functionId) as $id) {
            $n = $this->nodes()[$id];
            $out[] = [
                'node' => $n,
                'breadcrumb' => $this->breadcrumb($id),
                'retention' => $this->retentionRule($id),
                'direct' => (int) $n->function_object_id === $functionId,
            ];
        }
        usort($out, static fn ($a, $b) => strcmp((string) $a['node']->code, (string) $b['node']->code));

        return $out;
    }

    /** Ids of records declared under any class of this function. */
    public function recordIdsForFunction(int $functionId): array
    {
        $nodeIds = $this->nodeIdsForFunction($functionId);
        if (!$nodeIds) {
            return [];
        }
        $ids = [];
        if (DB::schema()->hasTable('rm_record_fileplan')) {
            $ids = DB::table('rm_record_fileplan')->whereIn('fileplan_node_id', $nodeIds)
                ->pluck('information_object_id')->all();
        }
        if (DB::schema()->hasTable('rm_email_capture')) {
            $ids = array_merge($ids, DB::table('rm_email_capture')->whereIn('fileplan_node_id', $nodeIds)
                ->whereNotNull('information_object_id')->pluck('information_object_id')->all());
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * The retention rule of a class: its own retention and disposal, its
     * disposal class, and the retention schedule with the same code.
     */
    public function retentionRule(int $nodeId): array
    {
        $n = $this->nodes()[$nodeId] ?? null;
        if (!$n) {
            return [];
        }
        $rule = [
            'retention_period' => $n->retention_period ?: null,
            'disposal_action' => $n->disposal_action ?: null,
            'disposal_class' => null,
            'schedule' => null,
        ];
        $schema = DB::schema();
        if ($n->disposal_class_id && $schema->hasTable('rm_disposal_class')) {
            $dc = DB::table('rm_disposal_class')->where('id', $n->disposal_class_id)->first();
            $rule['disposal_class'] = $dc ? trim(($dc->code ?? '').' '.($dc->title ?? '')) : null;
        }
        if ($schema->hasTable('retention_schedule')) {
            $s = DB::table('retention_schedule')->where('code', $n->code)->first();
            if ($s) {
                $rule['schedule'] = [
                    'code' => $s->code,
                    'title' => $s->title,
                    'active_period_years' => (int) $s->active_period_years,
                    'dormant_period_years' => (int) $s->dormant_period_years,
                    'disposal_action' => $s->disposal_action,
                    'legal_basis' => $s->legal_basis,
                ];
            }
        }

        return $rule;
    }

    // ---------------------------------------------------------------------
    // Mapping step: link a class to an existing function, create a function
    // from the class, or keep them apart.
    // ---------------------------------------------------------------------

    /** ISDF functions as [id => (object) {id, name, identifier}]. */
    public function functions(string $culture = 'en'): array
    {
        $out = [];
        $rows = DB::table('function_object as f')
            ->leftJoin('function_object_i18n as i', function ($j) use ($culture) {
                $j->on('i.id', '=', 'f.id')->where('i.culture', '=', $culture);
            })
            ->leftJoin('function_object_i18n as s', function ($j) {
                $j->on('s.id', '=', 'f.id')->on('s.culture', '=', 'f.source_culture');
            })
            ->select('f.id', 'f.description_identifier', 'i.authorized_form_of_name as name', 's.authorized_form_of_name as source_name', 'i.classification')
            ->get();
        foreach ($rows as $r) {
            $out[(int) $r->id] = (object) [
                'id' => (int) $r->id,
                'name' => (string) ($r->name ?: $r->source_name),
                'identifier' => (string) $r->description_identifier,
                'classification' => (string) $r->classification,
            ];
        }
        uasort($out, static fn ($a, $b) => strcasecmp($a->name, $b->name));

        return $out;
    }

    private static function norm(?string $s): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $s)));
    }

    /**
     * Functions that match a class exactly: by name (title), or by identifier
     * or ISDF classification equal to the class code.
     */
    public function matches(object $node, array $functions): array
    {
        $title = self::norm($node->title);
        $code = self::norm($node->code);
        $out = [];
        foreach ($functions as $f) {
            if (('' !== $title && self::norm($f->name) === $title)
                || ('' !== $code && (self::norm($f->identifier) === $code || self::norm($f->classification) === $code))) {
                $out[] = $f;
            }
        }

        return $out;
    }

    /** One row per class, with its link, the last decision and suggestions. */
    public function mappingRows(string $culture = 'en'): array
    {
        if (!$this->ready()) {
            return [];
        }
        $functions = $this->functions($culture);
        $decisions = [];
        if (DB::schema()->hasTable('rm_function_mapping')) {
            foreach (DB::table('rm_function_mapping')->get() as $d) {
                $decisions[(int) $d->fileplan_node_id] = $d;
            }
        }
        $rows = [];
        $nodes = $this->nodes();
        uasort($nodes, static fn ($a, $b) => ((int) ($a->lft ?? PHP_INT_MAX)) <=> ((int) ($b->lft ?? PHP_INT_MAX)) ?: strcmp($a->code, $b->code));
        foreach ($nodes as $id => $n) {
            $fid = (int) $n->function_object_id;
            $inherited = $fid ? null : $this->functionForNode($id);
            $rows[] = (object) [
                'node' => $n,
                'function' => $fid ? ($functions[$fid] ?? null) : null,
                'dangling' => $fid && !isset($functions[$fid]),
                'inherited' => $inherited ? ($functions[$inherited['function_id']] ?? null) : null,
                'decision' => $decisions[$id] ?? null,
                'matches' => $fid ? [] : $this->matches($n, $functions),
            ];
        }

        return $rows;
    }

    private function logDecision(int $nodeId, string $decision, ?int $functionId, ?int $previous, ?int $userId): void
    {
        $row = [
            'decision' => $decision,
            'function_object_id' => $functionId,
            'previous_function_object_id' => $previous,
            'decided_by' => $userId,
            'decided_at' => self::ts(),
        ];
        if (DB::table('rm_function_mapping')->where('fileplan_node_id', $nodeId)->exists()) {
            DB::table('rm_function_mapping')->where('fileplan_node_id', $nodeId)->update($row);
        } else {
            DB::table('rm_function_mapping')->insert($row + ['fileplan_node_id' => $nodeId]);
        }
    }

    /** Merge: point the class at an existing function. */
    public function link(int $nodeId, int $functionId, ?int $userId): bool
    {
        $node = $this->nodes()[$nodeId] ?? null;
        if (!$node || !$this->functionExists($functionId)) {
            return false;
        }
        $previous = $node->function_object_id ? (int) $node->function_object_id : null;
        DB::table('rm_fileplan_node')->where('id', $nodeId)
            ->update(['function_object_id' => $functionId, 'updated_at' => self::ts()]);
        $this->logDecision($nodeId, 'linked', $functionId, $previous, $userId);
        $this->forget();

        return true;
    }

    /** Keep apart: the class stays without its own function link. */
    public function keepApart(int $nodeId, ?int $userId): bool
    {
        $node = $this->nodes()[$nodeId] ?? null;
        if (!$node) {
            return false;
        }
        $previous = $node->function_object_id ? (int) $node->function_object_id : null;
        if ($previous) {
            DB::table('rm_fileplan_node')->where('id', $nodeId)
                ->update(['function_object_id' => null, 'updated_at' => self::ts()]);
        }
        $this->logDecision($nodeId, $previous ? 'unlinked' : 'kept_apart', null, $previous, $userId);
        $this->forget();

        return true;
    }

    /**
     * Create an ISDF function from the class (name = title, identifier and
     * classification = code, description copied) and link the class to it.
     *
     * @param callable $create given the function data, returns the new function id
     */
    public function createFromNode(int $nodeId, callable $create, ?int $userId): ?int
    {
        $node = $this->nodes()[$nodeId] ?? null;
        if (!$node) {
            return null;
        }
        $functionId = (int) $create([
            'authorizedFormOfName' => (string) $node->title,
            'descriptionIdentifier' => (string) $node->code,
            'classification' => (string) $node->code,
            'description' => (string) ($node->description ?? ''),
        ]);
        if ($functionId <= 0) {
            return null;
        }
        $previous = $node->function_object_id ? (int) $node->function_object_id : null;
        DB::table('rm_fileplan_node')->where('id', $nodeId)
            ->update(['function_object_id' => $functionId, 'updated_at' => self::ts()]);
        $this->logDecision($nodeId, 'created', $functionId, $previous, $userId);
        $this->forget();

        return $functionId;
    }

    /**
     * Link every unlinked class that has exactly one exact match and no
     * earlier decision. Classes with several matches are left for the archivist.
     *
     * @return int how many classes were linked
     */
    public function linkExactMatches(?int $userId, string $culture = 'en'): int
    {
        $count = 0;
        foreach ($this->mappingRows($culture) as $row) {
            if (!$row->node->function_object_id && !$row->decision && 1 === count($row->matches)) {
                $count += $this->link((int) $row->node->id, $row->matches[0]->id, $userId) ? 1 : 0;
            }
        }

        return $count;
    }
}
