<?php

/**
 * GazetteerService - check printed place names against an offline gazetteer
 * and list them for a person to confirm (atom-ahg-plugins#196, the PSIS twin of
 * heratio#1524).
 *
 *   load()   reads a gazetteer dump from disk - a GeoNames country file such as
 *            ZA.txt or ZA.zip (CC BY 4.0), or any file in that tab-separated
 *            shape - into ahg_gazetteer_place. Nothing is fetched from the web.
 *   check()  looks each place up by its squashed spelling (case, spaces,
 *            hyphens and apostrophes ignored, plus the period spelling Zw-/Sw-:
 *            "Zwartkop" = Swartkop) in that gazetteer, then in the places the
 *            catalogue already holds (place access points; the source column
 *            says which, since those can carry OCR slips). A name not found is
 *            retried without generic words ("Frere Camp" as Frere), then
 *            compared with similar spellings: 85% alike or more is a possible
 *            misspelling.
 *
 * The result is a review list. Records and transcripts are never changed; a
 * reviewer's decision is kept in ahg_ai_place_review.
 */

namespace AhgAIPlugin\Services;

use Illuminate\Database\Capsule\Manager as DB;

class GazetteerService
{
    public const TABLE = 'ahg_gazetteer_place';
    public const REVIEW_TABLE = 'ahg_ai_place_review';
    public const DECISIONS = ['confirmed', 'corrected', 'not_a_place', 'unsure'];

    /** Place access points (base AtoM taxonomy id). */
    private const PLACE_TAXONOMY = 42;

    /** GeoNames feature class => a word a reviewer understands. */
    private const FEATURE = ['P' => 'town', 'H' => 'water', 'T' => 'hill/mountain', 'S' => 'farm/building',
        'L' => 'area', 'A' => 'district', 'R' => 'road', 'V' => 'veld'];

    private const GENERIC = '/\b(camp|station|river|hill|mountain|drift|spruit|kop|kopje|farm|nek|pass|bridge|junction|road|bay|port|fort|town)\b/i';

    /** @var null|array<string, array{0: string, 1: string, 2: string, 3: string}> catalogue key => [name, feature, country, source] */
    private ?array $catalogue = null;

    private ?bool $hasGazetteer;

    /**
     * @param null|array<string, array{0: string, 1: string, 2: string, 3: string}> $catalogue preset catalogue places (check script)
     * @param null|bool                                                             $gazetteer false: do not read ahg_gazetteer_place (check script)
     */
    public function __construct(?array $catalogue = null, ?bool $gazetteer = null)
    {
        $this->catalogue = $catalogue;
        $this->hasGazetteer = $gazetteer;
    }

    /** The spelling-insensitive key both sides are compared on. */
    public static function key(string $name): string
    {
        $k = function_exists('transliterator_transliterate') ? (string) transliterator_transliterate('Any-Latin; Latin-ASCII', $name) : $name;
        $k = strtolower($k);
        $k = (string) preg_replace("/'s\\b/", '', $k);
        $k = (string) preg_replace('/[^a-z]/', '', $k);

        return (string) preg_replace('/^zw/', 'sw', $k);
    }

    /**
     * Rows for one GeoNames line (id, name, ASCII name, alternate names,
     * latitude, longitude, feature class, feature code, country): one per
     * distinct spelling. Empty for a line that is not a place.
     *
     * @return list<array<string, mixed>>
     */
    public static function rowsFor(string $line, string $source): array
    {
        $r = explode("\t", rtrim($line, "\r\n"));
        if (count($r) < 9 || !ctype_digit($r[0])) {
            return [];
        }
        $names = array_unique(array_filter(array_map('trim', array_merge([$r[1], $r[2]], explode(',', $r[3])))));
        $seen = [];
        $out = [];
        foreach ($names as $n) {
            $k = self::key($n);
            if (strlen($k) < 4 || isset($seen[$k])) {
                continue;
            }
            $seen[$k] = true;
            $out[] = ['source' => $source, 'source_id' => $r[0], 'name' => mb_substr($r[1], 0, 255), 'name_key' => substr($k, 0, 191),
                'feature_class' => '' !== $r[6] ? substr($r[6], 0, 10) : null, 'feature_code' => '' !== $r[7] ? substr($r[7], 0, 10) : null,
                'country_code' => '' !== $r[8] ? substr($r[8], 0, 10) : null,
                'latitude' => is_numeric($r[4]) ? $r[4] : null, 'longitude' => is_numeric($r[5]) ? $r[5] : null];
        }

        return $out;
    }

