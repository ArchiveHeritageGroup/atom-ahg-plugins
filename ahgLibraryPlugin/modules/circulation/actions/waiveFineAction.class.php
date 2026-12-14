<?php

use AtomFramework\Http\Controllers\AhgController;

/**
 * Waive a fine from the patron page.
 */
class circulationWaiveFineAction extends AhgController
{
    public function execute($request)
    {
        $this->forward404Unless($request->isMethod('post'));

        require_once dirname(__FILE__, 4).'/lib/Service/FineService.php';

        $id = (int) $request->getParameter('fine_id');
        $patronId = (int) $request->getParameter('patron_id');
        $this->forward404Unless($id && $patronId);

        $this->ownFine($id, $patronId);
        $by = (string) $this->getUser()->getAttribute('username', '');
        $done = FineService::getInstance()->waiveFine($id, $by ? 'by '.$by : null);
        $this->getUser()->setFlash($done ? 'notice' : 'error', $done ? __('Fine waived.') : __('This fine can no longer be waived.'));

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
