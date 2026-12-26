<?php

namespace AhgMandate\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * MandateService - mandates as linked entities (#261, RiC-O rico:Mandate).
 *
 * A mandate (an Act, regulation, policy or delegation) authorises agents and
 * governs functions. Links carry dates. ISAAR's free-text "Mandates/sources of
 * authority" field is left untouched and stays on the page; each mention in it
 * can be turned into a link, which records the mention it came from.
 *
 * The core is jurisdiction-neutral and ships no legislation. A country module
 * ships a starter list as data/mandates/*.csv in its own plugin directory, and
 * any CSV in the same layout can be uploaded.
 *
 * @package ahgMandatePlugin
 */
class MandateService
{
    public const TYPES = ['legislation', 'regulation', 'policy', 'delegation'];
    public const CSV_COLUMNS = ['title', 'type', 'identifier', 'jurisdiction', 'in_force_from', 'in_force_to', 'text_url', 'description'];
    private const AGENT_TYPES = [131 => 'rico:CorporateBody', 132 => 'rico:Person', 133 => 'rico:Family'];

    private string $culture;

    public function __construct(string $culture = 'en')
    {
        $this->culture = $culture;
    }

    private static function ts(): string
    {
        return date('Y-m-d H:i:s');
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

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && false !== strtotime($value) ? $value : null;
    }

    private function i18n(string $table, string $column, int $id): ?string
    {
        return DB::table($table)->where('id', $id)->where('culture', $this->culture)->value($column)
            ?: DB::table($table)->where('id', $id)->whereNotNull($column)->where($column, '<>', '')->value($column);
    }

    // ------------------------------------------------------------------
    // Mandates
    // ------------------------------------------------------------------

    public function browse(string $q = '', string $type = ''): array
    {
        $query = DB::table('mandate as m')
            ->leftJoin('mandate_link as l', 'l.mandate_id', '=', 'm.id')
            ->select('m.id', 'm.title', 'm.mandate_type', 'm.identifier', 'm.jurisdiction', 'm.in_force_from', 'm.in_force_to')
            ->selectRaw('COUNT(l.id) as link_count')
            ->groupBy('m.id', 'm.title', 'm.mandate_type', 'm.identifier', 'm.jurisdiction', 'm.in_force_from', 'm.in_force_to')
            ->orderBy('m.title');
        if ('' !== trim($q)) {
            $like = '%'.trim($q).'%';
            $query->where(function ($w) use ($like) {
                $w->where('m.title', 'like', $like)->orWhere('m.identifier', 'like', $like)->orWhere('m.jurisdiction', 'like', $like);
            });
        }
        if (in_array($type, self::TYPES, true)) {
            $query->where('m.mandate_type', $type);
        }

        return $query->get()->all();
    }

    public function find(int $id): ?object
    {
        return DB::table('mandate')->where('id', $id)->first();
    }

    /** All mandates for a select list. */
    public function options(): array
    {
        return DB::table('mandate')->orderBy('title')->get(['id', 'title', 'identifier'])->all();
    }

    /**
     * Validate mandate input. Returns [clean data, errors].
     */
    public function validate(array $in): array
    {
        $errors = [];
        $data = [
            'title' => trim((string) ($in['title'] ?? '')),
            'mandate_type' => (string) ($in['mandate_type'] ?? ($in['type'] ?? 'legislation')),
            'identifier' => trim((string) ($in['identifier'] ?? '')) ?: null,
            'jurisdiction' => trim((string) ($in['jurisdiction'] ?? '')) ?: null,
            'in_force_from' => self::normaliseDate($in['in_force_from'] ?? null),
            'in_force_to' => self::normaliseDate($in['in_force_to'] ?? null),
            'text_url' => trim((string) ($in['text_url'] ?? '')) ?: null,
            'description' => trim((string) ($in['description'] ?? '')) ?: null,
        ];
        if ('' === $data['title']) {
            $errors[] = 'Title is required.';
        }
        $data['mandate_type'] = strtolower(trim($data['mandate_type']));
        if (!in_array($data['mandate_type'], self::TYPES, true)) {
            $errors[] = 'Type must be legislation, regulation, policy or delegation.';
        }
        foreach (['in_force_from', 'in_force_to'] as $k) {
            if ('' !== trim((string) ($in[$k] ?? '')) && null === $data[$k]) {
                $errors[] = 'Dates must be written as YYYY, YYYY-MM or YYYY-MM-DD.';
                break;
            }
        }
        if ($data['text_url'] && !preg_match('#^https?://#i', $data['text_url'])) {
            $errors[] = 'The link to the text must start with http:// or https://.';
        }

        return [$data, $errors];
    }

    /** Create or update. Returns the id, or null with $errors filled. */
    public function save(array $in, ?int $id, ?int $userId, ?array &$errors = null): ?int
    {
        [$data, $errors] = $this->validate($in);
        if ($errors) {
            return null;
        }
        if ($id) {
            DB::table('mandate')->where('id', $id)->update($data + ['updated_at' => self::ts()]);

            return $id;
        }

        return (int) DB::table('mandate')->insertGetId($data + [
            'source' => $in['source'] ?? null,
            'created_by' => $userId,
            'created_at' => self::ts(),
            'updated_at' => self::ts(),
        ]);
    }

    public function delete(int $id): bool
    {
        DB::table('mandate_link')->where('mandate_id', $id)->delete();

        return DB::table('mandate')->where('id', $id)->delete() > 0;
    }

    // ------------------------------------------------------------------
    // Links
    // ------------------------------------------------------------------

    /** 'actor', 'function' or null. */
    public function targetType(int $objectId): ?string
    {
        if ($objectId <= 0) {
            return null;
        }
        if (DB::table('function_object')->where('id', $objectId)->exists()) {
            return 'function';
        }

        return DB::table('actor')->where('id', $objectId)->exists() ? 'actor' : null;
    }

    /** An authority record or function by slug, or by an exact, unique name. */
    public function resolveTarget(string $nameOrSlug): ?int
    {
        $nameOrSlug = trim($nameOrSlug);
        if ('' === $nameOrSlug) {
            return null;
        }
        $id = (int) DB::table('slug')->where('slug', $nameOrSlug)->value('object_id');
        if ($id && $this->targetType($id)) {
            return $id;
        }
        $ids = array_merge(
            DB::table('actor_i18n')->where('authorized_form_of_name', $nameOrSlug)->distinct()->pluck('id')->all(),
            DB::table('function_object_i18n')->where('authorized_form_of_name', $nameOrSlug)->distinct()->pluck('id')->all()
        );
        $ids = array_values(array_unique(array_map('intval', $ids)));

        return 1 === count($ids) ? $ids[0] : null;
    }

    public function link(int $mandateId, int $objectId, ?string $start, ?string $end, ?string $note, ?string $mention, ?int $userId): ?int
    {
        $type = $this->targetType($objectId);
        if (!$type || !$this->find($mandateId)) {
            return null;
        }

        return (int) DB::table('mandate_link')->insertGetId([
            'mandate_id' => $mandateId,
            'object_id' => $objectId,
            'target_type' => $type,
            'start_date' => self::normaliseDate($start),
            'end_date' => self::normaliseDate($end),
            'note' => trim((string) $note) ?: null,
            'mention' => trim((string) $mention) ?: null,
            'created_by' => $userId,
            'created_at' => self::ts(),
        ]);
    }

    public function unlink(int $linkId): ?object
    {
        $row = DB::table('mandate_link')->where('id', $linkId)->first();
        if ($row) {
            DB::table('mandate_link')->where('id', $linkId)->delete();
        }

        return $row;
    }

    /** Agents and functions a mandate is linked to, with dates. */
    public function linksForMandate(int $mandateId): array
    {
        $out = [];
        foreach (DB::table('mandate_link')->where('mandate_id', $mandateId)->orderBy('target_type')->orderBy('start_date')->get() as $l) {
            if (!$this->targetType((int) $l->object_id)) {
                continue;   // the agent or function was deleted
            }
            $l->name = 'function' === $l->target_type
                ? $this->i18n('function_object_i18n', 'authorized_form_of_name', (int) $l->object_id)
                : $this->i18n('actor_i18n', 'authorized_form_of_name', (int) $l->object_id);
            $l->slug = DB::table('slug')->where('object_id', $l->object_id)->value('slug');
            $l->entity_type_id = 'actor' === $l->target_type ? (int) DB::table('actor')->where('id', $l->object_id)->value('entity_type_id') : null;
            $out[] = $l;
        }

        return $out;
    }

    /** Mandates linked to an agent or function, with dates. */
    public function linksForTarget(int $objectId): array
    {
        return DB::table('mandate_link as l')->join('mandate as m', 'm.id', '=', 'l.mandate_id')
            ->where('l.object_id', $objectId)
            ->orderBy('m.title')
            ->select('l.id as link_id', 'l.mandate_id', 'l.start_date', 'l.end_date', 'l.note', 'l.mention',
                'm.title', 'm.mandate_type', 'm.identifier', 'm.jurisdiction', 'm.text_url')
            ->get()->all();
    }

    /**
     * The mentions in an agent's ISAAR mandates text: one per line or per
     * semicolon-separated part, each flagged when a link was already made from it.
     *
     * @return array<int, array{text:string, linked:bool}>
     */
    public function mentions(int $actorId): array
    {
        $text = (string) $this->i18n('actor_i18n', 'mandates', $actorId);
        if ('' === trim($text)) {
            return [];
        }
        $made = array_map(static fn ($m) => mb_strtolower(trim((string) $m)),
            DB::table('mandate_link')->where('object_id', $actorId)->whereNotNull('mention')->pluck('mention')->all());
        $out = [];
        foreach (preg_split('/\r\n|\r|\n|;/', strip_tags($text)) as $part) {
            $part = trim($part, " \t-*\x{2022}");
            if ('' !== $part) {
                $out[] = ['text' => $part, 'linked' => in_array(mb_strtolower($part), $made, true)];
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------
    // Starter lists and CSV import
    // ------------------------------------------------------------------

    /**
     * Starter lists shipped by enabled plugins as <plugin>/data/mandates/*.csv.
     *
     * @return array<string, string> key => label (plugin / file)
     */
    public function starterLists(string $pluginsDir, ?array $enabled = null): array
    {
        $out = [];
        foreach (glob(rtrim($pluginsDir, '/').'/*/data/mandates/*.csv') ?: [] as $path) {
            $plugin = basename(dirname($path, 3));
            if (null !== $enabled && !in_array($plugin, $enabled, true)) {
                continue;
            }
            $out[$plugin.'/'.basename($path)] = $path;
        }
        ksort($out);

        return $out;
    }

    /**
     * Import mandates from a CSV with the header CSV_COLUMNS (only title is
     * required). A row whose title, identifier and jurisdiction already exist
     * is skipped, so importing the same list twice adds nothing.
     *
     * @return array{created:int, skipped:int, errors:array<int,string>}
     */
    public function importCsv(string $path, string $source, ?int $userId): array
    {
        $result = ['created' => 0, 'skipped' => 0, 'errors' => []];
        $fh = @fopen($path, 'r');
        if (!$fh) {
            $result['errors'][] = 'The file could not be read.';

            return $result;
        }
        $header = fgetcsv($fh, 0, ',', '"', '\\');
        $header = array_map(static fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $header ?: []);
        if (!in_array('title', $header, true)) {
            fclose($fh);
            $result['errors'][] = 'The first row must name the columns, and one must be "title".';

            return $result;
        }
        $line = 1;
        while (false !== ($cells = fgetcsv($fh, 0, ',', '"', '\\'))) {
            ++$line;
            if ([null] === $cells || '' === trim(implode('', $cells))) {
                continue;
            }
            $row = [];
            foreach ($header as $i => $col) {
                $row[$col] = $cells[$i] ?? '';
            }
            [$data, $errors] = $this->validate($row);
            if ($errors) {
                $result['errors'][] = "Row {$line}: ".implode(' ', $errors);
                continue;
            }
            $exists = DB::table('mandate')->where('title', $data['title'])
                ->where(fn ($q) => null === $data['identifier'] ? $q->whereNull('identifier') : $q->where('identifier', $data['identifier']))
                ->where(fn ($q) => null === $data['jurisdiction'] ? $q->whereNull('jurisdiction') : $q->where('jurisdiction', $data['jurisdiction']))
                ->exists();
            if ($exists) {
                ++$result['skipped'];
                continue;
            }
            $this->save($row + ['source' => $source], null, $userId);
            ++$result['created'];
        }
        fclose($fh);

        return $result;
    }

    // ------------------------------------------------------------------
    // RiC-O
    // ------------------------------------------------------------------

    /**
     * RiC-O JSON-LD for a mandate: a rico:Mandate with its type, which
     * rico:authorizes its agents (with a dated rico:MandateRelation per link)
     * and rico:regulatesOrRegulated its functions (as activities of the
     * function's type, the way ahgFunctionManagePlugin exports them).
     */
    public function exportRicO(int $mandateId, string $baseUrl): array
    {
        $baseUrl = rtrim($baseUrl, '/');
        $m = $this->find($mandateId);
        $mUri = "{$baseUrl}/mandate/{$mandateId}";
        $node = [
            '@id' => $mUri,
            '@type' => 'rico:Mandate',
            'rico:title' => (string) $m->title,
            'rico:hasOrHadMandateType' => ['@id' => "{$baseUrl}/mandate/type/{$m->mandate_type}"],
        ];
        $nodes = ["{$baseUrl}/mandate/type/{$m->mandate_type}" => [
            '@id' => "{$baseUrl}/mandate/type/{$m->mandate_type}",
            '@type' => 'rico:MandateType',
            'rico:name' => (string) $m->mandate_type,
        ]];
        if ($m->identifier) {
            $node['rico:identifier'] = (string) $m->identifier;
        }
        if ($m->jurisdiction) {
            $node['openricx:jurisdiction'] = (string) $m->jurisdiction;
        }
        if ($m->in_force_from) {
            $node['rico:beginningDate'] = (string) $m->in_force_from;
        }
        if ($m->in_force_to) {
            $node['rico:endDate'] = (string) $m->in_force_to;
        }
        if ($m->text_url) {
            $node['rdfs:seeAlso'] = ['@id' => (string) $m->text_url];
        }
        if ($m->description) {
            $node['rico:descriptiveNote'] = (string) $m->description;
        }

        foreach ($this->linksForMandate($mandateId) as $l) {
            $tUri = $l->slug ? "{$baseUrl}/{$l->slug}" : "{$baseUrl}/{$l->target_type}/{$l->object_id}";
            if ('actor' === $l->target_type) {
                $nodes[$tUri] = ['@id' => $tUri, '@type' => self::AGENT_TYPES[(int) $l->entity_type_id] ?? 'rico:Agent', 'rico:name' => (string) $l->name,
                    'rico:hasAgentName' => ['@id' => $tUri.'#name', '@type' => 'rico:AgentName', 'rico:textualValue' => (string) $l->name]];
                $node['rico:authorizes'][] = ['@id' => $tUri];
                $rel = [
                    '@id' => "{$mUri}/link/{$l->id}",
                    '@type' => 'rico:MandateRelation',
                    'rico:relationHasSource' => ['@id' => $mUri],
                    'rico:relationHasTarget' => ['@id' => $tUri],
                ];
                if ($l->start_date) {
                    $rel['rico:beginningDate'] = (string) $l->start_date;
                }
                if ($l->end_date) {
                    $rel['rico:endDate'] = (string) $l->end_date;
                }
                $nodes[$rel['@id']] = $rel;
            } else {
                $nodes[$tUri] = ['@id' => $tUri, '@type' => 'rico:ActivityType', 'rico:name' => (string) $l->name];
                $nodes[$tUri.'#activity'] = ['@id' => $tUri.'#activity', '@type' => 'rico:Activity', 'rico:name' => (string) $l->name, 'rico:hasActivityType' => ['@id' => $tUri]];
                $node['rico:regulatesOrRegulated'][] = ['@id' => $tUri.'#activity'];
            }
        }

        return [
            '@context' => [
                'rico' => 'https://www.ica.org/standards/RiC/ontology#',
                'rdfs' => 'http://www.w3.org/2000/01/rdf-schema#',
                'openricx' => 'https://openric.org/ns/ext/v1#',
            ],
            '@graph' => array_values(array_merge([$mUri => $node], $nodes)),
        ];
    }
}
