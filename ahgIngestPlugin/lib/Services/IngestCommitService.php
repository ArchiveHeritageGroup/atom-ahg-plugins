<?php

namespace AhgIngestPlugin\Services;

use Illuminate\Database\Capsule\Manager as DB;

require_once __DIR__.'/HierarchyPlanner.php';

class IngestCommitService
{
    protected IngestService $ingestService;

    /** Row fields copied straight onto the description, on create and on update. */
    public const DIRECT_FIELDS = [
        'identifier', 'title', 'alternateTitle', 'extentAndMedium',
        'archivalHistory', 'acquisition', 'scopeAndContent', 'appraisal',
        'accruals', 'arrangement', 'accessConditions', 'reproductionConditions',
        'physicalCharacteristics', 'findingAids', 'relatedUnitsOfDescription',
        'locationOfOriginals', 'locationOfCopies', 'rules',
        'descriptionIdentifier', 'revisionHistory', 'sources',
    ];

    public function __construct()
    {
        $this->ingestService = new IngestService();
    }

    // ─── Job Management ─────────────────────────────────────────────────

    /** True when the last startJob() returned a job that already existed. */
    public bool $jobWasExisting = false;

    public function startJob(int $sessionId): int
    {
        $rowCount = DB::table('ingest_row')
            ->where('session_id', $sessionId)
            ->where('is_excluded', 0)
            ->where('is_valid', 1)
            ->count();

        // One job per session. The session row is locked while checking, so a
        // double click or a second tab cannot start a second job and create every
        // record twice (audit, Dec 2026).
        $this->jobWasExisting = false;
        $jobId = DB::transaction(function () use ($sessionId, $rowCount) {
            DB::table('ingest_session')->where('id', $sessionId)->lockForUpdate()->first();
            $existing = DB::table('ingest_job')->where('session_id', $sessionId)
                ->whereIn('status', ['queued', 'running', 'completed', 'completed_with_errors'])
                ->orderByDesc('id')->value('id');
            if ($existing) {
                $this->jobWasExisting = true;

                return (int) $existing;
            }

            return (int) DB::table('ingest_job')->insertGetId([
                'session_id' => $sessionId,
                'status' => 'queued',
                'total_rows' => $rowCount,
                'processed_rows' => 0,
                'created_records' => 0,
                'created_dos' => 0,
                'error_count' => 0,
                'error_log' => json_encode([]),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        });

        if (!$this->jobWasExisting) {
            $this->ingestService->updateSessionStatus($sessionId, 'commit');
        }

        return $jobId;
    }

    /** Touch the job log: the status poll treats a log untouched for 10 minutes as a dead job. */
    protected function heartbeat(int $jobId): void
    {
        @touch(IngestService::workDir().'/job_'.$jobId.'.log');
    }

    public function getJobStatus(int $jobId): ?object
    {
        return DB::table('ingest_job')->where('id', $jobId)->first();
    }

    public function getJobBySession(int $sessionId): ?object
    {
        return DB::table('ingest_job')
            ->where('session_id', $sessionId)
            ->orderByDesc('id')
            ->first();
    }

    // ─── Record Creation ────────────────────────────────────────────────

    public function executeJob(int $jobId): void
    {
        $job = DB::table('ingest_job')->where('id', $jobId)->first();
        if (!$job) {
            return;
        }

        $session = $this->ingestService->getSession($job->session_id);
        if (!$session) {
            return;
        }

        // Mark running
        DB::table('ingest_job')->where('id', $jobId)->update([
            'status' => 'running',
            'started_at' => date('Y-m-d H:i:s'),
        ]);

        $rows = DB::table('ingest_row')
            ->where('session_id', $session->id)
            ->where('is_excluded', 0)
            ->where('is_valid', 1)
            ->orderBy('row_number')
            ->get();

        // A child can only be placed under a parent that already exists, so a
        // hierarchical CSV is committed parents-first whatever its row order.
        if ('csv_hierarchy' === $session->parent_placement) {
            $rows = HierarchyPlanner::order($rows->all());
        }

        // Build legacyId → created AtoM ID map for hierarchy
        $legacyToAtomId = [];
        $errors = [];
        $createdRecords = 0;
        $createdDOs = 0;

        foreach ($rows as $row) {
            $this->heartbeat($jobId);
            // A re-run (after a failed job) skips rows already committed, so they
            // are not created a second time; they still count as parents.
            if (!empty($row->created_atom_id)) {
                if (!empty($row->legacy_id)) {
                    $legacyToAtomId[$row->legacy_id] = (int) $row->created_atom_id;
                }
                DB::table('ingest_job')->where('id', $jobId)->update(['processed_rows' => DB::raw('processed_rows + 1')]);
                continue;
            }
            try {
                $result = $this->processRow($jobId, $row, $session, $legacyToAtomId);

                if ($result) {
                    if (!empty($result['atom_id'])) {
                        $createdRecords++;
                        if (!empty($row->legacy_id)) {
                            $legacyToAtomId[$row->legacy_id] = $result['atom_id'];
                        }
                    }
                    if (!empty($result['do_id'])) {
                        $createdDOs++;
                    }
                }

                DB::table('ingest_job')->where('id', $jobId)->update([
                    'processed_rows' => DB::raw('processed_rows + 1'),
                    'created_records' => $createdRecords,
                    'created_dos' => $createdDOs,
                ]);
            } catch (\Throwable $e) {
                $errors[] = [
                    'row' => $row->row_number,
                    'error' => $e->getMessage(),
                ];

                DB::table('ingest_job')->where('id', $jobId)->update([
                    'processed_rows' => DB::raw('processed_rows + 1'),
                    'error_count' => DB::raw('error_count + 1'),
                    'error_log' => json_encode($errors),
                ]);
            }
        }

        // Post-commit: processing, derivatives, packaging, indexing

        // Digital preservation baseline (Archivematica-style). Runs for EVERY
        // ingested digital object regardless of the optional processing
        // toggles: fixity checksum baseline, format identification, virus scan
        // (when ClamAV is present) and a PREMIS "ingestion" event. This is what
        // makes ingested objects appear in the Digital Preservation dashboard
        // with full provenance.
        $this->heartbeat($jobId);
        try {
            $this->runPreservationBaseline($jobId, $session);
        } catch (\Throwable $e) {
            $errors[] = ['stage' => 'preservation_baseline', 'error' => $e->getMessage()];
        }

        // Virus scan (before anything else)
        if ($session->process_virus_scan) {
            try {
                $this->runVirusScan($jobId, $session);
            } catch (\Throwable $e) {
                $errors[] = ['stage' => 'virus_scan', 'error' => $e->getMessage()];
            }
        }

        $this->heartbeat($jobId);
        try {
            $this->generateDerivatives($jobId);
        } catch (\Throwable $e) {
            $errors[] = ['stage' => 'derivatives', 'error' => $e->getMessage()];
        }

        // Per-page document type and privacy screening (catalogue#320), when the
        // AI settings ask for it on ingest; PDFs only, run in the background.
        $this->heartbeat($jobId);
        try {
            $this->classifyPages($jobId);
        } catch (\Throwable $e) {
            $errors[] = ['stage' => 'classify_pages', 'error' => $e->getMessage()];
        }

        // OCR
        if ($session->process_ocr) {
            try {
                $this->runOcr($jobId, $session);
            } catch (\Throwable $e) {
                $errors[] = ['stage' => 'ocr', 'error' => $e->getMessage()];
            }
        }

        // NER
        if ($session->process_ner) {
            try {
                $this->runNer($jobId, $session);
            } catch (\Throwable $e) {
                $errors[] = ['stage' => 'ner', 'error' => $e->getMessage()];
            }
        }

        // Summarize
        if ($session->process_summarize) {
            try {
                $this->runSummarize($jobId, $session);
            } catch (\Throwable $e) {
                $errors[] = ['stage' => 'summarize', 'error' => $e->getMessage()];
            }
        }

        // Spell check
        if ($session->process_spellcheck) {
            try {
                $this->runSpellcheck($jobId, $session);
            } catch (\Throwable $e) {
                $errors[] = ['stage' => 'spellcheck', 'error' => $e->getMessage()];
            }
        }

        // Format identification
        if ($session->process_format_id) {
            try {
                $this->runFormatIdentification($jobId, $session);
            } catch (\Throwable $e) {
                $errors[] = ['stage' => 'format_id', 'error' => $e->getMessage()];
            }
        }

        // Face detection
        if ($session->process_face_detect) {
            try {
                $this->runFaceDetection($jobId, $session);
            } catch (\Throwable $e) {
                $errors[] = ['stage' => 'face_detect', 'error' => $e->getMessage()];
            }
        }

        // Translation
        if ($session->process_translate) {
            try {
                $this->runTranslation($jobId, $session);
            } catch (\Throwable $e) {
                $errors[] = ['stage' => 'translate', 'error' => $e->getMessage()];
            }
        }

        if ($session->output_generate_sip) {
            try {
                $this->buildSipPackage($jobId);
            } catch (\Throwable $e) {
                $errors[] = ['stage' => 'sip', 'error' => $e->getMessage()];
            }
        }

        if ($session->output_generate_aip) {
            try {
                $this->buildAipPackage($jobId);
            } catch (\Throwable $e) {
                $errors[] = ['stage' => 'aip', 'error' => $e->getMessage()];
            }
        }

        if ($session->output_generate_dip) {
            try {
                $this->buildDipPackage($jobId);
            } catch (\Throwable $e) {
                $errors[] = ['stage' => 'dip', 'error' => $e->getMessage()];
            }
        }

        $this->heartbeat($jobId);
        try {
            $this->updateSearchIndex($jobId);
        } catch (\Throwable $e) {
            $errors[] = ['stage' => 'indexing', 'error' => $e->getMessage()];
        }

        // Generate manifest
        $manifestPath = null;
        $this->heartbeat($jobId);
        try {
            $manifestPath = $this->generateManifest($jobId);
        } catch (\Throwable $e) {
            $errors[] = ['stage' => 'manifest', 'error' => $e->getMessage()];
        }

        // Apply security classification if configured
        if (!empty($session->security_classification_id)) {
            $this->applySecurityClassification($jobId, $session->security_classification_id);
        }

        // Mark complete
        // Any row error is reported: 400 failures out of 1,000 used to read "completed".
        $finalStatus = empty($errors) ? 'completed' : ($createdRecords > 0 ? 'completed_with_errors' : 'failed');

        DB::table('ingest_job')->where('id', $jobId)->update([
            'status' => $finalStatus,
            'error_log' => json_encode($errors),
            'manifest_path' => $manifestPath,
            'completed_at' => date('Y-m-d H:i:s'),
        ]);

        $this->ingestService->updateSessionStatus($session->id, in_array($finalStatus, ['completed', 'completed_with_errors'], true) ? 'completed' : 'failed');

        // Audit trail
        $this->logAudit('ingest_commit', [
            'session_id' => $session->id,
            'job_id' => $jobId,
            'records_created' => $createdRecords,
            'dos_created' => $createdDOs,
            'errors' => count($errors),
        ]);
    }

    /**
     * Archivematica-style preservation baseline applied to every ingested
     * digital object: fixity checksum baseline + format identification +
     * virus scan (when available) + a PREMIS "ingestion" event. Idempotent and
     * non-fatal per object. Format-id / virus-scan are skipped here when the
     * session already requested them as explicit processing steps (to avoid
     * double work) - the checksum baseline and the PREMIS event always run.
     *
     * No-op when the Digital Preservation plugin is not installed.
     */
    protected function runPreservationBaseline(int $jobId, object $session): void
    {
        $serviceFile = \sfConfig::get('sf_plugins_dir') . '/ahgPreservationPlugin/lib/PreservationService.php';
        if (!file_exists($serviceFile)) {
            return; // preservation plugin not installed - nothing to wire into
        }
        require_once $serviceFile;
        if (!class_exists('\PreservationService')) {
            return;
        }

        $svc = new \PreservationService();

        $clamAvailable = false;
        try {
            $clamAvailable = $svc->isClamAvAvailable();
        } catch (\Throwable $e) {
            $clamAvailable = false;
        }

        $rows = DB::table('ingest_row')
            ->where('session_id', $session->id)
            ->whereNotNull('created_do_id')
            ->get();

        foreach ($rows as $row) {

            $this->heartbeat($jobId);
            $doId = (int) $row->created_do_id;
            if ($doId <= 0) {
                continue;
            }
            $ioId = !empty($row->created_atom_id) ? (int) $row->created_atom_id : null;

            // 1. Fixity baseline (always)
            try {
                $svc->generateChecksums($doId, ['sha256']);
            } catch (\Throwable $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                // non-fatal per object
            }

            // 2. Format identification (skip if requested as an explicit step)
            if (empty($session->process_format_id)) {
                try {
                    $svc->identifyFormat($doId, true);
                } catch (\Throwable $e) {
                    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                    // non-fatal
                }
            }

            // 3. Virus scan (skip if requested as an explicit step; needs ClamAV)
            if ($clamAvailable && empty($session->process_virus_scan)) {
                try {
                    $svc->scanForVirus($doId, true, 'ingest');
                } catch (\Throwable $e) {
                    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                    // non-fatal
                }
            }

            // 4. PREMIS ingestion event (always)
            try {
                $svc->logEvent(
                    $doId,
                    $ioId,
                    'ingestion',
                    'Digital object ingested via Data Ingest session #' . $session->id . ' (job #' . $jobId . ')',
                    'success',
                    null,
                    'software',
                    'ahgIngestPlugin'
                );
            } catch (\Throwable $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                // non-fatal
            }
        }
    }

    public function processRow(int $jobId, object $row, object $session, array $legacyToAtomId): ?array
    {
        $enriched = json_decode($row->enriched_data, true) ?: [];
        if (empty($enriched)) {
            return null;
        }

        // Dispatch by entity type
        $entityType = $session->entity_type ?? 'description';

        if ($entityType === 'accession') {
            return $this->processAccessionRow($row, $enriched, $session);
        }

        // Resolve parent ID
        $parentId = $this->resolveParentId($row, $session, $legacyToAtomId);

        // Re-import: a legacyId already imported from this source is the same
        // record, so it is updated rather than created a second time.
        $existingId = (self::option($session, 'update_existing') && !empty($row->legacy_id))
            ? self::keymapTarget((string) $row->legacy_id, self::keymapSource($session))
            : null;

        if ($existingId) {
            // An update moves the record only when the row names a parent; a blank
            // parentId used to move it to the top level (audit, Dec 2026).
            $moveTo = (empty($row->parent_id_ref) && in_array($session->parent_placement, ['csv_hierarchy', 'top_level', '', null], true)) ? null : $parentId;
            $atomId = $this->updateInformationObject($existingId, $enriched, $moveTo);
        } else {
            // Create information_object via AtoM's object model
            $atomId = $this->createInformationObject($enriched, $parentId, $session);
            if ($atomId && !empty($row->legacy_id)) {
                self::recordKeymap((string) $row->legacy_id, $atomId, self::keymapSource($session));
            }
        }

        if (!$atomId) {
            throw new \RuntimeException("Failed to create record for row {$row->row_number}");
        }

        if ('gallery' === ($session->sector ?? null)) {
            $this->applyGalleryRecord((int) $atomId, $enriched);
        }

        $doId = null;

        // Import digital object if present
        $doPath = $row->digital_object_matched ? IngestService::resolveDigitalObjectPath((int) $session->id, (string) $row->digital_object_path) : null;
        if (null !== $doPath && is_file($doPath)) {
            $doId = $this->importDigitalObject($atomId, $doPath, $session);
        }

        // Update row with created IDs
        DB::table('ingest_row')->where('id', $row->id)->update([
            'created_atom_id' => $atomId,
            'created_do_id' => $doId,
        ]);

        return ['atom_id' => $atomId, 'do_id' => $doId, 'updated' => (bool) $existingId];
    }

    /**
     * What a commit of this session would do, row by row, in commit order,
     * without writing anything: create or update (and which record), where
     * each record goes and why. Rows that will not be committed (invalid or
     * excluded) are listed last as skipped.
     *
     * @return array<int, array<string, string>>
     */
    public static function dryRun(object $session): array
    {
        $all = DB::table('ingest_row')->where('session_id', $session->id)->orderBy('row_number')->get();
        $commit = $all->filter(fn ($r) => !$r->is_excluded && $r->is_valid)->values()->all();
        if ('csv_hierarchy' === $session->parent_placement) {
            $commit = HierarchyPlanner::order($commit);
        }
        $update = (bool) self::option($session, 'update_existing');
        $source = self::keymapSource($session);
        $describe = function ($id) {
            $r = DB::table('information_object_i18n as i')->join('slug as s', 's.object_id', '=', 'i.id')
                ->where('i.id', $id)->first(['i.title', 's.slug']);

            return $r ? ($r->title ?: $r->slug).' ('.$r->slug.')' : '#'.$id;
        };
        $sessionParent = $session->parent_id ? $describe($session->parent_id) : null;

        $out = [];
        $inBatch = [];
        foreach ($commit as $i => $row) {
            $data = json_decode((string) $row->enriched_data, true) ?: [];
            $existing = ($update && $row->legacy_id) ? self::keymapTarget((string) $row->legacy_id, $source) : null;

            switch ($session->parent_placement) {
                case 'existing':
                    $parent = $sessionParent ?: 'top level';
                    break;
                case 'new':
                    $parent = 'new '.($session->new_parent_level ?: 'Fonds').': '.($session->new_parent_title ?: $session->title);
                    break;
                case 'csv_hierarchy':
                    $ref = (string) $row->parent_id_ref;
                    if ('' === $ref) {
                        $parent = $sessionParent ?: 'top level';
                    } elseif (isset($inBatch[$ref])) {
                        $parent = 'this file, row '.$inBatch[$ref]." (legacyId {$ref})";
                    } elseif ($slugId = DB::table('slug')->where('slug', $ref)->value('object_id')) {
                        $parent = 'existing: '.$describe($slugId);
                    } else {
                        $parent = 'top level (parent not found)';
                    }
                    break;
                default:
                    $parent = 'top level';
            }
            if (!empty($row->legacy_id)) {
                $inBatch[(string) $row->legacy_id] = $row->row_number;
            }

            $out[] = [
                'order' => (string) ($i + 1),
                'row' => (string) $row->row_number,
                'legacyId' => (string) $row->legacy_id,
                'parentId' => (string) $row->parent_id_ref,
                'title' => (string) ($data['title'] ?? $row->title),
                'level' => (string) ($data['levelOfDescription'] ?? $row->level_of_description),
                'action' => $existing ? 'update' : 'create',
                'record' => $existing ? $describe($existing) : '',
                'placed under' => $parent,
            ];
        }
        foreach ($all as $row) {
            if ($row->is_excluded || !$row->is_valid) {
                $out[] = ['order' => '', 'row' => (string) $row->row_number, 'legacyId' => (string) $row->legacy_id,
                    'parentId' => (string) $row->parent_id_ref, 'title' => (string) $row->title, 'level' => (string) $row->level_of_description,
                    'action' => $row->is_excluded ? 'skip (excluded)' : 'skip (invalid)', 'record' => '', 'placed under' => ''];
            }
        }

        return $out;
    }

    /** An option stored in the session's config JSON (no column of its own). */
    public static function option(object $session, string $key, $default = null)
    {
        $config = json_decode((string) ($session->config ?? ''), true) ?: [];

        return $config[$key] ?? $default;
    }

    /**
     * The keymap source name for this session: the name given on the configure
     * step, else the uploaded file's name (what base AtoM's CSV import uses),
     * else one per session.
     */
    public static function keymapSource(object $session): string
    {
        $name = trim((string) self::option($session, 'keymap_source', ''));
        if ('' === $name) {
            $name = (string) DB::table('ingest_file')->where('session_id', $session->id)->orderBy('id')->value('original_name');
        }

        return '' !== $name ? mb_substr($name, 0, 255) : 'ahg-ingest-'.$session->id;
    }

    /** The existing description a legacyId was imported as from this source, if it still exists. */
    public static function keymapTarget(string $legacyId, string $source): ?int
    {
        $id = DB::table('keymap as k')
            ->join('information_object as io', 'io.id', '=', 'k.target_id')
            ->where('k.source_id', $legacyId)
            ->where('k.source_name', $source)
            ->where('k.target_name', 'information_object')
            ->orderByDesc('k.id')
            ->value('io.id');

        return $id ? (int) $id : null;
    }

    /** Remember what a legacyId became, as base AtoM's CSV import does. */
    public static function recordKeymap(string $legacyId, int $atomId, string $source): void
    {
        DB::table('keymap')->insert([
            'source_id' => $legacyId,
            'target_id' => $atomId,
            'source_name' => $source,
            'target_name' => 'information_object',
        ]);
    }

    /**
     * Update an existing description from a re-imported row. Non-empty fields
     * overwrite; empty ones leave the record alone. Dates and creators, when
     * the row has any, replace the record's creation events. Access points are
     * added if missing. A changed parent moves the record (AtoM's nested set
     * moves its descendants with it). Publication status changes only when the
     * row gives one.
     */
    protected function updateInformationObject(int $id, array $data, ?int $parentId): ?int
    {
        $io = \QubitInformationObject::getById($id);
        if (null === $io) {
            return null;
        }

        foreach (self::DIRECT_FIELDS as $field) {
            if (!empty($data[$field])) {
                $io->{$field} = $data[$field];
            }
        }
        if (!empty($data['levelOfDescription'])) {
            $levelId = $this->termIdByName(\QubitTaxonomy::LEVEL_OF_DESCRIPTION_ID ?? 34, $data['levelOfDescription']);
            if ($levelId) {
                $io->levelOfDescriptionId = $levelId;
            }
        }
        if ($parentId && (int) $io->parentId !== $parentId && $parentId !== $id) {
            $io->parentId = $parentId;
        }

        try {
            $io->save();
        } catch (\Throwable $e) {
            // As on create: a failing post-save hook (search indexing) leaves the
            // record saved; the index is refreshed after the commit.
            error_log('ingest.update_save_hook: '.$e->getMessage());
        }

        if (!empty($data['publicationStatus'])) {
            DB::table('status')->where('object_id', $id)->where('type_id', \QubitTerm::STATUS_TYPE_PUBLICATION_ID ?? 158)
                ->update(['status_id' => 'Published' === $data['publicationStatus']
                    ? (\QubitTerm::PUBLICATION_STATUS_PUBLISHED_ID ?? 160)
                    : (\QubitTerm::PUBLICATION_STATUS_DRAFT_ID ?? 159)]);
        }

        if (!empty($data['creators']) || !empty($data['creationDates']) || !empty($data['creationDatesStart']) || array_filter(array_intersect_key($data, array_flip(self::ATOM_EVENT_COLUMNS)))) {
            $eventIds = DB::table('event')->where('object_id', $id)->where('type_id', \QubitTerm::CREATION_ID ?? 111)->pluck('id');
            foreach ($eventIds as $eventId) {
                if (null !== $event = \QubitEvent::getById((int) $eventId)) {
                    $event->delete();
                }
            }
            $this->createEvents($id, $data);
        }
        $this->createAccessPoints($id, $data);

        return $id;
    }

    private function termIdByName(int $taxonomyId, string $name): ?int
    {
        $id = DB::table('term_i18n')->join('term', 'term.id', '=', 'term_i18n.id')
            ->where('term.taxonomy_id', $taxonomyId)->where('term_i18n.name', $name)->value('term.id');

        return $id ? (int) $id : null;
    }

    /**
     * Process an accession row using AccessionCommitHandler.
     */
    protected function processAccessionRow(object $row, array $enriched, object $session): array
    {
        $ahgDir = dirname(__FILE__, 3);
        require_once $ahgDir . '/lib/Services/AccessionCommitHandler.php';

        $handler = new AccessionCommitHandler();
        $result = $handler->createAccession($enriched, $session);

        $accessionId = $result['accession_id'] ?? null;
        $doId = $result['do_id'] ?? null;

        if (!$accessionId) {
            throw new \RuntimeException("Failed to create accession for row {$row->row_number}");
        }

        // Import digital object if present
        $doPath = $row->digital_object_matched ? IngestService::resolveDigitalObjectPath((int) $session->id, (string) $row->digital_object_path) : null;
        if (null !== $doPath && is_file($doPath)) {
            $doId = $this->importDigitalObject($accessionId, $doPath, $session);
        }

        // Update row with created IDs
        DB::table('ingest_row')->where('id', $row->id)->update([
            'created_atom_id' => $accessionId,
            'created_accession_id' => $accessionId,
            'created_do_id' => $doId,
        ]);

        return ['atom_id' => $accessionId, 'do_id' => $doId];
    }

    protected function resolveParentId(object $row, object $session, array $legacyToAtomId): int
    {
        // Default: root object (1) for top-level placement
        $rootId = \QubitInformationObject::ROOT_ID ?? 1;

        switch ($session->parent_placement) {
            case 'existing':
                return $session->parent_id ?: $rootId;

            case 'csv_hierarchy':
                if (!empty($row->parent_id_ref)) {
                    // Check if parent was already created in this batch
                    if (isset($legacyToAtomId[$row->parent_id_ref])) {
                        return $legacyToAtomId[$row->parent_id_ref];
                    }
                    // A parent that is a row of this file but was not imported (invalid,
                    // excluded or failed): the child is an error, not a top-level record
                    // or a match on some unrelated slug (audit, Dec 2026).
                    if (DB::table('ingest_row')->where('session_id', $session->id)->where('legacy_id', $row->parent_id_ref)->exists()) {
                        throw new \RuntimeException("Row {$row->row_number}: parent {$row->parent_id_ref} was not imported, so this row was skipped");
                    }
                    // Check if it's a slug in AtoM
                    $slugRow = DB::table('slug')
                        ->where('slug', $row->parent_id_ref)
                        ->first();
                    if ($slugRow) {
                        return $slugRow->object_id;
                    }
                }
                return $session->parent_id ?: $rootId;

            case 'new':
                // Create a new parent if not yet created
                if ($session->parent_id) {
                    return $session->parent_id;
                }
                // First row triggers creation of the new parent
                $newParentId = $this->createInformationObject([
                    'title' => $session->new_parent_title ?: $session->title,
                    'levelOfDescription' => $session->new_parent_level ?: 'Fonds',
                    'publicationStatus' => 'Draft',
                    'culture' => \AtomExtensions\Helpers\CultureHelper::getCulture(),
                ], $rootId, $session);

                // Cache so subsequent rows use the same parent
                DB::table('ingest_session')->where('id', $session->id)->update([
                    'parent_id' => $newParentId,
                ]);
                // Also update in-memory object
                $session->parent_id = $newParentId;

                return $newParentId;

            default: // top_level
                return $session->parent_id ?: $rootId;
        }
    }

    protected function createInformationObject(array $data, int $parentId, object $session): ?int
    {
        // Use AtoM's Propel model for proper nested-set handling
        $io = new \QubitInformationObject();
        $io->parentId = $parentId;

        if (!empty($session->repository_id)) {
            $io->repositoryId = $session->repository_id;
        }

        // A gallery record keeps its dimensions in extent and medium, as the
        // gallery edit form saves it, and uses the gallery display standard.
        if ('gallery' === ($session->sector ?? null)) {
            if (empty($data['extentAndMedium']) && !empty($data['measurements'])) {
                $data['extentAndMedium'] = $data['measurements'];
            }
            if (null !== $galleryStandard = self::galleryStandardId()) {
                $io->displayStandardId = $galleryStandard;
            }
        }

        // Map standard columns
        foreach (self::DIRECT_FIELDS as $field) {
            if (!empty($data[$field])) {
                $io->{$field} = $data[$field];
            }
        }

        // Level of description
        if (!empty($data['levelOfDescription'])) {
            $term = DB::table('term_i18n')
                ->join('term', 'term.id', '=', 'term_i18n.id')
                ->where('term.taxonomy_id', \QubitTaxonomy::LEVEL_OF_DESCRIPTION_ID ?? 34)
                ->where('term_i18n.name', $data['levelOfDescription'])
                ->first();
            if ($term) {
                $io->levelOfDescriptionId = $term->id;
            }
        }

        // Description status
        if (!empty($data['descriptionStatus'])) {
            $term = DB::table('term_i18n')
                ->join('term', 'term.id', '=', 'term_i18n.id')
                ->where('term.taxonomy_id', \QubitTaxonomy::DESCRIPTION_STATUS_ID ?? 44)
                ->where('term_i18n.name', $data['descriptionStatus'])
                ->first();
            if ($term) {
                $io->descriptionStatusId = $term->id;
            }
        }

        // Publication status
        $pubStatus = $data['publicationStatus'] ?? 'Draft';
        $statusId = ($pubStatus === 'Published')
            ? (\QubitTerm::PUBLICATION_STATUS_PUBLISHED_ID ?? 160)
            : (\QubitTerm::PUBLICATION_STATUS_DRAFT_ID ?? 159);

        // Culture
        $culture = $data['culture'] ?? 'en';
        $io->sourceCulture = $culture;

        try {
            $io->save();
        } catch (\Throwable $e) {
            // If save partially succeeded (record created but post-save hook like
            // OpenSearch indexing failed), continue with the ID we got
            if (!$io->id) {
                throw new \RuntimeException("Failed to save IO: " . $e->getMessage());
            }
            // Record exists - OpenSearch can be re-indexed later
        }

        if (!$io->id) {
            return null;
        }

        // Set publication status. AtoM's save() has usually written the default
        // already; set that row rather than add a second one beside it.
        try {
            $typeId = \QubitTerm::STATUS_TYPE_PUBLICATION_ID ?? 158;
            $existing = DB::table('status')->where('object_id', $io->id)->where('type_id', $typeId);
            if ($existing->exists()) {
                $existing->update(['status_id' => $statusId]);
            } else {
                $status = new \QubitStatus();
                $status->objectId = $io->id;
                $status->typeId = $typeId;
                $status->statusId = $statusId;
                $status->save();
            }
        } catch (\Throwable $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // Non-fatal
        }

        // Access points (pipe-delimited)
        $this->createAccessPoints($io->id, $data);

        // Events (creators, dates)
        $this->createEvents($io->id, $data);

        return $io->id;
    }

    /** Gallery column (as mapped) => galleryData key the gallery edit form uses. */
    private const GALLERY_DATA_MAP = [
        'workType' => 'work_type',
        'materialsTechniques' => 'materials_display',
        'measurements' => 'dimensions_display',
        'stylePeriod' => 'style',
        'culturalContext' => 'culture',
        'inscriptions' => 'inscriptions',
        'creditLine' => 'credit_line',
        'identifier' => 'object_number',
    ];

    public static function galleryStandardId(): ?int
    {
        $id = DB::table('term')->where('taxonomy_id', 70)->where('code', 'gallery')->value('id');

        return $id ? (int) $id : null;
    }

    /**
     * Make the description a gallery record the way ahgGalleryPlugin's edit form
     * and Data Migration's gallery import do: gallery display standard, gallery
     * type for the GLAM facet, and the gallery fields (work type, medium,
     * dimensions, artist, dates) in the record's galleryData property, which the
     * gallery view and edit form read. The artist is the actor of the creation
     * event the commit has just made.
     *
     * ponytail: the galleryData storage is duplicated from ahgGalleryPlugin
     * (editAction saveProperty) and ahgDataMigrationPlugin (GalleryDataStore)
     * because plugins may not use each other's classes. Upgrade path: one
     * framework service all three call.
     */
    protected function applyGalleryRecord(int $ioId, array $data): void
    {
        $culture = $data['culture'] ?? 'en';
        $now = date('Y-m-d H:i:s');

        if (null !== $standard = self::galleryStandardId()) {
            DB::table('information_object')->where('id', $ioId)->update(['display_standard_id' => $standard]);
        }
        DB::table('display_object_config')->updateOrInsert(['object_id' => $ioId], ['object_type' => 'gallery', 'updated_at' => $now]);

        $fields = [];
        foreach (self::GALLERY_DATA_MAP as $column => $key) {
            if (isset($data[$column]) && '' !== trim((string) $data[$column])) {
                $fields[$key] = trim((string) $data[$column]);
            }
        }

        $event = DB::table('event as e')
            ->leftJoin('event_i18n as ei', 'ei.id', '=', 'e.id')
            ->leftJoin('actor_i18n as ai', 'ai.id', '=', 'e.actor_id')
            ->where('e.object_id', $ioId)
            ->where('e.type_id', \QubitTerm::CREATION_ID ?? 111)
            ->orderBy('e.id')
            ->select('e.id', 'e.actor_id', 'e.start_date', 'e.end_date', 'ei.date', 'ai.authorized_form_of_name as actor_name')
            ->first();
        if ($event) {
            // A date like "1984-1986" or "1971" gives the earliest and latest
            // dates too, as the gallery form and Data Migration store them.
            $start = $event->start_date;
            $end = $event->end_date;
            $text = trim((string) $event->date);
            if (null === $start && preg_match('/^(\d{4})(?:\s*[-\x{2013}]\s*(\d{4}))?$/u', $text, $m)) {
                $start = $m[1].'-01-01';
                $end = $end ?? (($m[2] ?? $m[1]).'-12-31');
                DB::table('event')->where('id', $event->id)->update(['start_date' => $start, 'end_date' => $end]);
            } elseif (null === $start && null !== ($iso = self::fullDate($text, false))) {
                $start = $iso;
                DB::table('event')->where('id', $event->id)->update(['start_date' => $start]);
            }
            $fields += array_filter([
                'creator' => $event->actor_id ? (int) $event->actor_id : null,
                'creator_display' => $event->actor_name,
                'creation_date_display' => '' !== $text ? $text : null,
                'creation_date_earliest' => $start,
                'creation_date_latest' => $end,
            ], fn ($v) => null !== $v && '' !== $v);
        }

        if (!$fields) {
            return;
        }

        $prop = DB::table('property')->where('object_id', $ioId)->where('name', 'galleryData')->first();
        if ($prop) {
            $old = DB::table('property_i18n')->where('id', $prop->id)->where('culture', $culture)->value('value');
            $value = json_encode(array_merge(json_decode((string) $old, true) ?: [], $fields));
            DB::table('property_i18n')->updateOrInsert(['id' => $prop->id, 'culture' => $culture], ['value' => $value]);

            return;
        }
        $propId = DB::table('property')->insertGetId(['object_id' => $ioId, 'name' => 'galleryData', 'source_culture' => $culture]);
        DB::table('property_i18n')->insert(['id' => $propId, 'culture' => $culture, 'value' => json_encode($fields)]);
    }

    protected function createAccessPoints(int $ioId, array $data): void
    {
        $apMap = [
            'subjectAccessPoints' => \QubitTaxonomy::SUBJECT_ID ?? 35,
            'placeAccessPoints' => \QubitTaxonomy::PLACE_ID ?? 42,
            'genreAccessPoints' => \QubitTaxonomy::GENRE_ID ?? 78,
        ];

        foreach ($apMap as $field => $taxonomyId) {
            if (empty($data[$field])) {
                continue;
            }

            $values = array_map('trim', explode('|', $data[$field]));
            foreach ($values as $value) {
                if (empty($value)) {
                    continue;
                }

                // Find or create term
                $term = DB::table('term_i18n')
                    ->join('term', 'term.id', '=', 'term_i18n.id')
                    ->where('term.taxonomy_id', $taxonomyId)
                    ->where('term_i18n.name', $value)
                    ->first();

                $termId = $term ? $term->id : null;

                if (!$termId) {
                    // Create new term via Propel
                    try {
                        $newTerm = new \QubitTerm();
                        $newTerm->taxonomyId = $taxonomyId;
                        $newTerm->parentId = \QubitTerm::ROOT_ID ?? 110;
                        $newTerm->name = $value;
                        $newTerm->sourceCulture = 'en';
                        $newTerm->save();
                        $termId = $newTerm->id;
                    } catch (\Throwable $e) {
                        continue;
                    }
                }

                // Create object_term_relation
                if (DB::table('object_term_relation')->where('object_id', $ioId)->where('term_id', $termId)->exists()) {
                    continue; // already linked (a re-import)
                }

                try {
                    $relation = new \QubitObjectTermRelation();
                    $relation->objectId = $ioId;
                    $relation->termId = $termId;
                    $relation->save();
                } catch (\Throwable $e) {
                    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                    // Duplicate or constraint error - skip
                }
            }
        }

        // Name access points → actor relations
        if (!empty($data['nameAccessPoints'])) {
            $names = array_map('trim', explode('|', $data['nameAccessPoints']));
            foreach ($names as $name) {
                if (empty($name)) {
                    continue;
                }
                $actor = DB::table('actor_i18n')
                    ->where('authorized_form_of_name', $name)
                    ->first();

                if ($actor && !DB::table('relation')->where('subject_id', $ioId)->where('object_id', $actor->id)
                    ->where('type_id', \QubitTerm::NAME_ACCESS_POINT_ID ?? 519)->exists()) {
                    try {
                        $relation = new \QubitRelation();
                        $relation->subjectId = $ioId;
                        $relation->objectId = $actor->id;
                        $relation->typeId = \QubitTerm::NAME_ACCESS_POINT_ID ?? 519;
                        $relation->save();
                    } catch (\Throwable $e) {
                        \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                        // skip
                    }
                }
            }
        }
    }

    /** AtoM's own CSV event columns, as its CSV import names them. */
    private const ATOM_EVENT_COLUMNS = ['eventActors', 'eventTypes', 'eventDates', 'eventStartDates', 'eventEndDates'];

    protected function createEvents(int $ioId, array $data): void
    {
        // AtoM's CSV columns (eventActors, eventTypes, eventDates, eventStartDates,
        // eventEndDates) map to fields of the same names, which this method never
        // read: an ingest of a standard AtoM CSV kept no dates and no creators.
        foreach (self::ATOM_EVENT_COLUMNS as $col) {
            if (!empty($data[$col])) {
                $this->createAtomCsvEvents($ioId, $data);

                return;
            }
        }

        // Creators
        if (!empty($data['creators'])) {
            $creators = array_map('trim', explode('|', $data['creators']));
            // The creation event's dates: creatorDates, else creationDates (the EAD and dcterms
            // readers write those), which were dropped whenever a row also named a creator.
            $pick = fn (string $a, string $b) => !empty($data[$a]) ? array_map('trim', explode('|', $data[$a]))
                : (!empty($data[$b]) ? array_map('trim', explode('|', $data[$b])) : []);
            $dates = $pick('creatorDates', 'creationDates');
            $starts = $pick('creatorDatesStart', 'creationDatesStart');
            $ends = $pick('creatorDatesEnd', 'creationDatesEnd');

            foreach ($creators as $i => $creatorName) {
                if (empty($creatorName)) {
                    continue;
                }

                // Find or create actor
                $actor = DB::table('actor_i18n')
                    ->where('authorized_form_of_name', $creatorName)
                    ->first();
                $actorId = $actor ? $actor->id : null;

                if (!$actorId) {
                    try {
                        $newActor = new \QubitActor();
                        $newActor->parentId = \QubitActor::ROOT_ID ?? 3;
                        $newActor->authorizedFormOfName = $creatorName;
                        $newActor->sourceCulture = 'en';
                        $newActor->save();
                        $actorId = $newActor->id;
                    } catch (\Throwable $e) {
                        continue;
                    }
                }

                try {
                    $event = new \QubitEvent();
                    $event->objectId = $ioId;
                    $event->actorId = $actorId;
                    $event->typeId = \QubitTerm::CREATION_ID ?? 111;
                    if (!empty($dates[$i])) {
                        $event->date = $dates[$i];
                    }
                    if (!empty($starts[$i])) {
                        $event->startDate = self::fullDate($starts[$i], false);
                    }
                    if (!empty($ends[$i])) {
                        $event->endDate = self::fullDate($ends[$i], true);
                    }
                    $event->sourceCulture = 'en';
                    $event->save();
                } catch (\Throwable $e) {
                    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                    // skip
                }
            }
        }

        // Creation dates without named creators
        if (empty($data['creators']) && !empty($data['creationDates'])) {
            $dates = array_map('trim', explode('|', $data['creationDates']));
            $starts = !empty($data['creationDatesStart']) ? array_map('trim', explode('|', $data['creationDatesStart'])) : [];
            $ends = !empty($data['creationDatesEnd']) ? array_map('trim', explode('|', $data['creationDatesEnd'])) : [];

            foreach ($dates as $i => $dateStr) {
                try {
                    $event = new \QubitEvent();
                    $event->objectId = $ioId;
                    $event->typeId = \QubitTerm::CREATION_ID ?? 111;
                    $event->date = $dateStr;
                    if (!empty($starts[$i])) {
                        $event->startDate = self::fullDate($starts[$i], false);
                    }
                    if (!empty($ends[$i])) {
                        $event->endDate = self::fullDate($ends[$i], true);
                    }
                    $event->sourceCulture = 'en';
                    $event->save();
                } catch (\Throwable $e) {
                    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                    // skip
                }
            }
        }
    }

    /**
     * Events from AtoM's CSV columns: pipe-separated lists aligned by position,
     * so eventTypes[i], eventActors[i], eventDates[i], eventStartDates[i] and
     * eventEndDates[i] describe one event. A missing type is Creation, as in
     * AtoM's own import.
     */
    private function createAtomCsvEvents(int $ioId, array $data): void
    {
        $split = fn ($col) => isset($data[$col]) && '' !== trim((string) $data[$col]) ? array_map('trim', explode('|', (string) $data[$col])) : [];
        $cols = array_combine(self::ATOM_EVENT_COLUMNS, array_map($split, self::ATOM_EVENT_COLUMNS));
        $count = max(array_map('count', $cols));

        for ($i = 0; $i < $count; ++$i) {
            $actorName = $cols['eventActors'][$i] ?? '';
            $date = $cols['eventDates'][$i] ?? '';
            $start = $cols['eventStartDates'][$i] ?? '';
            $end = $cols['eventEndDates'][$i] ?? '';
            if ('' === $actorName && '' === $date && '' === $start && '' === $end) {
                continue;
            }

            $typeId = \QubitTerm::CREATION_ID;
            if ('' !== ($typeName = $cols['eventTypes'][$i] ?? '')) {
                $typeId = (int) (DB::table('term')->join('term_i18n', 'term.id', '=', 'term_i18n.id')
                    ->where('term.taxonomy_id', \QubitTaxonomy::EVENT_TYPE_ID)
                    ->where('term_i18n.name', $typeName)->value('term.id') ?: \QubitTerm::CREATION_ID);
            }

            $actorId = null;
            if ('' !== $actorName) {
                $actorId = DB::table('actor_i18n')->where('authorized_form_of_name', $actorName)->value('id');
                if (!$actorId) {
                    try {
                        $actor = new \QubitActor();
                        $actor->parentId = \QubitActor::ROOT_ID;
                        $actor->authorizedFormOfName = $actorName;
                        $actor->sourceCulture = 'en';
                        $actor->save();
                        $actorId = $actor->id;
                    } catch (\Throwable $e) {
                        \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                    }
                }
            }

            try {
                $event = new \QubitEvent();
                $event->objectId = $ioId;
                $event->typeId = $typeId;
                if ($actorId) {
                    $event->actorId = (int) $actorId;
                }
                if ('' !== $date) {
                    $event->date = $date;
                }
                if ('' !== $start) {
                    $event->startDate = self::fullDate($start, false);
                }
                if ('' !== $end) {
                    $event->endDate = self::fullDate($end, true);
                }
                $event->sourceCulture = 'en';
                $event->save();
            } catch (\Throwable $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            }
        }
    }

    /**
     * A start or end date as MySQL accepts it. The event columns are DATE and
     * the server runs in strict mode, so "1950" or "1920-05" was rejected and
     * the event silently dropped: no ingest kept a year-only date. A year or
     * year-month becomes the first (start) or last (end) day; anything that is
     * not a recognisable date is left out rather than failing the event. The
     * display date (event.date) keeps the text exactly as entered.
     */
    public static function fullDate(string $value, bool $end): ?string
    {
        $value = trim($value);
        if (preg_match('/^(\d{4})$/', $value, $m)) {
            return $end ? $m[1].'-12-31' : $m[1].'-01-01';
        }
        if (preg_match('/^(\d{4})-(\d{1,2})$/', $value, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            $first = sprintf('%s-%02d-01', $m[1], (int) $m[2]);

            return $end ? date('Y-m-t', strtotime($first)) : $first;
        }
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return sprintf('%s-%02d-%02d', $m[1], (int) $m[2], (int) $m[3]);
        }

        return null;
    }

    protected function importDigitalObject(int $ioId, string $filePath, object $session): ?int
    {
        // Use AtoM's CLI for reliable digital object import with proper
        // path structure and derivative generation
        $atomRoot = \sfConfig::get('sf_root_dir');
        $slug = DB::table('slug')->where('object_id', $ioId)->value('slug');

        if (!$slug) {
            return null;
        }

        // Use AtoM's digitalobject:load command if available,
        // otherwise fall back to Propel model
        try {
            $do = new \QubitDigitalObject();
            $do->objectId = $ioId;
            $do->usageId = \QubitTerm::MASTER_ID ?? 140;
            $do->assets = [new \QubitAsset($filePath)];
            $do->save();

            return $do->id;
        } catch (\Throwable $e) {
            // Propel save may partially succeed (DO created, OpenSearch hook crashed)
            // Check if DO was actually created
            if (isset($do->id) && $do->id) {
                return $do->id;
            }

            // Check DB for a DO that was created for this IO
            $existingDo = DB::table('digital_object')
                ->where('object_id', $ioId)
                ->first();
            if ($existingDo) {
                return $existingDo->id;
            }

            // Last resort: manual import matching AtoM's path structure
            return $this->manualImportDigitalObject($ioId, $filePath, $slug, $session);
        }
    }

    /**
     * Manual digital object import matching AtoM's expected path structure.
     */
    private function manualImportDigitalObject(int $ioId, string $filePath, string $slug, object $session): ?int
    {
        $webDir = \sfConfig::get('sf_web_dir');

        // AtoM stores under: uploads/r/<repository-slug>/<checksum-path>/
        $repoSlug = 'default';
        if (!empty($session->repository_id)) {
            $found = DB::table('slug')
                ->where('object_id', $session->repository_id)
                ->value('slug');
            if ($found) {
                $repoSlug = $found;
            }
        }

        $checksum = hash_file('sha256', $filePath);
        // AtoM uses checksum chars as subdirectories: /a/b/c/<full-checksum>/
        $hashPath = substr($checksum, 0, 1) . '/'
                  . substr($checksum, 1, 1) . '/'
                  . substr($checksum, 2, 1) . '/'
                  . $checksum;

        // The object store may be a network mount that is not there (#313): without
        // this check the file would be written to the empty local directory and look
        // lost once the mount returns. Throws when the configured sentinel is missing.
        \AtomExtensions\Services\DigitalObjectService::assertObjectStoreAvailableAt($webDir . '/uploads/r');

        $uploadsDir = $webDir . '/uploads/r/' . $repoSlug . '/' . $hashPath;
        if (!is_dir($uploadsDir)) {
            @mkdir($uploadsDir, 0755, true);
        }

        $destPath = $uploadsDir . '/' . basename($filePath);
        if (!copy($filePath, $destPath)) {
            return null;
        }

        $relativePath = str_replace($webDir, '', $uploadsDir) . '/';

        // Create object row for DO
        $objectId = DB::table('object')->insertGetId([
            'class_name' => 'QubitDigitalObject',
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        DB::table('digital_object')->insert([
            'id' => $objectId,
            'object_id' => $ioId,
            'usage_id' => \QubitTerm::MASTER_ID ?? 140,
            'name' => basename($filePath),
            'path' => $relativePath,
            'mime_type' => mime_content_type($filePath) ?: 'application/octet-stream',
            'byte_size' => filesize($filePath),
            'checksum_type' => 'sha256',
            'checksum' => $checksum,
        ]);

        // Generate derivatives using AtoM CLI
        $atomRoot = \sfConfig::get('sf_root_dir');
        $ioSlug = DB::table('slug')->where('object_id', $ioId)->value('slug');
        if ($ioSlug) {
            $cmd = sprintf(
                'php %s/symfony digitalobject:regen-derivatives --slug=%s --force 2>&1',
                escapeshellarg($atomRoot),
                escapeshellarg($ioSlug)
            );
            @exec($cmd);
        }

        return $objectId;
    }

    // ─── Post-Commit Operations ─────────────────────────────────────────

    /**
     * Hand the PDFs of this job to ai:classify-pages (ahgAIPlugin) when
     * ai_page_classify_on_ingest is on, limited to its collections. One
     * background run for the whole job; nothing happens without ahgAIPlugin.
     */
    /**
     * Rows whose record may go to AI tools (catalogue#334): a record placed under an
     * excluded or ICIP-protected level is left out of the AI stages. Rows not yet
     * created pass through; the stage skips them anyway.
     */
    protected function aiAllowedRows($rows)
    {
        $rows = is_array($rows) ? collect($rows) : $rows;
        $ids = $rows->pluck('created_atom_id')->filter()->map(fn ($i) => (int) $i)->all();
        $ok = array_flip(\AtomFramework\Services\AI\AiExclusionService::allowedIds($ids));

        return $rows->filter(fn ($r) => empty($r->created_atom_id) || isset($ok[(int) $r->created_atom_id]))->values();
    }

    public function classifyPages(int $jobId): void
    {
        $classifier = \sfConfig::get('sf_plugins_dir') . '/ahgAIPlugin/lib/Services/PageClassifier.php';
        if (!is_file($classifier)) {
            return;
        }
        require_once $classifier;
        if ('1' !== \AhgAIPlugin\Services\PageClassifier::setting('ai_page_classify_on_ingest', '0')) {
            return;
        }
        $session = DB::table('ingest_job')->where('id', $jobId)->value('session_id');
        $ids = DB::table('ingest_row as r')
            ->join('digital_object as d', 'd.object_id', '=', 'r.created_atom_id')
            ->where('r.session_id', $session)->whereNotNull('r.created_atom_id')
            ->whereNull('d.parent_id')->where('d.mime_type', 'application/pdf')
            ->distinct()->pluck('r.created_atom_id')->map(fn ($i) => (int) $i)
            ->filter(fn ($id) => \AhgAIPlugin\Services\PageClassifier::wantsOnIngest($id))->values()->all();
        if (!$ids) {
            return;
        }
        $root = \sfConfig::get('sf_root_dir');
        $php = (PHP_SAPI === 'cli' && PHP_BINARY) ? PHP_BINARY : (is_executable(PHP_BINDIR . '/php') ? PHP_BINDIR . '/php' : 'php');
        exec(sprintf('cd %s && nohup %s symfony ai:classify-pages --id=%s >> %s 2>&1 &',
            escapeshellarg($root), escapeshellarg($php), implode(',', $ids), escapeshellarg($root . '/log/ai-pages.log')));
    }

    public function generateDerivatives(int $jobId): void
    {
        $job = DB::table('ingest_job')->where('id', $jobId)->first();
        if (!$job) {
            return;
        }

        $session = $this->ingestService->getSession($job->session_id);
        if (!$session) {
            return;
        }

        if (!$session->derivative_thumbnails && !$session->derivative_reference) {
            return;
        }

        $rows = DB::table('ingest_row')
            ->where('session_id', $session->id)
            ->whereNotNull('created_do_id')
            ->get();

        $atomRoot = \sfConfig::get('sf_root_dir');

        foreach ($rows as $row) {

            $this->heartbeat($jobId);
            $slug = DB::table('slug')->where('object_id', $row->created_atom_id)->value('slug');
            if (!$slug) {
                continue;
            }

            try {
                $cmd = sprintf(
                    'php %s/symfony digitalobject:regen-derivatives --slug=%s --force 2>&1',
                    escapeshellarg($atomRoot),
                    escapeshellarg($slug)
                );
                exec($cmd, $output, $returnCode);
            } catch (\Throwable $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                // Non-fatal, continue with next
            }
        }
    }

    public function buildSipPackage(int $jobId): ?int
    {
        $job = DB::table('ingest_job')->where('id', $jobId)->first();
        if (!$job) {
            return null;
        }

        $session = $this->ingestService->getSession($job->session_id);

        // Generate checksums + a PREMIS packaging event via the Digital
        // Preservation plugin when it is installed.
        $preservationFile = \sfConfig::get('sf_plugins_dir') . '/ahgPreservationPlugin/lib/PreservationService.php';
        if (file_exists($preservationFile)) {
            require_once $preservationFile;
        }
        if (class_exists('\PreservationService')) {
            try {
                $preservationService = new \PreservationService();

                $rows = DB::table('ingest_row')
                    ->where('session_id', $session->id)
                    ->whereNotNull('created_do_id')
                    ->get();

                $objectIds = [];
                foreach ($rows as $row) {
                    $doId = (int) $row->created_do_id;
                    if ($doId <= 0) {
                        continue;
                    }
                    $objectIds[] = $doId;
                    // Ensure a fixity checksum exists for the packaged object (post-processing
                    // has usually made one; regenerating logged a second event).
                    if (!DB::table('preservation_checksum')->where('digital_object_id', $doId)->where('algorithm', 'sha256')->exists()) {
                        $preservationService->generateChecksums($doId, ['sha256']);
                    }
                }

                // PREMIS event: SIP package generated
                $preservationService->logEvent(
                    null,
                    null,
                    'information_package_creation', // PREMIS 3; making a SIP is not replication
                    'SIP package generated for ' . count($objectIds) . ' object(s) via Data Ingest session #' . $session->id,
                    'success',
                    null,
                    'software',
                    'ahgIngestPlugin'
                );
                // No early return: the checksums and event are not the package.
                // Returning here meant no SIP manifest was written and the job
                // never recorded a SIP whenever the preservation plugin was on.
            } catch (\Throwable $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                // PreservationService not available or error - fall through to manifest
            }
        }

        // The SIP manifest (with or without the preservation plugin)
        $sipPath = $this->outputDir($session->output_sip_path, 'sip');
        if (!is_dir($sipPath)) {
            @mkdir($sipPath, 0755, true);
        }

        $sipManifest = $sipPath . '/sip_' . $session->id . '_' . date('Ymd_His') . '.json';
        $rows = DB::table('ingest_row')
            ->where('session_id', $session->id)
            ->whereNotNull('created_atom_id')
            ->get();

        $sipData = [
            'type' => 'SIP',
            'session_id' => $session->id,
            'created_at' => date('c'),
            'objects' => [],
        ];

        foreach ($rows as $row) {
            $sipData['objects'][] = [
                'atom_id' => $row->created_atom_id,
                'title' => $row->title,
                'checksum' => $row->checksum_sha256,
                'digital_object' => $row->digital_object_path,
            ];
        }

        file_put_contents($sipManifest, json_encode($sipData, JSON_PRETTY_PRINT));

        DB::table('ingest_job')->where('id', $jobId)->update([
            'sip_package_id' => $session->id,
        ]);

        return $session->id;
    }

    public function buildAipPackage(int $jobId): ?int
    {
        $job = DB::table('ingest_job')->where('id', $jobId)->first();
        if (!$job) {
            return null;
        }

        $session = $this->ingestService->getSession($job->session_id);
        $aipPath = $this->outputDir($session->output_aip_path, 'aip');
        if (!is_dir($aipPath)) {
            @mkdir($aipPath, 0755, true);
        }

        $rows = DB::table('ingest_row')
            ->where('session_id', $session->id)
            ->whereNotNull('created_atom_id')
            ->get();

        // AIP: long-term archival package with preservation metadata + original files
        $aipDir = $aipPath . '/aip_' . $session->id . '_' . date('Ymd_His');
        @mkdir($aipDir, 0755, true);
        @mkdir($aipDir . '/metadata', 0755, true);
        @mkdir($aipDir . '/objects', 0755, true);

        $aipManifest = [
            'type' => 'AIP',
            'session_id' => $session->id,
            'created_at' => date('c'),
            'standard' => $session->standard,
            'sector' => $session->sector,
            'objects' => [],
        ];

        foreach ($rows as $row) {
            $entry = [
                'atom_id' => $row->created_atom_id,
                'title' => $row->title,
                'level' => $row->level_of_description,
                'checksum_sha256' => $row->checksum_sha256,
                'metadata' => json_decode($row->enriched_data, true),
            ];

            // Copy original digital object into AIP objects/ directory
            if (!empty($row->digital_object_path) && $row->digital_object_matched && file_exists($row->digital_object_path)) {
                $destFile = $aipDir . '/objects/' . basename($row->digital_object_path);
                @copy($row->digital_object_path, $destFile);
                $entry['original_file'] = basename($row->digital_object_path);
                $entry['mime_type'] = mime_content_type($row->digital_object_path);
                $entry['file_size'] = filesize($row->digital_object_path);
            }

            // Copy extracted metadata if available
            if (!empty($row->metadata_extracted)) {
                $metaFile = $aipDir . '/metadata/' . ($row->legacy_id ?: $row->row_number) . '_metadata.json';
                file_put_contents($metaFile, $row->metadata_extracted);
                $entry['metadata_file'] = basename($metaFile);
            }

            $aipManifest['objects'][] = $entry;
        }

        // Write AIP manifest
        file_put_contents($aipDir . '/manifest.json', json_encode($aipManifest, JSON_PRETTY_PRINT));

        // Write METS-like preservation info
        $premis = [
            'package_type' => 'AIP',
            'creation_date' => date('c'),
            'creator' => 'ahgIngestPlugin',
            'object_count' => count($rows),
            'fixity_algorithm' => 'SHA-256',
            'preservation_level' => 'full',
        ];
        file_put_contents($aipDir . '/metadata/premis.json', json_encode($premis, JSON_PRETTY_PRINT));

        DB::table('ingest_job')->where('id', $jobId)->update([
            'aip_package_id' => $session->id,
        ]);

        return $session->id;
    }

    public function buildDipPackage(int $jobId): ?int
    {
        $job = DB::table('ingest_job')->where('id', $jobId)->first();
        if (!$job) {
            return null;
        }

        $session = $this->ingestService->getSession($job->session_id);
        $dipPath = $this->outputDir($session->output_dip_path, 'dip');
        if (!is_dir($dipPath)) {
            @mkdir($dipPath, 0755, true);
        }

        $dipManifest = $dipPath . '/dip_' . $session->id . '_' . date('Ymd_His') . '.json';
        $rows = DB::table('ingest_row')
            ->where('session_id', $session->id)
            ->whereNotNull('created_atom_id')
            ->get();

        $dipData = [
            'type' => 'DIP',
            'session_id' => $session->id,
            'created_at' => date('c'),
            'objects' => [],
        ];

        foreach ($rows as $row) {
            $slug = DB::table('slug')->where('object_id', $row->created_atom_id)->value('slug');
            $dipData['objects'][] = [
                'atom_id' => $row->created_atom_id,
                'slug' => $slug,
                'title' => $row->title,
                'access_url' => '/' . ($slug ?: $row->created_atom_id),
            ];
        }

        file_put_contents($dipManifest, json_encode($dipData, JSON_PRETTY_PRINT));

        DB::table('ingest_job')->where('id', $jobId)->update([
            'dip_package_id' => $session->id,
        ]);

        return $session->id;
    }

    public function updateSearchIndex(int $jobId): void
    {
        $job = DB::table('ingest_job')->where('id', $jobId)->first();
        if (!$job) {
            return;
        }
        // Rows written through the query builder after the Propel save (gallery
        // fields, display standard, event dates) must not be indexed from a
        // cached object; this clears the one object cache all models share.
        \QubitInformationObject::clearCache();

        $rows = DB::table('ingest_row')
            ->where('session_id', $job->session_id)
            ->whereNotNull('created_atom_id')
            ->get();

        foreach ($rows as $row) {
            try {
                $io = \QubitInformationObject::getById($row->created_atom_id);
                if ($io) {
                    \QubitSearch::getInstance()->update($io);
                }
            } catch (\Throwable $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                // Non-fatal
            }
        }
    }

    // ─── Manifest ───────────────────────────────────────────────────────

    public function generateManifest(int $jobId): string
    {
        $job = DB::table('ingest_job')->where('id', $jobId)->first();
        $session = $this->ingestService->getSession($job->session_id);

        $manifestDir = IngestService::workDir('manifests');
        if (!is_dir($manifestDir)) {
            mkdir($manifestDir, 0755, true);
        }

        $manifestPath = $manifestDir . '/manifest_' . $job->session_id . '_' . date('Ymd_His') . '.csv';

        $rows = DB::table('ingest_row')
            ->where('session_id', $job->session_id)
            ->orderBy('row_number')
            ->get();

        $handle = @fopen($manifestPath, 'w');
        if (!$handle) {
            throw new \RuntimeException("Cannot create manifest file: {$manifestPath}");
        }
        fputcsv($handle, [
            'row_number', 'legacy_id', 'title', 'level_of_description',
            'created_atom_id', 'created_do_id', 'slug', 'is_excluded', 'is_valid',
        ]);

        foreach ($rows as $row) {

            $this->heartbeat($jobId);
            $slug = null;
            if ($row->created_atom_id) {
                $slug = DB::table('slug')->where('object_id', $row->created_atom_id)->value('slug');
            }

            fputcsv($handle, IngestService::csvSafe([
                $row->row_number,
                $row->legacy_id,
                $row->title,
                $row->level_of_description,
                $row->created_atom_id,
                $row->created_do_id,
                $slug,
                $row->is_excluded,
                $row->is_valid,
            ]));
        }

        fclose($handle);

        return $manifestPath;
    }

    // ─── Rollback ───────────────────────────────────────────────────────

    /** Failures from the last rollback(), for the caller to show. */
    public array $rollbackErrors = [];

    public function rollback(int $jobId): int
    {
        $job = DB::table('ingest_job')->where('id', $jobId)->first();
        if (!$job) {
            return 0;
        }

        $session = $this->ingestService->getSession($job->session_id);

        $rows = DB::table('ingest_row')
            ->where('session_id', $job->session_id)
            ->whereNotNull('created_atom_id')
            ->orderByDesc('row_number') // Reverse order to handle children first
            ->get();

        $deleted = 0;
        $errors = [];
        $deletedIds = [];

        // With "update existing", a row points at a record that was there before
        // this ingest; rollback deleted it (and, by cascade, everything below it).
        // Only objects created at or after the job started are this ingest's to delete.
        $since = $job->started_at ?: $job->created_at;
        $createdHere = function (int $objectId) use ($since): bool {
            $created = DB::table('object')->where('id', $objectId)->value('created_at');

            return null === $since || (null !== $created && $created >= $since);
        };

        foreach ($rows as $row) {
            try {
                if (!$createdHere((int) $row->created_atom_id)) {
                    // Updated, not created: leave the record, stop tracking it.
                    DB::table('ingest_row')->where('id', $row->id)->update([
                        'created_atom_id' => null,
                        'created_do_id' => null,
                    ]);
                    continue;
                }

                // Delete digital object first
                if ($row->created_do_id) {
                    $do = \QubitDigitalObject::getById($row->created_do_id);
                    if ($do) {
                        $this->deleteWithoutIndexHook($do);
                    }
                }

                // Delete the record: an accession row holds an accession id, which
                // the information object lookup never found, so accessions stayed.
                $record = !empty($row->created_accession_id)
                    ? \QubitAccession::getById($row->created_accession_id)
                    : \QubitInformationObject::getById($row->created_atom_id);
                if ($record) {
                    $this->deleteWithoutIndexHook($record);
                    $deleted++;
                    $deletedIds[] = (int) $row->created_atom_id;
                }

                // Clear created IDs
                DB::table('ingest_row')->where('id', $row->id)->update([
                    'created_atom_id' => null,
                    'created_accession_id' => null,
                    'created_do_id' => null,
                ]);
            } catch (\Throwable $e) {
                // Surface the failure instead of silently swallowing it - a
                // swallowed delete leaves orphaned records while still marking
                // the job rolled back.
                $errors[] = ['row' => $row->row_number ?? null, 'error' => $e->getMessage()];
            }
        }

        // The parent this ingest created ("new" placement) goes too, but only
        // when nothing else has been filed under it since. Rollback used to
        // leave it behind as an empty fonds.
        if ($session && 'new' === ($session->parent_placement ?? '') && !empty($session->parent_id)) {
            try {
                $parentId = (int) $session->parent_id;
                // The deletes above run in the request's Propel transaction, which
                // this connection cannot see yet, so leave those ids out.
                $hasChildren = DB::table('information_object')->where('parent_id', $parentId)
                    ->when($deletedIds, fn ($q) => $q->whereNotIn('id', $deletedIds))->exists();
                $parent = $hasChildren ? null : \QubitInformationObject::getById($parentId);
                if ($parent) {
                    $this->deleteWithoutIndexHook($parent);
                    ++$deleted;
                }
            } catch (\Throwable $e) {
                $errors[] = ['row' => 'parent', 'error' => $e->getMessage()];
            }
        }

        // The packages describe records that no longer exist, so they go too.
        if ($session) {
            try {
                $this->deletePackages($session);
            } catch (\Throwable $e) {
                $errors[] = ['row' => 'packages', 'error' => $e->getMessage()];
            }
        }

        $this->rollbackErrors = $errors;

        // Only a complete rollback cancels the session. With errors (for example
        // the search server down) the rows that failed keep their record ids and
        // the session stays as it was, so Rollback can be run again; it used to be
        // marked cancelled, which hid the button and orphaned the records.
        if (empty($errors)) {
            DB::table('ingest_job')->where('id', $jobId)->update([
                'status' => 'cancelled',
            ]);

            $this->ingestService->updateSessionStatus($job->session_id, 'cancelled');
        }

        // Audit trail
        $this->logAudit('ingest_rollback', [
            'session_id' => $job->session_id,
            'job_id' => $jobId,
            'records_deleted' => $deleted,
            'errors' => $errors,
        ]);

        return $deleted;
    }

    /**
     * The configured package folder if it is inside the permitted roots, else the
     * ingest work folder. Sessions saved before the form check could hold any path.
     */
    protected function outputDir(?string $configured, string $sub): string
    {
        $configured = trim((string) $configured);
        if ('' !== $configured) {
            $ok = \AtomExtensions\Services\PathGuard::withinForWrite($configured, \AtomExtensions\Services\PathGuard::defaultRoots());
            if (null !== $ok) {
                return $ok;
            }
        }

        return IngestService::workDir($sub);
    }

    /**
     * Delete a Qubit object reliably in any execution context.
     *
     * QubitObject::delete() updates the search index on delete; when the search
     * backend is not fully initialised (CLI / unattended ingest:rollback - the
     * OpenSearch model's allowedLanguages is null) that re-index throws, which
     * previously aborted the whole delete and left orphaned records. We remove
     * the document from the index while search is enabled, then disable indexing
     * for the actual model delete so it cannot throw, and re-enable afterwards.
     */
    /**
     * Remove the SIP, AIP and DIP this session wrote. Names are
     * {sip,dip}_<session>_<timestamp>.json and aip_<session>_<timestamp>/; the
     * underscore after the id keeps session 7 from matching session 71.
     */
    private function deletePackages(object $session): void
    {
        $sid = (int) $session->id;
        foreach ([
            ($this->outputDir($session->output_sip_path, 'sip'))."/sip_{$sid}_*.json",
            ($this->outputDir($session->output_dip_path, 'dip'))."/dip_{$sid}_*.json",
        ] as $pattern) {
            foreach (glob($pattern) ?: [] as $file) {
                @unlink($file);
            }
        }
        foreach (glob(($this->outputDir($session->output_aip_path, 'aip'))."/aip_{$sid}_*", GLOB_ONLYDIR) ?: [] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $f) {
                $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
            }
            @rmdir($dir);
        }
    }

    private function deleteWithoutIndexHook($object): void
    {
        // Create the search instance initialised before disable() runs: when
        // disable() is the first search call in a request it builds one with
        // no index names, and the queued deletes then flush with a null index.
        \QubitSearch::getInstance();

        try {
            // Only descriptions are indexed. Asking search to remove a digital
            // object gave it no index name and logged an error on every rollback.
            if ($object instanceof \QubitInformationObject) {
                \QubitSearch::getInstance()->delete($object);
            }
        } catch (\Throwable $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // Index removal is best-effort (a later search:populate reconciles).
        }

        \QubitSearch::disable();
        try {
            $object->delete();
        } finally {
            \QubitSearch::enable();
        }
    }

    // ─── Security Classification ────────────────────────────────────────

    protected function applySecurityClassification(int $jobId, int $classificationId): void
    {
        if (!class_exists('\AtomExtensions\Services\SecurityClearanceService')) {
            return;
        }

        $job = DB::table('ingest_job')->where('id', $jobId)->first();
        $rows = DB::table('ingest_row')
            ->where('session_id', $job->session_id)
            ->whereNotNull('created_atom_id')
            ->get();

        $userId = DB::table('ingest_session')
            ->where('id', $job->session_id)
            ->value('user_id');

        foreach ($rows as $row) {

            $this->heartbeat($jobId);
            try {
                \AtomExtensions\Services\SecurityClearanceService::classifyObject(
                    $row->created_atom_id,
                    $classificationId,
                    ['inherit_to_children' => 1],
                    $userId
                );
            } catch (\Throwable $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                // Non-fatal
            }
        }
    }

    // ─── AI & Processing ────────────────────────────────────────────────

    protected function runVirusScan(int $jobId, object $session): void
    {
        $pluginDir = \sfConfig::get('sf_plugins_dir') . '/ahgPreservationPlugin';
        $serviceFile = $pluginDir . '/lib/PreservationService.php';
        if (!file_exists($serviceFile)) {
            return;
        }
        require_once $serviceFile;

        if (!class_exists('PreservationService')) {
            return;
        }

        $svc = new \PreservationService();
        if (!$svc->isClamAvAvailable()) {
            return;
        }

        $rows = DB::table('ingest_row')
            ->where('session_id', $session->id)
            ->whereNotNull('created_do_id')
            ->get();

        foreach ($rows as $row) {

            $this->heartbeat($jobId);
            try {
                $result = $svc->scanForVirus($row->created_do_id, true, 'ingest');
                if (($result['status'] ?? '') === 'infected') {
                    DB::table('ingest_validation')->insert([
                        'session_id' => $session->id,
                        'row_number' => $row->row_number,
                        'severity' => 'error',
                        'field_name' => 'digitalObjectPath',
                        'message' => 'VIRUS DETECTED: ' . ($result['threat_name'] ?? 'unknown') . ' - file quarantined',
                        'created_at' => date('Y-m-d H:i:s'),
                    ]);
                }
            } catch (\Throwable $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                // Non-fatal per file
            }
        }
    }

    protected function runOcr(int $jobId, object $session): void
    {
        $rows = DB::table('ingest_row')
            ->where('session_id', $session->id)
            ->whereNotNull('created_do_id')
            ->get();

        foreach ($rows as $row) {
            if (empty($row->digital_object_path) || !$row->digital_object_matched || !file_exists($row->digital_object_path)) {
                continue;
            }

            $mime = mime_content_type($row->digital_object_path);
            $text = null;

            try {
                if (strpos($mime, 'image/') === 0) {
                    $text = shell_exec('tesseract ' . escapeshellarg($row->digital_object_path) . ' stdout 2>/dev/null');
                } elseif ($mime === 'application/pdf') {
                    $text = shell_exec('pdftotext -enc UTF-8 ' . escapeshellarg($row->digital_object_path) . ' - 2>/dev/null');
                }
            } catch (\Throwable $e) {
                continue;
            }

            if (!empty(trim($text ?? ''))) {
                // Store OCR text in enriched_data
                $enriched = json_decode($row->enriched_data, true) ?: [];
                $enriched['_ocr_text'] = trim($text);
                DB::table('ingest_row')->where('id', $row->id)->update([
                    'enriched_data' => json_encode($enriched),
                ]);

                // Also store in iiif_ocr_text if available
                try {
                    if (DB::getSchemaBuilder()->hasTable('iiif_ocr_text')) {
                        DB::table('iiif_ocr_text')->updateOrInsert(
                            ['information_object_id' => $row->created_atom_id],
                            ['ocr_text' => trim($text), 'source' => 'ingest_ocr', 'updated_at' => date('Y-m-d H:i:s')]
                        );
                    }
                } catch (\Throwable $e) {
                    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                    // Table may not exist
                }
            }
        }
    }

    protected function runNer(int $jobId, object $session): void
    {
        $pluginDir = \sfConfig::get('sf_plugins_dir') . '/ahgAIPlugin';
        $serviceFile = $pluginDir . '/lib/Services/NerService.php';
        if (!file_exists($serviceFile)) {
            return;
        }
        require_once $serviceFile;

        if (!class_exists('ahgNerService')) {
            return;
        }

        $svc = new \ahgNerService();

        $rows = DB::table('ingest_row')
            ->where('session_id', $session->id)
            ->whereNotNull('created_atom_id')
            ->get();
        $rows = $this->aiAllowedRows($rows);

        foreach ($rows as $row) {
            $enriched = json_decode($row->enriched_data, true) ?: [];
            // Build text from title + scope + archival history + OCR
            $text = implode('. ', array_filter([
                $enriched['title'] ?? '',
                $enriched['scopeAndContent'] ?? '',
                $enriched['archivalHistory'] ?? '',
                $enriched['_ocr_text'] ?? '',
            ]));

            if (strlen(trim($text)) < 20) {
                continue;
            }

            try {
                $result = $svc->extract($text);
                if (!empty($result['entities'])) {
                    // Create access points from extracted entities
                    foreach ($result['entities'] as $entity) {
                        $type = $entity['type'] ?? '';
                        $value = $entity['text'] ?? '';
                        if (empty($value)) continue;

                        $taxonomyId = null;
                        if ($type === 'PERSON' || $type === 'ORG') {
                            // Name access point via relation
                            $this->createNameAccessPoint($row->created_atom_id, $value);
                        } elseif ($type === 'GPE') {
                            $taxonomyId = \QubitTaxonomy::PLACE_ID ?? 42;
                        }

                        if ($taxonomyId) {
                            $this->createTermAccessPoint($row->created_atom_id, $value, $taxonomyId);
                        }
                    }
                }
            } catch (\Throwable $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                // Non-fatal per row
            }
        }
    }

    protected function createNameAccessPoint(int $ioId, string $name): void
    {
        $actor = DB::table('actor_i18n')->where('authorized_form_of_name', $name)->first();
        if ($actor) {
            try {
                $relation = new \QubitRelation();
                $relation->subjectId = $ioId;
                $relation->objectId = $actor->id;
                $relation->typeId = \QubitTerm::NAME_ACCESS_POINT_ID ?? 519;
                $relation->save();
            } catch (\Throwable $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                // Duplicate
            }
        }
    }

    protected function createTermAccessPoint(int $ioId, string $value, int $taxonomyId): void
    {
        $term = DB::table('term_i18n')
            ->join('term', 'term.id', '=', 'term_i18n.id')
            ->where('term.taxonomy_id', $taxonomyId)
            ->where('term_i18n.name', $value)
            ->first();

        $termId = $term ? $term->id : null;

        if (!$termId) {
            try {
                $newTerm = new \QubitTerm();
                $newTerm->taxonomyId = $taxonomyId;
                $newTerm->parentId = \QubitTerm::ROOT_ID ?? 110;
                $newTerm->name = $value;
                $newTerm->sourceCulture = 'en';
                $newTerm->save();
                $termId = $newTerm->id;
            } catch (\Throwable $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                return;
            }
        }

        try {
            $relation = new \QubitObjectTermRelation();
            $relation->objectId = $ioId;
            $relation->termId = $termId;
            $relation->save();
        } catch (\Throwable $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // Duplicate
        }
    }

    protected function runSummarize(int $jobId, object $session): void
    {
        $pluginDir = \sfConfig::get('sf_plugins_dir') . '/ahgAIPlugin';
        $serviceFile = $pluginDir . '/lib/Services/NerService.php';
        if (!file_exists($serviceFile)) {
            return;
        }
        require_once $serviceFile;

        if (!class_exists('ahgNerService')) {
            return;
        }

        $svc = new \ahgNerService();
        if (!$svc->isSummarizerAvailable()) {
            return;
        }

        $rows = DB::table('ingest_row')
            ->where('session_id', $session->id)
            ->whereNotNull('created_atom_id')
            ->get();
        $rows = $this->aiAllowedRows($rows);

        foreach ($rows as $row) {
            $enriched = json_decode($row->enriched_data, true) ?: [];
            $text = $enriched['scopeAndContent'] ?? $enriched['_ocr_text'] ?? '';

            if (strlen(trim($text)) < 100) {
                continue;
            }

            try {
                $result = $svc->summarize($text);
                if (!empty($result['summary'])) {
                    // Store summary as scope and content if it was empty
                    if (empty($enriched['scopeAndContent'])) {
                        DB::table('information_object_i18n')
                            ->where('id', $row->created_atom_id)
                            ->update(['scope_and_content' => $result['summary']]);
                    }
                }
            } catch (\Throwable $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                // Non-fatal
            }
        }
    }

    protected function runSpellcheck(int $jobId, object $session): void
    {
        $aspell = trim(shell_exec('which aspell 2>/dev/null') ?? '');
        if (empty($aspell)) {
            return;
        }

        // Read spellcheck language from settings, default to 'en'
        $spellLang = 'en';
        try {
            $val = \AtomExtensions\Services\AhgSettingsService::get('ingest_spellcheck_lang');
            if (!empty($val)) {
                $spellLang = $val;
            }
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);}

        $rows = DB::table('ingest_row')
            ->where('session_id', $session->id)
            ->whereNotNull('created_atom_id')
            ->get();

        foreach ($rows as $row) {
            $enriched = json_decode($row->enriched_data, true) ?: [];
            $fieldsToCheck = ['title', 'scopeAndContent', 'archivalHistory'];
            $allErrors = [];

            foreach ($fieldsToCheck as $field) {
                $text = $enriched[$field] ?? '';
                if (strlen(trim($text)) < 5) continue;

                $proc = proc_open(
                    'aspell -a --lang=' . escapeshellarg($spellLang) . ' 2>/dev/null',
                    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                    $pipes
                );
                if (!is_resource($proc)) continue;

                fwrite($pipes[0], $text);
                fclose($pipes[0]);
                $output = stream_get_contents($pipes[1]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($proc);

                // Parse aspell output for misspelled words
                foreach (explode("\n", $output) as $line) {
                    if (preg_match('/^& (\S+)/', $line, $m)) {
                        $allErrors[] = ['field' => $field, 'word' => $m[1]];
                    }
                }
            }

            if (!empty($allErrors)) {
                // Store spellcheck results as validation warnings
                $words = array_column(array_slice($allErrors, 0, 10), 'word');
                DB::table('ingest_validation')->insert([
                    'session_id' => $session->id,
                    'row_number' => $row->row_number,
                    'severity' => 'warning',
                    'field_name' => 'spellcheck',
                    'message' => 'Possible misspellings: ' . implode(', ', $words),
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
            }
        }
    }

    protected function runFormatIdentification(int $jobId, object $session): void
    {
        $pluginDir = \sfConfig::get('sf_plugins_dir') . '/ahgPreservationPlugin';
        $serviceFile = $pluginDir . '/lib/PreservationService.php';
        if (!file_exists($serviceFile)) {
            return;
        }
        require_once $serviceFile;

        if (!class_exists('PreservationService')) {
            return;
        }

        $svc = new \PreservationService();
        if (!$svc->isSiegfriedAvailable()) {
            return;
        }

        $rows = DB::table('ingest_row')
            ->where('session_id', $session->id)
            ->whereNotNull('created_do_id')
            ->get();

        foreach ($rows as $row) {
            try {
                $svc->identifyFormat($row->created_do_id, true);
            } catch (\Throwable $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                // Non-fatal
            }
        }
    }

    protected function runFaceDetection(int $jobId, object $session): void
    {
        $pluginDir = \sfConfig::get('sf_plugins_dir') . '/ahgAIPlugin';
        $serviceFile = $pluginDir . '/lib/Services/ahgFaceDetectionService.php';
        if (!file_exists($serviceFile)) {
            return;
        }
        require_once $serviceFile;

        if (!class_exists('ahgFaceDetectionService')) {
            return;
        }

        $svc = new \ahgFaceDetectionService();

        $rows = DB::table('ingest_row')
            ->where('session_id', $session->id)
            ->whereNotNull('created_do_id')
            ->get();
        $rows = $this->aiAllowedRows($rows);

        foreach ($rows as $row) {
            if (empty($row->digital_object_path) || !$row->digital_object_matched || !file_exists($row->digital_object_path)) {
                continue;
            }

            $mime = mime_content_type($row->digital_object_path);
            if (strpos($mime, 'image/') !== 0) {
                continue;
            }

            try {
                $faces = $svc->detectFaces($row->digital_object_path);
                if (!empty($faces)) {
                    $matched = $svc->matchToAuthorities($faces, $row->digital_object_path);
                    if (!empty($matched)) {
                        $svc->linkFacesToInformationObject($matched, $row->created_atom_id);
                    }
                }
            } catch (\Throwable $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                // Non-fatal
            }
        }
    }

    protected function runTranslation(int $jobId, object $session): void
    {
        $pluginDir = \sfConfig::get('sf_plugins_dir') . '/ahgAIPlugin';
        $serviceFile = $pluginDir . '/lib/Services/JobQueueService.php';
        if (!file_exists($serviceFile)) {
            return;
        }
        require_once $serviceFile;

        $targetLang = $session->process_translate_lang ?: 'af';

        // Read source language from settings, default to 'en'
        $sourceLang = 'en';
        try {
            $val = \AtomExtensions\Services\AhgSettingsService::get('ingest_translate_from');
            if (!empty($val)) {
                $sourceLang = $val;
            }
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);}

        $rows = DB::table('ingest_row')
            ->where('session_id', $session->id)
            ->whereNotNull('created_atom_id')
            ->get();
        $rows = $this->aiAllowedRows($rows);

        foreach ($rows as $row) {
            $enriched = json_decode($row->enriched_data, true) ?: [];
            $title = $enriched['title'] ?? '';
            $scope = $enriched['scopeAndContent'] ?? '';

            if (empty(trim($title)) && empty(trim($scope))) {
                continue;
            }

            // Use Python Argos Translate via CLI
            $fieldsToTranslate = [
                'title' => $title,
                'scope_and_content' => $scope,
            ];

            foreach ($fieldsToTranslate as $dbField => $text) {
                if (empty(trim($text))) continue;

                $escaped = escapeshellarg($text);
                $escapedLang = escapeshellarg($targetLang);
                $escapedSrc = escapeshellarg($sourceLang);
                $cmd = "python3 -c \"
import sys
try:
    from argostranslate import translate
    t = translate.get_translation_from_codes(sys.argv[3], sys.argv[2])
    if t: print(t.translate(sys.argv[1]))
    else: print('')
except: print('')
\" {$escaped} {$escapedLang} {$escapedSrc} 2>/dev/null";

                $translated = trim(shell_exec($cmd) ?? '');
                if (!empty($translated) && $translated !== $text) {
                    // Store as i18n record for target culture
                    try {
                        DB::table('information_object_i18n')->updateOrInsert(
                            ['id' => $row->created_atom_id, 'culture' => $targetLang],
                            [$dbField => $translated]
                        );
                    } catch (\Throwable $e) {
                        \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                        // Non-fatal
                    }
                }
            }
        }
    }

    // ─── Audit Trail ────────────────────────────────────────────────────

    protected function logAudit(string $action, array $data): void
    {
        try {
            if (DB::getSchemaBuilder()->hasTable('audit_trail')) {
                DB::table('audit_trail')->insert([
                    'user_id' => $data['user_id'] ?? null,
                    'action' => $action,
                    'entity_type' => 'ingest_session',
                    'entity_id' => $data['session_id'] ?? null,
                    'details' => json_encode($data),
                    'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
            }
        } catch (\Throwable $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // Audit trail table may not exist
        }
    }
}
