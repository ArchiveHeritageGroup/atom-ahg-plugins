<?php

use Illuminate\Database\Capsule\Manager as DB;

/**
 * IIIF Authentication Service
 *
 * Implements IIIF Authentication API 1.0 and 2.0 for access control.
 * Supports login, clickthrough, kiosk, and external authentication profiles.
 *
 * @see https://iiif.io/api/auth/1.0/
 * @see https://iiif.io/api/auth/2.0/
 */
class IiifAuthService
{
    public const PROFILE_LOGIN = 'login';
    public const PROFILE_CLICKTHROUGH = 'clickthrough';
    public const PROFILE_KIOSK = 'kiosk';
    public const PROFILE_EXTERNAL = 'external';
    public const TOKEN_COOKIE = 'iiif_auth_token';

    /**
     * Master grants: how a signed-in member of staff sees masters in the zoom
     * viewer. The image server never sees an AtoM session, so it can never ask
     * the ACL itself. When the manifest is built - inside the staff member's own
     * request, where readMaster is checked for real - a grant is set for that one
     * record: a cookie sent only to /iiif/2/, signed with the site's secret, valid
     * for GRANT_TTL seconds. cantaloupeCheck allows a master only with a valid
     * grant for its record. No secret, no grants: staff get the reference copy.
     */
    public const GRANT_COOKIE_PREFIX = 'iiif_mg_';
    public const GRANT_TTL = 900;

    // Auth API versions
    public const AUTH_VERSION_1 = '1.0';
    public const AUTH_VERSION_2 = '2.0';

    // Auth 2.0 access profiles
    public const ACCESS_ACTIVE = 'active';
    public const ACCESS_KIOSK = 'kiosk';
    public const ACCESS_EXTERNAL = 'external';

    protected string $baseUrl;

    public function __construct(?string $baseUrl = null)
    {
        $this->baseUrl = $baseUrl ?? sfConfig::get('app_iiif_base_url', $this->detectBaseUrl());
    }

    protected function detectBaseUrl(): string
    {
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        return $protocol . '://' . $host;
    }

    /**
     * Check if access is allowed for an object.
     */
    public function checkAccess(int $objectId, ?int $userId = null): array
    {
        $authResource = $this->getAuthResourceForObject($objectId);

        if (!$authResource) {
            return ['allowed' => true, 'degraded' => false, 'service' => null];
        }

        $service = $this->getAuthService($authResource->service_id);
        if (!$service || !$service->is_active) {
            return ['allowed' => true, 'degraded' => false, 'service' => null];
        }

        $token = $this->validateCurrentToken($service->id);

        if ($token) {
            $this->logAccess($objectId, $userId, $token->id, 'view');
            return [
                'allowed' => true,
                'degraded' => false,
                'service' => $this->formatServiceDescription($service),
            ];
        }

        $this->logAccess($objectId, $userId, null, 'token_deny', [
            'reason' => 'no_valid_token',
            'service' => $service->name,
        ]);

        return [
            'allowed' => false,
            'degraded' => (bool)$authResource->degraded_access,
            'degraded_width' => $authResource->degraded_width ?? 200,
            'service' => $this->formatServiceDescription($service),
        ];
    }

    protected function getAuthResourceForObject(int $objectId): ?object
    {
        $direct = DB::table('iiif_auth_resource')
            ->where('object_id', $objectId)
            ->first();

        if ($direct) {
            return $direct;
        }

        $repoId = DB::table('information_object')
            ->where('id', $objectId)
            ->value('repository_id');

        if ($repoId) {
            $repoAuth = DB::table('iiif_auth_repository')
                ->where('repository_id', $repoId)
                ->first();

            if ($repoAuth) {
                return (object)[
                    'object_id' => $objectId,
                    'service_id' => $repoAuth->service_id,
                    'degraded_access' => $repoAuth->degraded_access,
                    'degraded_width' => $repoAuth->degraded_width,
                ];
            }
        }

        $parentIds = $this->getAncestorIds($objectId);

        if (!empty($parentIds)) {
            $inherited = DB::table('iiif_auth_resource')
                ->whereIn('object_id', $parentIds)
                ->where('apply_to_children', 1)
                ->orderByRaw('FIELD(object_id, ' . implode(',', $parentIds) . ')')
                ->first();

            if ($inherited) {
                return $inherited;
            }
        }

        return null;
    }

