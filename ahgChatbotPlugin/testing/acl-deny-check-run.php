<?php
// Runner stub for acl-deny-check.php (see acl-deny-check.sh). Kept tiny and
// unchanging so its own cached copy is never stale.
if (($_SERVER['AHG_ACL_CHECK'] ?? '') !== '1' || isset($_SERVER['HTTP_HOST']) || PHP_SAPI !== 'fpm-fcgi') {
    http_response_code(404);
    exit;
}
$f = __DIR__.'/acl-deny-check.php';
if (function_exists('opcache_invalidate')) {
    opcache_invalidate($f, true);
}
require $f;
