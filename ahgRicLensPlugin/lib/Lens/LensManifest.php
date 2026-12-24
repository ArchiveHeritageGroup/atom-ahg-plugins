<?php

namespace AhgRicLens\Lens;

/**
 * A result's manifest (OpenRiC CDKR Document 02, section 5): the IRIs it
 * selected, those kept only as context, the statements between them, its
 * completeness, and what it ran under. No name, title or text of an entity is
 * kept, so a result holds nothing an embargo would have to reach into. The
 * checksum is SHA-256 over the canonical JSON (keys sorted, no insignificant
 * space; the manifest holds strings and integers only, so this is the RFC 8785
 * form).
 */
final class LensManifest
{
    public const ENGINE = 'ahgRicLensPlugin 1.0.0';

    public const CANONICALISATION = 'RFC 8785 (JCS), SHA-256';

    /**
     * @return array{manifest: array<string, mixed>, keys: array<string, string>}
     */
    public static function build(LensTraversal $run, LensCatalogue $catalogue, string $lensIri, int $revision, string $executionIri, string $resultIri,
        string $scope, array $limits, string $executedAt): array
    {
        $iris = $catalogue->iris(array_keys($run->nodes));
        $selected = $context = [];
        foreach ($run->nodes as $key => $node) {
            if ($node['selected']) {
                $selected[] = $iris[$key];
            } else {
                $context[] = $iris[$key];
            }
        }
        sort($selected, SORT_STRING);
        sort($context, SORT_STRING);
        $assertions = [];
        foreach ($run->edges as $e) {
            $assertions[] = ['id' => $e['id'], 'subject' => $iris[$e['subject']], 'predicate' => $e['predicate'], 'object' => $iris[$e['object']],
                'kind' => $e['kind'], 'status' => $e['status']];
        }
        usort($assertions, static fn ($a, $b) => strcmp($a['id'], $b['id']));

        $manifest = [
            'id' => $resultIri,
            'execution' => $executionIri,
            'definition' => ['id' => $lensIri, 'revision' => $revision],
            'selected' => $selected,
            'contextOnly' => $context,
            'assertions' => $assertions,
            'completeness' => null === $run->stopped ? 'complete-within-authorised-scope' : 'partial',
            'stoppedBy' => $run->stopped,
            'consistency' => 'non-atomic-read',
            'sourceVersions' => [['catalogue' => $catalogue->catalogue(), 'revision' => 'unavailable']],
            'replayLevel' => 'manifest-only',
            'ontology' => LensVocabulary::ONTOLOGY,
            'engine' => self::ENGINE,
            'canonicalisation' => self::CANONICALISATION,
            'viewerScope' => $scope,
            'limits' => $limits,
            'executedAt' => $executedAt,
        ];

        return ['manifest' => $manifest, 'keys' => array_flip($iris)];
    }

    public static function canonical(mixed $value): string
    {
        if (is_array($value)) {
            if (array_is_list($value)) {
                return '['.implode(',', array_map([self::class, 'canonical'], $value)).']';
            }
            ksort($value, SORT_STRING);
            $parts = [];
            foreach ($value as $k => $v) {
                $parts[] = json_encode((string) $k, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).':'.self::canonical($v);
            }

            return '{'.implode(',', $parts).'}';
        }

        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public static function checksum(array $manifest): string
    {
        return hash('sha256', self::canonical($manifest));
    }
}
