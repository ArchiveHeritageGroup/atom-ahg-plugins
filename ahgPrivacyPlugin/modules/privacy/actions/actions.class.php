<?php

use AtomFramework\Http\Controllers\AhgController;
class privacyActions extends AhgController
{
    protected function getService(): \ahgPrivacyPlugin\Service\PrivacyService
    {
        require_once $this->config('sf_plugins_dir') . '/ahgPrivacyPlugin/lib/Service/PrivacyService.php';
        return new \ahgPrivacyPlugin\Service\PrivacyService();
    }

    /**
     * Privacy Notice / Policy Page
     */
    public function executeIndex($request)
    {
        $service = $this->getService();
        $this->config = $service->getConfig('popia');
        $this->officers = $service->getOfficers('popia');
        $this->policyLinks = $service->getPolicyLinks($this->config);
        // The laws ticked "Enable this jurisdiction" in Privacy Settings (POPIA when none is)
        $this->laws = array_filter($service->getEnabledJurisdictions());
        $audit = \AhgCore\AhgCore::audit();
        $this->activityLogged = $audit && $audit->isEnabled();
    }

    /**
     * Privacy Dashboard (public-facing landing page)
     */
    public function executeDashboard($request)
    {
        // Same page as index
        $this->executeIndex($request);
        $this->setTemplate('index');
    }

    /**
     * Submit DSAR Request (public form)
     */
    public function executeDsarRequest($request)
    {
        // Bootstrap and require service
        require_once $this->config('sf_plugins_dir') . '/ahgPrivacyPlugin/lib/Service/PrivacyService.php';
        $this->requestTypes = \ahgPrivacyPlugin\Service\PrivacyService::getRequestTypes();

        if ($request->isMethod('post')) {
            $service = $this->getService();
            
            try {
                $id = $service->createDsar([
                    'jurisdiction' => 'popia',
                    'request_type' => $request->getParameter('request_type'),
                    'requestor_name' => $request->getParameter('requestor_name'),
                    'requestor_email' => $request->getParameter('requestor_email'),
                    'requestor_phone' => $request->getParameter('requestor_phone'),
                    'requestor_id_type' => $request->getParameter('requestor_id_type'),
                    'requestor_id_number' => $request->getParameter('requestor_id_number'),
                    'description' => $request->getParameter('description'),
                    'received_date' => date('Y-m-d')
                ]);

                $dsar = $service->getDsar($id);
                $this->getUser()->setFlash('success', 'Your request has been submitted. Reference: ' . $dsar->reference_number);
                // The confirmation page only says an email was sent when one was
                if ($service->emailDsarReceived($dsar)) {
                    $this->getUser()->setFlash('dsar_email', $dsar->requestor_email);
                }
                $this->getUser()->setAttribute('privacy_dsar_id', (int) $id);
                $this->redirect(['module' => 'privacy', 'action' => 'dsarConfirmation', 'id' => $id]);
            } catch (\Exception $e) {
                // redirect() sets the Location header then throws sfStopException;
                // catching it produced a phantom "Failed to submit request:" flash
                // shown alongside the success message on the confirmation page.
                if ($e instanceof \sfStopException) {
                    throw $e;
                }
                $this->getUser()->setFlash('error', 'Failed to submit request: ' . $e->getMessage());
            }
        }
    }

    /** A confirmation opens only in the browser session that sent the form. */
    private function onlyForSender(string $attribute, $request): void
    {
        $id = (int) $request->getParameter('id');
        if (!$id || $id !== (int) $this->getUser()->getAttribute($attribute)) {
            $this->forward404();
        }
    }

    /**
     * DSAR Confirmation page
     */
    public function executeDsarConfirmation($request)
    {
        $this->onlyForSender('privacy_dsar_id', $request);
        $service = $this->getService();
        $this->dsar = $service->getDsar($request->getParameter('id'));
        
        if (!$this->dsar) {
            $this->forward404();
        }
    }

    /**
     * Check DSAR Status (public)
     */
    public function executeDsarStatus($request)
    {
        $reference = $request->getParameter('reference');
        $email = $request->getParameter('email');

        if ($reference && $email) {
            $result = \Illuminate\Database\Capsule\Manager::table('privacy_dsar')
                ->where('reference_number', $reference)
                ->where('requestor_email', $email)
                ->first();

            if ($result) {
                $this->dsar = $result;
            } else {
                $this->getUser()->setFlash('error', 'No request found with that reference and email.');
            }
        }
    }

    /**
     * Lodge Privacy Complaint (public)
     */
    public function executeComplaint($request)
    {
        require_once $this->config('sf_plugins_dir') . '/ahgPrivacyPlugin/lib/Service/PrivacyService.php';

        $this->complaintTypes = [
            'unauthorized_access' => 'Unauthorized access to my personal information',
            'unauthorized_disclosure' => 'Unauthorized disclosure of my personal information',
            'inaccurate_data' => 'Inaccurate personal information held',
            'failure_to_respond' => 'Failure to respond to my access request',
            'excessive_collection' => 'Excessive collection of personal information',
            'unsolicited_marketing' => 'Unsolicited direct marketing',
            'security_breach' => 'Data security breach',
            'other' => 'Other privacy concern'
        ];

        if ($request->isMethod('post')) {
            try {
                $refNum = 'CMP-' . date('Ymd') . '-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
                
                $id = \Illuminate\Database\Capsule\Manager::table('privacy_complaint')->insertGetId([
                    'reference_number' => $refNum,
                    'jurisdiction' => $request->getParameter('jurisdiction', 'popia'),
                    'complainant_name' => $request->getParameter('complainant_name'),
                    'complainant_email' => $request->getParameter('complainant_email'),
                    'complainant_phone' => $request->getParameter('complainant_phone'),
                    'complaint_type' => $request->getParameter('complaint_type'),
                    'description' => $request->getParameter('description'),
                    'date_of_incident' => $request->getParameter('date_of_incident') ?: null,
                    'status' => 'received',
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s')
                ]);

                $this->getUser()->setFlash('success', 'Your complaint has been submitted. Reference: ' . $refNum);
                $this->getService()->emailComplaintReceived($refNum, $request->getParameter('jurisdiction', 'popia'), (string) $request->getParameter('complainant_email'));
                $this->getUser()->setAttribute('privacy_complaint_id', (int) $id);
                $this->redirect(['module' => 'privacy', 'action' => 'complaintConfirmation', 'id' => $id]);
            } catch (\Exception $e) {
                if ($e instanceof \sfStopException) {
                    throw $e;
                }
                $this->getUser()->setFlash('error', 'Failed to submit complaint: ' . $e->getMessage());
            }
        }
    }

    /**
     * Complaint Confirmation
     */
    public function executeComplaintConfirmation($request)
    {
        $this->onlyForSender('privacy_complaint_id', $request);

        $this->complaint = \Illuminate\Database\Capsule\Manager::table('privacy_complaint')
            ->where('id', $request->getParameter('id'))
            ->first();

        if (!$this->complaint) {
            $this->forward404();
        }
    }
}