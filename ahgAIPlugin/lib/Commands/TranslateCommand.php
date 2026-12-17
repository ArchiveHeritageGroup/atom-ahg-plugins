<?php

namespace AtomFramework\Console\Commands\Ai;

use AtomFramework\Console\BaseCommand;
use Illuminate\Database\Capsule\Manager as DB;

require_once dirname(__DIR__).'/Services/BatchProposal.php';

/**
 * CLI command for batch translation using Argos Translate. Translations go to
 * Suggestion Review unless --direct (#336).
 */
class TranslateCommand extends BaseCommand
{
    protected string $name = 'ai:translate';
    protected string $description = 'Translate archival records between cultures';
    protected string $detailedDescription = <<<'EOF'
    Translate records using Argos Translate (offline). Each translated field is filed in
    AI Tools > Suggestion Review for a person to approve, edit or reject; --direct
    writes it straight into the record instead.

    Examples:
      php bin/atom ai:translate --from=en --to=af --object=12345
      php bin/atom ai:translate --from=en --to=af --repository=5 --limit=50
      php bin/atom ai:translate --from=en --to=af --install-package
    EOF;

    protected function configure(): void
    {
        $this->addOption('object', null, 'Translate specific object ID');
        $this->addOption('repository', null, 'Translate all in repository ID');
        $this->addOption('from', null, 'Source culture (e.g., en)');
        $this->addOption('to', null, 'Target culture (e.g., af)');
        $this->addOption('fields', null, 'Fields to translate (comma-separated)', 'title,scope_and_content');
        $this->addOption('limit', null, 'Maximum to translate', '100');
        $this->addOption('dry-run', null, 'Show what would be translated');
        $this->addOption('install-package', null, 'Install language package if missing');
        $this->addOption('direct', null, 'Write translations straight into the records instead of the review queue');
    }

    protected function handle(): int
    {
        $this->info('Starting translation task');

        $settings = $this->getSettings('translate');
        if (($settings['enabled'] ?? '1') !== '1') {
            $this->error('Translation is disabled');
            return 1;
        }

        $fromCulture = $this->option('from');
        $toCulture = $this->option('to');

        if (!$fromCulture || !$toCulture) {
            $this->error('Both --from and --to options are required');
            return 1;
        }

        $fields = array_filter(array_map('trim', explode(',', $this->option('fields') ?: 'title,scope_and_content')));
        $direct = $this->hasOption('direct');
        if (!$direct && $bad = array_filter($fields, fn ($f) => !\BatchProposal::fieldAllowed($f))) {
            $this->error('These fields cannot go through review: '.implode(', ', $bad).'. Use --direct to write them straight into records');
            return 1;
        }

        $this->info(sprintf('Translating: %s -> %s', $fromCulture, $toCulture));
        $this->info(sprintf('Fields: %s', implode(', ', $fields)));

        // Check if language package is installed
        $pythonPath = $this->getPythonPath();
        if (!$this->checkLanguagePackage($pythonPath, $fromCulture, $toCulture)) {
            if ($this->hasOption('install-package')) {
                $this->info('Installing language package...');
                $this->installLanguagePackage($pythonPath, $fromCulture, $toCulture);
            } else {
                $this->error('Language package not installed. Use --install-package');
                return 1;
            }
        }

        $objectIds = $this->getObjectsToProcess($fromCulture);
        if (empty($objectIds)) {
            $this->info('No objects found to translate');
            return 0;
        }

        $this->info(sprintf('Found %d objects', count($objectIds)));

        if ($this->hasOption('dry-run')) {
            foreach ($objectIds as $id) {
                $this->line("  Would translate: $id");
            }
            return 0;
        }

        $translated = 0;
        $errors = 0;

        foreach ($objectIds as $objectId) {
            if ($translated >= (int) ($this->option('limit') ?: 100)) {
                break;
            }

            try {
                $this->translateObject($objectId, $fromCulture, $toCulture, $fields, $pythonPath, $direct);
                $this->line('  '.($direct ? 'Translated' : 'Queued for review').": $objectId");
                $translated++;
            } catch (\Exception $e) {
                $this->error("Error on $objectId: " . $e->getMessage());
                $errors++;
            }
        }

        $this->info(sprintf('Done: %d translated, %d errors', $translated, $errors));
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

    private function getPythonPath(): string
    {
        $paths = ['/usr/bin/python3', '/usr/local/bin/python3', 'python3'];
        foreach ($paths as $path) {
            $output = [];
            $code = 0;
            exec("which $path 2>/dev/null", $output, $code);
            if ($code === 0) {
                return trim($output[0] ?? $path);
            }
        }
        return 'python3';
    }

    private function checkLanguagePackage(string $pythonPath, string $from, string $to): bool
    {
        $script = dirname(__DIR__, 2) . '/lib/python/translation.py';
        if (!file_exists($script)) {
            return false;
        }

        $cmd = sprintf(
            '%s %s list 2>/dev/null',
            escapeshellarg($pythonPath),
            escapeshellarg($script)
        );

        $output = [];
        $code = 0;
        exec($cmd, $output, $code);
        if ($code !== 0) {
            return false;
        }

        $result = json_decode(implode('', $output), true);
        if (!isset($result['installed_pairs'])) {
            return false;
        }

        foreach ($result['installed_pairs'] as $pair) {
            if ($pair['from'] === $from && $pair['to'] === $to) {
                return true;
            }
        }

        return false;
    }

    private function installLanguagePackage(string $pythonPath, string $from, string $to): void
    {
        $script = dirname(__DIR__, 2) . '/lib/python/translation.py';

        $cmd = sprintf(
            '%s %s install --from=%s --to=%s 2>&1',
            escapeshellarg($pythonPath),
            escapeshellarg($script),
            escapeshellarg($from),
            escapeshellarg($to)
        );

        $output = [];
        $code = 0;
        exec($cmd, $output, $code);
        if ($code !== 0) {
            throw new \Exception('Failed to install language package: ' . implode("\n", $output));
        }

        $this->success('Language package installed successfully');
    }

    private function getObjectsToProcess(string $fromCulture): array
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
            ->join('information_object_i18n as ioi', function ($join) use ($fromCulture) {
                $join->on('io.id', '=', 'ioi.id')
                     ->where('ioi.culture', '=', $fromCulture);
            })
            ->select('io.id')
            ->where('io.id', '!=', \QubitInformationObject::ROOT_ID);

        if ($this->option('repository')) {
            $query->where('io.repository_id', (int) $this->option('repository'));
        }

        // Pages past records excluded from AI processing (catalogue#334), so they cannot
        // use up the limit on every run.
        $ids = \AtomFramework\Services\AI\AiExclusionService::takeAllowed($query, 'io.id', (int) ($this->option('limit') ?: 100), $skipped);
        if ($skipped) {
            $this->info(sprintf('Skipped %d record(s) excluded from AI processing', $skipped));
        }

        return $ids;
    }

