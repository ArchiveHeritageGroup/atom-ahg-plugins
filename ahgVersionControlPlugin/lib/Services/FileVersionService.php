<?php

namespace AhgVersionControl\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Master file versions (major.minor), kept when a master is replaced.
 *
 * Records management keeps every version of a record: replacing a master used to
 * delete the file it replaced. Now the outgoing file is copied to the version
 * store and checked before the replacement is allowed to remove it. The first
 * replacement records the original as 1.0; a minor change adds 0.1, a major one
 * starts the next whole number. Same scheme as Heratio (heratio#1759).
 *
 * The store is outside the web root (setting file_versions_dir, default
 * /var/lib/ahg-file-versions/<database>), so a kept version is reachable only
 * through the staff download action, never by URL.
 */
class FileVersionService
{
    public const TABLE = 'ahg_file_version';

    public static function available(): bool
    {
        try {
            return DB::schema()->hasTable(self::TABLE);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function storeRoot(): string
    {
        $configured = (string) DB::table('ahg_settings')->where('setting_key', 'file_versions_dir')->value('setting_value');
        if ('' !== trim($configured)) {
            return rtrim($configured, '/');
        }
        $db = (string) DB::connection()->getDatabaseName();

        return '/var/lib/ahg-file-versions/'.preg_replace('/[^A-Za-z0-9_-]/', '', $db);
    }

    public static function dir(int $digitalObjectId): string
    {
        return self::storeRoot().'/'.$digitalObjectId;
    }

    /** Versions of a digital object, newest first. */
    public static function list(int $digitalObjectId): array
    {
        if (!self::available()) {
            return [];
        }

        return DB::table(self::TABLE.' as v')->leftJoin('user as u', 'u.id', '=', 'v.created_by')
            ->where('v.digital_object_id', $digitalObjectId)
            ->orderByDesc('v.version_major')->orderByDesc('v.version_minor')
            ->get(['v.*', 'u.username'])->all();
    }

    /**
     * Copy the outgoing master into the store and mark it superseded. Called before
     * the replacement removes it; throws when the copy cannot be made and checked,
     * so the caller must not remove the file.
     *
     * @return object the outgoing version row
     */
    public static function keepOutgoing(int $digitalObjectId, string $currentPath, ?int $userId): object
    {
        if (!is_file($currentPath)) {
            throw new \RuntimeException('The current master file is missing: '.basename($currentPath));
        }
        $dir = self::dir($digitalObjectId);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create the version folder '.$dir);
        }

        $current = DB::table(self::TABLE)->where('digital_object_id', $digitalObjectId)->where('is_current', 1)->first();
        if (!$current) {
            // The original becomes 1.0; who first uploaded it is not recorded on the row.
            $id = DB::table(self::TABLE)->insertGetId(self::row($digitalObjectId, $currentPath, basename($currentPath), 1, 0, 'Original', null) + ['is_current' => 1]);
            $current = DB::table(self::TABLE)->where('id', $id)->first();
        }

        $kept = $dir.'/v'.$current->version_major.'.'.$current->version_minor.'-'.basename($currentPath);
        if (!@copy($currentPath, $kept) || hash_file('sha256', $kept) !== hash_file('sha256', $currentPath)) {
            @unlink($kept);
            throw new \RuntimeException('The current master could not be kept as a version');
        }
        @chmod($kept, 0640);
        DB::table(self::TABLE)->where('id', $current->id)->update(['is_current' => 0, 'stored_path' => $kept]);

        return DB::table(self::TABLE)->where('id', $current->id)->first();
    }

    /** Record the new current master after a replacement. */
    public static function recordNew(int $digitalObjectId, string $newPath, string $name, object $previous, bool $major, ?string $note, ?int $userId): object
    {
        [$maj, $min] = $major
            ? [(int) $previous->version_major + 1, 0]
            : [(int) $previous->version_major, (int) $previous->version_minor + 1];
        $id = DB::table(self::TABLE)->insertGetId(self::row($digitalObjectId, $newPath, $name, $maj, $min, $note, $userId) + ['is_current' => 1]);

        return DB::table(self::TABLE)->where('id', $id)->first();
    }

    /**
     * Make an older version the current master again, as a new minor version, so
     * nothing is lost. Derivatives are not regenerated here.
     */
    public static function restore(int $versionId, ?int $userId): object
    {
        $v = DB::table(self::TABLE)->where('id', $versionId)->first();
        if (!$v || $v->is_current || !$v->stored_path || !is_file($v->stored_path)) {
            throw new \RuntimeException('That version cannot be restored');
        }
        $do = DB::table('digital_object')->where('id', $v->digital_object_id)->first();
        $currentPath = $do ? self::masterPath($do) : null;
        if (null === $currentPath) {
            throw new \RuntimeException('The current master file cannot be found');
        }

        $previous = self::keepOutgoing((int) $do->id, $currentPath, $userId);
        $dirOnDisk = dirname($currentPath).'/';
        $newName = basename((string) $v->name);
        if (!@copy($v->stored_path, $dirOnDisk.$newName)) {
            throw new \RuntimeException('The version could not be written back');
        }
        if ($newName !== basename($currentPath)) {
            @unlink($currentPath);
        }
        \AtomFramework\Services\Write\WriteServiceFactory::digitalObject()->updateMetadata((int) $do->id, [
            'name' => $newName,
            'mime_type' => (string) ($v->mime_type ?: $do->mime_type),
            'byte_size' => (int) filesize($dirOnDisk.$newName),
            'checksum' => md5_file($dirOnDisk.$newName),
            'checksum_type' => 'md5',
        ]);

        return self::recordNew((int) $do->id, $dirOnDisk.$newName, $newName, $previous, false,
            'Restored version '.$v->version_major.'.'.$v->version_minor, $userId);
    }

    /** Absolute path of a master on disk, or null. */
    public static function masterPath(object $do): ?string
    {
        $path = (string) $do->path;
        $rel = 0 === strpos($path, '/uploads/') ? substr($path, 9) : $path;
        $full = rtrim((string) \sfConfig::get('sf_upload_dir'), '/').'/'.ltrim($rel, '/').$do->name;

        return is_file($full) ? $full : null;
    }

    private static function row(int $digitalObjectId, string $path, string $name, int $maj, int $min, ?string $note, ?int $by): array
    {
        return [
            'digital_object_id' => $digitalObjectId,
            'version_major' => $maj,
            'version_minor' => $min,
            'name' => mb_substr($name, 0, 500),
            'mime_type' => (string) (@mime_content_type($path) ?: ''),
            'byte_size' => (int) @filesize($path),
            'sha256' => @hash_file('sha256', $path) ?: null,
            'note' => null !== $note && '' !== trim($note) ? mb_substr(trim($note), 0, 1000) : null,
            'created_by' => $by,
            'created_at' => date('Y-m-d H:i:s'),
        ];
    }
}
