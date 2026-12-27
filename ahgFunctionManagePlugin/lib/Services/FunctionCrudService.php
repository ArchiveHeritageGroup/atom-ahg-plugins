<?php

namespace AhgFunctionManage\Services;

use AhgCore\Services\I18nService;
use AhgCore\Services\NoteService;
use AhgCore\Services\ObjectService;
use AhgCore\Services\OtherNameService;
use AhgCore\Services\RelationService;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Function CRUD Service
 *
 * Pure Laravel Query Builder implementation for ISDF Function entity operations.
 * Functions are stored in function_object + function_object_i18n tables.
 */
class FunctionCrudService
{
    /**
     * Get a function by ID with all related data.
     */
    public static function getById(int $id, string $culture = 'en'): ?array
    {
        $func = DB::table('function_object')
            ->join('object', 'function_object.id', '=', 'object.id')
            ->where('function_object.id', $id)
            ->where('object.class_name', 'QubitFunctionObject')
            ->select(
                'function_object.*',
                'object.created_at',
                'object.updated_at',
                'object.serial_number'
            )
            ->first();

        if (!$func) {
            return null;
        }

        $i18n = I18nService::getWithFallback('function_object_i18n', $id, $culture);
        $slug = ObjectService::getSlug($id);

        // Get type term name
        $typeName = null;
        if ($func->type_id) {
            $typeI18n = DB::table('term_i18n')
                ->where('id', $func->type_id)
                ->where('culture', $culture)
                ->first();
            $typeName = $typeI18n->name ?? null;
        }

        // Get description status term name
        $statusName = null;
        if ($func->description_status_id) {
            $statusI18n = DB::table('term_i18n')
                ->where('id', $func->description_status_id)
                ->where('culture', $culture)
                ->first();
            $statusName = $statusI18n->name ?? null;
        }

        // Get description detail term name
        $detailName = null;
        if ($func->description_detail_id) {
            $detailI18n = DB::table('term_i18n')
                ->where('id', $func->description_detail_id)
                ->where('culture', $culture)
                ->first();
            $detailName = $detailI18n->name ?? null;
        }

        // Related authority records (via relation table)
        $authority = function ($a) {
            $a->select('actor.id')->from('actor')
                ->whereNotIn('actor.id', function ($x) { $x->select('id')->from('repository'); })
                ->whereNotIn('actor.id', function ($x) { $x->select('id')->from('user'); })
                ->whereNotIn('actor.id', function ($x) { $x->select('id')->from('donor'); })
                ->whereNotIn('actor.id', function ($x) { $x->select('id')->from('rights_holder'); });
        };
        $relatedActors = DB::table('relation')
            ->leftJoin('actor_i18n as subject_name', function ($j) use ($culture) {
                $j->on('relation.subject_id', '=', 'subject_name.id')
                    ->where('subject_name.culture', '=', $culture);
            })
            ->leftJoin('actor_i18n as object_name', function ($j) use ($culture) {
                $j->on('relation.object_id', '=', 'object_name.id')
                    ->where('object_name.culture', '=', $culture);
            })
            ->leftJoin('slug as subject_slug', 'relation.subject_id', '=', 'subject_slug.object_id')
            ->leftJoin('slug as object_slug', 'relation.object_id', '=', 'object_slug.object_id')
            ->leftJoin('relation_i18n as ri', function ($j) use ($culture) {
                $j->on('relation.id', '=', 'ri.id')->where('ri.culture', '=', $culture);
            })
            // The other side must be an authority record: an actor that is not a
            // repository, user, donor or rights holder (all stored in actor too).
            // Base AtoM sets no ISDF relation type on a function-agent link, so
            // the old filter on the type (taxonomy 61) hid every agent.
            ->where(function ($q) use ($id, $authority) {
                $q->where(function ($w) use ($id, $authority) {
                    $w->where('relation.subject_id', $id)
                      ->whereIn('relation.object_id', $authority);
                })->orWhere(function ($w) use ($id, $authority) {
                    $w->where('relation.object_id', $id)
                      ->whereIn('relation.subject_id', $authority);
                });
            })
            ->select(
                'relation.id as relation_id',
                'relation.subject_id',
                'relation.object_id',
                'relation.type_id',
                'subject_name.authorized_form_of_name as subject_name',
                'object_name.authorized_form_of_name as object_name',
                'subject_slug.slug as subject_slug',
                'object_slug.slug as object_slug',
                'relation.start_date',
                'relation.end_date',
                'ri.date as relationDate',
                'ri.description as relationDescription'
            )
            ->get()
            ->all();

        return [
            'id' => $id,
            'slug' => $slug,
            'authorizedFormOfName' => $i18n->authorized_form_of_name ?? '',
            'classification' => $i18n->classification ?? '',
            'dates' => $i18n->dates ?? '',
            'description' => $i18n->description ?? '',
            'history' => $i18n->history ?? '',
            'legislation' => $i18n->legislation ?? '',
            'institutionIdentifier' => $i18n->institution_identifier ?? '',
            'revisionHistory' => $i18n->revision_history ?? '',
            'rules' => $i18n->rules ?? '',
            'sources' => $i18n->sources ?? '',
            'typeId' => $func->type_id,
            'typeName' => $typeName,
            'descriptionStatusId' => $func->description_status_id,
            'descriptionStatusName' => $statusName,
            'descriptionDetailId' => $func->description_detail_id,
            'descriptionDetailName' => $detailName,
            'descriptionIdentifier' => $func->description_identifier ?? '',
            'sourceStandard' => $func->source_standard ?? '',
            'sourceCulture' => $func->source_culture,
            'createdAt' => $func->created_at,
            'updatedAt' => $func->updated_at,
            'serialNumber' => $func->serial_number,
            'relatedActors' => $relatedActors,
            // ISDF 5.2 names + 5.4.3 maintenance notes (type ids 148/149/127)
            'parallelNames' => array_map(static fn ($n) => $n->name, OtherNameService::getByObjectId($id, 148, $culture)),
            'otherNames' => array_map(static fn ($n) => $n->name, OtherNameService::getByObjectId($id, 149, $culture)),
            'maintenanceNotes' => (NoteService::getByObjectId($id, 127, $culture)[0]->content ?? ''),
            'relatedFunctions' => self::getRelatedFunctions($id, $culture),
            'relatedResources' => self::getRelatedResources($id, $culture),
        ];
    }

