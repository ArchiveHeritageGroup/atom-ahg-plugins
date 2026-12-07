<?php

namespace AtomExtensions\SharePoint\Services;

use AtomExtensions\SharePoint\Repositories\SharePointTenantRepository;
use AtomFramework\Services\HttpClientService;

require_once __DIR__.'/GraphRequestException.php';

/**
 * GraphClientService - hand-rolled Microsoft Graph wrapper.
 *
 * Decision (locked 2026-05-10): no microsoft/microsoft-graph SDK.
 * Reuses framework HttpClientService for SSRF protection, timeouts, blocked hosts.
 *
 * @phase 1
 */
class GraphClientService
{
    private const TOKEN_URL = 'https://login.microsoftonline.com/%s/oauth2/v2.0/token';
    private const GRAPH_DEFAULT_SCOPE = 'https://graph.microsoft.com/.default';
    private const DOWNLOAD_MAX_BYTES = 100 * 1024 * 1024; // 100 MB cap; streaming for larger files is Phase 2.B.1

    /**
     * Hosts a Graph /content redirect may point at (the pre-authenticated
     * download URL). The redirect is followed WITHOUT the Authorization header.
     * ponytail: fixed list for the commercial and sovereign clouds; make it a
     * setting if a tenant ever downloads from another host.
     */
    private const DOWNLOAD_HOST_SUFFIXES = ['.sharepoint.com', '.sharepoint.us', '.sharepoint-mil.us', '.sharepoint.de', '.sharepoint.cn', '.svc.ms'];

    private SharePointTenantRepository $tenants;
    private GraphTokenCache $cache;

    public function __construct(
        ?SharePointTenantRepository $tenants = null,
        ?GraphTokenCache $cache = null,
    ) {
        $this->tenants = $tenants ?? new SharePointTenantRepository();
        $this->cache = $cache ?? new GraphTokenCache();
    }

    /**
     * Acquire (or return cached) app-only access token for a tenant.
     * Client-credentials flow. Stored token is short-lived.
     */
    public function acquireToken(int $tenantId): string
    {
        $cached = $this->cache->get($tenantId);
        if ($cached !== null) {
            return $cached;
        }

        $tenant = $this->tenants->find($tenantId);
        if ($tenant === null) {
            throw new \RuntimeException("Tenant {$tenantId} not found");
        }

        $secret = $this->tenants->resolveSecret($tenantId);
        $url = sprintf(self::TOKEN_URL, $tenant->tenant_id);
        $body = http_build_query([
            'client_id' => $tenant->client_id,
            'client_secret' => $secret,
            'scope' => self::GRAPH_DEFAULT_SCOPE,
            'grant_type' => 'client_credentials',
        ]);

        $resp = HttpClientService::post(
            $url,
            $body,
            ['Content-Type' => 'application/x-www-form-urlencoded'],
            ['timeout' => 15],
        );

        if ($resp['status'] < 200 || $resp['status'] >= 300) {
            $this->tenants->update($tenantId, [
                'last_error' => substr('token acquire failed: HTTP ' . $resp['status'] . ' ' . $resp['body'], 0, 65000),
                'status' => 'error',
            ]);
            throw new \RuntimeException(
                "Token acquisition failed for tenant {$tenantId}: HTTP {$resp['status']} {$resp['body']}",
            );
        }

        $payload = json_decode($resp['body'], true);
        if (!is_array($payload) || empty($payload['access_token'])) {
            throw new \RuntimeException('Token response malformed: ' . substr($resp['body'], 0, 500));
        }

        $token = (string) $payload['access_token'];
        $expiresIn = (int) ($payload['expires_in'] ?? 3600);
        $this->cache->put($tenantId, $token, $expiresIn);

        $this->tenants->update($tenantId, [
            'last_token_at' => date('Y-m-d H:i:s'),
            'last_error' => null,
            'status' => 'active',
        ]);

        return $token;
    }