    /**
     * Load a gazetteer dump. A .zip is read for the .txt files inside it.
     * Re-loading a file adds nothing new.
     *
     * @return int spellings added
     */
    public function load(string $path, string $source = 'geonames', ?string $originalName = null): int
    {
        $source = substr(preg_replace('/[^a-z0-9_-]/i', '', $source) ?: 'geonames', 0, 30);
        $batch = [];
        $added = 0;
        foreach ($this->lines($path, $originalName ?? $path) as $line) {
            foreach (self::rowsFor($line, $source) as $row) {
                $batch[] = $row;
            }
            if (count($batch) >= 1000) {
                $added += DB::table(self::TABLE)->insertOrIgnore($batch);
                $batch = [];
            }
        }
        if ($batch) {
            $added += DB::table(self::TABLE)->insertOrIgnore($batch);
        }

        return $added;
    }

    /**
     * The review list for a set of places, with any decision already made.
     *
     * @param list<array{name: string, variants: list<string>, items: list<int>}> $places
     *
     * @return list<array{key: string, status: string, name: string, variants: string, items: int, item_ids: list<int>, match: string, feature: string, country: string, source: string}>
     */
    public function check(array $places): array
    {
        $rows = [];
        foreach ($places as $p) {
            $forms = $p['variants'] ?: [$p['name']];
            usort($forms, fn ($a, $b) => mb_strlen($a) <=> mb_strlen($b));
            $hit = null;
            foreach ($forms as $v) {
                if ($hit = $this->exact(self::key($v))) {
                    break;
                }
            }
            $status = 'found';
            if (!$hit) {
                $core = self::key((string) preg_replace(self::GENERIC, '', $p['name']));
                if (strlen($core) >= 4 && ($hit = $this->exact($core))) {
                    $hit[1] .= ' (by name part)';
                }
            }
            $score = null;
            if (!$hit) {
                [$score, $hit] = $this->nearest(self::key($p['name']));
                $status = $hit ? 'possible misspelling' : 'not in gazetteer';
                $score = $hit ? $score : null;
            }
            $hit ??= ['', '', '', ''];
            $rows[] = ['key' => self::key($p['name']), 'status' => $status, 'score' => $score, 'name' => $p['name'], 'variants' => implode('; ', $p['variants']),
                'items' => count($p['items']), 'item_ids' => $p['items'], 'match' => $hit[0], 'feature' => $hit[1], 'country' => $hit[2], 'source' => $hit[3]];
        }
        $order = ['possible misspelling' => 0, 'not in gazetteer' => 1, 'found' => 2];
        usort($rows, fn ($a, $b) => $order[$a['status']] <=> $order[$b['status']] ?: $b['items'] <=> $a['items'] ?: strcmp($a['name'], $b['name']));

        return $rows;
    }

    /** @return array<string, object> name_key => review row */
    public static function decisions(array $keys): array
    {
        if (!$keys || !DB::schema()->hasTable(self::REVIEW_TABLE)) {
            return [];
        }
        $out = [];
        foreach (array_chunk(array_values(array_unique($keys)), 1000) as $chunk) {
            foreach (DB::table(self::REVIEW_TABLE)->whereIn('name_key', $chunk)->get() as $r) {
                $out[(string) $r->name_key] = $r;
            }
        }

        return $out;
    }

