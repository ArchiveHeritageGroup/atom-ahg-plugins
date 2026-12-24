<?php

namespace AhgRicLens\Lens;

/**
 * What a lens may name on PSIS: the RiC-O 1.1 properties AtoM's own tables can
 * honestly be read as, the classes it may select, and the three presets.
 *
 * Which AtoM data stands for which property is settled here and nowhere else.
 * AtoM data with no property below is left out of every lens, never guessed:
 * the bare "hierarchical" and "temporal" categories (no direction), "is the
 * owner of", ISDF function relations, donors, rights, accessions, physical
 * storage, and access points of authority records.
 */
final class LensVocabulary
{
    public const RICO = 'https://www.ica.org/standards/RiC/ontology#';

    public const ONTOLOGY = 'RiC-O 1.1';

    /** Terms RiC-O 1.2 is expected to add: refused as unsupported, as RelaRiC refuses them. */
    public const RICO_1_2 = ['hasOrHadActivityOfType', 'isOrWasActivityTypeOf', 'performanceWithRole', 'creationUsingLanguage', 'hasOrHadMainLanguage'];

    /**
     * Every property a lens may follow: how it reads from its subject, and
     * whether it reads the same from both ends.
     */
    public const PREDICATES = [
        'isOrWasIncludedIn' => ['is or was included in', false],
        'hasOrHadHolder' => ['is or was held by', false],
        'hasCreator' => ['was created by', false],
        'hasAccumulator' => ['was accumulated by', false],
        'resultsOrResultedIn' => ['results or resulted in', false],
        'isOrWasPerformedBy' => ['is or was performed by', false],
        'hasOrHadSubject' => ['has or had the subject', false],
        'hasDocumentaryFormType' => ['has the documentary form type', false],
        'isRecordResourceAssociatedWithRecordResource' => ['is associated with the record resource', true],
        'hasOrHadSubordinate' => ['has or had the subordinate', false],
        'isOrWasControllerOf' => ['is or was the controller of', false],
        'hasSuccessor' => ['has the successor', false],
        'hasChild' => ['has the child', false],
        'hasDescendant' => ['has the descendant', false],
        'hasSibling' => ['has the sibling', true],
        'hasOrHadSpouse' => ['has or had the spouse', true],
        'hasFamilyAssociationWith' => ['has a family association with', true],
        'knows' => ['knows', true],
        'isAgentAssociatedWithAgent' => ['is associated with the agent', true],
        'hasOrHadWorkRelationWith' => ['has or had a work relation with', true],
    ];

    /** AtoM event types read as a property from the description to the actor. */
    public const EVENT_AGENT = [111 => 'hasCreator', 118 => 'hasAccumulator'];

    /** AtoM's name access point: the description has the actor as a subject. */
    public const NAME_ACCESS_POINT = 161;

    /** AtoM's "related material descriptions" relation between two descriptions. */
    public const RELATED_MATERIAL = 176;

    /**
     * AtoM's stock actor relation types (taxonomy 55, ids fixed by its fixtures):
     * the property and whether AtoM's subject is the property's object.
     */
    public const ACTOR_RELATIONS = [
        198 => ['hasOrHadSubordinate', false],       // is the superior of
        199 => ['hasOrHadSubordinate', true],        // is the subordinate of
        200 => ['isOrWasControllerOf', false],       // controls
        201 => ['isOrWasControllerOf', true],        // is controlled by
        204 => ['hasSuccessor', false],              // is the predecessor of
        205 => ['hasSuccessor', true],               // is the successor of
        211 => ['hasChild', false],                  // is the parent of
        212 => ['hasChild', true],                   // is the child of
        213 => ['hasSibling', false],                // is the sibling of
        214 => ['hasOrHadSpouse', false],            // is the spouse of
        215 => ['hasFamilyAssociationWith', false],  // is the cousin of
        216 => ['hasDescendant', false],             // is the grandparent of
        217 => ['hasDescendant', true],              // is the grandchild of
        152 => ['hasFamilyAssociationWith', false],  // family, no closer type
        206 => ['isAgentAssociatedWithAgent', false], // is the provider of
        207 => ['isAgentAssociatedWithAgent', false], // is the client of
        208 => ['hasOrHadWorkRelationWith', false],  // is the business partner of
        209 => ['isAgentAssociatedWithAgent', false], // is the associate of
        210 => ['knows', false],                     // is the friend of
        153 => ['isAgentAssociatedWithAgent', false], // associative, no closer type
    ];

