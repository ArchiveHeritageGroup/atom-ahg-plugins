<?php

/**
 * Named-entity recognition in Afrikaans, isiZulu and Sesotho (catalogue#295).
 *
 * Splits the text sent for NER into blocks (one per line: each catalogue field
 * starts on its own line), detects each block's language with a light local
 * stopword and word-shape profile, and sends the blocks of a language that is
 * switched on to that language's route on the AHG AI gateway. Everything else
 * - English, undetected text, and languages still switched off - goes to the
 * English route exactly as before, in one call.
 *
 * Every language is OFF until an administrator switches it on at
 * /ai/ner/languages, and should stay off until its accuracy has been measured
 * on a sample (testing/ner-accuracy.php). With all of them off this class sends
 * one call with the unchanged text and returns the gateway's answer as it is.
 *
 * Calls go only through AiGatewayClient (the AHG AI gateway); a route is a
 * gateway service path, never a node URL.
 */
class ahgNerLanguageRouter
{
    /** Languages that can be routed, with their names for the admin page. */
    public const LANGUAGES = ['af' => 'Afrikaans', 'zu' => 'isiZulu', 'st' => 'Sesotho'];

    public const DEFAULT_ROUTE = '/ner/extract';

    /** Blocks shorter than this (in words) take the language of the block before. */
    private const MIN_WORDS = 4;

    /** Share of a block's words that must look like a language to call it that. */
    private const THRESHOLD = 0.15;

    private const STOPWORDS = [
        'en' => ['the', 'and', 'of', 'to', 'a', 'is', 'was', 'for', 'with', 'that', 'on', 'from', 'this', 'which', 'are', 'be', 'his', 'her', 'were', 'an', 'or', 'it', 'he', 'she', 'they', 'their', 'have', 'had', 'not', 'by', 'at', 'as', 'in', 'who', 'been', 'its', 'about', 'into', 'after', 'during'],
        'af' => ['die', 'en', 'van', 'het', 'nie', "'n", 'te', 'vir', 'met', 'wat', 'hy', 'sy', 'dat', 'word', 'aan', 'om', 'ook', 'uit', 'deur', 'na', 'hulle', 'ons', 'sal', 'kan', 'maar', 'oor', 'toe', 'daar', 'hierdie', 'haar', 'ek', 'jy', 'baie', 'tot', 'is', 'was', 'op', 'geskryf', 'tydens', 'jaar', 'stad', 'boer', 'kerk', 'oorlog'],
        'zu' => ['na', 'futhi', 'ukuthi', 'kodwa', 'uma', 'kanye', 'kakhulu', 'lapho', 'ngoba', 'noma', 'wathi', 'bathi', 'kuthiwa', 'yena', 'bona', 'lokhu', 'lowo', 'leyo', 'kusukela', 'ngesikhathi', 'emva', 'phambi', 'abantu', 'umuntu', 'inkosi', 'izwe', 'ezweni', 'kwakukhona', 'manje', 'njalo', 'nje', 'kahle', 'yini', 'ngakho'],
        'st' => ['le', 'ho', 'ka', 'ya', 'ba', 'ke', 'se', 'sa', 'tsa', 're', 'ha', 'hore', 'ena', 'mme', 'empa', 'hobane', 'jwale', 'kapa', 'hape', 'feela', 'batho', 'motho', 'naha', 'naheng', 'morena', 'mona', 'teng', 'eo', 'sena', 'tse', 'tsona', 'wa', 'ne', 'jwang', 'lena', 'habo', 'ena', 'ona', 'yona', 'sebaka', 'nako'],
    ];

    /**
     * Language of one block of text: en, af, zu, st, or null when too short or
     * unclear. ponytail: a stopword and word-shape profile, good enough to sort
     * catalogue fields; swap for a trained detector if mixed-language fields
     * turn out common.
     */
    public static function detect(string $text): ?string
    {
        $words = preg_split("/[^\\p{L}']+/u", mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY);
        $n = count($words);
        if ($n < self::MIN_WORDS) {
            return null;
        }
        static $lists = null;
        $lists ??= array_map('array_flip', self::STOPWORDS);

        $score = array_fill_keys(array_keys(self::STOPWORDS), 0.0);
        foreach ($words as $w) {
            foreach ($lists as $lang => $list) {
                if (isset($list[$w])) {
                    $score[$lang] += 1;
                }
            }
            // isiZulu is written conjunctively: long words built on noun-class
            // and verb prefixes. Sesotho is written disjunctively, so its words
            // are short and mostly caught by the stopword list.
            if (mb_strlen($w) >= 6 && preg_match('/^(uku|aba|ama|izi|ezi|imi|isi|ili|umu|aka|kwa|nga|ngo|nge|ngi|ba[nyks]|wa[ksn]|ya[kns]|lwa|kuy|ukw)/u', $w)) {
                $score['zu'] += 0.5;
            }
            if (preg_match('/(tsw|tjh|kgo|kga|kge|jwa|tlh|hlo)/u', $w)) {
                $score['st'] += 0.5;
            }
        }
        arsort($score);
        $best = array_key_first($score);

        return $score[$best] / $n >= self::THRESHOLD ? $best : null;
    }

