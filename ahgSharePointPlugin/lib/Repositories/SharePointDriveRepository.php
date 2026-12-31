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

    /** Sync states shown on the dashboard; a drive with no sync_state row is "never". */
    public const SYNC_STATES = ['ok', 'error', 'in_progress', 'never'];

    /**
     * Dashboard tile counts (#282): tenants by status, drives and ingest-enabled
     * drives per tenant, and drives per sync state, plus webhook subscriptions.
     */
    public function dashboardCounts(?int $now = null): array
    {
        $tenants = DB::table('sharepoint_tenant')->orderBy('name')
            ->get(['id', 'name', 'status', 'last_token_at', 'last_error'])->all();
        $drives = DB::table('sharepoint_drive as d')
            ->leftJoin('sharepoint_sync_state as s', 's.drive_id', '=', 'd.id')
            ->get(['d.id', 'd.tenant_id', 'd.ingest_enabled', 's.last_status'])->all();
        $subs = DB::table('sharepoint_subscription')->where('status', 'active')->pluck('expires_at')->all();

        $out = self::summarise($tenants, $drives);
        $now = $now ?? time();
        $out['subscriptions'] = ['active' => count($subs), 'expiring_24h' => 0];
        foreach ($subs as $exp) {
            if (strtotime((string) $exp) - $now < 86400) {
                ++$out['subscriptions']['expiring_24h'];
            }
        }

        return $out;
    }

    /** Pure aggregation behind dashboardCounts(), kept apart so it can be checked offline. */
    public static function summarise(array $tenants, array $drives): array
    {
        $blank = array_fill_keys(self::SYNC_STATES, 0);
        $totals = ['tenants' => count($tenants), 'tenants_by_status' => [], 'drives' => 0, 'ingest_enabled' => 0, 'sync' => $blank];
        $per = [];
        foreach ($tenants as $t) {
            $status = (string) ($t->status ?? 'active');
            $totals['tenants_by_status'][$status] = ($totals['tenants_by_status'][$status] ?? 0) + 1;
            $per[(int) $t->id] = [
                'id' => (int) $t->id,
                'name' => (string) $t->name,
                'status' => $status,
                'last_token_at' => $t->last_token_at ?? null,
                'has_error' => !empty($t->last_error),
                'drives' => 0,
                'ingest_enabled' => 0,
                'sync' => $blank,
            ];
        }
        foreach ($drives as $d) {
            $state = (string) ($d->last_status ?? '');
            $state = in_array($state, self::SYNC_STATES, true) && 'never' !== $state ? $state : ('' === $state ? 'never' : 'error');
            $enabled = (int) ($d->ingest_enabled ?? 0) === 1 ? 1 : 0;
            ++$totals['drives'];
            $totals['ingest_enabled'] += $enabled;
            ++$totals['sync'][$state];
            $tid = (int) $d->tenant_id;
            if (isset($per[$tid])) {
                ++$per[$tid]['drives'];
                $per[$tid]['ingest_enabled'] += $enabled;
                ++$per[$tid]['sync'][$state];
            }
        }

        return ['totals' => $totals, 'tenants' => array_values($per)];
    }
}
