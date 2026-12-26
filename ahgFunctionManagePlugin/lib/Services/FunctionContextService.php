<?php

namespace AhgFunctionManage\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * The context of one ISDF function (#258): the agents that perform it, with
 * dates; its records; its file plan position and retention rule; the mandates
 * that govern it; and its RiC-O export as a rico:Activity with a
 * rico:ActivityType.
 *
 * Agents link to functions through base AtoM's own relation table (subject =
 * function, object = actor, relation start/end dates, relation_i18n date and
 * description), exactly as base AtoM's ISDF form stores them, so links made
 * in either place are the same links.
 *
 * File plan data comes from ahgRecordsManagePlugin and mandates from
 * ahgMandatePlugin, each only when that plugin is enabled.
 *
 * @package ahgFunctionManagePlugin
 */
class FunctionContextService
{
    private const FILEPLAN = '\AhgRecordsManage\Services\FunctionLinkService';
    private const MANDATES = '\AhgMandate\Services\MandateService';
    private const AGENT_TYPES = [131 => 'rico:CorporateBody', 132 => 'rico:Person', 133 => 'rico:Family'];

    private string $culture;

    public function __construct(string $culture = 'en')
    {
        $this->culture = $culture;
    }

    /** A date as YYYY-MM-DD, or null. Accepts YYYY and YYYY-MM too. */
    public static function normaliseDate(?string $value): ?string
    {
        $value = trim((string) $value);
        if (preg_match('/^(\d{4})$/', $value, $m)) {
            return $m[1].'-01-01';
        }
        if (preg_match('/^(\d{4})-(\d{2})$/', $value, $m)) {
            return "{$m[1]}-{$m[2]}-01";
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && false !== strtotime($value)) {
            return $value;
        }

        return null;
    }

    private function name(string $table, string $column, int $id): ?string
    {
        return DB::table($table)->where('id', $id)->where('culture', $this->culture)->value($column)
            ?: DB::table($table)->where('id', $id)->whereNotNull($column)->value($column);
    }

    /**
     * Agents linked to a function, both directions, with the link's dates.
     *
     * @return array<int, object>
     */
    public function agentsForFunction(int $functionId): array
    {
        $rows = [];
        foreach ([['subject_id', 'object_id'], ['object_id', 'subject_id']] as [$self, $other]) {
            $q = DB::table('relation as r')
                ->join('actor as a', "r.$other", '=', 'a.id')
                ->join('object as o', 'o.id', '=', 'a.id')
                ->leftJoin('relation_i18n as ri', function ($j) {
                    $j->on('ri.id', '=', 'r.id')->where('ri.culture', '=', $this->culture);
                })
                ->leftJoin('slug as s', 's.object_id', '=', 'a.id')
                ->where("r.$self", $functionId)
                ->whereIn('o.class_name', ['QubitActor', 'QubitRepository', 'QubitDonor', 'QubitRightsHolder'])
                ->select('r.id as relation_id', 'a.id as actor_id', 'a.entity_type_id', 'r.start_date', 'r.end_date',
                    'ri.date as date_text', 'ri.description', 's.slug');
            foreach ($q->get() as $row) {
                $row->name = $this->name('actor_i18n', 'authorized_form_of_name', (int) $row->actor_id);
                $rows[] = $row;
            }
        }
        usort($rows, static fn ($a, $b) => strcmp((string) $a->start_date, (string) $b->start_date) ?: strcasecmp((string) $a->name, (string) $b->name));

        return $rows;
    }

    /**
     * Functions an agent performs, with dates.
     *
     * @return array<int, object>
     */
    public function functionsForActor(int $actorId): array
    {
        $rows = [];
        foreach ([['object_id', 'subject_id'], ['subject_id', 'object_id']] as [$self, $other]) {
            $q = DB::table('relation as r')
                ->join('function_object as f', "r.$other", '=', 'f.id')
                ->leftJoin('relation_i18n as ri', function ($j) {
                    $j->on('ri.id', '=', 'r.id')->where('ri.culture', '=', $this->culture);
                })
                ->leftJoin('slug as s', 's.object_id', '=', 'f.id')
                ->where("r.$self", $actorId)
                ->select('r.id as relation_id', 'f.id as function_id', 'f.description_identifier', 'r.start_date', 'r.end_date',
                    'ri.date as date_text', 'ri.description', 's.slug');
            foreach ($q->get() as $row) {
                $row->name = $this->name('function_object_i18n', 'authorized_form_of_name', (int) $row->function_id);
                $rows[] = $row;
            }
        }
        usort($rows, static fn ($a, $b) => strcasecmp((string) $a->name, (string) $b->name));

        return $rows;
    }

