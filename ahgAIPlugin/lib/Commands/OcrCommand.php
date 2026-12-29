<?php

namespace AtomFramework\Console\Commands\Ai;

use AtomFramework\Console\BaseCommand;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * bin/atom ai:ocr - the same run as the Symfony task ai:ocr (lib/task/aiOcrTask),
 * for sites whose php symfony does not list plugin tasks (stock base AtoM).
 * OCR the image digital objects of records with the engine set on /ai/ocr:
 * Tesseract, or the vision model through the AHG AI gateway with Tesseract as
 * cross-check (atom-ahg-plugins#194).
 */
class OcrCommand extends BaseCommand
{
    protected string $name = 'ai:ocr';
    protected string $description = 'OCR records\' images with the configured engine (Tesseract or vision model)';
    protected string $detailedDescription = <<<'EOF'
    Stores the text in iiif_ocr_text like the OCR job does; flagged strips are listed
    on /ai/ocr for a person to check. --dry-run prints the text and stores nothing.

    Examples:
      php bin/atom ai:ocr --slug=cutting-0412 --dry-run
      php bin/atom ai:ocr --id=913567,913568
    EOF;

    protected function configure(): void
    {
        $this->addOption('slug', null, 'Record slugs, comma-separated');
        $this->addOption('id', null, 'Record ids, comma-separated');
        $this->addOption('dry-run', null, 'Print the text, store and log nothing');
    }

    protected function handle(): int
    {
        require_once dirname(__DIR__) . '/Services/PageClassifier.php';
        require_once dirname(__DIR__) . '/Services/VisionOcrService.php';

        $ids = array_filter(array_map('intval', explode(',', (string) $this->option('id'))));
        if ($slugs = (string) $this->option('slug')) {
            $ids = array_merge($ids, DB::table('slug')->whereIn('slug', array_map('trim', explode(',', $slugs)))->pluck('object_id')->map(fn ($i) => (int) $i)->all());
        }
        if (!$ids) {
            $this->error('Name records with --slug or --id');

            return 1;
        }
        $dry = $this->hasOption('dry-run');
        $vision = new \AhgAIPlugin\Services\VisionOcrService();
        $this->info('Engine: ' . $vision->engine());
        $root = rtrim($this->getAtomRoot(), '/');
        foreach (array_unique($ids) as $id) {
            $dos = DB::table('digital_object')->where('object_id', $id)->whereNull('parent_id')->where('mime_type', 'like', 'image/%')->orderBy('id')->get(['id', 'path', 'name']);
            if (!count($dos)) {
                $this->line("{$id}: no image master file");

                continue;
            }
            foreach ($dos as $do) {
                $file = $root . '/' . ltrim((string) $do->path, '/') . $do->name;
                if (!is_file($file)) {
                    $this->error("{$id}: file missing: {$file}");

                    continue;
                }
                $t = microtime(true);
                $r = $vision->ocrFile($file, $id);
                $this->line(sprintf(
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
                        $this->line(sprintf('  strip %d (%d-%d px) flagged: %s', $i + 1, $s['y0'], $s['y1'], implode(', ', $s['reasons'])));
                    }
                }
                if ($dry) {
                    echo $r['text'] . "\n";

                    continue;
                }
                \AhgAIPlugin\Services\VisionOcrService::logRun($id, (int) $do->id, $r);
                if ('' !== trim($r['text']) && DB::schema()->hasTable('iiif_ocr_text')) {
                    DB::table('iiif_ocr_text')->updateOrInsert(
                        ['digital_object_id' => $do->id],
                        ['object_id' => $id, 'full_text' => $r['text'], 'format' => 'plain', 'updated_at' => date('Y-m-d H:i:s')]
                    );
                }
            }
        }

        return 0;
    }
}
