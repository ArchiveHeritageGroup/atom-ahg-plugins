<?php

namespace AhgInformationObjectManage\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Batch edit and batch rename of archival descriptions (#204).
 *
 * The records come from the clipboard. One set of operations - fields to set,
 * access points, a date, a creator, a title pattern - is planned against every
 * record and shown as a preview (field, before, after). Apply recomputes the
 * same plan against fresh data and writes each record through its Propel
 * object and ->save(), exactly as the edit form does, so the nested set, the
 * search index and the audit trails behave as for a normal edit.
 *
 * The planning half (normaliseSlugs, renameTitle, normaliseDate, plan) is pure
 * and is exercised by testing/batch-edit-check.php without a database.
 */
class BatchEditService
{
    /** Most records one batch may touch; every save also reindexes the record. */
    public const MAX_RECORDS = 500;

    /** Access point groups: form key => taxonomy id. */
    public const TERM_GROUPS = ['subject' => 35, 'place' => 42, 'genre' => 78];

    public const LEVEL_TAXONOMY = 34;
    public const EVENT_TYPE_TAXONOMY = 40;
    public const PUBLICATION_STATUS_TAXONOMY = 60;
    public const CREATION_EVENT_ID = 111;
    public const STATUS_TYPE_PUBLICATION_ID = 158;

    // ---------------------------------------------------------------- pure

    /**
     * Clean the posted slug list: strings only, trimmed, unique, slug-shaped.
     *
     * @param mixed $input array of slugs, or a JSON array string
     *
     * @return string[]
     */
    public static function normaliseSlugs($input): array
    {
        if (is_string($input)) {
            $decoded = json_decode($input, true);
            $input = is_array($decoded) ? $decoded : preg_split('/[\s,]+/', $input);
        }
        $out = [];
        foreach ((array) $input as $slug) {
            if (!is_string($slug)) {
                continue;
            }
            $slug = trim($slug);
            if ('' !== $slug && strlen($slug) <= 255 && preg_match('/^[^\s\/?#]+$/u', $slug)) {
                $out[$slug] = true;
            }
        }

        return array_keys($out);
    }

    /**
     * Apply a rename rule to one title. Find/replace is plain text (never a
     * regular expression); the prefix and suffix are not added a second time
     * when the title already has them, so running a batch twice is harmless.
     *
     * @param array{find?: string, replace?: string, ci?: bool, prefix?: string, suffix?: string} $rule
     */
    public static function renameTitle(string $title, array $rule): string
    {
        $find = (string) ($rule['find'] ?? '');
        $replace = (string) ($rule['replace'] ?? '');
        $new = $title;

        if ('' !== $find) {
            if (!empty($rule['ci'])) {
                $result = preg_replace('/'.preg_quote($find, '/').'/iu', str_replace(['\\', '$'], ['\\\\', '\\$'], $replace), $new);
                // Invalid UTF-8 makes preg_replace return null: leave the title alone.
                $new = null === $result ? $new : $result;
            } else {
                $new = str_replace($find, $replace, $new);
            }
        }

        $prefix = (string) ($rule['prefix'] ?? '');
        $suffix = (string) ($rule['suffix'] ?? '');
        if ('' !== $prefix && 0 !== strpos($new, $prefix)) {
            $new = $prefix.$new;
        }
        if ('' !== $suffix && (strlen($new) < strlen($suffix) || substr($new, -strlen($suffix)) !== $suffix)) {
            $new .= $suffix;
        }

        return $new;
    }

    /**
     * Normalise a start or end date to a full YYYY-MM-DD for the DATE columns
     * (the server runs MySQL with NO_ZERO_IN_DATE, so "1950-00-00" cannot be
     * stored). Accepts YYYY, YYYY-MM, YYYY-MM-DD, YYYYMM and YYYYMMDD. A partial
     * start date takes the first day, a partial end date the last day. Returns
     * null for empty input and false for anything else.
     *
     * @return null|false|string
     */
    public static function normaliseDate($value, bool $isEnd = false)
    {
        $value = trim((string) $value);
        if ('' === $value) {
            return null;
        }
        if (!preg_match('/^(\d{4})(?:-?(\d{2})(?:-?(\d{2}))?)?$/', $value, $m)) {
            return false;
        }
        $y = (int) $m[1];
        $mo = isset($m[2]) ? (int) $m[2] : ($isEnd ? 12 : 1);
        if ($mo < 1 || $mo > 12) {
            return false;
        }
        $d = isset($m[3]) ? (int) $m[3] : ($isEnd ? (int) date('t', mktime(0, 0, 0, $mo, 1, $y)) : 1);
        if (!checkdate($mo, $d, $y)) {
            return false;
        }

        return sprintf('%04d-%02d-%02d', $y, $mo, $d);
    }

    /** Whether the operations would do anything at all. */
    public static function hasOperations(array $ops): bool
    {
        foreach (['levelId', 'repositoryId', 'pubStatusId', 'accessConditions', 'reproductionConditions', 'languages', 'event', 'rename'] as $k) {
            if (!empty($ops[$k])) {
                return true;
            }
        }
        foreach (self::TERM_GROUPS as $group => $tax) {
            if (!empty($ops['terms'][$group])) {
                return true;
            }
        }

        return !empty($ops['creators']);
    }

    /**
     * The changes the operations make to one record. Fields already holding
     * the new value produce nothing, so an unchanged record has an empty plan.
     *
     * $record: title (?string), levelId, repositoryId, pubStatusId (?int),
     *   accessConditions, reproductionConditions (?string), languages (string[]),
     *   terms (group => [id => name]), creators ([actorId => name]),
     *   events (list of [typeId, actorId, date, start, end]).
     * $ops: as built by parseOperations(); names for terms/creators included.
     * $labels: level, repository, status, language, eventType => [id => name].
     *
     * @return array<int, array{field: string, before: string, after: string, value: mixed}>
     */
    public static function plan(array $record, array $ops, array $labels): array
    {
        $changes = [];
        $name = static function (string $list, $id) use ($labels): string {
            if (null === $id || '' === $id) {
                return '';
            }

            return (string) ($labels[$list][$id] ?? '#'.$id);
        };

        if (!empty($ops['rename'])) {
            $old = $record['title'];
            if (null !== $old && '' !== $old) {
                $new = self::renameTitle($old, $ops['rename']);
                if ($new !== $old) {
                    $changes[] = ['field' => 'title', 'before' => $old, 'after' => $new, 'value' => '' === trim($new) ? false : $new];
                }
            }
        }

        foreach (['levelId' => 'level', 'repositoryId' => 'repository', 'pubStatusId' => 'status'] as $key => $list) {
            if (!empty($ops[$key]) && (int) $ops[$key] !== (int) ($record[$key] ?? 0)) {
                $changes[] = ['field' => $key, 'before' => $name($list, $record[$key] ?? null), 'after' => $name($list, $ops[$key]), 'value' => (int) $ops[$key]];
            }
        }

        foreach (['accessConditions', 'reproductionConditions'] as $key) {
            if (isset($ops[$key]) && '' !== $ops[$key] && $ops[$key] !== (string) ($record[$key] ?? '')) {
                $changes[] = ['field' => $key, 'before' => (string) ($record[$key] ?? ''), 'after' => $ops[$key], 'value' => $ops[$key]];
            }
        }

        if (!empty($ops['languages']['codes'])) {
            $before = array_values((array) ($record['languages'] ?? []));
            $after = 'replace' === ($ops['languages']['mode'] ?? 'add')
                ? array_values(array_unique($ops['languages']['codes']))
                : array_values(array_unique(array_merge($before, $ops['languages']['codes'])));
            if ($after !== $before) {
                $show = static function (array $codes) use ($name): string {
                    return implode('; ', array_map(static function ($c) use ($name) { return $name('language', $c); }, $codes));
                };
                $changes[] = ['field' => 'languages', 'before' => $show($before), 'after' => $show($after), 'value' => $after];
            }
        }

        foreach (self::TERM_GROUPS as $group => $tax) {
            $existing = (array) ($record['terms'][$group] ?? []);
            $add = array_diff_key((array) ($ops['terms'][$group] ?? []), $existing);
            if ($add) {
                $changes[] = ['field' => $group, 'before' => implode('; ', $existing), 'after' => implode('; ', $existing + $add), 'value' => array_keys($add)];
            }
        }

        if (!empty($ops['event'])) {
            $e = $ops['event'];
            $exists = false;
            foreach ((array) ($record['events'] ?? []) as $ev) {
                if ((int) $ev['typeId'] === (int) $e['typeId'] && empty($ev['actorId'])
                    && (string) $ev['date'] === (string) $e['date'] && (string) $ev['start'] === (string) $e['start'] && (string) $ev['end'] === (string) $e['end']) {
                    $exists = true;

                    break;
                }
            }
            if (!$exists) {
                $changes[] = ['field' => 'event', 'before' => '', 'after' => self::describeEvent($e, $name('eventType', $e['typeId'])), 'value' => $e];
            }
        }

        $addCreators = array_diff_key((array) ($ops['creators'] ?? []), (array) ($record['creators'] ?? []));
        if ($addCreators) {
            $existing = (array) ($record['creators'] ?? []);
            $changes[] = ['field' => 'creators', 'before' => implode('; ', $existing), 'after' => implode('; ', $existing + $addCreators), 'value' => array_keys($addCreators)];
        }

        return $changes;
    }

    public static function describeEvent(array $e, string $typeName): string
    {
        $range = trim(($e['start'] ?? '').(($e['end'] ?? '') ? ' - '.$e['end'] : ''));
        $parts = array_filter([$e['date'] ?? '', $range ? '('.$range.')' : '']);

        return $typeName.': '.implode(' ', $parts);
    }

    // ------------------------------------------------- grid + rollback (pure)

    /** Columns the grid can show: key => the cell fields it holds. */
    public const GRID_COLUMNS = [
        'title' => ['title'], 'identifier' => ['identifier'], 'levelId' => ['levelId'],
        'dates' => ['date', 'dateStart', 'dateEnd'],
        'subject' => ['subject'], 'place' => ['place'], 'genre' => ['genre'],
    ];

    public const GRID_DEFAULT_COLUMNS = ['title', 'identifier', 'levelId', 'dates'];

    /** Plain names for rollback conflict messages. */
    public const FIELD_NAMES = [
        'title' => 'Title', 'identifier' => 'Identifier', 'levelId' => 'Level of description', 'repositoryId' => 'Repository',
        'pubStatusId' => 'Publication status', 'accessConditions' => 'Conditions governing access',
        'reproductionConditions' => 'Conditions governing reproduction', 'languages' => 'Language(s)',
        'subject' => 'Subject', 'place' => 'Place', 'genre' => 'Genre',
    ];

    /** Fields whose before value is a plain scalar that rollback puts back. */
    public const SCALAR_FIELDS = ['title', 'identifier', 'levelId', 'repositoryId', 'pubStatusId', 'accessConditions', 'reproductionConditions'];

    /** The record's first creation event (the date the grid edits), or null. */
    public static function firstCreationEvent(array $snap): ?array
    {
        foreach ((array) ($snap['events'] ?? []) as $e) {
            if (self::CREATION_EVENT_ID === (int) $e['typeId']) {
                return $e;
            }
        }

        return null;
    }

    /** Current cell values of one record for the grid. */
    public static function gridRow(array $snap): array
    {
        $e = self::firstCreationEvent($snap);
        $row = [
            'title' => (string) ($snap['title'] ?? ''),
            'identifier' => (string) ($snap['identifier'] ?? ''),
            'levelId' => null === ($snap['levelId'] ?? null) ? '' : (string) $snap['levelId'],
            'date' => $e ? (string) $e['date'] : '',
            'dateStart' => $e ? (string) $e['start'] : '',
            'dateEnd' => $e ? (string) $e['end'] : '',
        ];
        foreach (self::TERM_GROUPS as $group => $tax) {
            $row[$group] = implode('; ', (array) ($snap['terms'][$group] ?? []));
        }

        return $row;
    }

    /**
     * The changes one record's edited grid cells make. $cells is the parsed
     * form of the posted cells (see parseGridCells): title, identifier
     * strings; levelId int|null; date [date, start, end] already normalised;
     * term groups [id => name]. Cells equal to the current value change nothing.
     */
    public static function gridPlan(array $snap, array $cells, array $labels): array
    {
        $changes = [];
        foreach (['title', 'identifier'] as $key) {
            if (array_key_exists($key, $cells) && $cells[$key] !== (string) ($snap[$key] ?? '')) {
                $changes[] = ['field' => $key, 'before' => (string) ($snap[$key] ?? ''), 'after' => $cells[$key], 'value' => $cells[$key]];
            }
        }
        if (array_key_exists('levelId', $cells) && $cells['levelId'] && (int) $cells['levelId'] !== (int) ($snap['levelId'] ?? 0)) {
            $changes[] = ['field' => 'levelId', 'before' => (string) ($labels['level'][$snap['levelId'] ?? 0] ?? ''),
                'after' => (string) ($labels['level'][$cells['levelId']] ?? '#'.$cells['levelId']), 'value' => (int) $cells['levelId']];
        }
        if (isset($cells['date'])) {
            $e = self::firstCreationEvent($snap);
            $old = ['date' => $e ? (string) $e['date'] : '', 'start' => $e ? (string) $e['start'] : '', 'end' => $e ? (string) $e['end'] : ''];
            $new = $cells['date'];
            if ($new !== $old && ($e || $new !== ['date' => '', 'start' => '', 'end' => ''])) {
                $type = (string) ($labels['eventType'][self::CREATION_EVENT_ID] ?? 'Creation');
                $changes[] = ['field' => 'date', 'before' => $e ? self::describeEvent($old, $type) : '', 'after' => self::describeEvent($new, $type),
                    'value' => ['id' => $e ? (int) $e['id'] : null] + $new];
            }
        }
        foreach (self::TERM_GROUPS as $group => $tax) {
            if (!array_key_exists($group, $cells)) {
                continue;
            }
            $existing = (array) ($snap['terms'][$group] ?? []);
            $add = array_diff_key($cells[$group], $existing);
            $remove = array_diff_key($existing, $cells[$group]);
            if ($add || $remove) {
                $changes[] = ['field' => $group, 'before' => implode('; ', $existing), 'after' => implode('; ', $cells[$group]),
                    'value' => array_keys($add), 'remove' => array_keys($remove)];
            }
        }

        return $changes;
    }

    /** A field's raw value in a snapshot, as io_batch_edit_log stores it. */
    public static function rawField(array $snap, string $field)
    {
        if (in_array($field, self::SCALAR_FIELDS, true)) {
            return $snap[$field] ?? null;
        }
        if ('languages' === $field) {
            return array_values((array) ($snap['languages'] ?? []));
        }
        if (isset(self::TERM_GROUPS[$field])) {
            $ids = array_map('intval', array_keys((array) ($snap['terms'][$field] ?? [])));
            sort($ids);

            return $ids;
        }
        if ('date' === $field) {
            $e = self::firstCreationEvent($snap);

            return $e ? ['id' => (int) $e['id'], 'date' => (string) $e['date'], 'start' => (string) $e['start'], 'end' => (string) $e['end']] : null;
        }

        return null; // event, creators: nothing before, the batch added them
    }

    /**
     * A field's raw value after the change was written. $createdIds are the
     * ids of events the change added.
     */
    public static function rawAfter(array $snap, array $change, array $createdIds)
    {
        $field = $change['field'];
        if (in_array($field, self::SCALAR_FIELDS, true)) {
            return 'identifier' === $field && '' === (string) $change['value'] ? null : $change['value'];
        }
        if (isset(self::TERM_GROUPS[$field])) {
            $ids = array_values(array_diff(array_unique(array_merge(self::rawField($snap, $field), array_map('intval', $change['value']))), array_map('intval', $change['remove'] ?? [])));
            sort($ids);

            return $ids;
        }
        if ('date' === $field) {
            $v = $change['value'];

            return ['id' => $v['id'] ?: ($createdIds[0] ?? null), 'date' => (string) $v['date'], 'start' => (string) $v['start'], 'end' => (string) $v['end']];
        }
        if (in_array($field, ['event', 'creators'], true)) {
            return $createdIds;
        }

        return $change['value']; // languages, removeEvents
    }

    /**
     * Plan the undo of one logged record against its current values. The
     * record must still hold exactly what the batch wrote, field by field,
     * and must not have been saved since (object.updated_at); otherwise each
     * difference is a conflict and nothing is planned for it.
     *
     * @return array{0: array, 1: string[]} changes, conflicts
     */
    public static function rollbackPlan(array $snap, array $before, array $after, ?string $loggedUpdatedAt, ?string $currentUpdatedAt, array $labels): array
    {
        $changes = $conflicts = [];
        if (null !== $loggedUpdatedAt && $loggedUpdatedAt !== $currentUpdatedAt) {
            $conflicts[] = sprintf('Saved again since the batch (last change %s).', (string) $currentUpdatedAt);
        }
        $show = static function (string $field, $value) use ($labels): string {
            $list = ['levelId' => 'level', 'repositoryId' => 'repository', 'pubStatusId' => 'status'][$field] ?? null;
            if (null === $value) {
                return '';
            }

            return $list ? (string) ($labels[$list][$value] ?? '#'.$value) : (is_array($value) ? implode('; ', $value) : (string) $value);
        };
        $eventsById = array_column((array) ($snap['events'] ?? []), null, 'id');

        foreach ($after as $field => $wrote) {
            if (in_array($field, self::SCALAR_FIELDS, true) || 'languages' === $field) {
                $now = self::rawField($snap, $field);
                $norm = static function ($v) { return null === $v || '' === $v ? null : (string) $v; };
                $same = 'languages' === $field ? self::sameSet($now, $wrote) : $norm($now) === $norm($wrote);
                if (!$same) {
                    $conflicts[] = sprintf('%s has changed since the batch.', self::FIELD_NAMES[$field] ?? $field);
                } elseif ('pubStatusId' !== $field || null !== ($before[$field] ?? null)) {
                    $changes[] = ['field' => $field, 'before' => $show($field, $now), 'after' => $show($field, $before[$field] ?? null), 'value' => $before[$field] ?? null];
                }
            } elseif (isset(self::TERM_GROUPS[$field])) {
                $now = self::rawField($snap, $field);
                if (!self::sameSet($now, $wrote)) {
                    $conflicts[] = sprintf('%s access points have changed since the batch.', self::FIELD_NAMES[$field]);

                    continue;
                }
                $old = array_map('intval', (array) ($before[$field] ?? []));
                $names = (array) ($snap['terms'][$field] ?? []);
                $changes[] = ['field' => $field, 'before' => implode('; ', $names),
                    'after' => implode('; ', array_map(static function ($id) use ($names) { return $names[$id] ?? '#'.$id; }, $old)),
                    'value' => array_values(array_diff($old, $now)), 'remove' => array_values(array_diff($now, $old))];
            } elseif ('date' === $field) {
                $e = $eventsById[$wrote['id'] ?? 0] ?? null;
                if (!$e || [(string) $e['date'], (string) $e['start'], (string) $e['end']] !== [$wrote['date'], $wrote['start'], $wrote['end']]) {
                    $conflicts[] = 'The date has changed since the batch.';
                } elseif (empty($before['date'])) {
                    $changes[] = ['field' => 'removeEvents', 'before' => self::describeEvent($wrote, 'Date'), 'after' => '', 'value' => [(int) $wrote['id']]];
                } else {
                    $changes[] = ['field' => 'date', 'before' => self::describeEvent($wrote, 'Date'), 'after' => self::describeEvent($before['date'], 'Date'), 'value' => $before['date']];
                }
            } elseif (in_array($field, ['event', 'creators'], true)) {
                $missing = array_diff((array) $wrote, array_keys($eventsById));
                if ($missing) {
                    $conflicts[] = sprintf('An added %s has been removed since the batch.', 'event' === $field ? 'date' : 'creator');
                } elseif ($wrote) {
                    $changes[] = ['field' => 'removeEvents', 'before' => $show($field, array_map(static function ($id) { return '#'.$id; }, $wrote)), 'after' => '', 'value' => array_map('intval', $wrote)];
                }
            }
        }

        return [$conflicts ? [] : $changes, $conflicts];
    }

    private static function sameSet($a, $b): bool
    {
        $a = array_map('strval', (array) $a);
        $b = array_map('strval', (array) $b);
        sort($a);
        sort($b);

        return $a === $b;
    }

    // ------------------------------------------------------- database reads

    /**
     * Read and validate the posted operations. Names typed for access points
     * and creators must match exactly one existing term or authority record
     * (case-insensitive); nothing is created.
     *
     * @return array{0: array, 1: string[]} operations, errors
     */
    public static function parseOperations(array $post, string $culture, array $labels): array
    {
        $ops = ['terms' => []];
        $errors = [];

        foreach (['levelId' => 'level', 'repositoryId' => 'repository', 'pubStatusId' => 'status'] as $key => $list) {
            $id = (int) ($post[$key] ?? 0);
            if ($id) {
                if (isset($labels[$list][$id])) {
                    $ops[$key] = $id;
                } else {
                    $errors[] = 'Unknown value for '.$key.'.';
                }
            }
        }

        foreach (['accessConditions', 'reproductionConditions'] as $key) {
            $value = trim((string) ($post[$key] ?? ''));
            if ('' !== $value) {
                $ops[$key] = $value;
            }
        }

        $codes = array_values(array_filter((array) ($post['languages'] ?? []), static function ($c) use ($labels) {
            return is_string($c) && isset($labels['language'][$c]);
        }));
        if ($codes) {
            $ops['languages'] = ['mode' => 'replace' === ($post['languagesMode'] ?? '') ? 'replace' : 'add', 'codes' => $codes];
        }

        foreach (self::TERM_GROUPS as $group => $tax) {
            [$found, $missing] = self::resolveTerms(self::lines($post[$group] ?? ''), $tax, $culture);
            $ops['terms'][$group] = $found;
            foreach ($missing as $m) {
                $errors[] = sprintf('No single %s term named "%s".', $group, $m);
            }
        }

        [$ops['creators'], $missing] = self::resolveActors(self::lines($post['creators'] ?? ''), $culture);
        foreach ($missing as $m) {
            $errors[] = sprintf('No single authority record named "%s".', $m);
        }

        $date = trim((string) ($post['eventDate'] ?? ''));
        $start = self::normaliseDate($post['eventStart'] ?? '');
        $end = self::normaliseDate($post['eventEnd'] ?? '', true);
        if ('' !== $date || null !== $start || null !== $end) {
            $typeId = (int) ($post['eventTypeId'] ?? self::CREATION_EVENT_ID);
            if (false === $start || false === $end) {
                $errors[] = 'Start and end dates must be YYYY, YYYY-MM or YYYY-MM-DD.';
            } elseif (!isset($labels['eventType'][$typeId])) {
                $errors[] = 'Unknown event type.';
            } elseif (null !== $start && null !== $end && $start > $end) {
                $errors[] = 'The start date is after the end date.';
            } else {
                $ops['event'] = ['typeId' => $typeId, 'date' => $date, 'start' => (string) $start, 'end' => (string) $end];
            }
        }

        $rename = [
            'find' => (string) ($post['renameFind'] ?? ''),
            'replace' => (string) ($post['renameReplace'] ?? ''),
            'ci' => !empty($post['renameCi']),
            'prefix' => (string) ($post['renamePrefix'] ?? ''),
            'suffix' => (string) ($post['renameSuffix'] ?? ''),
        ];
        if ('' !== $rename['find'] || '' !== $rename['prefix'] || '' !== $rename['suffix']) {
            $ops['rename'] = $rename;
        }

        return [$ops, $errors];
    }

    /** Dropdown values and display names used by the form and the preview. */
    public static function labels(string $culture): array
    {
        $repos = DB::table('repository as r')
            ->join('actor_i18n as a', 'a.id', '=', 'r.id')
            ->whereIn('a.culture', [$culture, 'en'])
            ->orderByRaw('a.culture = ? DESC', [$culture])
            ->get(['r.id', 'a.authorized_form_of_name as name']);
        $repositories = [];
        foreach ($repos as $r) {
            if (!isset($repositories[(int) $r->id]) && null !== $r->name) {
                $repositories[(int) $r->id] = (string) $r->name;
            }
        }
        asort($repositories, SORT_NATURAL | SORT_FLAG_CASE);

        return [
            'level' => self::termNames(self::LEVEL_TAXONOMY, $culture),
            'repository' => $repositories,
            'status' => self::termNames(self::PUBLICATION_STATUS_TAXONOMY, $culture),
            'eventType' => self::termNames(self::EVENT_TYPE_TAXONOMY, $culture),
            'language' => \AhgCore\Services\InformationObjectCrudService::getLanguageChoices(),
        ];
    }

    /**
     * Load the records by slug.
     *
     * @return array{0: \QubitInformationObject[], 1: string[]} records keyed by id, slugs not found
     */
    public static function loadRecords(array $slugs): array
    {
        $records = [];
        $missing = [];
        foreach (array_slice($slugs, 0, self::MAX_RECORDS) as $slug) {
            $resource = \QubitObject::getBySlug($slug);
            if ($resource instanceof \QubitInformationObject && \QubitInformationObject::ROOT_ID != $resource->id) {
                $records[(int) $resource->id] = $resource;
            } else {
                $missing[] = $slug;
            }
        }

        return [$records, $missing];
    }

    /** Current values of one record, in the shape plan() reads. */
    public static function snapshot(\QubitInformationObject $resource, string $culture): array
    {
        $id = (int) $resource->id;
        $row = DB::table('information_object')->where('id', $id)->first(['level_of_description_id', 'repository_id', 'identifier']);
        $i18n = DB::table('information_object_i18n')->where('id', $id)->where('culture', $culture)
            ->first(['title', 'access_conditions', 'reproduction_conditions']);
        $status = DB::table('status')->where('object_id', $id)->where('type_id', self::STATUS_TYPE_PUBLICATION_ID)->value('status_id');

        $terms = array_fill_keys(array_keys(self::TERM_GROUPS), []);
        $byTax = array_flip(self::TERM_GROUPS);
        foreach (DB::table('object_term_relation as r')->join('term as t', 't.id', '=', 'r.term_id')
            ->leftJoin('term_i18n as ti', function ($j) use ($culture) {
                $j->on('ti.id', '=', 't.id')->where('ti.culture', '=', $culture);
            })
            ->leftJoin('term_i18n as ts', function ($j) {
                $j->on('ts.id', '=', 't.id')->on('ts.culture', '=', 't.source_culture');
            })
            ->where('r.object_id', $id)->whereIn('t.taxonomy_id', self::TERM_GROUPS)
            ->orderBy('r.id')
            ->get(['t.id', 't.taxonomy_id', DB::raw('COALESCE(ti.name, ts.name) as name')]) as $t) {
            $terms[$byTax[(int) $t->taxonomy_id]][(int) $t->id] = (string) $t->name;
        }

        $events = [];
        $creators = [];
        foreach (DB::table('event as e')
            ->leftJoin('event_i18n as ei', function ($j) use ($culture) {
                $j->on('ei.id', '=', 'e.id')->where('ei.culture', '=', $culture);
            })
            ->leftJoin('actor_i18n as a', function ($j) use ($culture) {
                $j->on('a.id', '=', 'e.actor_id')->where('a.culture', '=', $culture);
            })
            ->where('e.object_id', $id)->orderBy('e.id')
            ->get(['e.id', 'e.type_id', 'e.actor_id', 'e.start_date', 'e.end_date', 'ei.date', 'a.authorized_form_of_name as actor']) as $e) {
            $events[] = ['id' => (int) $e->id, 'typeId' => (int) $e->type_id, 'actorId' => $e->actor_id ? (int) $e->actor_id : null, 'date' => (string) $e->date,
                'start' => self::trimDate($e->start_date), 'end' => self::trimDate($e->end_date)];
            if (self::CREATION_EVENT_ID === (int) $e->type_id && $e->actor_id) {
                $creators[(int) $e->actor_id] = (string) ($e->actor ?? '#'.$e->actor_id);
            }
        }

        return [
            'id' => $id,
            'slug' => (string) $resource->slug,
            'title' => $i18n ? $i18n->title : null,
            'identifier' => $row ? $row->identifier : null,
            'levelId' => $row && $row->level_of_description_id ? (int) $row->level_of_description_id : null,
            'repositoryId' => $row && $row->repository_id ? (int) $row->repository_id : null,
            'pubStatusId' => $status ? (int) $status : null,
            'accessConditions' => $i18n ? $i18n->access_conditions : null,
            'reproductionConditions' => $i18n ? $i18n->reproduction_conditions : null,
            'languages' => array_values((array) $resource->language),
            'terms' => $terms,
            'creators' => $creators,
            'events' => $events,
        ];
    }

    /**
     * Plan every record and note the ones that will be skipped.
     *
     * @return array<int, array{id: int, slug: string, title: string, changes: array, skip: ?string}>
     */
    public static function preview(array $records, array $ops, array $labels, string $culture): array
    {
        $rows = [];
        foreach ($records as $id => $resource) {
            $snap = self::snapshot($resource, $culture);
            $changes = self::plan($snap, $ops, $labels);
            $rows[$id] = [
                'id' => $id,
                'slug' => $snap['slug'],
                'title' => (string) ($snap['title'] ?? $resource->getTitle(['cultureFallback' => true])),
                'changes' => $changes,
                'skip' => self::skipReason($resource, $changes),
            ];
        }

        return $rows;
    }

    // ------------------------------------------- grid + rollback (database)

    public const LOG_TABLE = 'io_batch_edit_log';

    /**
     * Read one record's posted grid cells into the shape gridPlan() takes.
     * Only the edited cells are posted; a date cell that was not edited takes
     * the record's current value, so the date, start and end stay together.
     *
     * @return array{0: array, 1: array<string, string>} parsed cells, errors by field
     */
    public static function parseGridCells(array $snap, array $cells, string $culture, array $labels): array
    {
        $parsed = $errors = [];
        $current = self::gridRow($snap);
        foreach (['title', 'identifier'] as $key) {
            if (isset($cells[$key]) && is_string($cells[$key])) {
                $value = trim($cells[$key]);
                if ('title' === $key && '' === $value) {
                    $errors[$key] = 'A title is required.';
                } elseif (mb_strlen($value) > 1024) {
                    $errors[$key] = 'At most 1024 characters.';
                } else {
                    $parsed[$key] = $value;
                }
            }
        }
        if (isset($cells['levelId']) && '' !== (string) $cells['levelId']) {
            if (isset($labels['level'][(int) $cells['levelId']])) {
                $parsed['levelId'] = (int) $cells['levelId'];
            } else {
                $errors['levelId'] = 'Choose a level from the list.';
            }
        }
        if (array_intersect_key($cells, ['date' => 1, 'dateStart' => 1, 'dateEnd' => 1])) {
            $pick = static function ($k) use ($cells, $current) { return trim((string) (isset($cells[$k]) && is_string($cells[$k]) ? $cells[$k] : $current[$k])); };
            $start = self::normaliseDate($pick('dateStart'));
            $end = self::normaliseDate($pick('dateEnd'), true);
            if (false === $start) {
                $errors['dateStart'] = 'Use YYYY, YYYY-MM or YYYY-MM-DD.';
            }
            if (false === $end) {
                $errors['dateEnd'] = 'Use YYYY, YYYY-MM or YYYY-MM-DD.';
            } elseif (is_string($start) && is_string($end) && $start > $end) {
                $errors['dateEnd'] = 'The end date is before the start date.';
            }
            if (!isset($errors['dateStart']) && !isset($errors['dateEnd'])) {
                $parsed['date'] = ['date' => $pick('date'), 'start' => (string) $start, 'end' => (string) $end];
            }
        }
        foreach (self::TERM_GROUPS as $group => $tax) {
            if (isset($cells[$group]) && is_string($cells[$group])) {
                [$found, $missing] = self::resolveTerms(self::lines(str_replace(';', "\n", $cells[$group])), $tax, $culture);
                if ($missing) {
                    $errors[$group] = sprintf('No single term named "%s".', implode('", "', $missing));
                } else {
                    $parsed[$group] = $found;
                }
            }
        }

        return [$parsed, $errors];
    }

    /**
     * Plan every record with edited grid cells. Rows carry the per-cell
     * errors; a row with errors plans nothing.
     */
    public static function gridPreview(array $records, array $cells, array $labels, string $culture): array
    {
        $rows = [];
        foreach (array_intersect_key($records, $cells) as $id => $resource) {
            $snap = self::snapshot($resource, $culture);
            [$parsed, $errors] = self::parseGridCells($snap, $cells[$id], $culture, $labels);
            $changes = $errors ? [] : self::gridPlan($snap, $parsed, $labels);
            $rows[$id] = [
                'id' => $id,
                'slug' => $snap['slug'],
                'title' => (string) ($snap['title'] ?? $resource->getTitle(['cultureFallback' => true])),
                'changes' => $changes,
                'skip' => $errors ? null : self::skipReason($resource, $changes),
                'errors' => $errors,
            ];
        }

        return $rows;
    }

    /** Save the edited grid cells through the shared write path. */
    public static function gridApply(array $records, array $cells, array $labels, string $culture, string $batchId): array
    {
        return self::write(array_intersect_key($records, $cells), static function (array $snap) use ($cells, $labels, $culture) {
            [$parsed, $errors] = self::parseGridCells($snap, $cells[$snap['id']], $culture, $labels);

            return $errors ? [[], 'Not valid: '.implode(' ', $errors)] : [self::gridPlan($snap, $parsed, $labels), null];
        }, $culture, $batchId, 'grid');
    }

    /** Whether the rollback log table exists on this site. */
    public static function logInstalled(): bool
    {
        try {
            return DB::schema()->hasTable(self::LOG_TABLE);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Record what one write changed, in raw values, so it can be rolled back. */
    private static function log(string $kind, string $batchId, ?string $rollsBack, \QubitInformationObject $resource, array $snap, array $changes, array $created, string $culture): void
    {
        try {
            $before = $after = [];
            foreach ($changes as $i => $c) {
                $before[$c['field']] = self::rawField($snap, $c['field']);
                $after[$c['field']] = self::rawAfter($snap, $c, $created[$i] ?? []);
            }
            $updated = $resource->updatedAt;
            $user = \sfContext::hasInstance() ? \sfContext::getInstance()->getUser() : null;
            DB::table(self::LOG_TABLE)->insert([
                'batch_id' => $batchId,
                'kind' => $kind,
                'rolls_back' => $rollsBack,
                'user_id' => $user && $user->isAuthenticated() ? $user->getAttribute('user_id') : null,
                'username' => $user && $user->isAuthenticated() ? (string) ($user->getAttribute('username') ?? $user->getUsername()) : null,
                'object_id' => (int) $resource->id,
                'culture' => $culture,
                'before_values' => json_encode($before),
                'after_values' => json_encode($after),
                'object_updated_at' => $updated instanceof \DateTimeInterface ? $updated->format('Y-m-d H:i:s') : ($updated ? (string) $updated : null),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            // ponytail: a site without the table still edits; that batch just cannot be rolled back.
            error_log('Batch edit log error: '.$e->getMessage());
        }
    }

    /** The logged rows of one batch or grid save (never of a rollback). */
    public static function batchRows(string $batchId): array
    {
        if (!preg_match('/^[a-f0-9]{16}$/', $batchId) || !self::logInstalled()) {
            return [];
        }

        return DB::table(self::LOG_TABLE)->where('batch_id', $batchId)->whereIn('kind', ['batch', 'grid'])->orderBy('id')->get()->all();
    }

    /** Only the user who ran the batch, or an administrator, may roll it back. */
    public static function mayRollBack(array $rows, $userId, bool $isAdmin): bool
    {
        if (!$rows) {
            return false;
        }

        return $isAdmin || (null !== $userId && (int) $rows[0]->user_id === (int) $userId);
    }

    /**
     * Plan the rollback of every record of a batch not yet rolled back.
     *
     * @return array{0: array, 1: array, 2: bool} rows for the page, records keyed by id, any conflict
     */
    public static function rollbackPreview(array $logRows, array $labels): array
    {
        $rows = $records = [];
        $anyConflict = false;
        foreach ($logRows as $log) {
            if ($log->rolled_back_at) {
                continue;
            }
            $id = (int) $log->object_id;
            $resource = \QubitInformationObject::getById($id);
            if (!$resource) {
                $rows[$id] = ['id' => $id, 'slug' => '', 'title' => '#'.$id, 'changes' => [], 'skip' => 'The description has been deleted.'];
                $anyConflict = true;

                continue;
            }
            $snap = self::snapshot($resource, (string) $log->culture);
            [$changes, $conflicts] = self::rollbackPlan($snap, (array) json_decode($log->before_values, true), (array) json_decode($log->after_values, true),
                $log->object_updated_at, DB::table('object')->where('id', $id)->value('updated_at'), $labels);
            if (!$conflicts && null !== ($skip = self::skipReason($resource, $changes))) {
                $conflicts[] = $skip;
            }
            $anyConflict = $anyConflict || (bool) $conflicts;
            $records[$id] = $resource;
            $rows[$id] = ['id' => $id, 'slug' => (string) $resource->slug, 'title' => (string) ($snap['title'] ?? $resource->getTitle(['cultureFallback' => true])),
                'changes' => $changes, 'skip' => $conflicts ? implode(' ', $conflicts) : null];
        }

        return [$rows, $records, $anyConflict];
    }

    /**
     * Roll a batch back as one step. Refuses the whole rollback when any
     * record conflicts (returns null and the preview rows); otherwise writes
     * every record back through write(), so the rollback is itself logged,
     * audited and reindexed, and marks the logged rows as rolled back.
     *
     * @return array{0: ?array, 1: array} results (null when refused), preview rows
     */
    public static function rollback(string $batchId, array $labels, string $newBatchId, $userId): array
    {
        $logRows = self::batchRows($batchId);
        [$rows, $records, $anyConflict] = self::rollbackPreview($logRows, $labels);
        if ($anyConflict || !$records) {
            return [null, $rows];
        }
        $byObject = [];
        foreach ($logRows as $log) {
            if (!$log->rolled_back_at) {
                $byObject[(int) $log->object_id] = $log;
            }
        }
        $culture = (string) reset($byObject)->culture; // one batch runs in one culture
        $results = self::write($records, static function (array $snap) use ($byObject, $labels) {
            $log = $byObject[$snap['id']];
            [$changes, $conflicts] = self::rollbackPlan($snap, (array) json_decode($log->before_values, true), (array) json_decode($log->after_values, true),
                $log->object_updated_at, DB::table('object')->where('id', $snap['id'])->value('updated_at'), $labels);

            return [$changes, $conflicts ? implode(' ', $conflicts) : null];
        }, $culture, $newBatchId, 'rollback', $batchId);
        foreach ($results as $id => $result) {
            if (in_array($result['status'], ['updated', 'unchanged'], true)) {
                DB::table(self::LOG_TABLE)->where('id', $byObject[$id]->id)->update(['rolled_back_at' => date('Y-m-d H:i:s'), 'rolled_back_by' => $userId]);
            }
        }

        return [$results, $rows];
    }

    /** Recent batch and grid saves, newest first; everyone's for administrators. */
    public static function history($userId, bool $isAdmin, int $page, int $perPage = 50): array
    {
        if (!self::logInstalled()) {
            return [];
        }
        $q = DB::table(self::LOG_TABLE)->whereIn('kind', ['batch', 'grid']);
        if (!$isAdmin) {
            $q->where('user_id', (int) $userId);
        }

        return $q->groupBy('batch_id', 'kind', 'user_id', 'username')
            ->orderByRaw('MIN(created_at) DESC')
            ->forPage(max(1, $page), $perPage)
            ->get(['batch_id', 'kind', 'user_id', 'username', DB::raw('MIN(created_at) as created_at'), DB::raw('COUNT(*) as records'),
                DB::raw('SUM(rolled_back_at IS NOT NULL) as rolled_back')])->all();
    }

    // ------------------------------------------------------------- writes

    /**
     * Apply the operations. Every record is planned again against its current
     * values, then saved through Propel in its own transaction.
     *
     * @return array<int, array{id: int, slug: string, title: string, status: string, message: string, changes: array}>
     */
    public static function apply(array $records, array $ops, array $labels, string $culture, string $batchId): array
    {
        return self::write($records, static function (array $snap) use ($ops, $labels) {
            return [self::plan($snap, $ops, $labels), null];
        }, $culture, $batchId, 'batch');
    }

    /**
     * The one write path for batch edit, grid edit and rollback. $planner gets
     * the record's current values and returns [changes, skip reason or null];
     * each record is then checked, written through Propel in its own
     * transaction (so the tree, search index and audit behave as for a normal
     * edit), recorded in io_batch_edit_log for rollback, and audited.
     *
     * @param string $kind batch, grid or rollback
     */
    public static function write(array $records, callable $planner, string $culture, string $batchId, string $kind, ?string $rollsBack = null): array
    {
        $results = [];
        foreach ($records as $id => $resource) {
            $snap = self::snapshot($resource, $culture);
            [$changes, $skip] = $planner($snap, $resource);
            $title = (string) ($snap['title'] ?? $resource->getTitle(['cultureFallback' => true]));
            $result = ['id' => $id, 'slug' => $snap['slug'], 'title' => $title, 'changes' => $changes, 'status' => 'unchanged', 'message' => ''];

            if (null !== ($skip = $skip ?? self::skipReason($resource, $changes))) {
                $result['status'] = 'skipped';
                $result['message'] = $skip;
                $results[$id] = $result;

                continue;
            }
            if (!$changes) {
                $results[$id] = $result;

                continue;
            }

            $conn = \Propel::getConnection();
            $conn->beginTransaction();

            try {
                $created = [];
                foreach ($changes as $i => $change) {
                    $created[$i] = self::applyChange($resource, $change, $culture);
                }
                $resource->save();
                $conn->commit();
                $result['status'] = 'updated';
                // New events have their ids once saved; read them off the objects.
                foreach ($created as $i => $events) {
                    $created[$i] = array_map(static function ($e) { return (int) $e->id; }, $events);
                }
                self::log($kind, $batchId, $rollsBack, $resource, $snap, $changes, $created, $culture);
                self::audit($resource, $snap, $changes, $batchId, count($records), $kind, $rollsBack);
            } catch (\Throwable $e) {
                $conn->rollBack();
                $result['status'] = 'error';
                $result['message'] = $e->getMessage();
            }
            $results[$id] = $result;
        }

        return $results;
    }

    /**
     * Stage one change on the record. Returns the QubitEvent objects it
     * created (their ids are known after save), so rollback can remove them.
     *
     * @return \QubitEvent[]
     */
    private static function applyChange(\QubitInformationObject $resource, array $change, string $culture): array
    {
        $created = [];
        switch ($change['field']) {
            case 'title':
                $resource->__set('title', $change['value'], ['culture' => $culture]);

                break;

            case 'identifier':
                $resource->identifier = '' === (string) $change['value'] ? null : $change['value'];

                break;

            case 'levelId':
                $resource->levelOfDescriptionId = $change['value'];

                break;

            case 'repositoryId':
                $resource->repositoryId = $change['value'];

                break;

            case 'pubStatusId':
                $resource->setPublicationStatus($change['value']);

                break;

            case 'accessConditions':
            case 'reproductionConditions':
                $resource->__set($change['field'], $change['value'], ['culture' => $culture]);

                break;

            case 'languages':
                $resource->language = $change['value'];

                break;

            case 'subject':
            case 'place':
            case 'genre':
                foreach ($change['value'] as $termId) {
                    $relation = new \QubitObjectTermRelation();
                    $relation->termId = $termId;
                    $resource->objectTermRelationsRelatedByobjectId[] = $relation;
                }
                if (!empty($change['remove'])) {
                    foreach (DB::table('object_term_relation')->where('object_id', $resource->id)
                        ->whereIn('term_id', $change['remove'])->pluck('id') as $relationId) {
                        if ($relation = \QubitObjectTermRelation::getById($relationId)) {
                            $relation->indexObjectOnDelete = false; // the record save reindexes
                            $relation->delete();
                        }
                    }
                }

                break;

            case 'event':
                $event = new \QubitEvent();
                $event->typeId = $change['value']['typeId'];
                $event->startDate = '' === $change['value']['start'] ? null : $change['value']['start'];
                $event->endDate = '' === $change['value']['end'] ? null : $change['value']['end'];
                if ('' !== $change['value']['date']) {
                    $event->__set('date', $change['value']['date'], ['culture' => $culture]);
                }
                $resource->eventsRelatedByobjectId[] = $event;
                $created[] = $event;

                break;

            case 'date':
                // Grid date: edit the record's first creation event, or add one.
                $v = $change['value'];
                $event = empty($v['id']) ? new \QubitEvent() : \QubitEvent::getById($v['id']);
                if (!$event) {
                    throw new \RuntimeException('The date to change no longer exists.');
                }
                $event->startDate = '' === $v['start'] ? null : $v['start'];
                $event->endDate = '' === $v['end'] ? null : $v['end'];
                $event->__set('date', '' === $v['date'] ? null : $v['date'], ['culture' => $culture]);
                if (empty($v['id'])) {
                    $event->typeId = self::CREATION_EVENT_ID;
                    $resource->eventsRelatedByobjectId[] = $event;
                    $created[] = $event;
                } else {
                    $event->indexOnSave = false; // the record save reindexes
                    $event->save();
                }

                break;

            case 'removeEvents':
                foreach ($change['value'] as $eventId) {
                    if ($event = \QubitEvent::getById($eventId)) {
                        $event->indexOnSave = false;
                        $event->delete();
                    }
                }

                break;

            case 'creators':
                foreach ($change['value'] as $actorId) {
                    $event = new \QubitEvent();
                    $event->typeId = self::CREATION_EVENT_ID;
                    $event->actorId = $actorId;
                    $resource->eventsRelatedByobjectId[] = $event;
                    $created[] = $event;
                }

                break;
        }

        return $created;
    }

    /** Why a record will not be written, or null when it will. */
    private static function skipReason(\QubitInformationObject $resource, array $changes): ?string
    {
        if (!$changes) {
            return null;
        }
        if (!\AtomExtensions\Services\AclService::check($resource, 'update')) {
            return 'You may not update this description.';
        }
        foreach ($changes as $change) {
            if ('pubStatusId' === $change['field'] && !\AtomExtensions\Services\AclService::check($resource, 'publish')) {
                return 'You may not change the publication status of this description.';
            }
            if ('title' === $change['field'] && false === $change['value']) {
                return 'The new title would be empty.';
            }
        }

        return null;
    }

    /** One audit row per updated record, with the before and after values. */
    private static function audit(\QubitInformationObject $resource, array $snap, array $changes, string $batchId, int $count, string $kind = 'batch', ?string $rollsBack = null): void
    {
        if (!class_exists('AhgAuditTrail\\Services\\AhgAuditService')) {
            return;
        }

        try {
            $old = $new = [];
            foreach ($changes as $c) {
                $old[$c['field']] = $c['before'];
                $new[$c['field']] = $c['after'];
            }
            $user = \sfContext::hasInstance() ? \sfContext::getInstance()->getUser() : null;
            \AhgAuditTrail\Services\AhgAuditService::logAction('update', 'QubitInformationObject', (int) $resource->id, [
                'user_id' => $user && $user->isAuthenticated() ? $user->getAttribute('user_id') : null,
                'username' => $user && $user->isAuthenticated() ? ($user->getAttribute('username') ?? $user->getUsername()) : null,
                'slug' => $snap['slug'],
                'title' => (string) ($snap['title'] ?? ''),
                'module' => 'batchEdit',
                'action_name' => $kind,
                'old_values' => $old,
                'new_values' => $new,
                'changed_fields' => array_keys($new),
                'metadata' => array_filter(['batch_id' => $batchId, 'batch_size' => $count, 'rolls_back' => $rollsBack]),
            ]);
        } catch (\Throwable $e) {
            error_log('Batch edit audit error: '.$e->getMessage());
        }
    }

    // ------------------------------------------------------------ helpers

    /** @return string[] non-empty trimmed lines */
    public static function lines($text): array
    {
        $out = [];
        foreach (preg_split('/\R/u', (string) $text) ?: [] as $line) {
            $line = trim($line);
            if ('' !== $line) {
                $out[mb_strtolower($line)] = $line;
            }
        }

        return array_values($out);
    }

    private static function trimDate($date): string
    {
        return null === $date ? '' : (string) $date;
    }

    private static function termNames(int $taxonomyId, string $culture): array
    {
        $out = [];
        foreach (DB::table('term as t')
            ->leftJoin('term_i18n as ti', function ($j) use ($culture) {
                $j->on('ti.id', '=', 't.id')->where('ti.culture', '=', $culture);
            })
            ->leftJoin('term_i18n as ts', function ($j) {
                $j->on('ts.id', '=', 't.id')->on('ts.culture', '=', 't.source_culture');
            })
            ->where('t.taxonomy_id', $taxonomyId)
            ->orderBy('t.lft')
            ->get(['t.id', DB::raw('COALESCE(ti.name, ts.name) as name')]) as $t) {
            $out[(int) $t->id] = (string) $t->name;
        }

        return $out;
    }

    /** @return array{0: array<int, string>, 1: string[]} found [id => name], names not resolved */
    private static function resolveTerms(array $names, int $taxonomyId, string $culture): array
    {
        $found = $missing = [];
        foreach ($names as $n) {
            $ids = DB::table('term as t')->join('term_i18n as ti', 'ti.id', '=', 't.id')
                ->where('t.taxonomy_id', $taxonomyId)->whereIn('ti.culture', [$culture, 'en'])
                ->whereRaw('LOWER(ti.name) = ?', [mb_strtolower($n)])
                ->distinct()->pluck('t.id')->all();
            if (1 === count($ids)) {
                $found[(int) $ids[0]] = $n;
            } else {
                $missing[] = $n;
            }
        }

        return [$found, $missing];
    }

    /** Authority records only (class QubitActor), never repositories, donors or users. */
    private static function resolveActors(array $names, string $culture): array
    {
        $found = $missing = [];
        foreach ($names as $n) {
            $ids = DB::table('actor_i18n as a')->join('object as o', 'o.id', '=', 'a.id')
                ->where('o.class_name', 'QubitActor')->whereIn('a.culture', [$culture, 'en'])
                ->whereRaw('LOWER(a.authorized_form_of_name) = ?', [mb_strtolower($n)])
                ->distinct()->pluck('a.id')->all();
            if (1 === count($ids)) {
                $found[(int) $ids[0]] = $n;
            } else {
                $missing[] = $n;
            }
        }

        return [$found, $missing];
    }
}
