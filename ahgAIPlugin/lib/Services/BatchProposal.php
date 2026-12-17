<?php

use Illuminate\Database\Capsule\Manager as DB;

require_once __DIR__.'/DescriptionService.php';

/**
 * Batch AI results (ai:summarize, ai:translate) go to the Suggestion Review queue
 * instead of straight into records, and into the AI inference log (#336).
 * Approval writes them through DescriptionService::approveSuggestion, which already
 * honours source_data.field and source_data.culture.
 */
class BatchProposal
{
    /** Whether the queue can carry this field (approval refuses anything else). */
    public static function fieldAllowed(string $field): bool
    {
        return in_array($field, DescriptionService::TARGET_FIELDS, true);
    }

    /** Whether this record, field, language and kind already waits for review (checked before calling a model). */
    public static function pending(int $objectId, string $field, string $culture, string $kind): bool
    {
        foreach (DB::table('ahg_description_suggestion')->where('object_id', $objectId)->where('status', 'pending')->pluck('source_data') as $sd) {
            $m = json_decode((string) $sd, true) ?: [];
            if (($m['kind'] ?? '') === $kind && ($m['field'] ?? '') === $field && ($m['culture'] ?? '') === $culture) {
                return true;
            }
        }

        return false;
    }

    /**
     * File one result as a pending suggestion. Returns the new id, or 0 when the same
     * record, field, language and kind already has a pending suggestion (a re-run
     * does not pile up duplicates).
     */
    public static function propose(int $objectId, string $text, string $field, string $culture, string $kind, string $model, string $evidence): int
    {
        if (!self::fieldAllowed($field)) {
            throw new Exception("Field $field cannot be queued for review");
        }
        if (self::pending($objectId, $field, $culture, $kind)) {
            return 0;
        }
        $existing = DB::table('information_object_i18n')->where('id', $objectId)->where('culture', $culture)->value($field);
        $days = (int) (DB::table('ahg_ai_settings')->where('feature', 'suggest')->where('setting_key', 'auto_expire_days')->value('setting_value') ?? 30);

        return (int) DB::table('ahg_description_suggestion')->insertGetId([
            'object_id' => $objectId,
            'suggested_text' => $text,
            'existing_text' => $existing,
            'source_data' => json_encode(['kind' => $kind, 'field' => $field, 'culture' => $culture, 'evidence' => $evidence]),
            'status' => 'pending',
            'model_used' => mb_substr($model, 0, 100),
            'created_by' => null,
            'created_at' => date('Y-m-d H:i:s'),
            'expires_at' => $days > 0 ? date('Y-m-d H:i:s', strtotime("+{$days} days")) : null,
        ]);
    }

    /**
     * Record the result in the inference log (ahgProvenancePlugin), as the record-screen
     * tools do. Best effort: a provenance failure never stops the batch.
     */
    public static function recordInference(string $service, string $model, string $input, string $output, int $objectId, string $field, ?string $endpoint = null, ?int $elapsedMs = null): void
    {
        try {
            if (!class_exists('AhgProvenancePlugin\\Service\\InferenceService')) {
                return;
            }
            [$inHash, $inEx] = \AhgProvenancePlugin\Service\InferenceRecord::hashAndExcerpt($input);
            [$outHash, $outEx] = \AhgProvenancePlugin\Service\InferenceRecord::hashAndExcerpt($output);
            (new \AhgProvenancePlugin\Service\InferenceService())->record(new \AhgProvenancePlugin\Service\InferenceRecord(
                serviceName: $service,
                modelName: $model,
                modelVersion: 'unknown',
                inputHash: $inHash,
                outputHash: $outHash,
                targetEntityType: 'information_object',
                targetEntityId: $objectId,
                targetField: $field,
                endpoint: $endpoint,
                inputExcerpt: $inEx,
                outputExcerpt: $outEx,
                elapsedMs: $elapsedMs,
            ));
        } catch (\Throwable $e) {
            error_log('[ahgAIPlugin] batch inference provenance write failed: '.$e->getMessage());
        }
    }
}
