<?php

namespace AtomExtensions\SharePoint\Services;

use AtomExtensions\SharePoint\Repositories\SharePointTenantRepository;
use AtomFramework\Services\HttpClientService;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Database\Capsule\Manager as DB;

require_once __DIR__.'/SharePointSettings.php';

/**
 * GraphTokenValidatorService - validates inbound Entra ID (AAD) bearer tokens
 * for the SPFx push endpoints.
 *
 * Fails closed: any problem (unknown or disabled tenant, signing keys
 * unavailable, bad signature, expired, wrong issuer/audience/tenant, app-only
 * token, missing delegated scope, client app not allowed, missing oid) throws.
 * The exception message is for the server log; callers answer the client with
 * a generic 401.
 *
 * @phase 2.B / 3
 */
class GraphTokenValidatorService
{
    private const JWKS_TTL_SECONDS = 3600;
    private const JWKS_MIN_REFRESH_SECONDS = 300;
    private const GUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    /**
     * The first-party app SPFx uses to request tokens for a web API
     * ("SharePoint Online Client Extensibility Web Application Principal").
     * Override with setting sharepoint_push_allowed_client_ids.
     */
    private const DEFAULT_ALLOWED_CLIENT_IDS = '08e18876-6177-487e-b8b5-cf950c1e598c';

    public function __construct(
        private SharePointTenantRepository $tenants,
    ) {
    }

    /**
     * Validate an Authorization: Bearer value (without the "Bearer " prefix).
     *
     * @return array{oid:string, upn:?string, email:?string, name:?string, tid:string, scp:string, sub:string, _raw:string}
     *
     * @throws \RuntimeException on any validation failure
     */
    public function validate(string $bearerToken, int $expectedTenantId): array
    {
        if (!class_exists(JWT::class)) {
            throw new \RuntimeException('firebase/php-jwt is not available');
        }

        $tenant = $this->tenants->find($expectedTenantId);
        if (null === $tenant) {
            throw new \RuntimeException("Tenant {$expectedTenantId} not found");
        }
        if ('disabled' === (string) ($tenant->status ?? '')) {
            throw new \RuntimeException("Tenant {$expectedTenantId} is disabled");
        }
        $tenantGuid = strtolower((string) $tenant->tenant_id);
        if (!preg_match(self::GUID, $tenantGuid)) {
            throw new \RuntimeException("Tenant {$expectedTenantId} has no valid tenant GUID");
        }

        $decoded = $this->decode($bearerToken, $tenantGuid);

        // Expiry must be present (the library only checks it when present).
        if (!isset($decoded['exp']) || !is_numeric($decoded['exp'])) {
            throw new \RuntimeException('JWT has no exp claim');
        }

        $tid = strtolower((string) ($decoded['tid'] ?? ''));
        if ($tid !== $tenantGuid) {
            throw new \RuntimeException('JWT tenant id mismatch');
        }

        $version = (string) ($decoded['ver'] ?? '');
        $expectedIssuer = '1.0' === $version
            ? "https://sts.windows.net/{$tenantGuid}/"
            : "https://login.microsoftonline.com/{$tenantGuid}/v2.0";
        if (!in_array($version, ['1.0', '2.0'], true) || strtolower((string) ($decoded['iss'] ?? '')) !== $expectedIssuer) {
            throw new \RuntimeException('JWT issuer mismatch');
        }

        if (!$this->audienceMatches($decoded['aud'] ?? '', $this->expectedAudiences($tenant))) {
            throw new \RuntimeException('JWT audience mismatch');
        }

        // Delegated user tokens only. An application-permission token has no
        // scp (it carries roles) and idtyp=app; it may not use a user endpoint.
        $scp = trim((string) ($decoded['scp'] ?? ''));
        if ('' === $scp || 'app' === (string) ($decoded['idtyp'] ?? '')) {
            throw new \RuntimeException('JWT is not a delegated user token');
        }
        $required = SharePointSettings::get('sharepoint_push_required_scope', 'user_impersonation');
        if (!in_array($required, preg_split('/\s+/', $scp), true)) {
            throw new \RuntimeException('JWT lacks the required scope');
        }

        $clientApp = strtolower((string) ($decoded['azp'] ?? $decoded['appid'] ?? ''));
        $allowedClients = array_map('strtolower', SharePointSettings::list('sharepoint_push_allowed_client_ids', self::DEFAULT_ALLOWED_CLIENT_IDS));
        if ('' === $clientApp || !in_array($clientApp, $allowedClients, true)) {
            throw new \RuntimeException('JWT client application not allowed');
        }

        $oid = strtolower((string) ($decoded['oid'] ?? ''));
        if (!preg_match(self::GUID, $oid)) {
            throw new \RuntimeException('JWT missing oid claim - cannot identify user');
        }

        return [
            'oid' => $oid,
            'upn' => isset($decoded['upn']) ? (string) $decoded['upn'] : null,
            'email' => isset($decoded['email']) ? (string) $decoded['email'] : null,
            'name' => isset($decoded['name']) ? (string) $decoded['name'] : null,
            'tid' => $tid,
            'scp' => $scp,
            'sub' => (string) ($decoded['sub'] ?? ''),
            // Original token kept for the OBO exchange only; never logged or returned.
            '_raw' => $bearerToken,
        ];
    }

