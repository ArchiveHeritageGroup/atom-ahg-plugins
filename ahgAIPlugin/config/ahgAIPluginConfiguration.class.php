<?php

/**
 * ahgAIPlugin Configuration
 *
 * Consolidated AI tools plugin for AtoM: NER, Translation, Summarization, Spellcheck
 */
class ahgAIPluginConfiguration extends sfPluginConfiguration
{
    public static $summary = 'AI Tools - NER, Translation, Summarization, Spellcheck for archival records';
    public static $version = '2.0.0';
    public static $category = 'ai';

    public function routingLoadConfiguration(sfEvent $event)
    {
        $router = new \AtomFramework\Routing\RouteLoader('ai');

        // NER routes
        $router->any('ahg_ai_ner_extract', '/ai/ner/extract/:id', 'extract');
        $router->any('ahg_ai_ner_review', '/ai/ner/review', 'review');
        $router->any('ahg_ai_ner_bulk_save', '/ai/ner/bulk-save', 'bulkSave');
        $router->any('ahg_ai_create_date', '/ai/ner/create-date', 'createDate');
        $router->any('ahg_ai_preview_date_split', '/ai/ner/preview-date-split', 'previewDateSplit');

        // Summarization routes
        $router->any('ahg_ai_summarize', '/ai/summarize/:id', 'summarize');

        // Translation routes
        $router->any('ahg_ai_translate', '/ai/translate/:id', 'translate');

        // Handwriting Text Recognition (HTR) routes
        $router->any('ahg_ai_htr', '/ai/htr/:id', 'htr');

        // AI use for one record: exclude or allow (catalogue#334)
        $router->any('ahg_ai_use', '/ai/use/:id', 'aiUse');

        // NER in Afrikaans, isiZulu and Sesotho: per-language switches (catalogue#295)
        $router->any('ahg_ai_ner_languages', '/ai/ner/languages', 'nerLanguages');

        // Settings & Health
        $router->any('ahg_ai_health', '/ai/health', 'health');

        // LLM Description Suggestion routes
        $router->any('ahg_ai_suggest', '/ai/suggest/:id', 'suggest');
        $router->any('ahg_ai_suggest_preview', '/ai/suggest/:id/preview', 'suggestPreview');
        $router->any('ahg_ai_suggest_review', '/ai/suggest/review', 'suggestReview');
        // Relationships proposed through the API (GLAM MCP, atom-ahg-plugins#220).
        $router->any('ahg_ai_relationship_review', '/ai/relationship/review', 'relationshipReview');
        $router->any('ahg_ai_relationship_decision', '/ai/relationship/:id/decision', 'relationshipDecision', ['id' => '\d+']);
        $router->any('ahg_ai_suggest_decision', '/ai/suggest/:id/decision', 'suggestDecision');
        $router->any('ahg_ai_llm_configs', '/ai/llm/configs', 'llmConfigs');
        $router->any('ahg_ai_llm_health', '/ai/llm/health', 'llmHealth');
        $router->any('ahg_ai_templates', '/ai/templates', 'templates');

        // Visual description route
        $router->any('ahg_ai_describe', '/ai/describe/:id', 'describeObject', ['id' => '\d+']);

        // NER PDF Overlay Display routes (Issue #20)
        $router->any('ahg_ai_ner_pdf_overlay', '/ai/ner/pdf-overlay/:id', 'pdfOverlay', ['id' => '\d+']);
        $router->any('ahg_ai_ner_approved_entities', '/ai/ner/approved-entities/:id', 'getApprovedEntities', ['id' => '\d+']);

        $router->register($event->getSubject());

        // Storytelling engine (#155): staff editor, and the public story page
        $stories = new \AtomFramework\Routing\RouteLoader('story');
        $stories->any('ahg_story_search', '/admin/stories/search', 'search');
        $stories->any('ahg_story_index', '/admin/stories', 'index');
        $stories->any('ahg_story_show', '/stories/:slug', 'show', ['slug' => '[a-z0-9][a-z0-9-]*']);
        $stories->register($event->getSubject());

        // Pages of a record's PDF: type and privacy per page (catalogue#320).
        $pages = new \AtomFramework\Routing\RouteLoader('aiPages');
        $pages->any('ahg_ai_pages_review', '/ai/pages/:slug/review/:inference', 'review', ['inference' => '\d+']);
        $pages->any('ahg_ai_pages_settings', '/ai/pages/:slug/settings', 'settings');
        $pages->any('ahg_ai_pages', '/ai/pages/:slug', 'index');
        $pages->register($event->getSubject());

        // OCR engine choice and flagged vision strips (atom-ahg-plugins#194).
        $ocr = new \AtomFramework\Routing\RouteLoader('aiOcr');
        $ocr->any('ahg_ai_ocr_check', '/ai/ocr/strip/:id/check', 'check', ['id' => '\d+']);
        $ocr->any('ahg_ai_ocr', '/ai/ocr', 'index');
        $ocr->register($event->getSubject());

        // Place-name review list against a GeoNames gazetteer (atom-ahg-plugins#196).
        $places = new \AtomFramework\Routing\RouteLoader('aiPlaces');
        $places->any('ahg_ai_places_decide', '/ai/places/decide', 'decide');
        $places->any('ahg_ai_places_gazetteer', '/ai/places/gazetteer', 'gazetteer');
        $places->any('ahg_ai_places_extract', '/ai/places/extract', 'extract');
        $places->any('ahg_ai_places', '/ai/places', 'index');
        $places->register($event->getSubject());
    }

