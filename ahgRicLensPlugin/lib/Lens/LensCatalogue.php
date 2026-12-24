<?php

namespace AhgRicLens\Lens;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * AtoM's own tables, read as RiC-O statements (LensVocabulary says which).
 * Nothing here checks who may read what: the traversal asks LensAccess about
 * every end before it admits a statement. Nothing here writes.
 *
 * Entities are known by a key ("io:12", "actor:5", "repo:3", "term:8",
 * "event:40") and by their IRI, which is the entity's page on this catalogue
 * ({base}/{slug}), the form the RiC-O export of a description uses. Events
 * have no page and are {base}/event/{id}. A statement's identity is the row
 * it comes from: {base}/relation/{id}, {base}/object_term_relation/{id},
 * {base}/event/{id}#agent|#result|#performer, and for a unit's own
 * arrangement and holder {base}/informationobject/{id}#parent|#holder.
 */
class LensCatalogue
{
    /** Rows read for one step of one batch; past it the run is partial. ponytail: page through if a catalogue ever needs more. */
    public const SCANNED = 20000;

    public bool $overScanned = false;

    /** @var array<string, string> key => IRI */
    private array $iris = [];

    public function __construct(public readonly string $base)
    {
    }

    /** The catalogue's own IRI, the only one a lens here may name. */
    public function catalogue(): string
    {
        return $this->base;
    }

    // ------------------------------------------------------------------ identity

    /**
     * The IRIs of these keys.
     *
     * @param list<string> $keys
     *
     * @return array<string, string>
     */
    public function iris(array $keys): array
    {
        $ask = [];
        foreach ($keys as $key) {
            if (!isset($this->iris[$key])) {
                [$kind, $id] = explode(':', $key, 2);
                if ('event' === $kind) {
                    $this->iris[$key] = $this->base.'/event/'.(int) $id;
                } else {
                    $ask[(int) $id] = $key;
                }
            }
        }
        foreach (array_chunk(array_keys($ask), 1000) as $some) {
            foreach (DB::table('slug')->whereIn('object_id', $some)->get(['object_id', 'slug']) as $row) {
                $this->iris[$ask[(int) $row->object_id]] = $this->base.'/'.$row->slug;
            }
        }
        foreach ($ask as $id => $key) {
            $this->iris[$key] ??= $this->base.'/'.['io' => 'informationobject', 'actor' => 'actor', 'repo' => 'repository', 'term' => 'term'][explode(':', $key)[0]].'/'.$id;
        }

        return array_intersect_key($this->iris, array_flip($keys));
    }

    public function iri(string $key): string
    {
        return $this->iris([$key])[$key];
    }

    /**
     * The keys these IRIs name; an IRI that names no entity a lens can reach is
     * left out.
     *
     * @param list<string> $iris
     *
     * @return array<string, string> IRI => key
     */
    public function resolve(array $iris): array
    {
        $byId = [];
        $bySlug = [];
        $events = [];
        foreach ($iris as $iri) {
            if (!str_starts_with($iri, $this->base.'/')) {
                continue;
            }
            $path = substr($iri, strlen($this->base) + 1);
            $path = preg_replace('#^index\.php/#', '', $path);
            if (1 === preg_match('#^event/(\d+)$#', $path, $m)) {
                $events[(int) $m[1]] = $iri;
            } elseif (1 === preg_match('#^(informationobject|actor|repository|term)/(\d+)$#', $path, $m)) {
                $byId[(int) $m[2]] = $iri;
            } elseif (1 === preg_match('#^[A-Za-z0-9][A-Za-z0-9_~.\-]{0,254}$#', $path)) {
                $bySlug[$path] = $iri;
            }
        }
        foreach (array_chunk(array_keys($bySlug), 1000) as $some) {
            foreach (DB::table('slug')->whereIn('slug', $some)->get(['object_id', 'slug']) as $row) {
                $byId[(int) $row->object_id] = $bySlug[$row->slug];
            }
        }
        $out = [];
        foreach ($this->kinds(array_keys($byId)) as $id => $kind) {
            if ('event' !== $kind) {
                $out[$byId[$id]] = $kind.':'.$id;
            }
        }
        if ([] !== $events) {
            foreach (DB::table('event')->whereIn('id', array_keys($events))->whereNotNull('object_id')->pluck('id') as $id) {
                $out[$events[(int) $id]] = 'event:'.(int) $id;
            }
        }

        return $out;
    }

