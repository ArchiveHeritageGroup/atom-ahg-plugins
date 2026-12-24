<?php

namespace AhgCore\Services;

/**
 * Orders the siblings of one full width treeview page by the "Sort (information
 * object)" treeview setting, in the user's culture (#317, ports artefactual/atom#2447).
 *
 * Upstream turns on DefaultFullTreeViewAction::memorySort, which orders by the
 * node's display text. That text can start with a level of description, an
 * identifier or "(Draft)", and it ignores the setting, so "none" (manual order)
 * would be lost. This sorts on the indexed record instead, the way the sidebar
 * treeview sorts in QubitInformationObject:
 *   - none: leave the search engine's lft order;
 *   - title: title, then lft;
 *   - identifierTitle: identifier (empty first), then title, then lft.
 * Titles use the user's culture and fall back to the source culture.
 *
 * No Symfony or database: checked offline by tests/treeview_sort_test.php.
 */
class TreeviewSort
{
    public const MODES = ['title', 'identifierTitle'];

    /**
     * @param array  $rows    each ['node' => treeview node, 'record' => indexed record data]
     * @param string $mode    none, title or identifierTitle
     * @param string $culture user culture, for the title and the collation
     *
     * @return array the nodes, sorted when the mode asks for it
     */
    public static function sortNodes(array $rows, string $mode, string $culture): array
    {
        if (!in_array($mode, self::MODES, true)) {
            return array_column($rows, 'node');
        }

        $collator = class_exists('Collator') ? new \Collator($culture) : null;
        if ($collator) {
            // Case and accents do not decide order (like the sidebar's MySQL collation); numbers sort as numbers.
            $collator->setStrength(\Collator::PRIMARY);
            $collator->setAttribute(\Collator::NUMERIC_COLLATION, \Collator::ON);
        }
        $compare = function (string $a, string $b) use ($collator): int {
            return $collator ? $collator->compare($a, $b) : strnatcasecmp($a, $b);
        };

        foreach ($rows as $i => $row) {
            $rows[$i]['title'] = self::title($row['record'] ?? [], $culture);
            $rows[$i]['identifier'] = (string) ($row['record']['identifier'] ?? '');
            $rows[$i]['lft'] = (int) ($row['record']['lft'] ?? 0);
        }

        usort($rows, function ($a, $b) use ($mode, $compare) {
            if ('identifierTitle' === $mode && 0 !== $c = $compare($a['identifier'], $b['identifier'])) {
                return $c;
            }

            return $compare($a['title'], $b['title']) ?: $a['lft'] <=> $b['lft'];
        });

        return array_column($rows, 'node');
    }

    /** Title in the culture asked for, else in the record's source culture, else empty. */
    public static function title(array $record, string $culture): string
    {
        $title = $record['i18n'][$culture]['title'] ?? '';
        if ('' === trim((string) $title) && isset($record['sourceCulture'])) {
            $title = $record['i18n'][$record['sourceCulture']]['title'] ?? '';
        }

        return trim((string) $title);
    }
}
