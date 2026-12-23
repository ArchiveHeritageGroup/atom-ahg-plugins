<?php

namespace AhgIngestPlugin\Services;

use Illuminate\Database\Capsule\Manager as DB;

require_once __DIR__.'/HierarchyPlanner.php';

class IngestService
{
    /**
     * dcterms (and DC 1.1 elements) to the AtoM column each one is saved in. Follows
     * the OpenRiC draft crosswalk dcterms to RiC-O 1.1 (openric.org/crosswalks/dcterms-rico.html,
     * spec v0.64.0): a term is mapped where its RiC-O match is the property AtoM keeps for an
     * ISAD(G) element, and only to columns IngestCommitService writes. Left out on purpose:
     * publisher (DCMI's publisher is not AtoM's repository), contributor and the other terms with
     * no RiC-O match, type (a DCMI content type, not a level), language and the dates other than
     * creation, which the commit does not write. isPartOf builds the tree in a dcterms XML file.
     */
    public const DCTERMS_CROSSWALK = [
        'title' => 'title',
        'alternative' => 'alternateTitle',
        'identifier' => 'identifier',
        'creator' => 'creators',
        'subject' => 'subjectAccessPoints',
        'description' => 'scopeAndContent',
        'abstract' => 'scopeAndContent',
        'date' => 'creationDates',
        'created' => 'creationDates',
        'extent' => 'extentAndMedium',
        'format' => 'extentAndMedium',
        'medium' => 'extentAndMedium',
        'relation' => 'relatedUnitsOfDescription',
        'coverage' => 'placeAccessPoints',
        'spatial' => 'placeAccessPoints',
        'accessRights' => 'accessConditions',
        'rights' => 'reproductionConditions',
        'provenance' => 'archivalHistory',
        'accrualMethod' => 'accruals',
        'accrualPeriodicity' => 'accruals',
        'accrualPolicy' => 'accruals',
        'conformsTo' => 'rules',
    ];

    /** Columns that hold several values, joined with | as in an AtoM CSV; text columns join with a new line. */
    private const DCTERMS_MULTI = ['creators', 'subjectAccessPoints', 'placeAccessPoints', 'creationDates'];

    /** The crosswalk column for a header such as dcterms:title, dc.title or http://purl.org/dc/terms/title. */
    public static function dctermsColumn(string $header): ?string
    {
        if (!preg_match('~^(?:dcterms|dct|dc)[:._](\w+)$|^https?://purl\.org/dc/(?:terms|elements/1\.1)/(\w+)$~i', trim($header), $m)) {
            return null;
        }
        $term = strtolower($m[1] ?: $m[2]);
        foreach (self::DCTERMS_CROSSWALK as $k => $col) {
            if (strtolower($k) === $term) {
                return $col;
            }
        }

        return null;
    }
    /**
     * Private working storage: uploaded files, job logs, manifests and the
     * default SIP/AIP/DIP folders.
     *
     * Not under uploads/: the AtoM checkout is the web root, so anything there
     * downloads without signing in. /var/lib because php-fpm's
     * ProtectSystem=full mounts /usr read-only. Named after the instance so two
     * AtoMs on one host do not share a store. Override with ingest_work_dir.
     * ahgSharePointPlugin's SharePointWorkDir applies the same rule.
     */
    /**
     * Values for a CSV download: text a spreadsheet would run as a formula
     * (starting with = + - @ or a tab or CR) gets a leading apostrophe (audit, Dec 2026).
     */
    public static function csvSafe(array $values): array
    {
        return array_map(static function ($v) {
            return (is_string($v) && '' !== $v && !is_numeric($v) && false !== strpos("=+-@\t\r", $v[0])) ? "'".$v : $v;
        }, $values);
    }

    public static function workDir(string $sub = ''): string
    {
        $base = class_exists(\AtomExtensions\Services\AhgSettingsService::class)
            ? trim((string) \AtomExtensions\Services\AhgSettingsService::get('ingest_work_dir', ''))
            : '';
        if ('' === $base) {
            $base = '/var/lib/ahg-ingest/'.basename(rtrim((string) \sfConfig::get('sf_root_dir'), '/'));
        }
        $dir = rtrim($base, '/').('' !== $sub ? '/'.$sub : '');
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot create the ingest work folder {$dir}. Create it, owned by www-data.");
        }

