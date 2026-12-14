<?php

declare(strict_types=1);

namespace AhgSiteRecordPlugin\Services;

/**
 * Turns protected site names into site codes, in text, in web addresses and in
 * search words. Pure PHP over arrays: no database and no framework, so it can be
 * tested on its own (tests/SiteNameIndexTest.php). SiteNameGuard feeds it.
 *
 * The code is the identifier on the site's authority record. A site without one,
 * or a name that sites with different codes share, becomes WITHHELD: better no label
 * than a wrong one. A duplicate record without a code does not count.
 */
class SiteNameIndex
{
    public const WITHHELD = 'Site name withheld';

    /** Replaces a search that would find a site by its name. One word, so it matches nothing. */
    public const NO_MATCH = 'sitenamewithheld';

    /** Site names that are no name at all. */
    private const NOT_A_NAME = ['unknown', 'unknown site', 'site', 'rock art', 'art gallery', 'main site'];

    /**
     * Ordinary words that also occur in site names. They stay searchable, and a
     * name made of nothing else is only masked when it is a full site name.
     */
    private const ORDINARY = 'animal animals antelope ape archaeology archer area arrow art baboon baboons bat battle bay bead beads bee bees big bird birds black blue boat bow bridge bright brown buffalo bull bush camel camp canyon cape cat cattle cave caves cheetah child children church circle circus city cliff coast cow creek crocodile crossing dam dance dancer dancers deer desert dog dogs donkey dot dots drift drum eagle east ecological eland elephant elephants engraved engraving engravings extension falls farm female fig figure figures finger fire fish flat forest game garden gate gemsbok geometric giraffe goat gorge grave great green grid group hand hands handprint hare hartebeest headland healer herd hill hills hippo hippopotamus historic historical hole homestead horse horses house human hunt hunter hunters hyena island jackal kid king kloof klein koppie kraal krans krantz kudu lake large late left leopard line lines lion lions little lizard location long lone lost lower main male man men middle mission monkey mountain mountains museum national nature nek north old orange ostrich other outcrop owl painted painting paintings panel park pass path people pig plain plains point pool private quarry ranch rain red reserve rhebok rhino rhinoceros ridge right river road rock rocks rooi round sand school sea settlement shaman sheep shelter shelters ship site sites small snake south spring springbok square star state stone stones stream swimming the tortoise track trail trance tree turtle upper valley village wagon wall warrior warthog water waterfall west white wildebeest woman women yellow young zebra';

    /** lower-case name => replacement */
    private array $names = [];
    /** first word of a name => [[lower-case needle, offset of that word in it, replacement], ...], longest first */
    private array $byWord = [];
    /** real slug => public slug, and back */
    private array $slugs = [];
    private array $publicSlugs = [];
    /** words that identify a site */
    private array $words = [];
    private array $ordinary = [];
    /** words that also occur in ordinary terms and people's names here */
    private array $known = [];

