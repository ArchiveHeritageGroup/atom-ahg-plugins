<?php

use AtomFramework\Http\Controllers\AhgController;
use AtomFramework\Services\Write\WriteServiceFactory;
use Illuminate\Database\Capsule\Manager as DB;
require_once dirname(__FILE__).'/../../../lib/Services/NerService.php';
require_once dirname(__FILE__).'/../../../lib/Services/DescriptionService.php';
require_once dirname(__FILE__).'/../../../lib/Services/RelationshipProposalService.php';
require_once dirname(__FILE__).'/../../../lib/Services/LlmService.php';
require_once dirname(__FILE__).'/../../../lib/Services/PromptService.php';

class aiActions extends AhgController
{
    /**
     * Access for every action in this module (security review, 3 Dec 2026).
     * security.yml only required a sign-in, so any account - including a
     * self-registered researcher - could run AI tools on, read the AI output of,
     * and write entities and descriptions to any record.
     *  - The research assistant stays open to signed-in users; the answers it
     *    builds apply record permissions themselves.
     *  - Everything else is a cataloguing tool: contributors, editors, admins.
     *  - Queues, batches, model settings and governance: editors and admins.
     *  - A tool aimed at one record needs AtoM's "update" on that record.
     */
    public function boot(): void
    {
        $action = $this->getActionName();
        $user = $this->getUser();

        if (in_array($action, ['assistant', 'assistantAsk', 'health', 'translateLanguages'], true)) {
            return;
        }
        if (!$user->hasCredential(['administrator', 'editor', 'contributor'], false)) {
            \QubitAcl::forwardUnauthorized();
        }
        // Switching a NER language on changes what every extraction does: administrators only.
        if ('nerLanguages' === $action && !$user->hasCredential('administrator')) {
            \QubitAcl::forwardUnauthorized();
        }
        if (in_array($action, ['review', 'bulkSave', 'suggestReview', 'suggestDecision', 'relationshipReview', 'relationshipDecision',
            'llmConfigs', 'llmHealth', 'templates', 'batch', 'batchCreate', 'batchView', 'batchProgress', 'batchAction', 'batchProcess',
            'jobView', 'governance', 'governanceModels', 'governanceInferences'], true)
            && !$user->hasCredential(['administrator', 'editor'], false)) {
            \QubitAcl::forwardUnauthorized();
        }

        $request = $this->getRequest();
        $objectId = null;
        try {
            if (in_array($action, ['extract', 'getEntities', 'summarize', 'translate', 'htr', 'suggest', 'describeObject',
                'suggestObject', 'suggestPreview', 'getApprovedEntities', 'pdfOverlay', 'aiUse'], true)) {
                $objectId = (int) $request->getParameter('id');
            } elseif (in_array($action, ['updateEntity', 'createActor', 'createPlace', 'createSubject', 'createDate'], true)) {
                $objectId = (int) \Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
                    ->where('id', (int) $request->getParameter('entity_id'))->value('object_id');
            } elseif (in_array($action, ['suggestView', 'suggestDecision'], true)) {
                $objectId = (int) \Illuminate\Database\Capsule\Manager::table('ahg_description_suggestion')
                    ->where('id', (int) $request->getParameter('id'))->value('object_id');
            } else {
                return;
            }
        } catch (\Throwable $e) {
            \QubitAcl::forwardUnauthorized();
        }

        $resource = $objectId > 1 ? \QubitInformationObject::getById($objectId) : null;
        if (null === $resource || !\QubitAcl::check($resource, 'update')) {
            \QubitAcl::forwardUnauthorized();
        }

        // Records excluded from AI processing (catalogue#334): the tools that send a
        // record to a model refuse, saying why. Reviewing what already exists stays open.
        if (in_array($action, ['extract', 'summarize', 'translate', 'htr', 'suggest', 'describeObject', 'suggestObject', 'suggestPreview'], true)) {
            $why = \AtomFramework\Services\AI\AiExclusionService::explain($objectId);
            if ($why['excluded']) {
                $this->getResponse()->setStatusCode(403);
                $this->getResponse()->setContentType('application/json');
                $this->getResponse()->setContent(json_encode([
                    'success' => false,
                    'excluded' => true,
                    'error' => 'This record is excluded from AI processing'.($why['reason'] ? ': '.$why['reason'] : '.'),
                ]));
                $this->getResponse()->send();

                throw new \sfStopException();
            }
        }
    }

    /**
     * "AI use" page for one record (catalogue#334): exclude it from AI processing, or
     * allow AI despite a higher level or the ICIP default, with the reason. The entry
     * check (boot) has already required "update" on the record.
     */
    public function executeAiUse($request)
    {
        $id = (int) $request->getParameter('id');
        $svc = \AtomFramework\Services\AI\AiExclusionService::class;
        $this->objectId = $id;
        $this->recordSlug = (string) (\Illuminate\Database\Capsule\Manager::table('slug')->where('object_id', $id)->value('slug') ?: '');
        $this->recordTitle = (string) (\Illuminate\Database\Capsule\Manager::table('information_object_i18n')->where('id', $id)
            ->whereNotNull('title')->orderByRaw('culture = ? DESC', [$this->getUserCulture()])->value('title') ?: ('#'.$id));
        $this->formError = null;

        if ($request->isMethod('post')) {
            $choice = (string) $request->getParameter('ai_choice');
            $reason = trim((string) $request->getParameter('reason'));
            $lower = (bool) $request->getParameter('include_descendants');
            $userId = (int) $this->getUser()->getAttribute('user_id') ?: null;
            try {
                if ('follow' === $choice) {
                    $svc::clearRule($id, '' !== $reason ? $reason : 'Returned to the setting of higher levels', $userId);
                } elseif (in_array($choice, [$svc::EXCLUDE, $svc::ALLOW], true)) {
                    if ('' === $reason) {
                        throw new \InvalidArgumentException(__('Give the reason for this choice.'));
                    }
                    $svc::setRule($id, $choice, $lower, $reason, $userId);
                } else {
                    throw new \InvalidArgumentException(__('Choose one of the options.'));
                }
                $this->getUser()->setFlash('notice', __('AI use for this record has been saved.'));
                $this->redirect(['module' => 'ai', 'action' => 'aiUse', 'id' => $id]);
            } catch (\InvalidArgumentException $e) {
                $this->formError = $e->getMessage();
            }
        }

        $this->rule = $svc::ruleFor($id);
        $this->why = $svc::explain($id);
        $this->sourceTitle = null;
        if (!empty($this->why['source_id']) && (int) $this->why['source_id'] !== $id) {
            $this->sourceTitle = (string) (\Illuminate\Database\Capsule\Manager::table('information_object_i18n')
                ->where('id', (int) $this->why['source_id'])->whereNotNull('title')->value('title') ?: ('#'.$this->why['source_id']));
        }
        $this->history = [];
        try {
            $this->history = \Illuminate\Database\Capsule\Manager::table('ahg_ai_exclusion_history as h')
                ->leftJoin('user as u', 'u.id', '=', 'h.set_by')
                ->where('h.object_id', $id)->orderByDesc('h.set_at')->orderByDesc('h.id')->limit(20)
                ->get(['h.action', 'h.mode', 'h.include_descendants', 'h.reason', 'h.set_at', 'u.username'])->all();
        } catch (\Throwable $e) {
            // history table missing on a site that has not run the migration
        }
    }

    // ─── Propel-free constants ──────────────────────────────────────
    private const CORPORATE_BODY_ID = 131;
    private const PERSON_ID = 132;
    private const NAME_ACCESS_POINT_ID = 161;
    private const TAXONOMY_PLACE_ID = 42;
    private const TAXONOMY_SUBJECT_ID = 35;

    private function getUserCulture(): string
    {
        try {
            return $this->getUser()->getCulture() ?: 'en';
        } catch (\Exception $e) {
            return 'en';
        }
    }

    /**
     * Record one AI inference into ahg_ai_inference (issue #140).
     *
     * Best-effort: delegates to the ahgProvenancePlugin InferenceService, which
     * writes the row, composes the model manifest (heratio#135) and Ed25519-
     * signs the canonical manifest (heratio#136). A provenance failure - or the
     * ahgProvenancePlugin being absent - is logged and swallowed so the
     * user-facing AI action is never broken by a governance concern.
     *
     * @param array $f keyed inference fields (see InferenceRecord)
     */
    private function recordAiInference(array $f): void
    {
        try {
            if (!class_exists('AhgProvenancePlugin\\Service\\InferenceService')) {
                return; // ahgProvenancePlugin not installed - nothing to record into.
            }
            $record = new \AhgProvenancePlugin\Service\InferenceRecord(
                serviceName:      $f['serviceName'],
                modelName:        (string) ($f['modelName'] ?? 'unknown'),
                modelVersion:     (string) ($f['modelVersion'] ?? 'unknown'),
                inputHash:        $f['inputHash'],
                outputHash:       $f['outputHash'],
                targetEntityType: $f['targetEntityType'] ?? 'information_object',
                targetEntityId:   (int) $f['targetEntityId'],
                targetField:      $f['targetField'],
                confidence:       $f['confidence'] ?? null,
                standard:         $f['standard'] ?? null,
                endpoint:         $f['endpoint'] ?? null,
                inputExcerpt:     $f['inputExcerpt'] ?? null,
                outputExcerpt:    $f['outputExcerpt'] ?? null,
                elapsedMs:        isset($f['elapsedMs']) && $f['elapsedMs'] !== null ? (int) $f['elapsedMs'] : null,
                userId:           isset($f['userId']) && $f['userId'] !== null ? (int) $f['userId'] : null,
            );
            (new \AhgProvenancePlugin\Service\InferenceService())->record($record);
        } catch (\Throwable $e) {
            error_log('[ahgAIPlugin] AI inference provenance write failed: ' . $e->getMessage());
        }
    }

    /** sha256 hex + 500-char excerpt of a string, for an inference record (issue #140). */
    private function aiHashExcerpt(string $text): array
    {
        $excerpt = mb_strlen($text) > 500 ? mb_substr($text, 0, 500) : $text;

        return [hash('sha256', $text), $excerpt];
    }

    /**
     * Sign a C2PA content-credentials manifest for an AI output on a record
     * (ahgC2paPlugin; Heratio AiOutputProduced parity). Best effort: a C2PA
     * fault is logged and never breaks the AI action.
     *
     * @param string $action 'ai-generated', or 'ai-assisted' once a human revised it
     */
    private function signAiOutputC2pa(int $objectId, string $action, $modelId, $modelVersion, string $output): void
    {
        try {
            if ($objectId <= 0 || '' === $output || !$this->context->getConfiguration()->isPluginEnabled('ahgC2paPlugin')) {
                return;
            }
            // Model fields come from service responses; keep only scalars.
            $modelId = is_scalar($modelId) && '' !== (string) $modelId ? (string) $modelId : 'unknown';
            $modelVersion = is_scalar($modelVersion) && '' !== (string) $modelVersion ? (string) $modelVersion : null;

            require_once \sfConfig::get('sf_plugins_dir').'/ahgC2paPlugin/lib/c2pa_bootstrap.php';
            \C2paBootstrap::load();
            \AhgC2pa\Services\AiOutputRecorder::record($objectId, $action, $modelId, $modelVersion, $output);
        } catch (\Throwable $e) {
            error_log('[ahgAIPlugin] C2PA manifest for AI output failed: '.$e->getMessage());
        }
    }

    public function executeExtract($request)
    {
        $this->getResponse()->setContentType('application/json');
        
        $objectId = $request->getParameter('id');
        $object = $this->getInformationObject($objectId);

        if (!$object) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Object not found']));
        }

        $text = $this->getObjectText($object);
        $pdfPath = $this->getDigitalObjectPath($objectId, 'pdf');  // Only get PDF files

        $nerService = new ahgNerService();

        if ($pdfPath && file_exists($pdfPath)) {
            $result = $nerService->extractFromPdf($pdfPath);
            
            if (isset($result['success']) && $result['success'] && !empty($text)) {
                $metaResult = $nerService->extract($text);
                if (isset($metaResult['success']) && $metaResult['success']) {
                    foreach ($metaResult['entities'] as $type => $values) {
                        if (!isset($result['entities'][$type])) {
                            $result['entities'][$type] = [];
                        }
                        $result['entities'][$type] = array_values(array_unique(
                            array_merge($result['entities'][$type], $values)
                        ));
                    }
                    $result['entity_count'] = array_sum(array_map('count', $result['entities']));
                }
            }
        } else {
            if (empty(trim($text))) {
                return $this->renderText(json_encode(['success' => false, 'error' => 'No text content found']));
            }
            $result = $nerService->extract($text);
        }

        if (!isset($result['success']) || !$result['success']) {
            return $this->renderText(json_encode($result));
        }

        $this->saveExtraction($objectId, $result['entities'], $result['entities_v2'] ?? null);

        // issue #140 - record the NER inference into ahg_ai_inference.
        $entitiesJson = (string) json_encode($result['entities'], JSON_UNESCAPED_UNICODE);
        if ($pdfPath && file_exists($pdfPath)) {
            $pdfBytes  = @file_get_contents($pdfPath);
            $inHash    = is_string($pdfBytes) ? hash('sha256', $pdfBytes) : str_repeat('0', 64);
            $inExcerpt = 'pdf:' . basename($pdfPath);
        } else {
            [$inHash, $inExcerpt] = $this->aiHashExcerpt($text);
        }
        [$outHash, $outExcerpt] = $this->aiHashExcerpt($entitiesJson);
        $this->recordAiInference([
            'serviceName'    => 'NER',
            'modelName'      => $result['model'] ?? 'unknown',
            'modelVersion'   => $result['model_version'] ?? 'unknown',
            'inputHash'      => $inHash,
            'inputExcerpt'   => $inExcerpt,
            'outputHash'     => $outHash,
            'outputExcerpt'  => $outExcerpt,
            'targetEntityId' => $objectId,
            'targetField'    => 'access_points',
            'standard'       => 'ICIP-name-access-points',
            'elapsedMs'      => $result['processing_time_ms'] ?? null,
            'userId'         => $this->userId(),
        ]);
        $this->signAiOutputC2pa((int) $objectId, 'ai-generated', $result['model'] ?? 'ner', $result['model_version'] ?? null, $entitiesJson);