    protected function getAncestorIds(int $objectId): array
    {
        $ancestors = [];
        $current = $objectId;

        for ($i = 0; $i < 20; $i++) {
            $parent = DB::table('information_object')
                ->where('id', $current)
                ->value('parent_id');

            if (!$parent || $parent === 1) {
                break;
            }

            $ancestors[] = $parent;
            $current = $parent;
        }

        return $ancestors;
    }

    /**
     * Request access token.
     */
    public function requestToken(string $serviceName, ?int $userId = null, ?string $messageId = null): array
    {
        $service = DB::table('iiif_auth_service')
            ->where('name', $serviceName)
            ->where('is_active', 1)
            ->first();

        if (!$service) {
            return $this->tokenError('invalidRequest', 'Unknown service', $messageId);
        }

        switch ($service->profile) {
            case self::PROFILE_CLICKTHROUGH:
                return $this->issueToken($service, $userId, $messageId);

            case self::PROFILE_KIOSK:
                if ($this->isKioskLocation()) {
                    return $this->issueToken($service, $userId, $messageId);
                }
                return $this->tokenError('missingCredentials', 'Access from authorized location required', $messageId);

            case self::PROFILE_LOGIN:
            case self::PROFILE_EXTERNAL:
                if (!$userId) {
                    return $this->tokenError('missingCredentials', 'Authentication required', $messageId);
                }
                if (!$this->userHasAccess($userId, $service->id)) {
                    return $this->tokenError('invalidCredentials', 'Access denied', $messageId);
                }
                return $this->issueToken($service, $userId, $messageId);

            default:
                return $this->tokenError('invalidRequest', 'Unknown auth profile', $messageId);
        }
    }

    protected function issueToken(object $service, ?int $userId, ?string $messageId): array
    {
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $ttl = $service->token_ttl ?? 3600;
        $expiresAt = date('Y-m-d H:i:s', time() + $ttl);

        DB::table('iiif_auth_token')->insert([
            'token_hash' => $tokenHash,
            'user_id' => $userId,
            'service_id' => $service->id,
            'session_id' => session_id() ?: null,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_agent' => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
            'expires_at' => $expiresAt,
        ]);

        $tokenId = DB::getPdo()->lastInsertId();
        $this->logAccess(null, $userId, (int)$tokenId, 'token_grant', ['service' => $service->name]);
        $this->setTokenCookie($token, $ttl);

        $response = ['accessToken' => $token, 'expiresIn' => $ttl];
        if ($messageId) {
            $response['messageId'] = $messageId;
        }
        return $response;
    }

    protected function tokenError(string $error, string $description, ?string $messageId): array
    {
        $response = ['error' => $error, 'description' => $description];
        if ($messageId) {
            $response['messageId'] = $messageId;
        }
        return $response;
    }

    public function validateCurrentToken(?int $serviceId = null): ?object
    {
        $token = $_COOKIE[self::TOKEN_COOKIE] ?? null;

        if (!$token && isset($_SERVER['HTTP_AUTHORIZATION'])) {
            if (preg_match('/Bearer\s+(.+)$/i', $_SERVER['HTTP_AUTHORIZATION'], $matches)) {
                $token = $matches[1];
            }
        }

        if (!$token) {
            return null;
        }

        $tokenHash = hash('sha256', $token);

        $query = DB::table('iiif_auth_token')
            ->where('token_hash', $tokenHash)
            ->where('is_revoked', 0)
            ->where('expires_at', '>', now());

        if ($serviceId) {
            $query->where('service_id', $serviceId);
        }

        $tokenRecord = $query->first();

        if ($tokenRecord) {
            DB::table('iiif_auth_token')
                ->where('id', $tokenRecord->id)
                ->update(['last_used_at' => now()]);
        }

        return $tokenRecord;
    }

