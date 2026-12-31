<?php

namespace AhgChatbotPlugin\Services;

use AtomExtensions\Services\Search\SearchAccessFilterService;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Keyword retrieval for Ask the Archive from AtoM's own search index
 * ({index}_qubitinformationobject), so exact names, reference codes and years
 * are found even where meaning search misses them (catalogue#288).
 *
 * The query carries the same filters public search uses: published only, and
 * not in SearchAccessFilterService's restricted ids (security classification,
 * donor agreement, embargo). That only narrows what comes back: the retriever
 * still re-checks every hit with visibleOnly() before it is used.
 *
 * Read only; no new index. ponytail: AtoM's transcript field has no stemming,
 * so plurals inside PDF text only match where the title or scope matches;
 * fixing that is a base mapping change and is not planned.
 */
class ChatbotKeywordSearch
{
    private const PUBLISHED_ID = 160;
    private const FRAGMENT_SIZE = 600;
    private const FRAGMENTS = 2;

    /**
     * @param int[] $restrictedIds
     *
     * @return array the request body
     */
    public static function buildQuery(string $question, string $culture, array $restrictedIds, int $size): array
    {
        $c = preg_replace('/[^a-zA-Z_-]/', '', $culture) ?: 'en';
        $fields = [
            "i18n.{$c}.title^3",
            'referenceCode^2',
            'identifier^2',
            "i18n.{$c}.scopeAndContent",
            "creators.i18n.{$c}.authorizedFormOfName^1.5",
            "names.i18n.{$c}.authorizedFormOfName",
            "subjects.i18n.{$c}.name",
            "places.i18n.{$c}.name",
            'transcript',
            'findingAid.transcript',
        ];

        $should = [
            // Names and titles typed as a phrase rank above scattered words.
            ['multi_match' => ['query' => $question, 'fields' => $fields, 'type' => 'phrase', 'slop' => 2, 'boost' => 2]],
        ];
        // Anything that looks like a code (has a digit, or a separator inside
        // it) is tried as an exact reference code or identifier, so asking for
        // "ZA ABC 12/3" puts that record first.
        foreach (preg_split('/\s+/u', $question, -1, PREG_SPLIT_NO_EMPTY) as $token) {
            $token = trim($token, " \t\"'.,;:?!()[]");
            if ('' === $token || !preg_match('/\d|\p{L}[\/\-.]\p{L}/u', $token)) {
                continue;
            }
            $should[] = ['term' => ['referenceCode.untouched' => ['value' => $token, 'boost' => 10]]];
            $should[] = ['term' => ['identifier.untouched' => ['value' => $token, 'boost' => 10]]];
        }
        // A year in the question lifts records whose dates cover it. Dates are
        // nested in AtoM's mapping, so a plain range would never match.
        preg_match_all('/\b(1[0-9]{3}|20[0-9]{2})\b/', $question, $years);
        foreach (array_unique($years[1]) as $year) {
            $should[] = ['nested' => ['path' => 'dates', 'query' => ['bool' => [
                'filter' => [
                    ['range' => ['dates.startDate' => ['lte' => "{$year}-12-31"]]],
                    ['range' => ['dates.endDate' => ['gte' => "{$year}-01-01"]]],
                ],
            ]], 'boost' => 2]];
        }

        $bool = [
            'should' => $should,
            'must' => [['multi_match' => ['query' => $question, 'fields' => $fields, 'type' => 'best_fields', 'minimum_should_match' => '1']]],
            'filter' => [['term' => ['publicationStatusId' => self::PUBLISHED_ID]]],
            'must_not' => [['ids' => ['values' => ['1']]]],
        ];
        if ([] !== $restrictedIds) {
            $bool['must_not'][] = ['ids' => ['values' => array_values(array_map('strval', $restrictedIds))]];
        }

        return [
            'size' => $size,
            '_source' => false,
            'query' => ['bool' => $bool],
            'highlight' => [
                'pre_tags' => [''],
                'post_tags' => [''],
                'fields' => [
                    'transcript' => ['fragment_size' => self::FRAGMENT_SIZE, 'number_of_fragments' => self::FRAGMENTS],
                    'findingAid.transcript' => ['fragment_size' => self::FRAGMENT_SIZE, 'number_of_fragments' => self::FRAGMENTS],
                ],
            ],
        ];
    }

    /**
     * Ids in rank order, plus matching transcript fragments keyed by id.
     *
     * @return array{0:int[],1:array<int,string[]>}
     */
    public static function parse(array $response): array
    {
        $ids = $passages = [];
        foreach ($response['hits']['hits'] ?? [] as $hit) {
            $id = (int) ($hit['_id'] ?? 0);
            if ($id <= 1) {
                continue;
            }
            $ids[] = $id;
            foreach (['transcript', 'findingAid.transcript'] as $f) {
                foreach ($hit['highlight'][$f] ?? [] as $text) {
                    if (count($passages[$id] ?? []) < self::FRAGMENTS) {
                        $passages[$id][] = trim((string) $text);
                    }
                }
            }
        }

        return [$ids, $passages];
    }

    /**
     * Throws when the index cannot be reached, so the caller can fall back.
     *
     * @return array{0:int[],1:array<int,string[]>}
     */
    public static function search(string $question, string $culture, ?int $userId, int $size): array
    {
        [$host, $port, $index] = self::connection();
        $body = self::buildQuery($question, $culture, SearchAccessFilterService::getInstance()->getRestrictedObjectIds($userId), $size);

        $ch = curl_init("http://{$host}:{$port}/".rawurlencode($index).'_qubitinformationobject/_search');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($body),
            CURLOPT_CONNECTTIMEOUT => 1,
            CURLOPT_TIMEOUT => 3,
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        $json = 200 === $code ? json_decode((string) $raw, true) : null;
        if (!is_array($json)) {
            throw new \RuntimeException("search index answered {$code} {$err}");
        }

        return self::parse($json);
    }

    /**
     * Host, port and index name: the running search engine's own config (from
     * config/search.yml) when loaded, else the same fallbacks the framework
     * uses - app_opensearch_* settings, then the database name.
     *
     * @return array{0:string,1:int,2:string}
     */
    private static function connection(): array
    {
        $cfg = [];
        try {
            if (class_exists('QubitSearch', false)) {
                $engine = \QubitSearch::getInstance();
                $cfg = is_array($engine->config ?? null) ? $engine->config : [];
            }
        } catch (\Throwable $e) {
            $cfg = [];
        }
        $sf = static fn (string $k, $d) => class_exists('sfConfig', false) ? \sfConfig::get($k, $d) : $d;
        $host = (string) ($cfg['server']['host'] ?? $sf('app_opensearch_host', 'localhost'));
        $port = (int) ($cfg['server']['port'] ?? $sf('app_opensearch_port', 9200));
        $index = (string) ($cfg['index']['name'] ?? $sf('app_opensearch_index_name', ''));
        if ('' === $index) {
            $index = (string) DB::connection()->getDatabaseName();
        }

        return [preg_replace('/[^a-zA-Z0-9.\-:\[\]]/', '', $host) ?: 'localhost', $port ?: 9200, $index];
    }
}
