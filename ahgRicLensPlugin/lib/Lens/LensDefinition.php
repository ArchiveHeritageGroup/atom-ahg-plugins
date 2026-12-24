<?php

namespace AhgRicLens\Lens;

/**
 * A lens definition: what it starts from, which relations it follows, which way
 * and how far, which assertions count, and its limits. The grammar is the
 * exchange subset RelaRiC uses (lens-definition.schema.json, schemaVersion 1),
 * so a lens can pass between the two. An unknown field, relation, class or
 * term is refused, never ignored. Version 2 (conditions on time and place) is
 * refused as unsupported rather than run without its conditions.
 */
final class LensDefinition
{
    public const VERSION = '1';

    private const FIELDS = ['schemaVersion', 'id', 'revision', 'creator', 'title', 'purpose', 'seeds', 'predicates', 'direction', 'depth',
        'entityTypes', 'assertionKinds', 'reviewStatuses', 'catalogues', 'limits'];

    private const REQUIRED = ['schemaVersion', 'title', 'seeds', 'predicates', 'direction', 'depth', 'assertionKinds', 'reviewStatuses'];

    /** @param array<string, mixed> $data */
    private function __construct(public readonly array $data)
    {
    }

    /**
     * The definition, checked against the grammar and against what PSIS can
     * follow. Server-kept fields (id, revision, creator) are dropped: they come
     * from the lens's own record, never from what was sent.
     *
     * @param array<string, mixed> $data
     *
     * @throws LensError
     */
    public static function parse(array $data, string $catalogue): self
    {
        foreach (array_keys($data) as $key) {
            if (!is_string($key) || !in_array($key, self::FIELDS, true)) {
                if (in_array($key, ['temporal', 'spatial'], true)) {
                    throw new LensError(LensError::UNSUPPORTED, 'Conditions on time and place are not offered on this catalogue yet.');
                }

                throw new LensError(LensError::INVALID, 'A lens has no field '.mb_substr((string) $key, 0, 60).'.');
            }
        }
        foreach (self::REQUIRED as $key) {
            if (!array_key_exists($key, $data)) {
                throw new LensError(LensError::INVALID, 'The lens has no '.$key.'.');
            }
        }
        if ('2' === $data['schemaVersion']) {
            throw new LensError(LensError::UNSUPPORTED, 'Conditions on time and place (lens version 2) are not offered on this catalogue yet.');
        }
        if (self::VERSION !== $data['schemaVersion']) {
            throw new LensError(LensError::INVALID, 'The lens is not valid at schemaVersion.');
        }

        $title = self::text($data['title'], 'title', 500);
        if ('' === trim($title)) {
            throw new LensError(LensError::INVALID, 'The lens needs a title.');
        }
        $purpose = array_key_exists('purpose', $data) ? self::text($data['purpose'], 'purpose', 5000) : '';

        $seeds = self::iris($data['seeds'], 'seeds', 1, 100);
        $predicates = self::iris($data['predicates'], 'predicates', 1, 100);
        foreach ($predicates as $iri) {
            $local = LensVocabulary::local($iri);
            if (null !== $local && isset(LensVocabulary::PREDICATES[$local])) {
                continue;
            }
            if (null !== $local && in_array($local, LensVocabulary::RICO_1_2, true)) {
                throw new LensError(LensError::UNSUPPORTED, 'This relation comes with a later version of RiC-O than this catalogue follows: '.$iri);
            }

            throw new LensError(LensError::INVALID, 'This catalogue has no relation '.mb_substr($iri, 0, 200));
        }

        if (!is_string($data['direction']) || !in_array($data['direction'], LensVocabulary::DIRECTIONS, true)) {
            throw new LensError(LensError::INVALID, 'The lens is not valid at direction.');
        }
        if (!is_int($data['depth']) || $data['depth'] < 0 || $data['depth'] > 3) {
            throw new LensError(LensError::INVALID, 'The depth must be a whole number from 0 to 3.');
        }

        $types = array_key_exists('entityTypes', $data) ? self::iris($data['entityTypes'], 'entityTypes', 0, 50) : [];
        foreach ($types as $iri) {
            if (!isset(LensVocabulary::ENTITY_TYPES[LensVocabulary::local($iri) ?? ''])) {
                throw new LensError(LensError::INVALID, 'A lens cannot select entities of the type '.mb_substr($iri, 0, 200));
            }
        }

        $kinds = self::terms($data['assertionKinds'], 'assertionKinds', LensVocabulary::ASSERTION_KINDS);
        $statuses = self::terms($data['reviewStatuses'], 'reviewStatuses', LensVocabulary::REVIEW_STATUSES);

        if (array_key_exists('catalogues', $data)) {
            $catalogues = self::iris($data['catalogues'], 'catalogues', 1, 10);
            // One catalogue only: another's would be a federated run, which is not offered.
            if ([] !== array_diff($catalogues, [$catalogue])) {
                throw new LensError(LensError::UNSUPPORTED, 'A lens here reads only this catalogue.');
            }
        }

        $limits = [];
        if (array_key_exists('limits', $data) && [] !== $data['limits']) {
            if (!is_array($data['limits']) || array_is_list($data['limits'])) {
                throw new LensError(LensError::INVALID, 'The lens is not valid at limits.');
            }
            foreach ($data['limits'] as $key => $value) {
                if (!isset(LensVocabulary::CEILING[$key])) {
                    throw new LensError(LensError::INVALID, 'A lens has no limit '.mb_substr((string) $key, 0, 30).'.');
                }
                if (!is_int($value) || $value < 1 || $value > LensVocabulary::CEILING[$key]) {
                    throw new LensError(LensError::INVALID, 'The limit '.$key.' must be from 1 to '.LensVocabulary::CEILING[$key].'.');
                }
                $limits[$key] = $value;
            }
        }
        foreach (['id', 'creator'] as $key) {
            if (array_key_exists($key, $data) && !is_string($data[$key])) {
                throw new LensError(LensError::INVALID, 'The lens is not valid at '.$key.'.');
            }
        }
        if (array_key_exists('revision', $data) && (!is_int($data['revision']) || $data['revision'] < 1)) {
            throw new LensError(LensError::INVALID, 'The lens is not valid at revision.');
        }

        return new self([
            'schemaVersion' => self::VERSION,
            'title' => trim($title),
            'purpose' => trim($purpose),
            'seeds' => $seeds,
            'predicates' => $predicates,
            'direction' => $data['direction'],
            'depth' => $data['depth'],
            'entityTypes' => $types,
            'assertionKinds' => $kinds,
            'reviewStatuses' => $statuses,
            'catalogues' => [$catalogue],
            'limits' => $limits,
        ]);
    }

