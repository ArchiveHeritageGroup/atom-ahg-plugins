<?php
/**
 * Public marker for description text that came from an AI tool (catalogue#333,
 * AI4LAM principle 3).
 *
 * A field is marked only while its CURRENT text is still what the tool produced:
 *   - an approved or edited description suggestion whose text equals the field, or
 *   - an AI log entry (ahg_ai_inference) whose output hash equals the field's text
 *     (with the on-screen summariser's "[AI Summarized] " prefix taken off).
 * Once a person rewrites the field, nothing matches and the marker goes. No new
 * store: both sources already exist.
 *
 * Switched off per site with ahg_ner_settings.public_ai_marker = '0' (on when unset).
 * Renders nothing when no field matches, so most records show no panel at all.
 *
 * $resource - the information object (set by DisplayActionRegistry::renderPanel)
 */

use Illuminate\Database\Capsule\Manager as DB;

$objectId = isset($resource->id) ? (int) $resource->id : 0;
if ($objectId <= 0) {
    return;
}

try {
    $switch = DB::table('ahg_ner_settings')->where('setting_key', 'public_ai_marker')->value('setting_value');
    if ('0' === (string) $switch) {
        return;
    }

    // The seven fields the review screen can write (DescriptionService::TARGET_FIELDS).
    $labels = [
        'title' => 'Title',
        'scope_and_content' => 'Scope and content',
        'archival_history' => 'Archival history',
        'extent_and_medium' => 'Extent and medium',
        'arrangement' => 'System of arrangement',
        'access_conditions' => 'Conditions governing access',
        'reproduction_conditions' => 'Conditions governing reproduction',
    ];

    // The text the page shows: the reader's language, else the record's own.
    $culture = sfContext::getInstance()->getUser()->getCulture();
    $rows = DB::table('information_object_i18n')->where('id', $objectId)->get()->keyBy('culture');
    $source = DB::table('information_object')->where('id', $objectId)->value('source_culture');
    $shown = [];
    foreach (array_keys($labels) as $f) {
        foreach ([$culture, $source] as $c) {
            $t = isset($rows[$c]) ? trim((string) ($rows[$c]->$f ?? '')) : '';
            if ('' !== $t) {
                $shown[$f] = $t;
                break;
            }
        }
    }
    if (!$shown) {
        return;
    }

    $tools = [
        'SUMMARIZE' => 'AI summariser',
        'TRANSLATION' => 'machine translation',
        'HTR' => 'handwriting recognition',
        'summary' => 'AI summariser',
        'translation' => 'machine translation',
    ];
    $found = [];

    // 1. Suggestions a person approved or edited in Suggestion Review.
    $suggestions = DB::table('ahg_description_suggestion')
        ->where('object_id', $objectId)
        ->whereIn('status', ['approved', 'edited'])
        ->orderByDesc('reviewed_at')
        ->get(['suggested_text', 'edited_text', 'status', 'source_data', 'model_used', 'reviewed_at']);
    foreach ($suggestions as $s) {
        $meta = json_decode((string) ($s->source_data ?? ''), true) ?: [];
        $f = in_array($meta['field'] ?? '', array_keys($labels), true) ? $meta['field'] : 'scope_and_content';
        $text = trim((string) ('edited' === $s->status && '' !== (string) $s->edited_text ? $s->edited_text : $s->suggested_text));
        if (isset($found[$f]) || !isset($shown[$f]) || $shown[$f] !== $text) {
            continue;
        }
        $found[$f] = [
            'tool' => $tools[$meta['kind'] ?? ''] ?? 'AI description suggestion',
            'model' => (string) ($s->model_used ?? ''),
            'review' => 'edited' === $s->status ? 'edited' : 'approved',
            'date' => $s->reviewed_at,
        ];
    }

    // 2. Text saved straight from an AI tool, matched by the logged output hash.
    $hashes = [];
    foreach ($shown as $f => $t) {
        if (isset($found[$f])) {
            continue;
        }
        $hashes[hash('sha256', $t)] = $f;
        if (0 === strpos($t, '[AI Summarized] ')) {
            $hashes[hash('sha256', substr($t, strlen('[AI Summarized] ')))] = $f;
        }
    }
    if ($hashes) {
        $logged = DB::table('ahg_ai_inference')
            ->where('target_entity_id', $objectId)
            ->whereIn('output_hash', array_keys($hashes))
            ->orderByDesc('occurred_at')
            ->get(['service_name', 'model_name', 'output_hash', 'target_field', 'occurred_at']);
        foreach ($logged as $l) {
            $f = $hashes[$l->output_hash];
            if (isset($found[$f]) || $l->target_field !== $f) {
                continue;
            }
            $found[$f] = [
                'tool' => $tools[$l->service_name] ?? 'AI tool',
                'model' => (string) $l->model_name,
                'review' => 'none',
                'date' => $l->occurred_at,
            ];
        }
    }
    if (!$found) {
        return;
    }
} catch (\Throwable $e) {
    error_log('ahgAIPlugin: AI marker panel: '.$e->getMessage());

    return;
}

$h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<section class="ahg-ai-marker border rounded p-3 mb-3" aria-labelledby="ahg-ai-marker-heading">
  <h2 id="ahg-ai-marker-heading" class="h6 mb-2"><?php echo __('AI-generated text in this description'); ?></h2>
  <ul class="mb-2 ps-3">
<?php foreach ($labels as $f => $label) {
    if (!isset($found[$f])) {
        continue;
    }
    $m = $found[$f];
    $model = ('' !== $m['model'] && 'unknown' !== $m['model']) ? ' ('.$h($m['model']).')' : '';
    $when = $m['date'] ? ', '.$h(date('j M Y', strtotime((string) $m['date']))) : '';
    if ('approved' === $m['review']) {
        $what = __('written by %1%%2% and approved by staff', ['%1%' => $h($m['tool']), '%2%' => $model]);
    } elseif ('edited' === $m['review']) {
        $what = __('drafted by %1%%2% and edited by staff', ['%1%' => $h($m['tool']), '%2%' => $model]);
    } else {
        $what = __('produced by %1%%2%; no staff review is recorded', ['%1%' => $h($m['tool']), '%2%' => $model]);
    } ?>
    <li><strong><?php echo __($label); ?>:</strong> <?php echo $what.$when; ?></li>
<?php } ?>
  </ul>
  <p class="small text-muted mb-0"><?php echo __('AI-generated text can contain mistakes. The marker disappears once a person rewrites the field.'); ?></p>
</section>
