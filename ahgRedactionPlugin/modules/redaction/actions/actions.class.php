<?php

use AtomFramework\Http\Controllers\AhgController;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Visual redaction editor.
 *
 * Ported from ahgPrivacyPlugin's privacyAdmin module, keeping only the manual
 * path: the NER-driven region suggestions, the PII scanner and the privacy
 * dashboard are not part of this plugin.
 */
class redactionActions extends AhgController
{
    protected function service(): \AhgRedactionPlugin\Service\VisualRedactionService
    {
        require_once sfConfig::get('sf_plugins_dir').'/ahgRedactionPlugin/lib/Service/VisualRedactionService.php';

        return new \AhgRedactionPlugin\Service\VisualRedactionService();
    }

    /**
     * Every mutating action is a POST carrying a CSRF token.
     *
     * The originals accepted a bare POST with no token, so any page on any site
     * could delete another institution's redactions with a form submission. They
     * also answered a plain JSON error on the wrong method rather than refusing.
     */
    protected function guardWrite($request): ?string
    {
        if (!$request->isMethod('post')) {
            return 'POST method required';
        }

        if (!class_exists('\AtomFramework\Services\CsrfService')) {
            return null;
        }

        $token = $request->getParameter(\AtomFramework\Services\CsrfService::FIELD_NAME)
            ?: $request->getHttpHeader(\AtomFramework\Services\CsrfService::HEADER_NAME);

        return \AtomFramework\Services\CsrfService::validateToken((string) $token)
            ? null
            : 'CSRF token validation failed';
    }

    /**
     * Whether the current user may work on this record's redactions.
     *
     * security.yml lets in editors and administrators, but that is a role, not
     * a right over this record: an editor limited to one repository, or one
     * without the clearance for a classified file, could open any record's
     * unredacted document by changing the id. Now the user needs AtoM's
     * "update" on the record, must be able to read it under the same rules as
     * every other AHG output (drafts, classification, donor restriction,
     * embargo), and, for anything that reads the file itself (the editor, apply,
     * download), must be allowed the master file. Fails closed.
     */
    protected function mayRedact(int $objectId, bool $needsFile = true): bool
    {
        try {
            if ($objectId <= 1 || !class_exists('\AtomExtensions\Services\RecordAccess')) {
                return false;
            }

            $resource = QubitInformationObject::getById($objectId);
            if (null === $resource || !QubitAcl::check($resource, 'update')) {
                return false;
            }

            if (!\AtomExtensions\Services\RecordAccess::canReadRecord($objectId)) {
                return false;
            }

            if (!$needsFile) {
                return true;
            }

            $master = DB::table('digital_object')->where('object_id', $objectId)->whereNull('parent_id')->value('id');

            return $master && \AtomExtensions\Services\RecordAccess::canReadFile((int) $master);
        } catch (\Throwable $e) {
            error_log('redaction.access_check_failed: '.$e->getMessage());

            return false;
        }
    }

    protected function denied(): string
    {
        $this->getResponse()->setStatusCode(403);

        return $this->json(['success' => false, 'error' => 'You do not have permission to redact this record.']);
    }

    /**
     * Document info for the browser: never the server path of the master.
     */
    protected function publicDocInfo(?array $info, int $objectId): ?array
    {
        if (!$info) {
            return null;
        }
        unset($info['path']);
        $info['url'] = $this->displayUrl($objectId);

        return $info;
    }

    protected function json(array $payload): string
    {
        $this->getResponse()->setContentType('application/json');

        return $this->renderText(json_encode($payload));
    }

    /**
     * The editor page.
     */
    public function executeEditor($request)
    {
        $objectId = (int) $request->getParameter('id');

        if (!$objectId) {
            $this->forward404('Object id required');

            return;
        }

        $this->object = QubitInformationObject::getById($objectId);

        if (!$this->object) {
            $this->forward404('Record not found');

            return;
        }

        if (!$this->mayRedact($objectId)) {
            $this->getResponse()->setStatusCode(403);
            $this->forward('admin', 'secure');

            return;
        }

        $service = $this->service();
        $this->docInfo = $this->publicDocInfo($service->getDocumentInfo($objectId), $objectId);
        $this->hasRedactedCopy = null !== $service->getCachedRedaction($objectId);

        $this->regions = $service->getRegionsForObject($objectId);
        $this->csrfToken = class_exists('\AtomFramework\Services\CsrfService')
            ? \AtomFramework\Services\CsrfService::generateToken()
            : '';
    }