        return $dir;
    }

    /**
     * Delete ingest working files older than the retention period
     * (ingest_work_retention_days, default 30; catalog #319).
     *
     * Covers session upload folders (named by session id), job logs and
     * manifests. SIP, AIP and DIP packages are outputs, not working files, and
     * are never touched; neither is anything else in the folder. A session
     * folder goes only when nothing in it has changed for the whole period and
     * the session has no queued or running job.
     *
     * @return array{sessions:int, logs:int, manifests:int, deleted:string[]}
     */
    public static function cleanupWorkFiles(?int $days = null, bool $dryRun = false): array
    {
        if (null === $days) {
            $days = (int) \AtomExtensions\Services\AhgSettingsService::get('ingest_work_retention_days', '30');
        }
        $days = max(1, $days);
        $cutoff = time() - $days * 86400;
        $base = self::workDir();
        $done = ['sessions' => 0, 'logs' => 0, 'manifests' => 0, 'deleted' => []];

        $busy = DB::table('ingest_job')->whereIn('status', ['queued', 'running'])->get(['id', 'session_id']);
        $busySessions = $busy->pluck('session_id')->map('intval')->all();
        $busyJobs = $busy->pluck('id')->map('intval')->all();

        foreach (glob($base.'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $id = basename($dir);
            if (!ctype_digit($id) || in_array((int) $id, $busySessions, true) || self::newestMtime($dir) >= $cutoff) {
                continue;
            }
            $done['deleted'][] = $dir;
            ++$done['sessions'];
            if (!$dryRun) {
                self::removeTree($dir);
            }
        }

        foreach (glob($base.'/job_*.log') ?: [] as $file) {
            if (preg_match('/job_(\d+)/', basename($file), $m) && in_array((int) $m[1], $busyJobs, true)) {
                continue;
            }
            if (filemtime($file) < $cutoff) {
                $done['deleted'][] = $file;
                ++$done['logs'];
                if (!$dryRun) {
                    @unlink($file);
                }
            }
        }

        foreach (glob($base.'/manifests/*') ?: [] as $file) {
            if (is_file($file) && filemtime($file) < $cutoff) {
                $done['deleted'][] = $file;
                ++$done['manifests'];
                if (!$dryRun) {
                    @unlink($file);
                }
            }
        }

        return $done;
    }

    private static function newestMtime(string $dir): int
    {
        $newest = (int) filemtime($dir);
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $newest = max($newest, (int) $f->getMTime());
        }

        return $newest;
    }

    private static function removeTree(string $dir): void
    {
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            // Never follow a link out of the work folder.
            $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }

    // ─── AtoM CSV Field Definitions ─────────────────────────────────────

    /**
     * Standard columns accepted by AtoM CSV import, per standard.
     */
    /**
     * Columns a gallery ingest fills on the gallery record (whatever the
     * standard), besides the common ones. The commit writes them to the
     * gallery fields the gallery view and edit form read.
     */
    public const GALLERY_FIELDS = [
        'workType', 'measurements', 'materialsTechniques', 'stylePeriod',
        'culturalContext', 'inscriptions', 'creditLine',
    ];

    public static function getTargetFields(string $standard = 'isadg', ?string $sector = null): array
    {
        $common = [
            'legacyId', 'parentId', 'qubitParentSlug', 'identifier',
            'title', 'levelOfDescription', 'extentAndMedium',
            'repository', 'archivalHistory', 'acquisition',
            'scopeAndContent', 'appraisal', 'accruals',
            'arrangement', 'accessConditions', 'reproductionConditions',
            'physicalCharacteristics', 'findingAids', 'relatedUnitsOfDescription',
            'locationOfOriginals', 'locationOfCopies', 'rules',
            'descriptionIdentifier', 'descriptionStatus', 'publicationStatus',
            'levelOfDetail', 'revisionHistory', 'sources',
            'culture', 'alternateTitle',
            'digitalObjectPath', 'digitalObjectURI', 'digitalObjectChecksum',
            'subjectAccessPoints', 'placeAccessPoints', 'nameAccessPoints',
            'genreAccessPoints', 'creators', 'creatorDates',
            'creatorDatesStart', 'creatorDatesEnd', 'creatorDateNotes',
            'creationDates', 'creationDatesStart', 'creationDatesEnd',
            'eventActors', 'eventTypes', 'eventDates',
            'eventStartDates', 'eventEndDates', 'eventPlaces',
            'physicalObjectName', 'physicalObjectLocation', 'physicalObjectType',
            'accessionNumber', 'copyrightStatus', 'copyrightExpires', 'copyrightHolder',
        ];

        $extras = [];

        if ($standard === 'rad') {
            $extras = [
                'radOtherTitleInformation', 'radTitleStatementOfResponsibility',
                'radStatementOfProjection', 'radStatementOfCoordinates',
                'radEdition', 'radStatementOfScaleCartographic',
            ];
        } elseif ($standard === 'dacs') {
            $extras = [
                'unitDates', 'unitDateActuated',
            ];
        } elseif ($standard === 'dc') {
            $extras = [
                'type', 'format', 'language', 'relation', 'coverage',
                'contributor', 'publisher', 'rights', 'date',
            ];
        } elseif ($standard === 'spectrum') {
            $extras = [
                'objectNumber', 'objectName', 'objectType',
                'materialComponent', 'technique', 'dimension',
                'inscription', 'condition', 'completeness',
            ];
        } elseif ($standard === 'cco') {
            $extras = self::GALLERY_FIELDS;
        } elseif ($standard === 'mods') {
            $extras = [
                'genre', 'typeOfResource', 'abstract', 'tableOfContents',
                'originInfoPublisher', 'originInfoPlace', 'originInfoDateIssued',
                'issuance', 'frequency', 'classification', 'note',
            ];
        }

        if ('gallery' === $sector) {
            $extras = array_values(array_unique(array_merge($extras, self::GALLERY_FIELDS)));
        }

        return array_merge($common, $extras);
    }

    /**
     * Column names a gallery sheet commonly uses (lower case, and with spaces,
     * hyphens and underscores removed). The artist and date go to AtoM's event
     * columns so they make one creation event together.
     */
    protected static function getGalleryAliases(): array
    {
        return [
            'artist' => 'eventActors', 'artists' => 'eventActors', 'creator' => 'eventActors', 'maker' => 'eventActors',
            'date' => 'eventDates', 'dates' => 'eventDates', 'creationdate' => 'eventDates', 'datecreated' => 'eventDates', 'year' => 'eventDates',
            'medium' => 'materialsTechniques', 'material' => 'materialsTechniques', 'materials' => 'materialsTechniques',
            'dimensions' => 'measurements', 'dimension' => 'measurements', 'size' => 'measurements',
            'objectnumber' => 'identifier', 'objectno' => 'identifier', 'workid' => 'identifier',
            'worktype' => 'workType', 'objecttype' => 'workType', 'type' => 'workType',
            'style' => 'stylePeriod', 'period' => 'stylePeriod', 'styleperiod' => 'stylePeriod', 'movement' => 'stylePeriod',
            'inscription' => 'inscriptions', 'signature' => 'inscriptions',
            'creditline' => 'creditLine',
        ];
    }

    /**
     * Target fields for accession CSV ingest (mirrors base AtoM csvAccessionImportTask).
     */
    public static function getAccessionTargetFields(): array
    {
        return [
            // Core accession fields
            'accessionNumber', 'title', 'acquisitionDate', 'sourceOfAcquisition',
            'locationInformation', 'receivedExtentUnits', 'scopeAndContent',
            'appraisal', 'archivalHistory', 'processingNotes',
            'culture',

            // Taxonomy-controlled fields
            'acquisitionType', 'resourceType', 'processingStatus', 'processingPriority',

            // Donor fields
            'donorName', 'donorStreetAddress', 'donorCity', 'donorRegion',
            'donorCountry', 'donorPostalCode', 'donorTelephone', 'donorFax',
            'donorEmail', 'donorContactPerson', 'donorNote',

            // Event fields (pipe-delimited multiples)
            'accessionEventTypes', 'accessionEventDates', 'accessionEventAgents', 'accessionEventNotes',

            // Physical objects
            'physicalObjectName', 'physicalObjectLocation', 'physicalObjectType',

            // Alternative identifiers (pipe-delimited multiples)
            'alternativeIdentifiers', 'alternativeIdentifierTypes', 'alternativeIdentifierNotes',

            // Extended fields (ahgAccessionManagePlugin)
            'intakeNotes', 'intakePriority', 'containerType', 'containerLabel',
            'containerBarcode', 'containerQuantity',

            // Digital object
            'digitalObjectPath', 'digitalObjectURI',

            // Linkage
            'qubitParentSlug',
        ];
    }

    /**
     * Required fields for accession ingest.
     */
    public static function getAccessionRequiredFields(): array
    {
        return ['title', 'accessionNumber'];
    }

    /**
     * Required fields per standard (ISAD(G) 2.1 numbering, Spectrum, CCO, DC, MODS).
     */
    public static function getRequiredFields(string $standard = 'isadg'): array
    {
        switch ($standard) {
            case 'isadg':
                // ISAD(G) 2nd ed mandatory elements: 3.1.1, 3.1.2, 3.1.3, 3.1.4, 3.1.5
                return ['identifier', 'title', 'creationDatesStart', 'levelOfDescription', 'extentAndMedium'];

            case 'rad':
                // RAD mandatory: title proper, dates, level, extent
                return ['title', 'creationDatesStart', 'levelOfDescription', 'extentAndMedium'];

            case 'dacs':
                // DACS required: reference code, title, date, extent, creator
                return ['identifier', 'title', 'creationDatesStart', 'levelOfDescription', 'extentAndMedium'];

            case 'dc':
                // Dublin Core: only title is truly required
                return ['title'];

            case 'mods':
                // MODS: title and typeOfResource
                return ['title', 'typeOfResource'];

            case 'spectrum':
                // Spectrum 5.1: Object number + object name mandatory for Object Entry
                return ['objectNumber', 'objectName', 'title', 'levelOfDescription'];

            case 'cco':
                // CCO: work type + title + creator mandatory
                return ['title', 'workType'];

            default:
                return ['title', 'levelOfDescription'];
        }
    }

    /**
     * Controlled vocabularies for validated fields per standard.
     */
    public static function getControlledVocabularies(string $standard = 'isadg'): array
    {
        $vocabularies = [];

        // Level of description - common across archival standards
        $vocabularies['levelOfDescription'] = [
            'label' => 'ISAD(G) Levels',
            'values' => ['Fonds', 'Subfonds', 'Collection', 'Series', 'Subseries', 'File', 'Item', 'Part'],
        ];

        $vocabularies['publicationStatus'] = [
            'label' => 'Publication Status',
            'values' => ['Draft', 'Published'],
        ];

        $vocabularies['copyrightStatus'] = [
            'label' => 'Copyright Status',
            'values' => ['Under copyright', 'Public domain', 'Unknown'],
        ];

        // ── Spectrum / Museum ──
        if ($standard === 'spectrum') {
            // AAT Object Names (common museum object types from Getty AAT)
            $vocabularies['objectName'] = [
                'label' => 'AAT Object Names',
                'values' => [
                    // Furnishings
                    'basket', 'bowl', 'box', 'cabinet', 'carpet', 'chair', 'chest', 'clock',
                    'cup', 'desk', 'dish', 'figurine', 'jar', 'jug', 'lamp', 'mirror',
                    'plate', 'pot', 'rug', 'table', 'tapestry', 'urn', 'vase',
                    // Tools & Equipment
                    'ax', 'bell', 'blade', 'coin', 'die (tool)', 'key', 'knife', 'medal',
                    'needle', 'ring', 'seal (tool)', 'spindle', 'stamp', 'sword', 'tool', 'weight',
                    // Costume & Adornment
                    'bracelet', 'brooch', 'buckle', 'button', 'crown', 'earring', 'hat',
                    'helmet', 'necklace', 'pendant', 'pin',
                    // Documents & Visual Works
                    'book', 'codex', 'document', 'drawing', 'engraving', 'etching', 'icon',
                    'illumination', 'lithograph', 'manuscript', 'map', 'mosaic', 'mural',
                    'painting', 'photograph', 'poster', 'print', 'scroll', 'watercolor',
                    // Sculpture
                    'bust', 'carving', 'mask', 'model', 'plaque', 'relief', 'sculpture', 'statue', 'stele',
                    // Architecture
                    'architectural element', 'brick', 'capital', 'column', 'frieze', 'tile',
                    // Natural Specimens
                    'fossil', 'mineral', 'rock', 'shell', 'specimen',
                ],
            ];

            $vocabularies['objectType'] = [
                'label' => 'AAT Object Types',
                'values' => [
                    'archaeological object', 'art object', 'ceremonial object', 'costume',
                    'decorative art', 'document', 'ethnographic object', 'furniture',
                    'industrial object', 'military object', 'musical instrument',
                    'natural history specimen', 'numismatic object', 'personal effect',
                    'photographic material', 'scientific instrument', 'textile', 'tool',
                    'toy', 'transport', 'weapon',
                ],
            ];

            $vocabularies['condition'] = [
                'label' => 'Condition Assessment',
                'values' => ['Good', 'Fair', 'Poor', 'Damaged', 'Fragile', 'Deteriorating', 'Unexamined'],
            ];

            $vocabularies['completeness'] = [
                'label' => 'Completeness',
                'values' => ['Complete', 'Incomplete', 'Fragmentary', 'Fragment'],
            ];
        }

        // ── CCO / Gallery ──
        if ($standard === 'cco') {
            // AAT Work Types (visual resources)
            $vocabularies['workType'] = [
                'label' => 'AAT Work Types',
                'values' => [
                    // Paintings
                    'painting', 'oil painting', 'watercolor painting', 'acrylic painting',
                    'tempera painting', 'fresco', 'mural', 'miniature painting',
                    // Prints
                    'print', 'engraving', 'etching', 'lithograph', 'woodcut', 'screenprint',
                    'aquatint', 'mezzotint', 'linocut', 'monotype',
                    // Drawings
                    'drawing', 'charcoal drawing', 'ink drawing', 'pastel', 'sketch',
                    'pencil drawing', 'pen and ink drawing',
                    // Sculpture
                    'sculpture', 'relief', 'bust', 'statue', 'figurine', 'installation',
                    'assemblage', 'mobile', 'carving', 'casting',
                    // Photography
                    'photograph', 'daguerreotype', 'albumen print', 'gelatin silver print',
                    'chromogenic print', 'digital photograph', 'photogram', 'tintype',
                    // Mixed/Other
                    'collage', 'mosaic', 'textile', 'tapestry', 'ceramic', 'pottery',
                    'glass', 'jewelry', 'metalwork', 'mixed media', 'video art',
                    'digital art', 'performance art', 'conceptual art',
                ],
            ];

            $vocabularies['stylePeriod'] = [
                'label' => 'AAT Style/Period',
                'values' => [
                    'Abstract', 'Abstract Expressionist', 'Art Deco', 'Art Nouveau',
                    'Baroque', 'Byzantine', 'Classical', 'Contemporary',
                    'Cubist', 'Dada', 'Early Modern', 'Expressionist',
                    'Gothic', 'Impressionist', 'Medieval', 'Minimalist',
                    'Modern', 'Neoclassical', 'Pop Art', 'Post-Impressionist',
                    'Post-Modern', 'Pre-Raphaelite', 'Realist', 'Renaissance',
                    'Rococo', 'Romantic', 'Surrealist',
                ],
            ];
        }

        // ── Dublin Core / DAM ──
        if ($standard === 'dc') {
            $vocabularies['type'] = [
                'label' => 'DCMI Type Vocabulary',
                'values' => [
                    'Collection', 'Dataset', 'Event', 'Image', 'InteractiveResource',
                    'MovingImage', 'PhysicalObject', 'Service', 'Software',
                    'Sound', 'StillImage', 'Text',
                ],
            ];
        }

        // ── MODS / Library ──
        if ($standard === 'mods') {
            $vocabularies['typeOfResource'] = [
                'label' => 'MODS Resource Types',
                'values' => [
                    'text', 'cartographic', 'notated music', 'sound recording',
                    'sound recording-musical', 'sound recording-nonmusical',
                    'still image', 'moving image', 'three dimensional object',
                    'software, multimedia', 'mixed material',
                ],
            ];

            $vocabularies['issuance'] = [
                'label' => 'MODS Issuance',
                'values' => ['monographic', 'continuing', 'serial', 'integrating resource'],
            ];
        }

        // ── Accession ──
        if ($standard === 'accession') {
            $vocabularies['acquisitionType'] = [
                'label' => 'Acquisition Type',
                'values' => self::getTaxonomyTerms('Acquisition type'),
            ];
            $vocabularies['resourceType'] = [
                'label' => 'Resource Type',
                'values' => self::getTaxonomyTerms('Resource type'),
            ];
            $vocabularies['processingStatus'] = [
                'label' => 'Processing Status',
                'values' => self::getTaxonomyTerms('Processing status'),
            ];
            $vocabularies['processingPriority'] = [
                'label' => 'Processing Priority',
                'values' => self::getTaxonomyTerms('Processing priority'),
            ];
            $vocabularies['intakePriority'] = [
                'label' => 'Intake Priority',
                'values' => ['High', 'Medium', 'Low', 'Urgent'],
            ];
        }

        return $vocabularies;
    }

    /**
     * Fetch term names from an AtoM taxonomy by taxonomy name.
     */
    protected static function getTaxonomyTerms(string $taxonomyName): array
    {
        try {
            $taxonomy = DB::table('taxonomy')
                ->join('taxonomy_i18n', 'taxonomy.id', '=', 'taxonomy_i18n.id')
                ->where('taxonomy_i18n.name', $taxonomyName)
                ->first();

            if (!$taxonomy) {
                return [];
            }

            return DB::table('term')
                ->join('term_i18n', 'term.id', '=', 'term_i18n.id')
                ->where('term.taxonomy_id', $taxonomy->id)
                ->whereNotNull('term_i18n.name')
                ->pluck('term_i18n.name')
                ->toArray();
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Grouped field definitions for directory-import metadata entry.
     * Fields include: label, type, help, required, vocabulary (key in getControlledVocabularies).
     */
    public static function getMetadataFieldGroups(string $standard = 'isadg'): array
    {
        $req = self::getRequiredFields($standard);
        $r = function (string $field) use ($req) { return in_array($field, $req); };

        // ── ISAD(G) - default archival standard ──
        if ($standard === 'isadg' || $standard === 'rad' || $standard === 'dacs') {
            $groups = [
                'identity' => [
                    'label' => 'Identity Area (ISAD 3.1)',
                    'fields' => [
                        'identifier'          => ['label' => 'Reference Code / Identifier (3.1.1)', 'type' => 'text', 'required' => $r('identifier'),
                            'help' => 'Add counter suffix: enable below'],
                        'title'               => ['label' => 'Title (3.1.2)', 'type' => 'text', 'required' => true,
                            'help' => 'Prepended to auto-generated filename titles'],
                        'levelOfDescription'  => ['label' => 'Level of Description (3.1.4)', 'type' => 'select', 'required' => $r('levelOfDescription'),
                            'vocabulary' => 'levelOfDescription'],
                        'alternateTitle'      => ['label' => 'Alternate Title', 'type' => 'text'],
                        'extentAndMedium'     => ['label' => 'Extent and Medium (3.1.5)', 'type' => 'text', 'required' => $r('extentAndMedium')],
                        'creationDatesStart'  => ['label' => 'Date Start (3.1.3)', 'type' => 'text', 'required' => $r('creationDatesStart'),
                            'help' => 'YYYY-MM-DD or YYYY'],
                        'creationDatesEnd'    => ['label' => 'Date End', 'type' => 'text', 'help' => 'YYYY-MM-DD or YYYY'],
                    ],
                ],
                'context' => [
                    'label' => 'Context Area (ISAD 3.2)',
                    'fields' => [
                        'archivalHistory' => ['label' => 'Archival History (3.2.3)', 'type' => 'textarea'],
                        'acquisition'     => ['label' => 'Immediate Source of Acquisition (3.2.4)', 'type' => 'textarea'],
                        'creators'        => ['label' => 'Creator(s) (3.2.1)', 'type' => 'text', 'help' => 'Pipe-separated: creator1|creator2'],
                    ],
                ],
                'content' => [
                    'label' => 'Content & Structure Area (ISAD 3.3)',
                    'fields' => [
                        'scopeAndContent'         => ['label' => 'Scope and Content (3.3.1)', 'type' => 'textarea'],
                        'appraisal'               => ['label' => 'Appraisal (3.3.2)', 'type' => 'textarea'],
                        'accruals'                => ['label' => 'Accruals (3.3.3)', 'type' => 'text'],
                        'arrangement'             => ['label' => 'System of Arrangement (3.3.4)', 'type' => 'textarea'],
                        'physicalCharacteristics' => ['label' => 'Physical Characteristics', 'type' => 'text'],
                    ],
                ],
                'access' => [
                    'label' => 'Conditions of Access & Use (ISAD 3.4)',
                    'fields' => [
                        'accessConditions'       => ['label' => 'Conditions of Access (3.4.1)', 'type' => 'text'],
                        'reproductionConditions' => ['label' => 'Conditions of Reproduction (3.4.2)', 'type' => 'text'],
                        'findingAids'            => ['label' => 'Finding Aids (3.4.5)', 'type' => 'text'],
                    ],
                ],
                'allied' => [
                    'label' => 'Allied Materials (ISAD 3.5)',
                    'fields' => [
                        'locationOfOriginals'       => ['label' => 'Location of Originals (3.5.1)', 'type' => 'text'],
                        'locationOfCopies'          => ['label' => 'Location of Copies (3.5.2)', 'type' => 'text'],
                        'relatedUnitsOfDescription' => ['label' => 'Related Units (3.5.3)', 'type' => 'textarea'],
                    ],
                ],
                'accesspoints' => [
                    'label' => 'Access Points',
                    'fields' => [
                        'subjectAccessPoints' => ['label' => 'Subject Access Points', 'type' => 'text', 'help' => 'Pipe-separated: term1|term2'],
                        'placeAccessPoints'   => ['label' => 'Place Access Points', 'type' => 'text', 'help' => 'Pipe-separated'],
                        'nameAccessPoints'    => ['label' => 'Name Access Points', 'type' => 'text', 'help' => 'Pipe-separated'],
                        'genreAccessPoints'   => ['label' => 'Genre Access Points', 'type' => 'text', 'help' => 'Pipe-separated'],
                    ],
                ],
                'rights' => [
                    'label' => 'Rights',
                    'fields' => [
                        'copyrightStatus'  => ['label' => 'Copyright Status', 'type' => 'select', 'vocabulary' => 'copyrightStatus'],
                        'copyrightHolder'  => ['label' => 'Copyright Holder', 'type' => 'text'],
                        'copyrightExpires' => ['label' => 'Copyright Expiry Date', 'type' => 'text'],
                    ],
                ],
                'control' => [
                    'label' => 'Description Control (ISAD 3.7)',
                    'fields' => [
                        'publicationStatus' => ['label' => 'Publication Status', 'type' => 'select', 'vocabulary' => 'publicationStatus'],
                        'culture'           => ['label' => 'Language (culture code)', 'type' => 'text', 'help' => 'e.g. en, fr, af'],
                    ],
                ],
            ];

            if ($standard === 'rad') {
                $groups['identity']['label'] = 'Identity Area (RAD 1)';
                $groups['identity']['fields']['radOtherTitleInformation'] = ['label' => 'Other Title Information', 'type' => 'text'];
                $groups['identity']['fields']['radTitleStatementOfResponsibility'] = ['label' => 'Statement of Responsibility', 'type' => 'text'];
                $groups['identity']['fields']['radEdition'] = ['label' => 'Edition Statement', 'type' => 'text'];
                $groups['content']['fields']['radStatementOfProjection'] = ['label' => 'Statement of Projection (Cartographic)', 'type' => 'text'];
                $groups['content']['fields']['radStatementOfCoordinates'] = ['label' => 'Statement of Coordinates (Cartographic)', 'type' => 'text'];
                $groups['content']['fields']['radStatementOfScaleCartographic'] = ['label' => 'Statement of Scale (Cartographic)', 'type' => 'text'];
            }

            if ($standard === 'dacs') {
                $groups['identity']['label'] = 'Identity Elements (DACS 2)';
                $groups['identity']['fields']['unitDates'] = ['label' => 'Unit Dates', 'type' => 'text'];
                $groups['identity']['fields']['unitDateActuated'] = ['label' => 'Unit Date Actuated', 'type' => 'text'];
            }

            return $groups;
        }

        // ── Dublin Core ──
        if ($standard === 'dc') {
            return [
                'core' => [
                    'label' => 'Core Elements',
                    'fields' => [
                        'title'              => ['label' => 'Title', 'type' => 'text', 'required' => true,
                            'help' => 'Prepended to auto-generated filename titles'],
                        'type'               => ['label' => 'Type (DCMI)', 'type' => 'select', 'vocabulary' => 'type'],
                        'format'             => ['label' => 'Format', 'type' => 'text', 'help' => 'MIME type e.g. image/jpeg'],
                        'language'           => ['label' => 'Language', 'type' => 'text', 'help' => 'ISO 639 code e.g. en'],
                        'date'               => ['label' => 'Date', 'type' => 'text'],
                        'coverage'           => ['label' => 'Coverage', 'type' => 'text'],
                        'levelOfDescription' => ['label' => 'Level of Description', 'type' => 'select', 'vocabulary' => 'levelOfDescription'],
                    ],
                ],
                'description' => [
                    'label' => 'Description',
                    'fields' => [
                        'scopeAndContent' => ['label' => 'Description', 'type' => 'textarea'],
                        'extentAndMedium' => ['label' => 'Extent', 'type' => 'text'],
                    ],
                ],
                'agents' => [
                    'label' => 'Agents',
                    'fields' => [
                        'creators'    => ['label' => 'Creator', 'type' => 'text', 'help' => 'Pipe-separated'],
                        'contributor' => ['label' => 'Contributor', 'type' => 'text'],
                        'publisher'   => ['label' => 'Publisher', 'type' => 'text'],
                    ],
                ],
                'rights_access' => [
                    'label' => 'Rights & Access',
                    'fields' => [
                        'rights'           => ['label' => 'Rights', 'type' => 'text'],
                        'relation'         => ['label' => 'Relation', 'type' => 'text'],
                        'accessConditions' => ['label' => 'Access Conditions', 'type' => 'text'],
                    ],
                ],
                'accesspoints' => [
                    'label' => 'Access Points',
                    'fields' => [
                        'subjectAccessPoints' => ['label' => 'Subject', 'type' => 'text', 'help' => 'Pipe-separated'],
                        'placeAccessPoints'   => ['label' => 'Spatial (Place)', 'type' => 'text', 'help' => 'Pipe-separated'],
                    ],
                ],
                'control' => [
                    'label' => 'Control',
                    'fields' => [
                        'publicationStatus' => ['label' => 'Publication Status', 'type' => 'select', 'vocabulary' => 'publicationStatus'],
                        'culture'           => ['label' => 'Culture Code', 'type' => 'text', 'help' => 'e.g. en, fr, af'],
                    ],
                ],
            ];
        }

        // ── Spectrum 5.1 (Museum) ──
        if ($standard === 'spectrum') {
            return [
                'identification' => [
                    'label' => 'Object Identification (Spectrum 4.1)',
                    'fields' => [
                        'objectNumber'       => ['label' => 'Object Number', 'type' => 'text', 'required' => true,
                            'help' => 'Add counter suffix: enable below'],
                        'objectName'         => ['label' => 'Object Name (AAT)', 'type' => 'select', 'required' => true,
                            'vocabulary' => 'objectName'],
                        'objectType'         => ['label' => 'Object Type (AAT)', 'type' => 'select',
                            'vocabulary' => 'objectType'],
                        'title'              => ['label' => 'Title', 'type' => 'text', 'required' => true,
                            'help' => 'Prepended to auto-generated filename titles'],
                        'levelOfDescription' => ['label' => 'Level of Description', 'type' => 'select', 'required' => true,
                            'vocabulary' => 'levelOfDescription'],
                    ],
                ],
                'description' => [
                    'label' => 'Object Description (Spectrum 8)',
                    'fields' => [
                        'scopeAndContent'    => ['label' => 'Description / Content', 'type' => 'textarea'],
                        'materialComponent'  => ['label' => 'Material / Component', 'type' => 'text'],
                        'technique'          => ['label' => 'Technique', 'type' => 'text'],
                        'dimension'          => ['label' => 'Dimensions', 'type' => 'text'],
                        'inscription'        => ['label' => 'Inscription', 'type' => 'text'],
                        'extentAndMedium'    => ['label' => 'Extent and Medium', 'type' => 'text'],
                        'physicalCharacteristics' => ['label' => 'Physical Characteristics', 'type' => 'text'],
                    ],
                ],
                'condition' => [
                    'label' => 'Condition (Spectrum 4.2)',
                    'fields' => [
                        'condition'    => ['label' => 'Condition', 'type' => 'select', 'vocabulary' => 'condition'],
                        'completeness' => ['label' => 'Completeness', 'type' => 'select', 'vocabulary' => 'completeness'],
                    ],
                ],
                'history' => [
                    'label' => 'History & Context',
                    'fields' => [
                        'archivalHistory'    => ['label' => 'Ownership History', 'type' => 'textarea'],
                        'acquisition'        => ['label' => 'Acquisition', 'type' => 'textarea'],
                        'creators'           => ['label' => 'Maker / Creator', 'type' => 'text', 'help' => 'Pipe-separated'],
                        'creationDatesStart' => ['label' => 'Date Made (Start)', 'type' => 'text'],
                        'creationDatesEnd'   => ['label' => 'Date Made (End)', 'type' => 'text'],
                    ],
                ],
                'accesspoints' => [
                    'label' => 'Access Points',
                    'fields' => [
                        'subjectAccessPoints' => ['label' => 'Subject', 'type' => 'text', 'help' => 'Pipe-separated'],
                        'placeAccessPoints'   => ['label' => 'Place', 'type' => 'text', 'help' => 'Pipe-separated'],
                        'genreAccessPoints'   => ['label' => 'Genre', 'type' => 'text', 'help' => 'Pipe-separated'],
                    ],
                ],
                'control' => [
                    'label' => 'Control',
                    'fields' => [
                        'publicationStatus' => ['label' => 'Publication Status', 'type' => 'select', 'vocabulary' => 'publicationStatus'],
                        'accessConditions'  => ['label' => 'Access Conditions', 'type' => 'text'],
                        'culture'           => ['label' => 'Culture Code', 'type' => 'text', 'help' => 'e.g. en, fr, af'],
                    ],
                ],
            ];
        }

        // ── CCO (Gallery / Visual Resources) ──
        if ($standard === 'cco') {
            return [
                'identification' => [
                    'label' => 'Work Identification (CCO 1)',
                    'fields' => [
                        'title'              => ['label' => 'Title', 'type' => 'text', 'required' => true,
                            'help' => 'Prepended to auto-generated filename titles'],
                        'workType'           => ['label' => 'Work Type (AAT)', 'type' => 'select', 'required' => true,
                            'vocabulary' => 'workType'],
                        'levelOfDescription' => ['label' => 'Level of Description', 'type' => 'select',
                            'vocabulary' => 'levelOfDescription'],
                        'identifier'         => ['label' => 'Identifier / Accession Number', 'type' => 'text'],
                    ],
                ],
                'description' => [
                    'label' => 'Physical Description (CCO 6)',
                    'fields' => [
                        'scopeAndContent'      => ['label' => 'Description', 'type' => 'textarea'],
                        'materialsTechniques'  => ['label' => 'Materials & Techniques (AAT)', 'type' => 'text'],
                        'measurements'         => ['label' => 'Measurements', 'type' => 'text'],
                        'extentAndMedium'      => ['label' => 'Extent and Medium', 'type' => 'text'],
                    ],
                ],
                'context' => [
                    'label' => 'Style & Context (CCO 3)',
                    'fields' => [
                        'stylePeriod'        => ['label' => 'Style / Period (AAT)', 'type' => 'select', 'vocabulary' => 'stylePeriod'],
                        'culturalContext'     => ['label' => 'Cultural Context', 'type' => 'text'],
                        'creators'           => ['label' => 'Artist / Creator', 'type' => 'text', 'help' => 'Pipe-separated'],
                        'creationDatesStart' => ['label' => 'Creation Date (Start)', 'type' => 'text'],
                        'creationDatesEnd'   => ['label' => 'Creation Date (End)', 'type' => 'text'],
                    ],
                ],
                'provenance' => [
                    'label' => 'Provenance & Rights',
                    'fields' => [
                        'archivalHistory'  => ['label' => 'Provenance', 'type' => 'textarea'],
                        'copyrightStatus'  => ['label' => 'Copyright Status', 'type' => 'select', 'vocabulary' => 'copyrightStatus'],
                        'copyrightHolder'  => ['label' => 'Copyright Holder', 'type' => 'text'],
                    ],
                ],
                'accesspoints' => [
                    'label' => 'Access Points',
                    'fields' => [
                        'subjectAccessPoints' => ['label' => 'Subject', 'type' => 'text', 'help' => 'Pipe-separated'],
                        'placeAccessPoints'   => ['label' => 'Place', 'type' => 'text', 'help' => 'Pipe-separated'],
                        'genreAccessPoints'   => ['label' => 'Genre', 'type' => 'text', 'help' => 'Pipe-separated'],
                    ],
                ],
                'control' => [
                    'label' => 'Control',
                    'fields' => [
                        'publicationStatus' => ['label' => 'Publication Status', 'type' => 'select', 'vocabulary' => 'publicationStatus'],
                        'culture'           => ['label' => 'Culture Code', 'type' => 'text', 'help' => 'e.g. en, fr, af'],
                    ],
                ],
            ];
        }

        // ── MODS (Library) ──
        if ($standard === 'mods') {
            return [
                'titleInfo' => [
                    'label' => 'Title Information',
                    'fields' => [
                        'title'              => ['label' => 'Title', 'type' => 'text', 'required' => true,
                            'help' => 'Prepended to auto-generated filename titles'],
                        'alternateTitle'     => ['label' => 'Alternative Title', 'type' => 'text'],
                        'identifier'         => ['label' => 'Identifier (ISBN, ISSN, etc.)', 'type' => 'text'],
                        'levelOfDescription' => ['label' => 'Level of Description', 'type' => 'select', 'vocabulary' => 'levelOfDescription'],
                        'typeOfResource'     => ['label' => 'Type of Resource', 'type' => 'select', 'required' => true,
                            'vocabulary' => 'typeOfResource'],
                        'genre'              => ['label' => 'Genre', 'type' => 'text'],
                    ],
                ],
                'originInfo' => [
                    'label' => 'Origin Information',
                    'fields' => [
                        'originInfoPublisher'   => ['label' => 'Publisher', 'type' => 'text'],
                        'originInfoPlace'       => ['label' => 'Place of Publication', 'type' => 'text'],
                        'originInfoDateIssued'  => ['label' => 'Date Issued', 'type' => 'text'],
                        'issuance'              => ['label' => 'Issuance', 'type' => 'select',
                            'options' => ['monographic', 'continuing', 'serial', 'integrating resource']],
                        'frequency'             => ['label' => 'Frequency', 'type' => 'text', 'help' => 'For serials: monthly, quarterly, etc.'],
                    ],
                ],
                'description' => [
                    'label' => 'Content Description',
                    'fields' => [
                        'abstract'          => ['label' => 'Abstract', 'type' => 'textarea'],
                        'scopeAndContent'   => ['label' => 'Scope and Content', 'type' => 'textarea'],
                        'tableOfContents'   => ['label' => 'Table of Contents', 'type' => 'textarea'],
                        'extentAndMedium'   => ['label' => 'Physical Description / Extent', 'type' => 'text'],
                        'note'              => ['label' => 'Note', 'type' => 'textarea'],
                    ],
                ],
                'agents' => [
                    'label' => 'Names & Agents',
                    'fields' => [
                        'creators'     => ['label' => 'Creator / Author', 'type' => 'text', 'help' => 'Pipe-separated'],
                        'nameAccessPoints' => ['label' => 'Name Access Points', 'type' => 'text', 'help' => 'Pipe-separated'],
                    ],
                ],
                'classification' => [
                    'label' => 'Classification & Access Points',
                    'fields' => [
                        'classification'      => ['label' => 'Classification (DDC, LCC)', 'type' => 'text'],
                        'subjectAccessPoints' => ['label' => 'Subject', 'type' => 'text', 'help' => 'Pipe-separated'],
                        'placeAccessPoints'   => ['label' => 'Geographic Subject', 'type' => 'text', 'help' => 'Pipe-separated'],
                        'genreAccessPoints'   => ['label' => 'Genre / Form', 'type' => 'text', 'help' => 'Pipe-separated'],
                    ],
                ],
                'access' => [
                    'label' => 'Access & Rights',
                    'fields' => [
                        'accessConditions'       => ['label' => 'Access Conditions', 'type' => 'text'],
                        'reproductionConditions' => ['label' => 'Use and Reproduction', 'type' => 'text'],
                        'copyrightStatus'        => ['label' => 'Copyright Status', 'type' => 'select',
                            'vocabulary' => 'copyrightStatus'],
                    ],
                ],
                'control' => [
                    'label' => 'Record Control',
                    'fields' => [
                        'publicationStatus' => ['label' => 'Publication Status', 'type' => 'select',
                            'vocabulary' => 'publicationStatus'],
                        'culture'           => ['label' => 'Language Code', 'type' => 'text', 'help' => 'e.g. en, fr, af'],
                    ],
                ],
            ];
        }

        // ── Accession ──
        if ($standard === 'accession') {
            return [
                'core' => [
                    'label' => 'Accession Core',
                    'fields' => [
                        'accessionNumber'     => ['label' => 'Accession Number', 'type' => 'text', 'required' => true,
                            'help' => 'Unique accession identifier'],
                        'title'               => ['label' => 'Title', 'type' => 'text', 'required' => true],
                        'acquisitionDate'     => ['label' => 'Acquisition Date', 'type' => 'text', 'help' => 'YYYY-MM-DD'],
                        'sourceOfAcquisition' => ['label' => 'Source of Acquisition', 'type' => 'textarea'],
                        'locationInformation' => ['label' => 'Location Information', 'type' => 'textarea'],
                        'receivedExtentUnits' => ['label' => 'Received Extent & Units', 'type' => 'text'],
                    ],
                ],
                'description' => [
                    'label' => 'Description',
                    'fields' => [
                        'scopeAndContent' => ['label' => 'Scope and Content', 'type' => 'textarea'],
                        'appraisal'       => ['label' => 'Appraisal, Destruction, Scheduling', 'type' => 'textarea'],
                        'archivalHistory' => ['label' => 'Archival History', 'type' => 'textarea'],
                        'processingNotes' => ['label' => 'Processing Notes', 'type' => 'textarea'],
                    ],
                ],
                'classification' => [
                    'label' => 'Classification',
                    'fields' => [
                        'acquisitionType'    => ['label' => 'Acquisition Type', 'type' => 'select',
                            'vocabulary' => 'acquisitionType', 'help' => 'e.g. Donation, Purchase, Transfer'],
                        'resourceType'       => ['label' => 'Resource Type', 'type' => 'select',
                            'vocabulary' => 'resourceType'],
                        'processingStatus'   => ['label' => 'Processing Status', 'type' => 'select',
                            'vocabulary' => 'processingStatus'],
                        'processingPriority' => ['label' => 'Processing Priority', 'type' => 'select',
                            'vocabulary' => 'processingPriority'],
                    ],
                ],
                'donor' => [
                    'label' => 'Donor Information',
                    'fields' => [
                        'donorName'          => ['label' => 'Donor Name', 'type' => 'text'],
                        'donorStreetAddress' => ['label' => 'Donor Address', 'type' => 'text'],
                        'donorCity'          => ['label' => 'Donor City', 'type' => 'text'],
                        'donorRegion'        => ['label' => 'Donor Region / Province', 'type' => 'text'],
                        'donorCountry'       => ['label' => 'Donor Country', 'type' => 'text'],
                        'donorPostalCode'    => ['label' => 'Donor Postal Code', 'type' => 'text'],
                        'donorTelephone'     => ['label' => 'Donor Telephone', 'type' => 'text'],
                        'donorEmail'         => ['label' => 'Donor Email', 'type' => 'text'],
                        'donorContactPerson' => ['label' => 'Donor Contact Person', 'type' => 'text'],
                        'donorNote'          => ['label' => 'Donor Note', 'type' => 'textarea'],
                    ],
                ],
                'extended' => [
                    'label' => 'Extended Fields',
                    'fields' => [
                        'intakeNotes'       => ['label' => 'Intake Notes', 'type' => 'textarea'],
                        'intakePriority'    => ['label' => 'Intake Priority', 'type' => 'select',
                            'vocabulary' => 'intakePriority'],
                        'containerType'     => ['label' => 'Container Type', 'type' => 'text'],
                        'containerLabel'    => ['label' => 'Container Label', 'type' => 'text'],
                        'containerBarcode'  => ['label' => 'Container Barcode', 'type' => 'text'],
                        'containerQuantity' => ['label' => 'Container Quantity', 'type' => 'text'],
                    ],
                ],
                'control' => [
                    'label' => 'Control',
                    'fields' => [
                        'culture' => ['label' => 'Language (culture code)', 'type' => 'text', 'help' => 'e.g. en, fr, af'],
                    ],
                ],
            ];
        }

        // Fallback: same as ISAD(G)
        return self::getMetadataFieldGroups('isadg');
    }

    // ─── Session Management ─────────────────────────────────────────────

    public function createSession(int $userId, array $config): int
    {
        return DB::table('ingest_session')->insertGetId([
            'user_id' => $userId,
            'title' => $config['title'] ?? null,
            'entity_type' => $config['entity_type'] ?? 'description',
            'sector' => $config['sector'] ?? 'archive',
            'standard' => $config['standard'] ?? 'isadg',
            'repository_id' => $config['repository_id'] ?? null,
            'parent_id' => $config['parent_id'] ?? null,
            'parent_placement' => $config['parent_placement'] ?? 'top_level',
            'new_parent_title' => $config['new_parent_title'] ?? null,
            'new_parent_level' => $config['new_parent_level'] ?? null,
            'output_create_records' => $config['output_create_records'] ?? 1,
            'output_generate_sip' => $config['output_generate_sip'] ?? 0,
            'output_generate_aip' => $config['output_generate_aip'] ?? 0,
            'output_generate_dip' => $config['output_generate_dip'] ?? 0,
            'output_sip_path' => $config['output_sip_path'] ?? null,
            'output_aip_path' => $config['output_aip_path'] ?? null,
            'output_dip_path' => $config['output_dip_path'] ?? null,
            'derivative_thumbnails' => $config['derivative_thumbnails'] ?? 1,
            'derivative_reference' => $config['derivative_reference'] ?? 1,
            'derivative_normalize_format' => $config['derivative_normalize_format'] ?? null,
            'security_classification_id' => $config['security_classification_id'] ?? null,
            'process_ner' => $config['process_ner'] ?? 0,
            'process_ocr' => $config['process_ocr'] ?? 0,
            'process_virus_scan' => $config['process_virus_scan'] ?? 1,
            'process_summarize' => $config['process_summarize'] ?? 0,
            'process_spellcheck' => $config['process_spellcheck'] ?? 0,
            'process_translate' => $config['process_translate'] ?? 0,
            'process_translate_lang' => $config['process_translate_lang'] ?? null,
            'process_format_id' => $config['process_format_id'] ?? 0,
            'process_face_detect' => $config['process_face_detect'] ?? 0,
            'status' => 'configure',
            'config' => json_encode($config),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function updateSession(int $id, array $data): void
    {
        $data['updated_at'] = date('Y-m-d H:i:s');
        DB::table('ingest_session')->where('id', $id)->update($data);
    }

    public function getSession(int $id): ?object
    {
        return DB::table('ingest_session')->where('id', $id)->first();
    }

    public function getSessions(int $userId, ?string $status = null): array
    {
        $q = DB::table('ingest_session')->where('user_id', $userId);
        if ($status) {
            $q->where('status', $status);
        }

        return $q->orderByDesc('updated_at')->get()->toArray();
    }

    public function updateSessionStatus(int $id, string $status): void
    {
        DB::table('ingest_session')->where('id', $id)->update([
            'status' => $status,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    // ─── File Handling ──────────────────────────────────────────────────

    public function processUpload(int $sessionId, array $fileInfo): int
    {
        // Excel workbooks are converted to a UTF-8 CSV and then follow the CSV
        // path unchanged (issue #208).
        if (($fileInfo['mime_type'] ?? '') !== 'directory') {
            require_once __DIR__ . '/XlsxConverter.php';
            if (XlsxConverter::isSpreadsheet((string) $fileInfo['original_name'])) {
                return $this->processSpreadsheetUpload($sessionId, $fileInfo);
            }
        }

        // Determine file type
        if (($fileInfo['mime_type'] ?? '') === 'directory') {
            $fileType = 'directory';
        } else {
            $ext = strtolower(pathinfo($fileInfo['original_name'], PATHINFO_EXTENSION));
            $typeMap = ['csv' => 'csv', 'zip' => 'zip', 'xml' => 'ead'];
            $fileType = $typeMap[$ext] ?? 'csv';

            // ONIX vs EAD: an XML file whose root is <ONIXMessage> is ONIX (#107).
            if ($fileType === 'ead' && !empty($fileInfo['stored_path']) && is_readable($fileInfo['stored_path'])) {
                $head = (string) file_get_contents($fileInfo['stored_path'], false, null, 0, 4096);
                if (stripos($head, '<ONIXMessage') !== false) {
                    $fileType = 'onix';
                } elseif (!preg_match('/<(\w+:)?ead[\s>]/i', $head)
                    && preg_match('~purl\.org/dc/(terms|elements/1\.1)/~', $head)) {
                    // Dublin Core records (dcterms, oai_dc, RDF/XML), read by the crosswalk.
                    $fileType = 'dcterms';
                }
            }
        }

        $fileId = DB::table('ingest_file')->insertGetId([
            'session_id' => $sessionId,
            'file_type' => $fileType,
            'original_name' => $fileInfo['original_name'],
            'stored_path' => $fileInfo['stored_path'],
            'file_size' => $fileInfo['file_size'] ?? 0,
            'mime_type' => $fileInfo['mime_type'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        // Auto-detect CSV format
        if ($fileType === 'csv') {
            $detection = $this->detectCsvFormat($fileInfo['stored_path']);
            DB::table('ingest_file')->where('id', $fileId)->update([
                'row_count' => $detection['row_count'],
                'delimiter' => $detection['delimiter'],
                'encoding' => $detection['encoding'],
                'headers' => json_encode($detection['headers']),
            ]);
        } elseif ($fileType === 'zip') {
            $extractDir = dirname($fileInfo['stored_path']) . '/extracted_' . $sessionId;
            $extracted = $this->extractZip($fileId, $extractDir);

            // A ZIP that carries its metadata CSV with the files (a common
            // bundle): register that CSV as the session's CSV, as a CSV upload
            // would be, and the files match its rows by filename. Without this
            // the Map step found no rows and the ingest could not go on.
            $csvs = array_values(array_filter($extracted, fn ($f) => preg_match('/\.csv$/i', $f['name'] ?? '')
                && !str_starts_with($f['name'], '._') && false === strpos($f['path'], '/__MACOSX/')));
            $hasCsv = DB::table('ingest_file')->where('session_id', $sessionId)->where('file_type', 'csv')->exists();
            if (1 === count($csvs) && !$hasCsv) {
                $csvId = DB::table('ingest_file')->insertGetId([
                    'session_id' => $sessionId,
                    'file_type' => 'csv',
                    'original_name' => $fileInfo['original_name'] . ' [' . $csvs[0]['name'] . ']',
                    'stored_path' => $csvs[0]['path'],
                    'file_size' => (int) @filesize($csvs[0]['path']),
                    'mime_type' => 'text/csv',
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
                $detection = $this->detectCsvFormat($csvs[0]['path']);
                DB::table('ingest_file')->where('id', $csvId)->update([
                    'row_count' => $detection['row_count'],
                    'delimiter' => $detection['delimiter'],
                    'encoding' => $detection['encoding'],
                    'headers' => json_encode($detection['headers']),
                ]);
            }
        } elseif ($fileType === 'directory') {
            // Count files in directory
            $fileCount = 0;
            if (is_dir($fileInfo['stored_path'])) {
                $iter = new \FilesystemIterator($fileInfo['stored_path'], \FilesystemIterator::SKIP_DOTS);
                foreach ($iter as $item) {
                    if ($item->isFile()) {
                        $fileCount++;
                    }
                }
            }
            DB::table('ingest_file')->where('id', $fileId)->update([
                'row_count' => $fileCount,
            ]);
        }

        return $fileId;
    }

    /**
     * Register an Excel workbook: keep the workbook as an 'xlsx' entry for
     * provenance and cleanup, convert the chosen worksheet ($fileInfo['sheet'],
     * index or name, default the first) to a CSV beside it, and register that
     * CSV as the session's 'csv' file. Returns the CSV entry's id. Throws when
     * the workbook or worksheet cannot be read.
     */
    public function processSpreadsheetUpload(int $sessionId, array $fileInfo): int
    {
        require_once __DIR__ . '/XlsxConverter.php';

        $source = $fileInfo['stored_path'];
        $csvPath = preg_replace('/\.[^.\/]+$/', '', $source) . '.csv';
        $result = XlsxConverter::toCsv($source, $csvPath, $fileInfo['sheet'] ?? 0);

        DB::table('ingest_file')->insert([
            'session_id' => $sessionId,
            'file_type' => 'xlsx',
            'original_name' => $fileInfo['original_name'],
            'stored_path' => $source,
            'file_size' => $fileInfo['file_size'] ?? 0,
            'mime_type' => $fileInfo['mime_type'] ?? null,
            'row_count' => $result['row_count'],
            'encoding' => 'UTF-8',
            'headers' => json_encode($result['headers'], JSON_UNESCAPED_UNICODE),
            'status' => 'converted',
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        $fileId = DB::table('ingest_file')->insertGetId([
            'session_id' => $sessionId,
            'file_type' => 'csv',
            'original_name' => $fileInfo['original_name'] . ' [' . $result['sheet'] . ']',
            'stored_path' => $csvPath,
            'file_size' => (int) @filesize($csvPath),
            'mime_type' => 'text/csv',
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        // The converter writes comma-separated UTF-8; do not guess either.
        $detection = $this->detectCsvFormat($csvPath, ',');
        DB::table('ingest_file')->where('id', $fileId)->update([
            'row_count' => $detection['row_count'],
            'delimiter' => ',',
            'encoding' => 'UTF-8',
            'headers' => json_encode($detection['headers'], JSON_UNESCAPED_UNICODE),
        ]);

        return $fileId;
    }

    /**
     * @param string|null $delimiter known delimiter; null to detect it
     */
    public function detectCsvFormat(string $filePath, ?string $delimiter = null): array
    {
        $result = [
            'delimiter' => ',',
            'encoding' => 'UTF-8',
            'headers' => [],
            'row_count' => 0,
            'sample_rows' => [],
        ];

        if (!file_exists($filePath)) {
            return $result;
        }

        // Normalise the stored file once, before anything reads it: rows were parsed
        // from the raw bytes, so a Latin-1 file failed to store (json_encode false)
        // and a UTF-8 byte-order mark became part of the first heading, which hid
        // legacyId and lost the hierarchy (audit, Dec 2026).
        $raw = (string) file_get_contents($filePath);
        $changed = false;
        if (0 === strncmp($raw, "\xEF\xBB\xBF", 3)) {
            $raw = substr($raw, 3);
            $changed = true;
        }
        if (!mb_check_encoding($raw, 'UTF-8')) {
            $result['encoding'] = 'Windows-1252';
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
            $changed = true;
        }
        if ($changed) {
            file_put_contents($filePath, $raw);
        }
        $content = substr($raw, 0, 8192);
        unset($raw);

        // Detect delimiter
        $delimiters = [',' => 0, ';' => 0, "\t" => 0, '|' => 0];
        $firstLine = strtok($content, "\n");
        foreach ($delimiters as $d => &$count) {
            $count = substr_count($firstLine, $d);
        }
        arsort($delimiters);
        $result['delimiter'] = $delimiter ?? array_key_first($delimiters);

        // Parse headers and count rows
        $handle = fopen($filePath, 'r');
        if ($handle) {
            $headers = fgetcsv($handle, 0, $result['delimiter']);
            if ($headers) {
                $result['headers'] = array_map('trim', $headers);
            }

            $rowCount = 0;
            $samples = [];
            while (($row = fgetcsv($handle, 0, $result['delimiter'])) !== false) {
                $rowCount++;
                if ($rowCount <= 10) {
                    $samples[] = $row;
                }
            }
            $result['row_count'] = $rowCount;
            $result['sample_rows'] = $samples;
            fclose($handle);
        }

        return $result;
    }

    public function extractZip(int $fileId, string $extractTo): array
    {
        $file = DB::table('ingest_file')->where('id', $fileId)->first();
        if (!$file) {
            return [];
        }

        if (!is_dir($extractTo)) {
            mkdir($extractTo, 0755, true);
        }

        $zip = new \ZipArchive();
        if ($zip->open($file->stored_path) !== true) {
            return [];
        }

        $zip->extractTo($extractTo);
        $zip->close();

        DB::table('ingest_file')->where('id', $fileId)->update([
            'extracted_path' => $extractTo,
        ]);

        return $this->scanDirectory($extractTo);
    }

    public function scanDirectory(string $dirPath): array
    {
        $files = [];
        if (!is_dir($dirPath)) {
            return $files;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dirPath, \RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            $files[] = [
                'path' => $file->getPathname(),
                'name' => $file->getFilename(),
                'size' => $file->getSize(),
                'type' => $file->getExtension(),
                'mime' => mime_content_type($file->getPathname()),
            ];
        }

        return $files;
    }

    public function getFiles(int $sessionId): array
    {
        return DB::table('ingest_file')
            ->where('session_id', $sessionId)
            ->get()
            ->toArray();
    }

    // ─── Row Parsing ────────────────────────────────────────────────────

    public function parseRows(int $sessionId): int
    {
        // Try CSV first
        $file = DB::table('ingest_file')
            ->where('session_id', $sessionId)
            ->where('file_type', 'csv')
            ->first();

        if ($file && file_exists($file->stored_path)) {
            return $this->parseRowsFromCsv($sessionId, $file);
        }

        // Try directory import
        $dirFile = DB::table('ingest_file')
            ->where('session_id', $sessionId)
            ->where('file_type', 'directory')
            ->first();

        if ($dirFile && is_dir($dirFile->stored_path)) {
            return $this->parseRowsFromDirectory($sessionId, $dirFile);
        }

        // SharePoint: one row per file_type='sharepoint' ingest_file
        $spCount = DB::table('ingest_file')
            ->where('session_id', $sessionId)
            ->where('file_type', 'sharepoint')
            ->count();
        if ($spCount > 0) {
            return $this->parseRowsFromSharePoint($sessionId);
        }

        // ONIX (#107)
        $onix = DB::table('ingest_file')
            ->where('session_id', $sessionId)
            ->where('file_type', 'onix')
            ->first();
        if ($onix && file_exists($onix->stored_path)) {
            return $this->parseRowsFromOnix($sessionId, $onix);
        }

        // Dublin Core / dcterms records
        $dc = DB::table('ingest_file')
            ->where('session_id', $sessionId)
            ->where('file_type', 'dcterms')
            ->first();
        if ($dc && file_exists($dc->stored_path)) {
            return $this->parseRowsFromDcterms($sessionId, $dc);
        }

        // EAD 2002 or EAD3 finding aid
        $ead = DB::table('ingest_file')
            ->where('session_id', $sessionId)
            ->where('file_type', 'ead')
            ->first();
        if ($ead && file_exists($ead->stored_path)) {
            return $this->parseRowsFromEad($sessionId, $ead);
        }

        return 0;
    }

    /**
     * Read an EAD 2002 or EAD3 finding aid into ingest_row entries: one row for
     * <archdesc> and one per component (<c> or <c01>..<c12>), with legacyId and
     * parentId so the hierarchy commit rebuilds the tree. Rows use AtoM's own CSV
     * column names, so the mapping step matches them without help.
     *
     * ponytail: the common ISAD(G) elements only. Not read: <dao> digital objects,
     * <bioghist> (an authority record field in AtoM), multiple languages, and
     * <eadheader>/<control> (the finding aid's own metadata).
     */
    public function parseRowsFromEad(int $sessionId, object $file): int
    {
        DB::table('ingest_row')->where('session_id', $sessionId)->delete();

        $content = (string) @file_get_contents($file->stored_path);
        // Namespaces off so plain element access works for EAD 2002 and EAD3 alike.
        $content = preg_replace('/\sxmlns(:\w+)?\s*=\s*"[^"]*"/', '', $content);
        $content = preg_replace('/<(\/?)\w+:/', '<$1', $content);
        // No entity substitution and no network: an uploaded file cannot pull in other files.
        $xml = '' === $content ? false : @simplexml_load_string($content, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        if (!$xml || 'ead' !== strtolower($xml->getName()) || !isset($xml->archdesc)) {
            return 0;
        }

        // The tree comes from the file: rows without a parent go under the parent chosen
        // in step 1 (or at top level). A "new parent" session keeps its own placement.
        DB::table('ingest_session')->where('id', $sessionId)
            ->whereIn('parent_placement', ['top_level', 'existing', 'csv_hierarchy', ''])
            ->update(['parent_placement' => 'csv_hierarchy']);
        DB::table('ingest_session')->where('id', $sessionId)->whereNull('parent_placement')
            ->update(['parent_placement' => 'csv_hierarchy']);

        $now = date('Y-m-d H:i:s');
        $rowNum = 0;
        $columns = [];
        $repository = $this->eadText($xml->archdesc->did->repository ?? null);

        $walk = function (\SimpleXMLElement $node, ?string $parentLegacy) use (&$walk, &$rowNum, &$columns, $sessionId, $now, $repository) {
            $rowNum++;
            $legacy = trim((string) ($node['id'] ?? '')) ?: 'ead-'.$rowNum;
            $data = $this->eadRow($node, $legacy, $parentLegacy);
            if (1 === $rowNum && '' !== $repository) {
                $data['repository'] = $repository;
            }
            $columns += array_fill_keys(array_keys($data), true);
            DB::table('ingest_row')->insert([
                'session_id' => $sessionId,
                'row_number' => $rowNum,
                'legacy_id' => $legacy,
                'parent_id_ref' => $parentLegacy,
                'title' => $data['title'] ?: null,
                'level_of_description' => $data['levelOfDescription'] ?: null,
                'data' => json_encode($data),
                'created_at' => $now,
            ]);
            $children = isset($node->dsc) ? $node->dsc->children() : $node->children();
            foreach ($children as $child) {
                if (preg_match('/^c(0[1-9]|1[0-2])?$/', $child->getName())) {
                    $walk($child, $legacy);
                }
            }
        };
        $walk($xml->archdesc, null);

        // The columns the rows use stand in for a CSV header row, so the map step and
        // auto-mapping see them (they are AtoM's names and map to themselves).
        DB::table('ingest_file')->where('id', $file->id)->update([
            'row_count' => $rowNum,
            'headers' => json_encode(array_keys($columns)),
        ]);

        return $rowNum;
    }

    /** One EAD description (archdesc or a component) as an AtoM CSV row. */
    private function eadRow(\SimpleXMLElement $n, string $legacy, ?string $parent): array
    {
        $did = $n->did;
        $level = trim((string) ($n['level'] ?? ''));
        if ('otherlevel' === $level) {
            $level = trim((string) ($n['otherlevel'] ?? ''));
        }

        // Dates: the text as written; start and end from @normal (EAD 2002) or
        // <unitdatestructured> (EAD3), kept only when they are ISO years or dates.
        $dates = [];
        $start = $end = '';
        foreach ($did->unitdate ?? [] as $d) {
            $dates[] = $this->eadText($d);
            if ('' === $start && preg_match('#^(\d{4}(?:-\d{2}(?:-\d{2})?)?)(?:/(\d{4}(?:-\d{2}(?:-\d{2})?)?))?$#', trim((string) $d['normal']), $m)) {
                $start = $m[1];
                $end = $m[2] ?? $m[1];
            }
        }
        foreach ($did->unitdatestructured ?? [] as $d) {
            $from = trim((string) ($d->daterange->fromdate['standarddate'] ?? $d->datesingle['standarddate'] ?? ''));
            $to = trim((string) ($d->daterange->todate['standarddate'] ?? $from));
            if ('' === $start && preg_match('/^\d{4}(-\d{2}(-\d{2})?)?$/', $from)) {
                $start = $from;
                $end = preg_match('/^\d{4}(-\d{2}(-\d{2})?)?$/', $to) ? $to : $from;
            }
            $dates[] = isset($d->daterange)
                ? trim($this->eadText($d->daterange->fromdate).' - '.$this->eadText($d->daterange->todate), ' -')
                : ($this->eadText($d) ?: $from);
        }

        $names = function ($parent, array $tags): string {
            $out = [];
            foreach ($tags as $t) {
                foreach ($parent->{$t} ?? [] as $e) {
                    if ('' !== ($v = $this->eadText($e))) {
                        $out[] = $v;
                    }
                }
            }

            return implode('|', array_unique($out));
        };
        $access = $n->controlaccess;

        $extent = [];
        foreach ($did->physdesc ?? [] as $p) {
            $extent[] = $this->eadText($p);
        }
        foreach ($did->physdescstructured ?? [] as $p) {
            $extent[] = trim($this->eadText($p->quantity).' '.$this->eadText($p->unittype));
        }

        return array_filter([
            'legacyId' => $legacy,
            'parentId' => (string) $parent,
            'identifier' => $this->eadText($did->unitid ?? null),
            'title' => $this->eadText($did->unittitle ?? null),
            'levelOfDescription' => '' === $level ? '' : ucfirst(strtolower($level)),
            'extentAndMedium' => implode("\n", array_filter($extent)),
            'creators' => isset($did->origination) ? $names($did->origination, ['persname', 'corpname', 'famname', 'name']) : '',
            'creationDates' => implode('|', array_filter($dates)),
            'creationDatesStart' => $start,
            'creationDatesEnd' => $end,
            'scopeAndContent' => $this->eadText($n->scopecontent ?? null),
            'archivalHistory' => $this->eadText($n->custodhist ?? null),
            'acquisition' => $this->eadText($n->acqinfo ?? null),
            'appraisal' => $this->eadText($n->appraisal ?? null),
            'accruals' => $this->eadText($n->accruals ?? null),
            'arrangement' => $this->eadText($n->arrangement ?? null),
            'accessConditions' => $this->eadText($n->accessrestrict ?? null),
            'reproductionConditions' => $this->eadText($n->userestrict ?? null),
            'physicalCharacteristics' => $this->eadText($n->phystech ?? null),
            'findingAids' => $this->eadText($n->otherfindaid ?? null),
            'locationOfOriginals' => $this->eadText($n->originalsloc ?? null),
            'locationOfCopies' => $this->eadText($n->altformavail ?? null),
            'relatedUnitsOfDescription' => $this->eadText($n->relatedmaterial ?? null),
            'subjectAccessPoints' => $access ? $names($access, ['subject']) : '',
            'placeAccessPoints' => $access ? $names($access, ['geogname']) : '',
            'nameAccessPoints' => $access ? $names($access, ['persname', 'corpname', 'famname', 'name']) : '',
            'genreAccessPoints' => $access ? $names($access, ['genreform']) : '',
        ], fn ($v) => '' !== $v);
    }

    /** Text of an EAD element: paragraphs on their own lines, inline markup dropped, a <head> left out. */
    private function eadText($el): string
    {
        // The element itself (asXML of a property list is its first element). Iterating
        // a SimpleXMLElement walks its children, which lost text-only elements.
        if (!$el instanceof \SimpleXMLElement || false === ($xml = $el->asXML())) {
            return '';
        }
        $xml = preg_replace('#<head\b[^>]*>.*?</head>#s', '', (string) $xml);
        $xml = preg_replace('#</(p|item|chronitem|entry|row)>#i', "\n", $xml);
        // A space after other closing tags, so <part>A</part><part>B</part> does not run together.
        $xml = preg_replace('#(</[^>]+>)#', '$1 ', $xml);

        $text = preg_replace('/[ \t\r]+/', ' ', html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8'));
        $text = preg_replace('/ ([.,;:!?)\]])/', '$1', $text);

        return trim(preg_replace("/[ \t]*\n\s*/", "\n", $text));
    }

    /**
     * Dublin Core records as ingest_row entries, through DCTERMS_CROSSWALK: one row per element
     * holding dcterms or DC 1.1 children (an oai_dc:dc, an rdf:Description, a <record>). A record
     * whose isPartOf names another record's identifier goes under it. Rows use AtoM's column
     * names, as the EAD reader's do, so the map step matches them without help.
     */
    public function parseRowsFromDcterms(int $sessionId, object $file): int
    {
        DB::table('ingest_row')->where('session_id', $sessionId)->delete();

        $content = (string) @file_get_contents($file->stored_path);
        // No entity substitution and no network: an uploaded file cannot pull in other files.
        $dom = new \DOMDocument();
        if ('' === $content || !@$dom->loadXML($content, LIBXML_NONET | LIBXML_NOCDATA) || !$dom->documentElement) {
            return 0;
        }
        $ns = ['http://purl.org/dc/terms/', 'http://purl.org/dc/elements/1.1/'];
        $rdf = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#';
        $terms = [];
        foreach (self::DCTERMS_CROSSWALK as $k => $col) {
            $terms[strtolower($k)] = $col;
        }

        // Each element with Dublin Core children is a record; other elements are walked into.
        $records = [];
        $find = function (\DOMElement $el) use (&$find, &$records, $ns, $rdf) {
            $fields = [];
            foreach ($el->childNodes as $c) {
                if ($c instanceof \DOMElement && in_array($c->namespaceURI, $ns, true)) {
                    $v = trim(preg_replace('/\s+/u', ' ', $c->textContent));
                    $v = '' !== $v ? $v : trim($c->getAttributeNS($rdf, 'resource'));
                    if ('' !== $v) {
                        $fields[] = [strtolower($c->localName), $v];
                    }
                }
            }
            if ($fields) {
                $records[] = $fields;

                return;
            }
            foreach ($el->childNodes as $c) {
                if ($c instanceof \DOMElement) {
                    $find($c);
                }
            }
        };
        $find($dom->documentElement);
        if (!$records) {
            return 0;
        }

        $rows = [];
        $byIdentifier = [];
        foreach ($records as $i => $fields) {
            $data = [];
            $isPartOf = '';
            foreach ($fields as [$term, $v]) {
                if ('ispartof' === $term) {
                    $isPartOf = $isPartOf ?: $v;
                    continue;
                }
                if (!isset($terms[$term])) {
                    continue;
                }
                $col = $terms[$term];
                $sep = in_array($col, self::DCTERMS_MULTI, true) ? '|' : "\n";
                $data[$col] = isset($data[$col]) && 'title' !== $col && 'identifier' !== $col ? $data[$col].$sep.$v : ($data[$col] ?? $v);
            }
            $legacy = ($data['identifier'] ?? '') ?: 'dc-'.($i + 1);
            $byIdentifier[$legacy] ??= $legacy;
            $rows[] = [$legacy, $isPartOf, ['legacyId' => $legacy] + $data];
        }

        $hasTree = false;
        foreach ($rows as [, $isPartOf]) {
            $hasTree = $hasTree || ('' !== $isPartOf && isset($byIdentifier[$isPartOf]));
        }
        if ($hasTree) {
            DB::table('ingest_session')->where('id', $sessionId)
                ->where(fn ($q) => $q->whereNull('parent_placement')->orWhereIn('parent_placement', ['top_level', 'existing', 'csv_hierarchy', '']))
                ->update(['parent_placement' => 'csv_hierarchy']);
        }

        $now = date('Y-m-d H:i:s');
        $columns = [];
        foreach ($rows as $n => [$legacy, $isPartOf, $data]) {
            $parent = '' !== $isPartOf && isset($byIdentifier[$isPartOf]) && $isPartOf !== $legacy ? $isPartOf : null;
            if ($parent) {
                $data['parentId'] = $parent;
            }
            $columns += array_fill_keys(array_keys($data), true);
            DB::table('ingest_row')->insert([
                'session_id' => $sessionId,
                'row_number' => $n + 1,
                'legacy_id' => $legacy,
                'parent_id_ref' => $parent,
                'title' => ($data['title'] ?? '') ?: null,
                'data' => json_encode($data),
                'created_at' => $now,
            ]);
        }

        // As for EAD: the columns the rows use stand in for a header row.
        DB::table('ingest_file')->where('id', $file->id)->update([
            'row_count' => count($rows),
            'headers' => json_encode(array_keys($columns)),
        ]);

        return count($rows);
    }

    /**
     * Parse an ONIX (for Books / ONIX-PL) message into ingest_row entries -
     * one row per <Product> (#107). Namespace-agnostic; maps the common ONIX
     * 3.0 reference elements (ISBN/title/contributor/publisher/date). ISBN
     * validation + dedupe are applied downstream by the existing pipeline.
     */
    public function parseRowsFromOnix(int $sessionId, object $file): int
    {
        DB::table('ingest_row')->where('session_id', $sessionId)->delete();

        $content = (string) @file_get_contents($file->stored_path);
        if ($content === '') {
            return 0;
        }
        // Strip namespace declarations so plain element access works regardless
        // of the ONIX namespace / prefix used.
        $content = preg_replace('/xmlns(:\w+)?\s*=\s*"[^"]*"/', '', $content);
        $xml = @simplexml_load_string($content);
        if (!$xml) {
            return 0;
        }

        $products = $xml->xpath('//Product') ?: [];
        $rowNum = 0;
        $now = date('Y-m-d H:i:s');

        foreach ($products as $p) {
            $rowNum++;

            $isbn  = $this->onixIdentifier($p, ['15', '03']); // ISBN-13, ISBN-10
            $issn  = $this->onixIdentifier($p, ['02']);        // ISSN
            $title = (string) ($p->DescriptiveDetail->TitleDetail->TitleElement->TitleText
                ?? $p->DescriptiveDetail->TitleDetail->TitleElement->TitleWithoutPrefix
                ?? $p->Title->TitleText ?? '');
            $author = (string) ($p->DescriptiveDetail->Contributor->PersonName
                ?? $p->DescriptiveDetail->Contributor->PersonNameInverted
                ?? $p->Contributor->PersonName ?? '');
            $publisher = (string) ($p->PublishingDetail->Publisher->PublisherName ?? $p->Publisher->PublisherName ?? '');
            $pubDate   = (string) ($p->PublishingDetail->PublishingDate->Date ?? '');

            $data = [
                'title'            => trim($title),
                'isbn'             => $isbn,
                'issn'             => $issn,
                'author'           => trim($author),
                'publisher'        => trim($publisher),
                'publication_date' => $pubDate,
            ];

            DB::table('ingest_row')->insert([
                'session_id' => $sessionId,
                'row_number' => $rowNum,
                'legacy_id'  => $isbn ?: ($issn ?: null),
                'title'      => trim($title) ?: null,
                'data'       => json_encode($data),
                'created_at' => $now,
            ]);
        }

        DB::table('ingest_file')->where('id', $file->id)->update(['row_count' => $rowNum]);

        return $rowNum;
    }

    /**
     * First ONIX ProductIdentifier IDValue matching any of the given
     * ProductIDType codes (e.g. 15=ISBN-13, 03=ISBN-10, 02=ISSN).
     */
    private function onixIdentifier(\SimpleXMLElement $product, array $types): ?string
    {
        $ids = $product->xpath('.//ProductIdentifier') ?: [];
        // Honour the caller's type priority (e.g. prefer ISBN-13 over ISBN-10).
        foreach ($types as $type) {
            foreach ($ids as $pid) {
                if ((string) ($pid->ProductIDType ?? '') === $type) {
                    $val = trim((string) ($pid->IDValue ?? ''));
                    if ($val !== '') {
                        return $val;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Build ingest_row entries from file_type='sharepoint' ingest_file rows.
     *
     * Each ingest_file.sidecar_json carries the SP listItem fields under
     * sp_list_item_fields. We merge those with Name/Title fallbacks into the
     * row's data column so the standard mapping pipeline can pick it up.
     *
     * @phase 2 (v2 ingest plan, step 5 - shared by wizard manual + cron auto)
     */
    public function parseRowsFromSharePoint(int $sessionId): int
    {
        DB::table('ingest_row')->where('session_id', $sessionId)->delete();

        $files = DB::table('ingest_file')
            ->where('session_id', $sessionId)
            ->where('file_type', 'sharepoint')
            ->orderBy('id')
            ->get();

        $rowNum = 0;
        foreach ($files as $f) {
            ++$rowNum;
            $sidecar = json_decode((string) ($f->sidecar_json ?? '{}'), true) ?: [];
            $listFields = is_array($sidecar['sp_list_item_fields'] ?? null) ? $sidecar['sp_list_item_fields'] : [];

            $merged = array_merge(
                [
                    'Name' => $f->original_name,
                    'Title' => $listFields['Title'] ?? pathinfo((string) $f->original_name, PATHINFO_FILENAME),
                ],
                $listFields,
            );

            DB::table('ingest_row')->insert([
                'session_id' => $sessionId,
                'row_number' => $rowNum,
                'level_of_description' => 'Item',
                'title' => $merged['Title'] ?? $f->original_name,
                'data' => json_encode($merged),
                'enriched_data' => json_encode($merged),
                'digital_object_path' => $f->stored_path,
                'digital_object_matched' => 1,
                'checksum_sha256' => $f->source_hash,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
        return $rowNum;
    }

    /**
     * Parse rows from a CSV file.
     */
    private function parseRowsFromCsv(int $sessionId, object $file): int
    {
        // Clear existing rows
        DB::table('ingest_row')->where('session_id', $sessionId)->delete();

        $delimiter = $file->delimiter ?: ',';
        $headers = json_decode($file->headers, true) ?: [];
        $handle = fopen($file->stored_path, 'r');
        if (!$handle) {
            return 0;
        }

        // Skip header row
        fgetcsv($handle, 0, $delimiter);

        $rowNum = 0;
        while (($cols = fgetcsv($handle, 0, $delimiter)) !== false) {
            $rowNum++;
            $data = [];
            foreach ($headers as $i => $header) {
                $data[$header] = $cols[$i] ?? '';
            }

            DB::table('ingest_row')->insert([
                'session_id' => $sessionId,
                'row_number' => $rowNum,
                'legacy_id' => $data['legacyId'] ?? $data['legacy_id'] ?? null,
                'parent_id_ref' => $data['parentId'] ?? $data['parent_id'] ?? $data['qubitParentSlug'] ?? null,
                'level_of_description' => $data['levelOfDescription'] ?? $data['level_of_description'] ?? null,
                'title' => $data['title'] ?? null,
                'data' => json_encode($data),
                'digital_object_path' => $data['digitalObjectPath'] ?? $data['digital_object_path'] ?? null,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
        fclose($handle);

        return $rowNum;
    }

    /**
     * Parse rows from a directory of files (one row per file).
     */
    private function parseRowsFromDirectory(int $sessionId, object $dirFile): int
    {
        // Clear existing rows
        DB::table('ingest_row')->where('session_id', $sessionId)->delete();

        $dirPath = $dirFile->stored_path;
        $files = [];

        $iter = new \DirectoryIterator($dirPath);
        foreach ($iter as $item) {
            if ($item->isDot() || !$item->isFile()) {
                continue;
            }
            $files[] = [
                'name' => $item->getFilename(),
                'path' => $item->getPathname(),
                'size' => $item->getSize(),
            ];
        }

        // Sort by filename
        usort($files, function ($a, $b) {
            return strnatcasecmp($a['name'], $b['name']);
        });

        $rowNum = 0;
        foreach ($files as $f) {
            $rowNum++;
            $titleBase = pathinfo($f['name'], PATHINFO_FILENAME);
            // Convert underscores/hyphens to spaces for a readable title
            $title = ucfirst(str_replace(['_', '-'], ' ', $titleBase));

            $data = [
                'title' => $title,
                'digitalObjectPath' => $f['path'],
                'levelOfDescription' => 'Item',
            ];

            DB::table('ingest_row')->insert([
                'session_id' => $sessionId,
                'row_number' => $rowNum,
                'level_of_description' => 'Item',
                'title' => $title,
                'data' => json_encode($data),
                'enriched_data' => json_encode($data),
                'digital_object_path' => $f['path'],
                'digital_object_matched' => 1,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }

        return $rowNum;
    }

    // ─── Mapping ────────────────────────────────────────────────────────

    public function autoMapColumns(int $sessionId, string $standard = 'isadg'): array
    {
        // EAD files carry the column names the EAD reader produced (parseRowsFromEad).
        $file = DB::table('ingest_file')
            ->where('session_id', $sessionId)
            ->whereIn('file_type', ['csv', 'ead', 'dcterms'])
            ->first();

        if (!$file) {
            return [];
        }

        // Check if this is an accession ingest
        $session = DB::table('ingest_session')->where('id', $sessionId)->first();
        $isAccession = ($session && ($session->entity_type ?? 'description') === 'accession');

        $sourceHeaders = json_decode($file->headers, true) ?: [];
        $isGallery = !$isAccession && 'gallery' === ($session->sector ?? null);
        $targetFields = $isAccession ? self::getAccessionTargetFields() : self::getTargetFields($standard, $session->sector ?? null);

        // Clear existing mappings
        DB::table('ingest_mapping')->where('session_id', $sessionId)->delete();

        // Known aliases (source variant → AtoM field)
        $aliases = $isAccession ? self::getAccessionAliases() : [
            'legacy_id' => 'legacyId',
            'legacyid' => 'legacyId',
            'parent_id' => 'parentId',
            'parentid' => 'parentId',
            'parent_slug' => 'qubitParentSlug',
            'level_of_description' => 'levelOfDescription',
            'levelofdescription' => 'levelOfDescription',
            'level' => 'levelOfDescription',
            'extent_and_medium' => 'extentAndMedium',
            'extent' => 'extentAndMedium',
            'scope_and_content' => 'scopeAndContent',
            'scope' => 'scopeAndContent',
            'description' => 'scopeAndContent',
            'archival_history' => 'archivalHistory',
            'custodial_history' => 'archivalHistory',
            'access_conditions' => 'accessConditions',
            'conditions_of_access' => 'accessConditions',
            'reproduction_conditions' => 'reproductionConditions',
            'conditions_of_reproduction' => 'reproductionConditions',
            'finding_aids' => 'findingAids',
            'publication_status' => 'publicationStatus',
            'digital_object_path' => 'digitalObjectPath',
            'digital_object_uri' => 'digitalObjectURI',
            'digital_object' => 'digitalObjectPath',
            'filename' => 'digitalObjectPath',
            'file_path' => 'digitalObjectPath',
            'subject_access_points' => 'subjectAccessPoints',
            'subjects' => 'subjectAccessPoints',
            'place_access_points' => 'placeAccessPoints',
            'places' => 'placeAccessPoints',
            'name_access_points' => 'nameAccessPoints',
            'names' => 'nameAccessPoints',
            'genre_access_points' => 'genreAccessPoints',
            'genres' => 'genreAccessPoints',
            'creator' => 'creators',
            'date' => 'creationDates',
            'creation_date' => 'creationDates',
            'start_date' => 'creationDatesStart',
            'end_date' => 'creationDatesEnd',
            'accession_number' => 'accessionNumber',
            'copyright_status' => 'copyrightStatus',
            'physical_location' => 'physicalObjectLocation',
            'storage_location' => 'physicalObjectLocation',
            'alternate_title' => 'alternateTitle',
            'ref_code' => 'identifier',
            'reference_code' => 'identifier',
            'ref' => 'identifier',
        ];
        if ($isGallery) {
            $aliases = self::getGalleryAliases() + $aliases;
        }

        $mappings = [];
        $order = 0;

        foreach ($sourceHeaders as $source) {
            $order++;
            $sourceLower = strtolower(trim($source));
            $sourceNorm = str_replace([' ', '-', '_'], '', $sourceLower);
            $target = null;
            $confidence = 'none';

            // Exact match
            if (in_array($source, $targetFields, true)) {
                $target = $source;
                $confidence = 'exact';
            }

            // dcterms:title, dc.creator, a purl.org/dc URI: the dcterms crosswalk
            if (!$target && !$isAccession && null !== ($dc = self::dctermsColumn($source))) {
                $target = $dc;
                $confidence = 'exact';
            }

            // Alias match
            if (!$target && isset($aliases[$sourceLower])) {
                $target = $aliases[$sourceLower];
                $confidence = 'exact';
            }

            // Normalized alias match
            if (!$target && isset($aliases[$sourceNorm])) {
                $target = $aliases[$sourceNorm];
                $confidence = 'fuzzy';
            }

            // Case-insensitive target match
            if (!$target) {
                foreach ($targetFields as $tf) {
                    if (strtolower($tf) === $sourceLower || str_replace('_', '', $sourceLower) === strtolower($tf)) {
                        $target = $tf;
                        $confidence = 'fuzzy';
                        break;
                    }
                }
            }

            $mapId = DB::table('ingest_mapping')->insertGetId([
                'session_id' => $sessionId,
                'source_column' => $source,
                'target_field' => $target,
                'is_ignored' => $target ? 0 : 1,
                'sort_order' => $order,
            ]);

            $mappings[] = [
                'id' => $mapId,
                'source_column' => $source,
                'target_field' => $target,
                'confidence' => $confidence,
                'is_ignored' => $target ? 0 : 1,
            ];
        }

        return $mappings;
    }

    /**
     * Accession CSV header aliases for auto-mapping.
     */
    protected static function getAccessionAliases(): array
    {
        return [
            // Core accession
            'accession_number' => 'accessionNumber',
            'accession number' => 'accessionNumber',
            'accession no' => 'accessionNumber',
            'accession no.' => 'accessionNumber',
            'acc_no' => 'accessionNumber',
            'acc no' => 'accessionNumber',
            'accno' => 'accessionNumber',
            'acquisition_date' => 'acquisitionDate',
            'acquisition date' => 'acquisitionDate',
            'date_received' => 'acquisitionDate',
            'date received' => 'acquisitionDate',
            'date_of_acquisition' => 'acquisitionDate',
            'received_date' => 'acquisitionDate',
            'source_of_acquisition' => 'sourceOfAcquisition',
            'source of acquisition' => 'sourceOfAcquisition',
            'source' => 'sourceOfAcquisition',
            'provenance' => 'sourceOfAcquisition',
            'location_information' => 'locationInformation',
            'location' => 'locationInformation',
            'storage_location' => 'locationInformation',
            'received_extent_units' => 'receivedExtentUnits',
            'extent' => 'receivedExtentUnits',
            'extent_and_medium' => 'receivedExtentUnits',
            'scope_and_content' => 'scopeAndContent',
            'scope' => 'scopeAndContent',
            'description' => 'scopeAndContent',
            'archival_history' => 'archivalHistory',
            'custodial_history' => 'archivalHistory',
            'processing_notes' => 'processingNotes',

            // Taxonomy
            'acquisition_type' => 'acquisitionType',
            'acquisition type' => 'acquisitionType',
            'type_of_acquisition' => 'acquisitionType',
            'resource_type' => 'resourceType',
            'resource type' => 'resourceType',
            'material_type' => 'resourceType',
            'processing_status' => 'processingStatus',
            'processing status' => 'processingStatus',
            'processing_priority' => 'processingPriority',
            'processing priority' => 'processingPriority',
            'priority' => 'processingPriority',

            // Donor
            'donor_name' => 'donorName',
            'donor name' => 'donorName',
            'donor' => 'donorName',
            'donor_street_address' => 'donorStreetAddress',
            'donor_address' => 'donorStreetAddress',
            'donor address' => 'donorStreetAddress',
            'donor_city' => 'donorCity',
            'donor city' => 'donorCity',
            'donor_region' => 'donorRegion',
            'donor region' => 'donorRegion',
            'donor_province' => 'donorRegion',
            'donor_state' => 'donorRegion',
            'donor_country' => 'donorCountry',
            'donor country' => 'donorCountry',
            'donor_postal_code' => 'donorPostalCode',
            'donor postal code' => 'donorPostalCode',
            'donor_zip' => 'donorPostalCode',
            'donor_telephone' => 'donorTelephone',
            'donor telephone' => 'donorTelephone',
            'donor_phone' => 'donorTelephone',
            'donor_fax' => 'donorFax',
            'donor_email' => 'donorEmail',
            'donor email' => 'donorEmail',
            'donor_contact_person' => 'donorContactPerson',
            'donor contact person' => 'donorContactPerson',
            'donor_contact' => 'donorContactPerson',
            'donor_note' => 'donorNote',
            'donor note' => 'donorNote',

            // Events
            'accession_event_types' => 'accessionEventTypes',
            'event_types' => 'accessionEventTypes',
            'accession_event_dates' => 'accessionEventDates',
            'event_dates' => 'accessionEventDates',
            'accession_event_agents' => 'accessionEventAgents',
            'event_agents' => 'accessionEventAgents',
            'accession_event_notes' => 'accessionEventNotes',
            'event_notes' => 'accessionEventNotes',

            // Physical
            'physical_object_name' => 'physicalObjectName',
            'physical_object_location' => 'physicalObjectLocation',
            'physical_object_type' => 'physicalObjectType',

            // Alternative identifiers
            'alternative_identifiers' => 'alternativeIdentifiers',
            'alt_identifiers' => 'alternativeIdentifiers',
            'alternative_identifier_types' => 'alternativeIdentifierTypes',
            'alternative_identifier_notes' => 'alternativeIdentifierNotes',

            // Extended (ahgAccessionManagePlugin)
            'intake_notes' => 'intakeNotes',
            'intake notes' => 'intakeNotes',
            'intake_priority' => 'intakePriority',
            'intake priority' => 'intakePriority',
            'container_type' => 'containerType',
            'container type' => 'containerType',
            'container_label' => 'containerLabel',
            'container label' => 'containerLabel',
            'container_barcode' => 'containerBarcode',
            'barcode' => 'containerBarcode',
            'container_quantity' => 'containerQuantity',
            'quantity' => 'containerQuantity',

            // Digital object
            'digital_object_path' => 'digitalObjectPath',
            'digital_object_uri' => 'digitalObjectURI',
            'digital_object' => 'digitalObjectPath',
            'filename' => 'digitalObjectPath',
            'file_path' => 'digitalObjectPath',

            // Linkage
            'parent_slug' => 'qubitParentSlug',
        ];
    }

    public function saveMappings(int $sessionId, array $mappings): void
    {
        foreach ($mappings as $map) {
            if (isset($map['id'])) {
                DB::table('ingest_mapping')->where('id', $map['id'])->where('session_id', $sessionId)->update([
                    'target_field' => $map['target_field'] ?? null,
                    'is_ignored' => $map['is_ignored'] ?? 0,
                    'default_value' => $map['default_value'] ?? null,
                    'transform' => $map['transform'] ?? null,
                ]);
            }
        }
    }

    public function getMappings(int $sessionId): array
    {
        return DB::table('ingest_mapping')
            ->where('session_id', $sessionId)
            ->orderBy('sort_order')
            ->get()
            ->toArray();
    }

    /**
     * Load a saved mapping profile from ahgDataMigrationPlugin's atom_data_mapping table.
     */
    public function loadMappingProfile(int $sessionId, int $mappingId): void
    {
        try {
            $profile = DB::table('atom_data_mapping')->where('id', $mappingId)->first();
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            return; // Table may not exist if DataMigration plugin not installed
        }

        if (!$profile || !$profile->field_mappings) {
            return;
        }

        $fieldMappings = json_decode($profile->field_mappings, true);
        if (!is_array($fieldMappings)) {
            return;
        }

        // Data Migration saves {"fields":[{source_field, atom_field, constant_value,
        // include, transform}]}; older ingest profiles were a flat list of
        // {source, target, default, transform}. Read both, so "Load saved
        // profile" applies the mapping instead of silently changing nothing.
        $entries = isset($fieldMappings['fields']) && is_array($fieldMappings['fields'])
            ? $fieldMappings['fields'] : $fieldMappings;
        $profileMap = [];
        foreach ($entries as $fm) {
            if (!is_array($fm)) {
                continue;
            }
            if (array_key_exists('include', $fm) && empty($fm['include'])) {
                continue; // Data Migration skips fields that are not ticked Include
            }
            $source = trim((string) ($fm['source_field'] ?? $fm['source'] ?? ''));
            $target = trim((string) ($fm['atom_field'] ?? $fm['target'] ?? ''));
            if ('' === $source || '' === $target) {
                continue;
            }
            $profileMap[strtolower($source)] ??= [
                'target' => $target,
                'default' => ($fm['constant_value'] ?? $fm['default'] ?? '') ?: null,
                'transform' => ($fm['transform'] ?? '') ?: null,
            ];
        }

        // Apply profile mappings to current session
        foreach ($this->getMappings($sessionId) as $map) {
            $fm = $profileMap[strtolower(trim((string) $map->source_column))] ?? null;
            if ($fm) {
                DB::table('ingest_mapping')->where('id', $map->id)->where('session_id', $sessionId)->update([
                    'target_field' => $fm['target'],
                    'is_ignored' => 0,
                    'default_value' => $fm['default'],
                    'transform' => $fm['transform'],
                ]);
            }
        }
    }

    public function getSavedMappingProfiles(): array
    {
        try {
            return DB::table('atom_data_mapping')
                ->orderBy('name')
                ->get()
                ->toArray();
        } catch (\Exception $e) {
            return []; // Table may not exist
        }
    }

    // ─── Enrichment ─────────────────────────────────────────────────────

    /**
     * Apply shared metadata to all rows (directory import mode).
     */
    public function applyMetadataToRows(int $sessionId, array $metadata): void
    {
        // Extract counter settings before filtering
        $enableCounter = !empty($metadata['_enable_counter']);
        $counterPrefix = $metadata['_counter_prefix'] ?? '';
        $counterStart = max(1, (int) ($metadata['_counter_start'] ?? 1));
        $counterPadding = max(1, min(10, (int) ($metadata['_counter_padding'] ?? 4)));

        // Remove counter meta-keys from field metadata
        unset($metadata['_enable_counter'], $metadata['_counter_prefix'], $metadata['_counter_start'], $metadata['_counter_padding']);

        // Filter out empty values
        $metadata = array_filter($metadata, function ($v) {
            return $v !== '' && $v !== null;
        });

        $rows = DB::table('ingest_row')
            ->where('session_id', $sessionId)
            ->orderBy('row_number')
            ->get();

        $counter = $counterStart;

        foreach ($rows as $row) {
            $data = json_decode($row->data, true) ?: [];
            $enriched = json_decode($row->enriched_data, true) ?: [];

            // Merge metadata into both data and enriched_data
            foreach ($metadata as $field => $value) {
                // title is per-row (auto-generated from filename), only override if explicitly set
                if ($field === 'title' && !empty($value)) {
                    // Use as prefix: "prefix - filename title"
                    if (!empty($row->title)) {
                        $data[$field] = $value . ' - ' . $row->title;
                    } else {
                        $data[$field] = $value;
                    }
                } else {
                    $data[$field] = $value;
                }
                $enriched[$field] = $data[$field];
            }

            // Apply counter/suffix to identifier
            if ($enableCounter) {
                $identifier = $counterPrefix . str_pad($counter, $counterPadding, '0', STR_PAD_LEFT);
                $data['identifier'] = $identifier;
                $enriched['identifier'] = $identifier;
                $counter++;
            }

            $update = [
                'data' => json_encode($data),
                'enriched_data' => json_encode($enriched),
            ];

            // Update level_of_description column if provided
            if (isset($metadata['levelOfDescription'])) {
                $update['level_of_description'] = $metadata['levelOfDescription'];
            }

            DB::table('ingest_row')->where('id', $row->id)->update($update);
        }
    }

    public function enrichRows(int $sessionId): void
    {
        $session = $this->getSession($sessionId);
        if (!$session) {
            return;
        }

        $mappings = $this->getMappings($sessionId);
        $mappingLookup = [];
        foreach ($mappings as $m) {
            if ($m->target_field && !$m->is_ignored) {
                $mappingLookup[$m->source_column] = $m;
            }
        }

        $rows = DB::table('ingest_row')
            ->where('session_id', $sessionId)
            ->orderBy('row_number')
            ->get();

        foreach ($rows as $row) {
            $data = json_decode($row->data, true) ?: [];
            $enriched = [];

            // Apply mappings: remap source columns to target fields
            foreach ($data as $sourceCol => $value) {
                if (isset($mappingLookup[$sourceCol])) {
                    $map = $mappingLookup[$sourceCol];
                    $targetField = $map->target_field;
                    $val = $value;

                    // Apply default value if empty
                    if (empty($val) && !empty($map->default_value)) {
                        $val = $map->default_value;
                    }

                    // Apply transforms
                    if (!empty($map->transform) && !empty($val)) {
                        $val = $this->applyTransform($val, $map->transform);
                    }

                    $enriched[$targetField] = $val;
                }
            }

            // Auto-generate defaults
            if (empty($enriched['culture'])) {
                $enriched['culture'] = 'en';
            }
            if (empty($enriched['publicationStatus'])) {
                $enriched['publicationStatus'] = 'Draft';
            }

            DB::table('ingest_row')->where('id', $row->id)->update([
                'enriched_data' => json_encode($enriched),
                'title' => $enriched['title'] ?? $row->title,
                'level_of_description' => $enriched['levelOfDescription'] ?? $row->level_of_description,
                'legacy_id' => $enriched['legacyId'] ?? $row->legacy_id,
                'parent_id_ref' => $enriched['parentId'] ?? $enriched['qubitParentSlug'] ?? $row->parent_id_ref,
            ]);
        }
    }

    protected function applyTransform(string $value, string $transform): string
    {
        switch ($transform) {
            case 'uppercase':
                return strtoupper($value);
            case 'lowercase':
                return strtolower($value);
            case 'trim':
                return trim($value);
            case 'titlecase':
                return ucwords(strtolower($value));
            case 'date_iso':
                // A value that cannot be read safely is kept as typed, not turned into today.
                return \AtomExtensions\Helpers\DateHelper::toIsoDate($value) ?? $value;
            case 'strip_html':
                return strip_tags($value);
            default:
                return $value;
        }
    }

    /**
     * Resolve a digital object path from a spreadsheet row to a real file inside
     * this session's own folders: the ingest work folder, extracted ZIPs and any
     * server directory an administrator registered (already checked by PathGuard).
     * A relative path is looked up in those folders only, never the web root.
     * Returns null for anything else.
     */
    public static function resolveDigitalObjectPath(int $sessionId, string $path): ?string
    {
        $path = trim($path);
        if ('' === $path || str_contains($path, "\0")) {
            return null;
        }

        $dirs = [];
        foreach (DB::table('ingest_file')->where('session_id', $sessionId)->get() as $f) {
            if (!empty($f->extracted_path)) {
                $dirs[] = $f->extracted_path;
            }
            if ('directory' === ($f->mime_type ?? '') && !empty($f->stored_path)) {
                $dirs[] = $f->stored_path;
            }
        }
        $roots = array_merge([self::workDir()], $dirs);

        if (str_starts_with($path, '/')) {
            return \AtomExtensions\Services\PathGuard::within($path, $roots);
        }
        foreach ($dirs as $dir) {
            $hit = \AtomExtensions\Services\PathGuard::within(rtrim($dir, '/').'/'.$path, $roots);
            if (null !== $hit) {
                return $hit;
            }
        }

        return null;
    }

    public function extractFileMetadata(int $sessionId): void
    {
        $rows = DB::table('ingest_row')
            ->where('session_id', $sessionId)
            ->whereNotNull('digital_object_path')
            ->where('digital_object_path', '!=', '')
            ->get();

        foreach ($rows as $row) {
            // Only files inside this session's upload, ZIP or server folder: the
            // spreadsheet value was trusted, so any server file could be imported.
            $filePath = self::resolveDigitalObjectPath($sessionId, (string) $row->digital_object_path);
            if (null === $filePath || !is_file($filePath)) {
                continue;
            }

            $metadata = null;
            if (class_exists('\AtomFramework\Helpers\EmbeddedMetadataParser')) {
                $metadata = \AtomFramework\Helpers\EmbeddedMetadataParser::extract($filePath);
            }

            // Generate checksum
            $checksum = hash_file('sha256', $filePath);

            DB::table('ingest_row')->where('id', $row->id)->update([
                'digital_object_path' => $filePath,
                'metadata_extracted' => $metadata ? json_encode($metadata) : null,
                'checksum_sha256' => $checksum,
                'digital_object_matched' => 1,
            ]);
        }
    }

    public function matchDigitalObjects(int $sessionId, string $strategy = 'filename'): int
    {
        $file = DB::table('ingest_file')
            ->where('session_id', $sessionId)
            ->whereNotNull('extracted_path')
            ->first();

        if (!$file || !$file->extracted_path) {
            return 0;
        }

        $availableFiles = $this->scanDirectory($file->extracted_path);
        $fileIndex = [];
        foreach ($availableFiles as $f) {
            $key = strtolower($f['name']);
            $fileIndex[$key] = $f['path'];
            // Also index without extension
            $noExt = strtolower(pathinfo($f['name'], PATHINFO_FILENAME));
            $fileIndex[$noExt] = $f['path'];
        }

        $matched = 0;
        $rows = DB::table('ingest_row')
            ->where('session_id', $sessionId)
            ->get();

        foreach ($rows as $row) {
            $doPath = $row->digital_object_path;
            if (empty($doPath)) {
                // Try matching by legacyId or title
                if ($strategy === 'legacyId' && $row->legacy_id) {
                    $key = strtolower($row->legacy_id);
                } elseif ($strategy === 'title' && $row->title) {
                    $key = strtolower(preg_replace('/[^a-z0-9]/', '', strtolower($row->title)));
                } else {
                    continue;
                }
            } else {
                $key = strtolower(basename($doPath));
            }

            if (isset($fileIndex[$key])) {
                DB::table('ingest_row')->where('id', $row->id)->update([
                    'digital_object_path' => $fileIndex[$key],
                    'digital_object_matched' => 1,
                ]);
                $matched++;
            } elseif (isset($fileIndex[strtolower(pathinfo($key, PATHINFO_FILENAME))])) {
                DB::table('ingest_row')->where('id', $row->id)->update([
                    'digital_object_path' => $fileIndex[strtolower(pathinfo($key, PATHINFO_FILENAME))],
                    'digital_object_matched' => 1,
                ]);
                $matched++;
            }
        }

        return $matched;
    }

    // ─── Validation ─────────────────────────────────────────────────────

    public function validateSession(int $sessionId): array
    {
        $session = $this->getSession($sessionId);
        if (!$session) {
            return ['total' => 0, 'valid' => 0, 'warnings' => 0, 'errors' => 0];
        }

        // Clear previous validations
        DB::table('ingest_validation')->where('session_id', $sessionId)->delete();

        $isAccession = (($session->entity_type ?? 'description') === 'accession');
        $standard = $session->standard;
        $required = $isAccession ? self::getAccessionRequiredFields() : self::getRequiredFields($standard);

        $rows = DB::table('ingest_row')
            ->where('session_id', $sessionId)
            ->where('is_excluded', 0)
            ->get();

        $stats = ['total' => count($rows), 'valid' => 0, 'warnings' => 0, 'errors' => 0];

        // Track legacyIds / accessionNumbers for duplicate detection
        $legacyIds = [];
        $accessionNumbers = [];
        $checksums = [];

        foreach ($rows as $row) {
            // Check what the commit will use: the mapped data only. Falling back to
            // the raw spreadsheet when every column was ignored let a column headed
            // "title" pass here while the commit created untitled records.
            $enriched = json_decode((string) $row->enriched_data, true) ?: [];
            $rowErrors = 0;
            $rowWarnings = 0;

            // Required field checks (warnings - do not block ingestion)
            // creationDatesStart is the pre-2.6 column name; AtoM's current CSV
            // carries the same date as eventStartDates (or eventDates /
            // creationDates text), and mapping to those still warned on every row.
            $aliases = ['creationDatesStart' => ['eventStartDates', 'eventDates', 'creationDates']];
            foreach ($required as $field) {
                $present = !empty($enriched[$field]);
                foreach ($aliases[$field] ?? [] as $alt) {
                    $present = $present || !empty($enriched[$alt]);
                }
                if (!$present) {
                    $this->addValidation($sessionId, $row->row_number, 'warning', $field,
                        "Required field '{$field}' is empty");
                    $rowWarnings++;
                }
            }

            if ($isAccession) {
                // ── Accession-specific validation ──

                // Duplicate accessionNumber within batch
                if (!empty($enriched['accessionNumber'])) {
                    $accNum = trim($enriched['accessionNumber']);
                    if (isset($accessionNumbers[$accNum])) {
                        $this->addValidation($sessionId, $row->row_number, 'error', 'accessionNumber',
                            "Duplicate accession number '{$accNum}' (also on row {$accessionNumbers[$accNum]})");
                        $rowErrors++;
                    } else {
                        $accessionNumbers[$accNum] = $row->row_number;
                    }

                    // Check if accession number already exists in AtoM
                    $existsInDb = DB::table('accession')
                        ->where('identifier', $accNum)
                        ->exists();
                    if ($existsInDb) {
                        $this->addValidation($sessionId, $row->row_number, 'warning', 'accessionNumber',
                            "Accession number '{$accNum}' already exists in the system");
                        $rowWarnings++;
                    }
                }

                // acquisitionDate format validation
                if (!empty($enriched['acquisitionDate'])) {
                    $val = $enriched['acquisitionDate'];
                    // Same reader as the commit, so the warning names exactly the dates that would be lost.
                    if (null === \AtomExtensions\Helpers\DateHelper::toIsoDate((string) $val)) {
                        $this->addValidation($sessionId, $row->row_number, 'warning', 'acquisitionDate',
                            "Date '{$val}' cannot be read and will not be imported (use YYYY, YYYY-MM or YYYY-MM-DD)");
                        $rowWarnings++;
                    }
                }

                // Taxonomy term validation for controlled fields
                foreach (['acquisitionType', 'resourceType', 'processingStatus', 'processingPriority'] as $taxField) {
                    if (!empty($enriched[$taxField])) {
                        $termVal = trim($enriched[$taxField]);
                        $taxonomyMap = [
                            'acquisitionType' => 'Acquisition type',
                            'resourceType' => 'Resource type',
                            'processingStatus' => 'Processing status',
                            'processingPriority' => 'Processing priority',
                        ];
                        $taxName = $taxonomyMap[$taxField] ?? null;
                        if ($taxName) {
                            $termExists = DB::table('term')
                                ->join('term_i18n', 'term.id', '=', 'term_i18n.id')
                                ->join('taxonomy', 'term.taxonomy_id', '=', 'taxonomy.id')
                                ->join('taxonomy_i18n', 'taxonomy.id', '=', 'taxonomy_i18n.id')
                                ->where('taxonomy_i18n.name', $taxName)
                                ->where('term_i18n.name', $termVal)
                                ->exists();
                            if (!$termExists) {
                                $this->addValidation($sessionId, $row->row_number, 'warning', $taxField,
                                    "Term '{$termVal}' not found in taxonomy '{$taxName}' - will be created");
                                $rowWarnings++;
                            }
                        }
                    }
                }

                // Accession event validation (pipe-delimited, counts must match)
                $eventTypes = !empty($enriched['accessionEventTypes']) ? explode('|', $enriched['accessionEventTypes']) : [];
                $eventDates = !empty($enriched['accessionEventDates']) ? explode('|', $enriched['accessionEventDates']) : [];
                if (!empty($eventTypes) && !empty($eventDates) && count($eventTypes) !== count($eventDates)) {
                    $this->addValidation($sessionId, $row->row_number, 'warning', 'accessionEventTypes',
                        'Event types and dates count mismatch (' . count($eventTypes) . ' types vs ' . count($eventDates) . ' dates)');
                    $rowWarnings++;
                }

            } else {
                // ── Description-specific validation ──

                // Level of description validation
                if (!empty($enriched['levelOfDescription'])) {
                    $validLevels = [
                        'Fonds', 'Subfonds', 'Collection', 'Series', 'Subseries',
                        'File', 'Item', 'Part', 'Class', 'Sub-item',
                    ];
                    $lvl = $enriched['levelOfDescription'];
                    if (!in_array($lvl, $validLevels, true) && !in_array(ucfirst(strtolower($lvl)), $validLevels, true)) {
                        $this->addValidation($sessionId, $row->row_number, 'warning', 'levelOfDescription',
                            "Level of description '{$lvl}' may not be recognized");
                        $rowWarnings++;
                    }
                }

                // Date format validation
                foreach (['creationDatesStart', 'creationDatesEnd', 'eventStartDates', 'eventEndDates'] as $dateField) {
                    if (!empty($enriched[$dateField])) {
                        $val = $enriched[$dateField];
                        // Same rule as the commit (IngestCommitService::fullDate): only real
                        // YYYY, YYYY-MM and YYYY-MM-DD dates are kept, so 1999-02-30 warns too.
                        if (!class_exists(IngestCommitService::class, false)) {
                            require_once __DIR__.'/IngestCommitService.php';
                        }
                        if (null === IngestCommitService::fullDate((string) $val, false)) {
                            $this->addValidation($sessionId, $row->row_number, 'warning', $dateField,
                                "Date '{$val}' cannot be read and will not be imported (use YYYY, YYYY-MM or YYYY-MM-DD)");
                            $rowWarnings++;
                        }
                    }
                }

                // Hierarchy: parentId references must exist as legacyId within the batch
                if (!empty($row->parent_id_ref) && $session->parent_placement === 'csv_hierarchy') {
                    // We'll validate parent references in a second pass below
                }

                // Duplicate legacyId detection
                if (!empty($row->legacy_id)) {
                    if (isset($legacyIds[$row->legacy_id])) {
                        $this->addValidation($sessionId, $row->row_number, 'error', 'legacyId',
                            "Duplicate legacyId '{$row->legacy_id}' (also on row {$legacyIds[$row->legacy_id]})");
                        $rowErrors++;
                    } else {
                        $legacyIds[$row->legacy_id] = $row->row_number;
                    }
                }
            }

            // Duplicate checksum detection (common to both types)
            if (!empty($row->checksum_sha256)) {
                if (isset($checksums[$row->checksum_sha256])) {
                    $this->addValidation($sessionId, $row->row_number, 'warning', 'digitalObjectPath',
                        "Duplicate file checksum (same file as row {$checksums[$row->checksum_sha256]})");
                    $rowWarnings++;
                } else {
                    $checksums[$row->checksum_sha256] = $row->row_number;
                }
            }

            // Digital object file existence (common to both types)
            if (!empty($row->digital_object_path) && !$row->digital_object_matched) {
                $this->addValidation($sessionId, $row->row_number, 'warning', 'digitalObjectPath',
                    "Digital object file not found: " . basename($row->digital_object_path));
                $rowWarnings++;
            }

            // Update row validity
            $isValid = ($rowErrors === 0) ? 1 : 0;
            DB::table('ingest_row')->where('id', $row->id)->update(['is_valid' => $isValid]);

            if ($rowErrors > 0) {
                $stats['errors'] += $rowErrors;
            } elseif ($rowWarnings > 0) {
                $stats['warnings'] += $rowWarnings;
            }

            if ($isValid) {
                $stats['valid']++;
            }
        }

        // Second pass: hierarchy (description mode only). A parentId must be a
        // legacyId in this file or the slug of an existing description - the two
        // things the commit can place under. A row that fails is not committed,
        // rather than landing quietly at the top level.
        if (!$isAccession && $session->parent_placement === 'csv_hierarchy') {
            $bad = HierarchyPlanner::problems($rows->all());
            foreach ($rows as $row) {
                if (!empty($row->parent_id_ref) && !isset($legacyIds[$row->parent_id_ref]) && !isset($bad[$row->row_number])
                    && !DB::table('slug')->join('information_object as io', 'io.id', '=', 'slug.object_id')->where('slug.slug', $row->parent_id_ref)->exists()) {
                    $bad[$row->row_number] = "Parent reference '{$row->parent_id_ref}' is neither a legacyId in this file nor the slug of an existing description";
                }
            }
            foreach ($rows as $row) {
                if (!isset($bad[$row->row_number])) {
                    continue;
                }
                $this->addValidation($sessionId, $row->row_number, 'error', 'parentId', $bad[$row->row_number]);
                $stats['errors']++;
                if (DB::table('ingest_row')->where('id', $row->id)->where('is_valid', 1)->update(['is_valid' => 0])) {
                    $stats['valid']--;
                }
            }
        }

        return $stats;
    }

    protected function addValidation(int $sessionId, int $rowNumber, string $severity, ?string $field, string $message): void
    {
        DB::table('ingest_validation')->insert([
            'session_id' => $sessionId,
            'row_number' => $rowNumber,
            'severity' => $severity,
            'field_name' => $field,
            'message' => $message,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function getValidationErrors(int $sessionId, ?string $severity = null): array
    {
        $q = DB::table('ingest_validation')->where('session_id', $sessionId);
        if ($severity) {
            $q->where('severity', $severity);
        }

        return $q->orderBy('row_number')->orderBy('severity')->get()->toArray();
    }

    public function excludeRow(int $sessionId, int $rowNumber, bool $exclude = true): void
    {
        DB::table('ingest_row')
            ->where('session_id', $sessionId)
            ->where('row_number', $rowNumber)
            ->update(['is_excluded' => $exclude ? 1 : 0]);
    }

    public function fixRow(int $sessionId, int $rowNumber, string $field, $value): void
    {
        $row = DB::table('ingest_row')
            ->where('session_id', $sessionId)
            ->where('row_number', $rowNumber)
            ->first();

        if (!$row) {
            return;
        }

        $enriched = json_decode($row->enriched_data, true) ?: [];
        $enriched[$field] = $value;

        $update = ['enriched_data' => json_encode($enriched)];

        if ($field === 'title') {
            $update['title'] = $value;
        } elseif ($field === 'levelOfDescription') {
            $update['level_of_description'] = $value;
        } elseif ($field === 'legacyId') {
            $update['legacy_id'] = $value;
        } elseif ($field === 'parentId' || $field === 'qubitParentSlug') {
            // Validation, preview and commit read the hierarchy from parent_id_ref.
            $update['parent_id_ref'] = $value;
        }

        DB::table('ingest_row')
            ->where('session_id', $sessionId)
            ->where('row_number', $rowNumber)
            ->update($update);
    }

    // ─── Preview ────────────────────────────────────────────────────────

    public function buildHierarchyTree(int $sessionId): array
    {
        $rows = DB::table('ingest_row')
            ->where('session_id', $sessionId)
            ->orderBy('row_number')
            ->get()
            ->toArray();

        // Parents first, as the commit does: a child listed before its parent
        // must still appear under it, not at the top of the tree.
        $rows = HierarchyPlanner::order($rows);

        // Build lookup by legacyId
        $byLegacy = [];
        foreach ($rows as $row) {
            if (!empty($row->legacy_id)) {
                $byLegacy[$row->legacy_id] = $row;
            }
        }

        // Build tree
        $tree = [];
        $nodeMap = [];

        foreach ($rows as $row) {
            $node = [
                'row_number' => $row->row_number,
                'title' => $row->title ?: '[Untitled]',
                'level' => $row->level_of_description ?: '',
                'legacy_id' => $row->legacy_id,
                'is_valid' => $row->is_valid,
                'is_excluded' => $row->is_excluded,
                'has_do' => !empty($row->digital_object_path) && $row->digital_object_matched,
                'children' => [],
            ];

            $parentRef = $row->parent_id_ref;

            if (!empty($parentRef) && isset($byLegacy[$parentRef])) {
                // Has a parent within the batch
                $parentRow = $byLegacy[$parentRef]->row_number;
                if (isset($nodeMap[$parentRow])) {
                    $nodeMap[$parentRow]['children'][] = &$node;
                } else {
                    $tree[] = &$node;
                }
            } else {
                $tree[] = &$node;
            }

            $nodeMap[$row->row_number] = &$node;
            unset($node);
        }

        return $tree;
    }


    public function getRowCount(int $sessionId): int
    {
        return DB::table('ingest_row')
            ->where('session_id', $sessionId)
            ->where('is_excluded', 0)
            ->count();
    }

    // ─── Templates ──────────────────────────────────────────────────────

    public function generateCsvTemplate(string $sector, string $standard = 'isadg'): string
    {
        $fields = self::getTargetFields($standard);

        // Add sector-specific fields at the start
        $sectorFields = [];
        if ($sector === 'museum' || $sector === 'gallery') {
            $sectorFields = ['objectNumber', 'objectName', 'artist', 'medium', 'dimensions'];
        } elseif ($sector === 'library') {
            $sectorFields = ['isbn', 'author', 'publisher', 'callNumber'];
        } elseif ($sector === 'dam') {
            $sectorFields = ['assetId', 'assetType', 'resolution', 'colorSpace'];
        }

        $allFields = array_unique(array_merge($sectorFields, $fields));

        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, $allFields);
        // Add one empty example row
        fputcsv($handle, array_fill(0, count($allFields), ''));
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    // ─── Cleanup ────────────────────────────────────────────────────────


}
