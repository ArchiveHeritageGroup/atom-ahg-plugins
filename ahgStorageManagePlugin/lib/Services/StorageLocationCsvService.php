<?php

namespace AhgStorageManage\Services;

use Exception;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Storage locations from and to a CSV file (atom-ahg-plugins#237), with the same columns and rules
 * as Heratio (heratio#1819), so one file works in both.
 *
 * One row is one location. parentId points at the legacyId of another row in the same file, in any
 * order; parentName points at a location by its name, in the file or already in the tree. A location
 * that is already there (same parent, type and name) is left as it is, so a file can be loaded again
 * after rows were added to it. Any fault in the file means nothing is saved.
 */
class StorageLocationCsvService
{
    public const COLUMNS = ['legacyId', 'parentId', 'parentName', 'name', 'description', 'locationType', 'capacityValue', 'capacityUnit', 'notes'];

    /** Rows the web form takes in one go. The command has no limit. */
    public const WEB_LIMIT = 3000;

    /** The units of the location form. */
    public const UNITS = ['linear_meters' => 'Linear meters', 'shelves' => 'Shelves', 'boxes' => 'Boxes', 'cubic_meters' => 'Cubic meters', 'items' => 'Items'];

    /** Accepted without a warning, but not stored: locations are not translated. */
    private const UNUSED = ['culture'];

    private const MAX_ERRORS = 50;

    private StorageLocationService $locations;

    /** @var array<int, array> row number => row */
    private array $rows = [];

    private array $errors = [];

    public function __construct(?StorageLocationService $locations = null)
    {
        $this->locations = $locations ?? new StorageLocationService();
    }

    /**
     * @return array rows, created (names), existing, errors, ignored (headings), saved
     */
    public function import(string $path, bool $save, ?int $limit = null): array
    {
        $this->rows = $this->errors = [];
        $ignored = $this->read($path, $limit);
        $report = ['rows' => count($this->rows), 'created' => [], 'existing' => 0, 'errors' => [], 'ignored' => $ignored, 'saved' => false];
        $order = [];

        if (!$this->errors) {
            $this->clean();
            $order = $this->errors ? [] : $this->parentsFirst();
        }

        if (!$this->errors) {
            // The check runs the real thing and rolls it back, so it cannot disagree with the import.
            $connection = DB::connection();
            $connection->beginTransaction();

            try {
                [$report['created'], $report['existing']] = $this->write($order);
                $report['saved'] = !$this->errors && $save;
                $report['saved'] ? $connection->commit() : $connection->rollBack();
            } catch (\Throwable $e) {
                $connection->rollBack();

                throw $e;
            }
        }

        $report['errors'] = array_slice($this->errors, 0, self::MAX_ERRORS);

        if (($more = count($this->errors) - self::MAX_ERRORS) > 0) {
            $report['errors'][] = self::t('%1% more problems are not shown.', ['%1%' => $more]);
        }

        return $report;
    }

    /** The headings, then every location, parents before children, as import() reads them. */
    public function export(): \Generator
    {
        yield self::COLUMNS;
        $names = [];

        foreach (DB::table('ahg_storage_location')->orderBy('level')->orderBy('name')->orderBy('id')->cursor() as $row) {
            $names[$row->id] = $row->name;

            yield array_map([self::class, 'forSpreadsheet'], [
                (string) $row->id,
                (string) $row->parent_id,
                null === $row->parent_id ? '' : ($names[$row->parent_id] ?? ''),
                (string) $row->name,
                (string) $row->description,
                (string) $row->location_type,
                null === $row->capacity_value ? '' : (string) (float) $row->capacity_value,
                null === $row->capacity_value ? '' : ('linear_meters' === $row->capacity_unit ? 'metres' : (string) $row->capacity_unit),   // Heratio's name for it; both read it
                (string) $row->notes,
            ]);
        }
    }

    /** Text in the user's language on a page; plain English on the command line. */
    private static function t(string $text, array $values = []): string
    {
        return class_exists('sfContext', false) && \sfContext::hasInstance() && \sfContext::getInstance()->getI18N()
            ? \sfContext::getInstance()->getI18N()->__($text, $values)
            : strtr($text, $values);
    }

    /** A spreadsheet runs a cell that starts like a formula; the apostrophe stops it and value() takes it off again. */
    private static function forSpreadsheet(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    private static function value(string $value): string
    {
        return trim(preg_replace("/^'(?=[=+\\-@])/", '', trim($value)));
    }

    /** "Linear metres", "linear_meters" and "metres" are the same unit. */
    private static function unitKey(string $unit): string
    {
        $unit = str_replace(['_', 'metre'], [' ', 'meter'], mb_strtolower($unit));

        return ['meters' => 'linear meters', 'meter' => 'linear meters', 'linear meter' => 'linear meters', 'cubic meter' => 'cubic meters', 'm3' => 'cubic meters'][$unit] ?? $unit;
    }

    private function fail(int $line, string $message, array $values = []): void
    {
        $this->errors[] = self::t('Row %1%:', ['%1%' => $line]).' '.self::t($message, $values);
    }

    /** Fill $rows, keyed by the row number a spreadsheet shows. Returns the headings it does not know. */
    private function read(string $path, ?int $limit): array
    {
        $text = (string) file_get_contents($path);
        $text = 0 === strpos($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text;

        if (!mb_check_encoding($text, 'UTF-8')) {
            $this->errors[] = self::t('This file is not UTF-8. Save it again as "CSV UTF-8" and retry.');

            return [];
        }

        $file = fopen('php://temp', 'r+');
        fwrite($file, $text);
        rewind($file);
        $first = (string) strtok($text, "\r\n");
        $separator = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';

        $known = [];

        foreach (array_merge(self::COLUMNS, self::UNUSED) as $column) {
            $known[strtolower($column)] = $column;
        }

        $head = $ignored = [];

        foreach (fgetcsv($file, null, $separator, '"', '') ?: [] as $i => $name) {
            $key = strtolower(preg_replace('/[\s_]+/', '', (string) $name));

            if (isset($known[$key])) {
                $head[$i] = $known[$key];
            } elseif ('' !== $key) {
                $ignored[] = (string) $name;
            }
        }

        foreach (['name', 'locationType'] as $column) {
            if (!in_array($column, $head, true)) {
                $this->errors[] = self::t('The file has no "%1%" column.', ['%1%' => $column]);
            }
        }

        for ($line = 2; !$this->errors && false !== ($cells = fgetcsv($file, null, $separator, '"', '')); ++$line) {
            $row = array_fill_keys(self::COLUMNS, '');

            foreach ($head as $i => $column) {
                $row[$column] = self::value((string) ($cells[$i] ?? ''));
            }

            if ('' !== implode('', $row)) {
                $this->rows[$line] = $row;
            }

            if (null !== $limit && count($this->rows) > $limit) {
                $this->errors[] = self::t('The file has more than %1% rows. Split it, or ask your administrator to load it from the command line.', ['%1%' => $limit]);
            }
        }

        fclose($file);

        if (!$this->errors && !$this->rows) {
            $this->errors[] = self::t('The file has no rows to import.');
        }

        return $ignored;
    }

    /** Everything a row can be told on its own: name, type, capacity, unit, and a legacyId used once. */
    private function clean(): void
    {
        $types = $units = $ids = [];

        foreach ($this->locations->types() as $code => $label) {
            $types[mb_strtolower($label)] = $types[mb_strtolower((string) $code)] = (string) $code;
        }

        foreach (self::UNITS as $code => $label) {
            $units[self::unitKey($code)] = $code;
        }

        foreach ($this->rows as $line => &$row) {
            if ('' === $row['name'] || '0' === $row['name'] || mb_strlen($row['name']) > 255) {
                $this->fail($line, 'The name is missing or longer than 255 characters.');
            }

            $type = $types[mb_strtolower($row['locationType'])] ?? null;

            if (null === $type) {
                $this->fail($line, '"%1%" is not a location type. Use one of: %2%.', ['%1%' => $row['locationType'], '%2%' => implode(', ', $this->locations->types())]);
            }

            $row['locationType'] = (string) $type;

            if ('' !== $row['capacityValue'] && !preg_match('/^\d{1,8}([.]\d{1,2})?$/', $row['capacityValue'])) {
                $this->fail($line, 'The capacity "%1%" is not a number such as 40 or 12.5.', ['%1%' => $row['capacityValue']]);
            }

            if ('' !== $row['capacityUnit']) {
                $unit = $units[self::unitKey($row['capacityUnit'])] ?? null;

                if (null === $unit) {
                    $this->fail($line, '"%1%" is not a capacity unit. Use one of: %2%.', ['%1%' => $row['capacityUnit'], '%2%' => implode(', ', self::UNITS)]);
                }

                $row['capacityUnit'] = (string) $unit;
            }

            if ('' !== $row['legacyId']) {
                if (isset($ids[$row['legacyId']])) {
                    $this->fail($line, 'The legacyId "%1%" is already used in row %2%.', ['%1%' => $row['legacyId'], '%2%' => $ids[$row['legacyId']]]);
                }

                $ids[$row['legacyId']] = $ids[$row['legacyId']] ?? $line;
            }
        }

        unset($row);
        $this->findParents($ids);
    }

    /** Set parentLine (a row in this file) or parentDb (a location already there) on each row. */
    private function findParents(array $ids): void
    {
        $inFile = $inTree = [];

        foreach ($this->rows as $line => $row) {
            $inFile[mb_strtolower($row['name'])][] = $line;
        }

        foreach (DB::table('ahg_storage_location')->get(['id', 'name']) as $location) {
            $inTree[mb_strtolower(trim($location->name))][] = (int) $location->id;
        }

        foreach ($this->rows as $line => &$row) {
            $row['parentLine'] = $row['parentDb'] = null;

            if ('' !== $row['parentId']) {
                $row['parentLine'] = $ids[$row['parentId']] ?? null;

                if (null === $row['parentLine']) {
                    $this->fail($line, 'No row in this file has the legacyId "%1%". To use a location that is already in the system, leave parentId empty and fill in parentName.', ['%1%' => $row['parentId']]);
                }
            } elseif ('' !== $row['parentName']) {
                $key = mb_strtolower($row['parentName']);
                // The file first: a building listed here that also exists is the same place.
                $lines = $inFile[$key] ?? [];
                $found = $lines ?: ($inTree[$key] ?? []);

                if (1 !== count($found)) {
                    $this->fail($line, $found
                        ? 'More than one location is called "%1%". Use legacyId and parentId instead.'
                        : 'There is no location called "%1%".', ['%1%' => $row['parentName']]);
                } else {
                    $row[$lines ? 'parentLine' : 'parentDb'] = $found[0];
                }
            }
        }
    }

    /** Row numbers with every parent before its children; a loop is a fault. */
    private function parentsFirst(): array
    {
        $children = $order = [];

        foreach ($this->rows as $line => $row) {
            $children[$row['parentLine'] ?? 0][] = $line;
        }

        $queue = $children[0] ?? [];

        for ($i = 0; isset($queue[$i]); ++$i) {
            $order[] = $queue[$i];
            array_push($queue, ...($children[$queue[$i]] ?? []));
        }

        foreach (array_diff(array_keys($this->rows), $order) as $line) {
            $this->fail($line, 'This location is inside itself: follow its parents and you come back to it.');
        }

        return $order;
    }

    /** @return array{0: string[], 1: int} names created, number already there */
    private function write(array $order): array
    {
        $ids = $created = $there = $slugs = [];
        $existing = 0;

        // One query for what is there. Asking per row made a large file slow.
        foreach (DB::table('ahg_storage_location')->orderByDesc('id')->get(['id', 'parent_id', 'location_type', 'name', 'slug']) as $row) {
            $there[self::place($row->parent_id, (string) $row->location_type, $row->name)] = (int) $row->id;
            $slugs[$row->slug] = true;
        }

        foreach ($order as $line) {
            $row = $this->rows[$line];
            $parent = null !== $row['parentLine'] ? ($ids[$row['parentLine']] ?? null) : $row['parentDb'];

            if (null !== $row['parentLine'] && null === $parent) {
                continue;   // its parent failed and is reported there
            }

            $place = self::place($parent, $row['locationType'], $row['name']);

            if (isset($there[$place])) {
                $ids[$line] = $there[$place];
                ++$existing;

                continue;
            }

            try {
                $location = $this->locations->createLocation([
                    'name' => $row['name'],
                    'slug' => $this->freeSlug($row['name'], $slugs),
                    'location_type' => $row['locationType'],
                    'parent_id' => $parent,
                    'description' => '' === $row['description'] ? null : $row['description'],
                    'notes' => '' === $row['notes'] ? null : $row['notes'],
                    'capacity_value' => '' === $row['capacityValue'] ? null : $row['capacityValue'],
                    'capacity_unit' => '' === $row['capacityUnit'] ? null : $row['capacityUnit'],
                ]);
                $ids[$line] = $there[$place] = (int) $location['id'];
                $created[] = $row['name'];
            } catch (\PDOException $e) {
                throw $e;   // the database, not the file
            } catch (Exception $e) {
                $this->fail($line, $e->getMessage());
            }
        }

        return [$created, $existing];
    }

    private static function place($parent, string $type, string $name): string
    {
        return (int) $parent.'|'.$type.'|'.mb_strtolower(trim($name));
    }

    /** "shelf-1", "shelf-1-2", ... without asking the database about each one. */
    private function freeSlug(string $name, array &$slugs): string
    {
        static $next = [];
        $base = substr($this->locations->slugify($name), 0, 240);
        $slug = $base;

        for ($n = $next[$base] ?? 2; isset($slugs[$slug]); ++$n) {
            $slug = $base.'-'.$n;
            $next[$base] = $n;
        }

        $slugs[$slug] = true;

        return $slug;
    }
}
