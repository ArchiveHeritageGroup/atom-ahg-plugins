<?php

/**
 * GroundedEntityService - names found in each record's own text, and those
 * names grouped across a collection by how they are printed
 * (atom-ahg-plugins#196, the PSIS twin of heratio#1524).
 *
 *   texts()   each record's text: its OCR text (iiif_ocr_text), else the
 *             transcript of its digital object, else its scope and content.
 *   entities() people, places and organisations named in one record's text,
 *             asked of the LLM through the AHG AI gateway (JSON, temperature
 *             0). A name is kept only when it is printed word for word in the
 *             text: the printed form, never the model's "canonical" guess.
 *             Kept names are written as pending entities (ahg_ner_entity,
 *             extraction backend 'llm_grounded') for the existing entity
 *             review screen. Nothing is linked or created automatically.
 *   group()   mentions grouped by printed form: titles and ranks dropped for
 *             grouping only, spellings merged only for a one-character OCR slip,
 *             and for people the start must match ("A. Joubert" is not
 *             "Joubert"). The display name is the form printed most often.
 *
 * On the Brenthurst albums this linked 4,993 cuttings to 17,994 names.
 * Storing the names as RiC relations waits until Heratio defines them.
 */

namespace AhgAIPlugin\Services;

use Illuminate\Database\Capsule\Manager as DB;

class GroundedEntityService
{
    public const BACKEND = 'llm_grounded';
    public const DEFAULT_MODEL = 'qwen3:14b';

    /** Titles and ranks, dropped for grouping only ("Gen. Buller" meets "General Buller"). */
    private const TITLES = '/^(?:(?:the|sir|gen\.?|general|major-general|lieut\.?-?(?:general|colonel)?|lieutenant|col\.?|colonel|major|capt\.?|captain|sergeant|sergt\.?|corporal|trooper|private|commandant|field-cornet|mr\.?|mrs\.?|miss|dr\.?|rev\.?|lord|lady|hon\.?|prof\.?)\s+)+/i';

    /** ahg_ner_entity type => grouping type */
    public const GROUP_TYPES = ['PERSON' => 'person', 'GPE' => 'place', 'LOC' => 'place', 'FAC' => 'place', 'ORG' => 'org'];

    /** JSON key in the model's answer => ahg_ner_entity type */
    private const ANSWER_TYPES = ['people' => 'PERSON', 'places' => 'GPE', 'organisations' => 'ORG'];

    /** @var callable|null fn(string): ?array - for the check script */
    private $extractor;

    public function __construct(?callable $extractor = null)
    {
        $this->extractor = $extractor;
    }

    /**
     * Record ids at and under a record (published or not: staff use only).
     *
     * @return list<int>
     */
    public static function scope(int $rootId, int $limit = 20000): array
    {
        $root = DB::table('information_object')->where('id', $rootId)->first(['lft', 'rgt']);
        if (!$root) {
            return [];
        }

        return DB::table('information_object')->whereBetween('lft', [$root->lft, $root->rgt])
            ->orderBy('lft')->limit(max(1, $limit))->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    /**
     * Each record's text.
     *
     * @param list<int> $ids
     *
     * @return array<int, string>
     */
    public static function texts(array $ids): array
    {
        $out = [];
        $schema = DB::schema();
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (DB::table('information_object_i18n as i')
                ->join('information_object as io', fn ($j) => $j->on('io.id', '=', 'i.id')->on('i.culture', '=', 'io.source_culture'))
                ->whereIn('i.id', $chunk)->whereNotNull('i.scope_and_content')->get(['i.id', 'i.scope_and_content']) as $r) {
                $out[(int) $r->id] = trim(html_entity_decode(strip_tags((string) $r->scope_and_content), ENT_QUOTES, 'UTF-8'));
            }
            foreach (DB::table('digital_object as d')
                ->join('property as p', fn ($j) => $j->on('p.object_id', '=', 'd.id')->where('p.name', 'transcript'))
                ->join('property_i18n as pi', 'pi.id', '=', 'p.id')
                ->whereIn('d.object_id', $chunk)->get(['d.object_id', 'pi.value']) as $r) {
                if ('' !== trim((string) $r->value)) {
                    $out[(int) $r->object_id] = (string) $r->value;
                }
            }
            if ($schema->hasTable('iiif_ocr_text')) {
                $ocr = [];
                foreach (DB::table('iiif_ocr_text')->whereIn('object_id', $chunk)->orderBy('id')->get(['object_id', 'full_text']) as $r) {
                    $ocr[(int) $r->object_id][] = (string) $r->full_text;
                }
                foreach ($ocr as $id => $parts) {
                    if ('' !== trim(implode('', $parts))) {
                        $out[$id] = trim(implode("\n", $parts));
                    }
                }
            }
        }

        return array_filter($out, fn ($t) => '' !== trim($t));
    }

