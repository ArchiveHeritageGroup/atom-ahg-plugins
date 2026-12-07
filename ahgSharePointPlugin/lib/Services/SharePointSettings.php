<?php

namespace AtomExtensions\SharePoint\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Read this plugin's settings from ahg_settings (group "sharepoint").
 *
 * Keys used by the SPFx push endpoints:
 *   sharepoint_push_enabled             "1"/"true" to switch the push API on (default off)
 *   sharepoint_push_allowed_origins     comma list, e.g. https://contoso.sharepoint.com
 *   sharepoint_push_required_scope      delegated scope the token must carry (default user_impersonation)
 *   sharepoint_push_allowed_client_ids  comma list of client app ids allowed to call (azp/appid)
 *   expected_jwt_audience               audience override (default api://<client_id> or <client_id>)
 */
final class SharePointSettings
{
    public static function get(string $key, string $default = ''): string
    {
        $value = DB::table('ahg_settings')
            ->where('setting_group', 'sharepoint')
            ->where('setting_key', $key)
            ->value('setting_value');

        return (null === $value || '' === trim((string) $value)) ? $default : trim((string) $value);
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = strtolower(self::get($key, $default ? '1' : '0'));

        return in_array($value, ['1', 'true', 'yes', 'on'], true);
    }

    /** @return string[] */
    public static function list(string $key, string $default = ''): array
    {
        return array_values(array_filter(array_map('trim', explode(',', self::get($key, $default))), 'strlen'));
    }
}