    public static function decide(string $printed, string $decision, ?string $correctForm, ?string $gazetteerName, ?int $userId): void
    {
        if (!in_array($decision, self::DECISIONS, true)) {
            throw new \InvalidArgumentException('Unknown decision.');
        }
        $key = self::key($printed);
        if (strlen($key) < 1) {
            throw new \InvalidArgumentException('No place name.');
        }
        $correctForm = 'corrected' === $decision ? trim((string) $correctForm) : null;
        if ('corrected' === $decision && '' === $correctForm) {
            throw new \InvalidArgumentException('Give the correct form.');
        }
        DB::table(self::REVIEW_TABLE)->updateOrInsert(['name_key' => substr($key, 0, 191)], [
            'printed_name' => mb_substr($printed, 0, 255), 'decision' => $decision,
            'correct_form' => null === $correctForm ? null : mb_substr($correctForm, 0, 255),
            'gazetteer_name' => $gazetteerName ? mb_substr($gazetteerName, 0, 255) : null,
            'reviewed_by' => $userId, 'reviewed_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** The review list as CSV, with the decisions made so far. */
    public static function writeCsv($fp, array $rows, array $decisions): void
    {
        fputcsv($fp, ['status', 'printed name', 'all printed forms', 'items', 'gazetteer name', 'feature', 'country', 'source', 'decision', 'correct form']);
        foreach ($rows as $r) {
            $d = $decisions[$r['key']] ?? null;
            fputcsv($fp, [$r['status'] . (null !== $r['score'] ? sprintf(' (%.2f)', $r['score']) : ''), $r['name'], $r['variants'], $r['items'],
                $r['match'], $r['feature'], $r['country'], $r['source'], $d->decision ?? '', $d->correct_form ?? '']);
        }
    }

    public static function count(): int
    {
        return DB::schema()->hasTable(self::TABLE) ? (int) DB::table(self::TABLE)->count() : 0;
    }

    /** @return null|array{0: string, 1: string, 2: string, 3: string} [name, feature, country, source] */
    private function exact(string $key): ?array
    {
        if (strlen($key) < 4) {
            return null;
        }
        // The gazetteer first: catalogue places can carry the same OCR slips.
        $g = $this->hasGazetteer()
            ? DB::table(self::TABLE)->where('name_key', $key)->orderByRaw("feature_class = 'P' desc")->orderBy('id')->first()
            : null;

        return $g ? $this->row($g) : ($this->catalogue()[$key] ?? null);
    }

    /** @return array{0: float, 1: ?array} the closest spelling at 85% alike or more */
    private function nearest(string $key): array
    {
        $best = [0.0, null];
        if (strlen($key) < 4) {
            return $best;
        }
        $consider = function (string $other, callable $hit) use ($key, &$best) {
            similar_text($key, $other, $pct);
            if ($pct / 100 >= 0.85 && $pct / 100 > $best[0]) {
                $best = [round($pct / 100, 2), $hit()];
            }
        };
        $len = strlen($key);
        foreach ($this->catalogue() as $k => $c) {
            if (0 === strncmp((string) $k, $key, 2) && abs(strlen((string) $k) - $len) <= 2) {
                $consider((string) $k, fn () => $c);
            }
        }
        if ($this->hasGazetteer()) {
            $cands = DB::table(self::TABLE)->where('name_key', 'like', substr($key, 0, 2) . '%')
                ->whereRaw('CHAR_LENGTH(name_key) BETWEEN ? AND ?', [$len - 2, $len + 2])->limit(5000)->get();
            foreach ($cands as $g) {
                $consider((string) $g->name_key, fn () => $this->row($g));
            }
        }

        return $best;
    }

    private function hasGazetteer(): bool
    {
        return $this->hasGazetteer ??= self::count() > 0;
    }

    private function row(object $g): array
    {
        return [(string) $g->name, self::FEATURE[$g->feature_class] ?? (string) $g->feature_class, (string) $g->country_code, (string) $g->source];
    }

    /** Places the catalogue already holds: place access points. */
    private function catalogue(): array
    {
        if (null !== $this->catalogue) {
            return $this->catalogue;
        }
        $this->catalogue = [];
        foreach (DB::table('term_i18n as ti')->join('term as t', 't.id', '=', 'ti.id')->where('t.taxonomy_id', self::PLACE_TAXONOMY)
            ->whereNotNull('ti.name')->distinct()->pluck('ti.name') as $n) {
            $k = self::key((string) $n);
            if (strlen($k) >= 4) {
                $this->catalogue[$k] ??= [(string) $n, 'catalogue place', '', 'place access point'];
            }
        }

        return $this->catalogue;
    }

    /** @return iterable<string> */
    private function lines(string $path, string $name): iterable
    {
        if (str_ends_with(strtolower($name), '.zip')) {
            $zip = new \ZipArchive();
            if (true !== $zip->open($path)) {
                throw new \RuntimeException('Cannot open the zip file.');
            }
            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $entry = (string) $zip->getNameIndex($i);
                if (str_ends_with(strtolower($entry), '.txt') && !str_contains(strtolower($entry), 'readme')) {
                    $fp = $zip->getStream($entry);
                    while ($fp && false !== ($line = fgets($fp))) {
                        yield $line;
                    }
                }
            }
            $zip->close();

            return;
        }
        $fp = fopen($path, 'r');
        if (!$fp) {
            throw new \RuntimeException('Cannot read the file.');
        }
        while (false !== ($line = fgets($fp))) {
            yield $line;
        }
        fclose($fp);
    }
}
