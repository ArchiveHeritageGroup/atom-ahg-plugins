<?php

declare(strict_types=1);

namespace Plugins\ahgRightsPlugin\Services;

use ahgCorePlugin\Services\AhgTaxonomyService;
use Illuminate\Database\Capsule\Manager as DB;
use Illuminate\Support\Collection;

/**
 * RightsService
 *
 * Comprehensive rights management service handling:
 * - Rights Statements (rightsstatements.org)
 * - Creative Commons licenses
 * - Traditional Knowledge Labels
 * - Orphan works due diligence
 * - Embargo management
 * - Territory restrictions
 * - PREMIS rights grants
 *
 * @package ahgRightsPlugin
 */
class RightsService
{
    /**
     * Embargo statuses that still restrict access. extendEmbargo() writes
     * 'extended' and the embargo stays in force, so both must count.
     */
    public const EMBARGO_IN_FORCE = ['active', 'extended'];

    protected static ?RightsService $instance = null;
    protected string $culture;
    protected array $cache = [];
    protected AhgTaxonomyService $taxonomyService;

    public function __construct(?string $culture = null)
    {
        $this->culture = $culture ?? $this->getDefaultCulture();
        $this->taxonomyService = new AhgTaxonomyService();
    }

    public static function getInstance(?string $culture = null): self
    {
        if (null === self::$instance) {
            self::$instance = new self($culture);
        }

        return self::$instance;
    }

    protected function getDefaultCulture(): string
    {
        if (class_exists('sfContext') && \sfContext::hasInstance()) {
            return \sfContext::getInstance()->getUser()->getCulture() ?? 'en';
        }

        return 'en';
    }

    // =========================================================================
    // RIGHTS RECORDS
    // =========================================================================

    /**
     * Get all rights records for an object
     */
    public function getRightsForObject(int $objectId): Collection
    {
        return $this->getRightsForObjectQuery()
            ->where('r.object_id', $objectId)
            ->orderBy('r.created_at', 'desc')
            ->get();
    }

    /**
     * Base query for rights records with their i18n notes, rights statement
     * and CC licence joined in.
     */
    protected function getRightsForObjectQuery(): \Illuminate\Database\Query\Builder
    {
        return DB::table('rights_record as r')
            ->leftJoin('rights_record_i18n as ri', function ($join) {
                $join->on('r.id', '=', 'ri.id')
                    ->where('ri.culture', '=', $this->culture);
            })
            ->leftJoin('rights_statement as rs', 'r.rights_statement_id', '=', 'rs.id')
            ->leftJoin('rights_statement_i18n as rsi', function ($join) {
                $join->on('rs.id', '=', 'rsi.rights_statement_id')
                    ->where('rsi.culture', '=', $this->culture);
            })
            ->leftJoin('rights_cc_license as cc', 'r.cc_license_id', '=', 'cc.id')
            ->leftJoin('rights_cc_license_i18n as cci', function ($join) {
                $join->on('cc.id', '=', 'cci.id')
                    ->where('cci.culture', '=', $this->culture);
            })
            ->select([
                'r.*',
                'ri.rights_note',
                'ri.restriction_note',
                'rs.code as rights_statement_code',
                'rs.uri as rights_statement_uri',
                'rsi.name as rights_statement_name',
                'cc.code as cc_license_code',
                'cc.uri as cc_license_uri',
                'cc.badge_url as cc_badge_url',
                'cci.name as cc_license_name',
            ]);
    }

    /**
     * Get single rights record
     */
    public function getRightsRecord(int $id): ?object
    {
        $record = DB::table('rights_record as r')
            ->leftJoin('rights_record_i18n as ri', function ($join) {
                $join->on('r.id', '=', 'ri.id')
                    ->where('ri.culture', '=', $this->culture);
            })
            ->where('r.id', $id)
            ->select(['r.*', 'ri.rights_note', 'ri.restriction_note'])
            ->first();

        if ($record) {
            // Load grants
            $record->grants = $this->getGrantsForRecord($id);

            // Load territories
            $record->territories = $this->getTerritoriesForRecord($id);
        }

        return $record;
    }

