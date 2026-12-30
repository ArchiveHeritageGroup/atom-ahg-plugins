<?php

use AtomFramework\Http\Controllers\AhgController;

class patronEditAction extends AhgController
{
    public function execute($request)
    {
        // Load framework
        require_once $this->config('sf_root_dir') . '/atom-framework/bootstrap.php';

        // Load PatronService
        require_once dirname(__FILE__, 4).'/lib/Service/PatronService.php';

        // Patron type options from ahg_dropdown.
        //
        // ahgCorePlugin is a declared hard dependency and is a core plugin that
        // cannot be disabled, so this should always resolve. Guarded anyway
        // because an unguarded require fails after headers are sent, and the
        // caller then gets HTTP 200 with an empty body - a white screen with
        // nothing in the log. An empty dropdown is recoverable; a blank page is
        // not diagnosable.
        $this->patronTypes = [];
        $taxonomyFile = dirname(__FILE__, 5).'/ahgCorePlugin/lib/Services/AhgTaxonomyService.php';

        if (file_exists($taxonomyFile)) {
            require_once $taxonomyFile;
            $taxonomyService = new \ahgCorePlugin\Services\AhgTaxonomyService();
            $this->patronTypes = $taxonomyService->getTermsAsChoices('patron_type');
        }

        $service = PatronService::getInstance();
        $id = (int) $request->getParameter('id');

        // Load existing patron if editing
        $this->patron = null;
        if ($id) {
            $this->patron = $service->find($id);
            if (!$this->patron) {
                $this->forward404();
            }
        }

        $this->linkedAccount = $this->patron ? $service->linkedUserName($this->patron->actor_id ? (int) $this->patron->actor_id : null) : null;

        // Handle POST
        if ($request->isMethod('post')) {
            $firstName = trim($request->getParameter('first_name', ''));
            $lastName = trim($request->getParameter('last_name', ''));

            // Validate required fields
            if (empty($firstName) || empty($lastName)) {
                $this->getUser()->setFlash('error', __('First name and last name are required.'));

                return sfView::SUCCESS;
            }

            // User account link: lets the patron see their loans under My library account.
            $account = trim((string) $request->getParameter('user_account', ''));
            $actorId = null;
            if ('' !== $account) {
                $actorId = $service->resolveUserAccount($account);
                if (null === $actorId) {
                    $this->getUser()->setFlash('error', __('There is no user account with the username or email "%1%".', ['%1%' => htmlspecialchars($account, ENT_QUOTES, 'UTF-8')]));

                    return sfView::SUCCESS;
                }
                $other = $service->findByUserId($actorId);
                if ($other && (int) $other->id !== $id) {
                    $this->getUser()->setFlash('error', __('That user account is already linked to patron %1%.', ['%1%' => htmlspecialchars($other->first_name.' '.$other->last_name, ENT_QUOTES, 'UTF-8')]));

                    return sfView::SUCCESS;
                }
            }

            $data = [
                'actor_id'          => $actorId,
                'first_name'        => $firstName,
                'last_name'         => $lastName,
                'email'             => $request->getParameter('email') ?: null,
                'phone'             => $request->getParameter('phone') ?: null,
                'id_number'         => $request->getParameter('id_number') ?: null,
                'address'           => $request->getParameter('address') ?: null,
                'patron_type'       => $request->getParameter('patron_type', 'general'),
                'max_checkouts'     => (int) $request->getParameter('max_checkouts', 5),
                'max_holds'         => (int) $request->getParameter('max_holds', 3),
                'membership_expiry' => $request->getParameter('membership_expiry')
                    ?: ($request->getParameter('expiry_date') ?: null),
                'notes'             => $request->getParameter('notes') ?: null,
            ];

            if ($this->patron) {
                $service->update($id, $data);
                $this->getUser()->setFlash('notice', __('Patron updated successfully.'));
                $this->redirect(['module' => 'patron', 'action' => 'view', 'id' => $id]);
            } else {
                $newId = $service->create($data);
                $this->getUser()->setFlash('notice', __('Patron created successfully.'));
                $this->redirect(['module' => 'patron', 'action' => 'view', 'id' => $newId]);
            }
        }
    }
}