    /** Taxonomies whose terms are entities, the property from a description to them, and their class. */
    public const TERM_TAXONOMIES = [
        35 => ['hasOrHadSubject', 'Concept'],
        42 => ['hasOrHadSubject', 'Place'],
        78 => ['hasDocumentaryFormType', 'DocumentaryFormType'],
    ];

    /** A class => the class it is a kind of, so a lens for rico:Agent selects a person. */
    public const BROADER = [
        'Person' => 'Agent', 'Group' => 'Agent', 'Family' => 'Group', 'CorporateBody' => 'Group',
        'Record' => 'RecordResource', 'RecordSet' => 'RecordResource', 'RecordPart' => 'RecordResource',
        'Activity' => 'Event',
    ];

    /** Every class a lens may select, and what people call it. */
    public const ENTITY_TYPES = [
        'RecordResource' => 'Units of description', 'RecordSet' => 'Record sets', 'Record' => 'Records', 'RecordPart' => 'Record parts',
        'Agent' => 'Agents', 'Person' => 'People', 'Family' => 'Families', 'Group' => 'Groups', 'CorporateBody' => 'Corporate bodies',
        'Event' => 'Events', 'Activity' => 'Activities', 'Place' => 'Places', 'Concept' => 'Subjects', 'DocumentaryFormType' => 'Documentary form types',
    ];

    public const ASSERTION_KINDS = ['documented', 'inferred', 'unknown'];

    public const REVIEW_STATUSES = ['accepted', 'disputed', 'unreviewed', 'rejected'];

    public const DIRECTIONS = ['out', 'in', 'both'];

    /** The ceiling no lens passes, and what a visitor who is not signed in gets (CDKR Document 02, section 4). */
    public const CEILING = ['nodes' => 1000, 'edges' => 5000, 'seconds' => 30];

    public const VISITOR = ['nodes' => 300, 'edges' => 1000, 'seconds' => 10];

    /** Where to begin: what each preset follows, which way and how far. The form shows all of it, to change. */
    public const PRESETS = [
        'governance' => [
            'label' => 'An institution\'s governance',
            'help' => 'Who a body answered to and controlled, what it succeeded, and the records it created or accumulated. Start from a corporate body. Two steps out.',
            'direction' => 'both', 'depth' => 2,
            'predicates' => ['hasOrHadSubordinate', 'isOrWasControllerOf', 'hasSuccessor', 'isAgentAssociatedWithAgent', 'hasCreator', 'hasAccumulator'],
        ],
        'relations' => [
            'label' => 'The relations of a person or family',
            'help' => 'Family, friends, associates and colleagues, and the records they created, accumulated or are the subject of. Start from a person or a family. One step out.',
            'direction' => 'both', 'depth' => 1,
            'predicates' => ['hasChild', 'hasDescendant', 'hasSibling', 'hasOrHadSpouse', 'hasFamilyAssociationWith', 'knows', 'isAgentAssociatedWithAgent', 'hasOrHadWorkRelationWith', 'hasCreator', 'hasAccumulator', 'hasOrHadSubject'],
        ],
        'arrangement' => [
            'label' => 'An arrangement',
            'help' => 'What a fonds, series or file holds, down to three levels, as it is arranged. Start from a unit of description.',
            'direction' => 'in', 'depth' => 3,
            'predicates' => ['isOrWasIncludedIn'],
        ],
        'research' => [
            'label' => 'Research question',
            'help' => 'Starts empty: choose the starting points, relations, direction and depth yourself.',
            'direction' => 'both', 'depth' => 1,
            'predicates' => [],
        ],
    ];

    public static function iri(string $local): string
    {
        return self::RICO.$local;
    }

    /** The local name of a RiC-O IRI, or null for any other IRI. */
    public static function local(string $iri): ?string
    {
        return str_starts_with($iri, self::RICO) ? substr($iri, strlen(self::RICO)) : null;
    }

    public static function phrase(string $predicateIri): string
    {
        return self::PREDICATES[self::local($predicateIri) ?? ''][0] ?? $predicateIri;
    }

    public static function symmetric(string $predicateIri): bool
    {
        return self::PREDICATES[self::local($predicateIri) ?? ''][1] ?? false;
    }
}
