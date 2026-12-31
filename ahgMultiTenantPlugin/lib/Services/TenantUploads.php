<?php

namespace AhgMultiTenant\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Per-tenant upload folders (#284).
 *
 * Base AtoM already files every new master under /uploads/r/<repository slug>/
 * (QubitDigitalObject::getAssetPath), and a tenant is bound to one repository,
 * so that folder is the tenant's folder; the plugin does not change where base
 * writes. Files end up in another tenant's folder, or in r/null/, when a record
 * moves between repositories or got its repository after the upload: base never
 * moves them. This finds those files and, only when asked, moves them.
 */
class TenantUploads
{
    /** Masters of tenant records that are not in the tenant's folder. */
    public static function misplaced(): array
    {
        $out = [];
        $tenants = DB::table('heritage_tenant as t')->join('slug as s', 's.object_id', '=', 't.repository_id')
            ->whereNotNull('t.repository_id')->orderBy('t.id')->get(['t.id', 't.code', 't.repository_id', 's.slug']);
        foreach ($tenants as $t) {
            $ranges = DB::table('information_object')->where('repository_id', $t->repository_id)->get(['lft', 'rgt']);
            if ($ranges->isEmpty()) {
                continue;
            }
            $q = DB::table('digital_object as d')->join('information_object as io', 'io.id', '=', 'd.object_id')
                ->where('d.usage_id', \QubitTerm::MASTER_ID)->where('d.path', 'LIKE', '/uploads/r/%')
                ->where(function ($w) use ($ranges) {
                    foreach ($ranges as $r) {
                        $w->orWhereBetween('io.lft', [$r->lft, $r->rgt]);
                    }
                });
            foreach ($q->get(['d.id', 'd.object_id', 'd.path', 'd.name']) as $d) {
                if (null !== ($to = self::targetPath($d->path, $t->slug))) {
                    $out[] = ['tenant' => $t->code, 'tenant_id' => (int) $t->id, 'digital_object_id' => (int) $d->id,
                        'object_id' => (int) $d->object_id, 'path' => $d->path, 'name' => $d->name, 'target' => $to];
                }
            }
        }

        return $out;
    }

    /** The path in the tenant's folder, or null when it is already there or not a base upload path. */
    public static function targetPath(string $path, string $slug): ?string
    {
        if ('' === $slug || !preg_match('#^/uploads/r/([^/]+)/(.+/)$#', $path, $m) || '..' === $slug || false !== strpos($slug, '/')) {
            return null;
        }

        return $m[1] === $slug ? null : '/uploads/r/'.$slug.'/'.$m[2];
    }

    /**
     * Move one folder and repoint every digital object row that uses it (the
     * master and its derivatives share the folder). Refused when the folder is
     * also used by a record outside the tenant, or the target exists.
     */
    public static function move(array $row, string $webDir): string
    {
        $from = $webDir.$row['path'];
        $to = $webDir.$row['target'];
        if (!is_dir($from)) {
            return 'skipped: folder not found';
        }
        if (file_exists($to)) {
            return 'skipped: target exists';
        }
        $users = DB::table('digital_object as d')->leftJoin('digital_object as m', 'm.id', '=', 'd.parent_id')
            ->whereIn('d.path', [$row['path'], rtrim($row['path'], '/')])->selectRaw('DISTINCT COALESCE(d.object_id, m.object_id) as oid')->pluck('oid')->all();
        if (array_diff(array_map('intval', $users), [$row['object_id']])) {
            return 'skipped: the folder is shared with another record';
        }
        if (!is_dir(dirname($to)) && !@mkdir(dirname($to), 0775, true)) {
            return 'failed: cannot create '.dirname($to);
        }
        if (!@rename($from, $to)) {
            return 'failed: cannot move the folder';
        }
        try {
            DB::connection()->transaction(function () use ($row) {
                DB::table('digital_object')->where('path', $row['path'])->update(['path' => $row['target']]);
                DB::table('digital_object')->where('path', rtrim($row['path'], '/'))->update(['path' => rtrim($row['target'], '/')]);
            });
        } catch (\Throwable $e) {
            @rename($to, $from);

            return 'failed: '.$e->getMessage();
        }

        return 'moved';
    }
}