    protected function setTokenCookie(string $token, int $ttl): void
    {
        $secure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

        setcookie(self::TOKEN_COOKIE, $token, [
            'expires' => time() + $ttl,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'None',
        ]);
    }

    public function logout(): bool
    {
        $token = $_COOKIE[self::TOKEN_COOKIE] ?? null;

        if ($token) {
            $tokenHash = hash('sha256', $token);

            $tokenRecord = DB::table('iiif_auth_token')
                ->where('token_hash', $tokenHash)
                ->first();

            if ($tokenRecord) {
                DB::table('iiif_auth_token')
                    ->where('id', $tokenRecord->id)
                    ->update(['is_revoked' => 1]);

                $this->logAccess(null, $tokenRecord->user_id, $tokenRecord->id, 'logout');
            }

            setcookie(self::TOKEN_COOKIE, '', time() - 3600, '/');
        }

        return true;
    }

    public function getServiceDescription(int $serviceId): ?array
    {
        $service = $this->getAuthService($serviceId);
        return $service ? $this->formatServiceDescription($service) : null;
    }

    protected function formatServiceDescription(object $service): array
    {
        $description = [
            '@context' => 'http://iiif.io/api/auth/1/context.json',
            '@id' => $this->baseUrl . '/iiif/auth/login/' . $service->name,
            'profile' => 'http://iiif.io/api/auth/1/' . $service->profile,
            'label' => $service->label,
            'header' => $service->failure_header,
            'description' => $service->description,
            'confirmLabel' => $service->confirm_label,
            'failureHeader' => $service->failure_header,
            'failureDescription' => $service->failure_description,
            'service' => [[
                '@id' => $this->baseUrl . '/iiif/auth/token/' . $service->name,
                'profile' => 'http://iiif.io/api/auth/1/token',
            ]],
        ];

        if ($service->profile === self::PROFILE_LOGIN || $service->profile === self::PROFILE_EXTERNAL) {
            $description['service'][] = [
                '@id' => $this->baseUrl . '/iiif/auth/logout/' . $service->name,
                'profile' => 'http://iiif.io/api/auth/1/logout',
                'label' => 'Logout',
            ];
        }

        return $description;
    }

    protected function getAuthService(int $serviceId): ?object
    {
        return DB::table('iiif_auth_service')->where('id', $serviceId)->first();
    }

    public function getAuthServiceByName(string $name): ?object
    {
        return DB::table('iiif_auth_service')
            ->where('name', $name)
            ->where('is_active', 1)
            ->first();
    }

    protected function userHasAccess(int $userId, int $serviceId): bool
    {
        $user = DB::table('user')
            ->where('id', $userId)
            ->where('active', 1)
            ->first();

        return (bool)$user;
    }

    protected function isKioskLocation(): bool
    {
        $clientIp = $_SERVER['REMOTE_ADDR'] ?? '';
        $kioskRanges = ['192.168.0.0/24', '10.0.0.0/8', '127.0.0.1'];

        foreach ($kioskRanges as $range) {
            if ($this->ipInRange($clientIp, $range)) {
                return true;
            }
        }

        return false;
    }

    protected function ipInRange(string $ip, string $range): bool
    {
        if (strpos($range, '/') === false) {
            return $ip === $range;
        }

        [$subnet, $bits] = explode('/', $range);
        $ip = ip2long($ip);
        $subnet = ip2long($subnet);
        $mask = -1 << (32 - (int)$bits);

        return ($ip & $mask) === ($subnet & $mask);
    }

    protected function logAccess(?int $objectId, ?int $userId, ?int $tokenId, string $action, ?array $details = null): void
    {
        try {
            DB::table('iiif_auth_access_log')->insert([
                'object_id' => $objectId,
                'user_id' => $userId,
                'token_id' => $tokenId,
                'action' => $action,
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                'user_agent' => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
                'details' => $details ? json_encode($details) : null,
            ]);
        } catch (\Exception $e) {
            error_log('IIIF Auth logging error: ' . $e->getMessage());
        }
    }

