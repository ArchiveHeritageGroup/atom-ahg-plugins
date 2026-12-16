<?php

declare(strict_types=1);

namespace ahgExtendedRightsPlugin\Services;

use AtomExtensions\Helpers\CultureHelper;

use Illuminate\Database\Capsule\Manager as DB;
use Illuminate\Support\Collection;

class ExtendedRightsService
{
    protected string $culture = 'en';

    public function setCulture(string $culture): self
    {
        $this->culture = $culture;
        return $this;
    }

    /**
     * Get Rights Statements grouped by category
     */
    public function getRightsStatementsByCategory(): array
    {
        $statements = DB::table('rights_statement as rs')
            ->join('rights_statement_i18n as rs_i18n', 'rs.id', '=', 'rs_i18n.rights_statement_id')
            ->where('rs_i18n.culture', $this->culture)
            ->where('rs.is_active', 1)
            ->select('rs.id', 'rs.code', 'rs.uri', 'rs.category', 'rs.icon_filename', 'rs_i18n.name', 'rs_i18n.definition')
            ->orderBy('rs.sort_order')
            ->get();

        $grouped = [];
        foreach ($statements as $stmt) {
            $category = $stmt->category ?? 'other';
            if (!isset($grouped[$category])) {
                $grouped[$category] = [];
            }
            $grouped[$category][] = $stmt;
        }

        return $grouped;
    }

    /**
     * Get Creative Commons Licenses
     */
    public function getCreativeCommonsLicenses(): Collection
    {
        return DB::table('rights_cc_license')
            ->where('is_active', 1)
            ->select('id', 'code', 'uri')
            ->orderBy('sort_order')
            ->get()
            ->map(function ($item) {
                $item->name = 'CC ' . strtoupper($item->code);
                return $item;
            });
    }

    /**
     * Get TK Labels grouped by category
     */
    public function getTkLabelsByCategory(): array
    {
        $labels = DB::table('rights_tk_label')
            ->where('is_active', 1)
            ->select('id', 'code', 'uri', 'icon_path', 'category', 'color')
            ->orderBy('category')
            ->orderBy('sort_order')
            ->get();

        $grouped = [];
        foreach ($labels as $label) {
            $category = $label->category ?? 'other';
            if (!isset($grouped[$category])) {
                $grouped[$category] = [
                    'name' => ucfirst($category),
                    'labels' => [],
                ];
            }
            $label->name = $label->code;
            $grouped[$category]['labels'][] = $label;
        }

        return $grouped;
    }

    /**
     * Get rights for a specific object
     */
    public function getObjectRights(int $objectId): ?object
    {
        return DB::table('extended_rights as er')
            ->leftJoin('rights_statement as rs', 'er.rights_statement_id', '=', 'rs.id')
            ->leftJoin('rights_statement_i18n as rs_i18n', function ($join) {
                $join->on('rs.id', '=', 'rs_i18n.rights_statement_id')
                    ->where('rs_i18n.culture', '=', $this->culture);
            })
            ->leftJoin('rights_cc_license as cc', 'er.cc_license_id', '=', 'cc.id')
            ->where('er.object_id', $objectId)
            ->where('er.is_primary', 1)
            ->select([
                'er.*',
                'rs.code as rights_statement_code',
                'rs.uri as rights_statement_uri',
                'rs.icon_filename as rights_statement_icon',
                'rs_i18n.name as rights_statement_name',
                'cc.code as cc_license_code',
                'cc.uri as cc_license_uri',
                'cc.icon_url as cc_icon_url',
            ])
            ->first();
    }

    /**
     * Get all rights for an object (including non-primary)
     */
    public function getAllObjectRights(int $objectId): Collection
    {
        return DB::table('extended_rights as er')
            ->leftJoin('rights_statement as rs', 'er.rights_statement_id', '=', 'rs.id')
            ->leftJoin('rights_statement_i18n as rs_i18n', function ($join) {
                $join->on('rs.id', '=', 'rs_i18n.rights_statement_id')
                    ->where('rs_i18n.culture', '=', $this->culture);
            })
            ->leftJoin('rights_cc_license as cc', 'er.cc_license_id', '=', 'cc.id')
            ->where('er.object_id', $objectId)
            ->select([
                'er.*',
                'rs.code as rights_statement_code',
                'rs_i18n.name as rights_statement_name',
                'cc.code as cc_license_code',
            ])
            ->orderByDesc('er.is_primary')
            ->orderByDesc('er.created_at')
            ->get();
    }

    /**
     * Get active embargo for an object
     */
    public function getActiveEmbargo(int $objectId): ?object
    {
        return DB::table('extended_rights')
            ->where('object_id', $objectId)
            ->whereNotNull('expiry_date')
            ->where('expiry_date', '>', date('Y-m-d'))
            ->first();
    }