    /**
     * Verify signature (RS256 only), exp and nbf. A key id missing from a
     * cached key set refetches the set once (key rotation), but not more often
     * than every few minutes, so bad tokens cannot hammer the identity provider.
     */
    private function decode(string $token, string $tenantGuid): array
    {
        JWT::$leeway = 60;
        [$jwks, $fetchedAt] = $this->fetchJwks($tenantGuid, false);
        try {
            return (array) JWT::decode($token, JWK::parseKeySet($jwks, 'RS256'));
        } catch (\Throwable $e) {
            $kidProblem = false !== stripos($e->getMessage(), 'kid');
            if (!$kidProblem || (time() - $fetchedAt) < self::JWKS_MIN_REFRESH_SECONDS) {
                throw new \RuntimeException('JWT decode failed: '.$e->getMessage(), 0, $e);
            }
        }
        [$jwks] = $this->fetchJwks($tenantGuid, true);
        try {
            return (array) JWT::decode($token, JWK::parseKeySet($jwks, 'RS256'));
        } catch (\Throwable $e) {
            throw new \RuntimeException('JWT decode failed: '.$e->getMessage(), 0, $e);
        }
    }

    /** @return string[] */
    private function expectedAudiences(\stdClass $tenant): array
    {
        $override = SharePointSettings::get('expected_jwt_audience', '');
        if ('' !== $override) {
            return [$override];
        }
        $clientId = strtolower((string) $tenant->client_id);

        // v1 tokens carry the App ID URI, v2 tokens the client id; both name the same app.
        return ["api://{$clientId}", $clientId];
    }

    private function audienceMatches(mixed $audClaim, array $expected): bool
    {
        $expected = array_map('strtolower', $expected);
        foreach (is_array($audClaim) ? $audClaim : [$audClaim] as $aud) {
            if (in_array(strtolower((string) $aud), $expected, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Fetch (and cache in ahg_settings) the tenant's signing keys through the
     * framework HTTP client (SSRF guard, timeout, size cap, no redirects).
     *
     * @return array{0: array, 1: int} key set and the time it was fetched
     */
    private function fetchJwks(string $tenantGuid, bool $force): array
    {
        $cacheKey = "sharepoint_jwks_{$tenantGuid}";
        if (!$force) {
            $row = DB::table('ahg_settings')
                ->where('setting_group', 'sharepoint_runtime')
                ->where('setting_key', $cacheKey)
                ->value('setting_value');
            $cached = $row ? json_decode((string) $row, true) : null;
            if (is_array($cached) && !empty($cached['jwks']['keys']) && (time() - (int) ($cached['fetched_at'] ?? 0)) < self::JWKS_TTL_SECONDS) {
                return [$cached['jwks'], (int) $cached['fetched_at']];
            }
        }

        // $tenantGuid matched a GUID pattern in validate(), so the URL is fixed.
        $resp = HttpClientService::get(
            "https://login.microsoftonline.com/{$tenantGuid}/discovery/v2.0/keys",
            ['Accept' => 'application/json'],
            ['timeout' => 10, 'maxSize' => 1024 * 1024, 'followRedirects' => false],
        );
        if (200 !== (int) $resp['status']) {
            throw new \RuntimeException('Cannot fetch the signing keys: HTTP '.(int) $resp['status']);
        }
        $jwks = json_decode((string) $resp['body'], true);
        if (!is_array($jwks) || empty($jwks['keys']) || !is_array($jwks['keys'])) {
            throw new \RuntimeException('Signing key set malformed');
        }

        $now = time();
        DB::table('ahg_settings')->updateOrInsert(
            ['setting_group' => 'sharepoint_runtime', 'setting_key' => $cacheKey],
            ['setting_value' => json_encode(['fetched_at' => $now, 'jwks' => $jwks])],
        );

        return [$jwks, $now];
    }
}