    /**
     * Regions for an object, optionally for one page.
     */
    public function executeGetRegions($request)
    {
        $objectId = (int) $request->getParameter('id');

        if (!$objectId) {
            return $this->json(['success' => false, 'error' => 'Object id required']);
        }

        if (!$this->mayRedact($objectId, false)) {
            return $this->denied();
        }

        try {
            $page = $request->getParameter('page');
            $regions = $this->service()->getRegionsForObject($objectId, $page ? (int) $page : null);

            return $this->json([
                'success' => true,
                'regions' => $this->decodeCoordinates($regions),
                'count' => $regions->count(),
            ]);
        } catch (\Exception $e) {
            return $this->json(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Save the regions drawn on one page.
     */
    public function executeSave($request)
    {
        if (null !== $error = $this->guardWrite($request)) {
            return $this->json(['success' => false, 'error' => $error]);
        }

        // The annotator posts a JSON body, so the regions are not request parameters.
        $data = json_decode((string) file_get_contents('php://input'), true);

        if (!is_array($data)) {
            return $this->json(['success' => false, 'error' => 'Invalid JSON data']);
        }

        $objectId = (int) ($data['object_id'] ?? 0);
        $page = (int) ($data['page'] ?? 1);

        if (!$objectId) {
            return $this->json(['success' => false, 'error' => 'Object id required']);
        }

        if (!$this->mayRedact($objectId)) {
            return $this->denied();
        }

        if (!is_array($data['regions'] ?? [])) {
            return $this->json(['success' => false, 'error' => 'Regions must be a list']);
        }

        try {
            $service = $this->service();
            $info = $service->getDocumentInfo($objectId);
            if (!$info) {
                return $this->json(['success' => false, 'error' => 'No digital object for this record']);
            }

            // Every region, on every page: the editor posts the whole set and
            // gets the whole set back.
            $saved = $service->batchSaveRegions($objectId, $page, $data['regions'] ?? [], $this->userId(), (int) $info['page_count']);
            $regions = $service->getRegionsForObject($objectId);

            return $this->json([
                'success' => true,
                'message' => 'Regions saved',
                'saved_count' => count($saved),
                'regions' => $this->decodeCoordinates($regions),
            ]);
        } catch (\Exception $e) {
            return $this->json(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Remove one region.
     */
    public function executeDelete($request)
    {
        if (null !== $error = $this->guardWrite($request)) {
            return $this->json(['success' => false, 'error' => $error]);
        }

        $regionId = (int) $request->getParameter('region_id');

        if (!$regionId) {
            return $this->json(['success' => false, 'error' => 'Region id required']);
        }

        $region = $this->service()->getRegion($regionId);
        if (!$region || !$this->mayRedact((int) $region->object_id)) {
            return $this->denied();
        }

        try {
            $deleted = $this->service()->deleteRegion($regionId);

            return $this->json([
                'success' => $deleted,
                'message' => $deleted ? 'Region deleted' : 'Region not found',
            ]);
        } catch (\Exception $e) {
            return $this->json(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Burn the saved regions into a redacted copy.
     *
     * The original file is never touched - the output is written beside it and
     * recorded in redaction_cache, so removing a region and applying again gives
     * back what it covered.
     */
    public function executeApply($request)
    {
        if (null !== $error = $this->guardWrite($request)) {
            return $this->json(['success' => false, 'error' => $error]);
        }

        // The editor posts a JSON body here, exactly as it does when saving, so
        // there are no request parameters to read - getParameter() returned nothing
        // and every Apply answered 'Object id required'. Accept either, since the
        // guard already requires a POST with a token.
        $objectId = (int) $request->getParameter('object_id');

        if (!$objectId) {
            $body = json_decode((string) file_get_contents('php://input'), true);
            $objectId = (int) ($body['object_id'] ?? 0);
        }

        if (!$objectId) {
            return $this->json(['success' => false, 'error' => 'Object id required']);
        }

        if (!$this->mayRedact($objectId)) {
            return $this->denied();
        }

        try {
            $result = $this->service()->applyRedactions($objectId, $this->userId());

            // The server path of the copy is no business of the browser's; it
            // gets the download link instead.
            $hasCopy = !empty($result['redacted_path']);
            unset($result['redacted_path'], $result['output'], $result['input']);
            if ($hasCopy) {
                $result['download_url'] = sfContext::getInstance()->getRouting()->generate('redaction_download', ['id' => $objectId]);
            }

            return $this->json($result);
        } catch (\Exception $e) {
            return $this->json(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Document metadata the annotator needs before it can render: page count,
     * dimensions and the path to the file.
     */
    public function executeDocument($request)
    {
        $objectId = (int) $request->getParameter('id');

        if (!$objectId) {
            return $this->json(['success' => false, 'error' => 'Object id required']);
        }

        if (!$this->mayRedact($objectId)) {
            return $this->denied();
        }

        try {
            $info = $this->publicDocInfo($this->service()->getDocumentInfo($objectId), $objectId);

            if (!$info) {
                return $this->json(['success' => false, 'error' => 'No digital object for this record']);
            }

            return $this->json(['success' => true, 'document' => $info]);
        } catch (\Exception $e) {
            return $this->json(['success' => false, 'error' => $e->getMessage()]);
        }
    }


    /**
     * Download the redacted copy.
     *
     * Before this there was no way to get the copy at all: Apply wrote it into
     * the cache and answered with its server path. Only the generated copy is
     * served here, never the original, and only a file inside the plugin's own
     * cache directory, whatever the database row says.
     */
    public function executeDownload($request)
    {
        $objectId = (int) $request->getParameter('id');

        if (!$objectId || !$this->mayRedact($objectId)) {
            $this->getResponse()->setStatusCode(403);
            $this->forward('admin', 'secure');

            return;
        }

        $service = $this->service();
        $path = $service->getCachedRedaction($objectId);
        $root = realpath(sfConfig::get('sf_cache_dir').'/redacted');
        $real = $path ? realpath($path) : false;

        if (!$real || !$root || 0 !== strpos($real, $root.DIRECTORY_SEPARATOR) || !is_file($real)) {
            $this->forward404('No redacted copy has been generated for this record. Open the editor and choose Apply & Generate.');

            return;
        }

        $info = $service->getDocumentInfo($objectId);
        $name = 'redacted-'.preg_replace('/[^A-Za-z0-9._-]+/', '_', pathinfo((string) ($info['name'] ?? 'document'), PATHINFO_FILENAME))
            .'.'.strtolower(pathinfo($real, PATHINFO_EXTENSION));
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($real) ?: 'application/octet-stream';

        $response = $this->getResponse();
        $response->setContentType($mime);
        $response->setHttpHeader('Content-Disposition', 'attachment; filename="'.$name.'"');
        $response->setHttpHeader('Content-Length', (string) filesize($real));
        $response->setHttpHeader('X-Content-Type-Options', 'nosniff');
        $response->setHttpHeader('Cache-Control', 'private, no-store');

        return $this->renderText(file_get_contents($real));
    }

    /**
     * The image the editor draws on.
     *
     * The reference derivative, not the master. Masters under /uploads/r/ are no
     * longer served statically - they go through an ACL check and answer 404 to
     * anyone without readMaster - so pointing the canvas at one left the editor
     * with an empty pane. The reference copy is served normally and is what the
     * viewer should be handling anyway.
     *
     * It costs nothing in accuracy: regions are stored as 0-1 normalised
     * coordinates, so they are resolution independent, and applying them happens
     * server side against the master. Drawing on the reference also keeps the
     * master out of the browser entirely.
     *
     * Falls back to whatever digital object exists if there is no reference.
     */
    protected function displayUrl(int $objectId): ?string
    {
        $master = DB::table('digital_object')->where('object_id', $objectId)->first();

        if (!$master) {
            return null;
        }

        // usage 141 is the reference copy, 142 the thumbnail.
        $reference = DB::table('digital_object')
            ->where('parent_id', $master->id)
            ->where('usage_id', 141)
            ->first();

        $chosen = $reference ?: $master;

        return $chosen->path.$chosen->name;
    }

    /**
     * Coordinates are stored as JSON and are of no use to the annotator as a string.
     */
    protected function decodeCoordinates($regions): array
    {
        return $regions->map(static function ($region) {
            $region->coordinates = json_decode($region->coordinates, true);

            return $region;
        })->values()->toArray();
    }
}
