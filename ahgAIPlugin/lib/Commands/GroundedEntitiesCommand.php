<?php

namespace AtomFramework\Console\Commands\Ai;

use AtomFramework\Console\BaseCommand;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * bin/atom ai:grounded-entities - the same run as the Symfony task (lib/task/aiGroundedEntitiesTask),
 * for sites whose php symfony does not list plugin tasks (stock base AtoM). Names the LLM finds
 * are kept only when printed word for word in the record's text; they arrive as pending entities.
 */
class GroundedEntitiesCommand extends BaseCommand
{
    protected string $name = 'ai:grounded-entities';
    protected string $description = 'Find people, places and organisations printed in a collection\'s text (daytime only)';
    protected string $detailedDescription = <<<'EOF'
    Examples:
      php bin/atom ai:grounded-entities --ancestor=<slug> --skip-done
      php bin/atom ai:grounded-entities --ancestor=913567 --limit=20 --dry-run
    EOF;

    protected function configure(): void
    {
        $this->addOption('ancestor', null, 'Collection or fonds (id or slug)');
        $this->addOption('limit', null, 'Most records to read', '20000');
        $this->addOption('skip-done', null, 'Skip records already read this way');
        $this->addOption('dry-run', null, 'Show the names, write nothing');
    }

    protected function handle(): int
    {
        require_once dirname(__DIR__) . '/Services/PageClassifier.php';
        require_once dirname(__DIR__) . '/Services/GroundedEntityService.php';
        $svc = '\\AhgAIPlugin\\Services\\GroundedEntityService';
        $dry = $this->hasOption('dry-run');

        $a = (string) $this->option('ancestor');
        $root = ctype_digit($a) ? (int) $a : (int) DB::table('slug')->where('slug', $a)->value('object_id');
        $ids = $root ? $svc::scope($root, (int) $this->option('limit')) : [];
        if (!$ids) {
            $this->error('Give --ancestor=<id|slug> of an existing record.');

            return 1;
        }
        if (!\AhgAIPlugin\Services\PageClassifier::gpuHours()) {
            $this->error('Outside 06:00-18:00 SAST: the GPUs are off, run this by day.');

            return 1;
        }
        if (!\AtomFramework\Services\AI\AiGatewayClient::fromSettings()->isConfigured()) {
            $this->error('No AI gateway key is set (AI settings).');

            return 1;
        }
        $allowed = \AtomFramework\Services\AI\AiExclusionService::allowedIds($ids);
        if (count($allowed) < count($ids)) {
            $this->line(sprintf('Skipped %d record(s) excluded from AI processing', count($ids) - count($allowed)));
        }
        if ($this->hasOption('skip-done')) {
            $done = DB::table('ahg_ner_extraction')->where('backend_used', $svc::BACKEND)->whereIn('object_id', $allowed)->pluck('object_id')->map(fn ($i) => (int) $i)->all();
            $allowed = array_values(array_diff($allowed, $done));
        }
        $texts = $svc::texts($allowed);
        $this->line(sprintf('%d record(s) in scope, %d with text to read.', count($ids), count($texts)));

        $g = new \AhgAIPlugin\Services\GroundedEntityService();
        $totals = ['read' => 0, 'failed' => 0, 'proposed' => 0, 'kept' => 0, 'written' => 0];
        foreach ($texts as $id => $text) {
            if (!\AhgAIPlugin\Services\PageClassifier::gpuHours()) {
                $this->line('Reached 18:00 SAST: stopped. Run again by day with --skip-done.');

                break;
            }
            $r = $g->entities($id, $text, !$dry);
            if (null === $r) {
                ++$totals['failed'];
                $this->error("{$id}: no usable answer from the gateway");

                continue;
            }
            ++$totals['read'];
            $totals['proposed'] += $r['proposed'];
            $totals['kept'] += count($r['kept']);
            $totals['written'] += $r['written'];
            $this->line(sprintf(
                '%d: %d named, %d printed in the text%s',
                $id,
                $r['proposed'],
                count($r['kept']),
                $dry ? ': ' . implode('; ', array_map(fn ($e) => $e['type'] . ' ' . $e['value'], $r['kept'])) : ", {$r['written']} new"
            ));
        }
        $this->info(sprintf(
            'Read %d, failed %d. The model named %d, %d were printed in the text, %d new pending entities.',
            $totals['read'],
            $totals['failed'],
            $totals['proposed'],
            $totals['kept'],
            $totals['written']
        ));

        return 0;
    }
}
