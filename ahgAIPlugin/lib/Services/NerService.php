<?php
/**
 * AHG AI Service - Calls AHG AI API (NER + Summarization)
 */
require_once __DIR__.'/NerLanguageRouter.php';

class ahgNerService
{
    private $timeout;

    public function __construct()
    {
        // URL and key come from the AI gateway client (#242), which reads the
        // same settings this class used to (AI settings, then AI Services).
        $this->timeout = (int) $this->loadSetting('api_timeout', '300');
    }

    private function gateway(): \AtomFramework\Services\AI\AiGatewayClient
    {
        return \AtomFramework\Services\AI\AiGatewayClient::fromSettings();
    }

    /**
     * Load a setting from ahg_ai_settings (general feature) with ahg_ner_settings fallback.
     */
    private function loadSetting(string $key, string $default): string
    {
        try {
            \AhgCore\Core\AhgDb::init();
            $db = \Illuminate\Database\Capsule\Manager::class;

            // Try ahg_ai_settings first
            $value = $db::table('ahg_ai_settings')
                ->where('feature', 'general')
                ->where('setting_key', $key)
                ->value('setting_value');
            if ($value !== null && $value !== '') {
                return $value;
            }

            // Fallback to ahg_ner_settings
            $value = $db::table('ahg_ner_settings')
                ->where('setting_key', $key)
                ->value('setting_value');
            if ($value !== null && $value !== '') {
                return $value;
            }
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // DB not available yet (CLI bootstrap, etc.)
        }

        return $default;
    }

    /**
     * Extract named entities from text.
     *
     * Returns the full API response including the flat per-entity list
     * (entities_v2) when the API supports it. Callers should check for
     * $result['entities_v2'] and pass it to storeEntities() so real
     * per-entity confidence scores are written instead of fabricated 0.95.
     *
     * @param string $text
     * @param bool   $clean
     * @return array{success: bool, entities: array, entities_v2: array|null, entity_count: int, error: string|null}
     */
    public function extract($text, $clean = true)
    {
        // Blocks in a switched-on language (Afrikaans, isiZulu, Sesotho) go to
        // that language's gateway route (catalogue#295); the rest as before.
        $res = \ahgNerLanguageRouter::service((string) $text, $this->timeout, ['clean' => $clean]);
        if (0 === $res['status']) {
            error_log('AI API error: ' . $res['error']);
        }
        $response = 0 === $res['status'] ? null : $res['data'];

        if ($response === null) {
            return [
                'success' => false,
                'error' => 'API request failed',
                'entities' => ['PERSON' => [], 'ORG' => [], 'GPE' => [], 'DATE' => []],
                'entities_v2' => null,
                'entity_count' => 0,
            ];
        }

        $entities = $response['entities'] ?? ['PERSON' => [], 'ORG' => [], 'GPE' => [], 'DATE' => []];
        $entityCount = 0;
        foreach ($entities as $values) {
            if (is_array($values)) {
                $entityCount += count($values);
            }
        }

        // entities_v2 is the flat per-entity list from the new API response,
        // or null on pre-deploy API versions.
        return [
            'success' => true,
            'entities' => $entities,
            'entities_v2' => $response['entities_v2'] ?? null,
            'entity_count' => $entityCount,
            'error' => null,
        ];
    }

    /**
     * Extract named entities with embedded-metadata context (#750).
     *
     * Prepends a capture-date / place / creator / subjects hint (from EXIF/IPTC,
     * GPS-gated by #751) to the text so the model is primed. Non-breaking
     * superset of extract(); degrades to a plain extract() when no hints exist.
     *
     * @param string $text
     * @param int    $informationObjectId
     * @param bool   $clean
     */
    public function extractWithContext($text, $informationObjectId, $clean = true)
    {
        $prefix = '';
        try {
            require_once __DIR__ . '/AhgAiContextHints.php';
            require_once __DIR__ . '/AhgEmbeddedMetadataContextService.php';
            $svc   = new \AhgEmbeddedMetadataContextService();
            $hints = $svc->forInformationObject((int) $informationObjectId);
            if (!$hints->isEmpty()) {
                $prefix = $hints->toPromptPrefix() . "\n\n";
                $svc->logContextEvent('ner', (int) $informationObjectId, $hints);
            }
        } catch (\Throwable $e) {
            $prefix = '';
        }

        return $this->extract($prefix . $text, $clean);
    }

    /**
     * Extract named entities from PDF
     */
    public function extractFromPdf($filePath)
    {
        if (!file_exists($filePath)) {
            return ['success' => false, 'error' => 'File not found'];
        }

        $res = $this->gateway()->serviceFile('/ner/extract-pdf', $filePath, 'file', [], $this->timeout);
        if (null !== $res['error']) {
            error_log("NER PDF API error: " . $res['error']);
            return ['success' => false, 'error' => $res['error']];
        }

        return $res['data'];
    }