    /**
     * Functions related to this function (bidirectional, via relation table).
     * Mirrors ActorCrudService::getRelatedActors but scoped to QubitFunctionObject.
     *
     * @return array<int, object>
     */
    public static function getRelatedFunctions(int $id, string $culture = 'en'): array
    {
        $select = function (string $thisCol, string $otherCol) use ($id, $culture) {
            return DB::table('relation')
                ->join('object as o', "relation.$otherCol", '=', 'o.id')
                ->leftJoin('function_object_i18n as fi', function ($j) use ($culture) {
                    $j->on('o.id', '=', 'fi.id')->where('fi.culture', '=', $culture);
                })
                ->leftJoin('relation_i18n as ri', function ($j) use ($culture) {
                    $j->on('relation.id', '=', 'ri.id')->where('ri.culture', '=', $culture);
                })
                ->leftJoin('slug as s', 'o.id', '=', 's.object_id')
                ->where("relation.$thisCol", $id)
                ->where('o.class_name', 'QubitFunctionObject')
                ->leftJoin('term_i18n as ti', function ($j) use ($culture) {
                    $j->on('relation.type_id', '=', 'ti.id')->where('ti.culture', '=', $culture);
                })
                ->select(
                    'relation.id as relationId',
                    'o.id',
                    'fi.authorized_form_of_name as name',
                    'ri.description as relationDescription',
                    's.slug',
                    'relation.type_id',
                    'ti.name as typeName',
                    'relation.start_date',
                    'relation.end_date',
                    'ri.date as relationDate'
                )
                ->get()
                ->all();
        };

        return array_merge($select('subject_id', 'object_id'), $select('object_id', 'subject_id'));
    }

