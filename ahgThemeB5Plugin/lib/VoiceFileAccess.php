<?php

/**
 * May the current user see a file well enough to have it described or read out?
 * Same rule as the media viewer: the record must be readable, the file must not be
 * withheld (classification, donor, embargo, ICIP, ODRL), and PREMIS rights apply.
 */
class VoiceFileAccess
{
    public static function allowed(int $digitalObjectId): bool
    {
        try {
            $file = QubitDigitalObject::getById($digitalObjectId);
            $owner = $file ? $file->object : null;
            for ($i = 0; $file && !$owner && $file->parentId && $i < 5; ++$i) {
                $file = QubitDigitalObject::getById((int) $file->parentId);
                $owner = $file ? $file->object : null;
            }
            if (!$owner instanceof QubitInformationObject || !QubitAcl::check($owner, 'read')) {
                return false;
            }

            // Images are described from the reference copy; text, audio, video and 3D from the master.
            $image = QubitTerm::IMAGE_ID === (int) $file->mediaTypeId;
            $action = $image ? 'readReference' : 'readMaster';
            if ($image && !QubitAcl::check($owner, 'readReference')) {
                return false;
            }
            if (!QubitGrantedRight::checkPremis($owner->id, $action)) {
                return false;
            }

            $user = sfContext::getInstance()->getUser();
            if ($user->isAdministrator()) {
                return true;
            }
            $userId = (int) $user->getAttribute('user_id');
            $filter = \AtomExtensions\Services\Search\SearchAccessFilterService::getInstance();
            if (in_array((int) $owner->id, $filter->getRestrictedObjectIds($userId ?: null), true)) {
                return false;
            }

            return !$filter->isFileEmbargoed((int) $owner->id, $image ? QubitTerm::REFERENCE_ID : QubitTerm::MASTER_ID, $userId ?: null)
                || QubitAcl::check($owner, 'update');
        } catch (\Throwable $e) {
            // Fail closed: if the check cannot run, the file is withheld.
            error_log('voice.access.check_failed: '.$e->getMessage());

            return false;
        }
    }
}