    public function setObjectAuth(int $objectId, string $serviceName, array $options = []): bool
    {
        $service = $this->getAuthServiceByName($serviceName);
        if (!$service) {
            return false;
        }

        DB::table('iiif_auth_resource')->updateOrInsert(
            ['object_id' => $objectId, 'service_id' => $service->id],
            [
                'apply_to_children' => $options['apply_to_children'] ?? true,
                'degraded_access' => $options['degraded_access'] ?? false,
                'degraded_width' => $options['degraded_width'] ?? 200,
                'notes' => $options['notes'] ?? null,
                'updated_at' => now(),
            ]
        );

        return true;
    }

    public function removeObjectAuth(int $objectId, ?string $serviceName = null): bool
    {
        $query = DB::table('iiif_auth_resource')->where('object_id', $objectId);

        if ($serviceName) {
            $service = $this->getAuthServiceByName($serviceName);
            if ($service) {
                $query->where('service_id', $service->id);
            }
        }

        return $query->delete() > 0;
    }

    public function cleanupExpiredTokens(): int
    {
        return DB::table('iiif_auth_token')
            ->where('expires_at', '<', now())
            ->orWhere(function ($q) {
                $q->where('is_revoked', 1)
                  ->where('expires_at', '<', date('Y-m-d H:i:s', strtotime('-7 days')));
            })
            ->delete();
    }

    /**
     * Get all auth services.
     */
    public function getAllServices(): array
    {
        return DB::table('iiif_auth_service')
            ->orderBy('name')
            ->get()
            ->toArray();
    }

