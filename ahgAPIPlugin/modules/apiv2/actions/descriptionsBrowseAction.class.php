<?php

require_once sfConfig::get('sf_plugins_dir').'/ahgAPIPlugin/lib/ApiVisibility.php';
require_once sfConfig::get('sf_plugins_dir').'/ahgAPIPlugin/lib/ApiOpenRic.php';
require_once sfConfig::get('sf_plugins_dir').'/ahgAPIPlugin/lib/ApiCallLog.php';

use AtomFramework\Http\Controllers\AhgApiController;
class apiv2DescriptionsBrowseAction extends AhgApiController
{
    public function GET($request)
    {
        if (!$this->hasScope('read')) {
            return $this->error(403, 'Forbidden', 'Read scope required');
        }

        $params = [
            'limit' => $request->getParameter('limit', 10),
            'skip' => $request->getParameter('skip', 0),
            'sort' => $request->getParameter('sort', 'updated'),
            'sort_direction' => $request->getParameter('sort_direction', 'desc'),
            'repository' => $request->getParameter('repository'),
            'level' => $request->getParameter('level'),
            'parent' => $request->getParameter('parent'),
            'visibility' => fn ($query) => ApiVisibility::applyToQuery($query, $this->getUser()),
        ];

        // The children of a record this caller may not see are not listed either:
        // a hidden parent answers like an unknown one, with an empty list.
        $parent = (string) ($params['parent'] ?? '');
        if ('' !== $parent && !$this->parentVisible($parent)) {
            $params['parent'] = '0';
            $params['visibility'] = fn ($query) => $query->whereRaw('1 = 0');
        }

        $result = $this->repository->getDescriptions($params);

        // #130 refinement 2 - redact the list layer too (title is the redactable
        // field exposed here), using the same authority as the web view and the
        // read action. Both service files must be required; the namespace is not
        // autoloaded here.
        $dir = sfConfig::get('sf_plugins_dir') . '/ahgPrivacyPlugin/lib/Service/';
        require_once $dir . 'RedactionAccess.php';
        require_once $dir . 'PrivacyRedactionService.php';

        if (!\ahgPrivacyPlugin\Service\RedactionAccess::apiMaySeeUnredacted($this->getUser(), $this->hasScope('admin'))
            && !empty($result['results'])) {
            $svc = new \ahgPrivacyPlugin\Service\PrivacyRedactionService();
            foreach ($result['results'] as $k => $item) {
                $result['results'][$k] = $svc->redactPayload((array) $item);
            }
        }

        ApiCallLog::record($this->apiKeyInfo, 'descriptions', '' !== $parent ? 'parent:'.$parent : null, count($result['results'] ?? []));

        if (ApiOpenRic::wanted($request)) {
            return ApiOpenRic::respond($this, ApiOpenRic::recordList(
                (array) $result['results'], (int) $result['total'], (int) $result['limit'], (int) $result['skip'], ApiOpenRic::base($request)
            ));
        }

        return $this->success($result);
    }

    private function parentVisible(string $parent): bool
    {
        if (ctype_digit($parent)) {
            $slug = \Illuminate\Database\Capsule\Manager::table('slug')->where('object_id', (int) $parent)->value('slug');

            return $slug && ApiVisibility::canSeeSlug((string) $slug, $this->getUser());
        }

        return ApiVisibility::canSeeSlug($parent, $this->getUser());
    }
}