    private function translateObject(int $objectId, string $fromCulture, string $toCulture, array $fields, string $pythonPath, bool $direct = false): void
    {
        // Get source text
        $source = DB::table('information_object_i18n')
            ->where('id', $objectId)
            ->where('culture', $fromCulture)
            ->first();

        if (!$source) {
            throw new \Exception("No source text in culture: $fromCulture");
        }

        $script = dirname(__DIR__, 2) . '/lib/python/translation.py';
        require_once dirname(__DIR__) . '/Services/TranslationMemoryService.php';

        foreach ($fields as $field) {
            $field = trim($field);
            $sourceText = $source->$field ?? null;

            if (empty($sourceText)) {
                continue;
            }
            if (!$direct && \BatchProposal::pending($objectId, $field, $toCulture, 'translation')) {
                $this->line("  Already waiting for review: $objectId $field");
                continue;
            }

            // Translation memory: reuse a prior translation of the same source
            // into the same language instead of re-running Argos.
            $translatedText = \TranslationMemoryService::lookup($sourceText, $fromCulture, $toCulture);
            $engine = null === $translatedText ? 'argos-translate' : 'translation-memory';

            if (null === $translatedText) {
                // Call Python translation
                $cmd = sprintf(
                    '%s %s translate %s --from=%s --to=%s 2>&1',
                    escapeshellarg($pythonPath),
                    escapeshellarg($script),
                    escapeshellarg($sourceText),
                    escapeshellarg($fromCulture),
                    escapeshellarg($toCulture)
                );

                $output = [];
                $code = 0;
                exec($cmd, $output, $code);
                $result = json_decode(implode('', $output), true);

                if (!isset($result['translation'])) {
                    $this->warning("Translation failed for field: $field");
                    continue;
                }

                $translatedText = $result['translation'];

                // Remember it for next time.
                \TranslationMemoryService::store($sourceText, $fromCulture, $toCulture, $translatedText, 'machine');
            }

            \BatchProposal::recordInference('TRANSLATION', $engine.' '.$fromCulture.'-'.$toCulture, $sourceText, $translatedText, $objectId, $field);

            if (!$direct) {
                \BatchProposal::propose($objectId, $translatedText, $field, $toCulture, 'translation', $engine,
                    'Batch machine translation (ai:translate) from '.$fromCulture.'. Source text: '.mb_substr($sourceText, 0, 1000));
            } else {
                // Check if target culture record exists
                $exists = DB::table('information_object_i18n')
                    ->where('id', $objectId)
                    ->where('culture', $toCulture)
                    ->exists();

                if ($exists) {
                    DB::table('information_object_i18n')
                        ->where('id', $objectId)
                        ->where('culture', $toCulture)
                        ->update([$field => $translatedText]);
                } else {
                    // Only the translated field: the other fields stay empty in this language.
                    $newRecord = ['id' => $objectId, 'culture' => $toCulture, $field => $translatedText];
                    DB::table('information_object_i18n')->insert($newRecord);
                }
            }

            // Log translation
            DB::table('ahg_translation_log')->insert([
                'object_id' => $objectId,
                'field_name' => $field,
                'source_culture' => $fromCulture,
                'target_culture' => $toCulture,
                'source_text' => substr($sourceText, 0, 1000),
                'translated_text' => substr($translatedText, 0, 1000),
                'translation_engine' => 'argos',
                'created_by' => null,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }
}
