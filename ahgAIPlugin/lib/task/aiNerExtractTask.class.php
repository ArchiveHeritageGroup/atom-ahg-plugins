<?php
/**
 * CLI task for batch NER extraction
 */
class aiNerExtractTask extends sfBaseTask
{
    protected function configure()
    {
        $this->addOptions([
            new sfCommandOption('application', null, sfCommandOption::PARAMETER_OPTIONAL, 'The application name', 'qubit'),
            new sfCommandOption('env', null, sfCommandOption::PARAMETER_REQUIRED, 'The environment', 'cli'),
            new sfCommandOption('object', null, sfCommandOption::PARAMETER_OPTIONAL, 'Process specific object ID'),
            new sfCommandOption('repository', null, sfCommandOption::PARAMETER_OPTIONAL, 'Process all objects in repository ID'),
            new sfCommandOption('all', null, sfCommandOption::PARAMETER_NONE, 'Process all unprocessed objects'),
            new sfCommandOption('uploaded-today', null, sfCommandOption::PARAMETER_NONE, 'Process objects uploaded today'),
            new sfCommandOption('limit', null, sfCommandOption::PARAMETER_OPTIONAL, 'Maximum number to process', 100),
            new sfCommandOption('dry-run', null, sfCommandOption::PARAMETER_NONE, 'Show what would be processed'),
            new sfCommandOption('queue', null, sfCommandOption::PARAMETER_NONE, 'Queue jobs instead of direct processing'),
            new sfCommandOption('with-pdf', null, sfCommandOption::PARAMETER_NONE, 'Extract text from PDFs (slower but more content)'),
        ]);
        $this->namespace = 'ai';
        $this->name = 'ner-extract';
        $this->briefDescription = 'Extract named entities from archival records';
        $this->detailedDescription = <<<EOD
The [ai:ner-extract|INFO] task extracts named entities from records.

Examples:
  [php symfony ai:ner-extract --all --limit=100|INFO]
  [php symfony ai:ner-extract --all --with-pdf --limit=100|INFO]
  [php symfony ai:ner-extract --object=12345|INFO]
EOD;
    }

    public function execute($arguments = [], $options = [])
    {
        sfContext::createInstance($this->configuration);
        \AhgCore\Core\AhgDb::init();

        $this->logSection('ai', 'Starting NER extraction task');
        if ($options['with-pdf']) {
            $this->logSection('ai', 'PDF extraction enabled');
        }

        $nerSettings = $this->getSettings('ner');
        if (($nerSettings['enabled'] ?? '1') !== '1') {
            $this->logSection('ai', 'NER is disabled in settings', null, 'ERROR');
            return 1;
        }

        $objectIds = $this->getObjectsToProcess($options);
        if (empty($objectIds)) {
            $this->logSection('ai', 'No objects found to process');
            return 0;
        }

        $this->logSection('ai', sprintf('Found %d objects to process', count($objectIds)));

        if ($options['dry-run']) {
            foreach ($objectIds as $id) {
                $this->logSection('ai', "Would process: $id");
            }
            return 0;
        }

        $generalSettings = $this->getSettings('general');
        $settings = array_merge($generalSettings, $nerSettings);

        $processed = 0;
        $errors = 0;
        $limit = (int)($options['limit'] ?: 100);
        $withPdf = $options['with-pdf'] || ($settings['extract_from_pdf'] ?? '0') === '1';

        foreach ($objectIds as $objectId) {
            if ($processed >= $limit) {
                break;
            }

            try {
                if ($options['queue']) {
                    $this->queueJob($objectId);
                    $this->logSection('ai', "Queued: $objectId");
                } else {
                    $this->processObject($objectId, $settings, $withPdf);
                    $this->logSection('ai', "Processed: $objectId");
                }
                $processed++;
            } catch (Exception $e) {
                $this->logSection('ai', "Error on $objectId: " . $e->getMessage(), null, 'ERROR');
                $errors++;
            }
        }

        $this->logSection('ai', sprintf('Done: %d processed, %d errors', $processed, $errors));
        return $errors > 0 ? 1 : 0;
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

    protected function getObjectsToProcess($options)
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
            ->select('io.id')
            ->where('io.id', '!=', QubitInformationObject::ROOT_ID);

        if (!empty($options['repository'])) {
            $query->where('io.repository_id', (int)$options['repository']);
        }

        if ($options['uploaded-today']) {
            $query->whereDate('io.created_at', '=', date('Y-m-d'));
        }

        if ($options['all'] || $options['uploaded-today']) {
            $query->leftJoin('ahg_ner_extraction as ne', 'io.id', '=', 'ne.object_id')
                  ->whereNull('ne.id');
        }

        // Pages past records excluded from AI processing (catalogue#334), so they cannot
        // use up the limit on every run.
        $ids = \AtomFramework\Services\AI\AiExclusionService::takeAllowed($query, 'io.id', (int)($options['limit'] ?: 100), $skipped);
        if ($skipped) {
            $this->logSection('ai', sprintf('Skipped %d record(s) excluded from AI processing', $skipped));
        }

        return $ids;
    }

    protected function queueJob($objectId)
    {
        $job = new QubitJob();
        $job->name = 'arNerExtractJob';
        $job->setParameter('objectId', $objectId);
        $job->setParameter('runNer', true);
        $job->setParameter('runSummarize', false);
        $job->save();
    }

