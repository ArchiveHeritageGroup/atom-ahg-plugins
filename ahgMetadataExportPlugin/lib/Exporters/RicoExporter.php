<?php

/**
 * RicoExporter - RIC-O (Records in Contexts Ontology) Exporter
 *
 * Exports archival descriptions to RIC-O RDF format following the
 * ICA Records in Contexts standard.
 *
 * @see https://www.ica.org/standards/RiC/ontology
 *
 * @package    ahgMetadataExportPlugin
 * @subpackage Exporters
 * @author     The Archive and Heritage Group (Pty) Ltd
 */

namespace AhgMetadataExport\Exporters;

use Illuminate\Database\Capsule\Manager as DB;

class RicoExporter extends AbstractRdfExporter
{
    /**
     * RIC-O namespace
     */
    public const NS_RICO = 'https://www.ica.org/standards/RiC/ontology#';

    /**
     * Level of description mapping from ISAD(G) to RIC-O types
     */
    protected $levelMap = [
        'Fonds' => 'RecordSet',
        'fonds' => 'RecordSet',
        'Subfonds' => 'RecordSet',
        'subfonds' => 'RecordSet',
        'Collection' => 'RecordSet',
        'collection' => 'RecordSet',
        'Series' => 'RecordSet',
        'series' => 'RecordSet',
        'Subseries' => 'RecordSet',
        'subseries' => 'RecordSet',
        'File' => 'RecordSet',
        'file' => 'RecordSet',
        'Item' => 'Record',
        'item' => 'Record',
        'Part' => 'RecordPart',
        'Record group' => 'RecordSet',
    ];

    /**
     * {@inheritdoc}
     */
    protected function initializePrefixes(): void
    {
        $this->prefixes = [
            'rico' => self::NS_RICO,
            'rdf' => 'http://www.w3.org/1999/02/22-rdf-syntax-ns#',
            'rdfs' => 'http://www.w3.org/2000/01/rdf-schema#',
            'xsd' => 'http://www.w3.org/2001/XMLSchema#',
            'owl' => 'http://www.w3.org/2002/07/owl#',
            'skos' => 'http://www.w3.org/2004/02/skos/core#',
            'dc' => 'http://purl.org/dc/elements/1.1/',
            'dcterms' => 'http://purl.org/dc/terms/',
        ];
    }