    public function initialize()
    {
        // Menu entry, registered here so it exists exactly while this plugin is
        // enabled and appears on any theme (catalog #292).
        if (class_exists('AhgNav')) {
            AhgNav::register('manage', 'AiNerReview', [
                'url' => '/index.php/ai/ner/review',
                'label' => 'Entity review (AI)',
                'credentials' => ['editor', 'administrator'],
                'weight' => 70,
            ]);
            AhgNav::register('manage', 'AiStories', [
                'url' => '/index.php/admin/stories',
                'label' => 'Stories of the collection',
                'credentials' => ['editor', 'administrator'],
                'weight' => 71,
            ]);
            AhgNav::register('manage', 'AiDonut', [
                'url' => '/index.php/ai/donut',
                'label' => 'Document extraction (AI)',
                'credentials' => ['editor', 'administrator'],
                'weight' => 72,
            ]);
            // These two were menu-table rows written by ai:install / ai:install-menu /
            // ai:install-research-menu, which outlived the plugin when it was disabled (#273).
            AhgNav::register('manage', 'AiPlaceNames', [
                'url' => '/index.php/ai/places',
                'label' => 'Place names to review (AI)',
                'credentials' => ['editor', 'administrator'],
                'weight' => 75,
            ]);
            AhgNav::register('manage', 'AiOcrChecks', [
                'url' => '/index.php/ai/ocr',
                'label' => 'OCR engine and flagged strips',
                'credentials' => ['editor', 'administrator'],
                'weight' => 76,
            ]);
            AhgNav::register('manage', 'AiCollectionAssistant', [
                'route' => ['module' => 'ai', 'action' => 'assistant'],
                'label' => 'Collection assistant',
                'credentials' => ['contributor', 'editor', 'administrator'],
                'weight' => 73,
            ]);
            AhgNav::register('manage', 'AiResearchCopilot', [
                'route' => ['module' => 'ai', 'action' => 'research'],
                'label' => 'Researcher Copilot',
                'credentials' => ['contributor', 'editor', 'administrator'],
                'weight' => 74,
            ]);
        }

        // Enable the ai module
        $enabledModules = sfConfig::get('sf_enabled_modules', []);
        $enabledModules[] = 'ai';
        $enabledModules[] = 'story';
        $enabledModules[] = 'aiPages';
        $enabledModules[] = 'aiOcr';
        $enabledModules[] = 'aiPlaces';
        sfConfig::set('sf_enabled_modules', $enabledModules);

        $this->dispatcher->connect('routing.load_configuration', [$this, 'routingLoadConfiguration']);
        $this->dispatcher->connect('response.filter_content', [$this, 'filterContent']);

        // "Pages: type and privacy" in AI Tools on records with a PDF (catalogue#320).
        require_once __DIR__ . '/../lib/Listeners/PagesLinkInjector.php';
        $this->dispatcher->connect('response.filter_content', ['\\AhgAIPlugin\\Listeners\\PagesLinkInjector', 'filter']);

        // Auto-trigger NER on digital object upload (Issue #19)
        $this->dispatcher->connect('QubitDigitalObject::insert', [$this, 'onDigitalObjectInsert']);

        // Drop NER results for deleted records, or their mentions stay in the
        // authority-resolution queue pointing at nothing.
        $this->dispatcher->connect('ahg.information_object.deleted', [$this, 'onDescriptionDeleted']);

        // Register queue handlers for AI tasks (CLI task bridge)
        if (class_exists('\AtomFramework\Services\QueueJobRegistry')) {
            $aiTasks = [
                'ai:ner-extract', 'ai:translate', 'ai:summarize',
                'ai:spellcheck', 'ai:suggest-description', 'ai:process-pending',
            ];
            foreach ($aiTasks as $task) {
                \AtomFramework\Services\QueueJobRegistry::register(
                    $task,
                    \AtomFramework\Services\QueueCliTaskHandler::class
                );
            }
        }
    }