    /**
     * What each of these object ids is to a lens: io, repo, actor, term (of a
     * taxonomy a lens reaches) or event. Anything else is left out.
     *
     * @param list<int> $ids
     *
     * @return array<int, string>
     */
    public function kinds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn ($id) => $id > 1)));
        $out = [];
        foreach (array_chunk($ids, 1000) as $some) {
            foreach (DB::table('information_object')->whereIn('id', $some)->pluck('id') as $id) {
                $out[(int) $id] = 'io';
            }
            foreach (DB::table('repository')->whereIn('id', $some)->pluck('id') as $id) {
                $out[(int) $id] = 'repo';
            }
            foreach (DB::table('actor')->whereIn('id', $some)->pluck('id') as $id) {
                $out[(int) $id] ??= 'actor';
            }
            foreach (DB::table('term')->whereIn('id', $some)->whereIn('taxonomy_id', array_keys(LensVocabulary::TERM_TAXONOMIES))->pluck('id') as $id) {
                $out[(int) $id] = 'term';
            }
            foreach (DB::table('event')->whereIn('id', $some)->pluck('id') as $id) {
                $out[(int) $id] = 'event';
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ what an entity is

    /**
     * The RiC-O class (local name) of each key.
     *
     * @param list<string> $keys
     *
     * @return array<string, string>
     */
    public function classes(array $keys): array
    {
        $ids = [];
        foreach ($keys as $key) {
            [$kind, $id] = explode(':', $key, 2);
            $ids[$kind][] = (int) $id;
        }
        $out = [];
        foreach (array_chunk($ids['io'] ?? [], 1000) as $some) {
            $levels = DB::table('information_object as io')
                ->leftJoin('term_i18n as t', function ($j) {
                    $j->on('t.id', '=', 'io.level_of_description_id')->where('t.culture', '=', 'en');
                })->whereIn('io.id', $some)->pluck('t.name', 'io.id')->all();
            foreach ($some as $id) {
                // As the knowledge graph and the RiC extractor map a level of description.
                $out['io:'.$id] = ['item' => 'Record', 'part' => 'RecordPart'][strtolower(trim((string) ($levels[$id] ?? '')))] ?? 'RecordSet';
            }
        }
        foreach (array_chunk($ids['actor'] ?? [], 1000) as $some) {
            $types = DB::table('actor')->whereIn('id', $some)->pluck('entity_type_id', 'id')->all();
            foreach ($some as $id) {
                $out['actor:'.$id] = [131 => 'CorporateBody', 132 => 'Person', 133 => 'Family'][(int) ($types[$id] ?? 0)] ?? 'Agent';
            }
        }
        foreach ($ids['repo'] ?? [] as $id) {
            $out['repo:'.$id] = 'CorporateBody';
        }
        foreach (array_chunk($ids['term'] ?? [], 1000) as $some) {
            $taxonomies = DB::table('term')->whereIn('id', $some)->pluck('taxonomy_id', 'id')->all();
            foreach ($some as $id) {
                $out['term:'.$id] = LensVocabulary::TERM_TAXONOMIES[(int) ($taxonomies[$id] ?? 0)][1] ?? 'Concept';
            }
        }
        foreach ($ids['event'] ?? [] as $id) {
            $out['event:'.$id] = 'Activity';
        }

        return $out;
    }

    /**
     * Names to show, read now, never kept in a result. Only call this for
     * entities the reader may read.
     *
     * @param list<string> $keys
     *
     * @return array<string, string>
     */
    public function labels(array $keys, string $culture = 'en'): array
    {
        $ids = [];
        foreach ($keys as $key) {
            [$kind, $id] = explode(':', $key, 2);
            $ids[$kind][] = (int) $id;
        }
        $out = [];
        $i18n = function (string $table, string $column, array $some, string $prefix) use ($culture, &$out) {
            $rows = DB::table($table)->whereIn('id', $some)->whereNotNull($column)->where($column, '<>', '')->get(['id', 'culture', $column]);
            $best = [];
            foreach ($rows as $r) {
                $rank = $r->culture === $culture ? 0 : ('en' === $r->culture ? 1 : 2);
                if (!isset($best[$r->id]) || $rank < $best[$r->id][0]) {
                    $best[$r->id] = [$rank, (string) $r->{$column}];
                }
            }
            foreach ($best as $id => [, $label]) {
                $out[$prefix.':'.$id] = $label;
            }
        };
        foreach (array_chunk($ids['io'] ?? [], 1000) as $some) {
            $i18n('information_object_i18n', 'title', $some, 'io');
        }
        foreach (array_chunk($ids['actor'] ?? [], 1000) as $some) {
            $i18n('actor_i18n', 'authorized_form_of_name', $some, 'actor');
        }
        foreach (array_chunk($ids['repo'] ?? [], 1000) as $some) {
            $i18n('actor_i18n', 'authorized_form_of_name', $some, 'repo');
        }
        foreach (array_chunk($ids['term'] ?? [], 1000) as $some) {
            $i18n('term_i18n', 'name', $some, 'term');
        }
        if ([] !== ($ids['event'] ?? [])) {
            $events = DB::table('event')->whereIn('id', $ids['event'])->get(['id', 'type_id', 'start_date', 'end_date']);
            $types = [];
            foreach (DB::table('term_i18n')->whereIn('id', $events->pluck('type_id')->filter()->unique()->all())->whereIn('culture', [$culture, 'en'])->get(['id', 'culture', 'name']) as $t) {
                if (!isset($types[$t->id]) || $t->culture === $culture) {
                    $types[$t->id] = (string) $t->name;
                }
            }
            $dates = DB::table('event_i18n')->whereIn('id', $ids['event'])->whereIn('culture', [$culture, 'en'])->get(['id', 'culture', 'date'])->keyBy('id')->all();
            foreach ($events as $e) {
                $date = trim((string) ($dates[$e->id]->date ?? '')) ?: trim(implode(' - ', array_filter([$e->start_date, $e->end_date])));
                $out['event:'.$e->id] = ($types[$e->type_id] ?? 'Activity').('' !== $date ? ' ('.$date.')' : '');
            }
        }
        foreach ($keys as $key) {
            $out[$key] ??= 'Untitled';
        }

        return $out;
    }

    /**
     * Where each entity's own page is: its slug (an event's is its description's).
     *
     * @param list<string> $keys
     *
     * @return array<string, array{module: string, slug: string}>
     */
    public function pages(array $keys): array
    {
        $want = [];
        $events = [];
        $eventOf = [];
        foreach ($keys as $key) {
            [$kind, $id] = explode(':', $key, 2);
            if ('event' === $kind) {
                $events[(int) $id] = $key;
            } else {
                $want[(int) $id] = $key;
            }
        }
        if ([] !== $events) {
            foreach (DB::table('event')->whereIn('id', array_keys($events))->pluck('object_id', 'id') as $id => $object) {
                $want[(int) $object] ??= 'io:'.(int) $object;
                $eventOf[(int) $object][] = $events[(int) $id];
            }
        }
        $out = [];
        foreach (array_chunk(array_keys($want), 1000) as $some) {
            foreach (DB::table('slug')->whereIn('object_id', $some)->get(['object_id', 'slug']) as $row) {
                $key = $want[(int) $row->object_id];
                $page = ['module' => ['io' => 'informationobject', 'actor' => 'actor', 'repo' => 'repository', 'term' => 'term'][explode(':', $key)[0]] ?? 'informationobject', 'slug' => (string) $row->slug];
                $out[$key] = $page;
                foreach ($eventOf[(int) $row->object_id] ?? [] as $event) {
                    $out[$event] = $page;
                }
            }
        }

        return array_intersect_key($out, array_flip($keys));
    }

    // ------------------------------------------------------------------ statements

    /**
     * The statements touching these entities that use one of these properties,
     * as [id, subject key, predicate IRI, object key], in a stable order.
     *
     * @param list<string> $keys
     * @param list<string> $predicates RiC-O IRIs
     *
     * @return list<array{id: string, subject: string, predicate: string, object: string, certainty: ?string}>
     */
    public function statements(array $keys, array $predicates): array
    {
        $follow = array_flip(array_filter(array_map([LensVocabulary::class, 'local'], $predicates)));
        $ids = [];
        foreach ($keys as $key) {
            [$kind, $id] = explode(':', $key, 2);
            $ids[$kind][] = (int) $id;
        }
        $io = $ids['io'] ?? [];
        $agents = array_merge($ids['actor'] ?? [], $ids['repo'] ?? []);
        $out = [];

        // A unit's own arrangement: the unit above, and the units inside.
        if (isset($follow['isOrWasIncludedIn']) && [] !== $io) {
            $rows = $this->capped(DB::table('information_object')->where('parent_id', '>', 1)
                ->where(fn ($q) => $q->whereIn('id', $io)->orWhereIn('parent_id', $io))->orderBy('id'), ['id', 'parent_id']);
            foreach ($rows as $r) {
                $out[] = $this->statement($this->base.'/informationobject/'.$r->id.'#parent', 'io:'.$r->id, 'isOrWasIncludedIn', 'io:'.$r->parent_id);
            }
        }
        // Its holder.
        if (isset($follow['hasOrHadHolder']) && ([] !== $io || [] !== ($ids['repo'] ?? []))) {
            $rows = $this->capped(DB::table('information_object')->whereNotNull('repository_id')
                ->where(fn ($q) => $q->whereIn('id', $io ?: [0])->orWhereIn('repository_id', ($ids['repo'] ?? []) ?: [0]))->orderBy('id'), ['id', 'repository_id']);
            foreach ($rows as $r) {
                $out[] = $this->statement($this->base.'/informationobject/'.$r->id.'#holder', 'io:'.$r->id, 'hasOrHadHolder', 'repo:'.$r->repository_id);
            }
        }

        // Events: creator and accumulator; the activity, what it resulted in and who performed it.
        $agentTypes = array_keys(array_filter(LensVocabulary::EVENT_AGENT, fn ($p) => isset($follow[$p])));
        $activities = isset($follow['resultsOrResultedIn']) || isset($follow['isOrWasPerformedBy']);
        if (([] !== $agentTypes || $activities) && ([] !== $io || [] !== $agents || [] !== ($ids['event'] ?? []))) {
            $rows = $this->capped(DB::table('event as e')->join('information_object as io', 'io.id', '=', 'e.object_id')
                ->where(fn ($q) => $q->whereIn('e.object_id', $io ?: [0])->orWhereIn('e.actor_id', $agents ?: [0])->orWhereIn('e.id', ($ids['event'] ?? []) ?: [0]))
                ->orderBy('e.id'), ['e.id', 'e.object_id', 'e.actor_id', 'e.type_id']);
            $agentKinds = $this->kinds($rows->pluck('actor_id')->filter()->all());
            foreach ($rows as $r) {
                $actor = $r->actor_id && in_array($agentKinds[(int) $r->actor_id] ?? null, ['actor', 'repo'], true) ? $agentKinds[(int) $r->actor_id].':'.$r->actor_id : null;
                $predicate = LensVocabulary::EVENT_AGENT[(int) $r->type_id] ?? null;
                if (null !== $actor && null !== $predicate && isset($follow[$predicate])) {
                    $out[] = $this->statement($this->base.'/event/'.$r->id.'#agent', 'io:'.$r->object_id, $predicate, $actor);
                }
                if (isset($follow['resultsOrResultedIn'])) {
                    $out[] = $this->statement($this->base.'/event/'.$r->id.'#result', 'event:'.$r->id, 'resultsOrResultedIn', 'io:'.$r->object_id);
                }
                if (null !== $actor && isset($follow['isOrWasPerformedBy'])) {
                    $out[] = $this->statement($this->base.'/event/'.$r->id.'#performer', 'event:'.$r->id, 'isOrWasPerformedBy', $actor);
                }
            }
        }

        // Subject, place and genre access points of descriptions.
        $taxonomies = array_keys(array_filter(LensVocabulary::TERM_TAXONOMIES, fn ($t) => isset($follow[$t[0]])));
        if ([] !== $taxonomies && ([] !== $io || [] !== ($ids['term'] ?? []))) {
            $rows = $this->capped(DB::table('object_term_relation as otr')->join('term as t', 't.id', '=', 'otr.term_id')
                ->join('information_object as io', 'io.id', '=', 'otr.object_id')->whereIn('t.taxonomy_id', $taxonomies)
                ->where(fn ($q) => $q->whereIn('otr.object_id', $io ?: [0])->orWhereIn('otr.term_id', ($ids['term'] ?? []) ?: [0]))
                ->orderBy('otr.id'), ['otr.id', 'otr.object_id', 'otr.term_id', 't.taxonomy_id']);
            foreach ($rows as $r) {
                $out[] = $this->statement($this->base.'/object_term_relation/'.$r->id, 'io:'.$r->object_id, LensVocabulary::TERM_TAXONOMIES[(int) $r->taxonomy_id][0], 'term:'.$r->term_id);
            }
        }

        // Relations: name access points, related descriptions, actor relations, typed RiC relations.
        $all = array_merge($io, $agents);
        if ([] !== $all) {
            $types = [];
            if (isset($follow['hasOrHadSubject'])) {
                $types[] = LensVocabulary::NAME_ACCESS_POINT;
            }
            if (isset($follow['isRecordResourceAssociatedWithRecordResource'])) {
                $types[] = LensVocabulary::RELATED_MATERIAL;
            }
            foreach (LensVocabulary::ACTOR_RELATIONS as $type => [$predicate]) {
                if (isset($follow[$predicate])) {
                    $types[] = $type;
                }
            }
            $meta = $this->hasTable('ric_relation_meta');
            $query = DB::table('relation as r')
                ->where(fn ($q) => $q->whereIn('r.subject_id', $all)->orWhereIn('r.object_id', $all))
                ->where(function ($q) use ($types, $meta) {
                    $q->whereIn('r.type_id', $types ?: [0]);
                    if ($meta) {
                        $q->orWhereExists(fn ($e) => $e->select(DB::raw(1))->from('ric_relation_meta as m')->whereColumn('m.relation_id', 'r.id'));
                    }
                })->orderBy('r.id');
            $rows = $this->capped($query, ['r.id', 'r.subject_id', 'r.object_id', 'r.type_id']);
            foreach ($this->relationStatements($rows->all(), $follow) as $s) {
                $out[] = $s;
            }
        }

        usort($out, static fn ($a, $b) => strcmp($a['id'], $b['id']));

        return $out;
    }

    /**
     * Each of these statement identities as it stands in the catalogue now, or
     * missing where its row has gone or no longer says the same thing.
     *
     * @param list<string> $ids
     *
     * @return array<string, array{id: string, subject: string, predicate: string, object: string, certainty: ?string}>
     */
    public function describe(array $ids): array
    {
        $want = [];
        foreach ($ids as $id) {
            if (!str_starts_with($id, $this->base.'/')) {
                continue;
            }
            $path = substr($id, strlen($this->base) + 1);
            if (1 === preg_match('#^informationobject/(\d+)\#(parent|holder)$#', $path, $m)) {
                $want['io'][(int) $m[1]] = true;
            } elseif (1 === preg_match('#^event/(\d+)\#(agent|result|performer)$#', $path, $m)) {
                $want['event'][(int) $m[1]] = true;
            } elseif (1 === preg_match('#^object_term_relation/(\d+)$#', $path, $m)) {
                $want['otr'][(int) $m[1]] = true;
            } elseif (1 === preg_match('#^relation/(\d+)$#', $path, $m)) {
                $want['relation'][(int) $m[1]] = true;
            }
        }
        $all = LensVocabulary::PREDICATES;
        $found = [];
        foreach (array_chunk(array_keys($want['io'] ?? []), 1000) as $some) {
            foreach (DB::table('information_object')->whereIn('id', $some)->get(['id', 'parent_id', 'repository_id']) as $r) {
                if ($r->parent_id > 1) {
                    $found[] = $this->statement($this->base.'/informationobject/'.$r->id.'#parent', 'io:'.$r->id, 'isOrWasIncludedIn', 'io:'.$r->parent_id);
                }
                if ($r->repository_id) {
                    $found[] = $this->statement($this->base.'/informationobject/'.$r->id.'#holder', 'io:'.$r->id, 'hasOrHadHolder', 'repo:'.$r->repository_id);
                }
            }
        }
        foreach (array_chunk(array_keys($want['event'] ?? []), 1000) as $some) {
            $events = DB::table('event')->whereIn('id', $some)->whereNotNull('object_id')->get(['id', 'object_id', 'actor_id', 'type_id']);
            $kinds = $this->kinds($events->pluck('actor_id')->filter()->all());
            foreach ($events as $r) {
                $actor = $r->actor_id && in_array($kinds[(int) $r->actor_id] ?? null, ['actor', 'repo'], true) ? $kinds[(int) $r->actor_id].':'.$r->actor_id : null;
                if (null !== $actor && isset(LensVocabulary::EVENT_AGENT[(int) $r->type_id])) {
                    $found[] = $this->statement($this->base.'/event/'.$r->id.'#agent', 'io:'.$r->object_id, LensVocabulary::EVENT_AGENT[(int) $r->type_id], $actor);
                }
                $found[] = $this->statement($this->base.'/event/'.$r->id.'#result', 'event:'.$r->id, 'resultsOrResultedIn', 'io:'.$r->object_id);
                if (null !== $actor) {
                    $found[] = $this->statement($this->base.'/event/'.$r->id.'#performer', 'event:'.$r->id, 'isOrWasPerformedBy', $actor);
                }
            }
        }
        foreach (array_chunk(array_keys($want['otr'] ?? []), 1000) as $some) {
            $rows = DB::table('object_term_relation as otr')->join('term as t', 't.id', '=', 'otr.term_id')
                ->whereIn('otr.id', $some)->whereIn('t.taxonomy_id', array_keys(LensVocabulary::TERM_TAXONOMIES))
                ->get(['otr.id', 'otr.object_id', 'otr.term_id', 't.taxonomy_id']);
            foreach ($rows as $r) {
                $found[] = $this->statement($this->base.'/object_term_relation/'.$r->id, 'io:'.$r->object_id, LensVocabulary::TERM_TAXONOMIES[(int) $r->taxonomy_id][0], 'term:'.$r->term_id);
            }
        }
        foreach (array_chunk(array_keys($want['relation'] ?? []), 1000) as $some) {
            $rows = DB::table('relation')->whereIn('id', $some)->get(['id', 'subject_id', 'object_id', 'type_id']);
            foreach ($this->relationStatements($rows->all(), $all) as $s) {
                $found[] = $s;
            }
        }

        $out = [];
        foreach ($found as $s) {
            $out[$s['id']] = $s;
        }

        return array_intersect_key($out, array_flip($ids));
    }

    /**
     * Relation rows read as statements, where AtoM's data says which property
     * (a typed RiC relation's own predicate first). A row with none is left out.
     *
     * @param list<object>         $rows
     * @param array<string, mixed> $follow local names
     *
     * @return list<array{id: string, subject: string, predicate: string, object: string, certainty: ?string}>
     */
    private function relationStatements(array $rows, array $follow): array
    {
        if ([] === $rows) {
            return [];
        }
        $kinds = $this->kinds(array_merge(array_column($rows, 'subject_id'), array_column($rows, 'object_id')));
        $meta = [];
        if ($this->hasTable('ric_relation_meta')) {
            foreach (array_chunk(array_column($rows, 'id'), 1000) as $some) {
                foreach (DB::table('ric_relation_meta')->whereIn('relation_id', $some)->get(['relation_id', 'rico_predicate', 'certainty']) as $m) {
                    $meta[(int) $m->relation_id] = $m;
                }
            }
        }
        $out = [];
        foreach ($rows as $r) {
            $s = $kinds[(int) $r->subject_id] ?? null;
            $o = $kinds[(int) $r->object_id] ?? null;
            if (null === $s || null === $o || 'event' === $s || 'event' === $o) {
                continue;
            }
            $subject = $s.':'.$r->subject_id;
            $object = $o.':'.$r->object_id;
            $agent = static fn (string $k) => in_array($k, ['actor', 'repo'], true);
            $certainty = null;
            $predicate = null;
            $inverted = false;
            if (isset($meta[(int) $r->id])) {
                // A typed RiC relation (ahgRicManagePlugin) says its own property; one outside the vocabulary is left out.
                $local = preg_replace('/^rico:/', '', (string) $meta[(int) $r->id]->rico_predicate);
                $predicate = isset(LensVocabulary::PREDICATES[$local]) ? $local : null;
                $certainty = $meta[(int) $r->id]->certainty ?: null;
            } elseif (LensVocabulary::NAME_ACCESS_POINT === (int) $r->type_id && 'io' === $s && $agent($o)) {
                $predicate = 'hasOrHadSubject';
            } elseif (LensVocabulary::RELATED_MATERIAL === (int) $r->type_id && 'io' === $s && 'io' === $o) {
                $predicate = 'isRecordResourceAssociatedWithRecordResource';
            } elseif (isset(LensVocabulary::ACTOR_RELATIONS[(int) $r->type_id]) && $agent($s) && $agent($o)) {
                [$predicate, $inverted] = LensVocabulary::ACTOR_RELATIONS[(int) $r->type_id];
            }
            if (null === $predicate || !isset($follow[$predicate])) {
                continue;
            }
            $statement = $this->statement($this->base.'/relation/'.$r->id, $inverted ? $object : $subject, $predicate, $inverted ? $subject : $object);
            $statement['certainty'] = $certainty;
            $out[] = $statement;
        }

        return $out;
    }

    /** @return array{id: string, subject: string, predicate: string, object: string, certainty: ?string} */
    private function statement(string $id, string $subject, string $predicate, string $object): array
    {
        return ['id' => $id, 'subject' => $subject, 'predicate' => LensVocabulary::iri($predicate), 'object' => $object, 'certainty' => null];
    }

    private function capped($query, array $columns)
    {
        $rows = $query->limit(self::SCANNED + 1)->get($columns);
        if ($rows->count() > self::SCANNED) {
            $this->overScanned = true;

            return $rows->take(self::SCANNED);
        }

        return $rows;
    }

    private function hasTable(string $table): bool
    {
        static $known = [];
        if (!isset($known[$table])) {
            try {
                $known[$table] = DB::schema()->hasTable($table);
            } catch (\Throwable $e) {
                $known[$table] = false;
            }
        }

        return $known[$table];
    }
}