    /**
     * Get protected resources.
     */
    public function getProtectedResources(int $limit = 50, int $offset = 0): array
    {
        return DB::table('iiif_auth_resource as ar')
            ->join('iiif_auth_service as s', 'ar.service_id', '=', 's.id')
            ->join('information_object as io', 'ar.object_id', '=', 'io.id')
            ->leftJoin('information_object_i18n as ioi', function ($join) {
                $join->on('io.id', '=', 'ioi.id')
                     ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->leftJoin('slug', 'io.id', '=', 'slug.object_id')
            ->select([
                'ar.*',
                's.name as service_name',
                's.profile as service_profile',
                'ioi.title',
                'slug.slug',
            ])
            ->orderBy('ar.created_at', 'desc')
            ->limit($limit)
            ->offset($offset)
            ->get()
            ->toArray();
    }

    // ========================================================================
    // Auth API 2.0 — Probe Service Pattern
    // ========================================================================

    /**
     * Probe access for Auth 2.0.
     * Returns an AuthProbeResult2 structure.
     *
     * @param int $objectId The information_object ID
     * @param string|null $bearerToken Bearer token from Authorization header
     * @return array AuthProbeResult2 structure
     */
    public function probeAccess(int $objectId, ?string $bearerToken = null): array
    {
        $authResource = $this->getAuthResourceForObject($objectId);

        // No auth configured — full access
        if (!$authResource) {
            return [
                'type' => 'AuthProbeResult2',
                'status' => 200,
            ];
        }

        $service = $this->getAuthService($authResource->service_id);
        if (!$service || !$service->is_active) {
            return [
                'type' => 'AuthProbeResult2',
                'status' => 200,
            ];
        }

        // Check bearer token
        $tokenRecord = null;
        if ($bearerToken) {
            $tokenHash = hash('sha256', $bearerToken);
            $tokenRecord = DB::table('iiif_auth_token')
                ->where('token_hash', $tokenHash)
                ->where('is_revoked', 0)
                ->where('expires_at', '>', now())
                ->where('service_id', $service->id)
                ->first();

            if ($tokenRecord) {
                DB::table('iiif_auth_token')
                    ->where('id', $tokenRecord->id)
                    ->update(['last_used_at' => now()]);
            }
        }

        // Also check cookie-based token (Auth 1.0 backward compat)
        if (!$tokenRecord) {
            $tokenRecord = $this->validateCurrentToken($service->id);
        }

        if ($tokenRecord) {
            $this->logAccess($objectId, $tokenRecord->user_id, (int) $tokenRecord->id, 'probe_ok');
            return [
                'type' => 'AuthProbeResult2',
                'status' => 200,
            ];
        }

        // Access denied — build probe error response
        $culture = \AtomExtensions\Helpers\CultureHelper::getCulture();
        $result = [
            'type' => 'AuthProbeResult2',
            'status' => 401,
        ];

        // Heading and note from service config
        if (!empty($service->heading)) {
            $result['heading'] = [$culture => [$service->heading]];
        }
        if (!empty($service->note)) {
            $result['note'] = [$culture => [$service->note]];
        }

        // Substitute resources for degraded access
        if ($authResource->degraded_access) {
            $substitutes = $this->buildSubstituteResources($objectId, (int) ($authResource->degraded_width ?: 200));
            if (!empty($substitutes)) {
                $result['substitute'] = $substitutes;
            }
        }

        $this->logAccess($objectId, null, null, 'probe_deny', ['service' => $service->name]);

        return $result;
    }

    /**
     * Issue an access token for Auth 2.0 (postMessage delivery, no cookie).
     *
     * @param object $service The auth service
     * @param int|null $userId Authenticated user ID
     * @param string|null $origin Request origin for CORS
     * @param string|null $messageId Client-generated message ID
     * @return array Token response for postMessage
     */
    public function issueAccessToken2(object $service, ?int $userId, ?string $origin = null, ?string $messageId = null): array
    {
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $ttl = $service->token_ttl ?? 3600;
        $expiresAt = date('Y-m-d H:i:s', time() + $ttl);

        DB::table('iiif_auth_token')->insert([
            'token_hash' => $tokenHash,
            'user_id' => $userId,
            'service_id' => $service->id,
            'session_id' => session_id() ?: null,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_agent' => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
            'expires_at' => $expiresAt,
        ]);

        $tokenId = DB::getPdo()->lastInsertId();
        $this->logAccess(null, $userId, (int) $tokenId, 'token2_grant', ['service' => $service->name]);

        // Auth 2.0: also set cookie for backward compat with Auth 1.0 clients
        $this->setTokenCookie($token, $ttl);

        $response = [
            'type' => 'AuthAccessToken2',
            'accessToken' => $token,
            'expiresIn' => $ttl,
        ];

        if ($messageId) {
            $response['messageId'] = $messageId;
        }

        return $response;
    }

    /**
     * Format Auth 2.0 service description for embedding in manifests.
     *
     * @param object $service The auth service (must have auth_version = '2.0')
     * @return array Auth 2.0 probe service description
     */
    public function formatServiceDescriptionV2(object $service): array
    {
        $culture = \AtomExtensions\Helpers\CultureHelper::getCulture();
        $accessProfile = $service->access_profile ?? $this->mapProfileToAccessProfile($service->profile);

        $accessService = [
            'id' => $this->baseUrl . '/iiif/auth/2/access/' . $service->name,
            'type' => 'AuthAccessService2',
            'profile' => $accessProfile,
            'label' => [$culture => [$service->label]],
            'service' => [
                [
                    'id' => $this->baseUrl . '/iiif/auth/2/token/' . $service->name,
                    'type' => 'AuthAccessTokenService2',
                ],
            ],
        ];

        // Heading and note for the access service
        if (!empty($service->heading)) {
            $accessService['heading'] = [$culture => [$service->heading]];
        }
        if (!empty($service->note)) {
            $accessService['note'] = [$culture => [$service->note]];
        }

        // Add logout for login/external profiles
        if ($service->profile === self::PROFILE_LOGIN || $service->profile === self::PROFILE_EXTERNAL) {
            $accessService['service'][] = [
                'id' => $this->baseUrl . '/iiif/auth/2/logout/' . $service->name,
                'type' => 'AuthLogoutService2',
                'label' => [$culture => ['Logout']],
            ];
        }

        // Probe service wraps the access service
        return [
            'id' => $this->baseUrl . '/iiif/auth/2/probe/' . $service->name,
            'type' => 'AuthProbeService2',
            'service' => [$accessService],
        ];
    }

    /**
     * Map Auth 1.0 profile to Auth 2.0 access profile.
     */
    public function mapProfileToAccessProfile(string $v1Profile): string
    {
        return match ($v1Profile) {
            self::PROFILE_KIOSK => self::ACCESS_KIOSK,
            self::PROFILE_EXTERNAL => self::ACCESS_EXTERNAL,
            default => self::ACCESS_ACTIVE,
        };
    }

    /**
     * Build substitute resource array for Auth 2.0 probe response (degraded access).
     *
     * @param int $objectId The information_object ID
     * @param int $maxWidth Max width for substitute images
     * @return array Array of substitute resource descriptions
     */
    public function buildSubstituteResources(int $objectId, int $maxWidth = 200): array
    {
        $digitalObjects = DB::table('digital_object')
            ->where('object_id', $objectId)
            ->select('id', 'name', 'path', 'mime_type')
            ->get();

        if ($digitalObjects->isEmpty()) {
            return [];
        }

        $substitutes = [];

        foreach ($digitalObjects as $do) {
            $imagePath = ltrim($do->path, '/');
            $cantaloupeId = str_replace('/', '_SL_', $imagePath) . $do->name;
            $imageUrl = $this->baseUrl . '/iiif/2/' . $cantaloupeId . '/full/' . $maxWidth . ',/0/default.jpg';

            $substitutes[] = [
                'id' => $imageUrl,
                'type' => 'Image',
                'format' => 'image/jpeg',
                'width' => $maxWidth,
            ];
        }

        return $substitutes;
    }

    /**
     * Get Auth 2.0 service for an object (if one exists).
     * Prefers v2.0 services over v1.0 if both are configured.
     */
    public function getAuth2ServiceForObject(int $objectId): ?object
    {
        $authResource = $this->getAuthResourceForObject($objectId);
        if (!$authResource) {
            return null;
        }

        $service = $this->getAuthService($authResource->service_id);
        if (!$service || !$service->is_active) {
            return null;
        }

        // If service is v2.0, return it directly
        if (($service->auth_version ?? '1.0') === self::AUTH_VERSION_2) {
            return $service;
        }

        // Try to find a v2.0 equivalent (same profile pattern)
        $v2Name = $service->name . '-v2';
        $v2Service = DB::table('iiif_auth_service')
            ->where('name', $v2Name)
            ->where('auth_version', self::AUTH_VERSION_2)
            ->where('is_active', 1)
            ->first();

        return $v2Service ?: $service;
    }

    /**
     * Cantaloupe authorization check (internal endpoint).
     * Called by delegates.rb to validate access.
     *
     * @param string $identifier Cantaloupe image identifier
     * @param string|null $cookie iiif_auth_token cookie value
     * @param string|null $bearer Bearer token from Authorization header
     * @return array {allowed: bool, max_scale?: float}
     */
    /** digital_object.usage_id for a master. Derivatives are 141 (reference) and 142 (thumbnail). */
    private const MASTER_USAGE_ID = 140;
    private const THUMBNAIL_USAGE_ID = 142;

    /**
     * Whether a reference or thumbnail copy of this record may be shown to the
     * public: the record is published, is not withheld by classification, donor
     * agreement, ICIP, ODRL or a full embargo (the same list the record page and
     * search use), and no active embargo covers this kind of copy. Thumbnails are
     * withheld by full and metadata-only embargoes; a reference copy by every
     * active embargo except a partial one (as EmbargoService defines the types).
     */
    private function derivativeIsPublic(int $objectId, int $usageId): bool
    {
        if ($objectId <= 0) {
            return false;
        }
        $published = DB::table('status')->where('object_id', $objectId)
            ->where('type_id', 158)->where('status_id', 160)->exists();
        if (!$published) {
            return false;
        }

        // ponytail: the restricted list is rebuilt per check; the delegate caches each
        // verdict (AUTH_CACHE_TTL), so tiles do not repeat it. Index it if it shows up.
        $restricted = \AtomExtensions\Services\Search\SearchAccessFilterService::getInstance()->getRestrictedObjectIds(null);
        if (in_array($objectId, array_map('intval', $restricted), true)) {
            return false;
        }

        if (DB::schema()->hasTable('rights_embargo')) {
            $today = date('Y-m-d');
            $types = DB::table('rights_embargo')->where('object_id', $objectId)->where('status', 'active')
                ->where(function ($q) use ($today) {
                    $q->whereNull('start_date')->orWhere('start_date', '<=', $today);
                })
                ->where(function ($q) use ($today) {
                    $q->whereNull('end_date')->orWhere('end_date', '>=', $today);
                })
                ->pluck('embargo_type')->all();
            foreach ($types as $type) {
                if (self::THUMBNAIL_USAGE_ID === $usageId ? in_array($type, ['full', 'metadata_only'], true) : 'partial' !== $type) {
                    return false;
                }
            }
        }

        return true;
    }

    private static function grantKey(): string
    {
        $secret = (string) (\sfConfig::get('app_iiif_grant_secret') ?: \sfConfig::get('sf_csrf_secret', ''));

        return strlen($secret) >= 16 ? hash('sha256', 'iiif-master-grant|'.$secret) : '';
    }

    private static function grantSignature(int $objectId, int $userId, int $expires, string $key): string
    {
        return hash_hmac('sha256', "{$objectId}|{$userId}|{$expires}", $key);
    }

    /** Set a master grant for one record, for the signed-in user (see GRANT_COOKIE_PREFIX). */
    public function issueMasterGrant(int $objectId, int $userId): bool
    {
        $key = self::grantKey();
        if ('' === $key || $objectId <= 0 || $userId <= 0) {
            return false;
        }
        $expires = time() + self::GRANT_TTL;
        setcookie(self::GRANT_COOKIE_PREFIX.$objectId, $userId.'.'.$expires.'.'.self::grantSignature($objectId, $userId, $expires, $key), [
            'expires' => $expires,
            'path' => '/iiif/2/',
            'secure' => isset($_SERVER['HTTPS']) && 'off' !== $_SERVER['HTTPS'],
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        return true;
    }

    /** Is one of these grant values a valid, unexpired grant for this record? */
    public static function masterGranted(int $objectId, array $grants): bool
    {
        $key = self::grantKey();
        if ('' === $key) {
            return false;
        }
        foreach ($grants as $grant) {
            if (!preg_match('/^(\d+)\.(\d+)\.([0-9a-f]{64})$/', trim((string) $grant), $m)) {
                continue;
            }
            [, $userId, $expires, $sig] = $m;
            if ((int) $expires > time() && hash_equals(self::grantSignature($objectId, (int) $userId, (int) $expires, $key), $sig)) {
                return true;
            }
        }

        return false;
    }

    public function cantaloupeCheck(string $identifier, ?string $cookie = null, ?string $bearer = null, array $grants = []): array
    {
        // Extract object_id from identifier path
        // Identifiers look like: uploads_SL_r_SL_REPO_SL_... but the tile URLs this
        // guards use percent-encoded slashes, and nginx hands the value through
        // still encoded. Normalise both, or the lookup finds nothing and the old
        // code fell through to 'unprotected, allow'.
        $decodedPath = rawurldecode($identifier);
        $decodedPath = str_replace('_SL_', '/', $decodedPath);
        $decodedPath = '/'.ltrim($decodedPath, '/');

        // Strip page suffix (;N) for multi-page TIFF
        $decodedPath = preg_replace('/;[0-9]+$/', '', $decodedPath);

        // Find digital object by path+name
        $parts = pathinfo($decodedPath);
        $dirPath = '/' . ltrim(($parts['dirname'] ?? '') . '/', '/');
        $fileName = $parts['basename'] ?? '';

        $digitalObject = DB::table('digital_object')
            ->where('path', $dirPath)
            ->where('name', $fileName)
            ->first(['id', 'object_id', 'parent_id', 'usage_id']);

        if (!$digitalObject) {
            // A file the catalogue does not know as a digital object: refused.
            // This used to answer 'allowed (unprotected)', so any file under
            // uploads/, or a path spelt slightly differently, was served.
            return ['allowed' => false, 'status' => 403, 'reason' => 'Not a known digital object.'];
        }

        // A reference or thumbnail copy has no object_id of its own; its record is
        // the one its master belongs to.
        $objectId = (int) ($digitalObject->object_id
            ?: DB::table('digital_object')->where('id', (int) $digitalObject->parent_id)->value('object_id'));

        // Masters are not served through the image server on the strength of
        // anything the image server itself can see.
        //
        // /uploads/r/ is routed through the application so readMaster applies, but
        // the tile server reads the same files off disk and knows nothing about
        // that, so the bytes a 404 refused on one path came back 200 on the other.
        //
        // This deliberately does not consult the ACL. Cantaloupe's delegate forwards
        // only iiif_auth_token and never the AtoM session, so a request arriving
        // here can never be recognised as a signed-in user: the ACL can only ever
        // answer as anonymous. On an instance whose ACL happens to permit anonymous
        // master access it answered 'allowed' and the leak stayed open - which is
        // exactly what happened on archaeology. A rule that depends on every
        // instance being configured correctly is not a rule.
        //
        // Derivatives (reference 141, thumbnail 142) are public by design and are
        // what a viewer should request. Staff download masters through /uploads/r/,
        // where the ACL genuinely applies and a session genuinely exists.
        if (self::MASTER_USAGE_ID === (int) $digitalObject->usage_id) {
            // The one exception: a signed master grant for this record, set when
            // a member of staff with readMaster opened its manifest (see
            // GRANT_COOKIE_PREFIX). It proves the ACL said yes in a real session.
            if (self::masterGranted((int) $objectId, $grants)) {
                return ['allowed' => true];
            }

            return [
                'allowed' => false,
                'status' => 403,
                'reason' => 'Masters are not served through the image server.',
            ];
        }

        // Reference and thumbnail copies are only as public as their record. Before
        // this the image server handed them out for drafts and embargoed records
        // to anyone (28 Nov 2026). A signed master grant for the record, which only
        // staff with readMaster receive, still opens them, so staff viewers work.
        if (!self::masterGranted($objectId, $grants) && !$this->derivativeIsPublic($objectId, (int) $digitalObject->usage_id)) {
            return [
                'allowed' => false,
                'status' => 403,
                'reason' => 'The record is not open to the public.',
            ];
        }

        $authResource = $this->getAuthResourceForObject((int) $objectId);
        if (!$authResource) {
            return ['allowed' => true];
        }

        $service = $this->getAuthService($authResource->service_id);
        if (!$service || !$service->is_active) {
            return ['allowed' => true];
        }

        // Check token (cookie or bearer)
        $token = $bearer ?: $cookie;
        if ($token) {
            $tokenHash = hash('sha256', $token);
            $tokenRecord = DB::table('iiif_auth_token')
                ->where('token_hash', $tokenHash)
                ->where('is_revoked', 0)
                ->where('expires_at', '>', now())
                ->where('service_id', $service->id)
                ->first();

            if ($tokenRecord) {
                return ['allowed' => true];
            }
        }

        // No valid token — check for degraded access
        if ($authResource->degraded_access) {
            $maxWidth = $authResource->degraded_width ?: 200;
            return [
                'allowed' => false,
                'degraded' => true,
                'max_scale' => $maxWidth,
            ];
        }

        return ['allowed' => false];
    }
}
