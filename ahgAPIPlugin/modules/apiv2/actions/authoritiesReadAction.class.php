<?php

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
            return $this->error(404, 'Not Found', 'Authority not found');
        }

        return $this->success($result);
    }
}
