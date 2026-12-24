<?php

/**
 * ai:grounded-entities - names found in each record's own text, kept only
 * when printed word for word, written as pending entities for the entity review
 * screen (atom-ahg-plugins#196, twin of heratio#1524).
 *
 * Uses the LLM through the AHG AI gateway, so it runs only between 06:00 and
 * 18:00 SAST (the GPUs are off at night). Records excluded from AI processing
 * are left alone. The place names it finds are checked on /ai/places.
 */
class aiGroundedEntitiesTask extends sfBaseTask
{
    protected function configure()
    {
        $this->addOptions([
            new sfCommandOption('application', null, sfCommandOption::PARAMETER_OPTIONAL, 'The application name', 'qubit'),
            new sfCommandOption('env', null, sfCommandOption::PARAMETER_REQUIRED, 'The environment', 'cli'),
            new sfCommandOption('ancestor', null, sfCommandOption::PARAMETER_REQUIRED, 'Collection or fonds (id or slug)'),
            new sfCommandOption('limit', null, sfCommandOption::PARAMETER_OPTIONAL, 'Most records to read', 20000),
            new sfCommandOption('skip-done', null, sfCommandOption::PARAMETER_NONE, 'Skip records already read this way'),
            new sfCommandOption('dry-run', null, sfCommandOption::PARAMETER_NONE, 'Show the names, write nothing'),
        ]);
        $this->namespace = 'ai';
        $this->name = 'grounded-entities';
        $this->briefDescription = 'Find names printed in each record\'s text (grounded, by printed form) for review';
        $this->detailedDescription = <<<'EOD'
Examples:
  [php symfony ai:grounded-entities --ancestor=brenthurst-cuttings --skip-done|INFO]
  [php symfony ai:grounded-entities --ancestor=913567 --limit=20 --dry-run|INFO]
EOD;
    }

    public function execute($arguments = [], $options = [])
    {
        sfContext::createInstance($this->configuration);
        \AhgCore\Core\AhgDb::init();
        require_once dirname(__DIR__) . '/Services/PageClassifier.php';
        require_once dirname(__DIR__) . '/Services/GroundedEntityService.php';
        $DB = \Illuminate\Database\Capsule\Manager::class;
        $svc = '\\AhgAIPlugin\\Services\\GroundedEntityService';

        $a = (string) $options['ancestor'];
        $root = ctype_digit($a) ? (int) $a : (int) $DB::table('slug')->where('slug', $a)->value('object_id');
        $ids = $root ? $svc::scope($root, (int) $options['limit']) : [];
        if (!$ids) {
            $this->logSection('names', 'Give --ancestor=<id|slug> of an existing record.', null, 'ERROR');

            return 1;
        }
        if (!\AhgAIPlugin\Services\PageClassifier::gpuHours()) {
            $this->logSection('names', 'Outside 06:00-18:00 SAST: the GPUs are off, run this by day.', null, 'ERROR');

            return 1;
        }
        if (!\AtomFramework\Services\AI\AiGatewayClient::fromSettings()->isConfigured()) {
            $this->logSection('names', 'No AI gateway key is set (AI settings).', null, 'ERROR');

            return 1;
        }
        $allowed = \AtomFramework\Services\AI\AiExclusionService::allowedIds($ids);
        if (count($allowed) < count($ids)) {
            $this->logSection('names', sprintf('Skipped %d record(s) excluded from AI processing', count($ids) - count($allowed)));
        }
        if ($options['skip-done']) {
            $done = $DB::table('ahg_ner_extraction')->where('backend_used', $svc::BACKEND)->whereIn('object_id', $allowed)->pluck('object_id')->map(fn ($i) => (int) $i)->all();
            $allowed = array_values(array_diff($allowed, $done));
        }
        $texts = $svc::texts($allowed);
        $this->logSection('names', sprintf('%d record(s) in scope, %d with text to read.', count($ids), count($texts)));

        $g = new \AhgAIPlugin\Services\GroundedEntityService();
        $totals = ['read' => 0, 'failed' => 0, 'proposed' => 0, 'kept' => 0, 'written' => 0];
        foreach ($texts as $id => $text) {
            if (!\AhgAIPlugin\Services\PageClassifier::gpuHours()) {
                $this->logSection('names', 'Reached 18:00 SAST: stopped. Run again by day with --skip-done.');

                break;
            }
            $r = $g->entities($id, $text, !$options['dry-run']);
            if (null === $r) {
                ++$totals['failed'];
                $this->logSection('names', "{$id}: no usable answer from the gateway", null, 'ERROR');

                continue;
            }
            ++$totals['read'];
            $totals['proposed'] += $r['proposed'];
            $totals['kept'] += count($r['kept']);
            $totals['written'] += $r['written'];
            $this->logSection('names', sprintf(
                '%d: %d named, %d printed in the text%s',
                $id,
                $r['proposed'],
                count($r['kept']),
                $options['dry-run'] ? ': ' . implode('; ', array_map(fn ($e) => $e['type'] . ' ' . $e['value'], $r['kept'])) : ", {$r['written']} new"
            ));
        }
        $this->logSection('names', sprintf(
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
