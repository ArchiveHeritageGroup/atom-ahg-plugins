<?php

namespace AhgCondition\Service;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * AI Condition Assessment - Analyze condition photos via LLaVA vision model.
 *
 * Sends condition photos to Ollama (LLaVA) with a conservation-specific prompt,
 * parses structured output into condition ratings, damage types, and recommendations.
 *
 * Issue #27: AI Condition Assessment
 */
class ConditionAIService
{
    private string $ollamaUrl;
    private string $model;
    private int $timeout;

    /** Spectrum 5.1 damage type vocabulary */
    private const DAMAGE_TYPES = [
        'tear', 'stain', 'foxing', 'fading', 'water_damage',
        'mold', 'pest_damage', 'abrasion', 'brittleness', 'loss',
        'crack', 'corrosion', 'discolouration', 'deformation', 'dust',
    ];

    /** Valid overall ratings */
    private const RATINGS = ['excellent', 'good', 'fair', 'poor', 'critical'];

    /** Severity levels. "none" is a real answer (no damage seen); without it the parser
     *  kept its default "moderate" and an "excellent" rating showed moderate severity. */
    private const SEVERITIES = ['none', 'minor', 'moderate', 'severe', 'critical'];

    /** checked_by of every AI check starts with this; screens use it to label AI checks. */
    public const CHECKED_BY_PREFIX = 'AI (';

    public function __construct()
    {
        // Load from voice/AI settings or defaults
        $this->ollamaUrl = $this->getSetting('voice_local_llm_url', 'http://localhost:11434');
        $this->model = $this->getSetting('voice_local_llm_model', 'llava:7b');
        $this->timeout = (int) $this->getSetting('voice_local_llm_timeout', 60);
    }

    /**
     * Analyze a condition photo and return structured assessment.
     *
     * @param string $imagePath Absolute path to the photo file
     * @param string $materialType Material type hint (paper, textile, metal, etc.)
     * @return array {success, overall_rating, damage_types[], severity, description, recommendations, raw_response}
     */
    public function analyzePhoto(string $imagePath, string $materialType = 'unknown'): array
    {
        if (!file_exists($imagePath)) {
            return ['success' => false, 'error' => 'Image file not found'];
        }

        // Convert to JPEG if needed, resize for LLM
        [$processedPath, $mimeType] = $this->prepareImage($imagePath);

        $imageData = file_get_contents($processedPath);
        if (!$imageData) {
            return ['success' => false, 'error' => 'Could not read image file'];
        }

        $base64 = base64_encode($imageData);
        $prompt = $this->buildPrompt($materialType);

        // Vision via the AHG AI gateway (keyed + SSRF-guarded) - no direct node
        // port (migration 2026-06-15). Native Ollama generate over the passthrough.
        $result = \AtomFramework\Services\AI\AiGatewayClient::fromSettings()->visionGenerate(
            $prompt,
            [$base64],
            $this->model,
            ['temperature' => 0, 'seed' => 42, 'timeout' => $this->timeout]
        );

        if (empty($result['success'])) {
            return ['success' => false, 'error' => 'LLM unavailable: ' . ($result['error'] ?? 'unknown')];
        }

        $rawText = trim((string) $result['text']);
        if ('' === $rawText) {
            return ['success' => false, 'error' => 'LLM returned empty response'];
        }

        // Parse structured output
        return $this->parseResponse($rawText);
    }

