<?php
require_once dirname(__DIR__).'/Services/BatchProposal.php';

/**
 * CLI task for batch summarization. Summaries go to Suggestion Review unless --direct (#336).
 */
class aiSummarizeTask extends sfBaseTask
{
    protected function configure()
    {
        $this->addOptions([
            new sfCommandOption('application', null, sfCommandOption::PARAMETER_OPTIONAL, 'The application name', 'qubit'),
            new sfCommandOption('env', null, sfCommandOption::PARAMETER_REQUIRED, 'The environment', 'cli'),
            new sfCommandOption('object', null, sfCommandOption::PARAMETER_OPTIONAL, 'Process specific object ID'),
            new sfCommandOption('repository', null, sfCommandOption::PARAMETER_OPTIONAL, 'Process all in repository ID'),
            new sfCommandOption('all-empty', null, sfCommandOption::PARAMETER_NONE, 'Process records with empty summary'),
            new sfCommandOption('limit', null, sfCommandOption::PARAMETER_OPTIONAL, 'Maximum to process', 100),
            new sfCommandOption('dry-run', null, sfCommandOption::PARAMETER_NONE, 'Show what would be processed'),
            new sfCommandOption('field', null, sfCommandOption::PARAMETER_OPTIONAL, 'Target field', 'scope_and_content'),
            new sfCommandOption('direct', null, sfCommandOption::PARAMETER_NONE, 'Write summaries straight into the records instead of the review queue'),
        ]);
        $this->namespace = 'ai';
        $this->name = 'summarize';
        $this->briefDescription = 'Generate summaries for archival records';
        $this->detailedDescription = <<<EOD
The [ai:summarize|INFO] task generates AI summaries for records. Each summary is
filed in AI Tools > Suggestion Review for a person to approve, edit or reject;
--direct writes it straight into the record instead (the old behaviour).

Examples:
  [php symfony ai:summarize --all-empty --limit=50|INFO]
  [php symfony ai:summarize --object=12345|INFO]
EOD;
    }

    public function execute($arguments = [], $options = [])
    {
        sfContext::createInstance($this->configuration);
        \AhgCore\Core\AhgDb::init();

        $this->logSection('ai', 'Starting summarization task');

        $settings = $this->getSettings('summarize');
        if (($settings['enabled'] ?? '1') !== '1') {
            $this->logSection('ai', 'Summarization disabled', null, 'ERROR');
            return 1;
        }

        $targetField = $options['field'] ?: ($settings['target_field'] ?? 'scope_and_content');
        $direct = !empty($options['direct']);
        if (!$direct && !BatchProposal::fieldAllowed($targetField)) {
            $this->logSection('ai', "Field $targetField cannot go through review; use --direct to write it straight into records", null, 'ERROR');
            return 1;
        }
        $objectIds = $this->getObjectsToProcess($options, $targetField);

        if (empty($objectIds)) {
            $this->logSection('ai', 'No objects to process');
            return 0;
        }

        $this->logSection('ai', sprintf('Found %d objects', count($objectIds)));

        if ($options['dry-run']) {
            foreach ($objectIds as $id) {
                $this->logSection('ai', "Would process: $id");
            }
            return 0;
        }

        $generalSettings = $this->getSettings('general');
        $processed = 0;
        $queued = 0;
        $errors = 0;

        foreach ($objectIds as $objectId) {
            if ($processed >= (int)($options['limit'] ?: 100)) {
                break;
            }

            try {
                $outcome = $this->processObject($objectId, array_merge($generalSettings, $settings), $targetField, $direct);
                $this->logSection('ai', ucfirst($outcome).": $objectId");
                $processed++;
                if ('queued for review' === $outcome) {
                    $queued++;
                }
            } catch (Exception $e) {
                $this->logSection('ai', "Error: " . $e->getMessage(), null, 'ERROR');
                $errors++;
            }
        }

        $this->logSection('ai', sprintf('Done: %d processed, %d queued for review, %d errors', $processed, $queued, $errors));
        return 0;
    }