    /**
     * {@inheritdoc}
     */
    protected function initializeContext(): void
    {
        $this->context = [
            'rico' => self::NS_RICO,
            'rdf' => 'http://www.w3.org/1999/02/22-rdf-syntax-ns#',
            'rdfs' => 'http://www.w3.org/2000/01/rdf-schema#',
            'xsd' => 'http://www.w3.org/2001/XMLSchema#',
            'skos' => 'http://www.w3.org/2004/02/skos/core#',
            'owl' => 'http://www.w3.org/2002/07/owl#',
            'openricx' => 'https://openric.org/ns/ext/v1#',
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function getFormat(): string
    {
        return 'rico';
    }

    /**
     * {@inheritdoc}
     */
    public function getFormatName(): string
    {
        return 'RIC-O';
    }

    /**
     * {@inheritdoc}
     */
    public function getSector(): string
    {
        return 'Archives';
    }

    /**
     * {@inheritdoc}
     */
    public function getSupportedResourceTypes(): array
    {
        return ['QubitInformationObject', 'QubitRepository', 'QubitActor'];
    }

    protected function buildGraph($resource): array
    {
        // Repositories and authority records (#297). QubitRepository extends
        // QubitActor, so it is tested first.
        if ($resource instanceof \QubitRepository) {
            return $this->buildAgentNode((int) $resource->id, true);
        }
        if ($resource instanceof \QubitActor) {
            return $this->buildAgentNode((int) $resource->id, false);
        }

        // Build main record/recordset
        $graph = $this->buildRecordNode($resource);

        // The parent, when the caller allows it to be named (#297): a flat bulk
        // export keeps the hierarchy this way instead of nesting children.
        $allowedParent = $this->options['allowedParent'] ?? null;
        $parentId = (int) ($resource->parentId ?? 0);
        if (is_callable($allowedParent) && $parentId > 1 && $allowedParent($parentId)) {
            $parentSlug = DB::table('slug')->where('object_id', $parentId)->value('slug');
            $graph['rico:isOrWasIncludedIn'] = ['@id' => rtrim($this->baseUri, '/').'/record/'.($parentSlug ?: $parentId)];
        }

        // Add children if requested
        if ($this->options['includeChildren']) {
            $graph['rico:includesOrIncluded'] = $this->buildChildren($resource, 1);
        }

        return $graph;
    }

    /**
     * RiC-O node for an authority record (rico:Person, rico:CorporateBody or
     * rico:Family) or a repository (rico:CorporateBody). The @id matches the one
     * record nodes already use for creators (/agent/ID) and holders
     * (/repository/ID), so a bulk graph of records and agents joins up (#297).
     */
    protected function buildAgentNode(int $id, bool $isRepository): array
    {
        $actor = DB::table('actor')->where('id', $id)->first();
        if (!$actor) {
            return [];
        }
        $culture = \AtomExtensions\Helpers\CultureHelper::getCulture();
        $i18n = DB::table('actor_i18n')->where('id', $id)->where('culture', $culture)->first()
            ?: DB::table('actor_i18n')->where('id', $id)->first();

        $base = rtrim($this->baseUri, '/');
        $types = [131 => 'CorporateBody', 132 => 'Person', 133 => 'Family'];
        $node = [
            '@id' => $base.($isRepository ? '/repository/' : '/agent/').$id,
            '@type' => 'rico:'.($isRepository ? 'CorporateBody' : ($types[(int) $actor->entity_type_id] ?? 'Agent')),
        ];
        $slug = DB::table('slug')->where('object_id', $id)->value('slug');
        if ($slug) {
            $node['rdfs:seeAlso'] = ['@id' => $base.($isRepository ? '/repository/' : '/actor/').$slug];
        }

        $name = $i18n->authorized_form_of_name ?? null;
        if ($name) {
            $node['rico:name'] = $name;
            $node['rico:hasOrHadAgentName'] = ['@type' => 'rico:AgentName', 'rico:textualValue' => $name];
        }
        $identifier = $isRepository
            ? DB::table('repository')->where('id', $id)->value('identifier')
            : ($actor->description_identifier ?? null);
        if ($identifier) {
            $node['rico:identifier'] = ['@type' => 'rico:Identifier', 'rico:textualValue' => $identifier];
        }
        $text = function (string $column) use ($i18n): string {
            return trim((string) ($i18n->{$column} ?? ''));
        };
        if ('' !== $text('dates_of_existence')) {
            $node['rico:isAssociatedWithDate'] = ['@type' => 'rico:Date', 'rico:expressedDate' => $text('dates_of_existence')];
        }
        if ('' !== $text('history')) {
            $node['rico:history'] = $text('history');
        }
        if ('' !== $text('legal_status')) {
            $node['rico:hasOrHadLegalStatus'] = ['@type' => 'rico:LegalStatus', 'rico:name' => $text('legal_status')];
        }
        if ('' !== $text('functions')) {
            $node['rico:generalDescription'] = $text('functions');
        }
        if ('' !== $text('places')) {
            $node['rico:descriptiveNote'] = $text('places');
        }

        if ($isRepository) {
            $contact = DB::table('contact_information')->where('actor_id', $id)->where('primary_contact', 1)->first()
                ?: DB::table('contact_information')->where('actor_id', $id)->first();
            if ($contact && (!empty($contact->city) || !empty($contact->country_code))) {
                $place = array_filter([$contact->street_address ?? null, $contact->city ?? null, $contact->region ?? null, $contact->country_code ?? null]);
                $node['rico:hasOrHadLocation'] = ['@type' => 'rico:Place', 'rico:name' => implode(', ', $place)];
            }
        }

        return $node;
    }

    /**
     * Build RIC-O record or recordset node
     *
     * @param mixed $resource
     * @param int   $depth
     *
     * @return array
     */
    protected function buildRecordNode($resource, int $depth = 0): array
    {
        $level = $this->getLevelOfDescription($resource);
        $type = $this->mapLevelToType($level);

        $node = [
            '@id' => $this->createUri($resource, 'record'),
            '@type' => 'rico:'.$type,
        ];

        // Identifier
        $identifier = $resource->identifier ?? $this->getIdentifier($resource);
        if ($identifier) {
            $node['rico:identifier'] = [
                '@type' => 'rico:Identifier',
                'rico:textualValue' => $identifier,
            ];
        }

        // Title
        $title = $this->getValue($resource, 'title');
        if ($title) {
            $node['rico:title'] = [
                '@type' => 'rico:Title',
                'rico:textualValue' => $title,
                'rico:isOrWasMainTitleOf' => ['@id' => $node['@id']],
            ];
        }

        // Name (alternative to title for display)
        if ($title) {
            $node['rico:name'] = $title;
        }

        // Description / Scope and Content
        $scopeContent = $this->getValue($resource, 'scopeAndContent');
        if ($scopeContent) {
            $node['rico:scopeAndContent'] = $scopeContent;
        }

        // Dates
        $this->addDates($node, $resource);

        // Extent
        $extent = $this->getValue($resource, 'extentAndMedium');
        if ($extent) {
            $node['rico:hasExtent'] = [
                '@type' => 'rico:RecordSetExtent',
                'rico:textualValue' => $extent,
            ];
        }

        // Creators
        $this->addCreators($node, $resource);

        // Access conditions
        $accessConditions = $this->getValue($resource, 'accessConditions');
        if ($accessConditions) {
            $node['rico:conditionsOfAccess'] = $accessConditions;
        }

        // Reproduction conditions
        $reproConditions = $this->getValue($resource, 'reproductionConditions');
        if ($reproConditions) {
            $node['rico:conditionsOfUse'] = $reproConditions;
        }

        // Language
        $this->addLanguages($node, $resource);

        // Repository (custodian)
        $this->addRepository($node, $resource);

        // Arrangement
        $arrangement = $this->getValue($resource, 'arrangement');
        if ($arrangement) {
            $node['rico:structure'] = $arrangement;
        }

        // Related materials
        $related = $this->getValue($resource, 'relatedUnitsOfDescription');
        if ($related) {
            $node['rico:isAssociatedWithRecord'] = [
                '@type' => 'rico:Record',
                'rdfs:comment' => $related,
            ];
        }

        // History (administrative/biographical)
        $this->addHistory($node, $resource);

        // Accessions the record came in through (#259)
        if (!empty($this->options['includeAccessions'])) {
            $this->addAccessions($node, $resource);
        }

        // Digital objects (instantiations)
        if ($this->options['includeDigitalObjects']) {
            $this->addInstantiations($node, $resource);
        }

        // Subjects
        $this->addSubjects($node, $resource);

        // Places
        $this->addPlacesRico($node, $resource);

        // Functions the record documents (#258)
        $this->addFunctions($node, $resource);

        // Record state
        $status = null;
        try {
            $status = $resource->getPublicationStatus();
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // Ignore - publication status may not be available
        }
        if ($status) {
            $node['rico:hasRecordState'] = (string) $status;
        }

        return $node;
    }

    /**
     * Build children recursively
     *
     * @param mixed $resource
     * @param int   $depth
     *
     * @return array
     */
    protected function buildChildren($resource, int $depth): array
    {
        $children = [];

        // Check depth limit
        if ($this->options['maxDepth'] > 0 && $depth > $this->options['maxDepth']) {
            return $children;
        }

        $childResources = $this->getChildResources($resource);

        foreach ($childResources as $child) {
            // Check draft status
            if (!$this->options['includeDrafts']) {
                $status = null;
                try {
                    $status = $child->getPublicationStatus();
                } catch (\Exception $e) {
                    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                    // Ignore - publication status may not be available
                }
                if ($status && 'Draft' === (string) $status) {
                    continue;
                }
            }

            $childNode = $this->buildRecordNode($child, $depth);

            // Add hierarchical relationship
            $childNode['rico:isOrWasIncludedIn'] = ['@id' => $this->createUri($resource, 'record')];

            // Recursively add grandchildren
            if ($this->options['includeChildren']) {
                $grandchildren = $this->buildChildren($child, $depth + 1);
                if (!empty($grandchildren)) {
                    $childNode['rico:includesOrIncluded'] = $grandchildren;
                }
            }

            $children[] = $childNode;
        }

        return $children;
    }

    /**
     * Add dates to node
     *
     * @param array $node
     * @param mixed $resource
     */
    protected function addDates(array &$node, $resource): void
    {
        $dateRange = $this->getDateRange($resource);

        if ($dateRange['start']) {
            $node['rico:beginningDate'] = [
                '@type' => 'rico:SingleDate',
                'rico:normalizedDateValue' => $this->formatDate($dateRange['start'], 'Y-m-d'),
            ];
        }

        if ($dateRange['end']) {
            $node['rico:endDate'] = [
                '@type' => 'rico:SingleDate',
                'rico:normalizedDateValue' => $this->formatDate($dateRange['end'], 'Y-m-d'),
            ];
        }

        // Date expression (display)
        if ($dateRange['display']) {
            $node['rico:date'] = [
                '@type' => 'rico:DateRange',
                'rico:expressedDate' => $dateRange['display'],
            ];
        }
    }

    /**
     * Add creators to node
     *
     * @param array $node
     * @param mixed $resource
     */
    protected function addCreators(array &$node, $resource): void
    {
        $creators = $this->getCreators($resource);

        foreach ($creators as $creator) {
            if (!$creator['name']) {
                continue;
            }

            $agentType = $this->mapCreatorType($creator['type'] ?? null);
            $agentUri = $this->createAgentUri($creator);

            $agentNode = [
                '@id' => $agentUri,
                '@type' => 'rico:'.$agentType,
                'rico:name' => $creator['name'],
            ];

            // Link the agent to the record with its details embedded. A nested
            // @graph inside the record node is a named graph in JSON-LD, so RDF
            // readers left the agent's name and type out of the record's graph.
            $node['rico:hasOrHadCreator'][] = $agentNode;
        }
    }

    /**
     * Map creator type to RIC-O agent type
     *
     * @param string|null $type
     *
     * @return string
     */
    protected function mapCreatorType(?string $type): string
    {
        switch ($type) {
            case 'Corporate body':
            case 'corporate':
                return 'CorporateBody';
            case 'Family':
            case 'family':
                return 'Family';
            case 'Person':
            case 'person':
            default:
                return 'Person';
        }
    }

    /**
     * Create URI for agent
     *
     * @param array $creator
     *
     * @return string
     */
    protected function createAgentUri(array $creator): string
    {
        if (isset($creator['id'])) {
            return $this->baseUri.'/agent/'.$creator['id'];
        }

        // Generate from name
        $slug = preg_replace('/[^a-zA-Z0-9]/', '_', $creator['name'] ?? 'agent');

        return $this->baseUri.'/agent/'.$slug;
    }

    /**
     * Add languages to node
     *
     * @param array $node
     * @param mixed $resource
     */
    protected function addLanguages(array &$node, $resource): void
    {
        if (method_exists($resource, 'getLanguage')) {
            $languages = $resource->getLanguage();
            foreach ($languages as $lang) {
                $langNode = [
                    '@type' => 'rico:Language',
                ];

                if (isset($lang->code)) {
                    $langNode['rico:identifier'] = $lang->code;
                }
                if (isset($lang->name)) {
                    $langNode['rico:name'] = $lang->name;
                }

                if (!isset($node['rico:hasOrHadLanguage'])) {
                    $node['rico:hasOrHadLanguage'] = [];
                }
                $node['rico:hasOrHadLanguage'][] = $langNode;
            }
        }
    }

    /**
     * Add repository to node
     *
     * @param array $node
     * @param mixed $resource
     */
    protected function addRepository(array &$node, $resource): void
    {
        $repo = $this->getRepository($resource);

        if (!$repo || !$repo['name']) {
            return;
        }

        $repoUri = $this->baseUri.'/repository/'.($repo['id'] ?? 'unknown');

        $node['rico:isOrWasHeldBy'] = [
            '@id' => $repoUri,
            '@type' => 'rico:CorporateBody',
            'rico:name' => $repo['name'],
        ];

        if ($repo['identifier']) {
            $node['rico:isOrWasHeldBy']['rico:identifier'] = $repo['identifier'];
        }
    }

    /**
     * Add history (administrative/biographical)
     *
     * @param array $node
     * @param mixed $resource
     */
    protected function addHistory(array &$node, $resource): void
    {
        // Get from creators
        $creators = $this->getCreators($resource);
        foreach ($creators as $creator) {
            if (isset($creator['id'])) {
                try {
                    $actor = \QubitActor::getById($creator['id']);
                    if ($actor) {
                        $history = $this->getValue($actor, 'history');
                        if ($history) {
                            $node['rico:history'] = $history;
                            break;
                        }
                    }
                } catch (\Exception $e) {
                    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                    // Ignore
                }
            }
        }
    }

    /**
     * Each linked accession as a rico:Event of type Accession, with its source
     * agents as participants (#259). Reads the accession provenance service of
     * ahgAccessionManagePlugin when that plugin is present; confidential CAAIS
     * sources are already left out there. Fails soft.
     */
    protected function addAccessions(array &$node, $resource): void
    {
        $ioId = (int) ($resource->id ?? 0);
        $file = dirname(__DIR__, 3).'/ahgAccessionManagePlugin/lib/Services/ProvenanceProposalService.php';
        if ($ioId <= 0 || !is_file($file)) {
            return;
        }

        try {
            if (!class_exists('AhgAccessionManage\\Services\\ProvenanceProposalService', false)) {
                require_once $file;
            }
            $events = [];
            foreach ((new \AhgAccessionManage\Services\ProvenanceProposalService())->sourcesFor($ioId) as $a) {
                $event = [
                    '@id' => $this->baseUri.'/accession/'.$a['id'],
                    '@type' => 'rico:Event',
                    'rico:hasEventType' => ['@type' => 'rico:EventType', 'rico:name' => 'Accession'],
                    'rico:name' => 'Accession '.$a['identifier'],
                    'rico:identifier' => ['@type' => 'rico:Identifier', 'rico:textualValue' => $a['identifier']],
                ];
                if (!empty($a['date'])) {
                    $event['rico:date'] = ['@type' => 'rico:SingleDate', 'rico:normalizedDateValue' => $a['date']];
                }
                if (!empty($a['method'])) {
                    $event['rico:descriptiveNote'] = 'Acquisition method: '.$a['method'];
                }
                $participants = [];
                foreach ($a['sources'] as $s) {
                    $participants[] = [
                        '@id' => $this->createAgentUri(['id' => $s['id']]),
                        '@type' => 'rico:Agent',
                        'rico:name' => $s['name'],
                    ];
                }
                if ($participants) {
                    $event['rico:hasOrHadParticipant'] = $participants;
                }
                $events[] = $event;
            }
            if ($events) {
                $node['rico:isAssociatedWithEvent'] = $events;
            }
        } catch (\Throwable $e) {
            error_log('rico accessions: '.$e->getMessage());
        }
    }

    /**
     * Add instantiations (digital objects)
     *
     * @param array $node
     * @param mixed $resource
     */
    protected function addInstantiations(array &$node, $resource): void
    {
        $digitalObjects = $this->getDigitalObjects($resource);

        if (empty($digitalObjects)) {
            return;
        }

        $node['rico:hasOrHadInstantiation'] = [];

        foreach ($digitalObjects as $do) {
            $instUri = $this->baseUri.'/instantiation/'.($do->id ?? uniqid());

            $instantiation = [
                '@id' => $instUri,
                '@type' => 'rico:Instantiation',
            ];

            // Name
            if (isset($do->name)) {
                $instantiation['rico:name'] = $do->name;
            }

            // Format
            if (isset($do->mimeType)) {
                $instantiation['rico:hasOrHadRepresentationType'] = $do->mimeType;
            }

            // Extent (file size)
            if (isset($do->byteSize)) {
                $instantiation['rico:hasExtent'] = [
                    '@type' => 'rico:InstantiationExtent',
                    'rico:textualValue' => $this->formatFileSize($do->byteSize),
                ];
            }

            // Identifier (checksum)
            if (isset($do->checksum)) {
                $instantiation['rico:identifier'] = [
                    '@type' => 'rico:Identifier',
                    'rico:textualValue' => $do->checksum,
                    'rico:type' => 'checksum',
                ];
            }

            // Link (URI)
            if (isset($do->path)) {
                $instantiation['rico:isAvailableAt'] = rtrim($this->baseUri, '/').'/'.ltrim($do->path, '/');
            }

            $node['rico:hasOrHadInstantiation'][] = $instantiation;
        }
    }

    /**
     * Add subjects to node
     *
     * @param array $node
     * @param mixed $resource
     */
    protected function addSubjects(array &$node, $resource): void
    {
        $subjects = $this->getSubjects($resource);

        if (empty($subjects)) {
            return;
        }

        $node['rico:hasSubject'] = [];

        foreach ($subjects as $subject) {
            $node['rico:hasSubject'][] = [
                '@type' => 'skos:Concept',
                'skos:prefLabel' => $subject,
            ];
        }
    }

    /**
     * Add places to node
     *
     * @param array $node
     * @param mixed $resource
     */
    protected function addPlacesRico(array &$node, $resource): void
    {
        $nodes = [];
        $placeService = $this->placeService();

        try {
            if (method_exists($resource, 'getPlaceAccessPoints')) {
                foreach ($resource->getPlaceAccessPoints() as $point) {
                    $term = $point->term ?? null; // Propel serves getTerm() through __call, so method_exists() is false
                    if (!$term) {
                        continue;
                    }
                    // Full place (dated names, authority links, coordinates) from
                    // ahgPlacePlugin when present (#260); otherwise the name only.
                    if ($placeService) {
                        try {
                            $graph = $placeService->rico((int) $term->id, $this->baseUri)['@graph'] ?? [];
                            if (!empty($graph[0])) {
                                $nodes[] = $graph[0];
                                continue;
                            }
                        } catch (\Throwable $e) {
                            error_log('rico place '.$term->id.': '.$e->getMessage());
                        }
                    }
                    $name = $term->getName(['culture' => \AtomExtensions\Helpers\CultureHelper::getCulture()]);
                    if ($name) {
                        $nodes[] = ['@type' => 'rico:Place', 'rico:name' => $name];
                    }
                }
            }
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
        }

        if ($nodes) {
            $node['rico:hasOrHadAllMembersWithPlace'] = $nodes;
        }
    }

    /**
     * The functions a record documents (#258): base AtoM function relations and,
     * when ahgRecordsManagePlugin is present, the function of the file plan class
     * the record was declared under. Each function is a rico:ActivityType; the
     * record documents the activity of that type, as in the RiC Manage export.
     */
    protected function addFunctions(array &$node, $resource): void
    {
        $ioId = (int) ($resource->id ?? 0);
        if ($ioId <= 0) {
            return;
        }
        try {
            $ids = \Illuminate\Database\Capsule\Manager::table('relation as r')->join('function_object as f', 'f.id', '=', 'r.subject_id')
                ->where('r.object_id', $ioId)->pluck('f.id')->map('intval')->all();
            $file = dirname(__DIR__, 3).'/ahgRecordsManagePlugin/lib/Services/FunctionLinkService.php';
            if (is_file($file)) {
                if (!class_exists('AhgRecordsManage\\Services\\FunctionLinkService', false)) {
                    require_once $file;
                }
                $ctx = (new \AhgRecordsManage\Services\FunctionLinkService())->contextForRecord($ioId);
                if (!empty($ctx['function_id'])) {
                    $ids[] = (int) $ctx['function_id'];
                }
            }
            $culture = \AtomExtensions\Helpers\CultureHelper::getCulture();
            foreach (array_unique($ids) as $fid) {
                $name = (string) (\Illuminate\Database\Capsule\Manager::table('function_object_i18n')->where('id', $fid)->where('culture', $culture)->value('authorized_form_of_name')
                    ?: \Illuminate\Database\Capsule\Manager::table('function_object_i18n')->where('id', $fid)->value('authorized_form_of_name'));
                // Same address as the function's own RiC-O (FunctionContextService::exportRicO):
                // the function page, by slug; /function/ID only when it has no slug.
                $fSlug = DB::table('slug')->where('object_id', $fid)->value('slug');
                $fUri = rtrim($this->baseUri, '/').($fSlug ? '/'.$fSlug : '/function/'.$fid);
                $node['rico:documents'][] = [
                    '@id' => $fUri.'#activity',
                    '@type' => 'rico:Activity',
                    'rico:name' => $name,
                    'rico:hasActivityType' => ['@id' => $fUri, '@type' => 'rico:ActivityType', 'rico:name' => $name],
                ];
            }
        } catch (\Throwable $e) {
            error_log('rico functions: '.$e->getMessage());
        }
    }

    /**
     * ahgPlacePlugin's place service, when that plugin is installed and enabled.
     */
    protected function placeService()
    {
        static $svc = false;
        if (false !== $svc) {
            return $svc;
        }
        $svc = null;
        $file = dirname(__DIR__, 3).'/ahgPlacePlugin/lib/Services/PlaceService.php';
        try {
            if (is_file($file) && \Illuminate\Database\Capsule\Manager::table('atom_plugin')
                ->where('name', 'ahgPlacePlugin')->where('is_enabled', 1)->exists()) {
                if (!class_exists('AhgPlacePlugin\\Services\\PlaceService', false)) {
                    require_once $file;
                }
                $svc = new \AhgPlacePlugin\Services\PlaceService();
            }
        } catch (\Throwable $e) {
            $svc = null;
        }

        return $svc;
    }

    /**
     * Map ISAD(G) level to RIC-O type
     *
     * @param string|null $level
     *
     * @return string
     */
    protected function mapLevelToType(?string $level): string
    {
        if (!$level) {
            return 'Record';
        }

        return $this->levelMap[$level] ?? 'Record';
    }

    /**
     * Get child resources
     *
     * @param mixed $resource
     *
     * @return array
     */
    protected function getChildResources($resource): array
    {
        if (method_exists($resource, 'getChildren')) {
            $children = $resource->getChildren();
            // QubitQuery has no toArray() and is not an array, but it is iterable: reading it
            // as a list keeps the children and digital objects that were silently dropped.
            return (is_array($children) ? $children : ($children instanceof \Traversable ? iterator_to_array($children, false) : []));
        }

        return [];
    }

    /**
     * Format file size for display
     *
     * @param int $bytes
     *
     * @return string
     */
    protected function formatFileSize(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            ++$i;
        }

        return round($bytes, 2).' '.$units[$i];
    }

    /**
     * {@inheritdoc}
     */
    protected function getDateRange($resource): array
    {
        $start = null;
        $end = null;
        $display = null;

        try {
            $dates = $resource->getDates();
            foreach ($dates as $dateObj) {
                try {
                    $start = $dateObj->startDate;
                } catch (\Exception $e) {
                    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                    // Ignore
                }
                try {
                    $end = $dateObj->endDate;
                } catch (\Exception $e) {
                    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                    // Ignore
                }
                try {
                    $display = $dateObj->getDate(['culture' => \AtomExtensions\Helpers\CultureHelper::getCulture()]);
                } catch (\Exception $e) {
                    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                    // Ignore
                }
                break;
            }
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // Ignore
        }

        return [
            'start' => $start,
            'end' => $end,
            'display' => $display,
        ];
    }

    /**
     * {@inheritdoc}
     */
    protected function getDigitalObjects($resource): array
    {
        if (!$this->options['includeDigitalObjects']) {
            return [];
        }

        try {
            $objects = $resource->getDigitalObjects();
            // QubitQuery has no toArray() and is not an array, but it is iterable: reading it
            // as a list keeps the children and digital objects that were silently dropped.
            return (is_array($objects) ? $objects : ($objects instanceof \Traversable ? iterator_to_array($objects, false) : []));
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Format date
     *
     * @param mixed  $date
     * @param string $format
     *
     * @return string|null
     */
    protected function formatDate($date, string $format = 'Y-m-d'): ?string
    {
        if (!$date) {
            return null;
        }

        if ($date instanceof \DateTime) {
            return $date->format($format);
        }

        if (is_string($date)) {
            try {
                $dt = new \DateTime($date);

                return $dt->format($format);
            } catch (\Exception $e) {
                return $date;
            }
        }

        return null;
    }
}