    /** Resolve an authority record by slug or exact authorised name. */
    public function resolveActor(string $nameOrSlug): ?int
    {
        $nameOrSlug = trim($nameOrSlug);
        if ('' === $nameOrSlug) {
            return null;
        }
        $id = DB::table('slug as s')->join('actor as a', 'a.id', '=', 's.object_id')
            ->where('s.slug', $nameOrSlug)->value('a.id');
        if ($id) {
            return (int) $id;
        }
        $ids = DB::table('actor_i18n')->where('authorized_form_of_name', $nameOrSlug)->distinct()->pluck('id')->all();

        return 1 === count($ids) ? (int) $ids[0] : null;
    }

    /**
     * Link an agent to a function with dates, as base AtoM stores it.
     *
     * @return int|null the relation id
     */
    public function linkAgent(int $functionId, int $actorId, ?string $start, ?string $end, string $dateText = '', string $description = ''): ?int
    {
        if (!DB::table('function_object')->where('id', $functionId)->exists()
            || !DB::table('actor')->where('id', $actorId)->exists()) {
            return null;
        }
        $i18n = array_filter(['date' => trim($dateText), 'description' => trim($description)], static fn ($v) => '' !== $v);

        return \AhgCore\Services\RelationService::save([
            'subject_id' => $functionId,
            'object_id' => $actorId,
            'type_id' => null,
            'start_date' => self::normaliseDate($start),
            'end_date' => self::normaliseDate($end),
        ], $this->culture, $i18n);
    }

    /** Remove an agent link, only if it belongs to this function. */
    public function unlinkAgent(int $functionId, int $relationId): bool
    {
        $rel = DB::table('relation')->where('id', $relationId)->first();
        if (!$rel || ((int) $rel->subject_id !== $functionId && (int) $rel->object_id !== $functionId)) {
            return false;
        }
        $other = (int) $rel->subject_id === $functionId ? (int) $rel->object_id : (int) $rel->subject_id;
        if (!DB::table('actor')->where('id', $other)->exists()) {
            return false;
        }
        DB::table('relation_i18n')->where('id', $relationId)->delete();
        DB::table('relation')->where('id', $relationId)->delete();
        DB::table('object')->where('id', $relationId)->delete();

        return true;
    }

