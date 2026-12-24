<?php

require_once sfConfig::get('sf_plugins_dir').'/ahgAPIPlugin/lib/ApiOpenRic.php';

require_once sfConfig::get('sf_plugins_dir').'/ahgAPIPlugin/lib/ApiCallLog.php';

use AtomExtensions\Helpers\CultureHelper;
use AtomFramework\Http\Controllers\AhgApiController;

class apiv2AuthoritiesReadAction extends AhgApiController
{
    public function GET($request)
    {
        if (!$this->hasScope('read')) {
            return $this->error(403, 'Forbidden', 'Read scope required');
        }

        $slug = (string) $request->getParameter('slug');
        $result = $this->repository->getAuthorityBySlug($slug);

        if (!$result) {
            // Held-back and unknown authorities answer the same way.
            ApiCallLog::record($this->apiKeyInfo, 'authority', $slug, 0, 404);

            return $this->error(404, 'Not Found', 'Authority not found');
        }

        ApiCallLog::record($this->apiKeyInfo, 'authority', $slug, 1);

        if (ApiOpenRic::wanted($request)) {
            return ApiOpenRic::respond($this, ApiOpenRic::agent($result, ApiOpenRic::base($request), CultureHelper::getCulture()));
        }

        return $this->success($result);
    }
}