    /**
     * Create rights record
     */
    public function createRightsRecord(array $data): int
    {
        $recordData = [
            'object_id' => $data['object_id'],
            'basis' => $data['basis'] ?? 'copyright',
            'rights_statement_id' => $data['rights_statement_id'] ?? null,
            'cc_license_id' => $data['cc_license_id'] ?? null,
            'copyright_status' => $data['copyright_status'] ?? 'unknown',
            'copyright_holder' => $data['copyright_holder'] ?? null,
            'copyright_holder_actor_id' => $data['copyright_holder_actor_id'] ?? null,
            'copyright_jurisdiction' => $data['copyright_jurisdiction'] ?? 'ZA',
            'copyright_determination_date' => $data['copyright_determination_date'] ?? null,
            'copyright_note' => $data['copyright_note'] ?? null,
            'license_identifier' => $data['license_identifier'] ?? null,
            'license_terms' => $data['license_terms'] ?? null,
            'license_note' => $data['license_note'] ?? null,
            'statute_citation' => $data['statute_citation'] ?? null,
            'statute_jurisdiction' => $data['statute_jurisdiction'] ?? null,
            'statute_determination_date' => $data['statute_determination_date'] ?? null,
            'statute_note' => $data['statute_note'] ?? null,
            'donor_name' => $data['donor_name'] ?? null,
            'donor_actor_id' => $data['donor_actor_id'] ?? null,
            'donor_agreement_date' => $data['donor_agreement_date'] ?? null,
            'donor_note' => $data['donor_note'] ?? null,
            'policy_identifier' => $data['policy_identifier'] ?? null,
            'policy_note' => $data['policy_note'] ?? null,
            'start_date' => $data['start_date'] ?? null,
            'end_date' => $data['end_date'] ?? null,
            'documentation_identifier' => $data['documentation_identifier'] ?? null,
            'documentation_role' => $data['documentation_role'] ?? null,
            'created_by' => $data['created_by'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ];

        $id = DB::table('rights_record')->insertGetId($recordData);

        // Insert i18n
        if (!empty($data['rights_note']) || !empty($data['restriction_note'])) {
            DB::table('rights_record_i18n')->insert([
                'id' => $id,
                'culture' => $this->culture,
                'rights_note' => $data['rights_note'] ?? null,
                'restriction_note' => $data['restriction_note'] ?? null,
            ]);
        }

        // Create grants if provided
        if (!empty($data['grants'])) {
            foreach ($data['grants'] as $grant) {
                $this->createGrant($id, $grant);
            }
        }

        return $id;
    }

    /**
     * Update rights record
     */
    public function updateRightsRecord(int $id, array $data): bool
    {
        $updateData = array_filter([
            'basis' => $data['basis'] ?? null,
            'rights_statement_id' => $data['rights_statement_id'] ?? null,
            'cc_license_id' => $data['cc_license_id'] ?? null,
            'copyright_status' => $data['copyright_status'] ?? null,
            'copyright_holder' => $data['copyright_holder'] ?? null,
            'copyright_jurisdiction' => $data['copyright_jurisdiction'] ?? null,
            'copyright_determination_date' => $data['copyright_determination_date'] ?? null,
            'start_date' => $data['start_date'] ?? null,
            'end_date' => $data['end_date'] ?? null,
            'updated_by' => $data['updated_by'] ?? null,
            'updated_at' => date('Y-m-d H:i:s'),
        ], fn ($v) => null !== $v);

        DB::table('rights_record')->where('id', $id)->update($updateData);

        // Update i18n
        DB::table('rights_record_i18n')->updateOrInsert(
            ['id' => $id, 'culture' => $this->culture],
            [
                'rights_note' => $data['rights_note'] ?? null,
                'restriction_note' => $data['restriction_note'] ?? null,
            ]
        );

        return true;
    }

    /**
     * Delete rights record
     */
    public function deleteRightsRecord(int $id): bool
    {
        $old = $this->getRightsRecordAsArray($id);

        // rights_grant, rights_grant_i18n, rights_record_i18n and rights_territory
        // rows go with it through their ON DELETE CASCADE foreign keys.
        $deleted = DB::table('rights_record')->where('id', $id)->delete() > 0;

        if ($deleted) {
            $this->logAudit('delete', 'RightsRecord', $id, $old ?? [], []);
        }

        return $deleted;
    }

    /**
     * Create or update a rights record from the rights edit form, with its
     * granted rights, and write an audit entry.
     *
     * $data uses the form field names (see recordColumnsFromForm()). When
     * $data['id'] is set the record is updated, otherwise it is created.
     * $data['granted_rights'] replaces every grant on the record.
     */
    public function saveRightsRecord(array $data, ?int $userId = null): int
    {
        $id = empty($data['id']) ? 0 : (int) $data['id'];
        $old = $id ? ($this->getRightsRecordAsArray($id) ?? []) : [];
        $now = date('Y-m-d H:i:s');

        $columns = self::recordColumnsFromForm($data);
        $columns['updated_at'] = $now;
        $columns['updated_by'] = $userId;

        // ponytail: no explicit transaction - the Capsule connection may share
        // AtoM's Propel request transaction. Upgrade path: wrap in
        // DB::transaction() once that sharing is ruled out.
        if ($id) {
            DB::table('rights_record')->where('id', $id)->update($columns);
        } else {
            $columns['created_at'] = $now;
            $columns['created_by'] = $userId;
            $id = (int) DB::table('rights_record')->insertGetId($columns);
        }

        DB::table('rights_record_i18n')->updateOrInsert(
            ['id' => $id, 'culture' => $this->culture],
            [
                'rights_note' => self::blankToNull($data['rights_note'] ?? null),
                'restriction_note' => self::blankToNull($data['restriction_note'] ?? null),
            ]
        );

        $this->replaceGrants($id, $data['granted_rights'] ?? []);

        $this->logAudit($old ? 'update' : 'create', 'RightsRecord', $id, $old, $this->getRightsRecordAsArray($id) ?? []);

        return $id;
    }

    /**
     * Replace all grants (PREMIS acts) on a rights record.
     */
    public function replaceGrants(int $recordId, array $grants): void
    {
        // rights_grant_i18n rows cascade with their grant.
        DB::table('rights_grant')->where('rights_record_id', $recordId)->delete();

        foreach (self::normaliseGrants($grants) as $grant) {
            $this->createGrant($recordId, $grant);
        }
    }

    /**
     * One rights record as the array shape the rights templates read.
     */
    public function getRightsRecordAsArray(int $id): ?array
    {
        $row = $this->getRightsForObjectQuery()->where('r.id', $id)->first();

        return $row ? self::recordToViewArray($row, $this->getGrantsForRecord($id)) : null;
    }

    /**
     * All rights records of an object as the array shape the rights panel,
     * the display section and the edit form read.
     */
    public function getRightsForObjectAsArrays(int $objectId): array
    {
        $out = [];
        foreach ($this->getRightsForObject($objectId) as $row) {
            $out[] = self::recordToViewArray($row, $this->getGrantsForRecord((int) $row->id));
        }

        return $out;
    }

    // =========================================================================
    // FORM / VIEW MAPPING (pure - no database; see testing/check-rights-mapping.php)
    // =========================================================================

    /**
     * Map rights edit form fields onto real rights_record columns.
     *
     * Form aliases: copyright_status_date -> copyright_determination_date;
     * end_date_open (checked) -> end_date NULL. Fields with no column
     * (license_type, which only toggles the licence picker) are dropped.
     */
    public static function recordColumnsFromForm(array $data): array
    {
        $text = [
            'copyright_holder', 'copyright_jurisdiction', 'copyright_note',
            'license_identifier', 'license_terms', 'license_note',
            'statute_citation', 'statute_jurisdiction', 'statute_note',
            'donor_name', 'donor_note', 'policy_identifier', 'policy_note',
            'documentation_identifier', 'documentation_role',
        ];
        $dates = [
            'copyright_determination_date', 'statute_determination_date',
            'donor_agreement_date', 'start_date', 'end_date',
        ];
        $ids = ['rights_statement_id', 'cc_license_id', 'copyright_holder_actor_id', 'donor_actor_id'];

        if (!isset($data['copyright_determination_date']) && isset($data['copyright_status_date'])) {
            $data['copyright_determination_date'] = $data['copyright_status_date'];
        }

        $columns = [
            'object_id' => (int) $data['object_id'],
            'basis' => self::blankToNull($data['basis'] ?? null) ?? 'copyright',
            'copyright_status' => self::blankToNull($data['copyright_status'] ?? null) ?? 'unknown',
        ];
        foreach ($text as $f) {
            $columns[$f] = self::blankToNull($data[$f] ?? null);
        }
        foreach ($dates as $f) {
            $columns[$f] = self::blankToNull($data[$f] ?? null);
        }
        foreach ($ids as $f) {
            $v = self::blankToNull($data[$f] ?? null);
            $columns[$f] = null === $v ? null : (int) $v;
        }

        if (!empty($data['end_date_open'])) {
            $columns['end_date'] = null;
        }

        return $columns;
    }

    /**
     * Turn the parallel acts[] / restrictions[] / restriction_reasons[] form
     * arrays into grant rows. Rows without an act are skipped.
     */
    public static function grantsFromForm($acts, $restrictions, $reasons): array
    {
        $acts = is_array($acts) ? $acts : [];
        $restrictions = is_array($restrictions) ? $restrictions : [];
        $reasons = is_array($reasons) ? $reasons : [];

        $grants = [];
        foreach ($acts as $i => $act) {
            if ('' === trim((string) $act)) {
                continue;
            }
            $grants[] = [
                'act' => (string) $act,
                'restriction' => self::blankToNull($restrictions[$i] ?? null) ?? 'allow',
                'restriction_reason' => self::blankToNull($reasons[$i] ?? null),
            ];
        }

        return $grants;
    }

    /**
     * Normalise grant rows for createGrant(): restriction_reason (form name)
     * is stored as rights_grant_i18n.restriction_note.
     */
    public static function normaliseGrants(array $grants): array
    {
        $out = [];
        foreach ($grants as $g) {
            $g = (array) $g;
            if (empty($g['act'])) {
                continue;
            }
            $out[] = [
                'act' => (string) $g['act'],
                'restriction' => self::blankToNull($g['restriction'] ?? null) ?? 'allow',
                'start_date' => self::blankToNull($g['start_date'] ?? null),
                'end_date' => self::blankToNull($g['end_date'] ?? null),
                'condition_type' => self::blankToNull($g['condition_type'] ?? null),
                'condition_value' => self::blankToNull($g['condition_value'] ?? null),
                'restriction_note' => self::blankToNull($g['restriction_note'] ?? $g['restriction_reason'] ?? null),
            ];
        }

        return $out;
    }

    /**
     * A rights_record row (from getRightsForObject()'s select) plus its grants,
     * as the array the templates read. Adds the template key names
     * (statement_*, cc_*, granted_rights, end_date_open, rights_holder_name,
     * copyright_status_date, license_type) next to the real column names.
     */
    public static function recordToViewArray(object $row, iterable $grants = []): array
    {
        $r = (array) $row;

        $r['statement_code'] = $r['rights_statement_code'] ?? null;
        $r['statement_uri'] = $r['rights_statement_uri'] ?? null;
        $r['statement_name'] = $r['rights_statement_name'] ?? null;
        $r['cc_code'] = $r['cc_license_code'] ?? null;
        $r['cc_uri'] = $r['cc_license_uri'] ?? null;
        $r['cc_name'] = $r['cc_license_name'] ?? null;
        $r['copyright_status_date'] = $r['copyright_determination_date'] ?? null;
        $r['end_date_open'] = empty($r['end_date']) ? 1 : 0;
        $r['rights_holder_name'] = ($r['copyright_holder'] ?? null) ?: ($r['donor_name'] ?? null);
        $r['license_type'] = empty($r['cc_license_id']) ? null : 'cc';

        $r['granted_rights'] = [];
        foreach ($grants as $g) {
            $g = (array) $g;
            $g['restriction_reason'] = $g['restriction_note'] ?? null;
            $r['granted_rights'][] = $g;
        }

        return $r;
    }

    /**
     * Human-readable line for one checkAccess() restriction entry.
     */
    public static function restrictionMessage(array $restriction): string
    {
        if ('embargo' === ($restriction['type'] ?? null)) {
            return 'This item is under embargo until '.($restriction['until'] ?: 'further notice');
        }

        $text = ucfirst((string) ($restriction['act'] ?? 'access')).' not allowed';
        if (!empty($restriction['reason'])) {
            $text .= ': '.$restriction['reason'];
        }

        return $text;
    }

    protected static function blankToNull($value): ?string
    {
        if (null === $value) {
            return null;
        }
        $value = trim((string) $value);

        return '' === $value ? null : $value;
    }

    // =========================================================================
    // RIGHTS GRANTS (PREMIS Acts)
    // =========================================================================

    /**
     * Get grants for a rights record
     */
    public function getGrantsForRecord(int $recordId): Collection
    {
        return DB::table('rights_grant as g')
            ->leftJoin('rights_grant_i18n as gi', function ($join) {
                $join->on('g.id', '=', 'gi.id')
                    ->where('gi.culture', '=', $this->culture);
            })
            ->where('g.rights_record_id', $recordId)
            ->select(['g.*', 'gi.restriction_note'])
            ->get();
    }

    /**
     * Create a grant
     */
    public function createGrant(int $recordId, array $data): int
    {
        $id = DB::table('rights_grant')->insertGetId([
            'rights_record_id' => $recordId,
            'act' => $data['act'],
            'restriction' => $data['restriction'] ?? 'allow',
            'start_date' => $data['start_date'] ?? null,
            'end_date' => $data['end_date'] ?? null,
            'condition_type' => $data['condition_type'] ?? null,
            'condition_value' => $data['condition_value'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        if (!empty($data['restriction_note'])) {
            DB::table('rights_grant_i18n')->insert([
                'id' => $id,
                'culture' => $this->culture,
                'restriction_note' => $data['restriction_note'],
            ]);
        }

        return $id;
    }

    // =========================================================================
    // EMBARGO MANAGEMENT
    // =========================================================================

    /**
     * Get embargo for an object
     */
    public function getEmbargo(int $objectId): ?object
    {
        return DB::table('rights_embargo as e')
            ->leftJoin('rights_embargo_i18n as ei', function ($join) {
                $join->on('e.id', '=', 'ei.id')
                    ->where('ei.culture', '=', $this->culture);
            })
            ->where('e.object_id', $objectId)
            ->whereIn('e.status', self::EMBARGO_IN_FORCE)
            ->select(['e.*', 'ei.reason_note', 'ei.internal_note'])
            ->first();
    }

    /**
     * Get all active embargoes
     */
    public function getActiveEmbargoes(): Collection
    {
        return DB::table('rights_embargo as e')
            ->leftJoin('rights_embargo_i18n as ei', function ($join) {
                $join->on('e.id', '=', 'ei.id')
                    ->where('ei.culture', '=', $this->culture);
            })
            ->leftJoin('information_object as io', 'e.object_id', '=', 'io.id')
            ->leftJoin('information_object_i18n as ioi', function ($join) {
                $join->on('io.id', '=', 'ioi.id')
                    ->where('ioi.culture', '=', $this->culture);
            })
            ->leftJoin('slug as s', 's.object_id', '=', 'io.id')
            ->whereIn('e.status', self::EMBARGO_IN_FORCE)
            ->select([
                'e.*',
                'ei.reason_note',
                'ioi.title as object_title',
                's.slug',
            ])
            ->orderBy('e.end_date')
            ->get();
    }

    /**
     * Get embargoes expiring soon
     */
    public function getExpiringEmbargoes(int $days = 30): Collection
    {
        return DB::table('rights_embargo as e')
            ->leftJoin('information_object_i18n as ioi', function ($join) {
                $join->on('e.object_id', '=', 'ioi.id')
                    ->where('ioi.culture', '=', $this->culture);
            })
            ->leftJoin('slug as s', 's.object_id', '=', 'e.object_id')
            ->whereIn('e.status', self::EMBARGO_IN_FORCE)
            ->whereNotNull('e.end_date')
            ->whereRaw('e.end_date <= DATE_ADD(NOW(), INTERVAL ? DAY)', [$days])
            ->where('e.notification_sent', 0)
            ->select(['e.*', 'ioi.title as object_title', 's.slug'])
            ->orderBy('e.end_date')
            ->get();
    }

    /**
     * Get embargoes due for review
     */
    public function getEmbargoesForReview(): Collection
    {
        return DB::table('rights_embargo as e')
            ->leftJoin('information_object_i18n as ioi', function ($join) {
                $join->on('e.object_id', '=', 'ioi.id')
                    ->where('ioi.culture', '=', $this->culture);
            })
            ->leftJoin('slug as s', 's.object_id', '=', 'e.object_id')
            ->whereIn('e.status', self::EMBARGO_IN_FORCE)
            ->whereNotNull('e.review_date')
            ->where('e.review_date', '<=', date('Y-m-d'))
            ->select(['e.*', 'ioi.title as object_title', 's.slug'])
            ->orderBy('e.review_date')
            ->get();
    }

    /**
     * Create embargo
     */
    public function createEmbargo(array $data): int
    {
        $id = DB::table('rights_embargo')->insertGetId([
            'object_id' => $data['object_id'],
            'embargo_type' => $data['embargo_type'] ?? 'full',
            'reason' => $data['reason'],
            'start_date' => $data['start_date'] ?? date('Y-m-d'),
            'end_date' => $data['end_date'] ?? null,
            'auto_release' => $data['auto_release'] ?? 1,
            'review_date' => $data['review_date'] ?? null,
            'review_interval_months' => $data['review_interval_months'] ?? 12,
            'notify_before_days' => $data['notify_before_days'] ?? 30,
            'notify_emails' => json_encode($data['notify_emails'] ?? []),
            'status' => 'active',
            'created_by' => $data['created_by'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        // Insert i18n
        DB::table('rights_embargo_i18n')->insert([
            'id' => $id,
            'culture' => $this->culture,
            'reason_note' => $data['reason_note'] ?? null,
            'internal_note' => $data['internal_note'] ?? null,
        ]);

        // Log creation
        $this->logEmbargoAction($id, 'created', null, 'active');

        return $id;
    }

    /**
     * Update an existing embargo (real rights_embargo / rights_embargo_i18n
     * columns only). Keys not present in $data are left unchanged.
     */
    public function updateEmbargo(int $id, array $data, ?int $userId = null): bool
    {
        $embargo = DB::table('rights_embargo')->where('id', $id)->first();
        if (!$embargo) {
            return false;
        }

        $columns = array_intersect_key($data, array_flip([
            'embargo_type', 'reason', 'start_date', 'end_date', 'auto_release',
            'review_date', 'review_interval_months', 'notify_before_days',
        ]));
        if (array_key_exists('notify_emails', $data)) {
            $columns['notify_emails'] = json_encode($data['notify_emails'] ?? []);
        }
        $columns['updated_at'] = date('Y-m-d H:i:s');

        DB::table('rights_embargo')->where('id', $id)->update($columns);

        $i18n = array_intersect_key($data, array_flip(['reason_note', 'internal_note']));
        if ($i18n) {
            DB::table('rights_embargo_i18n')->updateOrInsert(['id' => $id, 'culture' => $this->culture], $i18n);
        }

        $newEnd = $columns['end_date'] ?? $embargo->end_date;
        $this->logEmbargoAction($id, 'reviewed', $embargo->status, $embargo->status, $embargo->end_date, $newEnd, null, $userId);

        return true;
    }

    /**
     * Lift embargo
     */
    public function liftEmbargo(int $id, ?string $reason = null, ?int $userId = null): bool
    {
        $embargo = DB::table('rights_embargo')->where('id', $id)->first();

        if (!$embargo) {
            return false;
        }

        DB::table('rights_embargo')->where('id', $id)->update([
            'status' => 'lifted',
            'lifted_at' => date('Y-m-d H:i:s'),
            'lifted_by' => $userId,
            'lift_reason' => $reason,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $this->logEmbargoAction($id, 'lifted', $embargo->status, 'lifted');

        return true;
    }

    /**
     * Extend embargo
     */
    public function extendEmbargo(int $id, string $newEndDate, ?string $reason = null, ?int $userId = null): bool
    {
        $embargo = DB::table('rights_embargo')->where('id', $id)->first();

        if (!$embargo) {
            return false;
        }

        $oldEndDate = $embargo->end_date;

        DB::table('rights_embargo')->where('id', $id)->update([
            'end_date' => $newEndDate,
            'status' => 'extended',
            'notification_sent' => 0,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $this->logEmbargoAction($id, 'extended', $embargo->status, 'extended', $oldEndDate, $newEndDate, $reason, $userId);

        return true;
    }

    /**
     * Process expired embargoes (auto-release)
     */
    public function processExpiredEmbargoes(): int
    {
        $expired = DB::table('rights_embargo')
            ->whereIn('status', self::EMBARGO_IN_FORCE)
            ->where('auto_release', 1)
            ->whereNotNull('end_date')
            ->where('end_date', '<', date('Y-m-d'))
            ->get();

        $count = 0;
        foreach ($expired as $embargo) {
            DB::table('rights_embargo')->where('id', $embargo->id)->update([
                'status' => 'expired',
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

            $this->logEmbargoAction($embargo->id, 'auto_released', $embargo->status, 'expired');
            ++$count;
        }

        return $count;
    }

    /**
     * Log embargo action
     */
    protected function logEmbargoAction(
        int $embargoId,
        string $action,
        ?string $oldStatus,
        ?string $newStatus,
        ?string $oldEndDate = null,
        ?string $newEndDate = null,
        ?string $notes = null,
        ?int $userId = null
    ): void {
        DB::table('rights_embargo_log')->insert([
            'embargo_id' => $embargoId,
            'action' => $action,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'old_end_date' => $oldEndDate,
            'new_end_date' => $newEndDate,
            'notes' => $notes,
            'performed_by' => $userId,
            'performed_at' => date('Y-m-d H:i:s'),
        ]);
    }

    // =========================================================================
    // ORPHAN WORKS
    // =========================================================================

    /**
     * Get orphan work record
     */
    public function getOrphanWork(int $objectId): ?object
    {
        return DB::table('rights_orphan_work as o')
            ->leftJoin('rights_orphan_work_i18n as oi', function ($join) {
                $join->on('o.id', '=', 'oi.id')
                    ->where('oi.culture', '=', $this->culture);
            })
            ->where('o.object_id', $objectId)
            ->select(['o.*', 'oi.notes', 'oi.search_summary'])
            ->first();
    }

    /**
     * Get orphan work search steps
     */
    public function getOrphanWorkSearchSteps(int $orphanWorkId): Collection
    {
        return DB::table('rights_orphan_search_step')
            ->where('orphan_work_id', $orphanWorkId)
            ->orderBy('search_date')
            ->get();
    }

    /**
     * Create orphan work record
     */
    public function createOrphanWork(array $data): int
    {
        $id = DB::table('rights_orphan_work')->insertGetId([
            'object_id' => $data['object_id'],
            'status' => 'in_progress',
            'work_type' => $data['work_type'],
            'search_started_date' => $data['search_started_date'] ?? date('Y-m-d'),
            'search_jurisdiction' => $data['search_jurisdiction'] ?? 'ZA',
            'intended_use' => $data['intended_use'] ?? null,
            'proposed_fee' => $data['proposed_fee'] ?? null,
            'created_by' => $data['created_by'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        DB::table('rights_orphan_work_i18n')->insert([
            'id' => $id,
            'culture' => $this->culture,
            'notes' => $data['notes'] ?? null,
        ]);

        return $id;
    }

    /**
     * Update an orphan work record (real rights_orphan_work /
     * rights_orphan_work_i18n columns only). Keys not present are unchanged.
     */
    public function updateOrphanWork(int $id, array $data): bool
    {
        if (!DB::table('rights_orphan_work')->where('id', $id)->exists()) {
            return false;
        }

        $columns = array_intersect_key($data, array_flip([
            'status', 'work_type', 'search_started_date', 'search_completed_date',
            'search_jurisdiction', 'rights_holder_found', 'rights_holder_name',
            'rights_holder_contact', 'intended_use', 'proposed_fee',
        ]));
        $columns['updated_at'] = date('Y-m-d H:i:s');
        DB::table('rights_orphan_work')->where('id', $id)->update($columns);

        $i18n = array_intersect_key($data, array_flip(['notes', 'search_summary']));
        if ($i18n) {
            DB::table('rights_orphan_work_i18n')->updateOrInsert(['id' => $id, 'culture' => $this->culture], $i18n);
        }

        return true;
    }

    /**
     * Add search step to orphan work
     */
    public function addOrphanWorkSearchStep(int $orphanWorkId, array $data): int
    {
        return DB::table('rights_orphan_search_step')->insertGetId([
            'orphan_work_id' => $orphanWorkId,
            'source_type' => $data['source_type'],
            'source_name' => $data['source_name'],
            'source_url' => $data['source_url'] ?? null,
            'search_date' => $data['search_date'] ?? date('Y-m-d'),
            'search_terms' => $data['search_terms'] ?? null,
            'results_found' => $data['results_found'] ?? 0,
            'results_description' => $data['results_description'] ?? null,
            'evidence_file_path' => $data['evidence_file_path'] ?? null,
            'screenshot_path' => $data['screenshot_path'] ?? null,
            'performed_by' => $data['performed_by'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Complete orphan work search
     */
    public function completeOrphanWorkSearch(int $id, bool $rightsHolderFound = false): bool
    {
        $updateData = [
            'status' => $rightsHolderFound ? 'rights_holder_found' : 'completed',
            'search_completed_date' => date('Y-m-d'),
            'rights_holder_found' => $rightsHolderFound ? 1 : 0,
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        return DB::table('rights_orphan_work')->where('id', $id)->update($updateData) > 0;
    }

    // =========================================================================
    // TK LABELS
    // =========================================================================

    /**
     * Get TK labels for an object
     */
    public function getTkLabelsForObject(int $objectId): Collection
    {
        return DB::table('rights_object_tk_label as otl')
            ->join('rights_tk_label as tl', 'otl.tk_label_id', '=', 'tl.id')
            ->leftJoin('rights_tk_label_i18n as tli', function ($join) {
                $join->on('tl.id', '=', 'tli.id')
                    ->where('tli.culture', '=', $this->culture);
            })
            ->where('otl.object_id', $objectId)
            ->select([
                'otl.*',
                'tl.code',
                'tl.category',
                'tl.uri',
                'tl.color',
                'tli.name',
                'tli.description',
                'tli.usage_protocol',
            ])
            ->orderBy('tl.sort_order')
            ->get();
    }

    /**
     * Assign TK label to object
     */
    public function assignTkLabel(int $objectId, int $labelId, array $data = []): int
    {
        return DB::table('rights_object_tk_label')->insertGetId([
            'object_id' => $objectId,
            'tk_label_id' => $labelId,
            'community_name' => $data['community_name'] ?? null,
            'community_contact' => $data['community_contact'] ?? null,
            'custom_text' => $data['custom_text'] ?? null,
            'verified' => $data['verified'] ?? 0,
            'verified_by' => $data['verified_by'] ?? null,
            'verified_date' => $data['verified_date'] ?? null,
            'created_by' => $data['created_by'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Remove TK label from object
     */
    public function removeTkLabel(int $objectId, int $labelId): bool
    {
        return DB::table('rights_object_tk_label')
            ->where('object_id', $objectId)
            ->where('tk_label_id', $labelId)
            ->delete() > 0;
    }

    // =========================================================================
    // TERRITORY RESTRICTIONS
    // =========================================================================

    /**
     * Get territories for a rights record
     */
    public function getTerritoriesForRecord(int $recordId): Collection
    {
        return DB::table('rights_territory')
            ->where('rights_record_id', $recordId)
            ->get();
    }

    /**
     * Add territory restriction
     */
    public function addTerritory(int $recordId, string $countryCode, string $type = 'include', bool $isGdpr = false): int
    {
        return DB::table('rights_territory')->insertGetId([
            'rights_record_id' => $recordId,
            'territory_type' => $type,
            'country_code' => strtoupper($countryCode),
            'is_gdpr_territory' => $isGdpr ? 1 : 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    // =========================================================================
    // ACCESS CHECKS
    // =========================================================================

    /**
     * Check if object is accessible
     */
    public function checkAccess(int $objectId, ?int $userId = null, ?string $purpose = null): array
    {
        $result = [
            'accessible' => true,
            'restrictions' => [],
            'embargo' => null,
            'rights_statement' => null,
            'cc_license' => null,
            'tk_labels' => [],
            'required_actions' => [],
        ];

        // Check embargo
        $embargo = $this->getEmbargo($objectId);
        if ($embargo) {
            $result['accessible'] = false;
            $result['embargo'] = $embargo;
            $result['restrictions'][] = [
                'type' => 'embargo',
                'reason' => $embargo->reason,
                'until' => $embargo->end_date,
            ];
        }

        // Check rights records
        $rights = $this->getRightsForObject($objectId);
        foreach ($rights as $right) {
            if ($right->rights_statement_code) {
                $result['rights_statement'] = [
                    'code' => $right->rights_statement_code,
                    'name' => $right->rights_statement_name,
                    'uri' => $right->rights_statement_uri,
                ];
            }

            if ($right->cc_license_code) {
                $result['cc_license'] = [
                    'code' => $right->cc_license_code,
                    'name' => $right->cc_license_name,
                    'uri' => $right->cc_license_uri,
                    'badge_url' => $right->cc_badge_url,
                ];
            }

            // Check grants
            $grants = $this->getGrantsForRecord($right->id);
            foreach ($grants as $grant) {
                if ('disallow' === $grant->restriction) {
                    $result['restrictions'][] = [
                        'type' => 'grant',
                        'act' => $grant->act,
                        'restriction' => $grant->restriction,
                        'reason' => $grant->restriction_note,
                    ];
                    // A disallowed dissemination blocks access, as the former
                    // (non-namespaced) service did.
                    if ('disseminate' === $grant->act) {
                        $result['accessible'] = false;
                    }
                }
            }
        }

        // Check TK labels
        $tkLabels = $this->getTkLabelsForObject($objectId);
        if ($tkLabels->isNotEmpty()) {
            $result['tk_labels'] = $tkLabels->toArray();

            // Check for restricted labels
            $restrictedCodes = ['TK-SS', 'TK-MR', 'TK-WR', 'TK-C'];
            foreach ($tkLabels as $label) {
                if (in_array($label->code, $restrictedCodes, true)) {
                    $result['required_actions'][] = [
                        'type' => 'tk_consultation',
                        'label' => $label->code,
                        'community' => $label->community_name,
                    ];
                }
            }
        }

        // Template-facing extras: 'allowed' is the older name of 'accessible';
        // 'messages' are the restrictions as display lines.
        $result['allowed'] = $result['accessible'];
        $result['messages'] = array_map([self::class, 'restrictionMessage'], $result['restrictions']);

        return $result;
    }

    // =========================================================================
    // REFERENCE DATA
    // =========================================================================

    /**
     * Get all rights statements
     */
    public function getRightsStatements(): Collection
    {
        return DB::table('rights_statement as rs')
            ->leftJoin('rights_statement_i18n as rsi', function ($join) {
                $join->on('rs.id', '=', 'rsi.rights_statement_id')
                    ->where('rsi.culture', '=', $this->culture);
            })
            ->where('rs.is_active', 1)
            ->select(['rs.*', 'rsi.name', 'rsi.definition', 'rsi.scope_note'])
            ->orderBy('rs.sort_order')
            ->get();
    }

    /**
     * Local copy of a Creative Commons badge. The stored badge_url points at
     * licensebuttons.net, which the site's Content Security Policy blocks, so
     * the badge never showed. The badges ship in web/images/cc/ under the same
     * path names (l/by-sa/4.0 -> by-sa-4.0.png, p/mark/1.0 -> mark-1.0.png).
     * Returns null when there is no local copy, so nothing external is loaded.
     */
    public static function localBadgeUrl(?string $badgeUrl): ?string
    {
        if (!$badgeUrl || !preg_match('#/(?:l|p)/([a-z-]+)/(\d+\.\d+)/88x31\.png$#', $badgeUrl, $m)) {
            return null;
        }
        $file = $m[1].'-'.$m[2].'.png';
        if (!is_file(dirname(__DIR__, 2).'/web/images/cc/'.$file)) {
            return null;
        }

        return '/plugins/ahgRightsPlugin/web/images/cc/'.$file;
    }

    /**
     * Get all CC licenses
     */
    public function getCcLicenses(): Collection
    {
        return DB::table('rights_cc_license as cc')
            ->leftJoin('rights_cc_license_i18n as cci', function ($join) {
                $join->on('cc.id', '=', 'cci.id')
                    ->where('cci.culture', '=', $this->culture);
            })
            ->where('cc.is_active', 1)
            ->select(['cc.*', 'cci.name', 'cci.description', 'cci.human_readable'])
            ->orderBy('cc.sort_order')
            ->get();
    }

    /**
     * Get all TK labels
     */
    public function getTkLabels(): Collection
    {
        return DB::table('rights_tk_label as tl')
            ->leftJoin('rights_tk_label_i18n as tli', function ($join) {
                $join->on('tl.id', '=', 'tli.id')
                    ->where('tli.culture', '=', $this->culture);
            })
            ->where('tl.is_active', 1)
            ->select(['tl.*', 'tli.name', 'tli.description', 'tli.usage_protocol'])
            ->orderBy('tl.category')
            ->orderBy('tl.sort_order')
            ->get();
    }

    /**
     * Get form options for dropdowns (loaded from database)
     */
    public function getFormOptions(): array
    {
        return [
            'basis_options' => $this->taxonomyService->getRightsBasis(false),
            'copyright_status_options' => $this->taxonomyService->getCopyrightStatuses(false),
            'act_options' => $this->taxonomyService->getActTypes(false),
            'restriction_options' => $this->taxonomyService->getRestrictionTypes(false),
            'embargo_type_options' => $this->taxonomyService->getEmbargoTypes(false),
            'embargo_reason_options' => $this->taxonomyService->getEmbargoReasons(false),
            'work_type_options' => $this->taxonomyService->getWorkTypes(false),
            'search_source_options' => $this->taxonomyService->getSourceTypes(false),
            'rights_statements' => $this->getRightsStatements(),
            'cc_licenses' => $this->getCcLicenses(),
            'tk_labels' => $this->getTkLabels(),
        ];
    }

    // =========================================================================
    // STATISTICS
    // =========================================================================

    /**
     * Get rights statistics
     */
    public function getStatistics(): array
    {
        return [
            'total_rights_records' => DB::table('rights_record')->count(),
            'by_basis' => DB::table('rights_record')
                ->selectRaw('basis, COUNT(*) as count')
                ->groupBy('basis')
                ->pluck('count', 'basis')
                ->toArray(),
            'active_embargoes' => DB::table('rights_embargo')
                ->whereIn('status', self::EMBARGO_IN_FORCE)
                ->count(),
            'expiring_soon' => DB::table('rights_embargo')
                ->whereIn('status', self::EMBARGO_IN_FORCE)
                ->whereNotNull('end_date')
                ->whereRaw('end_date <= DATE_ADD(NOW(), INTERVAL 30 DAY)')
                ->count(),
            'orphan_works_in_progress' => DB::table('rights_orphan_work')
                ->where('status', 'in_progress')
                ->count(),
            'tk_label_assignments' => DB::table('rights_object_tk_label')->count(),
            'by_rights_statement' => DB::table('rights_record as r')
                ->join('rights_statement as rs', 'r.rights_statement_id', '=', 'rs.id')
                ->selectRaw('rs.code, COUNT(*) as count')
                ->groupBy('rs.code')
                ->pluck('count', 'code')
                ->toArray(),
            'by_cc_license' => DB::table('rights_record as r')
                ->join('rights_cc_license as cc', 'r.cc_license_id', '=', 'cc.id')
                ->selectRaw('cc.code, COUNT(*) as count')
                ->groupBy('cc.code')
                ->pluck('count', 'code')
                ->toArray(),
        ];
    }

    // =========================================================================
    // AUDIT
    // =========================================================================

    /**
     * Record a change through the framework's audit hook, which the audit
     * trail plugin handles when it is enabled. Never throws:
     * a missing or failing audit trail must not lose the user's save.
     */
    protected function logAudit(string $action, string $entityType, int $entityId, array $oldValues, array $newValues): void
    {
        try {
            if (!class_exists('\\AtomFramework\\Services\\AuditHook')) {
                return;
            }

            $changed = 'delete' === $action ? array_keys($oldValues) : [];
            if ('delete' !== $action) {
                foreach ($newValues as $key => $val) {
                    if (($oldValues[$key] ?? null) !== $val) {
                        $changed[] = $key;
                    }
                }
            }

            \AtomFramework\Services\AuditHook::record($action, $entityType, $entityId, [
                'module' => 'ahgRightsPlugin',
                'action_name' => $action,
                'old_values' => $oldValues,
                'new_values' => $newValues,
                'changed_fields' => $changed,
            ]);
        } catch (\Throwable $e) {
            error_log('ahgRightsPlugin audit failed: '.$e->getMessage());
        }
    }
}
