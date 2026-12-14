<?php

use AtomFramework\Http\Controllers\AhgController;

/**
 * Record full payment of a fine from the patron page.
 */
class circulationPayFineAction extends AhgController
{
    public function execute($request)
    {
        $this->forward404Unless($request->isMethod('post'));

        require_once dirname(__FILE__, 4).'/lib/Service/FineService.php';

        $id = (int) $request->getParameter('fine_id');
        $patronId = (int) $request->getParameter('patron_id');
        $this->forward404Unless($id && $patronId);

        $fine = $this->ownFine($id, $patronId);
        $remaining = (float) $fine->amount - (float) $fine->paid_amount;
        $result = FineService::getInstance()->recordPayment($id, $remaining);
        $this->getUser()->setFlash($result['success'] ? 'notice' : 'error', $result['success'] ? __('Payment of %1% recorded.', ['%1%' => number_format($result['paid'], 2)]) : __($result['error']));

        $this->redirect(['module' => 'patron', 'action' => 'view', 'id' => $patronId]);
    }

    /** The fine, only if it is open and belongs to this patron. */
    private function ownFine(int $id, int $patronId): object
    {
        $fine = \Illuminate\Database\Capsule\Manager::table('library_fine')
            ->where('id', $id)
            ->where('patron_id', $patronId)
            ->whereIn('status', ['outstanding', 'partial'])
            ->first();
        $this->forward404Unless($fine);

        return $fine;
    }
}