        return $this->renderText(json_encode([
            'success' => true,
            'entities' => $result['entities'],
            'entity_count' => $result['entity_count'] ?? 0,
            'processing_time_ms' => $result['processing_time_ms'] ?? 0,
            'source' => $pdfPath ? 'pdf+metadata' : 'metadata'
        ]));
    }

    public function executeReview($request)
    {
        $culture = $this->getUserCulture();

        $this->pendingCount = Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
            ->where('status', 'pending')
            ->count();

        $this->pendingObjects = Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
            ->join('information_object', 'ahg_ner_entity.object_id', '=', 'information_object.id')
            ->join('slug', 'information_object.id', '=', 'slug.object_id')
            ->leftJoin('information_object_i18n', function($join) use ($culture) {
                $join->on('information_object.id', '=', 'information_object_i18n.id')
                     ->where('information_object_i18n.culture', '=', $culture);
            })
            ->where('ahg_ner_entity.status', 'pending')
            ->select(
                'information_object.id',
                'slug.slug',
                'information_object_i18n.title',
                Illuminate\Database\Capsule\Manager::raw('COUNT(*) as pending_count')
            )
            ->groupBy('information_object.id', 'slug.slug', 'information_object_i18n.title')
            ->orderBy('pending_count', 'desc')
            ->limit(50)
            ->get()
            ->toArray();
    }

    public function executeGetEntities($request)
    {
        $this->getResponse()->setContentType('application/json');
        
        $objectId = $request->getParameter('id');
        
        $entities = Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
            ->where('object_id', $objectId)
            ->where('status', 'pending')
            ->orderBy('entity_type')
            ->orderBy('entity_value')
            ->get()
            ->toArray();

        // Evidence and sources for proposals that arrived through the API.
        $evidence = [];
        try {
            $evidence = Illuminate\Database\Capsule\Manager::table('ahg_ner_entity_evidence')
                ->whereIn('entity_id', array_map(fn ($e) => $e->id, $entities))->get()->keyBy('entity_id')->all();
        } catch (\Throwable $e) {
            // Table absent on an install that predates it: show entities without evidence.
        }
        $grouped = [];
        foreach ($entities as $entity) {
            $type = $entity->entity_type;
            if (!isset($grouped[$type])) {
                $grouped[$type] = [];
            }
            
            // Find matches based on type
            if ($type === 'PERSON' || $type === 'ORG') {
                $matches = $this->findMatchingActors($entity->entity_value);
            } elseif ($type === 'GPE') {
                $matches = $this->findMatchingPlaces($entity->entity_value);
            } elseif ($type === 'DATE') {
                $matches = ['exact' => [], 'partial' => []]; // Dates create Events, not Subject links
            } else {
                $matches = ['exact' => [], 'partial' => []];
            }
            
            $grouped[$type][] = [
                'id' => $entity->id,
                'value' => $entity->entity_value,
                'status' => $entity->status,
                'language' => $entity->language ?? null,
                'evidence' => $evidence[$entity->id]->evidence ?? null,
                'sources' => json_decode((string) ($evidence[$entity->id]->sources ?? '[]'), true) ?: [],
                'exact_matches' => $matches['exact'],
                'partial_matches' => $matches['partial']
            ];
        }

        return $this->renderText(json_encode([
            'success' => true,
            'entities' => $grouped
        ]));
    }

    public function executeUpdateEntity($request)
    {
        $this->getResponse()->setContentType('application/json');
        
        $entityId = $request->getParameter('entity_id');
        $action = $request->getParameter('decision');
        $targetId = $request->getParameter('target_id');
        
        $userId = $this->getUser()->getAttribute('user_id');

        $entity = Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
            ->where('id', $entityId)
            ->first();

        if (!$entity) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Entity not found']));
        }

        $update = [
            'status' => $action === 'link' ? 'linked' : $action,
            'reviewed_by' => $userId,
            'reviewed_at' => date('Y-m-d H:i:s')
        ];
        
        if ($targetId) {
            $update['linked_actor_id'] = $targetId;
        }

        Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
            ->where('id', $entityId)
            ->update($update);

        // If linking, add appropriate access point
        if ($action === 'link' && $targetId) {
            if ($entity->entity_type === 'PERSON' || $entity->entity_type === 'ORG') {
                $this->linkActorToObject($entity->object_id, $targetId);
            } elseif ($entity->entity_type === 'GPE') {
                $this->linkPlaceToObject($entity->object_id, $targetId);
            } elseif ($entity->entity_type === 'DATE') {
                $this->linkSubjectToObject($entity->object_id, $targetId);
            }
        }

        // Dispatch event for entity approval (for entity cache sync)
        if (in_array($action, ['link', 'approved'])) {
            $this->dispatchEntityApproved($entity, $targetId);
        }

        return $this->renderText(json_encode(['success' => true]));
    }

    /**
     * Dispatch event when NER entity is approved/linked.
     * Used by heritage entity cache sync service.
     */
    protected function dispatchEntityApproved($entity, $targetId = null)
    {
        try {
            if (isset($this->dispatcher) && class_exists('sfEvent', false)) {
                $this->dispatcher->notify(new \sfEvent($this, 'ner.entity_approved', [
                    'entity_id' => $entity->id,
                    'object_id' => $entity->object_id,
                    'entity_type' => $entity->entity_type,
                    'entity_value' => $entity->entity_value,
                    'confidence' => $entity->confidence ?? 1.0,
                    'linked_id' => $targetId,
                ]));
            }
        } catch (\Exception $e) {
            // Log but don't fail the main operation
            error_log('NER entity approved event dispatch error: ' . $e->getMessage());
        }
    }

    public function executeCreateActor($request)
    {
        $this->getResponse()->setContentType('application/json');
        
        $entityId = $request->getParameter('entity_id');
        $entityType = $request->getParameter('entity_type');
        
        $entity = Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
            ->where('id', $entityId)
            ->first();

        if (!$entity) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Entity not found']));
        }

        // Check if actor already exists
        $existing = Illuminate\Database\Capsule\Manager::table('actor_i18n')
            ->where('authorized_form_of_name', $entity->entity_value)
            ->first();

        if ($existing) {
            // Link to existing
            $this->linkActorToObject($entity->object_id, $existing->id);
            Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
                ->where('id', $entityId)
                ->update([
                    'status' => 'linked',
                    'linked_actor_id' => $existing->id,
                    'reviewed_at' => date('Y-m-d H:i:s')
                ]);
            return $this->renderText(json_encode(['success' => true, 'action' => 'linked_existing', 'id' => $existing->id]));
        }

        // Determine entity type ID
        $entityTypeId = ($entityType === 'ORG') ? self::CORPORATE_BODY_ID : self::PERSON_ID;

        // Create actor via WriteServiceFactory
        $culture = $this->getUserCulture();
        $actorId = WriteServiceFactory::actor()->createActor([
            'entity_type_id' => $entityTypeId,
            'authorized_form_of_name' => $entity->entity_value,
        ], $culture);

        // Link to information object
        $this->linkActorToObject($entity->object_id, $actorId);

        // Update entity status
        Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
            ->where('id', $entityId)
            ->update([
                'status' => 'linked',
                'linked_actor_id' => $actorId,
                'reviewed_at' => date('Y-m-d H:i:s')
            ]);

        return $this->renderText(json_encode(['success' => true, 'action' => 'created', 'id' => $actorId]));
    }

    public function executeCreatePlace($request)
    {
        $this->getResponse()->setContentType('application/json');
        
        $entityId = $request->getParameter('entity_id');
        
        $entity = Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
            ->where('id', $entityId)
            ->first();

        if (!$entity) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Entity not found']));
        }

        // Check if place term already exists
        $existing = Illuminate\Database\Capsule\Manager::table('term')
            ->join('term_i18n', 'term.id', '=', 'term_i18n.id')
            ->where('term.taxonomy_id', self::TAXONOMY_PLACE_ID)
            ->where('term_i18n.name', $entity->entity_value)
            ->first();

        if ($existing) {
            // Link to existing
            $this->linkPlaceToObject($entity->object_id, $existing->id);
            Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
                ->where('id', $entityId)
                ->update([
                    'status' => 'linked',
                    'linked_actor_id' => $existing->id,
                    'reviewed_at' => date('Y-m-d H:i:s')
                ]);
            return $this->renderText(json_encode(['success' => true, 'action' => 'linked_existing', 'id' => $existing->id]));
        }

        // Create place term via WriteServiceFactory
        $termObj = WriteServiceFactory::term()->createTerm(self::TAXONOMY_PLACE_ID, $entity->entity_value);
        $termId = $termObj->id;

        // Link to information object
        $this->linkPlaceToObject($entity->object_id, $termId);

        // Update entity status
        Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
            ->where('id', $entityId)
            ->update([
                'status' => 'linked',
                'linked_actor_id' => $termId,
                'reviewed_at' => date('Y-m-d H:i:s')
            ]);

        return $this->renderText(json_encode(['success' => true, 'action' => 'created', 'id' => $termId]));
    }

    public function executeCreateSubject($request)
    {
        $this->getResponse()->setContentType('application/json');
        
        $entityId = $request->getParameter('entity_id');
        
        $entity = Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
            ->where('id', $entityId)
            ->first();

        if (!$entity) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Entity not found']));
        }

        // Check if subject term already exists
        $existing = Illuminate\Database\Capsule\Manager::table('term')
            ->join('term_i18n', 'term.id', '=', 'term_i18n.id')
            ->where('term.taxonomy_id', self::TAXONOMY_SUBJECT_ID)
            ->where('term_i18n.name', $entity->entity_value)
            ->first();

        if ($existing) {
            // Link to existing
            $this->linkSubjectToObject($entity->object_id, $existing->id);
            Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
                ->where('id', $entityId)
                ->update([
                    'status' => 'linked',
                    'linked_actor_id' => $existing->id,
                    'reviewed_at' => date('Y-m-d H:i:s')
                ]);
            return $this->renderText(json_encode(['success' => true, 'action' => 'linked_existing', 'id' => $existing->id]));
        }

        // Create subject term via WriteServiceFactory
        $termObj = WriteServiceFactory::term()->createTerm(self::TAXONOMY_SUBJECT_ID, $entity->entity_value);
        $termId = $termObj->id;

        // Link to information object
        $this->linkSubjectToObject($entity->object_id, $termId);

        // Update entity status
        Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
            ->where('id', $entityId)
            ->update([
                'status' => 'linked',
                'linked_actor_id' => $termId,
                'reviewed_at' => date('Y-m-d H:i:s')
            ]);

        return $this->renderText(json_encode(['success' => true, 'action' => 'created', 'id' => $termId]));
    }

    public function executeHealth($request)
    {
        $this->getResponse()->setContentType('application/json');
        $nerService = new ahgNerService();
        return $this->renderText(json_encode($nerService->health()));
    }

    // Helper methods

    /**
     * Get information object by ID using Laravel QB.
     */
    private function getInformationObject(int $objectId): ?object
    {
        $culture = $this->getUserCulture();

        return DB::table('information_object')
            ->leftJoin('information_object_i18n', function ($join) use ($culture) {
                $join->on('information_object.id', '=', 'information_object_i18n.id')
                     ->where('information_object_i18n.culture', '=', $culture);
            })
            ->where('information_object.id', $objectId)
            ->select(
                'information_object.id',
                'information_object.parent_id',
                'information_object.repository_id',
                'information_object.level_of_description_id',
                'information_object_i18n.title',
                'information_object_i18n.scope_and_content as scopeAndContent',
                'information_object_i18n.archival_history as archivalHistory',
                'information_object_i18n.extent_and_medium as extentAndMedium',
                'information_object_i18n.arrangement',
                'information_object_i18n.physical_characteristics as physicalCharacteristics',
                'information_object_i18n.acquisition'
            )
            ->first();
    }

    private function getObjectText($object)
    {
        $parts = [];
        if (!empty($object->title)) $parts[] = $object->title;
        if (!empty($object->scopeAndContent)) $parts[] = $object->scopeAndContent;
        if (!empty($object->archivalHistory)) $parts[] = $object->archivalHistory;
        if (!empty($object->extentAndMedium)) $parts[] = $object->extentAndMedium;
        if (!empty($object->arrangement)) $parts[] = $object->arrangement;
        return implode("\n\n", $parts);
    }

    private function getDigitalObjectPath($objectId, $type = 'any')
    {
        $digitalObject = DB::table('digital_object')
            ->where('object_id', $objectId)
            ->whereNull('parent_id')
            ->orderBy('id', 'desc')
            ->first();
        if (!$digitalObject) return null;

        // Supported extensions by type
        $pdfExts = ['pdf'];
        $imageExts = ['jpg', 'jpeg', 'png', 'gif', 'tif', 'tiff', 'bmp', 'webp'];

        if ($type === 'pdf') {
            $allowedExts = $pdfExts;
        } elseif ($type === 'image') {
            $allowedExts = $imageExts;
        } else {
            $allowedExts = array_merge($pdfExts, $imageExts);
        }

        $rootDir = defined('SF_ROOT_DIR') ? SF_ROOT_DIR : '/usr/share/nginx/archive';

        // Try path from database (path + name)
        $path = $digitalObject->path ?? null;
        $name = $digitalObject->name ?? null;
        if ($path && $name) {
            $fullPath = $rootDir . '/' . ltrim($path, '/') . $name;
            if (file_exists($fullPath)) {
                $ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
                if (in_array($ext, $allowedExts)) return $fullPath;
            }
        }

        // Try uploads directory with path + name
        if ($path && $name) {
            $fullPath = $rootDir . '/uploads/' . ltrim(str_replace('/uploads/', '', $path), '/') . $name;
            if (file_exists($fullPath)) {
                $ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
                if (in_array($ext, $allowedExts)) return $fullPath;
            }
        }

        return null;
    }

    private function saveExtraction($objectId, $entities, ?array $entitiesV2 = null)
    {
        // Language of each value, when the extraction was routed by language (catalogue#295).
        $language = [];
        foreach ((array) $entitiesV2 as $rec) {
            if (is_array($rec) && isset($rec['type'], $rec['value'], $rec['language'])) {
                $language[strtoupper($rec['type']).'|'.mb_strtolower(trim((string) $rec['value']))] = $rec['language'];
            }
        }
        try {
            $extractionId = Illuminate\Database\Capsule\Manager::table('ahg_ner_extraction')->insertGetId([
                'object_id' => $objectId,
                'backend_used' => 'local',
                'status' => 'pending',
                'extracted_at' => date('Y-m-d H:i:s')
            ]);

            // Shared writer: replaces earlier pending entities (API proposals
            // kept) and skips values already reviewed for this record.
            $rows = [];
            foreach ($entities as $type => $values) {
                foreach ((array) $values as $value) {
                    $rows[] = ['entity_type' => $type, 'entity_value' => $value,
                        'language' => $language[strtoupper($type).'|'.mb_strtolower(trim((string) $value))] ?? null];
                }
            }
            ahgNerService::storeEntitiesForObject((int) $objectId, (int) $extractionId, $rows);
        } catch (Exception $e) {
            error_log("NER save error: " . $e->getMessage());
        }

        // With Authority Resolution on, the NER review Review button opens its
        // queue, which only lists promoted entities; the background pipeline
        // promotes, this on-demand extraction did not, so its results never showed.
        $arLib = sfConfig::get('sf_plugins_dir') . '/ahgAuthorityResolutionPlugin/lib/Services/';
        if (in_array('authorityResolution', (array) sfConfig::get('sf_enabled_modules', []), true)
            && is_file($arLib . 'PromoteToMentionService.php')) {
            require_once $arLib . 'ContextDerivationService.php';
            require_once $arLib . 'PromoteToMentionService.php';
            try {
                (new \AtomFramework\Services\AuthorityResolution\PromoteToMentionService(
                    new \AtomFramework\Services\AuthorityResolution\ContextDerivationService()
                ))->promoteAllForObject((int) $objectId);
            } catch (\Throwable $e) {
                error_log('NER promote error for object ' . $objectId . ': ' . $e->getMessage());
            }
        }
    }

    private function findMatchingActors($entityValue)
    {
        $exact = Illuminate\Database\Capsule\Manager::table('actor_i18n')
            ->join('actor', 'actor.id', '=', 'actor_i18n.id')
            ->where('actor_i18n.authorized_form_of_name', $entityValue)
            ->select('actor.id', 'actor_i18n.authorized_form_of_name as name')
            ->get()
            ->toArray();

        $partial = Illuminate\Database\Capsule\Manager::table('actor_i18n')
            ->join('actor', 'actor.id', '=', 'actor_i18n.id')
            ->where('actor_i18n.authorized_form_of_name', 'LIKE', '%' . $entityValue . '%')
            ->whereNotIn('actor.id', array_column($exact, 'id'))
            ->select('actor.id', 'actor_i18n.authorized_form_of_name as name')
            ->limit(5)
            ->get()
            ->toArray();

        return ['exact' => $exact, 'partial' => $partial];
    }

    private function findMatchingPlaces($entityValue)
    {
        $exact = Illuminate\Database\Capsule\Manager::table('term')
            ->join('term_i18n', 'term.id', '=', 'term_i18n.id')
            ->where('term.taxonomy_id', self::TAXONOMY_PLACE_ID)
            ->where('term_i18n.name', $entityValue)
            ->select('term.id', 'term_i18n.name')
            ->get()
            ->toArray();

        $partial = Illuminate\Database\Capsule\Manager::table('term')
            ->join('term_i18n', 'term.id', '=', 'term_i18n.id')
            ->where('term.taxonomy_id', self::TAXONOMY_PLACE_ID)
            ->where('term_i18n.name', 'LIKE', '%' . $entityValue . '%')
            ->whereNotIn('term.id', array_column($exact, 'id'))
            ->select('term.id', 'term_i18n.name')
            ->limit(5)
            ->get()
            ->toArray();

        return ['exact' => $exact, 'partial' => $partial];
    }

    private function findMatchingSubjects($entityValue)
    {
        $exact = Illuminate\Database\Capsule\Manager::table('term')
            ->join('term_i18n', 'term.id', '=', 'term_i18n.id')
            ->where('term.taxonomy_id', self::TAXONOMY_SUBJECT_ID)
            ->where('term_i18n.name', $entityValue)
            ->select('term.id', 'term_i18n.name')
            ->get()
            ->toArray();

        $partial = Illuminate\Database\Capsule\Manager::table('term')
            ->join('term_i18n', 'term.id', '=', 'term_i18n.id')
            ->where('term.taxonomy_id', self::TAXONOMY_SUBJECT_ID)
            ->where('term_i18n.name', 'LIKE', '%' . $entityValue . '%')
            ->whereNotIn('term.id', array_column($exact, 'id'))
            ->select('term.id', 'term_i18n.name')
            ->limit(5)
            ->get()
            ->toArray();

        return ['exact' => $exact, 'partial' => $partial];
    }

    private function linkActorToObject($objectId, $actorId)
    {
        $culture = $this->getUserCulture();

        $exists = Illuminate\Database\Capsule\Manager::table('relation')
            ->where('subject_id', $objectId)
            ->where('object_id', $actorId)
            ->where('type_id', self::NAME_ACCESS_POINT_ID)
            ->exists();

        if (!$exists) {
            // Get next ID from object table
            $nextId = Illuminate\Database\Capsule\Manager::table('object')->insertGetId([
                'class_name' => 'QubitRelation',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);

            Illuminate\Database\Capsule\Manager::table('relation')->insert([
                'source_culture' => $culture,
                'id' => $nextId,
                'subject_id' => $objectId,
                'object_id' => $actorId,
                'type_id' => self::NAME_ACCESS_POINT_ID
            ]);
        }
    }

    private function linkPlaceToObject($objectId, $termId)
    {
        // Verify the term exists in the term table before linking
        $termExists = Illuminate\Database\Capsule\Manager::table('term')
            ->where('id', $termId)
            ->exists();

        if (!$termExists) {
            throw new \Exception("Term ID {$termId} does not exist in term table");
        }

        $exists = Illuminate\Database\Capsule\Manager::table('object_term_relation')
            ->where('object_id', $objectId)
            ->where('term_id', $termId)
            ->exists();

        if (!$exists) {
            // Get next ID from object table
            $nextId = Illuminate\Database\Capsule\Manager::table('object')->insertGetId([
                'class_name' => 'QubitObjectTermRelation',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);

            Illuminate\Database\Capsule\Manager::table('object_term_relation')->insert([
                'id' => $nextId,
                'object_id' => $objectId,
                'term_id' => $termId
            ]);
        }
    }

    private function linkSubjectToObject($objectId, $termId)
    {
        // Same as linkPlaceToObject - uses object_term_relation
        $this->linkPlaceToObject($objectId, $termId);
    }

    private function linkDateToObject($objectId, $dateString, $eventTypeId = 111)
    {
        $culture = $this->getUserCulture();

        $parsedDate = $this->parseDateString($dateString);
        if (!$parsedDate) {
            return false;
        }
        $exists = Illuminate\Database\Capsule\Manager::table('event')
            ->where('object_id', $objectId)
            ->where('type_id', $eventTypeId)
            ->where('start_date', $parsedDate['start'])
            ->exists();
        if (!$exists) {
            $nextId = Illuminate\Database\Capsule\Manager::table('object')->insertGetId([
                'class_name' => 'QubitEvent',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
            Illuminate\Database\Capsule\Manager::table('event')->insert([
                'id' => $nextId,
                'object_id' => $objectId,
                'type_id' => $eventTypeId,
                'start_date' => $parsedDate['start'],
                'end_date' => $parsedDate['end'],
                'source_culture' => $culture
            ]);
            Illuminate\Database\Capsule\Manager::table('event_i18n')->insert([
                'id' => $nextId,
                'culture' => $culture,
                'date' => $dateString
            ]);
            return $nextId;
        }
        return false;
    }

    private function parseDateString($dateString)
    {
        $dateString = trim($dateString);
        $months = [
            'january' => '01', 'february' => '02', 'march' => '03', 'april' => '04',
            'may' => '05', 'june' => '06', 'july' => '07', 'august' => '08',
            'september' => '09', 'october' => '10', 'november' => '11', 'december' => '12'
        ];
        if (preg_match('/^(\d{1,2})\s+(\w+)\s+(\d{4})$/i', $dateString, $m)) {
            $day = str_pad($m[1], 2, '0', STR_PAD_LEFT);
            $month = $months[strtolower($m[2])] ?? null;
            $year = $m[3];
            if ($month) {
                $date = "{$year}-{$month}-{$day}";
                return ['start' => $date, 'end' => $date];
            }
        }
        if (preg_match('/^(\w+)\s+(\d{4})$/i', $dateString, $m)) {
            $month = $months[strtolower($m[1])] ?? null;
            $year = $m[2];
            if ($month) {
                $startDate = "{$year}-{$month}-01";
                $lastDay = date('t', strtotime($startDate));
                $endDate = "{$year}-{$month}-{$lastDay}";
                return ['start' => $startDate, 'end' => $endDate];
            }
        }
        if (preg_match('/^(\d{4})$/', $dateString, $m)) {
            $year = $m[1];
            return ['start' => "{$year}-01-01", 'end' => "{$year}-12-31"];
        }
        if (preg_match('/^(\d{4})-(\d{4})$/', $dateString, $m)) {
            return ['start' => "{$m[1]}-01-01", 'end' => "{$m[2]}-12-31"];
        }
        // ISO date format YYYY-MM-DD
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $dateString, $m)) {
            return ['start' => $dateString, 'end' => $dateString];
        }
        return null;
    }

    /**
     * Split compound dates (semicolon, comma, or "and" separated) into individual dates.
     * Examples: "1843-08-12; 1847-03-04; 1856" or "1909, 1910, 1911"
     */
    private function splitCompoundDates($dateString)
    {
        $dateString = trim($dateString);

        // Split by semicolon, comma, or " and "
        $parts = preg_split('/\s*[;,]\s*|\s+and\s+/i', $dateString);

        $dates = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if (!empty($part)) {
                $dates[] = $part;
            }
        }

        return count($dates) > 1 ? $dates : [$dateString];
    }

    /**
     * Create date events from a compound date string.
     * Returns array of created event IDs.
     */
    private function createDatesFromCompound($objectId, $compoundDateString, $eventTypeId = 111)
    {
        $dates = $this->splitCompoundDates($compoundDateString);
        $createdIds = [];

        foreach ($dates as $dateString) {
            $eventId = $this->linkDateToObject($objectId, $dateString, $eventTypeId);
            if ($eventId) {
                $createdIds[] = $eventId;
            }
        }

        return $createdIds;
    }

    /**
     * Create date event(s) from NER entity - handles compound dates.
     */
    public function executeCreateDate($request)
    {
        $this->getResponse()->setContentType('application/json');

        $entityId = $request->getParameter('entity_id');
        $splitDates = $request->getParameter('split_dates', true); // Default to splitting

        $entity = Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
            ->where('id', $entityId)
            ->first();

        if (!$entity) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Entity not found']));
        }

        if ($entity->entity_type !== 'DATE') {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Entity is not a DATE type']));
        }

        $createdIds = [];
        $dateString = $entity->entity_value;

        if ($splitDates) {
            // Split compound dates and create individual events
            $createdIds = $this->createDatesFromCompound($entity->object_id, $dateString);
        } else {
            // Create single event with original string
            $eventId = $this->linkDateToObject($entity->object_id, $dateString);
            if ($eventId) {
                $createdIds[] = $eventId;
            }
        }

        if (count($createdIds) > 0) {
            // Update entity status
            Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
                ->where('id', $entityId)
                ->update([
                    'status' => 'linked',
                    'linked_actor_id' => $createdIds[0], // Store first event ID
                    'reviewed_by' => $this->getUser()->getAttribute('user_id'),
                    'reviewed_at' => date('Y-m-d H:i:s')
                ]);

            return $this->renderText(json_encode([
                'success' => true,
                'action' => 'created',
                'event_ids' => $createdIds,
                'count' => count($createdIds),
                'message' => count($createdIds) . ' date event(s) created'
            ]));
        }

        return $this->renderText(json_encode([
            'success' => false,
            'error' => 'Could not parse date(s): ' . $dateString
        ]));
    }

    /**
     * Preview compound date splitting without creating events.
     */
    public function executePreviewDateSplit($request)
    {
        $this->getResponse()->setContentType('application/json');

        $dateString = $request->getParameter('date_string');
        if (!$dateString) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'No date string provided']));
        }

        $dates = $this->splitCompoundDates($dateString);
        $parsed = [];

        foreach ($dates as $date) {
            $result = $this->parseDateString($date);
            $parsed[] = [
                'original' => $date,
                'parsed' => $result,
                'valid' => $result !== null
            ];
        }

        return $this->renderText(json_encode([
            'success' => true,
            'original' => $dateString,
            'split_count' => count($dates),
            'dates' => $parsed
        ]));
    }

    public function executeBulkSave($request)
    {
        $this->getResponse()->setContentType('application/json');
        
        $data = json_decode($request->getContent(), true);
        if (!$data || !isset($data['decisions'])) {
            $data = ['decisions' => json_decode($request->getParameter('decisions'), true)];
        }
        
        $results = ['success' => 0, 'failed' => 0, 'errors' => []];
        
        foreach ($data['decisions'] as $decision) {
            try {
                $entityId = $decision['entity_id'];
                $action = $decision['action'];
                
                $entity = Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
                    ->where('id', $entityId)
                    ->first();
                
                if (!$entity) {
                    $results['failed']++;
                    $results['errors'][] = "Entity $entityId not found";
                    continue;
                }
                
                                // Track corrections for training feedback
                $hasValueEdit = isset($decision['edited_value']) && !empty($decision['edited_value']) && $decision['edited_value'] !== $entity->entity_value;
                $hasTypeEdit = isset($decision['edited_type']) && !empty($decision['edited_type']) && $decision['edited_type'] !== $entity->entity_type;
                
                // Store original values before updating
                $updateData = [];
                if ($hasValueEdit) {
                    $updateData['original_value'] = $entity->entity_value;
                    $updateData['entity_value'] = $decision['edited_value'];
                    $entity->entity_value = $decision['edited_value'];
                }
                if ($hasTypeEdit) {
                    $updateData['original_type'] = $entity->entity_type;
                    $updateData['entity_type'] = $decision['edited_type'];
                    $entity->entity_type = $decision['edited_type'];
                }
                
                // Set correction type for training
                if ($hasValueEdit && $hasTypeEdit) {
                    $updateData['correction_type'] = 'both';
                } elseif ($hasValueEdit) {
                    $updateData['correction_type'] = 'value_edit';
                } elseif ($hasTypeEdit) {
                    $updateData['correction_type'] = 'type_change';
                }
                
                if (!empty($updateData)) {
                    Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
                        ->where('id', $entityId)
                        ->update($updateData);
                }
                
                $shouldDispatchEvent = false;
                $linkedTargetId = null;

                if ($action === 'create') {
                    $createType = $decision['create_type'] ?? 'create_subject';
                    $this->processCreate($entity, $createType);
                    $shouldDispatchEvent = true;
                } elseif ($action === 'create_date') {
                    // Handle date creation with optional splitting
                    $splitDates = isset($decision['split_dates']) ? (bool)$decision['split_dates'] : true;
                    $this->processDateCreate($entity, $splitDates);
                    $shouldDispatchEvent = true;
                } elseif ($action === 'link') {
                    $linkedTargetId = $decision['target_id'];
                    $this->processLink($entity, $linkedTargetId);
                    $shouldDispatchEvent = true;
                } elseif ($action === 'reject' || $action === 'approved') {
                    $correctionType = $action === 'reject' ? 'rejected' : 'approved';
                    Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
                        ->where('id', $entityId)
                        ->update([
                            'status' => $action,
                            'correction_type' => $correctionType,
                            'reviewed_at' => date('Y-m-d H:i:s')
                        ]);
                    // Dispatch event for approved entities (not rejected)
                    $shouldDispatchEvent = ($action === 'approved');
                }

                // Dispatch entity approval event for cache sync
                if ($shouldDispatchEvent) {
                    $this->dispatchEntityApproved($entity, $linkedTargetId);
                }

                $results['success']++;
                
            } catch (Exception $e) {
                $results['failed']++;
                $results['errors'][] = $e->getMessage();
            }
        }
        
        return $this->renderText(json_encode(['success' => true, 'results' => $results]));
    }
    
    private function processCreate($entity, $createType)
    {
        $culture = $this->getUserCulture();
        $type = str_replace('create_', '', $createType);

        if ($type === 'actor') {
            // Check if actor exists
            $existing = Illuminate\Database\Capsule\Manager::table('actor_i18n')
                ->where('authorized_form_of_name', $entity->entity_value)
                ->first();

            if ($existing) {
                $this->linkActorToObject($entity->object_id, $existing->id);
                $actorId = $existing->id;
            } else {
                // Create actor with raw SQL (faster than Propel)
                $entityTypeId = ($entity->entity_type === 'ORG') ? self::CORPORATE_BODY_ID : self::PERSON_ID;

                // Insert into object table first
                $actorId = Illuminate\Database\Capsule\Manager::table('object')->insertGetId([
                    'class_name' => 'QubitActor',
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s')
                ]);

                // Insert into actor table
                Illuminate\Database\Capsule\Manager::table('actor')->insert([
                    'id' => $actorId,
                    'entity_type_id' => $entityTypeId,
                    'source_culture' => $culture
                ]);

                // Insert into actor_i18n table
                Illuminate\Database\Capsule\Manager::table('actor_i18n')->insert([
                    'id' => $actorId,
                    'culture' => $culture,
                    'authorized_form_of_name' => $entity->entity_value
                ]);
                
                // Create slug
                $slug = $this->generateSlug($entity->entity_value);
                Illuminate\Database\Capsule\Manager::table('slug')->insert([
                    'object_id' => $actorId,
                    'slug' => $slug
                ]);
                
                $this->linkActorToObject($entity->object_id, $actorId);
            }
            
            Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
                ->where('id', $entity->id)
                ->update(['status' => 'linked', 'linked_actor_id' => $actorId, 'reviewed_at' => date('Y-m-d H:i:s')]);
                
        } elseif ($type === 'place') {
            $existing = Illuminate\Database\Capsule\Manager::table('term')
                ->join('term_i18n', 'term.id', '=', 'term_i18n.id')
                ->where('term.taxonomy_id', self::TAXONOMY_PLACE_ID)
                ->where('term_i18n.name', $entity->entity_value)
                ->first();
            
            if ($existing) {
                $this->linkPlaceToObject($entity->object_id, $existing->id);
                $termId = $existing->id;
            } else {
                // Create term with raw SQL
                $termId = Illuminate\Database\Capsule\Manager::table('object')->insertGetId([
                    'class_name' => 'QubitTerm',
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s')
                ]);
                
                Illuminate\Database\Capsule\Manager::table('term')->insert([
                    'id' => $termId,
                    'taxonomy_id' => self::TAXONOMY_PLACE_ID,
                    'source_culture' => $culture
                ]);

                Illuminate\Database\Capsule\Manager::table('term_i18n')->insert([
                    'id' => $termId,
                    'culture' => $culture,
                    'name' => $entity->entity_value
                ]);

                $slug = $this->generateSlug($entity->entity_value);
                Illuminate\Database\Capsule\Manager::table('slug')->insert([
                    'object_id' => $termId,
                    'slug' => $slug
                ]);

                $this->linkPlaceToObject($entity->object_id, $termId);
            }

            Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
                ->where('id', $entity->id)
                ->update(['status' => 'linked', 'linked_actor_id' => $termId, 'reviewed_at' => date('Y-m-d H:i:s')]);

        } elseif ($type === 'subject') {
            $existing = Illuminate\Database\Capsule\Manager::table('term')
                ->join('term_i18n', 'term.id', '=', 'term_i18n.id')
                ->where('term.taxonomy_id', self::TAXONOMY_SUBJECT_ID)
                ->where('term_i18n.name', $entity->entity_value)
                ->first();
            
            if ($existing) {
                $this->linkSubjectToObject($entity->object_id, $existing->id);
                $termId = $existing->id;
            } else {
                $termId = Illuminate\Database\Capsule\Manager::table('object')->insertGetId([
                    'class_name' => 'QubitTerm',
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s')
                ]);
                
                Illuminate\Database\Capsule\Manager::table('term')->insert([
                    'id' => $termId,
                    'taxonomy_id' => self::TAXONOMY_SUBJECT_ID,
                    'source_culture' => $culture
                ]);

                Illuminate\Database\Capsule\Manager::table('term_i18n')->insert([
                    'id' => $termId,
                    'culture' => $culture,
                    'name' => $entity->entity_value
                ]);
                
                $slug = $this->generateSlug($entity->entity_value);
                Illuminate\Database\Capsule\Manager::table('slug')->insert([
                    'object_id' => $termId,
                    'slug' => $slug
                ]);
                
                $this->linkSubjectToObject($entity->object_id, $termId);
            }
            
            Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
                ->where('id', $entity->id)
                ->update(['status' => 'linked', 'linked_actor_id' => $termId, 'reviewed_at' => date('Y-m-d H:i:s')]);
        } elseif ($type === 'date') {
            $eventId = $this->linkDateToObject($entity->object_id, $entity->entity_value);
            Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
                ->where('id', $entity->id)
                ->update(['status' => 'linked', 'linked_actor_id' => $eventId, 'reviewed_at' => date('Y-m-d H:i:s')]);
        }
    }
    
    private function generateSlug($name)
    {
        $slug = strtolower(trim($name));
        $slug = preg_replace('/[^a-z0-9-]/', '-', $slug);
        $slug = preg_replace('/-+/', '-', $slug);
        $slug = trim($slug, '-');
        
        // Check uniqueness
        $baseSlug = $slug;
        $counter = 1;
        while (Illuminate\Database\Capsule\Manager::table('slug')->where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . $counter;
            $counter++;
        }
        
        return $slug;
    }
    
    private function processLink($entity, $targetId)
    {
        if ($entity->entity_type === 'PERSON' || $entity->entity_type === 'ORG') {
            $this->linkActorToObject($entity->object_id, $targetId);
        } elseif ($entity->entity_type === 'GPE') {
            $this->linkPlaceToObject($entity->object_id, $targetId);
        } else {
            $this->linkDateToObject($entity->object_id, $entity->entity_value);
        }
        
        Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
            ->where('id', $entity->id)
            ->update(['status' => 'linked', 'linked_actor_id' => $targetId, 'reviewed_at' => date('Y-m-d H:i:s')]);
    }

    /**
     * Process date entity creation - handles compound dates.
     */
    private function processDateCreate($entity, $splitDates = true)
    {
        $dateString = $entity->entity_value;

        if ($splitDates) {
            // Split compound dates and create individual events
            $createdIds = $this->createDatesFromCompound($entity->object_id, $dateString);
        } else {
            // Create single event with original string
            $eventId = $this->linkDateToObject($entity->object_id, $dateString);
            $createdIds = $eventId ? [$eventId] : [];
        }

        if (count($createdIds) > 0) {
            Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
                ->where('id', $entity->id)
                ->update([
                    'status' => 'linked',
                    'linked_actor_id' => $createdIds[0],
                    'reviewed_by' => $this->getUser()->getAttribute('user_id'),
                    'reviewed_at' => date('Y-m-d H:i:s')
                ]);
        }
    }

    /**
     * Generate summary and save to Scope & Content field
     */
    public function executeSummarize($request)
    {
        $this->getResponse()->setContentType('application/json');

        $objectId = $request->getParameter('id');
        $maxLength = $request->getParameter('max_length', 1000);
        $minLength = $request->getParameter('min_length', 100);

        $object = $this->getInformationObject($objectId);

        if (!$object) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Object not found']));
        }

        // Get text to summarize - prefer PDF, fallback to metadata
        $pdfPath = $this->getDigitalObjectPath($objectId);
        $nerService = new ahgNerService();

        // Check if summarizer is available
        if (!$nerService->isSummarizerAvailable()) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Summarizer service not available']));
        }

        $result = null;

        if ($pdfPath && file_exists($pdfPath)) {
            // Summarize from PDF
            $result = $nerService->summarizeFromPdf($pdfPath, $maxLength, $minLength);
        } else {
            // Summarize from metadata text
            $text = $this->getObjectTextForSummary($object);

            if (empty(trim($text))) {
                return $this->renderText(json_encode(['success' => false, 'error' => 'No text content found to summarize']));
            }

            $result = $nerService->summarize($text, $maxLength, $minLength);
        }

        if (!isset($result['success']) || !$result['success']) {
            return $this->renderText(json_encode($result));
        }

        $summary = $result['summary'] ?? null;

        if (empty($summary)) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'No summary generated']));
        }

        // Save summary to Scope & Content field
        $saved = $this->saveScopeAndContent($objectId, $summary);

        // issue #140 - record the summarization inference into ahg_ai_inference.
        if ($pdfPath && file_exists($pdfPath)) {
            $pdfBytes  = @file_get_contents($pdfPath);
            $inHash    = is_string($pdfBytes) ? hash('sha256', $pdfBytes) : str_repeat('0', 64);
            $inExcerpt = 'pdf:' . basename($pdfPath);
        } else {
            [$inHash, $inExcerpt] = $this->aiHashExcerpt($text ?? '');
        }
        [$outHash, $outExcerpt] = $this->aiHashExcerpt((string) $summary);
        $this->recordAiInference([
            'serviceName'    => 'SUMMARIZE',
            'modelName'      => $result['model'] ?? 'unknown',
            'modelVersion'   => $result['model_version'] ?? 'unknown',
            'inputHash'      => $inHash,
            'inputExcerpt'   => $inExcerpt,
            'outputHash'     => $outHash,
            'outputExcerpt'  => $outExcerpt,
            'targetEntityId' => $objectId,
            'targetField'    => 'scope_and_content',
            'standard'       => 'ISAD(G)-scope_and_content',
            'elapsedMs'      => $result['processing_time_ms'] ?? null,
            'userId'         => $this->userId(),
        ]);
        $this->signAiOutputC2pa((int) $objectId, 'ai-generated', $result['model'] ?? 'summarizer', $result['model_version'] ?? null, (string) $summary);

        return $this->renderText(json_encode([
            'success' => true,
            'summary' => $summary,
            'summary_length' => strlen($summary),
            'original_length' => $result['original_length'] ?? 0,
            'processing_time_ms' => $result['processing_time_ms'] ?? 0,
            'saved' => $saved,
            'source' => $pdfPath ? 'pdf' : 'metadata'
        ]));
    }

    /**
     * Get text suitable for summarization (excludes scope_and_content to avoid circular reference)
     */
    private function getObjectTextForSummary($object)
    {
        $parts = [];

        // Get title
        if (!empty($object->title)) {
            $parts[] = $object->title;
        }

        // Get archival history
        if (!empty($object->archivalHistory)) {
            $parts[] = $object->archivalHistory;
        }

        // Get extent and medium
        if (!empty($object->extentAndMedium)) {
            $parts[] = $object->extentAndMedium;
        }

        // Get arrangement
        if (!empty($object->arrangement)) {
            $parts[] = $object->arrangement;
        }

        // Get physical characteristics
        if (!empty($object->physicalCharacteristics)) {
            $parts[] = $object->physicalCharacteristics;
        }

        // Get acquisition info
        if (!empty($object->acquisition)) {
            $parts[] = $object->acquisition;
        }

        return implode("\n\n", $parts);
    }

    /**
     * Save summary to Scope & Content field.
     *
     * Prepends "[AI Summarized] " to the summary text.
     * - If existing text starts with "[AI Summarized]", it is replaced (re-summarization).
     * - If existing text does NOT start with "[AI Summarized]", it has been moderated - do not overwrite.
     */
    private function saveScopeAndContent($objectId, $summary)
    {
        try {
            $culture = $this->getUserCulture();
            $taggedSummary = '[AI Summarized] ' . $summary;

            // Check if i18n record exists
            $existing = Illuminate\Database\Capsule\Manager::table('information_object_i18n')
                ->where('id', $objectId)
                ->where('culture', $culture)
                ->first();

            if ($existing) {
                $currentText = $existing->scope_and_content ?? '';

                // If field has content that does NOT start with [AI Summarized], it has been
                // moderated by a human - do not overwrite.
                if (!empty(trim($currentText)) && strpos($currentText, '[AI Summarized]') !== 0) {
                    return false;
                }

                // Empty or starts with [AI Summarized] - safe to replace
                Illuminate\Database\Capsule\Manager::table('information_object_i18n')
                    ->where('id', $objectId)
                    ->where('culture', $culture)
                    ->update(['scope_and_content' => $taggedSummary]);
            } else {
                // Insert new
                Illuminate\Database\Capsule\Manager::table('information_object_i18n')
                    ->insert([
                        'id' => $objectId,
                        'culture' => $culture,
                        'scope_and_content' => $taggedSummary
                    ]);
            }

            return true;
        } catch (Exception $e) {
            error_log("Error saving scope and content: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Translate record fields using NLLB-200
     */
    public function executeTranslate($request)
    {
        $this->getResponse()->setContentType('application/json');

        $objectId = $request->getParameter('id');
        $data = json_decode($request->getContent(), true);

        if (!$data) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Invalid JSON data']));
        }

        $sourceLang = $data['source'] ?? 'en';
        $targetLang = $data['target'] ?? 'af';
        $fields = $data['fields'] ?? ['title' => true, 'scope_content' => true];

        $object = $this->getInformationObject($objectId);

        if (!$object) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Object not found']));
        }

        $startTime = microtime(true);

        // Get field values
        $translations = [];
        $errors = [];

        // Translate title
        if (!empty($fields['title']) && !empty($object->title)) {
            $result = $this->callTranslationApi($object->title, $sourceLang, $targetLang);
            if ($result['success']) {
                $translations['title'] = [
                    'original' => $object->title,
                    'translated' => $result['translated']
                ];
            } else {
                $errors[] = 'Title: ' . ($result['error'] ?? 'Translation failed');
            }
        }

        // Translate scope and content
        if (!empty($fields['scope_content']) && !empty($object->scopeAndContent)) {
            $result = $this->callTranslationApi($object->scopeAndContent, $sourceLang, $targetLang);
            if ($result['success']) {
                $translations['scope_content'] = [
                    'original' => $object->scopeAndContent,
                    'translated' => $result['translated']
                ];
            } else {
                $errors[] = 'Scope & Content: ' . ($result['error'] ?? 'Translation failed');
            }
        }

        $processingTime = round((microtime(true) - $startTime) * 1000);

        if (empty($translations) && !empty($errors)) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => implode('; ', $errors)
            ]));
        }

        if (!empty($translations)) {
            $this->signAiOutputC2pa((int) $objectId, 'ai-generated', 'ahg-ai-gateway/translate', $sourceLang.'-'.$targetLang, (string) json_encode($translations, JSON_UNESCAPED_UNICODE));
        }

        return $this->renderText(json_encode([
            'success' => true,
            'translations' => $translations,
            'source_lang' => $sourceLang,
            'target_lang' => $targetLang,
            'processing_time_ms' => $processingTime,
            'errors' => $errors
        ]));
    }

    /**
     * Get available languages
     */
    public function executeTranslateLanguages($request)
    {
        $this->getResponse()->setContentType('application/json');

        // Route through the AHG AI gateway (keyed + SSRF-guarded) instead of a
        // direct node port (migration 2026-06-15).
        $langs = \AtomFramework\Services\AI\AiGatewayClient::fromSettings()->translateLanguages();

        if ($langs === null) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => 'Could not fetch languages'
            ]));
        }

        return $this->renderText(json_encode($langs));
    }

    /**
     * Call the translation API
     */
    private function callTranslationApi($text, $sourceLang, $targetLang)
    {
        // Route through the AHG AI gateway (keyed from ahg_ai_settings +
        // SSRF-guarded) instead of a direct node port (migration 2026-06-15).
        $data = \AtomFramework\Services\AI\AiGatewayClient::fromSettings()
            ->translate((string) $text, (string) $sourceLang, (string) $targetLang);

        if ($data === null) {
            return ['success' => false, 'error' => 'Translation service unavailable'];
        }

        if (!isset($data['success']) || !$data['success']) {
            return ['success' => false, 'error' => $data['error'] ?? 'Unknown error'];
        }

        return [
            'success' => true,
            'translated' => $data['translated'] ?? ''
        ];
    }

    /**
     * Handwriting Text Recognition (HTR) with Zone Detection
     * Uses models at /opt/ahg-ai/models/date, digits, letters
     * Zone detection enabled by default - detects text lines and processes each separately
     */
    public function executeHtr($request)
    {
        $this->getResponse()->setContentType('application/json');

        $objectId = $request->getParameter('id');
        $data = json_decode($request->getContent(), true);
        $mode = $data['mode'] ?? 'all';
        $useZones = $data['use_zones'] ?? true;  // Zone detection enabled by default

        $object = $this->getInformationObject($objectId);

        if (!$object) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Object not found']));
        }

        // Get digital object path (images only for HTR)
        $imagePath = $this->getDigitalObjectPath($objectId, 'image');

        if (!$imagePath || !file_exists($imagePath)) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'No image found for HTR. Path checked: ' . ($imagePath ?: 'none')]));
        }

        $startTime = microtime(true);

        // Stub mode for testing - returns test data without calling API
        if ($mode === 'stub') {
            $processingTime = round((microtime(true) - $startTime) * 1000);
            return $this->renderText(json_encode([
                'success' => true,
                'results' => ['Test Result 1', 'Test Result 2', '1923-04-15', 'Sample Text'],
                'zones' => [
                    ['zone_id' => 0, 'bbox' => ['x' => 10, 'y' => 20, 'w' => 200, 'h' => 30], 'text' => 'Test Result 1'],
                    ['zone_id' => 1, 'bbox' => ['x' => 10, 'y' => 60, 'w' => 200, 'h' => 30], 'text' => 'Test Result 2'],
                    ['zone_id' => 2, 'bbox' => ['x' => 10, 'y' => 100, 'w' => 150, 'h' => 30], 'text' => '1923-04-15'],
                    ['zone_id' => 3, 'bbox' => ['x' => 10, 'y' => 140, 'w' => 180, 'h' => 30], 'text' => 'Sample Text']
                ],
                'zones_detected' => 4,
                'count' => 4,
                'processing_time_ms' => $processingTime,
                'image_path' => $imagePath,
                'use_zones' => true,
                'debug' => 'Stub mode - API not called'
            ]));
        }

        // Call the HTR service through the AI gateway (heratio#131).
        // app_htr_url is the full gateway HTR endpoint - not suffixed.
        $url    = $this->config('app_htr_url', 'https://ai.theahg.co.za/ai/v1/htr');
        $apiKey = $this->config('app_ai_api_key', ''); // no embedded credential (security audit 2026-06-15)

        $payload = json_encode([
            'image_path' => $imagePath,
            'mode' => $mode,  // all, date, digits, letters
            'use_zones' => $useZones  // Enable zone detection
        ]);

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 120);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        $processingTime = round((microtime(true) - $startTime) * 1000);

        if ($error) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => 'Connection error: ' . $error
            ]));
        }

        if ($httpCode !== 200) {
            $data = json_decode($response, true);
            return $this->renderText(json_encode([
                'success' => false,
                'error' => $data['error'] ?? "HTTP $httpCode"
            ]));
        }

        $result = json_decode($response, true);

        if (!$result || !isset($result['success']) || !$result['success']) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => $result['error'] ?? 'HTR extraction failed'
            ]));
        }

        // Build response with zone information
        $response = [
            'success' => true,
            'mode' => $mode,
            'use_zones' => $result['use_zones'] ?? $useZones,
            'results' => $result['results'] ?? [],
            'text' => $result['text'] ?? '',
            'count' => count($result['results'] ?? []),
            'processing_time_ms' => $processingTime,
            'image_path' => $imagePath
        ];

        // Include zone info if available
        if (!empty($result['zones'])) {
            $response['zones'] = $result['zones'];
            $response['zones_detected'] = $result['zones_detected'] ?? count($result['zones']);
        }

        // issue #140 - record the HTR inference into ahg_ai_inference.
        $imageBytes = @file_get_contents($imagePath);
        $inHash     = is_string($imageBytes) ? hash('sha256', $imageBytes) : str_repeat('0', 64);
        $htrConfidence = null;
        if (isset($result['cer']) && is_numeric($result['cer'])) {
            // CER is an error rate - flip to "higher is better" confidence.
            $htrConfidence = max(0.0, min(1.0, 1.0 - (float) $result['cer']));
        } elseif (isset($result['confidence']) && is_numeric($result['confidence'])) {
            $htrConfidence = max(0.0, min(1.0, (float) $result['confidence']));
        }
        [$outHash, $outExcerpt] = $this->aiHashExcerpt((string) json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->recordAiInference([
            'serviceName'    => 'HTR',
            'modelName'      => $result['model'] ?? 'trocr-base-handwritten',
            'modelVersion'   => $result['model_version'] ?? 'unknown',
            'inputHash'      => $inHash,
            'inputExcerpt'   => 'image:' . basename($imagePath),
            'outputHash'     => $outHash,
            'outputExcerpt'  => $outExcerpt,
            'targetEntityId' => $objectId,
            'targetField'    => 'transcript',
            'standard'       => 'ISAD(G)',
            'confidence'     => $htrConfidence,
            'endpoint'       => $url,
            'elapsedMs'      => $processingTime,
            'userId'         => $this->userId(),
        ]);
        $this->signAiOutputC2pa((int) $objectId, 'ai-generated', $result['model'] ?? 'trocr-base-handwritten', $result['model_version'] ?? null, (string) json_encode($result, JSON_UNESCAPED_UNICODE));

        return $this->renderText(json_encode($response));
    }

    // =========================================================================
    // LLM DESCRIPTION SUGGESTION ACTIONS
    // =========================================================================

    /**
     * Generate a description suggestion for an object
     * POST /ai/suggest/:id
     */
    public function executeSuggest($request)
    {
        $this->getResponse()->setContentType('application/json');

        $objectId = $request->getParameter('id');
        $data = json_decode($request->getContent(), true) ?: [];

        $templateId = $data['template_id'] ?? null;
        $llmConfigId = $data['llm_config_id'] ?? null;

        $object = $this->getInformationObject($objectId);
        if (!$object) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Object not found']));
        }

        $userId = $this->getUser()->getAttribute('user_id');

        $service = new DescriptionService();
        $result = $service->generateSuggestion($objectId, $templateId, $llmConfigId, $userId);

        if (!empty($result['success']) && !empty($result['suggested_text'])) {
            $this->signAiOutputC2pa((int) $objectId, 'ai-generated', $result['model_used'] ?? null, null, (string) $result['suggested_text']);
        }

        return $this->renderText(json_encode($result));
    }

    /**
     * Get suggestion review dashboard
     * GET /ai/suggest/review
     */
    public function executeSuggestReview($request)
    {
        $service = new DescriptionService();

        $repositoryId = $request->getParameter('repository');
        $this->pendingSuggestions = $service->getPendingSuggestions($repositoryId, 100);
        // Records excluded from AI processing since the suggestion was made (catalogue#334):
        // flagged so approving one is an informed choice.
        $ids = array_map(fn ($s) => (int) $s->object_id, is_array($this->pendingSuggestions) ? $this->pendingSuggestions : iterator_to_array($this->pendingSuggestions));
        $allowed = array_flip(\AtomFramework\Services\AI\AiExclusionService::allowedIds($ids));
        $this->aiExcluded = array_flip(array_filter($ids, fn ($i) => !isset($allowed[$i])));
        $this->stats = $service->getStatistics();

        // Get repositories for filter dropdown
        $culture = $this->getUserCulture();
        $this->repositories = Illuminate\Database\Capsule\Manager::table('actor as a')
            ->join('actor_i18n as ai', 'a.id', '=', 'ai.id')
            ->whereIn('a.id', function ($query) {
                $query->select('repository_id')
                    ->from('information_object')
                    ->whereNotNull('repository_id')
                    ->distinct();
            })
            ->where('ai.culture', $culture)
            ->select('a.id', 'ai.authorized_form_of_name as name')
            ->orderBy('ai.authorized_form_of_name')
            ->get()
            ->toArray();

        $this->selectedRepository = $repositoryId;
    }

    /**
     * View a single suggestion
     * GET /ai/suggest/:id/view
     */
    public function executeSuggestView($request)
    {
        $this->getResponse()->setContentType('application/json');

        $suggestionId = $request->getParameter('id');

        $service = new DescriptionService();
        $suggestion = $service->getSuggestion($suggestionId);

        if (!$suggestion) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Suggestion not found']));
        }

        // Get object title
        $culture = $this->getUserCulture();
        $object = Illuminate\Database\Capsule\Manager::table('information_object_i18n')
            ->where('id', $suggestion->object_id)
            ->where('culture', $culture)
            ->first();

        $slug = Illuminate\Database\Capsule\Manager::table('slug')
            ->where('object_id', $suggestion->object_id)
            ->first();

        return $this->renderText(json_encode([
            'success' => true,
            'suggestion' => $suggestion,
            'object_title' => $object->title ?? 'Untitled',
            'object_slug' => $slug->slug ?? null,
        ]));
    }

    /**
     * Process suggestion decision (approve/reject)
     * POST /ai/suggest/:id/decision
     */
    public function executeSuggestDecision($request)
    {
        $this->getResponse()->setContentType('application/json');

        $suggestionId = $request->getParameter('id');
        $data = json_decode($request->getContent(), true) ?: [];

        $decision = $data['decision'] ?? '';
        $editedText = $data['edited_text'] ?? null;
        $notes = $data['notes'] ?? null;

        $userId = $this->getUser()->getAttribute('user_id');

        $service = new DescriptionService();

        if ($decision === 'approve') {
            $result = $service->approveSuggestion($suggestionId, $userId, $editedText, $notes);
            // A human revised the AI text before saving it: sign it as ai-assisted.
            if (!empty($result['success']) && ($result['status'] ?? '') === 'edited') {
                $this->signAiOutputC2pa((int) ($result['object_id'] ?? 0), 'ai-assisted', 'llm-description-suggestion', null, (string) ($result['text_saved'] ?? ''));
            }
        } elseif ($decision === 'reject') {
            $result = $service->rejectSuggestion($suggestionId, $userId, $notes);
        } else {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Invalid decision']));
        }

        return $this->renderText(json_encode($result));
    }

    /**
     * Relationships proposed through the API (GLAM MCP).
     * GET /ai/relationship/review?status=pending|approved|rejected
     */
    public function executeRelationshipReview($request)
    {
        if (!$this->getUser()->hasCredential(['administrator', 'editor'], false)) {
            $this->forward('admin', 'secure');
        }
        $service = new RelationshipProposalService();
        $this->available = $service->available();
        $this->status = in_array($request->getParameter('status'), ['approved', 'rejected'], true) ? $request->getParameter('status') : 'pending';
        $this->proposals = $this->available ? $service->listProposals($this->status, $this->getUserCulture()) : [];
        $this->counts = $this->available ? $service->counts() : [];
    }

    /**
     * POST /ai/relationship/:id/decision  decision=approve|reject, notes
     */
    public function executeRelationshipDecision($request)
    {
        if (!$request->isMethod('post') || !$this->getUser()->hasCredential(['administrator', 'editor'], false)) {
            $this->forward('admin', 'secure');
        }
        $service = new RelationshipProposalService();
        $userId = (int) $this->getUser()->getAttribute('user_id');
        $notes = trim((string) $request->getParameter('notes', '')) ?: null;
        $id = (int) $request->getParameter('id');
        $result = 'approve' === $request->getParameter('decision')
            ? $service->approve($id, $userId, $this->getUserCulture(), $notes)
            : $service->reject($id, $userId, $notes);
        $this->getUser()->setFlash($result['success'] ? 'notice' : 'error', $result['success']
            ? ('approve' === $request->getParameter('decision') ? 'Relationship saved on both authority records.' : 'Relationship rejected.')
            : $result['error']);
        $this->redirect('/ai/relationship/review');
    }

    /**
     * Describe Object/Image using LLM vision.
     * POST /ai/describe/:id
     */
    public function executeDescribeObject($request)
    {
        $this->getResponse()->setContentType('application/json');

        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Not authenticated']));
        }

        $objectId = (int) $request->getParameter('id');
        if (!$objectId) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Object ID required']));
        }

        // Get the object title and existing description for context
        $culture = \AtomExtensions\Helpers\CultureHelper::getCulture();
        $io = DB::table('information_object_i18n')
            ->where('id', $objectId)->where('culture', $culture)->first();
        $title = $io->title ?? 'Untitled';

        // Get digital object info
        $dObj = DB::table('digital_object')->where('object_id', $objectId)->first();
        if (!$dObj) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'No digital object found']));
        }

        $mimeType = $dObj->mime_type ?? '';
        $fileName = $dObj->name ?? '';

        // Build a description prompt
        $systemPrompt = 'You are an archival cataloguer. Describe the visual content of this archival object for a catalogue record. '
            . 'Be factual, concise, and use archival description conventions. Focus on what is depicted, materials, condition if visible, '
            . 'and any text or inscriptions visible. Write 2-4 sentences.';

        $userPrompt = "Archival record: \"{$title}\"\n"
            . "File: {$fileName} ({$mimeType})\n"
            . "Existing description: " . ($io->scope_and_content ?? 'None') . "\n\n"
            . "Please provide a visual description of this object suitable for the archival catalogue.";

        try {
            require_once $this->config('sf_plugins_dir') . '/ahgAIPlugin/lib/Services/LlmService.php';
            $llmService = new \LlmService();
            $result = $llmService->complete($systemPrompt, $userPrompt);

            if (!($result['success'] ?? false)) {
                return $this->renderText(json_encode(['success' => false, 'error' => $result['error'] ?? 'LLM request failed']));
            }

            $description = trim($result['text'] ?? $result['content'] ?? '');
            $this->signAiOutputC2pa($objectId, 'ai-generated', $result['model'] ?? 'llm', null, $description);

            return $this->renderText(json_encode([
                'success' => true,
                'description' => $description,
                'object_id' => $objectId,
                'title' => $title,
                'saved' => false,
            ]));
        } catch (\Exception $e) {
            return $this->renderText(json_encode(['success' => false, 'error' => $e->getMessage()]));
        }
    }

    /**
     * Get suggestions for a specific object
     * GET /ai/suggest/object/:id
     */
    public function executeSuggestObject($request)
    {
        $this->getResponse()->setContentType('application/json');

        $objectId = $request->getParameter('id');
        $status = $request->getParameter('status');

        $service = new DescriptionService();
        $suggestions = $service->getSuggestionsForObject($objectId, $status);

        return $this->renderText(json_encode([
            'success' => true,
            'suggestions' => $suggestions,
        ]));
    }

    /**
     * Get LLM configurations
     * GET /ai/llm/configs
     */
    public function executeLlmConfigs($request)
    {
        $this->getResponse()->setContentType('application/json');

        $activeOnly = $request->getParameter('active', '1') === '1';

        $service = new LlmService();
        $configs = $service->getConfigurations($activeOnly);

        // Remove encrypted API keys from response
        foreach ($configs as &$config) {
            unset($config->api_key_encrypted);
            $config->has_api_key = !empty($config->api_key_encrypted);
        }

        return $this->renderText(json_encode([
            'success' => true,
            'configs' => $configs,
        ]));
    }

    /**
     * Get LLM health status
     * GET /ai/llm/health
     */
    public function executeLlmHealth($request)
    {
        $this->getResponse()->setContentType('application/json');

        $service = new LlmService();
        $health = $service->getAllHealth();

        return $this->renderText(json_encode([
            'success' => true,
            'providers' => $health,
        ]));
    }

    /**
     * Get prompt templates
     * GET /ai/templates
     */
    public function executeTemplates($request)
    {
        $this->getResponse()->setContentType('application/json');

        $activeOnly = $request->getParameter('active', '1') === '1';

        $service = new PromptService();
        $templates = $service->getTemplates($activeOnly);
        $variables = $service->getTemplateVariables();

        return $this->renderText(json_encode([
            'success' => true,
            'templates' => $templates,
            'variables' => $variables,
        ]));
    }

    /**
     * Preview a suggestion without saving
     * POST /ai/suggest/:id/preview
     */
    public function executeSuggestPreview($request)
    {
        $this->getResponse()->setContentType('application/json');

        $objectId = $request->getParameter('id');
        $data = json_decode($request->getContent(), true) ?: [];

        $templateId = $data['template_id'] ?? null;
        $llmConfigId = $data['llm_config_id'] ?? null;

        $object = $this->getInformationObject($objectId);
        if (!$object) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Object not found']));
        }

        // Gather context
        $descService = new DescriptionService();
        $context = $descService->gatherContext($objectId);

        if (!$context['success']) {
            return $this->renderText(json_encode($context));
        }

        // Get template and build prompt
        $promptService = new PromptService();
        $template = $promptService->getTemplateForObject($objectId, $templateId);

        if (!$template) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'No template available']));
        }

        $prompts = $promptService->buildPrompt($template, $context['data']);

        // Generate (but don't save)
        $llmService = new LlmService();
        $result = $llmService->complete($prompts['system'], $prompts['user'], $llmConfigId);

        if (!$result['success']) {
            return $this->renderText(json_encode($result));
        }

        return $this->renderText(json_encode([
            'success' => true,
            'preview_text' => $result['text'],
            'existing_text' => $context['data']['scope_and_content'] ?? null,
            'tokens_used' => $result['tokens_used'],
            'model_used' => $result['model'],
            'generation_time_ms' => $result['generation_time_ms'] ?? 0,
            'template_name' => $template->name,
            'has_ocr' => !empty($context['data']['ocr_text']),
            'context_summary' => [
                'title' => $context['data']['title'],
                'identifier' => $context['data']['identifier'],
                'level' => $context['data']['level_of_description'],
                'date_range' => $context['data']['date_range'],
            ],
        ]));
    }

    // =========================================================================
    // BATCH JOB QUEUE ACTIONS
    // =========================================================================

    /**
     * Batch job queue dashboard
     * GET /ai/batch
     */
    public function executeBatch($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        require_once dirname(__FILE__).'/../../../lib/Services/JobQueueService.php';

        $service = new \ahgAIPlugin\Services\JobQueueService();

        $this->batches = $service->getBatches([], 20);
        $this->taskTypes = $service::getTaskTypes();

        // Get repositories for filter
        $culture = $this->getUserCulture();
        $this->repositories = Illuminate\Database\Capsule\Manager::table('actor')
            ->join('actor_i18n', 'actor.id', '=', 'actor_i18n.id')
            ->where('actor.class_name', 'QubitRepository')
            ->where('actor_i18n.culture', $culture)
            ->orderBy('actor_i18n.authorized_form_of_name')
            ->select('actor.id', 'actor_i18n.authorized_form_of_name as name')
            ->get()
            ->toArray();
    }

    /**
     * Create new batch job
     * POST /ai/batch/create
     */
    public function executeBatchCreate($request)
    {
        $this->getResponse()->setContentType('application/json');

        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Not authenticated']));
        }

        require_once dirname(__FILE__).'/../../../lib/Services/JobQueueService.php';

        $data = json_decode($request->getContent(), true);
        if (!$data) {
            $data = $request->getParameterHolder()->getAll();
        }

        if (empty($data['name']) || empty($data['task_types'])) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Name and task types are required']));
        }

        $service = new \ahgAIPlugin\Services\JobQueueService();

        try {
            // Create batch
            $batchId = $service->createBatch([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'task_types' => $data['task_types'],
                'priority' => $data['priority'] ?? 5,
                'max_concurrent' => $data['max_concurrent'] ?? 5,
                'delay_between_ms' => $data['delay_between_ms'] ?? 1000,
                'max_retries' => $data['max_retries'] ?? 3,
                'options' => $data['options'] ?? null,
                'created_by' => $this->getUser()->getUserId(),
            ]);

            // Get object IDs
            $objectIds = [];

            if (!empty($data['object_ids'])) {
                $objectIds = is_array($data['object_ids']) ? $data['object_ids'] : explode(',', $data['object_ids']);
            } elseif (!empty($data['repository_id'])) {
                // Get objects from repository
                $query = Illuminate\Database\Capsule\Manager::table('information_object')
                    ->where('repository_id', $data['repository_id'])
                    ->where('id', '!=', 1);

                if (!empty($data['level_id'])) {
                    $query->where('level_of_description_id', $data['level_id']);
                }

                if (!empty($data['empty_scope_only'])) {
                    $query->whereNotExists(function($q) {
                        $q->select(Illuminate\Database\Capsule\Manager::raw(1))
                          ->from('information_object_i18n')
                          ->whereRaw('information_object_i18n.id = information_object.id')
                          ->whereNotNull('scope_and_content')
                          ->where('scope_and_content', '!=', '');
                    });
                }

                $objectIds = $query->limit($data['limit'] ?? 1000)->pluck('id')->toArray();
            } elseif (!empty($data['search_query'])) {
                // Search-based selection using title and scope_and_content
                $culture = $this->getUserCulture();
                $searchTerm = '%' . trim($data['search_query']) . '%';
                $query = Illuminate\Database\Capsule\Manager::table('information_object')
                    ->join('information_object_i18n', 'information_object.id', '=', 'information_object_i18n.id')
                    ->where('information_object.id', '!=', 1)
                    ->where('information_object_i18n.culture', '=', $culture)
                    ->where(function ($q) use ($searchTerm) {
                        $q->where('information_object_i18n.title', 'LIKE', $searchTerm)
                          ->orWhere('information_object_i18n.scope_and_content', 'LIKE', $searchTerm)
                          ->orWhere('information_object.identifier', 'LIKE', $searchTerm);
                    });

                // Optional repository filter
                if (!empty($data['repository_id'])) {
                    $query->where('information_object.repository_id', $data['repository_id']);
                }

                // Optional level filter
                if (!empty($data['level_id'])) {
                    $query->where('information_object.level_of_description_id', $data['level_id']);
                }

                // Filter for empty scope if requested
                if (!empty($data['empty_scope_only'])) {
                    $query->where(function ($q) {
                        $q->whereNull('information_object_i18n.scope_and_content')
                          ->orWhere('information_object_i18n.scope_and_content', '=', '');
                    });
                }

                $objectIds = $query->limit($data['limit'] ?? 1000)
                    ->pluck('information_object.id')
                    ->toArray();
            }

            if (empty($objectIds)) {
                $service->deleteBatch($batchId);
                return $this->renderText(json_encode(['success' => false, 'error' => 'No objects selected']));
            }

            // Add items
            $itemCount = $service->addItemsToBatch($batchId, $objectIds, $data['task_types']);

            // Auto-start if requested
            if (!empty($data['auto_start'])) {
                $service->startBatch($batchId);
            }

            return $this->renderText(json_encode([
                'success' => true,
                'batch_id' => $batchId,
                'item_count' => $itemCount,
                'message' => "Batch created with {$itemCount} items",
            ]));

        } catch (\Exception $e) {
            return $this->renderText(json_encode(['success' => false, 'error' => $e->getMessage()]));
        }
    }

    /**
     * Get batch details
     * GET /ai/batch/:id
     */
    public function executeBatchView($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        require_once dirname(__FILE__).'/../../../lib/Services/JobQueueService.php';

        $batchId = (int) $request->getParameter('id');
        $service = new \ahgAIPlugin\Services\JobQueueService();

        $this->batch = $service->getBatch($batchId);
        if (!$this->batch) {
            $this->forward404();
        }

        $this->stats = $service->getBatchStats($batchId);
        $this->jobs = $service->getBatchJobs($batchId, [], 100);
        $this->logs = $service->getLogEvents($batchId, 50);
        $this->taskTypes = $service::getTaskTypes();

        // Get object info for display
        $culture = $this->getUserCulture();
        $objectIds = array_map(function($job) { return $job->object_id; }, $this->jobs);
        $this->objects = [];
        if (!empty($objectIds)) {
            $objects = Illuminate\Database\Capsule\Manager::table('information_object')
                ->join('slug', 'information_object.id', '=', 'slug.object_id')
                ->leftJoin('information_object_i18n', function($join) use ($culture) {
                    $join->on('information_object.id', '=', 'information_object_i18n.id')
                         ->where('information_object_i18n.culture', '=', $culture);
                })
                ->whereIn('information_object.id', $objectIds)
                ->select('information_object.id', 'slug.slug', 'information_object_i18n.title')
                ->get();
            foreach ($objects as $obj) {
                $this->objects[$obj->id] = $obj;
            }
        }
    }

    /**
     * Get batch progress (AJAX)
     * GET /ai/batch/:id/progress
     */
    public function executeBatchProgress($request)
    {
        $this->getResponse()->setContentType('application/json');

        require_once dirname(__FILE__).'/../../../lib/Services/JobQueueService.php';

        $batchId = (int) $request->getParameter('id');
        $service = new \ahgAIPlugin\Services\JobQueueService();

        $batch = $service->getBatch($batchId);
        if (!$batch) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Batch not found']));
        }

        $stats = $service->getBatchStats($batchId);

        return $this->renderText(json_encode([
            'success' => true,
            'status' => $batch->status,
            'progress_percent' => (float) $batch->progress_percent,
            'total' => (int) $batch->total_items,
            'completed' => (int) $batch->completed_items,
            'failed' => (int) $batch->failed_items,
            'stats' => $stats,
        ]));
    }

    /**
     * Batch action (start, pause, resume, cancel, retry)
     * POST /ai/batch/:id/action
     */
    public function executeBatchAction($request)
    {
        $this->getResponse()->setContentType('application/json');

        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Not authenticated']));
        }

        require_once dirname(__FILE__).'/../../../lib/Services/JobQueueService.php';

        $batchId = (int) $request->getParameter('id');
        $data = json_decode($request->getContent(), true) ?: $request->getParameterHolder()->getAll();
        $action = $data['action'] ?? '';

        $service = new \ahgAIPlugin\Services\JobQueueService();

        try {
            switch ($action) {
                case 'start':
                    $result = $service->startBatch($batchId);
                    $message = $result ? 'Batch started' : 'Could not start batch';
                    break;

                case 'pause':
                    $result = $service->pauseBatch($batchId);
                    $message = $result ? 'Batch paused' : 'Could not pause batch';
                    break;

                case 'resume':
                    $result = $service->resumeBatch($batchId);
                    $message = $result ? 'Batch resumed' : 'Could not resume batch';
                    break;

                case 'cancel':
                    $result = $service->cancelBatch($batchId);
                    $message = $result ? 'Batch cancelled' : 'Could not cancel batch';
                    break;

                case 'retry':
                    $count = $service->retryFailed($batchId);
                    $result = $count > 0;
                    $message = $result ? "Retrying {$count} failed jobs" : 'No failed jobs to retry';
                    break;

                case 'delete':
                    $result = $service->deleteBatch($batchId);
                    $message = $result ? 'Batch deleted' : 'Could not delete batch';
                    break;

                default:
                    return $this->renderText(json_encode(['success' => false, 'error' => 'Unknown action']));
            }

            return $this->renderText(json_encode([
                'success' => $result,
                'message' => $message,
            ]));

        } catch (\Exception $e) {
            return $this->renderText(json_encode(['success' => false, 'error' => $e->getMessage()]));
        }
    }

    /**
     * Process next jobs (called by cron or manually)
     * POST /ai/batch/process
     */
    public function executeBatchProcess($request)
    {
        $this->getResponse()->setContentType('application/json');

        require_once dirname(__FILE__).'/../../../lib/Services/JobQueueService.php';

        $service = new \ahgAIPlugin\Services\JobQueueService();

        // Check server load
        if (!$service->checkServerLoad()) {
            return $this->renderText(json_encode([
                'success' => false,
                'error' => 'Server under high load',
            ]));
        }

        // Get running batches
        $batches = $service->getBatches(['status' => 'running']);
        $processed = 0;

        foreach ($batches as $batch) {
            // Get pending jobs
            $jobs = Illuminate\Database\Capsule\Manager::table('ahg_ai_job')
                ->where('batch_id', $batch->id)
                ->where('status', 'pending')
                ->orderBy('priority')
                ->limit($batch->max_concurrent)
                ->get();

            foreach ($jobs as $job) {
                $result = $service->processJob($job->id);
                $processed++;

                // Apply delay
                if ($batch->delay_between_ms > 0) {
                    usleep($batch->delay_between_ms * 1000);
                }
            }
        }

        return $this->renderText(json_encode([
            'success' => true,
            'processed' => $processed,
        ]));
    }

    /**
     * Get job details
     * GET /ai/job/:id
     */
    public function executeJobView($request)
    {
        $this->getResponse()->setContentType('application/json');

        require_once dirname(__FILE__).'/../../../lib/Services/JobQueueService.php';

        $jobId = (int) $request->getParameter('id');
        $service = new \ahgAIPlugin\Services\JobQueueService();

        $job = $service->getJob($jobId);
        if (!$job) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Job not found']));
        }

        // Get object info
        $culture = $this->getUserCulture();
        $object = Illuminate\Database\Capsule\Manager::table('information_object')
            ->join('slug', 'information_object.id', '=', 'slug.object_id')
            ->leftJoin('information_object_i18n', function($join) use ($culture) {
                $join->on('information_object.id', '=', 'information_object_i18n.id')
                     ->where('information_object_i18n.culture', '=', $culture);
            })
            ->where('information_object.id', $job->object_id)
            ->select('slug.slug', 'information_object_i18n.title')
            ->first();

        return $this->renderText(json_encode([
            'success' => true,
            'job' => $job,
            'object' => $object,
        ]));
    }

    // =========================================================================
    // NER PDF OVERLAY DISPLAY ACTIONS (Issue #20)
    // =========================================================================

    /**
     * Get approved/linked NER entities for an object
     * Used by the PDF overlay viewer to highlight entities on documents
     *
     * GET /ai/ner/approved-entities/:id
     */
    public function executeGetApprovedEntities($request)
    {
        $this->getResponse()->setContentType('application/json');

        $objectId = $request->getParameter('id');
        if (!$objectId) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Object ID required']));
        }

        // Get approved and linked entities only
        $entities = Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
            ->where('object_id', $objectId)
            ->whereIn('status', ['approved', 'linked'])
            ->select(
                'id',
                'entity_type',
                'entity_value',
                'confidence',
                'status',
                'linked_actor_id'
            )
            ->orderBy('entity_type')
            ->orderBy('entity_value')
            ->get()
            ->toArray();

        // Group by entity type for easier frontend processing
        $grouped = [];
        $typeConfig = [
            'PERSON' => ['color' => 'rgba(78, 121, 167, 0.35)', 'border' => '#4e79a7', 'label' => 'Person'],
            'PER' => ['color' => 'rgba(78, 121, 167, 0.35)', 'border' => '#4e79a7', 'label' => 'Person'],
            'ORG' => ['color' => 'rgba(89, 161, 79, 0.35)', 'border' => '#59a14f', 'label' => 'Organization'],
            'GPE' => ['color' => 'rgba(225, 87, 89, 0.35)', 'border' => '#e15759', 'label' => 'Place'],
            'LOC' => ['color' => 'rgba(225, 87, 89, 0.35)', 'border' => '#e15759', 'label' => 'Location'],
            'DATE' => ['color' => 'rgba(176, 122, 161, 0.35)', 'border' => '#b07aa1', 'label' => 'Date'],
            'TIME' => ['color' => 'rgba(176, 122, 161, 0.35)', 'border' => '#b07aa1', 'label' => 'Time'],
            'EVENT' => ['color' => 'rgba(118, 183, 178, 0.35)', 'border' => '#76b7b2', 'label' => 'Event'],
            'WORK_OF_ART' => ['color' => 'rgba(255, 157, 167, 0.35)', 'border' => '#ff9da7', 'label' => 'Work'],
        ];

        foreach ($entities as $entity) {
            $type = $entity->entity_type;
            if (!isset($grouped[$type])) {
                $config = $typeConfig[$type] ?? ['color' => 'rgba(186, 186, 186, 0.35)', 'border' => '#bababa', 'label' => $type];
                $grouped[$type] = [
                    'type' => $type,
                    'label' => $config['label'],
                    'color' => $config['color'],
                    'borderColor' => $config['border'],
                    'entities' => [],
                ];
            }
            $grouped[$type]['entities'][] = [
                'id' => $entity->id,
                'value' => $entity->entity_value,
                'confidence' => (float) $entity->confidence,
                'status' => $entity->status,
                'linkedActorId' => $entity->linked_actor_id,
            ];
        }

        // Get linked actor/term names for entities with linked_actor_id
        foreach ($grouped as $type => &$group) {
            foreach ($group['entities'] as &$entity) {
                if ($entity['linkedActorId']) {
                    $linkedName = $this->getLinkedEntityName($entity['linkedActorId'], $type);
                    if ($linkedName) {
                        $entity['linkedName'] = $linkedName;
                    }
                }
            }
        }

        return $this->renderText(json_encode([
            'success' => true,
            'object_id' => (int) $objectId,
            'entity_count' => count($entities),
            'entity_types' => array_values($grouped),
        ]));
    }

    /**
     * Get linked entity name (actor or term)
     */
    private function getLinkedEntityName($linkedId, $entityType)
    {
        if (!$linkedId) {
            return null;
        }

        $culture = $this->getUserCulture();

        // Try actor first
        if (in_array($entityType, ['PERSON', 'PER', 'ORG'])) {
            $actor = Illuminate\Database\Capsule\Manager::table('actor_i18n')
                ->where('id', $linkedId)
                ->where('culture', $culture)
                ->first();
            if ($actor) {
                return $actor->authorized_form_of_name;
            }
        }

        // Try term (for places, subjects)
        $term = Illuminate\Database\Capsule\Manager::table('term_i18n')
            ->where('id', $linkedId)
            ->where('culture', $culture)
            ->first();
        if ($term) {
            return $term->name;
        }

        return null;
    }

    /**
     * PDF Overlay Viewer - Display PDF with NER entity highlights
     *
     * GET /ai/ner/pdf-overlay/:id
     */
    public function executePdfOverlay($request)
    {
        $objectId = $request->getParameter('id');

        // Get information object
        $object = $this->getInformationObject($objectId);
        if (!$object) {
            $this->forward404('Object not found');
        }

        $this->object = $object;
        $this->objectId = $objectId;

        // Get digital object info
        $digitalObject = DB::table('digital_object')
            ->where('object_id', $objectId)
            ->whereNull('parent_id')
            ->orderBy('id', 'desc')
            ->first();
        $this->docInfo = null;

        if ($digitalObject) {
            $mimeType = $digitalObject->mime_type ?? '';
            $isPdf = strpos($mimeType, 'pdf') !== false;

            // Get file path and name from digital object
            $doPath = $digitalObject->path ?? '';
            $doName = $digitalObject->name ?? '';

            // Build full path - path contains directory, name contains filename
            $webPath = rtrim($doPath, '/') . '/' . $doName;

            $rootDir = defined('SF_ROOT_DIR') ? SF_ROOT_DIR : '/usr/share/nginx/archive';
            // Get absolute path for page count
            $absolutePath = $rootDir . '/' . ltrim($webPath, '/');

            // Get page count for PDFs
            $pageCount = 1;
            if ($isPdf && $absolutePath && file_exists($absolutePath)) {
                // Try to get page count using pdfinfo
                $output = [];
                exec("pdfinfo " . escapeshellarg($absolutePath) . " 2>/dev/null | grep Pages", $output);
                if (!empty($output[0])) {
                    $pageCount = (int) preg_replace('/[^0-9]/', '', $output[0]);
                }
            }

            $this->docInfo = [
                'is_pdf' => $isPdf,
                'mime_type' => $mimeType,
                'url' => $webPath,
                'page_count' => $pageCount,
                'filename' => $doName,
            ];
        }

        // Get entity counts
        $entityCounts = Illuminate\Database\Capsule\Manager::table('ahg_ner_entity')
            ->where('object_id', $objectId)
            ->whereIn('status', ['approved', 'linked'])
            ->select('entity_type', Illuminate\Database\Capsule\Manager::raw('COUNT(*) as count'))
            ->groupBy('entity_type')
            ->get()
            ->pluck('count', 'entity_type')
            ->toArray();

        $this->entityCounts = $entityCounts;
        $this->totalEntities = array_sum($entityCounts);
    }

    /* ====================================================================
     * heratio#137 - AI Inventory & Governance dashboard.
     * Operator visibility into configured LLMs (ahg_llm_config) and recent
     * AI inference activity (ahg_ai_inference). Mirrors the Heratio Laravel
     * GovernanceController in the ahg-provenance-ai package.
     * ==================================================================== */

    /** GET /ai/governance - the dashboard page. */
    /**
     * NER in Afrikaans, isiZulu and Sesotho (catalogue#295): switch each language
     * on or off, and set its gateway route and model. Administrators only (boot).
     * Every language stays off until switched on here; measure its accuracy first
     * (testing/ner-accuracy.php) and record the result in the note.
     */
    public function executeNerLanguages($request)
    {
        require_once dirname(__DIR__, 3).'/lib/Services/NerLanguageRouter.php';
        $this->formError = null;

        if ($request->isMethod('post')) {
            $db = Illuminate\Database\Capsule\Manager::class;
            $values = [];
            foreach (array_keys(\ahgNerLanguageRouter::LANGUAGES) as $c) {
                $route = trim((string) $request->getParameter("route_{$c}"));
                if ('' !== $route && !\ahgNerLanguageRouter::validRoute($route)) {
                    $this->formError = __('A route is a path on the AI gateway, such as /ner/extract - not a web address.');
                    break;
                }
                $values["ner_lang_{$c}_enabled"] = $request->getParameter("enabled_{$c}") ? '1' : '0';
                $values["ner_lang_{$c}_route"] = $route;
                $values["ner_lang_{$c}_model"] = mb_substr(trim((string) $request->getParameter("model_{$c}")), 0, 100);
                $values["ner_lang_{$c}_measured"] = mb_substr(trim((string) $request->getParameter("measured_{$c}")), 0, 500);
            }
            if (null === $this->formError) {
                foreach ($values as $key => $value) {
                    $db::table('ahg_ai_settings')->updateOrInsert(['feature' => 'ner', 'setting_key' => $key], ['setting_value' => $value]);
                }
                $this->getUser()->setFlash('notice', __('NER language settings saved.'));
                $this->redirect(['module' => 'ai', 'action' => 'nerLanguages']);
            }
        }

        $this->languages = \ahgNerLanguageRouter::LANGUAGES;
        $this->settings = \ahgNerLanguageRouter::settings();
    }

    public function executeGovernance($request)
    {
        $this->stats      = $this->governanceStats();
        $this->models     = $this->governanceModelRows();
        $this->inferences = $this->governanceInferenceRows(50);
        $this->energy     = $this->governanceEnergy();
    }

    /** GET /ai/governance/models - LLM configs as JSON. */
    public function executeGovernanceModels($request)
    {
        $this->getResponse()->setContentType('application/json');

        return $this->renderText(json_encode(array('data' => $this->governanceModelRows())));
    }

    /** GET /ai/governance/inferences - recent inferences as JSON. */
    public function executeGovernanceInferences($request)
    {
        $this->getResponse()->setContentType('application/json');

        return $this->renderText(json_encode(array('data' => $this->governanceInferenceRows(50), 'energy' => $this->governanceEnergy())));
    }

    /**
     * Configured LLMs. api_key_encrypted is deliberately never selected -
     * the dashboard must not surface secrets. last_used is best-effort:
     * ahg_ai_inference has no FK to ahg_llm_config, so it is matched on
     * model name.
     */
    private function governanceModelRows()
    {
        // model_manifest is added by the provenance work (heratio#135) and no
        // install script here creates it: selecting it unconditionally made the
        // whole dashboard fail with "unknown column" on every existing site.
        $columns = array(
            'id', 'provider', 'name', 'model', 'is_active', 'is_default',
            'endpoint_url', 'max_tokens', 'temperature', 'timeout_seconds',
            'created_at', 'updated_at',
        );
        $schema = Illuminate\Database\Capsule\Manager::schema();
        if ($schema->hasColumn('ahg_llm_config', 'model_manifest')) {
            $columns[] = 'model_manifest';
        }

        $rows = Illuminate\Database\Capsule\Manager::table('ahg_llm_config')
            ->orderBy('is_default', 'desc')
            ->orderBy('provider')
            ->orderBy('name')
            ->get($columns);

        $out = array();
        foreach ($rows as $row) {
            $row->last_used = Illuminate\Database\Capsule\Manager::table('ahg_ai_inference')
                ->where('model_name', $row->model)
                ->max('occurred_at');
            $row->inference_count = Illuminate\Database\Capsule\Manager::table('ahg_ai_inference')
                ->where('model_name', $row->model)
                ->count();
            $row->model_manifest = is_string($row->model_manifest ?? null) // heratio#135
                ? json_decode($row->model_manifest, true) : null;
            $out[] = $row;
        }

        return $out;
    }

    /** Most-recent inference records. */
    private function governanceInferenceRows($limit)
    {
        $rows = Illuminate\Database\Capsule\Manager::table('ahg_ai_inference')
            ->orderBy('occurred_at', 'desc')
            ->orderBy('id', 'desc')
            ->limit($limit)
            ->get(array(
                'id', 'uuid', 'service_name', 'model_name', 'model_version',
                'confidence', 'standard', 'target_entity_type', 'target_entity_id',
                'target_field', 'elapsed_ms', 'occurred_at', 'signer_key_id',
            ));

        $watts = $this->energyWatts();
        $out = array();
        foreach ($rows as $row) {
            $row->signed = !empty($row->signer_key_id); // heratio#136
            $row->energy_wh = null === $row->elapsed_ms ? null : self::energyWh((int) $row->elapsed_ms, $watts); // #335
            $out[] = $row;
        }

        return $out;
    }

    /** Headline counts for the dashboard stat cards. */
    private function governanceStats()
    {
        $cutoff = date('Y-m-d H:i:s', strtotime('-7 days'));

        return array(
            'models_total'     => (int) Illuminate\Database\Capsule\Manager::table('ahg_llm_config')->count(),
            'models_active'    => (int) Illuminate\Database\Capsule\Manager::table('ahg_llm_config')->where('is_active', 1)->count(),
            'inferences_total' => (int) Illuminate\Database\Capsule\Manager::table('ahg_ai_inference')->count(),
            'inferences_7d'    => (int) Illuminate\Database\Capsule\Manager::table('ahg_ai_inference')->where('occurred_at', '>=', $cutoff)->count(),
            'avg_confidence'   => Illuminate\Database\Capsule\Manager::table('ahg_ai_inference')->whereNotNull('confidence')->avg('confidence'),
        );
    }

    /**
     * Estimated energy per AI service (#335, AI4LAM principle 9).
     *
     * An ESTIMATE in watt-hours: each call's recorded time x one site-wide
     * watts figure (AI settings, energy_watts; default 350 W, the board power
     * of an RTX 3090, the strongest GPU node). Never a measurement: the time
     * is the wall-clock call (network and queue included), the watts figure a
     * ceiling for the GPU alone, and calls without a recorded time count as
     * zero, which is why the timed count is shown beside the total.
     * ponytail: one figure for every call; per-node figures need the AI
     * gateway to report which node served each call, which it does not today.
     */
    private function governanceEnergy()
    {
        $watts = $this->energyWatts();
        $rows = Illuminate\Database\Capsule\Manager::table('ahg_ai_inference')
            ->selectRaw('service_name, COUNT(*) AS calls, COUNT(elapsed_ms) AS timed_calls, COALESCE(SUM(elapsed_ms), 0) AS elapsed_ms')
            ->groupBy('service_name')
            ->orderByRaw('SUM(elapsed_ms) DESC')
            ->get();

        $services = array();
        $total = array('calls' => 0, 'timed_calls' => 0, 'elapsed_ms' => 0, 'energy_wh' => 0.0);
        foreach ($rows as $r) {
            $row = array(
                'service'     => (string) $r->service_name,
                'calls'       => (int) $r->calls,
                'timed_calls' => (int) $r->timed_calls,
                'elapsed_ms'  => (int) $r->elapsed_ms,
                'energy_wh'   => self::energyWh((int) $r->elapsed_ms, $watts),
            );
            $services[] = $row;
            foreach (array('calls', 'timed_calls', 'elapsed_ms') as $k) {
                $total[$k] += $row[$k];
            }
        }
        $total['energy_wh'] = self::energyWh($total['elapsed_ms'], $watts);

        return array('watts' => $watts, 'estimate' => true, 'services' => $services, 'total' => $total);
    }

    /** The watts figure from AI settings, or 350 when unset or out of range. */
    private function energyWatts()
    {
        try {
            $v = Illuminate\Database\Capsule\Manager::table('ahg_ner_settings')->where('setting_key', 'energy_watts')->value('setting_value');
            if (is_numeric($v) && (float) $v > 0 && (float) $v <= 5000) {
                return (float) $v;
            }
        } catch (\Throwable $e) {
            // fall through to the default
        }

        return 350.0;
    }

    /** Watt-hours for a duration at a power draw: ms / 3,600,000 x W. */
    public static function energyWh($elapsedMs, $watts)
    {
        return round(max(0, (int) $elapsedMs) / 3600000 * max(0.0, (float) $watts), 4);
    }

    // ─── Collection chatbot (RAG over the catalogue, #121) ──────────────────

    public function executeAssistant($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('/user/login');
        }
        require_once dirname(__FILE__) . '/../../../lib/Services/CollectionChatbotService.php';
        $this->aiAvailable = \CollectionChatbotService::isAvailable();
    }

    /**
     * POST /ai/assistant/cite - cite one of your own assistant answers
     * (catalogue#321). The chat session id proves the answer is yours.
     */
    public function executeAssistantCite($request)
    {
        $this->setLayout(false);
        $this->getResponse()->setHttpHeader('Content-Type', 'application/json; charset=utf-8');
        $payload = json_decode((string) $request->getContent(), true) ?: [];
        $token = (string) ($payload['_ahg_csrf_token'] ?? $request->getParameter('_ahg_csrf_token', ''));
        if (!$request->isMethod('post') || !$this->getUser()->isAuthenticated()
            || !class_exists('\\AtomFramework\\Services\\ResultCitationService') || !\AtomFramework\Services\ResultCitationService::tableReady()
            || (class_exists('\\AtomFramework\\Services\\CsrfService') && !\AtomFramework\Services\CsrfService::validateToken($token))) {
            $this->getResponse()->setStatusCode(403);

            return $this->renderText(json_encode(['error' => 'refused']));
        }
        $userId = (int) $this->getUser()->getAttribute('user_id');
        $cite = \AtomFramework\Services\ResultCitationService::citeAnswer((int) ($payload['message_id'] ?? 0), (string) ($payload['session_id'] ?? ''), $userId ?: null);
        if (null === $cite) {
            $this->getResponse()->setStatusCode(404);

            return $this->renderText(json_encode(['error' => 'not_found']));
        }

        return $this->renderText(json_encode(['code' => $cite->code, 'url' => $this->getController()->genUrl('@glam_cite_show?code='.$cite->code)], JSON_UNESCAPED_SLASHES));
    }

    public function executeAssistantAsk($request)
    {
        $this->setLayout(false);
        $this->getResponse()->setHttpHeader('Content-Type', 'application/json; charset=utf-8');

        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'not_authenticated']));
        }
        require_once dirname(__FILE__) . '/../../../lib/Services/CollectionChatbotService.php';

        $payload = json_decode((string) $request->getContent(), true) ?: [];
        $message = (string) ($payload['message'] ?? $request->getParameter('message', ''));
        $history = (isset($payload['history']) && is_array($payload['history'])) ? $payload['history'] : [];

        // Thread a session id across turns so the conversation is persisted.
        $sessionId = trim((string) ($payload['session_id'] ?? $request->getParameter('session_id', '')));
        if ('' === $sessionId) {
            $sessionId = \CollectionChatbotService::newSessionId();
        }

        // Refused before anything is stored or any model is called.
        $refusal = \CollectionChatbotService::throttle((string) $request->getRemoteAddress(), $message);
        if (null !== $refusal) {
            $this->getResponse()->setStatusCode(429);

            return $this->renderText(json_encode(
                ['answer' => $refusal, 'sources' => [], 'mode' => 'limited', 'session_id' => $sessionId],
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            ));
        }

        \CollectionChatbotService::persistTurn($sessionId, 'user', $message);

        // The user id drives the visibility filter: what this person may see.
        $userId = $this->getUser()->getAttribute('user_id');
        $started = microtime(true);
        $result = \CollectionChatbotService::chat($message, $history, $this->getUserCulture(), $userId ? (int) $userId : null);
        $elapsedMs = (int) round((microtime(true) - $started) * 1000);

        $messageId = \CollectionChatbotService::persistTurn($sessionId, 'assistant', (string) ($result['answer'] ?? ''), [
            'sources' => $result['sources'] ?? [],
            'model' => $result['model'] ?? null,
            'tokens_out' => $result['tokens_used'] ?? null,
        ]);
        // #321 / #335: a generated answer is recorded as an inference, which gives
        // its citation a receipt and the governance page its time.
        if ($messageId && 'ai' === ($result['mode'] ?? '')) {
            [$inHash, $inExcerpt] = $this->aiHashExcerpt($message);
            [$outHash, $outExcerpt] = $this->aiHashExcerpt((string) $result['answer']);
            $this->recordAiInference([
                'serviceName' => 'LLM',
                'modelName' => $result['model'] ?? 'unknown',
                'inputHash' => $inHash,
                'inputExcerpt' => $inExcerpt,
                'outputHash' => $outHash,
                'outputExcerpt' => $outExcerpt,
                'targetEntityType' => 'ai_chatbot_message',
                'targetEntityId' => $messageId,
                'targetField' => 'answer',
                'elapsedMs' => $elapsedMs,
                'userId' => $userId ?: null,
            ]);
        }
        $result['session_id'] = $sessionId;
        $result['message_id'] = $messageId;

        return $this->renderText(json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