    /** One kept before, checked when it was kept. @param array<string, mixed> $data */
    public static function kept(array $data): self
    {
        return new self($data);
    }

    /** Does the lens select an entity of this class (a RiC-O local name)? With no types named, it selects every one. */
    public function selects(string $class): bool
    {
        if ([] === $this->data['entityTypes']) {
            return true;
        }
        for ($c = $class; null !== $c; $c = LensVocabulary::BROADER[$c] ?? null) {
            if (in_array(LensVocabulary::iri($c), $this->data['entityTypes'], true)) {
                return true;
            }
        }

        return false;
    }

    /** Does an assertion of this kind and status count? */
    public function counts(string $kind, string $status): bool
    {
        return in_array($kind, $this->data['assertionKinds'], true) && in_array($status, $this->data['reviewStatuses'], true);
    }

    public function follows(string $predicateIri): bool
    {
        return in_array($predicateIri, $this->data['predicates'], true);
    }

    /**
     * The limits it runs under: what it asks, never more than the ceiling, and
     * for a visitor who is not signed in, never more than the visitor's.
     *
     * @return array{nodes: int, edges: int, seconds: int}
     */
    public function limits(bool $visitor): array
    {
        $out = [];
        foreach (LensVocabulary::CEILING as $key => $ceiling) {
            $out[$key] = (int) min(array_filter([$ceiling, $this->data['limits'][$key] ?? null, $visitor ? LensVocabulary::VISITOR[$key] : null]));
        }

        return $out;
    }

    /** As exchanged: the grammar's fields, with the server-kept identity when given. @return array<string, mixed> */
    public function exchange(?string $id = null, ?int $revision = null, ?string $creator = null): array
    {
        $out = ['schemaVersion' => self::VERSION];
        if (null !== $id) {
            $out['id'] = $id;
        }
        if (null !== $revision) {
            $out['revision'] = $revision;
        }
        if (null !== $creator && '' !== $creator) {
            $out['creator'] = $creator;
        }
        $out += $this->data;
        if ([] === $out['limits']) {
            unset($out['limits']);
        }
        if ([] === $out['entityTypes']) {
            unset($out['entityTypes']);
        }
        if ('' === $out['purpose']) {
            unset($out['purpose']);
        }

        return $out;
    }

    private static function text(mixed $value, string $field, int $max): string
    {
        if (!is_string($value) || mb_strlen($value) > $max) {
            throw new LensError(LensError::INVALID, 'The lens is not valid at '.$field.'.');
        }

        return $value;
    }

    /** @return list<string> */
    private static function iris(mixed $value, string $field, int $min, int $max): array
    {
        if (!is_array($value) || !array_is_list($value) || count($value) < $min || count($value) > $max) {
            throw new LensError(LensError::INVALID, 'The lens is not valid at '.$field.'.');
        }
        foreach ($value as $iri) {
            if (!is_string($iri) || strlen($iri) > 2000 || 1 !== preg_match('#^https?://\S+$#', $iri)) {
                throw new LensError(LensError::INVALID, 'The lens is not valid at '.$field.'.');
            }
        }
        if (count(array_unique($value)) !== count($value)) {
            throw new LensError(LensError::INVALID, 'The lens names the same thing twice in '.$field.'.');
        }

        return array_values($value);
    }

    /** @return list<string> */
    private static function terms(mixed $value, string $field, array $known): array
    {
        if (!is_array($value) || !array_is_list($value) || count($value) < 1 || count($value) > 10 || count(array_unique($value, SORT_REGULAR)) !== count($value)) {
            throw new LensError(LensError::INVALID, 'The lens is not valid at '.$field.'.');
        }
        foreach ($value as $term) {
            if (!is_string($term) || !in_array($term, $known, true)) {
                throw new LensError(LensError::INVALID, 'The lens is not valid at '.$field.'.');
            }
        }

        return array_values($value);
    }
}
