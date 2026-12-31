<?php

/**
 * Explainable ranking (#292): turns an Elasticsearch explanation for one hit
 * into plain words - which fields matched which words, the weight (boost) each
 * field carries in the query, and how many score points each field gave.
 * Pure: no database or search engine, so tests/rank-explain-check.php runs it.
 */
class RankExplanation
{
    /** Field path patterns to the words a cataloguer uses. */
    private const LABELS = [
        '~^i18n\.[a-z_]+\.title$~' => 'Title',
        '~^i18n\.[a-z_]+\.alternateTitle$~' => 'Alternative title',
        '~^i18n\.[a-z_]+\.scopeAndContent$~' => 'Scope and content',
        '~^i18n\.[a-z_]+\.extentAndMedium$~' => 'Extent and medium',
        '~^i18n\.[a-z_]+\.archivalHistory$~' => 'Archival history',
        '~^identifier$~' => 'Identifier',
        '~^referenceCode$~' => 'Reference code',
        '~^creators\.~' => 'Creator',
        '~^names\.~' => 'Name access point',
        '~^subjects\.~' => 'Subject access point',
        '~^places\.~' => 'Place access point',
        '~^genres\.~' => 'Genre access point',
    ];

    public static function label(string $field): string
    {
        foreach (self::LABELS as $re => $label) {
            if (preg_match($re, $field)) {
                return $label;
            }
        }

        return $field;
    }

    /**
     * @param string[] $fields query fields as written in the query, e.g. 'i18n.en.title^3'
     *
     * @return array<string,float> field => weight (1 when no ^)
     */
    public static function weights(array $fields): array
    {
        $out = [];
        foreach ($fields as $f) {
            $parts = explode('^', $f, 2);
            $out[$parts[0]] = isset($parts[1]) ? (float) $parts[1] : 1.0;
        }

        return $out;
    }

    /**
     * @param array               $explanation the hit's _explanation
     * @param array<string,float> $weights     from weights()
     *
     * @return array{total: float, fields: list<array{field: string, label: string, weight: float, words: string[], points: float}>}
     */
    public static function summarise(array $explanation, array $weights): array
    {
        $byField = [];
        self::walk($explanation, $byField);
        $fields = [];
        foreach ($byField as $field => $row) {
            $fields[] = [
                'field' => $field,
                'label' => self::label($field),
                'weight' => $weights[$field] ?? 1.0,
                'words' => array_values(array_unique($row['words'])),
                'points' => round($row['points'], 3),
            ];
        }
        usort($fields, static fn ($a, $b) => $b['points'] <=> $a['points']);

        return ['total' => round((float) ($explanation['value'] ?? 0), 3), 'fields' => $fields];
    }

    /**
     * Collect the term weights: "weight(i18n.en.title:boat in 12) [PerFieldSimilarity], result of:".
     * Under a "max of:" node only the best branch counts towards the score, so only
     * that branch's points are added; the other branches still list their words.
     */
    private static function walk(array $node, array &$byField, bool $counts = true): void
    {
        $desc = (string) ($node['description'] ?? '');
        if (preg_match('~^weight\(([^:\s]+):(.+?) in \d+\)~', $desc, $m)) {
            $field = $m[1];
            $byField[$field] = $byField[$field] ?? ['words' => [], 'points' => 0.0];
            // A phrase shows as "title:"egyptian boat"" - keep the words, drop the quotes.
            $byField[$field]['words'][] = trim($m[2], '"');
            if ($counts) {
                $byField[$field]['points'] += (float) ($node['value'] ?? 0);
            }

            return;
        }
        $details = $node['details'] ?? [];
        $best = null;
        if (0 === strpos($desc, 'max of:') || 0 === strpos($desc, 'max plus')) {
            foreach ($details as $i => $d) {
                if (null === $best || ($d['value'] ?? 0) > ($details[$best]['value'] ?? 0)) {
                    $best = $i;
                }
            }
        }
        foreach ($details as $i => $d) {
            self::walk($d, $byField, $counts && (null === $best || $i === $best));
        }
    }
}
