<?php

/**
 * Records excluded from AI processing (catalogue#334, AI4LAM principle 4) through the
 * API. The API serves outside agents (the AHG Archives MCP among them) and cannot tell
 * an agent from any other key holder, so for every key an excluded record keeps its
 * basic details (title, identifier, level, dates, links) while its narrative text,
 * file text and custom fields are withheld, and agent proposals for it are refused.
 * The record itself is unchanged and the website still shows it in full.
 */
class ApiAiExclusion
{
    public const NOTE = 'This record is excluded from AI processing: its description text is not given to API clients.';

    /** information_object_i18n narrative fields, withheld wherever they appear. */
    private const TEXT_FIELDS = ['scope_and_content', 'extent_and_medium', 'archival_history', 'acquisition', 'arrangement',
        'access_conditions', 'reproduction_conditions', 'physical_characteristics', 'finding_aids', 'location_of_originals',
        'location_of_copies', 'related_units_of_description', 'appraisal', 'accruals', 'rules', 'sources',
        'revision_history', 'edition', 'custom_fields', 'notes', 'transcript', 'abstract'];

    public static function isExcluded(int $objectId): bool
    {
        return \AtomFramework\Services\AI\AiExclusionService::isExcluded($objectId);
    }

    /** Remove narrative text from a description payload (any depth) and mark it. */
    public static function withhold(array $payload): array
    {
        $strip = function (array $a) use (&$strip) {
            foreach ($a as $k => $v) {
                if (is_string($k) && in_array($k, self::TEXT_FIELDS, true)) {
                    $a[$k] = null;
                } elseif (is_array($v)) {
                    $a[$k] = $strip($v);
                }
            }

            return $a;
        };
        $payload = $strip($payload);
        $payload['ai_excluded'] = true;
        $payload['ai_note'] = self::NOTE;

        return $payload;
    }
}