    /**
     * Keep only names printed word for word in the text.
     *
     * @param array<string, mixed> $answer the model's JSON {people: [], places: [], organisations: []}
     *
     * @return list<array{type: string, value: string}>
     */
    public static function grounded(array $answer, string $text): array
    {
        $kept = [];
        foreach (self::ANSWER_TYPES as $key => $type) {
            foreach ((array) ($answer[$key] ?? []) as $name) {
                if (!is_scalar($name)) {
                    continue;
                }
                $name = trim(preg_replace('/\s+/u', ' ', (string) $name));
                // Grounded: the printed form, never the model's "canonical" form.
                if (mb_strlen($name) >= 2 && mb_strlen($name) <= 200 && false !== mb_stripos($text, $name)) {
                    $kept[$type . '|' . mb_strtolower($name)] ??= ['type' => $type, 'value' => $name];
                }
            }
        }

        return array_values($kept);
    }

    /**
     * Grounded names for one record; written as pending entities unless $write
     * is false. Returns null when the gateway gave no usable answer.
     *
     * @return null|array{kept: list<array{type: string, value: string}>, proposed: int, written: int}
     */
    public function entities(int $objectId, string $text, bool $write = true): ?array
    {
        $answer = $this->extract($text);
        if (null === $answer) {
            return null;
        }
        $proposed = 0;
        foreach (self::ANSWER_TYPES as $key => $_) {
            $proposed += count((array) ($answer[$key] ?? []));
        }
        $kept = self::grounded($answer, $text);
        $written = 0;
        // The extraction row is written even with no names, so --skip-done skips the record next time.
        if ($write) {
            $extraction = (int) DB::table('ahg_ner_extraction')->insertGetId([
                'object_id' => $objectId, 'backend_used' => self::BACKEND, 'status' => 'completed',
                'entity_count' => 0, 'extracted_at' => date('Y-m-d H:i:s'),
            ]);
            foreach ($kept as $e) {
                $dup = DB::table('ahg_ner_entity')->where('object_id', $objectId)
                    ->where('entity_type', $e['type'])->where('entity_value', $e['value'])->exists();
                if (!$dup) {
                    DB::table('ahg_ner_entity')->insert([
                        'extraction_id' => $extraction, 'object_id' => $objectId, 'entity_type' => $e['type'],
                        'entity_value' => $e['value'], 'confidence' => null, 'status' => 'pending', 'created_at' => date('Y-m-d H:i:s'),
                    ]);
                    ++$written;
                }
            }
            DB::table('ahg_ner_extraction')->where('id', $extraction)->update(['entity_count' => $written]);
        }

        return ['kept' => $kept, 'proposed' => $proposed, 'written' => $written];
    }