    /** File plan positions with retention rules, or [] without the file plan plugin. */
    public function filePlanPositions(int $functionId): array
    {
        if (!class_exists(self::FILEPLAN)) {
            return [];
        }
        $cls = self::FILEPLAN;
        try {
            return (new $cls())->positionsForFunction($functionId);
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Records of the function: descriptions related to it in base AtoM, and
     * records declared under its file plan classes. Only the records the
     * current user may read are returned.
     *
     * @return array<int, object> id, title, identifier, slug, via ('related'|'fileplan')
     */
    public function recordsForFunction(int $functionId, ?callable $readable = null): array
    {
        $via = [];
        foreach (DB::table('relation as r')->join('information_object as io', 'io.id', '=', 'r.object_id')
            ->where('r.subject_id', $functionId)->pluck('io.id') as $id) {
            $via[(int) $id] = 'related';
        }
        if (class_exists(self::FILEPLAN)) {
            $cls = self::FILEPLAN;
            try {
                foreach ((new $cls())->recordIdsForFunction($functionId) as $id) {
                    $via[(int) $id] = isset($via[(int) $id]) ? 'both' : 'fileplan';
                }
            } catch (\Throwable $e) {
                // the file plan is an addition; the base relations still show
            }
        }
        $ids = array_keys($via);
        $ids = $readable ? $readable($ids) : $ids;
        $out = [];
        foreach ($ids as $id) {
            $out[] = (object) [
                'id' => (int) $id,
                'title' => $this->name('information_object_i18n', 'title', (int) $id),
                'identifier' => DB::table('information_object')->where('id', $id)->value('identifier'),
                'slug' => DB::table('slug')->where('object_id', $id)->value('slug'),
                'via' => $via[$id],
            ];
        }

        return $out;
    }

    /** Mandates governing the function, or [] without the mandate plugin. */
    public function mandates(int $functionId): array
    {
        if (!class_exists(self::MANDATES)) {
            return [];
        }
        $cls = self::MANDATES;
        try {
            return (new $cls($this->culture))->linksForTarget($functionId);
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * RiC-O JSON-LD for a function: the function is a rico:ActivityType; the
     * activity of that type is performed by its agents (with a dated
     * rico:PerformanceRelation per link), documented by its records and
     * regulated by its mandates.
     */
    public function exportRicO(int $functionId, string $baseUrl, ?callable $readable = null): array
    {
        $baseUrl = rtrim($baseUrl, '/');
        $uri = function (int $id, string $kind) use ($baseUrl): string {
            $slug = DB::table('slug')->where('object_id', $id)->value('slug');

            return $slug ? "{$baseUrl}/{$slug}" : "{$baseUrl}/{$kind}/{$id}";
        };
        $f = DB::table('function_object')->where('id', $functionId)->first();
        $fUri = $uri($functionId, 'function');
        $name = (string) $this->name('function_object_i18n', 'authorized_form_of_name', $functionId);
        $type = ['@id' => $fUri, '@type' => 'rico:ActivityType', 'rico:name' => $name];
        if (!empty($f->description_identifier)) {
            $type['rico:identifier'] = $f->description_identifier;
        }
        if ($d = $this->name('function_object_i18n', 'description', $functionId)) {
            $type['rico:generalDescription'] = $d;
        }
        $activity = [
            '@id' => $fUri.'#activity',
            '@type' => 'rico:Activity',
            'rico:name' => $name,
            'rico:hasActivityType' => ['@id' => $fUri],
        ];
        if ($h = $this->name('function_object_i18n', 'history', $functionId)) {
            $activity['rico:history'] = $h;
        }
        $nodes = [$fUri => $type];

        foreach ($this->agentsForFunction($functionId) as $a) {
            $aUri = $uri((int) $a->actor_id, 'actor');
            $nodes[$aUri] = ['@id' => $aUri, '@type' => self::AGENT_TYPES[(int) $a->entity_type_id] ?? 'rico:Agent', 'rico:name' => (string) $a->name,
                'rico:hasAgentName' => ['@id' => $aUri.'#name', '@type' => 'rico:AgentName', 'rico:textualValue' => (string) $a->name]];
            $activity['rico:isOrWasPerformedBy'][] = ['@id' => $aUri];
            // The super-property too, for validators that do not reason over RiC-O.
            $activity['rico:hasOrHadParticipant'][] = ['@id' => $aUri];
            $rel = [
                '@id' => "{$baseUrl}/relation/{$a->relation_id}",
                '@type' => 'rico:PerformanceRelation',
                'rico:relationHasSource' => ['@id' => $activity['@id']],
                'rico:relationHasTarget' => ['@id' => $aUri],
            ];
            if ($a->start_date) {
                $rel['rico:beginningDate'] = (string) $a->start_date;
            }
            if ($a->end_date) {
                $rel['rico:endDate'] = (string) $a->end_date;
            }
            if ($a->date_text) {
                $rel['rico:date'] = (string) $a->date_text;
            }
            $nodes[$rel['@id']] = $rel;
        }

        foreach ($this->recordsForFunction($functionId, $readable) as $r) {
            $rUri = $uri($r->id, 'informationobject');
            $nodes[$rUri] = ['@id' => $rUri, '@type' => 'rico:RecordResource', 'rico:title' => (string) $r->title, 'rico:documents' => ['@id' => $activity['@id']]];
        }

        foreach ($this->mandates($functionId) as $m) {
            $mUri = $m->uri ?? "{$baseUrl}/mandate/{$m->mandate_id}";
            $nodes[$mUri] = ['@id' => $mUri, '@type' => 'rico:Mandate', 'rico:title' => (string) $m->title];
            $activity['rico:isOrWasRegulatedBy'][] = ['@id' => $mUri];
        }

        return [
            '@context' => [
                'rico' => 'https://www.ica.org/standards/RiC/ontology#',
                'rdfs' => 'http://www.w3.org/2000/01/rdf-schema#',
            ],
            '@graph' => array_values(array_merge([$activity['@id'] => $activity], $nodes)),
        ];
    }
}