    /**
     * Information objects related to this function (via relation table).
     *
     * @return array<int, object>
     */
    public static function getRelatedResources(int $id, string $culture = 'en'): array
    {
        return DB::table('relation')
            ->join('object as o', 'relation.object_id', '=', 'o.id')
            ->leftJoin('information_object_i18n as ioi', function ($j) use ($culture) {
                $j->on('o.id', '=', 'ioi.id')->where('ioi.culture', '=', $culture);
            })
            ->leftJoin('information_object as io', 'o.id', '=', 'io.id')
            ->leftJoin('relation_i18n as ri', function ($j) use ($culture) {
                $j->on('relation.id', '=', 'ri.id')->where('ri.culture', '=', $culture);
            })
            ->leftJoin('slug as s', 'o.id', '=', 's.object_id')
            ->where('relation.subject_id', $id)
            ->where('o.class_name', 'QubitInformationObject')
            ->select(
                'relation.id as relationId',
                'o.id',
                'ioi.title',
                'io.identifier',
                'ri.description as relationDescription',
                's.slug',
                'relation.start_date',
                'relation.end_date',
                'ri.date as relationDate'
            )
            ->get()
            ->all();
    }

    /**
     * Get a function by slug.
     */
    public static function getBySlug(string $slug, string $culture = 'en'): ?array
    {
        $objectId = ObjectService::resolveSlug($slug);
        if (!$objectId) {
            return null;
        }

        return self::getById($objectId, $culture);
    }

    /**
     * Create a new function.
     *
     * @return int The new function ID
     */
    public static function create(array $data, string $culture = 'en'): int
    {
        return DB::transaction(function () use ($data, $culture) {
            // 1. Create object record
            $id = ObjectService::create('QubitFunctionObject');

            // 2. Generate slug
            ObjectService::generateSlug($id, $data['authorizedFormOfName'] ?? null);

            // 3. Create function_object record
            DB::table('function_object')->insert([
                'id' => $id,
                'type_id' => !empty($data['typeId']) ? (int) $data['typeId'] : null,
                'description_status_id' => !empty($data['descriptionStatusId']) ? (int) $data['descriptionStatusId'] : null,
                'description_detail_id' => !empty($data['descriptionDetailId']) ? (int) $data['descriptionDetailId'] : null,
                'description_identifier' => $data['descriptionIdentifier'] ?? null,
                'source_standard' => $data['sourceStandard'] ?? null,
                'source_culture' => $culture,
            ]);

            // 4. Create function_object_i18n record
            $i18nData = self::buildI18nData($data);
            if (!empty($i18nData)) {
                I18nService::save('function_object_i18n', $id, $culture, $i18nData);
            }

            // 5. Names + maintenance notes
            self::saveOtherNamesOfType($id, 148, $data['parallelNames'] ?? [], $culture);
            self::saveOtherNamesOfType($id, 149, $data['otherNames'] ?? [], $culture);
            self::saveMaintenanceNote($id, $data['maintenanceNotes'] ?? '', $culture);

            return $id;
        });
    }

    /**
     * Update an existing function.
     */
    public static function update(int $id, array $data, string $culture = 'en'): void
    {
        DB::transaction(function () use ($id, $data, $culture) {
            // 1. Update function_object record
            $funcUpdate = [];
            if (array_key_exists('typeId', $data)) {
                $funcUpdate['type_id'] = !empty($data['typeId']) ? (int) $data['typeId'] : null;
            }
            if (array_key_exists('descriptionStatusId', $data)) {
                $funcUpdate['description_status_id'] = !empty($data['descriptionStatusId']) ? (int) $data['descriptionStatusId'] : null;
            }
            if (array_key_exists('descriptionDetailId', $data)) {
                $funcUpdate['description_detail_id'] = !empty($data['descriptionDetailId']) ? (int) $data['descriptionDetailId'] : null;
            }
            if (array_key_exists('descriptionIdentifier', $data)) {
                $funcUpdate['description_identifier'] = $data['descriptionIdentifier'];
            }
            if (array_key_exists('sourceStandard', $data)) {
                $funcUpdate['source_standard'] = $data['sourceStandard'];
            }
            if (!empty($funcUpdate)) {
                DB::table('function_object')->where('id', $id)->update($funcUpdate);
            }

            // 2. Update function_object_i18n
            $i18nData = self::buildI18nData($data);
            if (!empty($i18nData)) {
                I18nService::save('function_object_i18n', $id, $culture, $i18nData);
            }

            // 3. Names + maintenance notes (only when the form submitted them)
            if (array_key_exists('parallelNames', $data)) {
                self::saveOtherNamesOfType($id, 148, $data['parallelNames'], $culture);
            }
            if (array_key_exists('otherNames', $data)) {
                self::saveOtherNamesOfType($id, 149, $data['otherNames'], $culture);
            }
            if (array_key_exists('maintenanceNotes', $data)) {
                self::saveMaintenanceNote($id, $data['maintenanceNotes'], $culture);
            }

            // 4. Touch the object record
            ObjectService::touch($id);
            ObjectService::incrementSerialNumber($id);
        });
    }