    /**
     * Analyze a condition photo and save results to the database.
     *
     * @param int    $objectId        Information object ID
     * @param int    $photoId         spectrum_condition_photo ID
     * @param string $materialType    Material type hint
     * @param int    $userId          User performing the assessment
     * @return array Result with condition_check_id if successful
     */
    public function analyzeAndSave(int $objectId, int $photoId, string $materialType, int $userId): array
    {
        // Get photo file path
        $photo = DB::table('spectrum_condition_photo')->where('id', $photoId)->first();
        if (!$photo) {
            return ['success' => false, 'error' => 'Photo not found'];
        }

        // Records excluded from AI processing (catalogue#334): checked on the id sent and on
        // the record the photo's condition check belongs to, so a wrong id cannot get past it.
        $checkRecord = (int) DB::table('spectrum_condition_check')->where('id', (int) $photo->condition_check_id)->value('object_id');
        foreach (array_filter([$objectId, $checkRecord]) as $rid) {
            if (\AtomFramework\Services\AI\AiExclusionService::isExcluded((int) $rid)) {
                return ['success' => false, 'excluded' => true, 'error' => 'This record is excluded from AI processing'];
            }
        }

        $webDir = \sfConfig::get('sf_web_dir', \sfConfig::get('sf_root_dir'));
        $imagePath = $webDir . '/' . ltrim($photo->file_path, '/');

        if (!file_exists($imagePath)) {
            // Try with filename
            $uploadPath = $this->getSetting('photo_upload_path', $webDir . '/uploads/condition_photos');
            $imagePath = $uploadPath . '/' . $photo->filename;
        }

        $result = $this->analyzePhoto($imagePath, $materialType);
        if (!$result['success']) {
            return $result;
        }

        // Same reference scheme as a check recorded on the form (CC-date-object[-n]).
        $base = 'CC-' . date('Ymd') . '-' . $objectId;
        $ref = $base;
        for ($n = 2; DB::table('spectrum_condition_check')->where('condition_check_reference', $ref)->exists(); ++$n) {
            $ref = $base . '-' . $n;
        }

        $checkId = DB::table('spectrum_condition_check')->insertGetId([
            'object_id'              => $objectId,
            'condition_check_reference' => $ref,
            'condition_reference'    => $ref,
            'check_date'             => date('Y-m-d'),
            'checked_by'             => self::CHECKED_BY_PREFIX . $this->model . ')',
            'overall_condition'      => $result['overall_rating'],
            'condition_rating'       => $result['overall_rating'],
            'condition_description'  => $result['description'],
            'recommended_treatment'  => $result['recommendations'],
            'treatment_priority'     => $this->mapSeverityToPriority($result['severity']),
            'material_type'          => $materialType !== 'unknown' ? $materialType : null,
            'photo_count'            => 1,
            'workflow_state'         => 'completed',
            'condition_note'         => 'AI suggestion (' . $this->model . '), not verified. Check the photograph and record your own assessment.',
            'created_by'             => $userId,
            'created_at'             => date('Y-m-d H:i:s'),
            'updated_at'             => date('Y-m-d H:i:s'),
        ]);

        // The photo stays on its own check; the AI check gets its own copy of the file.
        // The copy used to point at the original file, so deleting either photo deleted
        // the image of the other.
        $photoData = (array) $photo;
        unset($photoData['id']);
        $photoData['condition_check_id'] = $checkId;
        $photoData['created_at'] = date('Y-m-d H:i:s');
        $photoData['updated_at'] = null;
        $uploadDir = dirname($imagePath);
        $ext = strtolower(pathinfo($photo->filename ?: $imagePath, PATHINFO_EXTENSION)) ?: 'jpg';
        $copyName = sprintf('condition_%d_%s.%s', $checkId, uniqid(), $ext);
        if (copy($imagePath, $uploadDir . '/' . $copyName)) {
            $thumb = $uploadDir . '/thumb_' . basename($imagePath);
            if (is_file($thumb)) {
                @copy($thumb, $uploadDir . '/thumb_' . $copyName);
            }
            $photoData['filename'] = $copyName;
            $photoData['file_path'] = '/uploads/condition_photos/' . $copyName;
            DB::table('spectrum_condition_photo')->insert($photoData);
        } else {
            // No copy, no link: a shared file would be lost when either photo is deleted.
            DB::table('spectrum_condition_check')->where('id', $checkId)->update(['photo_count' => 0]);
        }

        // Insert damage records
        if (!empty($result['damage_types'])) {
            foreach ($result['damage_types'] as $damage) {
                try {
                    DB::table('condition_damage')->insert([
                        'condition_report_id' => $checkId,
                        'damage_type'         => $damage['type'],
                        'severity'            => $damage['severity'] ?? $result['severity'],
                        'location'            => $damage['location'] ?? 'overall',
                        'treatment_required'  => in_array($result['severity'], ['minor', 'none'], true) ? 0 : 1,
                        'treatment_notes'     => $damage['notes'] ?? null,
                        'created_at'          => date('Y-m-d H:i:s'),
                    ]);
                } catch (\Exception $e) {
                    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                    // Continue - table may have slightly different schema
                }
            }
        }

        $result['condition_check_id'] = $checkId;
        return $result;
    }

    /**
     * Build conservation-specific prompt for LLaVA.
     */
    private function buildPrompt(string $materialType): string
    {
        $materialHint = $materialType !== 'unknown'
            ? "The object is made of {$materialType}. "
            : '';

        return <<<PROMPT
You are a professional conservator assessing the physical condition of a cultural heritage object from a photograph. {$materialHint}Analyze this image and provide a structured condition assessment.

Respond in EXACTLY this format (one item per line):

RATING: [one of: excellent, good, fair, poor, critical]
SEVERITY: [one of: none, minor, moderate, severe, critical]
DAMAGE: [comma-separated list from: tear, stain, foxing, fading, water_damage, mold, pest_damage, abrasion, brittleness, loss, crack, corrosion, discolouration, deformation, dust, none]
DESCRIPTION: [2-3 sentences describing the visible condition]
RECOMMENDATIONS: [1-2 sentences on conservation treatment needed]

Be specific about what you observe. If the object appears in good condition with no visible damage, say so. Do not invent damage that is not visible.
PROMPT;
    }