    /**
     * @param array $sites      [['id', 'name', 'code', 'slug', 'other' => [names]], ...]
     * @param array $terms      terms and people that may carry a site's name [['id', 'name', 'slug'], ...]
     * @param array $vocabulary other names on the site (terms, people) that are no site names
     * @param array $allowed    names the institution publishes anyway, such as a town
     */
    public static function build(array $sites, array $terms, array $vocabulary, array $allowed = []): self
    {
        $english = self::english();
        $x = new self();
        $codes = $count = $raw = $spaced = [];
        foreach ($sites as $s) {
            $k = self::key((string) $s['name']);
            $count[$k][(int) $s['id']] = true; // per site: one row per language
            $raw[$k][] = strtolower(trim((string) $s['name']));
            if ('' !== $code = trim((string) preg_replace('/\s+/', ' ', (string) $s['code']))) {
                $codes[$k][$code] = true;
            }
        }

        $other = $known = [];
        foreach ($vocabulary as $v) {
            $k = self::key((string) $v);
            if (!isset($count[$k])) {
                $other[$k] = true;
                foreach (self::tokens($k) as $t) {
                    $known[$t] = true;
                }
            }
        }
        $public = array_fill_keys(array_map(self::key(...), $allowed), true);
        foreach (array_merge(explode(' ', self::ORDINARY), self::tokens(implode(' ', array_keys($public)))) as $w) {
            $x->ordinary[trim($w)] = true;
        }

        foreach (array_keys($count) as $k) {
            $k = (string) $k;
            if ('' === $k || in_array($k, self::NOT_A_NAME, true) || isset($public[$k])) {
                continue;
            }
            $spaced[$k] = $raw[$k];
            $x->names[$k] = 1 === count($codes[$k] ?? []) ? (string) array_key_first($codes[$k]) : self::WITHHELD;
        }

        foreach ($sites as $s) {
            $k = self::key((string) $s['name']);
            $label = $x->names[$k] ?? null;
            if (null !== $label) {
                // "Lonyana Rock I" also hides "Lonyana Rock", which may stand for several sites
                $base = trim((string) preg_replace('/[\s,-]+(?:[ivxlc]+|\d+)[a-z]?(?:\s+\d+)?$/', '', $k));
                if ($base !== $k && count(self::tokens($base)) > 1 && $x->distinct($base, $other)) {
                    $x->names[$base] ??= self::WITHHELD;
                }
            }
            foreach ($s['other'] ?? [] as $o) {
                $o = self::key((string) $o);
                if (isset($english[$o]) || isset($known[$o]) || isset($public[$o])) {
                    continue; // on its own "Beacon" is a word and "Christina" a person, not a site
                }
                // Map sheet references count as names here: they locate a site
                if (preg_match('/^\d{4}[a-d]{1,2}\d*$/', $o) || $x->distinct($o, $other)) {
                    $x->names[$o] ??= $label ?? self::WITHHELD;
                }
            }
            if (null === $label) {
                continue; // a published name may show in its address too
            }
            $x->addSlug((string) $s['slug'], '' !== trim((string) $s['code']) ? (string) $s['code'] : 'withheld-'.$s['id'], (int) $s['id']);
        }

        foreach ($terms as $t) {
            $k = self::key((string) $t['name']);
            if (isset($x->names[$k])) {
                $label = $x->names[$k];
                $x->addSlug((string) $t['slug'], (self::WITHHELD === $label ? 'withheld-'.$t['id'] : $label).'-place', (int) $t['id']);
            }
        }

        foreach ($x->names as $name => $label) {
            $name = (string) $name;
            foreach (self::tokens($name) as $t) {
                if (strlen($t) > 3 && !isset($known[$t]) && !isset($x->ordinary[$t]) && !isset($english[$t]) && !ctype_digit($t) && !preg_match('/^[ivxlc]+$/', $t)) {
                    $x->words[$t] = true;
                }
            }
            $forms = [];
            foreach (array_unique([$name, ...($spaced[$name] ?? [])]) as $form) { // as stored, double spaces included
                array_push($forms, $form, strtolower(htmlspecialchars($form, ENT_QUOTES, 'UTF-8')), strtolower(trim((string) json_encode($form), '"')));
            }
            foreach (array_unique($forms) as $form) {
                if (preg_match('/[\p{L}\p{N}]+/u', $form, $m, PREG_OFFSET_CAPTURE)) {
                    $x->byWord[$m[0][0]][] = [$form, $m[0][1], $label];
                }
            }
        }
        foreach ($x->byWord as &$list) {
            usort($list, static fn ($a, $b) => strlen($b[0]) <=> strlen($a[0]));
        }
        unset($list);
        $x->known = $known;

        return $x;
    }

    public function isEmpty(): bool
    {
        return [] === $this->names;
    }

    /** Site names and their web addresses replaced, everything else byte for byte the same. */
    public function mask(string $content): string
    {
        if ('' === $content || $this->isEmpty()) {
            return $content;
        }
        $out = preg_replace_callback(
            '~(?<=[/"\'=]|%2F|%2f)[a-z0-9][a-z0-9_-]*(?=["\'?/;#&<%\s\\\\.]|$)~',
            fn ($m) => $this->slugs[$m[0]] ?? $m[0],
            $content
        );
        $content = $out ?? $content;

        $result = '';
        foreach (self::chunks($content) as $chunk) {
            $result .= $this->maskNames($chunk);
        }

        return $result;
    }

    /** List items, table rows and JSON entries that hold a site name, removed. */
    public function dropEntries(string $html): string
    {
        if (is_array($data = json_decode($html, true))) {
            $hit = fn ($v) => $this->mask($j = (string) json_encode($v, JSON_UNESCAPED_UNICODE)) !== $j;
            $drop = static function (array $a) use (&$drop, $hit): array {
                if (array_is_list($a)) {
                    return array_values(array_filter($a, static fn ($v) => !$hit($v)));
                }

                return array_map(static fn ($v) => is_array($v) ? $drop($v) : $v, $a);
            };

            return $hit($data) ? (string) json_encode($drop($data)) : $html;
        }

        return (string) preg_replace_callback(
            '~<(li|tr)\b(?:(?!<\1\b).)*?</\1>~is',
            fn ($m) => $this->mask($m[0]) === $m[0] ? $m[0] : '',
            $html
        );
    }

    private function maskNames(string $s): string
    {
        $low = strtolower($s);
        $utf8 = preg_match('//u', $s) ? 'u' : '';
        if (!preg_match_all($utf8 ? '/[\p{L}\p{N}]+/u' : '/[A-Za-z0-9\x80-\xff]+/', $low, $m, PREG_OFFSET_CAPTURE)) {
            return $s;
        }
        $out = '';
        $done = 0;
        foreach ($m[0] as [$word, $at]) {
            if ($at < $done || !isset($this->byWord[$word])) {
                continue;
            }
            foreach ($this->byWord[$word] as [$needle, $lead, $label]) {
                $from = $at - $lead;
                $len = strlen($needle);
                if ($from < $done || 0 !== substr_compare($low, $needle, $from, $len)) {
                    continue;
                }
                // Whole names only, and written as a name: "aardvark rock" in a sentence stays
                $first = $s[$at];
                if (preg_match('/^[\p{L}\p{N}]/'.$utf8, substr($s, $from + $len, 4)) || ($first >= 'a' && $first <= 'z')) {
                    continue;
                }
                $out .= substr($s, $done, $from - $done).$label;
                $done = $from + $len;
                break;
            }
        }

        return $out.substr($s, $done);
    }

