<?php

namespace AhgVersionControl\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * RestoreService - apply a stored version snapshot back to the live entity.
 *
 * v0.2 scope (Phase L, 2026-05-16):
 *   ✓ base row (UPDATE in place - preserves entity id and all child FKs)
 *   ✓ i18n rows (DELETE + INSERT per culture)
 *   ✓ custom_field_value rows from ahgCustomFieldsPlugin (DELETE + INSERT)
 *   - access points, events, relations and physical-object links are NOT
 *     restored: those AtoM rows are also `object` rows, so DELETE + INSERT
 *     fails the object FK (the Phase L attempt rolled back every restore of a
 *     record with dates). Restoring them needs QubitEvent etc. objects.
 *
 * After applying the snapshot, the service explicitly writes a new version
 * via VersionWriter with is_restore=1 and restored_from_version=N. The
 * SaveListener (AtoM) and Eloquent observer (Heratio) are suppressed during
 * the in-place writes by VersionContext::skip(), so the restore produces
 * exactly one new version row.
 *
 * @phase L (2026-05-16) - restores base + i18n + custom_fields only; access
 *                        points, events and relations stay as they are (above).
 */
class RestoreService
{
    private const ENTITY_CONFIG = [
        'information_object' => [
            'base_table'   => 'information_object',
            'i18n_table'   => 'information_object_i18n',
            'fk_in_i18n'   => 'id',
        ],
        'actor' => [
            'base_table'   => 'actor',
            'i18n_table'   => 'actor_i18n',
            'fk_in_i18n'   => 'id',
        ],
    ];

    /**
     * @return int the new version_number created by the restore
     */
    public function restore(string $entityType, int $entityId, int $targetVersionNumber, ?int $userId = null): int
    {
        if (!isset(self::ENTITY_CONFIG[$entityType])) {
            throw new \RuntimeException("RestoreService: unsupported entity_type '{$entityType}'");
        }
        $cfg = self::ENTITY_CONFIG[$entityType];
        $versionTable = $entityType === 'actor' ? 'actor_version' : 'information_object_version';
        $vfk = $entityType === 'actor' ? 'actor_id' : 'information_object_id';

        // Phase J - clearance check against the CURRENT classification of the
        // entity (not the historical version being restored). Locked decision:
        // a security upgrade must not be reversible by a lower-cleared user.
        $clearance = new ClearanceCheck();
        if (!$clearance->canUserRestore($userId, $entityId)) {
            throw new InsufficientClearanceException(
                $clearance->explainDenial($userId, $entityId)
                    ?? 'Insufficient security clearance to restore this record.',
            );
        }

        // Load the target snapshot.
        $snapJson = DB::table($versionTable)
            ->where($vfk, $entityId)
            ->where('version_number', $targetVersionNumber)
            ->value('snapshot');
        if (!is_string($snapJson)) {
            throw new \RuntimeException("RestoreService: version {$targetVersionNumber} not found for {$entityType} {$entityId}");
        }
        $snapshot = json_decode($snapJson, true);
        if (!is_array($snapshot)) {
            throw new \RuntimeException("RestoreService: snapshot JSON is malformed");
        }

        $base = is_array($snapshot['base'] ?? null) ? $snapshot['base'] : [];
        $i18n = is_array($snapshot['i18n'] ?? null) ? $snapshot['i18n'] : [];
        $customFields = is_array($snapshot['custom_fields'] ?? null) ? $snapshot['custom_fields'] : [];

        $connection = DB::connection();

        // Suppress automatic version capture during the in-place writes so we
        // can issue exactly one is_restore=1 version after the transaction.
        VersionContext::skip();
        try {
            $connection->transaction(function () use ($cfg, $entityId, $base, $i18n, $customFields, $entityType) {
                // 1. UPDATE base row. Exclude the primary key and noise columns
                // (lft/rgt/oai_local_identifier - drift fields) to avoid breaking
                // the nested-set tree on information_object.
                $baseUpdate = $base;
                unset($baseUpdate['id'], $baseUpdate['lft'], $baseUpdate['rgt'], $baseUpdate['oai_local_identifier']);
                if (!empty($baseUpdate)) {
                    DB::table($cfg['base_table'])
                        ->where('id', $entityId)
                        ->update($baseUpdate);
                }

                // 2. Replace i18n rows. DELETE all then INSERT from snapshot.
                DB::table($cfg['i18n_table'])->where($cfg['fk_in_i18n'], $entityId)->delete();
                foreach ($i18n as $row) {
                    if (!is_array($row) || empty($row['culture'])) {
                        continue;
                    }
                    // Ensure the FK column is set correctly.
                    $row[$cfg['fk_in_i18n']] = $entityId;
                    DB::table($cfg['i18n_table'])->insert($row);
                }

                // 3. Replace custom_field_value rows (if ahgCustomFieldsPlugin installed).
                // Checked up front rather than try/swallow: a swallowed insert
                // failure after the DELETE silently lost the record's values.
                if (($entityType === 'information_object' || $entityType === 'actor')
                    && DB::schema()->hasTable('custom_field_value')) {
                    $cfRows = array_filter($customFields, fn ($r) => is_array($r) && !empty($r['field_definition_id']));
                    // Skip values whose definition was deleted since the snapshot:
                    // inserting them would fail the field_definition_id FK.
                    $liveDefs = [];
                    if ($cfRows) {
                        $liveDefs = array_flip(DB::table('custom_field_definition')
                            ->whereIn('id', array_unique(array_column($cfRows, 'field_definition_id')))
                            ->pluck('id')->all());
                    }
                    DB::table('custom_field_value')->where('object_id', $entityId)->delete();
                    foreach ($cfRows as $cfRow) {
                        if (!isset($liveDefs[$cfRow['field_definition_id']])) {
                            continue;
                        }
                        DB::table('custom_field_value')->insert([
                            'field_definition_id' => $cfRow['field_definition_id'],
                            'object_id'           => $entityId,
                            'value_text'          => $cfRow['value_text']     ?? null,
                            'value_number'        => $cfRow['value_number']   ?? null,
                            'value_date'          => $cfRow['value_date']     ?? null,
                            'value_boolean'       => $cfRow['value_boolean']  ?? null,
                            'value_dropdown'      => $cfRow['value_dropdown'] ?? null,
                            'sequence'            => $cfRow['sequence']       ?? 0,
                        ]);
                    }
                }

                // Access points, events, relations and physical-object links are
                // deliberately NOT restored (as the restore dialog states). In AtoM
                // each of those rows is also an `object` row (class-table
                // inheritance, FK id -> object.id), so a DELETE + plain INSERT
                // cannot work: the insert fails the foreign key and the whole
                // restore rolled back. They stay as they currently are.
            });
        } finally {
            VersionContext::enable();
        }

        // Re-snapshot the now-restored entity and write a new version with the
        // is_restore marker. This produces a record of WHEN the restore happened
        // alongside the snapshot of the post-restore state.
        $builder = new SnapshotBuilder();
        $writer = new VersionWriter();
        $newSnapshot = $entityType === 'actor'
            ? $builder->buildForActor($entityId)
            : $builder->buildForInformationObject($entityId);

        return $writer->write(
            entityType: $entityType,
            entityId: $entityId,
            snapshot: $newSnapshot,
            changeSummary: sprintf('Restored from v%d', $targetVersionNumber),
            userId: $userId,
            isRestore: true,
            restoredFromVersion: $targetVersionNumber,
        );
    }
}