    /**
     * Assign rights to an object
     */
    public function assignRights(int $objectId, array $data, ?int $userId = null): int
    {
        $record = [
            'object_id' => $objectId,
            'rights_statement_id' => $data['rights_statement_id'] ?? null,
            'cc_license_id' => $data['cc_license_id'] ?? null,
            'rights_date' => $data['rights_date'] ?? null,
            'expiry_date' => $data['expiry_date'] ?? null,
            'rights_holder' => $data['rights_holder'] ?? null,
            'rights_holder_uri' => $data['rights_holder_uri'] ?? null,
            'is_primary' => $data['is_primary'] ?? true,
            'created_by' => $userId,
            'updated_by' => $userId,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        $id = DB::table('extended_rights')->insertGetId($record);

        // Handle TK Labels
        if (!empty($data['tk_label_ids'])) {
            foreach ($data['tk_label_ids'] as $tkLabelId) {
                DB::table('extended_rights_tk_label')->insert([
                    'extended_rights_id' => $id,
                    'tk_label_id' => (int) $tkLabelId,
                ]);
            }
        }

        return $id;
    }

    /**
     * Update existing rights
     */
    public function updateRights(int $rightsId, array $data, ?int $userId = null): void
    {
        $record = [
            'rights_statement_id' => $data['rights_statement_id'] ?? null,
            'cc_license_id' => $data['cc_license_id'] ?? null,
            'rights_date' => $data['rights_date'] ?? null,
            'expiry_date' => $data['expiry_date'] ?? null,
            'rights_holder' => $data['rights_holder'] ?? null,
            'rights_holder_uri' => $data['rights_holder_uri'] ?? null,
            'is_primary' => $data['is_primary'] ?? true,
            'updated_by' => $userId,
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        DB::table('extended_rights')->where('id', $rightsId)->update($record);

        // Update TK Labels
        DB::table('extended_rights_tk_label')->where('extended_rights_id', $rightsId)->delete();
        if (!empty($data['tk_label_ids'])) {
            foreach ($data['tk_label_ids'] as $tkLabelId) {
                DB::table('extended_rights_tk_label')->insert([
                    'extended_rights_id' => $rightsId,
                    'tk_label_id' => (int) $tkLabelId,
                ]);
            }
        }
    }

    /**
     * Remove rights
     */
    public function removeRights(int $rightsId): void
    {
        DB::table('extended_rights_tk_label')->where('extended_rights_id', $rightsId)->delete();
        DB::table('extended_rights')->where('id', $rightsId)->delete();
    }

    /**
     * Get dashboard statistics
     */
    public function getDashboardStats(): array
    {
        return [
            'objectsWithRights' => DB::table('extended_rights')->count(),
            'activeEmbargoes' => DB::table('extended_rights')
                ->whereNotNull('expiry_date')
                ->where('expiry_date', '>', date('Y-m-d'))
                ->count(),
        ];
    }

    /**
     * Get all active embargoes
     */
    public function getActiveEmbargoes(): Collection
    {
        // Embargoes are written to rights_embargo (EmbargoService, the record's Add
        // embargo). This read the older `embargo` table, which nothing writes any more,
        // and required an end date - so the list showed none, and never a perpetual one.
        $today = date('Y-m-d');

        return DB::table('rights_embargo as e')
            ->join('information_object as io', 'io.id', '=', 'e.object_id')
            ->leftJoin('information_object_i18n as ioi', function($j) {
                $j->on('ioi.id', '=', 'io.id')->where('ioi.culture', '=', $this->culture);
            })
            ->leftJoin('slug', 'slug.object_id', '=', 'e.object_id')
            ->where('e.status', 'active')
            ->where(function ($q) use ($today) {
                $q->whereNull('e.end_date')->orWhere('e.end_date', '>=', $today);
            })
            ->select(['e.*', 'ioi.title as object_title', 'ioi.title', 'slug.slug'])
            ->orderByRaw('e.end_date IS NULL, e.end_date')
            ->limit(20)
            ->get();
    }

    /**
     * Get rights statements (alias for getRightsStatementsByCategory)
     */
    public function getRightsStatements(): array
    {
        return $this->getRightsStatementsByCategory();
    }

    /**
     * Get TK labels (alias for getTkLabelsByCategory)
     */
    public function getTkLabels(): array
    {
        return $this->getTkLabelsByCategory();
    }

    /**
     * Get donors/rights holders for batch assignment
     */
    public function getDonors(int $limit = 100): Collection
    {
        try {
            return DB::table("actor as a")
                ->leftJoin("actor_i18n as ai", function($j) {
                    $j->on("ai.id", "=", "a.id")->where("ai.culture", "=", $this->culture);
                })
                ->select(["a.id", "ai.authorized_form_of_name as name"])
                ->whereNotNull("ai.authorized_form_of_name")
                ->orderBy("ai.authorized_form_of_name")
                ->limit($limit)
                ->get();
        } catch (\Exception $e) {
            return collect([]);
        }
    }

    /**
     * Get top level records for batch selection
     */
    public function getTopLevelRecords(int $limit = 100): Collection
    {
        try {
            return DB::table("information_object as io")
                ->leftJoin("information_object_i18n as ioi", function($j) {
                    $j->on("ioi.id", "=", "io.id")->where("ioi.culture", "=", $this->culture);
                })
                ->where("io.parent_id", 1)
                ->select(["io.id", "ioi.title"])
                ->whereNotNull("ioi.title")
                ->orderBy("ioi.title")
                ->limit($limit)
                ->get();
        } catch (\Exception $e) {
            return collect([]);
        }
    }

    // The batch tool's writes (function test, 16 Dec 2026). They used now(), a
    // Laravel helper that does not exist here, so every batch assign crashed, and
    // they wrote columns and tables nothing reads (cc_license_id, rights_holder_id,
    // extended_rights_tk_label keyed by object id, the old `embargo` table). They
    // now write exactly what the record's own rights screen (extendedRights/edit)
    // and the embargo screen write, so batch results show and are enforced.

    /**
     * Assign rights statement to object (replaces any existing statement)
     */
    public function assignRightsStatement(int $objectId, int $statementId): void
    {
        DB::table('object_rights_statement')->where('object_id', $objectId)->delete();
        DB::table('object_rights_statement')->insert([
            'object_id' => $objectId,
            'rights_statement_id' => $statementId,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Assign Creative Commons license to object
     */
    public function assignCreativeCommons(int $objectId, int $licenseId): void
    {
        DB::table('extended_rights')->updateOrInsert(
            ['object_id' => $objectId],
            ['creative_commons_license_id' => $licenseId, 'updated_at' => date('Y-m-d H:i:s')]
        );
    }

    /**
     * Assign TK Label to object (no duplicate when already assigned)
     */
    public function assignTkLabel(int $objectId, int $labelId): void
    {
        $exists = DB::table('rights_object_tk_label')
            ->where('object_id', $objectId)->where('tk_label_id', $labelId)->exists();
        if (!$exists) {
            DB::table('rights_object_tk_label')->insert([
                'object_id' => $objectId,
                'tk_label_id' => $labelId,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    /**
     * Assign rights holder (a donor) to object (replaces any existing holder)
     */
    public function assignRightsHolder(int $objectId, int $holderId): void
    {
        DB::table('object_rights_holder')->where('object_id', $objectId)->delete();
        DB::table('object_rights_holder')->insert([
            'object_id' => $objectId,
            'donor_id' => $holderId,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Create embargo on object, through the embargo screen's own service
     */
    public function createEmbargo(int $objectId, string $type, string $startDate, ?string $endDate = null, ?int $userId = null): int
    {
        require_once __DIR__ . '/EmbargoService.php';

        return (new EmbargoService())->createEmbargo($objectId, [
            'embargo_type' => $type,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ], $userId);
    }

    /**
     * Clear all rights from object - the same as the record's "Clear extended rights"
     */
    public function clearRights(int $objectId): void
    {
        DB::table('object_rights_statement')->where('object_id', $objectId)->delete();
        DB::table('extended_rights')->where('object_id', $objectId)->delete();
        DB::table('rights_object_tk_label')->where('object_id', $objectId)->delete();
        DB::table('object_rights_holder')->where('object_id', $objectId)->delete();
        DB::table('rights_embargo')
            ->where('object_id', $objectId)
            ->where('status', 'active')
            ->update(['status' => 'lifted', 'lifted_at' => date('Y-m-d H:i:s')]);
    }

    protected function logAudit(string $action, string $entityType, int $entityId, array $oldValues, array $newValues, ?string $title = null): void
    {
        try {
            // Use AhgAuditService if available
            $auditServicePath = \sfConfig::get('sf_root_dir') . '/plugins/ahgAuditTrailPlugin/lib/Services/AhgAuditService.php';
            if (file_exists($auditServicePath)) {
                require_once $auditServicePath;
            }

            if (class_exists('AhgAuditTrail\\Services\\AhgAuditService')) {
                $changedFields = [];
                foreach ($newValues as $key => $val) {
                    if (($oldValues[$key] ?? null) !== $val) {
                        $changedFields[] = $key;
                    }
                }
                if ($action === 'delete') {
                    $changedFields = array_keys($oldValues);
                }

                \AhgAuditTrail\Services\AhgAuditService::logAction(
                    $action,
                    $entityType,
                    $entityId,
                    [
                        'title' => $title,
                        'module' => $this->auditModule ?? 'ahgExtendedRightsPlugin',
                        'action_name' => $action,
                        'old_values' => $oldValues,
                        'new_values' => $newValues,
                        'changed_fields' => $changedFields,
                    ]
                );
            }
        } catch (\Exception $e) {
            error_log("AUDIT ERROR: " . $e->getMessage());
        }
    }
    protected string $auditModule = 'ahgExtendedRightsPlugin';
}