    protected function getSettings(string $feature): array
    {
        $settings = [];
        $rows = \Illuminate\Database\Capsule\Manager::table('ahg_ai_settings')
            ->where('feature', $feature)
            ->get();
        foreach ($rows as $row) {
            $settings[$row->setting_key] = $row->setting_value;
        }
        return $settings;
    }

    protected function getObjectsToProcess($options, $targetField)
    {
        $db = \Illuminate\Database\Capsule\Manager::connection();

        if (!empty($options['object'])) {
            $id = (int) $options['object'];
            // Records excluded from AI processing are left alone (catalogue#334).
            if (\AtomFramework\Services\AI\AiExclusionService::isExcluded($id)) {
                $this->logSection('ai', sprintf('Record %d is excluded from AI processing; nothing to do.', $id));

                return [];
            }

            return [$id];
        }

        $query = $db->table('information_object as io')
            ->join('information_object_i18n as ioi', 'io.id', '=', 'ioi.id')
            ->select('io.id')
            ->where('io.id', '!=', QubitInformationObject::ROOT_ID);

        if (!empty($options['repository'])) {
            $query->where('io.repository_id', (int)$options['repository']);
        }

        if ($options['all-empty']) {
            $query->where(function ($q) use ($targetField) {
                $q->whereNull("ioi.$targetField")->orWhere("ioi.$targetField", '');
            });
        }

        // Pages past records excluded from AI processing (catalogue#334), so they cannot
        // use up the limit on every run.
        $ids = \AtomFramework\Services\AI\AiExclusionService::takeAllowed($query, 'io.id', (int)($options['limit'] ?: 100), $skipped);
        if ($skipped) {
            $this->logSection('ai', sprintf('Skipped %d record(s) excluded from AI processing', $skipped));
        }

        return $ids;
    }

    protected function processObject($objectId, $settings, $targetField, $direct = false)
    {
        $io = QubitInformationObject::getById($objectId);
        if (!$io) {
            throw new Exception("Not found");
        }

        if (!$direct && BatchProposal::pending((int) $objectId, $targetField, $io->sourceCulture ?: 'en', 'summary')) {
            return 'already waiting for review';
        }

        $text = $this->extractText($io);
        if (strlen($text) < 200) {
            throw new Exception("Text too short");
        }

        $apiUrl = rtrim($settings['api_url'], '/') . '/summarize';

        $ch = curl_init($apiUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode([
                'text' => $text,
                'max_length' => (int)($settings['max_length'] ?? 500),
                'min_length' => (int)($settings['min_length'] ?? 100)
            ]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-API-Key: ' . ($settings['api_key'] ?? '')],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 120
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            throw new Exception("API error: HTTP $httpCode");
        }

        $data = json_decode($response, true);
        if (!isset($data['summary'])) {
            throw new Exception("Invalid response");
        }

        $model = (string) ($data['model'] ?? 'ahg-ai summarizer');
        BatchProposal::recordInference('SUMMARIZE', $model, $text, $data['summary'], (int) $objectId, $targetField, $apiUrl);

        if (!$direct) {
            $id = BatchProposal::propose((int) $objectId, $data['summary'], $targetField, $io->sourceCulture ?: 'en', 'summary', $model,
                'Batch summary (ai:summarize) of the record\'s PDF text.');

            return $id ? 'queued for review' : 'already waiting for review';
        }

        $setter = 'set' . str_replace('_', '', ucwords($targetField, '_'));
        $io->$setter($data['summary']);
        $io->save();

        return 'written';
    }

    protected function extractText($io)
    {
        $text = '';
        foreach ($io->digitalObjectsRelatedByobjectId as $do) {
            if ($do->mimeType === 'application/pdf') {
                $path = $do->getAbsolutePath();
                if (file_exists($path)) {
                    $tmp = tempnam(sys_get_temp_dir(), 'pdf_');
                    exec("pdftotext -enc UTF-8 " . escapeshellarg($path) . " " . escapeshellarg($tmp));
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
