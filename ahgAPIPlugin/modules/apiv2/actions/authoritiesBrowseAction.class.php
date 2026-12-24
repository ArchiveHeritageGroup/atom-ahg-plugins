<?php

require_once sfConfig::get('sf_plugins_dir').'/ahgAPIPlugin/lib/ApiOpenRic.php';

require_once sfConfig::get('sf_plugins_dir').'/ahgAPIPlugin/lib/ApiCallLog.php';

use AtomFramework\Http\Controllers\AhgApiController;

class apiv2AuthoritiesBrowseAction extends AhgApiController
{
    public function GET($request)
    {
        if (!$this->hasScope('read')) {
            return $this->error(403, 'Forbidden', 'Read scope required');
        }

        $params = [
            'limit' => $request->getParameter('limit', 10),
            'skip' => $request->getParameter('skip', 0),
            'entity_type' => $request->getParameter('entity_type'),
            'search' => (string) $request->getParameter('search', ''),
        ];

        $result = $this->repository->getAuthorities($params);

        ApiCallLog::record($this->apiKeyInfo, 'authorities', null, count($result['results'] ?? []));

        if (ApiOpenRic::wanted($request)) {
            return ApiOpenRic::respond($this, ApiOpenRic::agentList(
                (array) $result['results'],
                (int) $result['total'],
                (int) $result['limit'],
                (int) $result['skip'],
                ApiOpenRic::base($request)
            ));
        }

        return $this->success($result);
    }
}