    /**
     * Parse LLM response into structured data.
     */
    private function parseResponse(string $text): array
    {
        $result = [
            'success'          => true,
            'overall_rating'   => 'fair',
            'severity'         => 'moderate',
            'damage_types'     => [],
            'description'      => '',
            'recommendations'  => '',
            'raw_response'     => $text,
        ];

        // Parse each line
        foreach (explode("\n", $text) as $line) {
            $line = trim($line);

            if (preg_match('/^RATING:\s*(.+)/i', $line, $m)) {
                $rating = strtolower(trim($m[1]));
                if (in_array($rating, self::RATINGS)) {
                    $result['overall_rating'] = $rating;
                }
            } elseif (preg_match('/^SEVERITY:\s*(.+)/i', $line, $m)) {
                $severity = strtolower(trim($m[1]));
                if (in_array($severity, self::SEVERITIES)) {
                    $result['severity'] = $severity;
                }
            } elseif (preg_match('/^DAMAGE:\s*(.+)/i', $line, $m)) {
                $damages = array_map('trim', explode(',', strtolower($m[1])));
                foreach ($damages as $d) {
                    $d = str_replace(' ', '_', $d);
                    if ($d === 'none') continue;
                    // Fuzzy match against known types
                    $matched = $this->matchDamageType($d);
                    if ($matched) {
                        $result['damage_types'][] = [
                            'type'     => $matched,
                            'severity' => $result['severity'],
                            'location' => 'overall',
                            'notes'    => null,
                        ];
                    }
                }
            } elseif (preg_match('/^DESCRIPTION:\s*(.+)/i', $line, $m)) {
                $result['description'] = trim($m[1]);
            } elseif (preg_match('/^RECOMMENDATIONS?:\s*(.+)/i', $line, $m)) {
                $result['recommendations'] = trim($m[1]);
            }
        }

        // If structured parsing failed, use full text as description
        if (empty($result['description'])) {
            $result['description'] = $text;
        }

        return $result;
    }

    /**
     * Fuzzy match a damage type string to known Spectrum vocabulary.
     */
    private function matchDamageType(string $input): ?string
    {
        // Exact match
        if (in_array($input, self::DAMAGE_TYPES)) {
            return $input;
        }

        // Common synonyms
        $synonyms = [
            'water' => 'water_damage', 'moisture' => 'water_damage', 'wet' => 'water_damage',
            'mould' => 'mold', 'fungus' => 'mold', 'fungal' => 'mold',
            'insect' => 'pest_damage', 'pest' => 'pest_damage', 'bug' => 'pest_damage', 'rodent' => 'pest_damage',
            'fade' => 'fading', 'faded' => 'fading', 'bleach' => 'fading',
            'torn' => 'tear', 'rip' => 'tear', 'split' => 'tear',
            'rust' => 'corrosion', 'oxidation' => 'corrosion', 'tarnish' => 'corrosion',
            'brittle' => 'brittleness', 'fragile' => 'brittleness',
            'scratch' => 'abrasion', 'scuff' => 'abrasion', 'wear' => 'abrasion',
            'missing' => 'loss', 'lacuna' => 'loss', 'hole' => 'loss',
            'discolour' => 'discolouration', 'discolor' => 'discolouration', 'yellowing' => 'discolouration',
            'warp' => 'deformation', 'bent' => 'deformation', 'buckle' => 'deformation',
            'dirty' => 'dust', 'grime' => 'dust', 'soot' => 'dust',
            'cracked' => 'crack', 'cracking' => 'crack',
            'stained' => 'stain', 'spot' => 'stain', 'mark' => 'stain',
            'fox' => 'foxing',
        ];

        if (isset($synonyms[$input])) {
            return $synonyms[$input];
        }

        // Partial match
        foreach (self::DAMAGE_TYPES as $type) {
            if (str_contains($input, $type) || str_contains($type, $input)) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Map severity to treatment priority.
     */
    private function mapSeverityToPriority(string $severity): ?string
    {
        // Codes of the treatment priority vocabulary (low, medium, high, urgent);
        // "normal" is not one of them. No damage: no priority.
        return match ($severity) {
            'critical' => 'urgent',
            'severe'   => 'high',
            'moderate' => 'medium',
            'minor'    => 'low',
            default    => null,
        };
    }

    /**
     * Prepare image for LLM - resize and convert if needed.
     */
    private function prepareImage(string $filePath): array
    {
        $mimeType = mime_content_type($filePath) ?: 'image/jpeg';
        $supported = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

        if (in_array($mimeType, $supported)) {
            $size = @getimagesize($filePath);
            if ($size && ($size[0] <= 2048 && $size[1] <= 2048)) {
                return [$filePath, $mimeType];
            }
        }

        // Convert/resize
        $tmpPath = sys_get_temp_dir() . '/condition_ai_' . md5($filePath) . '.jpg';
        if (file_exists($tmpPath) && (time() - filemtime($tmpPath)) < 3600) {
            return [$tmpPath, 'image/jpeg'];
        }

        $cmd = sprintf(
            'convert %s[0] -resize 1024x1024\\> -quality 85 %s 2>&1',
            escapeshellarg($filePath),
            escapeshellarg($tmpPath)
        );
        exec($cmd, $output, $exitCode);

        if ($exitCode === 0 && file_exists($tmpPath)) {
            return [$tmpPath, 'image/jpeg'];
        }

        return [$filePath, $mimeType];
    }

    /**
     * Read a setting from ahg_settings.
     */
    private function getSetting(string $key, string $default = ''): string
    {
        try {
            return \AtomExtensions\Services\AhgSettingsService::get($key) ?? $default;
        } catch (\Exception $e) {
            return $default;
        }
    }
}
