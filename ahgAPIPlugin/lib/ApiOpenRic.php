<?php

use Illuminate\Database\Capsule\Manager as DB;

/**
 * The OpenRiC profile of the REST API: the same reads, answered as RiC-O 1.1
 * JSON-LD in the shape of the OpenRiC mapping (openric.org, spec/mapping.md),
 * so a client that reads OpenRiC (the AHG Archives MCP among them) reads this
 * catalogue the same way.
 *
 * Asked for with ?profile=openric or an Accept header naming application/ld+json.
 * Without either, every endpoint answers in its usual shape.
 *
 * The mapping is done last, from the payload the endpoint would otherwise
 * return, so visibility, redaction, AI exclusion and file withholding have
 * already been applied: the profile can only ever show less, never more.
 */
class ApiOpenRic
{
    public const CONTEXT = [
        'rico' => 'https://www.ica.org/standards/RiC/ontology#',
        'openric' => 'https://openric.org/ns/v1#',
        'openricx' => 'https://openric.org/ns/ext/v1#',
        'xsd' => 'http://www.w3.org/2001/XMLSchema#',
        'skos' => 'http://www.w3.org/2004/02/skos/core#',
    ];

    /** ISAD(G) level => RiC class (mapping 6.1); anything else is a Record. */
    private const LEVEL_CLASS = [
        'fonds' => 'rico:RecordSet', 'subfonds' => 'rico:RecordSet', 'collection' => 'rico:RecordSet',
        'series' => 'rico:RecordSet', 'subseries' => 'rico:RecordSet', 'file' => 'rico:RecordSet',
        'item' => 'rico:Record', 'part' => 'rico:RecordPart',
    ];

    /** ISAAR entity type term id => RiC class (mapping 6.2). */
    private const ENTITY_CLASS = [131 => 'rico:CorporateBody', 132 => 'rico:Person', 133 => 'rico:Family'];

    private const ENTITY_NAME_CLASS = ['corporate body' => 'rico:CorporateBody', 'person' => 'rico:Person', 'family' => 'rico:Family'];

    private const DATE_TYPE = 'https://openric.org/vocab/date-type/';

    /** Whether the caller asked for the OpenRiC profile. */
    public static function wanted($request): bool
    {
        if ('openric' === strtolower((string) $request->getParameter('profile', ''))) {
            return true;
        }

        return false !== stripos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/ld+json');
    }