    public function filterContent(sfEvent $event, $content)
    {
        return $content;
    }

    /**
     * Handle digital object insert event - auto-trigger NER extraction
     * Issue #19: NER on Document Upload
     */
    public function onDigitalObjectInsert(sfEvent $event)
    {
        try {
            $digitalObject = $event->getSubject();

            // Get the parent information object
            $objectId = $digitalObject->objectId;
            if (!$objectId) {
                return;
            }

            // Check if auto-trigger is enabled
            if (!$this->isAutoTriggerEnabled()) {
                return;
            }

            // Check if this is a processable document type
            $mimeType = $digitalObject->mimeType ?? '';
            if (!$this->isProcessableMimeType($mimeType)) {
                return;
            }

            // Queue NER extraction job
            $this->queueNerExtraction($objectId, $digitalObject->id);

        } catch (Exception $e) {
            error_log('AI Plugin: Auto-trigger NER failed - ' . $e->getMessage());
        }
    }

    /**
     * A description was deleted: remove its NER extractions. ahg_ner_entity
     * cascades from ahg_ner_extraction and ahg_mention (with its context,
     * candidates, decisions) from ahg_ner_entity. Entities without an
     * extraction row are removed by object id for the same reason.
     */
    public function onDescriptionDeleted(sfEvent $event)
    {
        $id = (int) ($event['id'] ?? 0);
        if ($id <= 0) {
            return;
        }
        try {
            $db = \Illuminate\Database\Capsule\Manager::class;
            if ($db::schema()->hasTable('ahg_ner_extraction')) {
                $db::table('ahg_ner_extraction')->where('object_id', $id)->delete();
            }
            if ($db::schema()->hasTable('ahg_ner_entity')) {
                $db::table('ahg_ner_entity')->where('object_id', $id)->delete();
            }
        } catch (\Throwable $e) {
            error_log('ahgAIPlugin.delete_cleanup_failed: ' . $id . ': ' . $e->getMessage());
        }
    }

