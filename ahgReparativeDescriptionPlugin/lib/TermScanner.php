<?php

namespace AhgReparative;

/**
 * Finds listed terms in a piece of text. Pure PHP, no database, no AI.
 *
 * A term matches as a whole word or phrase, case-insensitively, with any run
 * of spaces inside a phrase allowed to vary. A trailing * matches word
 * endings ("handicap*" finds "handicapped"). Nothing else is a pattern: there
 * is no regular expression input, so an administrator's entry cannot hang the
 * scan.
 *
 * A match is exempt, and not reported, when the text is quoting or naming it
 * rather than using it:
 *  - inside quotation marks ("...", “...”, ‘...’, «...»), as in a quoted
 *    historical title or inscription;
 *  - followed by [sic];
 *  - preceded in the same sentence by "formerly known as", "formerly called",
 *    "then called" or "originally titled".
 */
final class TermScanner
{
    private const CONTEXT = 60;

    private const LEAD_INS = '/(formerly\s+known\s+as|formerly\s+called|then\s+called|originally\s+titled)[^.;:!?]*$/iu';

    /**
     * @param array<int, array{id:int, term:string}> $terms
     *
     * @return array<int, array{term_id:int, matched:string, offset:int, context:string}>
     */
    public function scan(string $text, array $terms): array
    {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ('' === trim($text)) {
            return [];
        }

        $quoted = $this->quotedSpans($text);
        $matches = [];

        foreach ($terms as $term) {
            $regex = self::toRegex((string) $term['term']);
            if (null === $regex || !preg_match_all($regex, $text, $found, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            foreach ($found[0] as [$matched, $offset]) {
                if ($this->isExempt($text, $offset, strlen($matched), $quoted)) {
                    continue;
                }
                $matches[] = [
                    'term_id' => (int) $term['id'],
                    'matched' => $matched,
                    'offset' => $offset,
                    'context' => $this->context($text, $offset, strlen($matched)),
                ];
            }
        }

        usort($matches, static fn ($a, $b) => $a['offset'] <=> $b['offset']);

        return $matches;
    }

    /** The regex for one list entry, or null for an empty one. */
    public static function toRegex(string $term): ?string
    {
        $term = trim(preg_replace('/\s+/u', ' ', $term));
        $stem = str_ends_with($term, '*');
        $term = rtrim($term, '*');
        if ('' === $term) {
            return null;
        }

        $body = implode('\s+', array_map(static fn ($w) => preg_quote($w, '/'), explode(' ', $term)));

        return '/(?<![\p{L}\p{N}])'.$body.($stem ? '[\p{L}\p{N}]*' : '(?![\p{L}\p{N}])').'/iu';
    }

    /** Byte spans that sit inside quotation marks. */
    private function quotedSpans(string $text): array
    {
        $spans = [];
        // Straight double quotes pair up; curly and guillemet pairs are explicit.
        foreach (['/"[^"]{1,300}"/u', '/“[^”]{1,300}”/u', '/‘[^’]{1,300}’/u', '/«[^»]{1,300}»/u', "/(?<![\\p{L}])'[^']{1,300}'(?![\\p{L}])/u"] as $re) {
            if (preg_match_all($re, $text, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[0] as [$s, $o]) {
                    $spans[] = [$o, $o + strlen($s)];
                }
            }
        }

        return $spans;
    }

    private function isExempt(string $text, int $offset, int $length, array $quoted): bool
    {
        foreach ($quoted as [$start, $end]) {
            if ($offset > $start && $offset + $length < $end) {
                return true;
            }
        }

        if (preg_match('/^\W{0,3}\[sic\]/iu', substr($text, $offset + $length, 12))) {
            return true;
        }

        $before = substr($text, max(0, $offset - 120), min($offset, 120));

        return 1 === preg_match(self::LEAD_INS, $before);
    }

    private function context(string $text, int $offset, int $length): string
    {
        $start = max(0, $offset - self::CONTEXT);
        $snippet = substr($text, $start, $length + 2 * self::CONTEXT);
        // Do not cut a multibyte character in half at either end.
        $snippet = mb_convert_encoding($snippet, 'UTF-8', 'UTF-8');

        return ($start > 0 ? '...' : '').trim($snippet).($start + $length + 2 * self::CONTEXT < strlen($text) ? '...' : '');
    }
}