    /**
     * On-Behalf-Of flow - exchange a user's bearer token for a Graph token
     * impersonating that user. Used by the manual-push file fetch path.
     */
    public function acquireOboToken(int $tenantId, string $userToken, string $graphScope): string
    {
        $tenant = $this->tenants->find($tenantId);
        if ($tenant === null) {
            throw new \RuntimeException("Tenant {$tenantId} not found");
        }
        if ('' === $userToken) {
            throw new GraphRequestException('OBO needs the caller\'s token');
        }
        $secret = $this->tenants->resolveSecret($tenantId);

        $url = sprintf(self::TOKEN_URL, $tenant->tenant_id);
        $body = http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'client_id' => $tenant->client_id,
            'client_secret' => $secret,
            'assertion' => $userToken,
            'scope' => $graphScope,
            'requested_token_use' => 'on_behalf_of',
        ]);

        $resp = HttpClientService::post(
            $url,
            $body,
            ['Content-Type' => 'application/x-www-form-urlencoded'],
            ['timeout' => 15],
        );

        if ($resp['status'] < 200 || $resp['status'] >= 300) {
            // The body can carry the user's assertion details; keep it out of messages.
            throw new GraphRequestException('OBO token exchange failed: HTTP '.$resp['status'], (int) $resp['status']);
        }

        $payload = json_decode($resp['body'], true);
        if (!is_array($payload) || empty($payload['access_token'])) {
            throw new GraphRequestException('OBO token response malformed');
        }

        // OBO tokens are NOT cached at the tenant key - they're per-user.
        // Caller can re-acquire as needed; tokens are short-lived.
        return (string) $payload['access_token'];
    }

    /** GET request. */
    public function get(int $tenantId, string $path, array $headers = []): array
    {
        return $this->request($tenantId, 'GET', $path, null, $headers);
    }

    /** POST request with JSON body. */
    public function post(int $tenantId, string $path, array $body, array $headers = []): array
    {
        return $this->request($tenantId, 'POST', $path, $body, $headers);
    }

    /** PATCH request with JSON body. */
    public function patch(int $tenantId, string $path, array $body, array $headers = []): array
    {
        return $this->request($tenantId, 'PATCH', $path, $body, $headers);
    }

    /** DELETE request. */
    public function delete(int $tenantId, string $path, array $headers = []): void
    {
        $this->request($tenantId, 'DELETE', $path, null, $headers, expectJson: false);
    }

    /**
     * App-only download (background ingest and the admin browser only, never
     * a user request). Phase 1 limit: 100MB cap (body is held in memory).
     */
    public function downloadDriveItem(int $tenantId, string $siteId, string $driveId, string $itemId, string $destinationPath): void
    {
        $url = $this->resolveBase($tenantId)."/sites/{$siteId}/drives/{$driveId}/items/{$itemId}/content";
        $this->fetchContent($url, $this->acquireToken($tenantId), $destinationPath, self::DOWNLOAD_MAX_BYTES);
    }

    /**
     * App-only download by drive id (no siteId). Used by SharePointBrowserService
     * - the v2 ingest flow keys on drive_id only.
     */
    public function downloadDriveItemByDriveId(int $tenantId, string $driveId, string $itemId, string $destinationPath): void
    {
        $url = $this->resolveBase($tenantId)."/drives/{$driveId}/items/{$itemId}/content";
        $this->fetchContent($url, $this->acquireToken($tenantId), $destinationPath, self::DOWNLOAD_MAX_BYTES);
    }

    // ---- Delegated (on-behalf-of) calls ----
    //
    // These take the user's OBO token and NEVER fall back to the app-only
    // token: a 401/403 means the user may not see the item, and the call
    // fails. There is no retry with other credentials.

    /** Delegated GET. Throws GraphRequestException (code = HTTP status). */
    public function getAsUser(int $tenantId, string $delegatedToken, string $path): array
    {
        if ('' === $delegatedToken) {
            throw new GraphRequestException('Delegated call without a delegated token', 401);
        }
        $resp = HttpClientService::get(
            $this->resolveBase($tenantId).$this->ensureLeadingSlash($path),
            ['Authorization' => 'Bearer '.$delegatedToken, 'Accept' => 'application/json'],
            ['timeout' => 30, 'followRedirects' => false],
        );
        if ($resp['status'] < 200 || $resp['status'] >= 300) {
            throw new GraphRequestException('Graph delegated GET failed: HTTP '.$resp['status'], (int) $resp['status']);
        }
        $decoded = json_decode((string) $resp['body'], true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Delegated download of a driveItem, so SharePoint permissions apply.
     *
     * @return int bytes written
     */
    public function downloadDriveItemAsUser(int $tenantId, string $delegatedToken, string $driveId, string $itemId, string $destinationPath, int $maxBytes = self::DOWNLOAD_MAX_BYTES): int
    {
        if ('' === $delegatedToken) {
            throw new GraphRequestException('Delegated call without a delegated token', 401);
        }
        $url = $this->resolveBase($tenantId)."/drives/{$driveId}/items/{$itemId}/content";

        return $this->fetchContent($url, $delegatedToken, $destinationPath, min($maxBytes, self::DOWNLOAD_MAX_BYTES));
    }

    /**
     * Read listItem.fields for a driveItem with the APP-ONLY token (background
     * ingest). User requests use getAsUser() instead. Phase 2 reads
     * _ComplianceTag from here.
     *
     * @return array<string, mixed> Decoded listItem.fields object.
     */
    public function getListItemFields(int $tenantId, string $siteId, string $driveId, string $itemId): array
    {
        // Graph: GET /sites/{site}/drives/{drive}/items/{item}/listItem?$expand=fields
        $resp = $this->get(
            $tenantId,
            "/sites/{$siteId}/drives/{$driveId}/items/{$itemId}/listItem?\$expand=fields",
        );
        return is_array($resp['fields'] ?? null) ? $resp['fields'] : [];
    }

    // ---- private ----

    /**
     * @return array Decoded JSON response (or empty array for 204/no-body).
     */
    private function request(int $tenantId, string $method, string $path, ?array $body, array $headers, bool $expectJson = true): array
    {
        // App-only path. A caller-supplied Authorization header (for example a
        // user's OBO token) must not ride here: the 401 retry below would
        // replace it with the app token. Delegated calls use getAsUser().
        foreach (array_keys($headers) as $name) {
            if (0 === strcasecmp((string) $name, 'Authorization')) {
                throw new \LogicException('Authorization override is not allowed on app-only Graph calls; use getAsUser().');
            }
        }
        $token = $this->acquireToken($tenantId);
        $url = $this->resolveBase($tenantId) . $this->ensureLeadingSlash($path);

        $finalHeaders = array_merge([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
        ], $headers);

        $bodyString = null;
        if ($body !== null) {
            $bodyString = json_encode($body, JSON_UNESCAPED_SLASHES);
            $finalHeaders['Content-Type'] = 'application/json';
        }

        $resp = HttpClientService::request(
            $method,
            $url,
            $bodyString,
            $finalHeaders,
            ['timeout' => 30, 'followRedirects' => false],
        );

        if ($resp['status'] === 401) {
            // Token may have just expired between cache read and call; invalidate and retry once.
            $this->cache->invalidate($tenantId);
            $token = $this->acquireToken($tenantId);
            $finalHeaders['Authorization'] = 'Bearer ' . $token;
            $resp = HttpClientService::request($method, $url, $bodyString, $finalHeaders, ['timeout' => 30, 'followRedirects' => false]);
        }

        if ($resp['status'] < 200 || $resp['status'] >= 300) {
            throw new GraphRequestException(
                "Graph {$method} {$path} failed: HTTP {$resp['status']} ".substr((string) $resp['body'], 0, 1000),
                (int) $resp['status'],
            );
        }

        if (!$expectJson || $resp['body'] === '') {
            return [];
        }

        $decoded = json_decode($resp['body'], true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * GET a Graph /content URL and write the body to $destinationPath.
     *
     * Redirects are NOT followed by the HTTP client (it would resend the
     * Authorization header to the new host). Graph answers /content with a
     * 302 to a pre-authenticated download URL; that one hop is followed here,
     * to an allow-listed https host, with no Authorization header.
     *
     * @return int bytes written
     */
    private function fetchContent(string $url, string $bearer, string $destinationPath, int $maxBytes): int
    {
        $options = ['timeout' => 120, 'maxSize' => $maxBytes, 'followRedirects' => false];
        $resp = HttpClientService::get($url, ['Authorization' => 'Bearer '.$bearer], $options);

        if (in_array((int) $resp['status'], [301, 302, 303, 307, 308], true)) {
            $location = '';
            foreach ((array) ($resp['headers'] ?? []) as $name => $value) {
                if (0 === strcasecmp((string) $name, 'Location')) {
                    $location = trim((string) $value);
                }
            }
            $this->assertDownloadHost($location);
            $resp = HttpClientService::get($location, [], $options);
        }

        if (!empty($resp['error']) || $resp['status'] < 200 || $resp['status'] >= 300) {
            throw new GraphRequestException('Graph download failed: HTTP '.(int) $resp['status'].(!empty($resp['error']) ? ' ('.$resp['error'].')' : ''), (int) $resp['status']);
        }
        if (strlen((string) $resp['body']) > $maxBytes) {
            throw new GraphRequestException('Graph download exceeds the size limit', 413);
        }

        $dir = dirname($destinationPath);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create download folder');
        }
        $written = file_put_contents($destinationPath, $resp['body'], LOCK_EX);
        if (false === $written) {
            throw new \RuntimeException('Cannot write the downloaded file');
        }

        return $written;
    }

    private function assertDownloadHost(string $location): void
    {
        $parts = parse_url($location);
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ('https' !== strtolower((string) ($parts['scheme'] ?? '')) || '' === $host || isset($parts['user']) || isset($parts['port'])) {
            throw new GraphRequestException('Graph download redirect refused (not a plain https URL)', 502);
        }
        foreach (self::DOWNLOAD_HOST_SUFFIXES as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return;
            }
        }

        throw new GraphRequestException('Graph download redirect refused (host not allowed)', 502);
    }

    private function resolveBase(int $tenantId): string
    {
        $tenant = $this->tenants->find($tenantId);
        $base = (string) ($tenant->graph_endpoint ?? 'https://graph.microsoft.com/v1.0');
        return rtrim($base, '/');
    }

    private function ensureLeadingSlash(string $path): string
    {
        return str_starts_with($path, '/') ? $path : '/' . $path;
    }
}
