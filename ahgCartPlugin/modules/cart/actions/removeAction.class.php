<?php

use AtomFramework\Http\Controllers\AhgController;
require_once dirname(__FILE__, 4).'/lib/Services/CartService.php';

use AtomAhgPlugins\ahgCartPlugin\Services\CartService;

/**
 * Remove from Cart Action
 *
 * @author Johan Pieterse <johan@theahg.co.za>
 */
class cartRemoveAction extends AhgController
{
    public function execute($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect(['module' => 'user', 'action' => 'login']);
            return;
        }

        $id = $request->getParameter('id');

        $userId = $this->getUser()->getAttribute('user_id');
        $service = new CartService();

        if ($service->removeItem((int) $id, $userId)) {
            $this->getUser()->setFlash('notice', 'Item removed from cart.');
        } else {
            $this->getUser()->setFlash('error', 'This item is not in your cart.');
        }

        // Not the referer: after a confirmation page that is this same address.
        $this->redirect(['module' => 'cart', 'action' => 'browse']);
    }
}
