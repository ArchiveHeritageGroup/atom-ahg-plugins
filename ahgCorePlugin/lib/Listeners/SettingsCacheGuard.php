<?php

namespace AhgCore\Listeners;

/**
 * AtoM reads its cached settings with an unrestricted unserialize(). Settings are plain values, so
 * a cache entry holding a PHP object was not written by AtoM: drop it before AtoM reads it, and
 * AtoM builds the entry again from the database. Matters where the cache is shared (Memcached).
 */
class SettingsCacheGuard
{
    public static function check($event): void
    {
        static $checked = [];

        try {
            $culture = \sfContext::getInstance()->getUser()->getCulture();
            if (isset($checked[$culture])) {
                return;
            }
            $checked[$culture] = true;
            $cache = \QubitCache::getInstance();
            $key = 'settings:i18n:'.$culture;
            $raw = $cache->get($key);
            // Cheap test first: no object marker, nothing to do. Text can look like one, so then look properly.
            if (!is_string($raw) || !preg_match('/(^|[;{])[OC]:\+?\d+:"/', $raw)) {
                return;
            }
            $found = false;
            $value = [@unserialize($raw, ['allowed_classes' => false])];
            array_walk_recursive($value, static function ($item) use (&$found) { $found = $found || is_object($item); });
            if ($found) {
                $cache->remove($key);
                error_log('Settings cache: dropped an entry holding a PHP object ('.$key.')');
            }
        } catch (\Throwable $e) {
            \class_exists('AhgCore\Core\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
        }
    }
}