    /**
     * Generate summary from text (for Scope & Content)
     */
    public function summarize($text, $maxLength = 1000, $minLength = 100)
    {
        $response = $this->request('POST', '/summarize', [
            'text' => $text,
            'max_length' => $maxLength,
            'min_length' => $minLength,
            'clean' => true
        ]);

        return $response ?? [
            'success' => false,
            'error' => 'API request failed',
            'summary' => null
        ];
    }

    /**
     * Generate summary from PDF
     */
    public function summarizeFromPdf($filePath, $maxLength = 1000, $minLength = 100)
    {
        if (!file_exists($filePath)) {
            return ['success' => false, 'error' => 'File not found'];
        }

        $res = $this->gateway()->serviceFile('/summarize-pdf', $filePath, 'file', ['max_length' => $maxLength, 'min_length' => $minLength], $this->timeout);
        if (null !== $res['error']) {
            error_log("Summarize PDF API error: " . $res['error']);
            return ['success' => false, 'error' => $res['error']];
        }

        return $res['data'];
    }

    /**
     * Health check
     */
    public function health()
    {
        return $this->request('GET', '/health', [], false) ?? ['status' => 'error'];
    }

    /**
     * Get usage statistics
     */
    public function usage()
    {
        return $this->request('GET', '/usage') ?? ['error' => 'Failed to get usage'];
    }

    /**
     * Check if summarizer is available
     */
    public function isSummarizerAvailable()
    {
        $health = $this->health();
        return isset($health['services']['summarizer']) && $health['services']['summarizer'] === true;
    }

    private function request($method, $endpoint, $data = [], $auth = true)
    {
        $res = $this->gateway()->service($endpoint, 'POST' === $method ? (array) $data : null, $this->timeout);
        if (0 === $res['status']) {
            error_log('AI API error: ' . $res['error']);
            return null;
        }

        // As before: the decoded body, also for a non-200 answer that carries one.
        return $res['data'];
    }

    /**
     * Write extracted entities for one object without piling up duplicates
     * (ahg_ner_entity has no unique key, and every extraction path used to
     * re-insert the same values on each run).
     *
     * - Deletes the object's earlier pending entities, keeping API proposals
     *   (backend_used "<source>:u<user id>") and any entity whose authority
     *   mention has already moved on from pending (parked, assigned, ...).
     * - Skips values (trimmed, case-insensitive, same type) that still exist
     *   for the object after that - approved, rejected, linked or kept rows -
     *   and repeats within this batch.
     * - Inserts the rest as pending under $extractionId.
     *
     * @param array $rows list of column arrays; each needs entity_type and
     *                    entity_value, other columns (confidence ...) pass through
     *
     * @return array<int,int> input row index => inserted ahg_ner_entity id
     */
    public static function storeEntitiesForObject(int $objectId, int $extractionId, array $rows): array
    {
        $db = \Illuminate\Database\Capsule\Manager::class;

        $stale = $db::table('ahg_ner_entity')
            ->where('object_id', $objectId)
            ->where('status', 'pending')
            ->where('extraction_id', '<>', $extractionId)
            ->whereNotIn('extraction_id', function ($q) use ($objectId) {
                $q->select('id')->from('ahg_ner_extraction')
                    ->where('object_id', $objectId)
                    ->where('backend_used', 'like', '%:u%');
            });
        if ($db::schema()->hasTable('ahg_mention')) {
            $stale->whereNotIn('id', function ($q) use ($objectId) {
                $q->select('ner_entity_id')->from('ahg_mention')
                    ->where('object_id', $objectId)
                    ->where('state', '<>', 'pending');
            });
        }
        $stale->delete();

        $key = fn ($type, $value) => strtoupper(trim((string) $type)) . '|' . mb_strtolower(trim((string) $value));
        $seen = [];
        foreach ($db::table('ahg_ner_entity')->where('object_id', $objectId)
            ->get(['entity_type', 'entity_value']) as $e) {
            $seen[$key($e->entity_type, $e->entity_value)] = true;
        }

        // The language column (catalogue#295) arrives with install.sql; until
        // it is there, rows are written without it.
        static $hasLanguage = null;
        $hasLanguage ??= $db::schema()->hasColumn('ahg_ner_entity', 'language');

        $ids = [];
        $now = date('Y-m-d H:i:s');
        foreach ($rows as $i => $row) {
            if (!$hasLanguage || !isset($row['language']) || '' === (string) $row['language']) {
                unset($row['language']);
            }
            if (!isset($row['entity_type'], $row['entity_value']) || trim((string) $row['entity_value']) === '') {
                continue;
            }
            $k = $key($row['entity_type'], $row['entity_value']);
            if (isset($seen[$k])) {
                continue;
            }
            $seen[$k] = true;
            $ids[$i] = (int) $db::table('ahg_ner_entity')->insertGetId(array_merge($row, [
                'extraction_id' => $extractionId,
                'object_id' => $objectId,
                'status' => 'pending',
                'created_at' => $now,
            ]));
        }

        return $ids;
    }
}