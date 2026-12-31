<?php

namespace AtomExtensions\SharePoint\Repositories;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * SharePointSubscriptionRepository - CRUD for sharepoint_subscription rows.
 *
 * Per Phase 2 decision (plan §6.4): every ingest-enabled drive has TWO
 * subscriptions - one on /drives/{id}/root, one on /sites/{site}/lists/{list}.
 *
 * @phase 2
 */
class SharePointSubscriptionRepository
{
    public const RESOURCE_DRIVE_ITEM = 'driveItem';
    public const RESOURCE_LIST = 'list';

    public function find(int $id): ?\stdClass
    {
        return DB::table('sharepoint_subscription')->where('id', $id)->first();
    }

    public function findBySubscriptionId(string $subscriptionId): ?\stdClass
    {
        return DB::table('sharepoint_subscription')
            ->where('subscription_id', $subscriptionId)
            ->first();
    }

    /** @return array<int, \stdClass> */
    public function forDrive(int $driveId): array
    {
        return DB::table('sharepoint_subscription')
            ->where('drive_id', $driveId)
            ->get()
            ->all();
    }

    /**
     * Active subscriptions whose expiry falls inside the given window.
     * Used by sharepoint:renew-subscriptions cron task.
     *
     * @return array<int, \stdClass>
     */
    public function expiringWithin(string $intervalSql = 'INTERVAL 12 HOUR'): array
    {
        return DB::table('sharepoint_subscription')
            ->where('status', 'active')
            ->whereRaw("expires_at < DATE_ADD(NOW(), {$intervalSql})")
            ->get()
            ->all();
    }

    public function create(array $attributes): int
    {
        return (int) DB::table('sharepoint_subscription')->insertGetId($attributes);
    }

    public function update(int $id, array $attributes): void
    {
        DB::table('sharepoint_subscription')->where('id', $id)->update($attributes);
    }

    public function markRenewed(int $id, \DateTimeInterface $newExpiry): void
    {
        DB::table('sharepoint_subscription')
            ->where('id', $id)
            ->update([
                'expires_at' => $newExpiry->format('Y-m-d H:i:s'),
                'last_renewed_at' => date('Y-m-d H:i:s'),
                'status' => 'active',
            ]);
    }

    public function markStatus(int $id, string $status): void
    {
        DB::table('sharepoint_subscription')
            ->where('id', $id)
            ->update(['status' => $status]);
    }

    public function delete(int $id): void
    {
        DB::table('sharepoint_subscription')->where('id', $id)->delete();
    }

    /** Seconds before expiry at which the renew task (12 hour window) picks a subscription up. */
    public const DUE_SECONDS = 43200;

    /**
     * Subscriptions grouped by drive with time to expiry (#282), the group whose
     * subscription expires soonest first. client_state is never returned.
     */
    public function groupedByDrive(?int $now = null): array
    {
        $subs = DB::table('sharepoint_subscription')->orderBy('expires_at')
            ->get(['id', 'drive_id', 'subscription_id', 'resource', 'change_type', 'status', 'expires_at', 'last_renewed_at'])->all();
        $drives = [];
        foreach (DB::table('sharepoint_drive as d')->leftJoin('sharepoint_tenant as t', 't.id', '=', 'd.tenant_id')
            ->get(['d.id', 'd.site_title', 'd.drive_name', 't.name as tenant_name']) as $d) {
            $drives[(int) $d->id] = $d;
        }

        return self::group($subs, $drives, $now ?? time());
    }

    /** Pure grouping behind groupedByDrive(), kept apart so it can be checked offline. */
    public static function group(array $subs, array $drives, int $now): array
    {
        $groups = [];
        foreach ($subs as $sub) {
            $did = (int) $sub->drive_id;
            if (!isset($groups[$did])) {
                $d = $drives[$did] ?? null;
                $groups[$did] = [
                    'drive_id' => $did,
                    'site' => $d->site_title ?? null,
                    'drive' => $d->drive_name ?? null,
                    'tenant' => $d->tenant_name ?? null,
                    'soonest' => PHP_INT_MAX,
                    'subscriptions' => [],
                ];
            }
            $left = strtotime((string) $sub->expires_at) - $now;
            $live = 'active' === $sub->status || 'renewing' === $sub->status;
            $row = (array) $sub;
            unset($row['client_state']);
            $row['seconds_left'] = $left;
            $row['state'] = $left <= 0 ? 'expired' : ($left < self::DUE_SECONDS ? 'due' : 'ok');
            $groups[$did]['subscriptions'][] = $row;
            if ($live) {
                $groups[$did]['soonest'] = min($groups[$did]['soonest'], $left);
            }
        }
        usort($groups, static fn ($a, $b) => $a['soonest'] <=> $b['soonest'] ?: $a['drive_id'] <=> $b['drive_id']);

        return array_values($groups);
    }

    /** Compact duration for the expiry column: "2 d 4 h", "5 h 10 min", "35 min". */
    public static function duration(int $seconds): string
    {
        $s = abs($seconds);
        $d = intdiv($s, 86400);
        $h = intdiv($s % 86400, 3600);
        $m = intdiv($s % 3600, 60);
        if ($d > 0) {
            return $d.' d '.$h.' h';
        }
        if ($h > 0) {
            return $h.' h '.$m.' min';
        }

        return max(1, $m).' min';
    }
}