    /**
     * Normalise a textarea/array value into a trimmed, non-empty list of lines.
     */
    protected static function splitLines($value): array
    {
        $lines = is_array($value) ? $value : preg_split('/\r\n|\r|\n/', (string) $value);

        return array_values(array_filter(array_map('trim', $lines), static fn ($v) => $v !== ''));
    }

    /**
     * Replace all other_name rows of a given type for an object (delete-then-insert).
     */
    protected static function saveOtherNamesOfType(int $id, int $typeId, $value, string $culture): void
    {
        OtherNameService::deleteByObjectId($id, $typeId);
        foreach (self::splitLines($value) as $name) {
            OtherNameService::save($id, $typeId, $name, $culture);
        }
    }

    /**
     * Upsert the single ISDF maintenance note (type 127) without touching other notes.
     */
    protected static function saveMaintenanceNote(int $id, $value, string $culture): void
    {
        $content = trim(is_array($value) ? implode("\n", $value) : (string) $value);
        $existing = NoteService::getByObjectId($id, 127, $culture);
        $existingId = isset($existing[0]->id) ? (int) $existing[0]->id : null;

        if ($content !== '') {
            NoteService::save($id, 127, $content, $culture, null, $existingId);
        } elseif ($existingId) {
            NoteService::delete($existingId);
        }
    }

    /**
     * Delete a function and all related data.
     */
    public static function delete(int $id): void
    {
        DB::transaction(function () use ($id) {
            // 1. Delete relations
            RelationService::deleteBySubjectOrObject($id);

            // 2. Delete function_object_i18n
            I18nService::delete('function_object_i18n', $id);

            // 3. Delete function_object record
            DB::table('function_object')->where('id', $id)->delete();

            // 4. Delete slug + object
            ObjectService::deleteObject($id);
        });
    }

    /**
     * The three relation kinds base AtoM's ISDF form manages (sfIsdfPlugin):
     * related functions, related authority records and related resources. Base
     * stores each as a relation row with the function as subject; only a
     * function-to-function link carries a type (ISDF relation types, taxonomy 61).
     */
    public const RELATION_KINDS = ['function', 'agent', 'resource'];

    /** ISDF relation type taxonomy (QubitTaxonomy::ISDF_RELATION_TYPE_ID). */
    public const ISDF_RELATION_TYPE_TAXONOMY = 61;

    /**
     * Get the ISDF relation type terms (category of relationship).
     */
    public static function getIsdfRelationTypes(string $culture = 'en'): array
    {
        return DB::table('term')
            ->leftJoin('term_i18n', function ($join) use ($culture) {
                $join->on('term.id', '=', 'term_i18n.id')
                     ->where('term_i18n.culture', '=', $culture);
            })
            ->where('term.taxonomy_id', self::ISDF_RELATION_TYPE_TAXONOMY)
            ->select(['term.id', 'term_i18n.name'])
            ->orderBy('term_i18n.name')
            ->get()
            ->all();
    }

