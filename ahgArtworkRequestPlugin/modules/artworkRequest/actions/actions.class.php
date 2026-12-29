<?php

use AhgArtworkRequest\Service\ArtworkRequestService as Requests;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Artwork placement requests.
 *
 * Five screens: ask for a work, see your own requests, review what has been
 * asked for, see what is currently out, and one JSON endpoint the request form
 * calls to report clashes as works are added.
 */
class artworkRequestActions extends sfActions
{
    /**
     * My requests.
     */
    public function executeIndex($request)
    {
        $userId = $this->getUser()->getAttribute('user_id');

        $this->requests = DB::table('artwork_request')
            ->where('requester_user_id', $userId)
            ->orderByDesc('created_at')
            ->get()
            ->all();

        $this->works = [];

        foreach ($this->requests as $r) {
            $this->works[$r->id] = Requests::objects($r->id);
        }
    }

    /**
     * Ask for one or more works.
     */
    /**
     * Ask for one or more works.
     *
     * Everything submitted is handed back to the template on a validation error.
     * It used to re-render blank: the message was accurate and the form beneath
     * it was empty, so somebody who missed one field lost their dates, their
     * placement and their justification. People do not retype a justification
     * carefully - they retype it badly, or they email the gallery instead, which
     * is the behaviour this plugin exists to replace.
     */
    public function executeRequest($request)
    {
        $this->conflicts = [];
        $this->errors = [];

        // Field values for the form. Populated from the submission on a failed
        // post, empty on a first visit, so the template binds the same way in
        // both cases and cannot render a stale value by accident.
        $this->values = array_fill_keys([
            'requested_from', 'requested_to', 'department', 'purpose', 'justification',
            'placement_building', 'placement_floor', 'placement_room',
            'placement_occupant', 'placement_notes',
        ], '');

        $this->works = [];

        if ($request->isMethod('post')) {
            foreach (array_keys($this->values) as $field) {
                $this->values[$field] = (string) $request->getParameter($field, '');
            }

            $objectIds = Requests::objectIdsFromRequest(
                (array) $request->getParameter('object_ids', []),
                $request->getParameter('object_ids_manual'),
                $refErrors
            );

            $this->works = Requests::worksByIds($objectIds);

            $from = $this->values['requested_from'];
            $to = $this->values['requested_to'];

            foreach ($refErrors as $refError) {
                $this->errors[] = $refError;
            }

            if (!$objectIds && !$refErrors) {
                $this->errors[] = 'Choose at least one work.';
            }

            foreach ($this->works as $w) {
                if (!$w->exists) {
                    $this->errors[] = sprintf('There is no record with id %d.', $w->id);
                }
            }

            if (!$from || !$to) {
                $this->errors[] = 'Give the dates the work is needed between.';
            } elseif ($to < $from) {
                $this->errors[] = 'The end date is before the start date.';
            }

            if (!$this->errors) {
                $user = $this->getUser();

                try {
                    $requestId = Requests::create([
                        'requester_user_id' => $user->getAttribute('user_id'),
                        'requester_name' => $user->getAttribute('user_name'),
                        'requester_email' => $this->currentUserEmail(),
                        'department' => $this->values['department'],
                        'purpose' => $this->values['purpose'],
                        'justification' => $this->values['justification'],
                        'requested_from' => $from,
                        'requested_to' => $to,
                        'placement_building' => $this->values['placement_building'],
                        'placement_floor' => $this->values['placement_floor'],
                        'placement_room' => $this->values['placement_room'],
                        'placement_occupant' => $this->values['placement_occupant'],
                        'placement_notes' => $this->values['placement_notes'],
                    ], $objectIds, true);
                } catch (\Throwable $e) {
                    // create() is one transaction, so nothing half-made is left
                    // behind. Say so and hand the form back filled in.
                    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                    $this->errors[] = 'The request could not be saved. Nothing was submitted - please try again, or contact the gallery if it keeps happening.';

                    return;
                }

                $this->getUser()->setFlash('notice', 'Request submitted. The gallery has been notified.');

                $this->redirect(['module' => 'artworkRequest', 'action' => 'view', 'id' => $requestId]);

                return;
            }
        }
    }

