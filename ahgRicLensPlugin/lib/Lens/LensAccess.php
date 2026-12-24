<?php

namespace AhgRicLens\Lens;

use AtomExtensions\Services\RecordAccess;
use AtomExtensions\Services\Search\SearchAccessFilterService;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Whether the current reader may read an entity. It decides nothing of its own:
 *
 *  - a description passes the framework's RecordAccess (AtoM read permission,
 *    security classification, donor restriction, full embargo, ODRL and ICIP,
 *    and any restriction another plugin registers), and is published, or the
 *    reader may view the draft. A description with no publication status is a
 *    draft, as on the knowledge graph.
 *  - an authority record, repository or term is not hidden by the same
 *    framework restrictions, is exactly that kind (an authority record is a
 *    QubitActor and never a donor, rights holder or user), and AtoM's own ACL
 *    lets the reader read it.
 *  - an event (activity) may be read when its description may.
 *
 * Every check fails closed: an error means "no". Answers are kept for the one
 * request, so an entity is asked about once per run or per showing.
 */
class LensAccess
{
    public const PUBLICATION_STATUS_TYPE = 158;

    public const PUBLISHED = 160;

    /** @var array<string, bool> key => may read */
    private array $known = [];

    /** @var array<int, true>|null */
    private ?array $restricted = null;

    public function __construct(private ?int $userId, private bool $authenticated)
    {
    }

    /** The reader of the current request; anonymous where there is no request. */
    public static function current(): self
    {
        if (!class_exists('\sfContext') || !\sfContext::hasInstance()) {
            return new self(null, false);
        }
        $user = \sfContext::getInstance()->getUser();
        $id = $user->isAuthenticated() ? (int) $user->getAttribute('user_id') : 0;

        return new self($id ?: null, $user->isAuthenticated());
    }

    public function userId(): ?int
    {
        return $this->userId;
    }

    public function isVisitor(): bool
    {
        return !$this->authenticated;
    }

    /**
     * Which of these entity keys ("io:12", "actor:5", "repo:3", "term:8",
     * "event:40") the reader may read.
     *
     * @param list<string> $keys
     *
     * @return array<string, true>
     */
    public function readable(array $keys): array
    {
        $ask = [];
        foreach (array_unique($keys) as $key) {
            if (!isset($this->known[$key])) {
                [$kind, $id] = explode(':', $key, 2) + [1 => '0'];
                $ask[$kind][] = (int) $id;
            }
        }
        foreach ($ask as $kind => $ids) {
            try {
                $yes = match ($kind) {
                    'io' => $this->records($ids),
                    'actor', 'repo', 'term' => $this->objects($ids, $kind),
                    'event' => $this->events($ids),
                    default => [],
                };
            } catch (\Throwable $e) {
                error_log('ricLens.read_check_failed: '.$e->getMessage());
                $yes = [];
            }
            foreach ($ids as $id) {
                $this->known[$kind.':'.$id] = isset($yes[$id]);
            }
        }

        $out = [];
        foreach ($keys as $key) {
            if ($this->known[$key] ?? false) {
                $out[$key] = true;
            }
        }

        return $out;
    }

    public function mayRead(string $key): bool
    {
        return isset($this->readable([$key])[$key]);
    }

    /** @param list<int> $ids @return array<int, true> */
    private function records(array $ids): array
    {
        $ids = array_values(array_filter($ids, static fn (int $id) => $id > 1));
        if ([] === $ids) {
            return [];
        }
        $published = [];
        foreach (array_chunk($ids, 500) as $some) {
            $rows = DB::table('information_object as io')
                ->leftJoin('status as s', function ($j) {
                    $j->on('s.object_id', '=', 'io.id')->where('s.type_id', '=', self::PUBLICATION_STATUS_TYPE);
                })
                ->whereIn('io.id', $some)->get(['io.id', 's.status_id']);
            foreach ($rows as $r) {
                $id = (int) $r->id;
                $published[$id] = ($published[$id] ?? true) && self::PUBLISHED === (int) $r->status_id;
            }
        }
        $candidates = [];
        foreach ($published as $id => $isPublished) {
            if ($isPublished || ($this->authenticated && $this->mayViewDraft($id))) {
                $candidates[] = $id;
            }
        }
        if ([] === $candidates) {
            return [];
        }

        return array_fill_keys(RecordAccess::readableRecordIds($candidates), true);
    }

    /** Authority records, repositories and terms. @param list<int> $ids @return array<int, true> */
    private function objects(array $ids, string $kind): array
    {
        // Each kind is exactly its own class: an "actor" is an authority record, never a donor, rights holder
        // or user (those are actor rows too). Donors stay out of lenses for every reader (decided 24 Dec 2026).
        $class = ['actor' => 'QubitActor', 'repo' => 'QubitRepository', 'term' => 'QubitTerm'][$kind] ?? null;
        $hidden = $this->restricted();
        $out = [];
        foreach ($ids as $id) {
            if ($id <= 1 || isset($hidden[$id]) || !class_exists('\QubitObject') || !class_exists('\QubitAcl')) {
                continue;
            }
            $object = \QubitObject::getById($id);
            if (null !== $object && null !== $class && get_class($object) === $class && \QubitAcl::check($object, 'read')) {
                $out[$id] = true;
            }
        }

        return $out;
    }

    /** @param list<int> $ids @return array<int, true> */
    private function events(array $ids): array
    {
        $of = DB::table('event')->whereIn('id', $ids)->whereNotNull('object_id')->pluck('object_id', 'id')->all();
        if ([] === $of) {
            return [];
        }
        $records = $this->readable(array_map(static fn ($o) => 'io:'.(int) $o, array_values($of)));
        $out = [];
        foreach ($of as $id => $object) {
            if (isset($records['io:'.(int) $object])) {
                $out[(int) $id] = true;
            }
        }

        return $out;
    }

    /** @return array<int, true> */
    private function restricted(): array
    {
        return $this->restricted ??= array_fill_keys(array_map('intval', SearchAccessFilterService::getInstance()->getRestrictedObjectIds($this->userId, true)), true);
    }

    private function mayViewDraft(int $id): bool
    {
        try {
            $resource = class_exists('\QubitInformationObject') ? \QubitInformationObject::getById($id) : null;

            return null !== $resource && class_exists('\QubitAcl') && \QubitAcl::check($resource, 'viewDraft');
        } catch (\Throwable $e) {
            return false;
        }
    }
}
