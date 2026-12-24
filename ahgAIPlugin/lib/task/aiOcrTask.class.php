<?php

/**
 * ai:ocr - OCR the image digital objects of records with the engine set on
 * /ai/ocr: Tesseract (the default), or the vision model through the AHG AI
 * gateway with Tesseract as cross-check (atom-ahg-plugins#194, twin of
 * heratio#1522). Stores the text in iiif_ocr_text like the OCR job does;
 * flagged strips are listed on /ai/ocr for a person to check.
 */
class aiOcrTask extends sfBaseTask
{
    protected function configure()
    {
        $this->addOptions([
            new sfCommandOption('application', null, sfCommandOption::PARAMETER_OPTIONAL, 'The application name', 'qubit'),
            new sfCommandOption('env', null, sfCommandOption::PARAMETER_REQUIRED, 'The environment', 'cli'),
            new sfCommandOption('slug', null, sfCommandOption::PARAMETER_OPTIONAL, 'Record slugs, comma-separated'),
            new sfCommandOption('id', null, sfCommandOption::PARAMETER_OPTIONAL, 'Record ids, comma-separated'),
            new sfCommandOption('dry-run', null, sfCommandOption::PARAMETER_NONE, 'Print the text, store and log nothing'),
        ]);
        $this->namespace = 'ai';
        $this->name = 'ocr';
        $this->briefDescription = 'OCR records\' images with the configured engine (Tesseract or vision model)';
        $this->detailedDescription = <<<'EOD'
Examples:
  [php symfony ai:ocr --slug=cutting-0412 --dry-run|INFO]
  [php symfony ai:ocr --id=913567,913568|INFO]
EOD;
    }

    public function execute($arguments = [], $options = [])
    {
        sfContext::createInstance($this->configuration);
        \AhgCore\Core\AhgDb::init();
        require_once dirname(__DIR__) . '/Services/PageClassifier.php';
        require_once dirname(__DIR__) . '/Services/VisionOcrService.php';
        $DB = \Illuminate\Database\Capsule\Manager::class;

        $ids = array_filter(array_map('intval', explode(',', (string) $options['id'])));
        if ($options['slug']) {
            $ids = array_merge($ids, $DB::table('slug')->whereIn('slug', array_map('trim', explode(',', $options['slug'])))->pluck('object_id')->map(fn ($i) => (int) $i)->all());
        }
        if (!$ids) {
            $this->logSection('ocr', 'Name records with --slug or --id', null, 'ERROR');

            return 1;
        }
        $vision = new \AhgAIPlugin\Services\VisionOcrService();
        $this->logSection('ocr', 'Engine: ' . $vision->engine());
        $root = rtrim((string) sfConfig::get('sf_root_dir'), '/');
        foreach (array_unique($ids) as $id) {
            $dos = $DB::table('digital_object')->where('object_id', $id)->whereNull('parent_id')->where('mime_type', 'like', 'image/%')->orderBy('id')->get(['id', 'path', 'name']);
            if (!count($dos)) {
                $this->logSection('ocr', "{$id}: no image master file");

                continue;
            }
            foreach ($dos as $do) {
                $file = $root . '/' . ltrim((string) $do->path, '/') . $do->name;
                if (!is_file($file)) {
                    $this->logSection('ocr', "{$id}: file missing: {$file}", null, 'ERROR');

                    continue;
                }
                $t = microtime(true);
                $r = $vision->ocrFile($file, $id);
                $this->logSection('ocr', sprintf(
                    '%d: %s%s, %d strip(s), %d flagged, %d characters, %.1f s%s',
                    $id,
                    $r['engine'],
                    $r['model'] ? " ({$r['model']})" : '',
                    count($r['strips']),
                    $r['flagged'],
                    mb_strlen($r['text']),
                    microtime(true) - $t,
                    $r['note'] ? " - {$r['note']}" : ''
                ));
                foreach ($r['strips'] as $i => $s) {
                    if ($s['flagged']) {
                        $this->logSection('ocr', sprintf('  strip %d (%d-%d px) flagged: %s', $i + 1, $s['y0'], $s['y1'], implode(', ', $s['reasons'])));
                    }
                }
                if ($options['dry-run']) {
                    echo $r['text'] . "\n";

                    continue;
                }
                \AhgAIPlugin\Services\VisionOcrService::logRun($id, (int) $do->id, $r);
                if ('' !== trim($r['text']) && $DB::schema()->hasTable('iiif_ocr_text')) {
                    $DB::table('iiif_ocr_text')->updateOrInsert(
                        ['digital_object_id' => $do->id],
                        ['object_id' => $id, 'full_text' => $r['text'], 'format' => 'plain', 'updated_at' => date('Y-m-d H:i:s')]
                    );
                }
            }
        }

        return 0;
    }
}