    /** Split long content at tags or line ends, to keep the word list small. */
    private static function chunks(string $s): iterable
    {
        $size = 262144;
        for ($at = 0, $n = strlen($s); $at < $n; $at = $end) {
            $end = min($n, $at + $size);
            if ($end < $n) {
                $cut = max((int) strrpos(substr($s, $at, $size), '<'), (int) strrpos(substr($s, $at, $size), "\n"));
                $end = $cut > 0 ? $at + $cut : $end;
            }
            yield substr($s, $at, $end - $at);
        }
    }

    /** A path or a form value with public slugs turned back into real ones. */
    public function decode(string $path): string
    {
        if (!str_contains($path, 'site-')) {
            return $path;
        }

        return (string) preg_replace_callback(
            '~(?<![a-z0-9_-])site-[a-z0-9-]+~',
            fn ($m) => $this->publicSlugs[$m[0]] ?? $m[0],
            $path
        );
    }

    /** Whether a requested path names a site by its real slug. */
    public function pathNamesSite(string $path): bool
    {
        foreach (preg_split('~[/;]~', rawurldecode($path)) ?: [] as $part) {
            if ('' !== $part && isset($this->slugs[strtolower($part)])) {
                return true;
            }
        }

        return false;
    }

    /**
     * A search text that can be run for a reader who may not see site names.
     *
     * @param bool $completes the search finishes words (a suggestion list), so the start of a name counts
     */
    public function cleanSearch(string $text, bool $completes = false): string
    {
        if ('' === trim($text) || $this->isEmpty()) {
            return $text;
        }
        $key = self::key($text);
        $plain = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $key));
        foreach (preg_split('/\s+/', $plain) ?: [] as $first) {
            foreach ($this->byWord[$first] ?? [] as [$needle]) {
                $needle = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $needle));
                if (str_contains(' '.$plain.' ', ' '.$needle.' ')) {
                    return self::NO_MATCH;
                }
            }
        }
        foreach (self::tokens($plain) as $t) {
            if (strlen($t) > 2 && !isset($this->ordinary[$t]) && !isset($this->known[$t]) && $this->pointsAtSite($t, $completes) && !isset(self::english()[$t])) {
                return self::NO_MATCH;
            }
        }

        // No wildcards, fuzzy matches or regular expressions around the check
        return str_replace(['*', '?', '~', '\\'], ' ', $text);
    }

    /** The word itself, its singular or plural, most of it, or (for suggestions) its start. */
    private function pointsAtSite(string $t, bool $completes): bool
    {
        if (isset($this->words[$t]) || isset($this->words[$t.'s']) || isset($this->words[rtrim($t, 's')])) {
            return true;
        }
        $n = strlen($t);
        if ($completes || $n > 4) {
            foreach ($this->words as $word => $_) {
                $word = (string) $word;
                if ($completes ? str_starts_with($word, $t) : ($n >= 0.7 * strlen($word) && str_contains($word, $t))) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function english(): array
    {
        static $words = null;

        return $words ??= array_flip(file(__DIR__.'/../../data/english-words.txt', FILE_IGNORE_NEW_LINES) ?: []);
    }

    public function stats(): array
    {
        return ['names' => count($this->names), 'addresses' => count($this->slugs), 'search words' => count($this->words)];
    }

    private function distinct(string $name, array $other): bool
    {
        if (strlen($name) < 5 || isset($other[$name]) || in_array($name, self::NOT_A_NAME, true)) {
            return false;
        }
        foreach (self::tokens($name) as $t) {
            if (strlen($t) > 2 && !isset($this->ordinary[$t]) && !ctype_digit($t) && !preg_match('/^[ivxlc]+$/', $t)) {
                return true;
            }
        }

        return false;
    }

    private function addSlug(string $real, string $public, int $id): void
    {
        if ('' === $real || isset($this->slugs[$real])) {
            return;
        }
        $public = 'site-'.trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($public)), '-');
        if (isset($this->publicSlugs[$public])) {
            $public .= '-'.$id;
        }
        $this->slugs[$real] = $public;
        $this->publicSlugs[$public] = $real;
    }

    /** ASCII lower case only, so offsets in the original text stay valid. */
    private static function key(string $s): string
    {
        return strtolower(trim((string) preg_replace('/\s+/', ' ', $s)));
    }

    private static function tokens(string $s): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', $s, $m);

        return $m[0];
    }
}
