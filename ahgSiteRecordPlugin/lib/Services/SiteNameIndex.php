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

    /** Stands in for a district, town or farm. */
    public const PLACE_WITHHELD = 'Location withheld';

    /** Place terms that say there is no place; hiding these words would spoil ordinary pages. */
    private const NOT_A_PLACE = ['n/a', 'none', 'unknown', 'not applicable', 'not known', 'online', 'other', 'various'];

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
    /** real slug => public slug of hidden places; only replaced in paths, because "george" is also a word */
    private array $placeSlugs = [];
    /** lower-case names of hidden places, and the words that occur in no other name here */
    private array $places = [];
    private array $placeWords = [];
    /** false: a place is hidden only where it stands alone, not inside a sentence */
    private bool $placesInText = true;
    /** numbers of hidden places, as used in filter addresses */
    private array $placeIds = [];
    private array $ordinary = [];
    /** words that also occur in ordinary terms and people's names here */
    private array $known = [];

    /**
     * @param array $sites      [['id', 'name', 'code', 'slug', 'other' => [names]], ...]
     * @param array $terms      terms and people that may carry a site's name [['id', 'name', 'slug'], ...]
     * @param array $vocabulary other names on the site (terms, people) that are no site names
     * @param array $allowed    names the institution publishes anyway, such as a town
     * @param array $places     places to hide that are no sites [['id', 'name', 'slug'], ...]
     * @param array $people     names of people, subjects and so on: no places
     */
    public static function build(array $sites, array $terms, array $vocabulary, array $allowed = [], array $places = [], array $people = []): self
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
        $x->addPlaces($places, $people);
        foreach ($x->byWord as &$list) {
            usort($list, static fn ($a, $b) => strlen($b[0]) <=> strlen($a[0]));
        }
        unset($list);
        $x->known = $known;

        return $x;
    }

    /**
     * A name with a word of its own ("Clanwilliam") is hidden wherever it stands. One
     * that is also a person or a word ("George") is hidden only where it stands alone,
     * as it does in a list, a link or a table cell.
     */
    private function addPlaces(array $places, array $people): void
    {
        $other = $same = [];
        foreach ($people as $name) {
            $k = self::key((string) $name);
            $same[$k] = true;
            foreach (self::tokens($k) as $t) {
                $other[$t] = true;
            }
        }
        foreach ($places as $p) {
            $k = self::key((string) $p['name']);
            if ('' === $k || isset($this->names[$k]) || in_array($k, self::NOT_A_PLACE, true)) {
                continue;
            }
            $real = (string) ($p['slug'] ?? '');
            if ('' !== $real && !isset($this->slugs[$real]) && !isset($this->placeSlugs[$real])) {
                $public = 'site-withheld-'.$p['id'].'-place';
                $this->placeSlugs[$real] = $public;
                $this->publicSlugs[$public] = $real;
            }
            $this->placeIds[(int) $p['id']] = true;
            if (isset($this->places[$k])) {
                continue;
            }
            $this->places[$k] = true;
            if (isset($same[$k])) {
                continue; // also an institution or a subject: hidden only where it is used as a place, see maskPlaces()
            }
            $alone = true;
            foreach (self::tokens($k) as $t) {
                if (strlen($t) > 3 && !isset($other[$t]) && !isset($this->ordinary[$t]) && !isset(self::english()[$t]) && !ctype_digit($t)) {
                    $alone = false;
                    $this->placeWords[$t] = true;
                }
            }
            $form = [$k, strtolower(trim((string) $p['name'])), strtolower(htmlspecialchars($k, ENT_QUOTES, 'UTF-8')), strtolower(trim((string) json_encode($k), '"'))];
            foreach (array_unique($form) as $f) {
                if (preg_match('/[\p{L}\p{N}]+/u', $f, $m, PREG_OFFSET_CAPTURE)) {
                    $this->byWord[$m[0][0]][] = [$f, $m[0][1], self::PLACE_WITHHELD, $alone];
                }
            }
        }
    }

    public function isEmpty(): bool
    {
        return [] === $this->names && [] === $this->places;
    }

    /** Site names and their web addresses replaced, everything else byte for byte the same. */
    public function mask(string $content, bool $placesInText = true): string
    {
        $this->placesInText = $placesInText;
        if ('' === $content || $this->isEmpty()) {
            return $content;
        }
        $out = preg_replace_callback(
            '~(?<=[/"\'=]|%2F|%2f)[a-z0-9][a-z0-9_-]*(?=["\'?/;#&<%\s\\\\.]|$)~',
            fn ($m) => $this->slugs[$m[0]] ?? $m[0],
            $content
        );
        $content = $out ?? $content;
        if ([] !== $this->placeSlugs) {
            $content = preg_replace_callback(
                '~(?<=/|%2F|%2f)[a-z0-9][a-z0-9_-]*(?=["\'?;#&<\s\\\\]|$)~',
                fn ($m) => $this->placeSlugs[$m[0]] ?? $m[0],
                $content
            ) ?? $content;
        }
        $content = $this->maskPlaces($content);

        $result = '';
        foreach (self::chunks($content) as $chunk) {
            $result .= $this->maskNames($chunk);
        }

        return $this->dropWithheldPlaces($result);
    }

    /** The text of a link to a hidden place, of a filter on one, and of the field "Places". */
    private function maskPlaces(string $content): string
    {
        if ([] === $this->places || !str_contains($content, '<')) {
            return $content;
        }
        $content = preg_replace('~(<[a-z][^<>]*site-withheld-\d+-place[^<>]*>\s*)[^<>\s][^<>]*?(\s*<)~i', '$1'.self::PLACE_WITHHELD.'$2', $content) ?? $content;
        $content = preg_replace_callback(
            '~(<a\b[^<>]*[?&;]places?=(\d+)\b[^<>]*>\s*)([^<>\s][^<>]*?)(\s*<)~i',
            fn ($m) => isset($this->placeIds[(int) $m[2]]) && isset($this->places[self::key(html_entity_decode($m[3], ENT_QUOTES, 'UTF-8'))]) ? $m[1].self::PLACE_WITHHELD.$m[4] : $m[0],
            $content
        ) ?? $content;

        return preg_replace_callback(
            '~(>\s*Places\s*</h3>\s*<div[^<>]*>\s*)([^<>\s][^<>]*?)(\s*<)~i',
            fn ($m) => isset($this->places[self::key(html_entity_decode($m[2], ENT_QUOTES, 'UTF-8'))]) ? $m[1].self::PLACE_WITHHELD.$m[3] : $m[0],
            $content
        ) ?? $content;
    }

    /** Is this a site code, or the start of a part of one? */
    public function isCode(string $text): bool
    {
        $text = trim($text, " \t\"'");
        if (strlen($text) < 3) {
            return false;
        }
        foreach ($this->names as $label) {
            if (false !== stripos(' '.$label, ' '.$text)) {
                return true;
            }
        }

        return false;
    }

    /** A list entry, filter or table row that says no more than "Location withheld" goes. */
    private function dropWithheldPlaces(string $html): string
    {
        if ([] === $this->places || !str_contains($html, self::PLACE_WITHHELD) || !str_contains($html, '</')) {
            return $html;
        }

        return preg_replace_callback(
            '~<(li|tr|option|div)\b[^<>]*>(?:[^<]++|<(?!/?(?:li|tr|option|div)\b))*+</\1>~i',
            static fn ($m) => preg_match('/^'.self::PLACE_WITHHELD.'[\s\d(),]*$/', trim(html_entity_decode(strip_tags($m[0])))) ? '' : $m[0],
            $html
        ) ?? $html;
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
            foreach ($this->byWord[$word] as $entry) {
                [$needle, $lead, $label] = $entry;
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
                if (isset($entry[3]) && ($entry[3] || !$this->placesInText) && !self::standsAlone($s, $from, $from + $len)) {
                    continue;
                }
                $out .= substr($s, $done, $from - $done).$label;
                $done = $from + $len;
                break;
            }
        }

        return $out.substr($s, $done);
    }

    /** Nothing but a tag, a quote or a column separator on either side. */
    private static function standsAlone(string $s, int $from, int $to): bool
    {
        $before = substr(rtrim(substr($s, max(0, $from - 80), min($from, 80))), -1);
        $after = substr(ltrim(substr($s, $to, 80)), 0, 1);

        return ('' === $before || str_contains('>"|', $before)) && ('' === $after || str_contains('<"|\\', $after));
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
            $part = strtolower($part);
            if ('' !== $part && (isset($this->slugs[$part]) || isset($this->placeSlugs[$part]))) {
                return true;
            }
        }

        return false;
    }

    /**
     * A search text that can be run for a reader who may not see site names.
     *
     * @param bool $completes the search finishes words (a suggestion list), so the start of a name counts
     * @param bool $byName    a reader who already knows a site name may search by it; the results show the code
     */
    public function cleanSearch(string $text, bool $completes = false, bool $byName = false): string
    {
        if ('' === trim($text) || $this->isEmpty()) {
            return $text;
        }
        $key = self::key($text);
        $plain = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $key));
        // No wildcards, fuzzy matches or regular expressions around the check
        $safe = str_replace(['*', '?', '~', '\\'], ' ', $text);
        $byName = $byName && !$completes;
        $rest = ' '.$plain.' ';
        foreach (preg_split('/\s+/', $plain) ?: [] as $first) {
            foreach ($this->byWord[$first] ?? [] as $entry) {
                $needle = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $entry[0]));
                if (!str_contains($rest, ' '.$needle.' ')) {
                    continue;
                }
                if (!$byName) {
                    if ($entry[3] ?? false) {
                        continue; // "George" may be a person
                    }

                    return self::NO_MATCH;
                }
                if (!array_key_exists(3, $entry)) {
                    $rest = str_replace(' '.$needle.' ', '  ', $rest);
                }
            }
        }
        // A district or farm would show which codes lie there, so what is left may not name one
        foreach (self::tokens($rest) as $t) {
            if (isset($this->placeWords[$t])) {
                return self::NO_MATCH;
            }
        }
        if ($byName) {
            // Whole words only: part of a name finds nothing, as everywhere else in the search
            return $safe;
        }
        foreach (self::tokens($plain) as $t) {
            if (strlen($t) > 2 && !isset($this->ordinary[$t]) && !isset($this->known[$t]) && $this->pointsAtSite($t, $completes) && !isset(self::english()[$t])) {
                return self::NO_MATCH;
            }
        }

        return $safe;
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
        return ['places' => count($this->places), 'names' => count($this->names), 'addresses' => count($this->slugs), 'search words' => count($this->words)];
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