    /**
     * Blocks of the text with their language, consecutive blocks of the same
     * language merged. Short or unclear lines join the block before them.
     *
     * @return array<int,array{lang:?string,text:string}>
     */
    public static function segment(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            if ('' === trim($line)) {
                continue;
            }
            $lang = self::detect($line);
            $last = count($out) - 1;
            if ($last >= 0 && (null === $lang || $lang === $out[$last]['lang'])) {
                $out[$last]['text'] .= "\n".$line;
            } elseif ($last >= 0 && null === $out[$last]['lang']) {
                $out[$last] = ['lang' => $lang, 'text' => $out[$last]['text']."\n".$line];
            } else {
                $out[] = ['lang' => $lang, 'text' => $line];
            }
        }

        return $out;
    }

    /**
     * Per-language settings from ahg_ai_settings (feature "ner"):
     * ner_lang_{code}_enabled (0/1, default 0), ner_lang_{code}_route (gateway
     * service path, default /ner/extract), ner_lang_{code}_model (model name
     * passed to the route, default none), ner_lang_{code}_measured (note of the
     * accuracy measurement).
     *
     * @return array<string,array{enabled:bool,route:string,model:string,measured:string}>
     */
    public static function settings(): array
    {
        $raw = [];
        try {
            $raw = \Illuminate\Database\Capsule\Manager::table('ahg_ai_settings')
                ->where('feature', 'ner')->where('setting_key', 'like', 'ner_lang_%')
                ->pluck('setting_value', 'setting_key')->all();
        } catch (\Throwable $e) {
            $raw = [];
        }
        $out = [];
        foreach (array_keys(self::LANGUAGES) as $c) {
            $route = trim((string) ($raw["ner_lang_{$c}_route"] ?? ''));
            $out[$c] = [
                'enabled' => '1' === (string) ($raw["ner_lang_{$c}_enabled"] ?? '0'),
                'route' => self::validRoute($route) ? $route : self::DEFAULT_ROUTE,
                'model' => trim((string) ($raw["ner_lang_{$c}_model"] ?? '')),
                'measured' => trim((string) ($raw["ner_lang_{$c}_measured"] ?? '')),
            ];
        }

        return $out;
    }

    /** A gateway service path: relative, no scheme, host or dot segments. */
    public static function validRoute(string $route): bool
    {
        return (bool) preg_match('#^/[a-z0-9][a-z0-9/_-]*$#i', $route) && !str_contains($route, '//');
    }

    /**
     * Drop-in for AiGatewayClient::service('/ner/extract', ['text' => ...]):
     * same return shape. When a routed language is found, the answer merges
     * every call and entities_v2 entries carry "language".
     *
     * @param array         $extra    more body fields for every call (e.g. clean)
     * @param array|null    $settings settings() - given in tests
     * @param callable|null $call     fn(path, body): service() result - given in tests
     *
     * @return array{status:int, data:?array, error:?string}
     */
    public static function service(string $text, int $timeout, array $extra = [], ?array $settings = null, ?callable $call = null): array
    {
        $settings ??= self::settings();
        $call ??= static fn (string $path, array $body) => \AtomFramework\Services\AI\AiGatewayClient::fromSettings()->service($path, $body, $timeout);

        $on = array_filter($settings, static fn ($s) => $s['enabled']);
        if ([] === $on) {
            return $call(self::DEFAULT_ROUTE, ['text' => $text] + $extra);
        }

        $groups = [];
        foreach (self::segment($text) as $seg) {
            $lang = isset($on[$seg['lang']]) ? $seg['lang'] : 'en';
            $groups[$lang][] = $seg['text'];
        }
        // English first, so a failing routed language cannot lose what the
        // English route found; a failing routed language fails the whole call,
        // as a failing English call always has.
        uksort($groups, static fn ($a, $b) => ('en' === $b) <=> ('en' === $a));

        $merged = ['entities' => [], 'entities_v2' => []];
        foreach ($groups as $lang => $parts) {
            $body = ['text' => implode("\n", $parts)] + $extra;
            if ('en' !== $lang) {
                $body['language'] = $lang;
                if ('' !== $on[$lang]['model']) {
                    $body['model'] = $on[$lang]['model'];
                }
            }
            $res = $call('en' === $lang ? self::DEFAULT_ROUTE : $on[$lang]['route'], $body);
            if (200 !== (int) $res['status'] || !isset($res['data']['entities'])) {
                return ['status' => (int) $res['status'] ?: 0, 'data' => $res['data'] ?? null, 'error' => ($res['error'] ?? 'NER failed')." ({$lang})"];
            }
            self::mergeInto($merged, $res['data'], $lang);
        }

        return ['status' => 200, 'data' => $merged, 'error' => null];
    }

    /** Adds one answer to the merged one; legacy answers become v2 entries with no score. */
    private static function mergeInto(array &$merged, array $data, string $lang): void
    {
        foreach ((array) $data['entities'] as $type => $values) {
            $merged['entities'][$type] = array_values(array_unique(array_merge($merged['entities'][$type] ?? [], (array) $values)));
        }
        $v2 = is_array($data['entities_v2'] ?? null) && [] !== $data['entities_v2'] ? $data['entities_v2'] : null;
        if (null === $v2) {
            $v2 = [];
            foreach ((array) $data['entities'] as $type => $values) {
                foreach ((array) $values as $value) {
                    $v2[] = ['value' => $value, 'type' => $type, 'score' => null];
                }
            }
        }
        foreach ($v2 as $rec) {
            if (is_array($rec)) {
                $merged['entities_v2'][] = $rec + ['language' => $lang];
            }
        }
    }
}
