<?php

/**
 * Dates for the display search fields.
 *
 * AtoM stores a year-only date as 1830-00-00 and a month-only one as 1830-05-00.
 * The search engine refuses those for a date field and then drops the record's
 * display fields altogether, so they are sent as 1830 or 1830-05 (formats the
 * display mapping accepts). Anything that is not a date is left out.
 */
class DisplaySearchDate
{
    public static function normalise(?string $date): ?string
    {
        if (!preg_match('/^(\d{4})(?:-(\d{2})(?:-(\d{2}))?)?/', trim((string) $date), $m) || '0000' === $m[1]) {
            return null;
        }
        $month = $m[2] ?? '00';
        $day = $m[3] ?? '00';
        if ('00' === $month || (int) $month > 12) {
            return $m[1];
        }
        if ('00' === $day || !checkdate((int) $month, (int) $day, (int) $m[1])) {
            return $m[1].'-'.$month;
        }

        return $m[1].'-'.$month.'-'.$day;
    }
}