    /**
     * The collection's names of the given grouping types (any not rejected),
     * grouped by printed form.
     *
     * @param list<int>    $ids
     * @param list<string> $types grouping types: person, place, org
     *
     * @return list<array{id: string, type: string, name: string, variants: list<string>, items: list<int>}>
     */
    public function groupedEntities(array $ids, array $types = ['person', 'place', 'org']): array
    {
        $entityTypes = array_keys(array_filter(self::GROUP_TYPES, fn ($t) => in_array($t, $types, true)));
        $mentions = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            $rows = DB::table('ahg_ner_entity')->whereIn('object_id', $chunk)->whereIn('entity_type', $entityTypes)
                ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'rejected'))
                ->orderBy('id')->get(['object_id', 'entity_type', 'entity_value']);
            foreach ($rows as $r) {
                $mentions[] = [(int) $r->object_id, self::GROUP_TYPES[$r->entity_type], (string) $r->entity_value];
            }
        }

        return self::group($mentions);
    }

    /**
     * Group mentions by printed form, never by a model's "canonical" form.
     *
     * @param list<array{0: int, 1: string, 2: string}> $mentions [item id, type, printed form]
     *
     * @return list<array{id: string, type: string, name: string, variants: list<string>, items: list<int>}>
     */
    public static function group(array $mentions): array
    {
        $keys = [];
        $groups = [];
        foreach ($mentions as [$item, $type, $printed]) {
            $printed = trim(preg_replace('/\s+/u', ' ', $printed));
            $k = self::squash((string) preg_replace(self::TITLES, '', $printed)) ?: self::squash($printed);
            if ('' === $k) {
                continue;
            }
            $key = null;
            foreach ($keys[$type] ?? [] as $other) {
                // An OCR slip, not a different name: near-identical and at most one
                // character longer or shorter; for people the start must match too.
                if ($other === $k || (abs(strlen($k) - strlen($other)) <= 1 && ('person' !== $type || 0 === strncmp($k, $other, 2))
                    && self::ratio($k, $other) >= 0.88)) {
                    $key = $other;

                    break;
                }
            }
            if (null === $key) {
                $keys[$type][] = $key = $k;
            }
            $g = &$groups["{$type}:{$key}"];
            $g['printed'][$printed] = ($g['printed'][$printed] ?? 0) + 1;
            $g['items'][$item] = true;
            unset($g);
        }
        $out = [];
        foreach ($groups as $id => $g) {
            $forms = $g['printed'];
            // Display name: the form printed most often, preferring one not in capitals, then the longer.
            uksort($forms, fn ($a, $b) => [mb_strtoupper($a) === $a, -$forms[$a], -mb_strlen($a)] <=> [mb_strtoupper($b) === $b, -$forms[$b], -mb_strlen($b)]);
            $variants = array_map('strval', array_keys($g['printed']));
            sort($variants);
            $out[] = ['id' => (string) $id, 'type' => explode(':', (string) $id, 2)[0], 'name' => (string) array_key_first($forms),
                'variants' => $variants, 'items' => array_map('intval', array_keys($g['items']))];
        }
        usort($out, fn ($a, $b) => count($b['items']) <=> count($a['items']) ?: strcmp($a['name'], $b['name']));

        return $out;
    }

    /** The answer JSON inside a model reply (which may wrap it in prose or a code fence). */
    public static function parseAnswer(string $reply): ?array
    {
        $start = strpos($reply, '{');
        $end = strrpos($reply, '}');
        if (false === $start || false === $end || $end < $start) {
            return null;
        }
        $data = json_decode(substr($reply, $start, $end - $start + 1), true);

        return is_array($data) ? $data : null;
    }

    private static function squash(string $s): string
    {
        $t = function_exists('transliterator_transliterate') ? (string) transliterator_transliterate('Any-Latin; Latin-ASCII', $s) : $s;

        return (string) preg_replace('/[^a-z0-9]/', '', strtolower($t));
    }

    /** Similarity as difflib's ratio: 2 x matching characters / total length. */
    private static function ratio(string $a, string $b): float
    {
        similar_text($a, $b, $pct);

        return $pct / 100;
    }

    private function extract(string $text): ?array
    {
        if (null !== $this->extractor) {
            return ($this->extractor)($text);
        }
        $model = (string) (DB::table('ahg_ai_settings')->where('feature', 'ner')->where('setting_key', 'grounded_model')->value('setting_value') ?: self::DEFAULT_MODEL);
        $prompt = 'List the people, places and organisations (including military units and newspapers) named in this text. '
            . 'Copy each name exactly as it is printed; do not expand, correct, translate or combine names. '
            . "Reply only with JSON: {\"people\":[],\"places\":[],\"organisations\":[]}.\n\nText:\n" . mb_substr($text, 0, 12000);
        $r = \AtomFramework\Services\AI\AiGatewayClient::fromSettings()->chat(
            [['role' => 'user', 'content' => $prompt]],
            ['model' => $model, 'temperature' => 0, 'think' => false, 'timeout' => 180]
        );

        return $r['success'] ? self::parseAnswer((string) $r['text']) : null;
    }
}
