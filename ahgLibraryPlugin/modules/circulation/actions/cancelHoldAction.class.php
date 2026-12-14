<?php

use AtomFramework\Http\Controllers\AhgController;

/**
 * Cancel a hold from the patron page.
 */
class circulationCancelHoldAction extends AhgController
{
    public function execute($request)
    {
        $this->forward404Unless($request->isMethod('post'));

        require_once dirname(__FILE__, 4).'/lib/Service/HoldService.php';

        $id = (int) $request->getParameter('hold_id');
        $patronId = (int) $request->getParameter('patron_id');
        $this->forward404Unless($id && $patronId);

        $result = HoldService::getInstance()->cancelHold($id, $patronId);
        $this->getUser()->setFlash($result['success'] ? 'notice' : 'error', $result['success'] ? __('Hold cancelled.') : __($result['error']));

        $this->redirect(['module' => 'patron', 'action' => 'view', 'id' => $patronId]);
    }
}