    /**
     * Clashes for one work over a date range, as JSON.
     *
     * Called by the request form as works are added. A clash is reported, never
     * enforced: the curator may still say yes, and needs to see why they are
     * being asked twice.
     */
    public function executeAvailability($request)
    {
        // The picker sends what was typed: a record id, an identifier or a
        // gallery object number. It used to be cast to int, so an identifier
        // became 0 and was reported "free".
        $found = Requests::resolveWorkRef((string) $request->getParameter('object_id', ''));
        $from = $request->getParameter('from');
        $to = $request->getParameter('to');

        $this->getResponse()->setContentType('application/json');

        if (!isset($found['id'])) {
            $this->getResponse()->setStatusCode(404);

            return $this->renderText(json_encode([
                'object_id' => 0,
                'found' => false,
                'error' => $found['error'],
            ]));
        }

        $objectId = $found['id'];
        // #252: a draft or restricted record is answered as not found, so its title is not given away.
        if (!\AtomExtensions\Services\Search\SearchAccessFilterService::getInstance()->viewerCanSee((int) $objectId)) {
            $this->getResponse()->setStatusCode(404);

            return $this->renderText(json_encode(['object_id' => 0, 'found' => false, 'error' => 'Not found']));
        }
        $work = Requests::worksByIds([$objectId])[0];

        $conflicts = ($objectId && $from && $to)
            ? Requests::findConflicts($objectId, (string) $from, (string) $to)
            : [];

        // Only reviewers see whose request a clash is. Anyone else gets busy
        // and the dates - see Requests::redactConflicts().
        if (!$this->isReviewer()) {
            $conflicts = Requests::redactConflicts($conflicts);
        }

        return $this->renderText(json_encode([
            'object_id' => $objectId,
            'found' => true,
            'title' => $work->title,
            'identifier' => $work->identifier,
            'free' => empty($conflicts),
            'conflicts' => $conflicts,
        ]));
    }

    /**
     * The review queue, and the decision.
     */
    public function executeReview($request)
    {
        if ($request->isMethod('post')) {
            $requestId = (int) $request->getParameter('request_id');
            $decisions = (array) $request->getParameter('decision', []);

            Requests::decide(
                $requestId,
                $decisions,
                $request->getParameter('review_notes'),
                $this->getUser()->getAttribute('user_id'),
                $request->getParameter('decision_channel', 'system')
            );

            $this->getUser()->setFlash('notice', 'Decision recorded and the requester notified.');

            $this->redirect(['module' => 'artworkRequest', 'action' => 'review']);

            return;
        }

        $this->pending = DB::table('artwork_request')
            ->where('status', 'submitted')
            ->orderBy('requested_from')
            ->get()
            ->all();

        $this->works = [];

        foreach ($this->pending as $r) {
            $this->works[$r->id] = Requests::objects($r->id);
        }
    }

    /**
     * Create the loan record for an approved request. #277
     *
     * A separate action behind a button rather than something approval does by
     * itself: approving decides whether a work may hang somewhere, creating the
     * loan is the moment it physically moves, and those are different events.
     */
    public function executeCreateLoan($request)
    {
        $id = (int) $request->getParameter('id');
        // POST only (function test, 16 Dec 2026): a GET link could create a loan.
        if (!$request->isMethod('post')) {
            $this->redirect(['module' => 'artworkRequest', 'action' => 'view', 'id' => $id]);
        }
        $loanId = Requests::createLoan($id, $this->getUser()->getAttribute('user_id'));

        if ($loanId) {
            $this->getUser()->setFlash('notice', 'Loan record created. Condition reports and movement are tracked there.');
        } else {
            // Distinguish "cannot" from "did not": a silent no-op here leaves a
            // request marked approved with no loan and nobody aware of the gap.
            $this->getUser()->setFlash('error', 'No loan record was created - ahgLoanPlugin may not be installed, nothing on this request is approved, or a loan already exists.');
        }

        $this->redirect(['module' => 'artworkRequest', 'action' => 'view', 'id' => $id]);
    }