    /**
     * Check if auto-trigger NER is enabled in settings
     */
    private function isAutoTriggerEnabled(): bool
    {
        try {
            // Initialize database if needed
            if (!class_exists('\\Illuminate\\Database\\Capsule\\Manager')) {
                return false;
            }

            // Check ahg_ner_settings first (used by AI Services UI)
            $setting = \Illuminate\Database\Capsule\Manager::table('ahg_ner_settings')
                ->where('setting_key', 'auto_extract_on_upload')
                ->first();

            if ($setting) {
                return $setting->setting_value === '1';
            }

            // Fallback to ahg_ai_settings
            $setting = \Illuminate\Database\Capsule\Manager::table('ahg_ai_settings')
                ->where('feature', 'ner')
                ->where('setting_key', 'auto_trigger_on_upload')
                ->first();

            return $setting && $setting->setting_value === '1';
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Check if the mime type is processable for NER
     */
    private function isProcessableMimeType(string $mimeType): bool
    {
        $processable = [
            'application/pdf',
            'text/plain',
            'text/html',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/rtf',
        ];

        return in_array($mimeType, $processable, true);
    }

    /**
     * Queue NER extraction job via Gearman
     */
    private function queueNerExtraction(int $objectId, int $digitalObjectId): void
    {
        // Nothing is queued for a record excluded from AI processing (catalogue#334).
        if (\AtomFramework\Services\AI\AiExclusionService::isExcluded($objectId)) {
            return;
        }

        try {
            // Try Gearman first
            if (class_exists('GearmanClient')) {
                $client = new GearmanClient();
                $client->addServer();

                $params = [
                    'objectId' => $objectId,
                    'runNer' => true,
                    'runSummarize' => false,
                    'autoTriggered' => true,
                    'digitalObjectId' => $digitalObjectId,
                ];

                $client->doBackground('arNerExtractJob', json_encode($params));

                // Log the queued job
                $this->logAutoTrigger($objectId, $digitalObjectId, 'queued');
                return;
            }
        } catch (Exception $e) {
            // Gearman not available, fall through to database queue
        }

        // Fallback: store in database queue for later processing
        try {
            \Illuminate\Database\Capsule\Manager::table('ahg_ai_pending_extraction')->insert([
                'object_id' => $objectId,
                'digital_object_id' => $digitalObjectId,
                'task_type' => 'ner',
                'status' => 'pending',
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            $this->logAutoTrigger($objectId, $digitalObjectId, 'pending');
        } catch (Exception $e) {
            error_log('AI Plugin: Failed to queue NER extraction - ' . $e->getMessage());
        }
    }

    /**
     * Log auto-trigger event
     */
    private function logAutoTrigger(int $objectId, int $digitalObjectId, string $status): void
    {
        try {
            \Illuminate\Database\Capsule\Manager::table('ahg_ai_auto_trigger_log')->insert([
                'object_id' => $objectId,
                'digital_object_id' => $digitalObjectId,
                'task_type' => 'ner',
                'status' => $status,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Exception $e) {
            // Logging table might not exist yet, ignore
        }
    }

    public static function install()
    {
        $sqlFile = dirname(__FILE__) . '/../data/install.sql';
        if (!file_exists($sqlFile)) {
            throw new sfException('Install SQL file not found: ' . $sqlFile);
        }
        $sql = file_get_contents($sqlFile);
        $statements = array_filter(
            array_map('trim', explode(';', $sql)),
            function ($stmt) { return !empty($stmt) && strpos($stmt, '--') !== 0; }
        );
        foreach ($statements as $statement) {
            if (!empty($statement)) {
                try {
                    \Illuminate\Database\Capsule\Manager::statement($statement);
                } catch (Exception $e) {
                    error_log('AI Plugin install: ' . $e->getMessage());
                }
            }
        }
        return true;
    }

    public static function uninstall($keepData = true)
    {
        if ($keepData) {
            return true;
        }
        $tables = [
            'ahg_ai_usage',
            'ahg_ai_settings',
            'ahg_ner_entity',
            'ahg_ner_extraction',
            'ahg_translation_queue',
            'ahg_translation_log'
        ];
        foreach ($tables as $table) {
            try {
                \Illuminate\Database\Capsule\Manager::statement("DROP TABLE IF EXISTS `{$table}`");
            } catch (Exception $e) {
                error_log('AI Plugin uninstall: ' . $e->getMessage());
            }
        }
        return true;
    }
}
