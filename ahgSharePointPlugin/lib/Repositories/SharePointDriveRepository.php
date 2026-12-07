<?php

namespace AtomExtensions\SharePoint\Repositories;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * SharePointDriveRepository - CRUD for sharepoint_drive rows.
 *
 * @phase 1
 */
class SharePointDriveRepository
{
    public function find(int $id): ?\stdClass
    {
        return DB::table('sharepoint_drive')->where('id', $id)->first();
    }

    /**
     * The registered, ingest-enabled drive for this tenant whose Graph site and
     * drive ids match. Used by the SPFx push: the caller never names a
     * sharepoint_drive.id, so it cannot reach another tenant's or a disabled drive.
     */
    public function findEnabledForTenant(int $tenantId, string $siteId, string $graphDriveId): ?\stdClass
    {
        $drive = DB::table('sharepoint_drive')
            ->where('tenant_id', $tenantId)
            ->where('drive_id', $graphDriveId)
            ->where('ingest_enabled', 1)
            ->first();

        return (null !== $drive && 0 === strcasecmp((string) $drive->site_id, $siteId)) ? $drive : null;
    }

    /** @return array<int, \stdClass> */
    public function forTenant(int $tenantId): array
    {
        return DB::table('sharepoint_drive')
            ->where('tenant_id', $tenantId)
            ->orderBy('site_title')
            ->get()
            ->all();
    }

    /** @return array<int, \stdClass> */
    public function ingestEnabled(): array
    {
        return DB::table('sharepoint_drive')
            ->where('ingest_enabled', 1)
            ->get()
            ->all();
    }

    public function create(array $attributes): int
    {
        return (int) DB::table('sharepoint_drive')->insertGetId($attributes);
    }

    public function update(int $id, array $attributes): void
    {
        DB::table('sharepoint_drive')->where('id', $id)->update($attributes);
    }

    public function delete(int $id): void
    {
        DB::table('sharepoint_drive')->where('id', $id)->delete();
    }
}
