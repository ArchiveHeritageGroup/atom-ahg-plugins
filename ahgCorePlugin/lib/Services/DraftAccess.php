<?php

namespace AhgCore\Services;

/**
 * May the current user see draft (unpublished) descriptions? Web requests only: AtoM's QubitAcl
 * allows everything on the command line, so an export decides here before it starts a job.
 */
class DraftAccess
{
    /** True only for someone who may see every draft: no repository or description is excluded. */
    public static function seesAll(): bool
    {
        $user = \sfContext::getInstance()->getUser();
        if (!$user->isAuthenticated()) {
            return false;
        }
        $rules = \QubitAcl::getRepositoryAccess('viewDraft');
        if (1 !== count($rules) || \QubitAcl::GRANT != $rules[0]['access']) {
            return false;
        }
        foreach (\QubitAcl::getUserPermissionsByAction($user, 'QubitInformationObject', 'viewDraft') as $permission) {
            if (!$permission->grantDeny) {
                return false;
            }
        }

        return true;
    }

    /**
     * The ids this user may see: published ones, and drafts they hold viewDraft on.
     *
     * @param int[] $ids
     *
     * @return int[]
     */
    public static function visible(array $ids): array
    {
        if (!$ids || self::seesAll()) {
            return $ids;
        }
        $published = [];
        foreach (array_chunk($ids, 5000) as $chunk) {
            $published += \Illuminate\Database\Capsule\Manager::table('status')
                ->where('type_id', \QubitTerm::STATUS_TYPE_PUBLICATION_ID)
                ->where('status_id', \QubitTerm::PUBLICATION_STATUS_PUBLISHED_ID)
                ->whereIn('object_id', $chunk)->pluck('object_id', 'object_id')->all();
        }
        // Someone granted no draft at all needs no check per record.
        $user = \sfContext::getInstance()->getUser();
        $mayHaveSome = false;
        foreach ($user->isAuthenticated() ? \QubitAcl::getUserPermissionsByAction($user, 'QubitInformationObject', 'viewDraft') : [] as $permission) {
            $mayHaveSome = $mayHaveSome || $permission->grantDeny;
        }

        return array_values(array_filter($ids, static function ($id) use ($published, $mayHaveSome) {
            if (isset($published[$id])) {
                return true;
            }
            $record = $mayHaveSome ? \QubitInformationObject::getById($id) : null;

            return null !== $record && \QubitAcl::check($record, 'viewDraft');
        }));
    }
}