    /**
     * Whether an object id is of the given relation kind: a function, an
     * authority record (an actor that is not a repository, user, donor or
     * rights holder) or a description (not the root).
     */
    public static function isOfKind(string $kind, int $id): bool
    {
        if ($id < 1) {
            return false;
        }
        switch ($kind) {
            case 'function':
                return DB::table('function_object')->where('id', $id)->exists();

            case 'agent':
                if (!DB::table('actor')->where('id', $id)->exists()) {
                    return false;
                }
                foreach (['repository', 'user', 'donor', 'rights_holder'] as $table) {
                    if (DB::table($table)->where('id', $id)->exists()) {
                        return false;
                    }
                }

                return true;

            case 'resource':
                return 1 !== $id && DB::table('information_object')->where('id', $id)->exists();
        }

        return false;
    }

    /**
     * Find the related record a user typed: its slug, or else its exact name
     * (authorised form of name, or title for a description) when only one
     * record of that kind has it.
     */
    public static function resolveRelationTarget(string $kind, string $value): ?int
    {
        $value = trim($value);
        if ('' === $value || !in_array($kind, self::RELATION_KINDS, true)) {
            return null;
        }

        $id = (int) DB::table('slug')->where('slug', $value)->value('object_id');
        if ($id && self::isOfKind($kind, $id)) {
            return $id;
        }

        $byName = [
            'function' => ['function_object_i18n', 'authorized_form_of_name'],
            'agent' => ['actor_i18n', 'authorized_form_of_name'],
            'resource' => ['information_object_i18n', 'title'],
        ][$kind];
        $ids = array_values(array_filter(
            array_map('intval', DB::table($byName[0])->where($byName[1], $value)->distinct()->pluck('id')->all()),
            static fn ($candidate) => self::isOfKind($kind, $candidate)
        ));

        return 1 === count($ids) ? $ids[0] : null;
    }

