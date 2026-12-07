<?php

namespace AtomExtensions\SharePoint\Services;

use AtomExtensions\SharePoint\Repositories\SharePointUserMappingRepository;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * SharePointUserMappingService - resolves AAD claims to an AtoM user.
 *
 * Only an existing mapping (Admin > SharePoint > User mappings) to an ACTIVE
 * AtoM user is accepted. Anything else returns null and the push is refused.
 *
 * Automatic user creation on first push (plan section 6.5.5) is NOT
 * implemented; the setting sharepoint_push_user_create_enabled is ignored
 * until it is, so an unmapped user is always refused rather than failing
 * half-way.
 *
 * @phase 2.B
 */
class SharePointUserMappingService
{
    public function __construct(
        private SharePointUserMappingRepository $mappings,
    ) {
    }

    /**
     * @param array $claims Output of GraphTokenValidatorService::validate()
     *
     * @return int|null AtoM user.id, or null if not mapped or not active
     */
    public function resolve(array $claims): ?int
    {
        $oid = (string) ($claims['oid'] ?? '');
        if ('' === $oid) {
            return null;
        }

        $mapping = $this->mappings->findByAadOid($oid);
        if (null === $mapping) {
            return null;
        }

        $userId = (int) $mapping->atom_user_id;
        $active = DB::table('user')->where('id', $userId)->value('active');
        if (null === $active || 1 !== (int) $active) {
            return null;
        }

        $this->mappings->touchLastSeen((int) $mapping->id);

        return $userId;
    }
}