    /**
     * What is out on campus, and what is late.
     */
    public function executePlacements($request)
    {
        $this->overdueOnly = (bool) $request->getParameter('overdue');
        $this->placements = Requests::placements($this->overdueOnly);
        $this->today = date('Y-m-d');
    }

    /**
     * One request, its works, its decision and its log.
     */
    public function executeView($request)
    {
        $id = (int) $request->getParameter('id');
        $this->request_row = Requests::get($id);

        if (!$this->request_row) {
            $this->forward404('No such request');
        }

        // A request carries a name, an email address and an office. Ids are
        // sequential, so without this any signed-in user could read them all.
        // Someone else's request answers exactly as a missing one does, so the
        // page does not confirm which ids exist.
        $userId = (int) $this->getUser()->getAttribute('user_id');
        $isOwner = $userId && $userId === (int) $this->request_row->requester_user_id;
        $isReviewer = $this->isReviewer();

        if (!$isOwner && !$isReviewer) {
            $this->forward404('No such request');
        }

        $this->works = Requests::objects($id);
        $this->log = Requests::logEntries($id);
        $this->canReview = $this->getUser()->hasCredential('editor')
            || $this->getUser()->hasCredential('administrator');

        // The stored clash note names whoever else asked for the work. The
        // requester learns that it is busy, not who has it.
        if (!$isReviewer) {
            foreach ($this->works as $w) {
                if ($w->conflict_note) {
                    $w->conflict_note = 'Possible clash with another booking - the gallery will advise.';
                }
            }
        }
    }

    /**
     * Who reviews requests, and for which department.
     *
     * These rows went in by hand until now, which meant a gallery could not
     * change who is notified without someone at a database prompt - and an
     * approver who leaves keeps getting the mail until somebody notices.
     */
    public function executeApprovers($request)
    {
        $this->errors = [];

        if ($request->isMethod('post')) {
            $action = $request->getParameter('form_action');
            $id = (int) $request->getParameter('approver_id');

            switch ($action) {
                case 'add':
                    $added = Requests::addApprover(
                        (string) $request->getParameter('user_ref'),
                        $request->getParameter('department'),
                        (bool) $request->getParameter('email_notifications')
                    );

                    if (null === $added) {
                        $this->errors[] = 'No user matches that username or email address.';
                    } else {
                        $this->getUser()->setFlash('notice', 'Approver added.');
                    }

                    break;

                case 'activate':
                    Requests::setApproverActive($id, true);
                    $this->getUser()->setFlash('notice', 'Approver enabled.');

                    break;

                case 'deactivate':
                    // Deactivate rather than delete by default: an approver who
                    // steps away usually comes back, and the row carries which
                    // department they covered.
                    Requests::setApproverActive($id, false);
                    $this->getUser()->setFlash('notice', 'Approver disabled.');

                    break;

                case 'notifications':
                    Requests::setApproverNotifications($id, (bool) $request->getParameter('on'));
                    $this->getUser()->setFlash('notice', 'Notification setting saved.');

                    break;

                case 'remove':
                    Requests::removeApprover($id);
                    $this->getUser()->setFlash('notice', 'Approver removed.');

                    break;
            }

            if (!$this->errors) {
                $this->redirect(['module' => 'artworkRequest', 'action' => 'approvers']);

                return;
            }
        }

        $this->approvers = Requests::approvers();
        $this->candidates = Requests::candidateUsers();
        $this->departments = DB::table('artwork_request')
            ->whereNotNull('department')
            ->where('department', '!=', '')
            ->distinct()
            ->orderBy('department')
            ->pluck('department')
            ->all();
    }

    /**
     * Editors, administrators and configured approvers: the people who decide
     * requests and so may see who made them.
     */
    protected function isReviewer(): bool
    {
        $user = $this->getUser();

        return $user->hasCredential('editor')
            || $user->hasCredential('administrator')
            || Requests::isApprover((int) $user->getAttribute('user_id'));
    }

    protected function currentUserEmail(): ?string
    {
        $userId = $this->getUser()->getAttribute('user_id');

        return $userId ? DB::table('user')->where('id', $userId)->value('email') : null;
    }
}
