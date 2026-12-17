<?php

namespace AtomFramework\Console\Commands\Ai;

use AtomFramework\Console\BaseCommand;
use Illuminate\Database\Capsule\Manager as DB;

require_once dirname(__DIR__).'/Services/BatchProposal.php';

/**
 * CLI command for batch summarization. Summaries go to Suggestion Review unless --direct (#336).
 */
class SummarizeCommand extends BaseCommand
{
    protected string $name = 'ai:summarize';
    protected string $description = 'Generate summaries for archival records';
    protected string $detailedDescription = <<<'EOF'
    Generate AI summaries for archival records using PDF text extraction. Each summary
    is filed in AI Tools > Suggestion Review for a person to approve, edit or reject;
    --direct writes it straight into the record instead (the old behaviour).

    Examples:
      php bin/atom ai:summarize --all-empty --limit=50
      php bin/atom ai:summarize --object=12345
      php bin/atom ai:summarize --repository=5 --field=scope_and_content
    EOF;

    protected function configure(): void
    {
        $this->addOption('object', null, 'Process specific object ID');
        $this->addOption('repository', null, 'Process all in repository ID');
        $this->addOption('all-empty', null, 'Process records with empty summary');
        $this->addOption('limit', null, 'Maximum to process', '100');
        $this->addOption('dry-run', null, 'Show what would be processed');
        $this->addOption('field', null, 'Target field', 'scope_and_content');
        $this->addOption('direct', null, 'Write summaries straight into the records instead of the review queue');
    }

    protected function handle(): int
    {
        $this->info('Starting summarization task');

        $settings = $this->getSettings('summarize');
        if (($settings['enabled'] ?? '1') !== '1') {
            $this->error('Summarization disabled');
            return 1;
        }

        $targetField = $this->option('field') ?: ($settings['target_field'] ?? 'scope_and_content');
        $direct = $this->hasOption('direct');
        if (!$direct && !\BatchProposal::fieldAllowed($targetField)) {
            $this->error("Field $targetField cannot go through review; use --direct to write it straight into records");
            return 1;
        }
        $objectIds = $this->getObjectsToProcess($targetField);

        if (empty($objectIds)) {
            $this->info('No objects to process');
            return 0;
        }

        $this->info(sprintf('Found %d objects', count($objectIds)));

        if ($this->hasOption('dry-run')) {
            foreach ($objectIds as $id) {
                $this->line("  Would process: $id");
            }
            return 0;
        }

        $generalSettings = $this->getSettings('general');
        $processed = 0;
        $queued = 0;
        $errors = 0;

        foreach ($objectIds as $objectId) {
            if ($processed >= (int) ($this->option('limit') ?: 100)) {
                break;
            }

            try {
                $outcome = $this->processObject($objectId, array_merge($generalSettings, $settings), $targetField, $direct);
                $this->line('  '.ucfirst($outcome).": $objectId");
                $processed++;
                if ('queued for review' === $outcome) {
                    $queued++;
                }
            } catch (\Exception $e) {
                $this->error('Error: ' . $e->getMessage());
                $errors++;
            }
        }

        $this->info(sprintf('Done: %d processed, %d queued for review, %d errors', $processed, $queued, $errors));
        return 0;
    }

    private function getSettings(string $feature): array
    {
        $settings = [];
        $rows = DB::table('ahg_ai_settings')
            ->where('feature', $feature)
            ->get();
        foreach ($rows as $row) {
            $settings[$row->setting_key] = $row->setting_value;
        }
        return $settings;
    }

    private function getObjectsToProcess(string $targetField): array
    {
        if ($this->option('object')) {
            $id = (int) $this->option('object');
            // Records excluded from AI processing are left alone (catalogue#334).
            if (\AtomFramework\Services\AI\AiExclusionService::isExcluded($id)) {
                $this->warning(sprintf('Record %d is excluded from AI processing; nothing to do.', $id));

                return [];
            }

            return [$id];
        }

        $query = DB::table('information_object as io')
            ->join('information_object_i18n as ioi', 'io.id', '=', 'ioi.id')
            ->select('io.id')
            ->where('io.id', '!=', \QubitInformationObject::ROOT_ID);

        if ($this->option('repository')) {
            $query->where('io.repository_id', (int) $this->option('repository'));
        }

        if ($this->hasOption('all-empty')) {
            $query->where(function ($q) use ($targetField) {
                $q->whereNull("ioi.$targetField")->orWhere("ioi.$targetField", '');
            });
        }

        // Pages past records excluded from AI processing (catalogue#334), so they cannot
        // use up the limit on every run.
        $ids = \AtomFramework\Services\AI\AiExclusionService::takeAllowed($query, 'io.id', (int) ($this->option('limit') ?: 100), $skipped);
        if ($skipped) {
            $this->info(sprintf('Skipped %d record(s) excluded from AI processing', $skipped));
        }

        return $ids;
    }

    private function processObject(int $objectId, array $settings, string $targetField, bool $direct = false): string
    {
        $io = \QubitInformationObject::getById($objectId);
        if (!$io) {
            throw new \Exception('Not found');
        }

        if (!$direct && \BatchProposal::pending($objectId, $targetField, $io->sourceCulture ?: 'en', 'summary')) {
            return 'already waiting for review';
        }

        $text = $this->extractText($io);
        if (strlen($text) < 200) {
            throw new \Exception('Text too short');
        }

        $apiUrl = rtrim($settings['api_url'], '/') . '/summarize';

        $ch = curl_init($apiUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode([
                'text' => $text,
                'max_length' => (int) ($settings['max_length'] ?? 500),
                'min_length' => (int) ($settings['min_length'] ?? 100),
            ]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-API-Key: ' . ($settings['api_key'] ?? '')],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 120,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            throw new \Exception("API error: HTTP $httpCode");
        }

        $data = json_decode($response, true);
        if (!isset($data['summary'])) {
            throw new \Exception('Invalid response');
        }

        $model = (string) ($data['model'] ?? 'ahg-ai summarizer');
        \BatchProposal::recordInference('SUMMARIZE', $model, $text, $data['summary'], $objectId, $targetField, $apiUrl);

        if (!$direct) {
            $id = \BatchProposal::propose($objectId, $data['summary'], $targetField, $io->sourceCulture ?: 'en', 'summary', $model,
                "Batch summary (ai:summarize) of the record's PDF text.");

            return $id ? 'queued for review' : 'already waiting for review';
        }

        $setter = 'set' . str_replace('_', '', ucwords($targetField, '_'));
        $io->$setter($data['summary']);
        $io->save();

        return 'written';
    }

    private function extractText($io): string
    {
        $text = '';
        foreach ($io->digitalObjectsRelatedByobjectId as $do) {
            if ($do->mimeType === 'application/pdf') {
                $path = $do->getAbsolutePath();
                if (file_exists($path)) {
                    $tmp = tempnam(sys_get_temp_dir(), 'pdf_');
                    exec('pdftotext -enc UTF-8 ' . escapeshellarg($path) . ' ' . escapeshellarg($tmp));
                    if (file_exists($tmp)) {
                        $text = file_get_contents($tmp);
                        unlink($tmp);
                    }
                }
                break;
            }
        }
        return $text;
    }
}