    /**
     * A relation date as base stores it (relation.start_date / end_date are DATE
     * columns): YYYY, YYYY-MM or YYYY-MM-DD. Returns false when the value
     * cannot be read, null when empty.
     *
     * @return string|false|null
     */
    public static function normaliseRelationDate(?string $value)
    {
        $value = trim((string) $value);
        if ('' === $value) {
            return null;
        }
        if (preg_match('/^(\d{4})$/', $value, $m)) {
            return $m[1].'-01-01';
        }
        if (preg_match('/^(\d{4})-(\d{2})$/', $value, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            return "{$m[1]}-{$m[2]}-01";
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return $value;
        }

        return false;
    }

    /**
     * The relation of the given kind, if it belongs to this function.
     */
    public static function findRelation(int $functionId, string $kind, int $relationId): ?object
    {
        $rel = DB::table('relation')->where('id', $relationId)->first();
        if (!$rel || ((int) $rel->subject_id !== $functionId && (int) $rel->object_id !== $functionId)) {
            return null;
        }
        $other = (int) $rel->subject_id === $functionId ? (int) $rel->object_id : (int) $rel->subject_id;

        return self::isOfKind($kind, $other) ? $rel : null;
    }

    /**
     * Add a relation, or edit one that belongs to this function.
     *
     * $data: targetId, typeId (functions only), description, date, startDate,
     * endDate. Dates must already be normalised.
     *
     * @return int|null the relation id, or null when refused
     */
    public static function saveRelation(int $functionId, string $kind, array $data, string $culture, ?int $relationId = null): ?int
    {
        $targetId = (int) ($data['targetId'] ?? 0);
        if (!in_array($kind, self::RELATION_KINDS, true)
            || !DB::table('function_object')->where('id', $functionId)->exists()
            || $targetId === $functionId
            || !self::isOfKind($kind, $targetId)) {
            return null;
        }

        $typeId = null;
        if ('function' === $kind && !empty($data['typeId'])) {
            $typeId = (int) $data['typeId'];
            if (!DB::table('term')->where('id', $typeId)->where('taxonomy_id', self::ISDF_RELATION_TYPE_TAXONOMY)->exists()) {
                return null;
            }
        }

        $base = [
            'start_date' => $data['startDate'] ?? null,
            'end_date' => $data['endDate'] ?? null,
        ];
        // Base sets a category only on function-to-function links; leave any
        // type on another kind of link as it is.
        if ('function' === $kind || !$relationId) {
            $base['type_id'] = $typeId;
        }

        if ($relationId) {
            $rel = self::findRelation($functionId, $kind, $relationId);
            if (!$rel) {
                return null;
            }
            // Keep the link's direction: change whichever side is not this function,
            // as base's relatedFunction component does.
            if ((int) $rel->subject_id === $functionId) {
                $base['object_id'] = $targetId;
            } else {
                $base['subject_id'] = $targetId;
            }
            $base['id'] = $relationId;
        } else {
            $base['subject_id'] = $functionId;
            $base['object_id'] = $targetId;
        }

        $i18n = [
            'description' => ('' === trim((string) ($data['description'] ?? ''))) ? null : trim((string) $data['description']),
            'date' => ('' === trim((string) ($data['date'] ?? ''))) ? null : trim((string) $data['date']),
        ];
        if (!$relationId && null === $i18n['description'] && null === $i18n['date']) {
            $i18n = [];
        }

        return DB::transaction(function () use ($functionId, $base, $culture, $i18n) {
            $id = RelationService::save($base, $culture, $i18n);
            ObjectService::touch($id);
            ObjectService::touch($functionId);

            return $id;
        });
    }

    /**
     * Delete a relation of the given kind, only if it belongs to this function.
     */
    public static function deleteRelation(int $functionId, string $kind, int $relationId): bool
    {
        if (!self::findRelation($functionId, $kind, $relationId)) {
            return false;
        }
        DB::transaction(function () use ($functionId, $relationId) {
            RelationService::delete($relationId);
            ObjectService::touch($functionId);
        });

        return true;
    }

    /**
     * Get ISDF function type terms.
     */
    public static function getFunctionTypes(string $culture = 'en'): array
    {
        return DB::table('term')
            ->leftJoin('term_i18n', function ($join) use ($culture) {
                $join->on('term.id', '=', 'term_i18n.id')
                     ->where('term_i18n.culture', '=', $culture);
            })
            ->where('term.taxonomy_id', 43) // ISDF Function Types taxonomy
            ->select(['term.id', 'term_i18n.name'])
            ->orderBy('term_i18n.name')
            ->get()
            ->all();
    }

    /**
     * Get description status terms (Draft, Revised, Final).
     */
    public static function getDescriptionStatuses(string $culture = 'en'): array
    {
        return DB::table('term')
            ->leftJoin('term_i18n', function ($join) use ($culture) {
                $join->on('term.id', '=', 'term_i18n.id')
                     ->where('term_i18n.culture', '=', $culture);
            })
            ->where('term.taxonomy_id', 33) // Description Statuses taxonomy
            ->select(['term.id', 'term_i18n.name'])
            ->orderBy('term_i18n.name')
            ->get()
            ->all();
    }

    /**
     * Get description detail terms (Full, Partial, Minimal).
     */
    public static function getDescriptionDetails(string $culture = 'en'): array
    {
        return DB::table('term')
            ->leftJoin('term_i18n', function ($join) use ($culture) {
                $join->on('term.id', '=', 'term_i18n.id')
                     ->where('term_i18n.culture', '=', $culture);
            })
            ->where('term.taxonomy_id', 31) // Description Detail Levels taxonomy
            ->select(['term.id', 'term_i18n.name'])
            ->orderBy('term_i18n.name')
            ->get()
            ->all();
    }

    /**
     * Build i18n data array from input data.
     */
    protected static function buildI18nData(array $data): array
    {
        $i18nData = [];
        $fieldMap = [
            'authorizedFormOfName' => 'authorized_form_of_name',
            'classification' => 'classification',
            'dates' => 'dates',
            'description' => 'description',
            'history' => 'history',
            'legislation' => 'legislation',
            'institutionIdentifier' => 'institution_identifier',
            'revisionHistory' => 'revision_history',
            'rules' => 'rules',
            'sources' => 'sources',
        ];

        foreach ($fieldMap as $inputKey => $dbKey) {
            if (array_key_exists($inputKey, $data)) {
                $i18nData[$dbKey] = $data[$inputKey];
            }
        }

        return $i18nData;
    }
}