    /** Answer with a bare JSON-LD document (no success envelope), as OpenRiC servers do. */
    public static function respond($action, array $doc)
    {
        $response = $action->getResponse();
        $response->setStatusCode(200);
        $response->setContentType('application/ld+json; charset=utf-8');

        return $action->renderText(json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /** The catalogue's public address, where each record's page lives at /<slug>. */
    public static function base($request): string
    {
        return rtrim($request->getUriPrefix().$request->getRelativeUrlRoot(), '/');
    }

    public static function recordClass(?string $level): string
    {
        return self::LEVEL_CLASS[strtolower(trim((string) $level))] ?? 'rico:Record';
    }

    /**
     * A description, from the full read payload (descriptionsReadAction).
     *
     * @param array $children visible children as [['slug', 'title', 'level_of_description', 'identifier']]
     */
    public static function record(array $d, string $base, string $culture, array $children = []): array
    {
        $doc = [
            '@context' => self::CONTEXT,
            '@id' => $base.'/'.$d['slug'],
            '@type' => self::recordClass($d['level_of_description'] ?? null),
        ];
        if (!empty($d['level_of_description'])) {
            $doc['rico:type'] = (string) $d['level_of_description'];
        }
        self::put($doc, 'rico:identifier', $d['identifier'] ?? null);
        if (null !== ($d['title'] ?? null) && '' !== $d['title']) {
            $doc['rico:title'] = ['@value' => (string) $d['title'], '@language' => $culture];
        }
        self::put($doc, 'rico:scopeAndContent', $d['scope_and_content'] ?? null);
        self::put($doc, 'rico:history', $d['archival_history'] ?? null);
        self::put($doc, 'rico:structure', $d['arrangement'] ?? null);
        self::put($doc, 'rico:conditionsOfAccess', $d['access_conditions'] ?? null);
        self::put($doc, 'rico:conditionsOfUse', $d['reproduction_conditions'] ?? null);
        if (!empty($d['extent_and_medium'])) {
            $doc['rico:hasExtent'] = ['@type' => 'rico:RecordResourceExtent', 'rico:textualValue' => (string) $d['extent_and_medium']];
        }

        $ranges = [];
        foreach ((array) ($d['dates'] ?? []) as $date) {
            if ($range = self::dateRange($date)) {
                $ranges[] = $range;
            }
        }
        if ($ranges) {
            $doc['openricx:hasDateRangeSet'] = $ranges;
        }

        $creators = [];
        $subjects = [];
        foreach ((array) ($d['names'] ?? []) as $n) {
            $agent = self::agentRef($n['slug'] ?? null, $n['name'] ?? null, null, $base);
            if (!$agent) {
                continue;
            }
            if ('creation' === strtolower((string) ($n['relation_type'] ?? ''))) {
                $creators[] = $agent;
            } else {
                $subjects[] = $agent;
            }
        }
        foreach ((array) ($d['subjects'] ?? []) as $t) {
            if ($name = self::termName($t)) {
                $subjects[] = ['@type' => 'skos:Concept', 'rico:name' => $name];
            }
        }
        foreach ((array) ($d['places'] ?? []) as $t) {
            if ($name = self::termName($t)) {
                $subjects[] = ['@type' => 'rico:Place', 'rico:name' => $name];
            }
        }
        if ($creators) {
            $doc['rico:hasCreator'] = $creators;
        }
        if ($subjects) {
            $doc['rico:hasOrHadSubject'] = $subjects;
        }

        if (!empty($d['repository_id']) && $holder = self::holder((int) $d['repository_id'], $base, $culture)) {
            $doc['rico:hasOrHadHolder'] = $holder;
        }

        // The hierarchy holds only ancestors this caller may see; the nearest is the parent when visible.
        $ancestors = array_values((array) ($d['hierarchy'] ?? []));
        if ($ancestors) {
            $up = end($ancestors);
            $ref = ['@id' => $base.'/'.$up['slug']];
            if (!empty($up['title'])) {
                $ref['rico:title'] = (string) $up['title'];
            }
            $doc['rico:isOrWasIncludedIn'] = $ref;
            if ((int) ($up['id'] ?? 0) === (int) ($d['parent_id'] ?? -1)) {
                $doc['rico:isDirectlyIncludedIn'] = ['@id' => $ref['@id']];
            }
        }
        if ($children) {
            $doc['rico:includesOrIncluded'] = array_map(fn ($c) => self::listItem($c, $base), $children);
        }

        // Files: only those whose reference copy the read already left in place
        // (a thumbnail alone, as a file embargo may allow, is not an instantiation).
        $files = [];
        foreach ((array) ($d['digital_objects'] ?? []) as $o) {
            $link = $o['reference_url'] ?? null;
            if (!$link) {
                continue;
            }
            $file = [
                '@id' => self::absolute($link, $base),
                '@type' => 'rico:Instantiation',
                'rico:title' => (string) ($o['name'] ?? ('File '.$o['id'])),
            ];
            if (!empty($o['mime_type']) && preg_match('#^[a-zA-Z0-9!\#$&^_.+-]+/[a-zA-Z0-9!\#$&^_.+-]+$#', (string) $o['mime_type'])) {
                $file['openricx:hasMimeType'] = (string) $o['mime_type'];
            }
            $files[] = $file;
        }
        if ($files) {
            $doc['rico:hasOrHadDigitalInstantiation'] = $files;
        }

        return $doc;
    }

    /** A list of descriptions (browse or search), as openricx:RecordList. */
    public static function recordList(array $rows, int $total, int $limit, int $skip, string $base): array
    {
        return [
            '@context' => self::CONTEXT,
            '@type' => 'openricx:RecordList',
            'openric:total' => $total,
            'openric:limit' => $limit,
            'openric:skip' => $skip,
            'openric:items' => array_values(array_map(fn ($r) => self::listItem($r, $base), array_filter($rows, fn ($r) => !empty($r['slug'])))),
        ];
    }

    /** An authority record, from authoritiesReadAction's payload. */
    public static function agent(array $a, string $base, string $culture): array
    {
        $doc = [
            '@context' => self::CONTEXT,
            '@id' => $base.'/'.$a['slug'],
            '@type' => self::ENTITY_NAME_CLASS[strtolower((string) ($a['entity_type'] ?? ''))] ?? 'rico:Agent',
        ];
        if (!empty($a['authorized_form_of_name'])) {
            $doc['rico:name'] = ['@value' => (string) $a['authorized_form_of_name'], '@language' => $culture];
        }
        self::put($doc, 'rico:history', $a['history'] ?? null);
        if (!empty($a['dates_of_existence'])) {
            // Held as free text in AtoM: rico:date on the agent (mapping 7.3, 5.2.1).
            $doc['rico:date'] = (string) $a['dates_of_existence'];
        }
        if (!empty($a['places'])) {
            $doc['rico:isAssociatedWithPlace'] = ['@type' => 'rico:Place', 'rico:name' => (string) $a['places']];
        }
        if (!empty($a['functions'])) {
            $doc['openricx:hasOccupation'] = (string) $a['functions'];
        }

        return $doc;
    }

    /** A list of authority records, as openricx:AgentList. */
    public static function agentList(array $rows, int $total, int $limit, int $skip, string $base): array
    {
        $items = [];
        foreach ($rows as $r) {
            if (!empty($r['slug'])) {
                $items[] = self::agentRef($r['slug'], $r['authorized_form_of_name'] ?? null, $r['entity_type'] ?? null, $base);
            }
        }

        return [
            '@context' => self::CONTEXT,
            '@type' => 'openricx:AgentList',
            'openric:total' => $total,
            'openric:limit' => $limit,
            'openric:skip' => $skip,
            'openric:items' => $items,
        ];
    }

    private static function listItem(array $r, string $base): array
    {
        $item = ['@id' => $base.'/'.$r['slug'], '@type' => self::recordClass($r['level_of_description'] ?? null)];
        if (!empty($r['identifier'])) {
            $item['rico:identifier'] = (string) $r['identifier'];
        }
        $item['rico:title'] = isset($r['title']) && '' !== $r['title'] ? (string) $r['title'] : null;
        if (!empty($r['level_of_description'])) {
            $item['rico:type'] = (string) $r['level_of_description'];
        }

        return $item;
    }

    private static function agentRef(?string $slug, ?string $name, ?string $entityType, string $base): ?array
    {
        if (!$slug && !$name) {
            return null;
        }
        $ref = [];
        if ($slug) {
            $ref['@id'] = $base.'/'.$slug;
        }
        $ref['@type'] = self::ENTITY_NAME_CLASS[strtolower((string) $entityType)] ?? 'rico:Agent';
        if ($name) {
            $ref['rico:name'] = $name;
        }

        return $ref;
    }

    private static function holder(int $repositoryId, string $base, string $culture): ?array
    {
        $row = DB::table('actor as a')
            ->leftJoin('actor_i18n as ai', fn ($j) => $j->on('ai.id', '=', 'a.id')->where('ai.culture', '=', $culture))
            ->leftJoin('slug as s', 's.object_id', '=', 'a.id')
            ->where('a.id', $repositoryId)->first(['s.slug', 'ai.authorized_form_of_name'])
        ;
        if (!$row) {
            return null;
        }
        $ref = ['@type' => 'rico:CorporateBody'];
        if ($row->slug) {
            $ref = ['@id' => $base.'/'.$row->slug] + $ref;
        }
        if ($row->authorized_form_of_name) {
            $ref['rico:name'] = $row->authorized_form_of_name;
        }

        return $ref;
    }

    /** An event's dates as an OpenRiC date range, or null when it has neither start nor end. */
    private static function dateRange(array $date): ?array
    {
        $begin = self::dateValue($date['start_date'] ?? null);
        $end = self::dateValue($date['end_date'] ?? null);
        if (!$begin && !$end) {
            return null;
        }
        $range = ['@type' => 'openricx:DateRange'];
        if ($begin) {
            $range['rico:beginningDate'] = $begin;
        }
        if ($end) {
            $range['rico:endDate'] = $end;
        }
        if (!empty($date['date_display'])) {
            $range['rico:expressedDate'] = (string) $date['date_display'];
        }
        $type = strtolower((string) ($date['event_type'] ?? ''));
        if (in_array($type, ['creation', 'accumulation', 'custody'], true)) {
            $range['rico:hasDateType'] = ['@id' => self::DATE_TYPE.$type];
        }

        return $range;
    }

    /** AtoM stores unknown month and day as 00: those become a year (or year-month). */
    private static function dateValue($value): ?array
    {
        if (!is_string($value) || !preg_match('/^(-?\d{4})-(\d{2})-(\d{2})$/', $value, $m) || '0000' === $m[1]) {
            return null;
        }
        if ('00' === $m[2]) {
            return ['@value' => $m[1], '@type' => 'xsd:gYear'];
        }
        if ('00' === $m[3]) {
            return ['@value' => $m[1].'-'.$m[2], '@type' => 'xsd:gYearMonth'];
        }

        return ['@value' => $value, '@type' => 'xsd:date'];
    }

    private static function termName($term): ?string
    {
        $name = is_array($term) ? ($term['name'] ?? null) : $term;

        return is_string($name) && '' !== trim($name) ? $name : null;
    }

    private static function absolute(string $link, string $base): string
    {
        return preg_match('#^https?://#i', $link) ? $link : $base.'/'.ltrim($link, '/');
    }

    private static function put(array &$doc, string $key, $value): void
    {
        if (null !== $value && '' !== trim((string) $value)) {
            $doc[$key] = (string) $value;
        }
    }
}