    protected function processObject($objectId, $settings, $withPdf = false)
    {
        $io = QubitInformationObject::getById($objectId);
        if (!$io) {
            throw new Exception("Not found");
        }

        $text = $this->extractText($io, $withPdf);
        if (empty($text) || strlen($text) < 10) {
            // Still create extraction record but with 0 entities
            $this->storeEntities($objectId, [], null);
            return;
        }

        $this->callNerApi($objectId, $text, $settings);
    }

    protected function extractText($io, $withPdf = false)
    {
        $text = '';

        // Get metadata text
        foreach (['title', 'scopeAndContent', 'archivalHistory'] as $field) {
            $getter = 'get' . ucfirst($field);
            $val = $io->$getter(['fallback' => true]);
            if ($val) {
                $text .= $val . "\n";
            }
        }

        // Extract from PDF if enabled
        if ($withPdf) {
            foreach ($io->digitalObjectsRelatedByobjectId as $do) {
                if ($do->mimeType === 'application/pdf') {
                    $pdfText = $this->extractPdfText($do);
                    if (!empty($pdfText)) {
                        $text .= "\n" . $pdfText;
                    }
                    break; // Only process first PDF
                }
            }
        }

        return trim($text);
    }

    protected function extractPdfText($digitalObject)
    {
        $path = $digitalObject->path;
        $basePath = sfConfig::get('sf_root_dir') . $path;

        $pdfFile = null;
        if (is_dir($basePath)) {
            $files = glob($basePath . '*.pdf');
            if (!empty($files)) {
                $pdfFile = $files[0];
            }
        }

        if (!$pdfFile || !file_exists($pdfFile)) {
            return '';
        }

        $tempFile = tempnam(sys_get_temp_dir(), 'pdf_');
        exec(sprintf(
            'pdftotext -enc UTF-8 %s %s 2>/dev/null',
            escapeshellarg($pdfFile),
            escapeshellarg($tempFile)
        ));

        $text = '';
        if (file_exists($tempFile)) {
            $text = file_get_contents($tempFile);
            unlink($tempFile);
        }

        // Limit text length to avoid API timeouts
        if (strlen($text) > 50000) {
            $text = substr($text, 0, 50000);
        }

        return $text;
    }

    protected function callNerApi($objectId, $text, $settings)
    {
        $apiUrl = rtrim($settings['api_url'], '/') . '/ner/extract';

        $ch = curl_init($apiUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['text' => $text]),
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
        if (!isset($data['entities'])) {
            throw new Exception("Invalid response");
        }

        // entities_v2 is the flat per-entity list from the new API response.
        // Absent on pre-deploy versions - storeEntities() falls back to null scores.
        $entitiesV2 = $data['entities_v2'] ?? null;
        $this->storeEntities($objectId, $data['entities'], $entitiesV2);
    }

    /**
     * Store NER entities.
     *
     * When $entitiesV2 is a non-empty array, each entry carries a real
     * per-entity score and confidence is written from that (real float or null).
     * When $entitiesV2 is null/empty, the legacy dict is iterated and
     * confidence is written as null - no fabricated 0.95.
     *
     * @param int        $objectId
     * @param array      $entities    legacy {TYPE: [values]} dict
     * @param array|null $entitiesV2  flat list of {value,type,offset_start,offset_end,score}
     */
    protected function storeEntities($objectId, $entities, ?array $entitiesV2 = null)
    {
        $db = \Illuminate\Database\Capsule\Manager::connection();
        $useV2 = is_array($entitiesV2) && !empty($entitiesV2);

        if ($useV2) {
            $totalCount = count($entitiesV2);
        } else {
            $totalCount = 0;
            foreach ($entities as $type => $values) {
                if (is_array($values)) {
                    $totalCount += count($values);
                }
            }
        }

        $extractionId = $db->table('ahg_ner_extraction')->insertGetId([
            'object_id' => $objectId,
            'backend_used' => 'local',
            'status' => 'completed',
            'entity_count' => $totalCount,
            'extracted_at' => date('Y-m-d H:i:s')
        ]);

        if ($useV2) {
            foreach ($entitiesV2 as $rec) {
                if (!is_array($rec) || !isset($rec['value'], $rec['type'])) {
                    continue;
                }
                $score = isset($rec['score']) && $rec['score'] !== null
                    ? (float) $rec['score']
                    : null;

                $db->table('ahg_ner_entity')->insert([
                    'extraction_id' => $extractionId,
                    'object_id' => $objectId,
                    'entity_type' => $rec['type'],
                    'entity_value' => $rec['value'],
                    'confidence' => $score,
                    'status' => 'pending',
                    'created_at' => date('Y-m-d H:i:s')
                ]);
            }
            return;
        }

        foreach ($entities as $type => $values) {
            if (!is_array($values)) {
                continue;
            }
            foreach ($values as $value) {
                $db->table('ahg_ner_entity')->insert([
                    'extraction_id' => $extractionId,
                    'object_id' => $objectId,
                    'entity_type' => $type,
                    'entity_value' => $value,
                    'confidence' => null,  // no fabricated score
                    'status' => 'pending',
                    'created_at' => date('Y-m-d H:i:s')
                ]);
            }
        }
    }
}