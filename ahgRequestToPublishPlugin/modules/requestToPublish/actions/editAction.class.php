<?php

use AtomFramework\Http\Controllers\AhgController;
/**
 * Request to Publish Edit Action
 *
 * View and update publication request details.
 * Uses Laravel Query Builder via RequestToPublishService.
 *
 * @package    AtoM
 * @subpackage ahgRequestToPublishPlugin
 * @author     The Archive and Heritage Group
 */
class requestToPublishEditAction extends AhgController
{
    public function execute($request)
    {
        // Check authentication
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        // Check admin permission
        if (!$this->getUser()->hasCredential('administrator')) {
            $this->forward('admin', 'secure');
        }

        // Initialize service and repository
        require_once $this->config('sf_plugins_dir') . '/ahgRequestToPublishPlugin/lib/Repositories/RequestToPublishRepository.php';
        require_once $this->config('sf_plugins_dir') . '/ahgRequestToPublishPlugin/lib/Services/RequestToPublishService.php';
        
        $repository = new \ahgRequestToPublishPlugin\Repositories\RequestToPublishRepository();
        $service = new \ahgRequestToPublishPlugin\Services\RequestToPublishService();

        // Get request by slug
        $slug = $request->getParameter('slug');
        $this->resource = $repository->findBySlug($slug);

        if (!$this->resource) {
            $this->forward404();
        }

        // Get related information object
        $this->resource = $service->getRequestWithObject($this->resource->id);

        require_once $this->config('sf_plugins_dir') . '/ahgRequestToPublishPlugin/lib/Services/PublishRequestMailer.php';
        $mailer = \ahgRequestToPublishPlugin\Services\PublishRequestMailer::class;
        $this->emailsOn = $mailer::enabled();
        $this->together = 220 === (int) $this->resource->status_id ? $repository->pendingTogetherWith($this->resource) : [];

        // Handle form submission
        if ($request->isMethod('post')) {
            $action = $request->getParameter('action_type');
            $adminNotes = $request->getParameter('rtp_admin_notes');

            try {
                if (in_array($action, ['approve', 'reject'], true)) {
                    if (220 !== (int) $this->resource->status_id) {
                        throw new \RuntimeException('This request has already been decided.');
                    }

                    $ids = [(int) $this->resource->id];
                    if ($request->getParameter('whole_submission')) {
                        foreach ($this->together as $other) {
                            $ids[] = (int) $other->id;
                        }
                    }
                    foreach ($ids as $id) {
                        'approve' === $action ? $service->approveRequest($id, $adminNotes) : $service->rejectRequest($id, $adminNotes);
                    }

                    $done = (1 === count($ids) ? 'Request has been ' : count($ids).' requests have been ')
                        .('approve' === $action ? 'approved.' : 'rejected.');
                    if ($request->getParameter('email_requester')) {
                        $sent = $mailer::decided($ids, 'approve' === $action, (string) $request->getParameter('requester_message', ''));
                        $done .= $sent
                            ? ' The requester has been emailed.'
                            : ' The email to the requester could not be sent. Please contact them yourself.';
                    } else {
                        $done .= ' The requester has not been emailed.';
                    }
                    $this->getUser()->setFlash('notice', $done);
                } else {
                    // Just update admin notes
                    $repository->update($this->resource->id, ['rtp_admin_notes' => $adminNotes]);
                    $this->getUser()->setFlash('notice', 'Request has been updated.');
                }

                $this->redirect(['module' => 'requestToPublish', 'action' => 'browse']);
            } catch (\sfStopException $e) {
                // redirect() works by throwing this; let it through, or the catch below
                // reports a successful redirect as an empty "Error:".
                throw $e;
            } catch (\Exception $e) {
                $this->getUser()->setFlash('error', 'Error: ' . $e->getMessage());
            }

            // Reload resource after update
            $this->resource = $service->getRequestWithObject($this->resource->id);
        }

        // Repository reference for status helpers
        $this->repository = $repository;
    }
}
