<?php

use AtomFramework\Http\Controllers\AhgController;
require_once dirname(__FILE__, 4).'/lib/Services/CartService.php';

use AtomAhgPlugins\ahgCartPlugin\Services\CartService;

/**
 * Clear Cart Action
 *
 * @author Johan Pieterse <johan@theahg.co.za>
 */
class cartClearAction extends AhgController
{
    public function execute($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect(['module' => 'user', 'action' => 'login']);
            return;
        }

        if (!$request->isMethod('post')) {
            $this->redirect(['module' => 'cart', 'action' => 'browse']);
            return;
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $service = new CartService();

        $removed = $service->clearAll($userId);

        $this->getUser()->setFlash('notice', $removed > 0 ? 'Cart cleared.' : 'Your cart is already empty.');
        $this->redirect(['module' => 'cart', 'action' => 'browse']);
    }
}
