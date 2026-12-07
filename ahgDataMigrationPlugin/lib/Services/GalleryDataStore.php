<?php

namespace ahgDataMigrationPlugin\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Reads and writes a gallery record's fields the way ahgGalleryPlugin's edit
 * form does: one `property` row named `galleryData` per information object,
 * with the fields as a JSON object in `property_i18n.value` for the culture.
 *
 * There is no gallery_metadata table; earlier import/export code wrote there
 * and every imported gallery field was dropped.
 *
 * ponytail: this duplicates the small storage logic in
 * ahgGalleryPlugin/modules/gallery/actions/editAction.class.php
 * (loadGalleryData / saveProperty) because plugins may not use each other's
 * classes. Candidate for a framework service (e.g. a GalleryDataService in
 * atom-framework) that both plugins call.
 */
class GalleryDataStore
{
    public const PROPERTY_NAME = 'galleryData';

    /**
     * Sector CSV column => galleryData key (the gallery edit form field name).
     * exhibition_history has no field on the gallery edit form: it is stored
     * and exported, but a later save of the edit form drops it.
     */
    public const CSV_MAP = [
        'workType' => 'work_type',
        'stylePeriod' => 'style',
        'culturalContext' => 'culture',
        'technique' => 'techniques',
        'measurements' => 'dimensions_display',
        'inscriptions' => 'inscriptions',
        'stateEdition' => 'edition_number',
        'exhibitionHistory' => 'exhibition_history',
        'creditLine' => 'credit_line',
        'rights' => 'rights_statement',
        // Web import (executeAhgImportAction) column names
        'medium' => 'materials_display',
        'support' => 'support',
        'dimensions' => 'dimensions_display',
        'editionNumber' => 'edition_number',
    ];

    public static function culture(): string
    {
        if (class_exists('\AtomExtensions\Helpers\CultureHelper')) {
            try {
                return \AtomExtensions\Helpers\CultureHelper::getCulture();
            } catch (\Throwable $e) {
                // CLI without a context: fall through to the default
            }
        }

        return 'en';
    }

    public static function load(int $objectId, ?string $culture = null): array
    {
        $prop = DB::table('property as p')
            ->join('property_i18n as pi', function ($j) use ($culture) {
                $j->on('p.id', '=', 'pi.id')->where('pi.culture', '=', $culture ?? self::culture());
            })
            ->where('p.object_id', $objectId)
            ->where('p.name', self::PROPERTY_NAME)
            ->select('pi.value')
            ->first();

        return $prop ? (json_decode((string) $prop->value, true) ?: []) : [];
    }

    /**
     * Map a CSV row to galleryData keys, skipping blank values.
     */
    public static function fromCsvRow(array $row): array
    {
        $fields = [];
        foreach (self::CSV_MAP as $column => $key) {
            if (isset($row[$column]) && '' !== trim((string) $row[$column]) && !isset($fields[$key])) {
                $fields[$key] = $row[$column];
            }
        }

        return $fields;
    }

    /**
     * Merge fields into the record's galleryData, keeping keys not supplied.
     */
    public static function merge(int $objectId, array $fields, ?string $culture = null): void
    {
        if (!$fields) {
            return;
        }

        $culture = $culture ?? self::culture();
        $data = array_merge(self::load($objectId, $culture), $fields);
        $value = json_encode($data);

        $existing = DB::table('property')
            ->where('object_id', $objectId)
            ->where('name', self::PROPERTY_NAME)
            ->first();

        if ($existing) {
            // updateOrInsert: the property may exist without a row for this culture
            DB::table('property_i18n')->updateOrInsert(
                ['id' => $existing->id, 'culture' => $culture],
                ['value' => $value]
            );

            return;
        }

        $propId = DB::table('property')->insertGetId([
            'object_id' => $objectId,
            'name' => self::PROPERTY_NAME,
            'source_culture' => $culture,
        ]);
        DB::table('property_i18n')->insert([
            'id' => $propId,
            'culture' => $culture,
            'value' => $value,
        ]);
    }
}
