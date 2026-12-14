<?php

use AtomFramework\Http\Controllers\AhgController;
use Illuminate\Database\Capsule\Manager as DB;

// #116 Lecture builder: execute* actions provided by a trait so they live in the
// research module's actions class without bloating this file.
require_once sfConfig::get('sf_plugins_dir') . '/ahgResearchPlugin/lib/LectureBuilderActionsTrait.php';

class researchActions extends AhgController
{
    use LectureBuilderActionsTrait;

    protected $service;

    public function boot(): void
    {
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ResearchService.php';
        $this->service = new ResearchService();

        // Set sidebar active key for all actions
        $this->sidebarActive = $this->getSidebarActiveKey();

        // Set unread notifications count for sidebar badge
        $this->unreadNotifications = 0;
        if ($this->getUser()->isAuthenticated()) {
            $userId = $this->getUser()->getAttribute('user_id');
            $researcher = $this->service->getResearcherByUserId($userId);
            if ($researcher) {
                try {
                    $this->unreadNotifications = (int) DB::table('research_notification')
                        ->where('researcher_id', $researcher->id)
                        ->where('is_read', 0)
                        ->count();
                } catch (\Exception $e) {
                    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                    // Table may not exist yet
                }
            }
        }
    }

    protected function getSidebarActiveKey(): string
    {
        $action = $this->getContext()->getActionName();
        $map = [
            'dashboard'             => 'workspace',
            'workspace'             => 'workspace',
            'annotations'           => 'workspace',
            'savedSearches'         => 'workspace',
            'projects'              => 'projects',
            'viewProject'           => 'projects',
            'editProject'           => 'projects',
            'shareProject'          => 'projects',
            'projectCollaborators'  => 'projects',
            'snapshots'             => 'projects',
            'viewSnapshot'          => 'projects',
            'compareSnapshots'      => 'projects',
            'hypotheses'            => 'projects',
            'viewHypothesis'        => 'projects',
            'sourceAssessment'      => 'projects',
            'trustScore'            => 'projects',
            'assertions'            => 'projects',
            'viewAssertion'         => 'projects',
            'knowledgeGraph'        => 'projects',
            'extractionJobs'        => 'projects',
            'viewExtractionJob'     => 'projects',
            'validationQueue'       => 'projects',
            'documentTemplates'     => 'projects',
            'entityResolution'      => 'projects',
            'timelineBuilder'       => 'projects',
            'mapBuilder'            => 'projects',
            'annotationStudio'      => 'projects',
            'networkGraph'          => 'projects',
            'evidenceViewer'        => 'projects',
            'complianceDashboard'   => 'projects',
            'reproducibilityPack'   => 'projects',
            'packageProject'        => 'projects',
            'mintDoi'               => 'projects',
            'ethicsMilestones'      => 'projects',
            'assertionBatchReview'  => 'projects',
            'workspaces'            => 'workspaces',
            'viewWorkspace'         => 'workspaces',
            'inviteCollaborator'    => 'workspaces',
            'collections'           => 'collections',
            'viewCollection'        => 'collections',
            'journal'               => 'journal',
            'journalNew'            => 'journal',
            'journalEntry'          => 'journal',
            'bibliographies'        => 'bibliographies',
            'viewBibliography'      => 'bibliographies',
            'cite'                  => 'bibliographies',
            'reports'               => 'reports',
            'viewReport'            => 'reports',
            'newReport'             => 'reports',
            'reproductions'         => 'reproductions',
            'newReproduction'       => 'reproductions',
            'viewReproduction'      => 'reproductions',
            'book'                  => 'book',
            'bookEquipment'         => 'book',
            'bookings'              => 'bookings',
            'viewBooking'           => 'bookings',
            'notifications'         => 'notifications',
            'researchers'           => 'researchers',
            'viewResearcher'        => 'researchers',
            'rooms'                 => 'rooms',
            'editRoom'              => 'rooms',
            'seats'                 => 'seats',
            'assignSeat'            => 'seats',
            'equipment'             => 'equipment',
            'retrievalQueue'        => 'retrievalQueue',
            'walkIn'                => 'walkIn',
            'adminTypes'            => 'adminTypes',
            'editResearcherType'    => 'adminTypes',
            'adminStatistics'       => 'adminStatistics',
            'activities'            => 'activities',
            'viewActivity'          => 'activities',
            'institutions'          => 'institutions',
            'editInstitution'       => 'institutions',
            'profile'               => 'profile',
            'apiKeys'               => 'profile',
            'renewal'               => 'profile',
            'odrlPolicies'          => 'odrlPolicies',
            // Issue 178: Request Lifecycle
            'requestsDashboard'     => 'requestsDashboard',
            'requestTriage'         => 'requestsDashboard',
            'requestAssign'         => 'requestsDashboard',
            'requestCorrespond'     => 'requestsDashboard',
            'requestClose'          => 'requestsDashboard',
            'requestSla'            => 'requestsDashboard',
            // Issue 179: Custody
            'custodyCheckout'       => 'retrievalQueue',
            'custodyCheckin'        => 'retrievalQueue',
            'custodyConfirm'        => 'retrievalQueue',
            'custodyReturnVerify'   => 'retrievalQueue',
            'custodyChain'          => 'retrievalQueue',
            'batchCheckout'         => 'retrievalQueue',
            'batchReturn'           => 'retrievalQueue',
        ];

        return $map[$action] ?? '';
    }

    public function executeIndex($request)
    {
        $this->redirect("research/dashboard");
    }

    public function executeDashboard($request)
    {
        $this->stats = $this->service->getDashboardStats();
        $this->researcher = null;
        $this->enhancedData = [];
        $this->unreadNotifications = 0;
        $this->recentActivity = [];
        if ($this->getUser()->isAuthenticated()) {
            $userId = $this->getUser()->getAttribute('user_id');
            $this->researcher = $this->service->getResearcherByUserId($userId);
            if ($this->researcher && $this->researcher->status === 'approved') {
                $this->enhancedData = $this->service->getEnhancedDashboardData($this->researcher->id);
                $this->unreadNotifications = $this->enhancedData['unread_notifications'] ?? 0;
                $this->recentActivity = $this->enhancedData['recent_activity'] ?? [];
            }
        }
        $this->pendingResearchers = $this->service->getResearchers(['status' => 'pending']);
        $this->todayBookings = !$this->isReadingRoomStaff() ? [] : DB::table('research_booking as b')
            ->join('research_researcher as r', 'b.researcher_id', '=', 'r.id')
            ->join('research_reading_room as rm', 'b.reading_room_id', '=', 'rm.id')
            ->where('b.booking_date', date('Y-m-d'))
            ->whereIn('b.status', ['pending', 'confirmed'])
            ->select('b.*', 'r.first_name', 'r.last_name', 'rm.name as room_name')
            ->orderBy('b.start_time')->get()->toArray();
    }

    public function executeRegister($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->getUser()->setFlash('error', 'Please log in to register');
            $this->redirect('user/login');
        }
        $userId = $this->getUser()->getAttribute('user_id');
        $existing = $this->service->getResearcherByUserId($userId);
        if ($existing) {
            // If rejected, allow re-registration
            if ($existing->status === 'rejected') {
                $this->existingResearcher = $existing;
                // Will update existing record instead of creating new
            } else {
                $this->redirect('research/profile');
            }
        }
        $this->user = DB::table('user')->where('id', $userId)->first();
        if ($request->isMethod('post')) {
            try {
                $data = [
                    'user_id' => $userId,
                    'title' => $request->getParameter('title'),
                    'first_name' => $request->getParameter('first_name'),
                    'last_name' => $request->getParameter('last_name'),
                    'email' => $request->getParameter('email'),
                    'phone' => $request->getParameter('phone'),
                    'affiliation_type' => $request->getParameter('affiliation_type'),
                    'institution' => $request->getParameter('institution'),
                    'department' => $request->getParameter('department'),
                    'position' => $request->getParameter('position'),
                    'research_interests' => $request->getParameter('research_interests'),
                    'current_project' => $request->getParameter('current_project'),
                    'orcid_id' => $request->getParameter('orcid_id'),
                    'id_type' => $request->getParameter('id_type'),
                    'id_number' => $request->getParameter('id_number'),
                    'student_id' => $request->getParameter('student_id'),
                ];
                
                // If re-registering after rejection, update existing record
                if (isset($this->existingResearcher) && $this->existingResearcher) {
                    $data['status'] = 'pending';
                    $data['rejection_reason'] = null;
                    DB::table('research_researcher')
                        ->where('id', $this->existingResearcher->id)
                        ->update($data);
                    $this->getUser()->setFlash('success', 'Re-registration submitted for review');
                } else {
                    $this->service->registerResearcher($data);
                    $this->getUser()->setFlash('success', 'Registration submitted');
                }
                // Send email notification
                $this->sendResearcherEmail('pending', $data);
                $this->redirect('research/registrationComplete');
            } catch (\sfStopException $stop) {
                throw $stop;
            } catch (Exception $e) {
                if ($e->getMessage()) { $this->getUser()->setFlash('error', $e->getMessage()); }
            }
        }
    }

    public function executeProfile($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }
        if ($request->isMethod('post')) {
            $this->service->updateResearcher($this->researcher->id, [
                'title' => $request->getParameter('title'),
                'first_name' => $request->getParameter('first_name'),
                'last_name' => $request->getParameter('last_name'),
                'phone' => $request->getParameter('phone'),
                'affiliation_type' => $request->getParameter('affiliation_type'),
                'institution' => $request->getParameter('institution'),
                'department' => $request->getParameter('department'),
                'position' => $request->getParameter('position'),
                'research_interests' => $request->getParameter('research_interests'),
                'current_project' => $request->getParameter('current_project'),
                'orcid_id' => $request->getParameter('orcid_id'),
            ]);
            $this->getUser()->setFlash('success', 'Profile updated');
            $this->redirect('research/profile');
        }
        $this->bookings = $this->service->getResearcherBookings($this->researcher->id);
        $this->collections = $this->service->getCollections($this->researcher->id);
        $this->savedSearches = $this->service->getSavedSearches($this->researcher->id);
    }

    public function executeResearchers($request)
    {
        // Administrator, not merely authenticated.
        //
        // This is the staff registry: it lists every researcher with their name,
        // email and institution, and carries the approve and reject controls. An
        // authentication-only check meant any approved researcher could open it
        // and read the contact details of all the others - found by the
        // end-to-end test on 2026-08-16, which reached it as a freshly approved
        // researcher and counted 24 rows. On RARI that is 22 real people.
        //
        // Matches the credentials on the AhgNav entry, which was already
        // administrator-only; the menu simply hid a page that was not guarded.
        if (!$this->getUser()->isAuthenticated() || !$this->getUser()->isAdministrator()) {
            $this->getUser()->setFlash('error', 'Administrator access required');
            $this->redirect('@homepage');

            return;
        }
        $this->researchers = $this->service->getResearchers([
            'status' => $request->getParameter('status'),
            'search' => $request->getParameter('q'),
        ]);
        $this->currentStatus = $request->getParameter('status');

        // Status counts for tabs
        $this->statusCounts = [
            'all' => DB::table('research_researcher')->count(),
            'pending' => DB::table('research_researcher')->where('status', 'pending')->count(),
            'approved' => DB::table('research_researcher')->where('status', 'approved')->count(),
            'suspended' => DB::table('research_researcher')->where('status', 'suspended')->count(),
            'expired' => DB::table('research_researcher')->where(function ($q) {
                $q->where('status', 'expired')
                  ->orWhere(function ($q2) {
                      $q2->whereNotNull('expires_at')->where('expires_at', '<', date('Y-m-d H:i:s'));
                  });
            })->count(),
        ];
    }

    public function executeViewResearcher($request)
    {
        // Admin-only: this action views another researcher's record and, on POST,
        // approves/suspends it. Was previously gated only by isAuthenticated(),
        // letting any logged-in user (incl. a self-registered researcher) approve
        // or suspend accounts - privilege escalation (security audit 2026-06-15).
        if (!$this->getUser()->isAuthenticated() || !$this->getUser()->isAdministrator()) {
            $this->getUser()->setFlash('error', 'Administrator access required');
            $this->redirect('@homepage');
        }
        $id = (int) $request->getParameter('id');
        $this->researcher = $this->service->getResearcher($id);
        if (!$this->researcher) { $this->forward404('Not found'); }
        if ($request->isMethod('post')) {
            $action = $request->getParameter('booking_action');
            $adminId = $this->getUser()->getAttribute('user_id');
            if ($action === 'approve') {
                $this->service->approveResearcher($id, $adminId);
                $this->sendResearcherEmail('approved', $this->researcher);
                $this->getUser()->setFlash('success', 'Approved');
            } elseif ($action === 'suspend') {
                DB::table('research_researcher')->where('id', $id)->update(['status' => 'suspended']);
                $this->getUser()->setFlash('success', 'Suspended');
            }
            $this->redirect('research/viewResearcher?id=' . $id);
        }
        $this->bookings = $this->service->getResearcherBookings($id);
    }

    /** The signed-in user's id; ten request and custody actions call this name. */
    protected function getCurrentUserId(): ?int
    {
        return $this->userId();
    }

    /** Reading-room staff: administrators and editors (the people who run the room). */
    protected function isReadingRoomStaff(): bool
    {
        $u = $this->getUser();

        return $u->isAuthenticated() && ($u->isAdministrator() || $u->hasCredential(['editor', 'staff'], false));
    }

    /** Staff-only reading-room pages: bookings, check-in/out, retrieval queue, walk-ins. */
    protected function requireReadingRoomStaff(): void
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }
        if (!$this->isReadingRoomStaff()) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }
    }

    public function executeBookings($request)
    {
        $this->requireReadingRoomStaff(); // lists every booking with researchers' emails
        $this->rooms = $this->service->getReadingRooms();
        $this->pendingBookings = DB::table('research_booking as b')
            ->join('research_researcher as r', 'b.researcher_id', '=', 'r.id')
            ->join('research_reading_room as rm', 'b.reading_room_id', '=', 'rm.id')
            ->where('b.status', 'pending')
            ->select('b.*', 'r.first_name', 'r.last_name', 'r.email', 'rm.name as room_name')
            ->orderBy('b.booking_date')->get()->toArray();
        $this->upcomingBookings = DB::table('research_booking as b')
            ->join('research_researcher as r', 'b.researcher_id', '=', 'r.id')
            ->join('research_reading_room as rm', 'b.reading_room_id', '=', 'rm.id')
            ->where('b.status', 'confirmed')->where('b.booking_date', '>=', date('Y-m-d'))
            ->select('b.*', 'r.first_name', 'r.last_name', 'rm.name as room_name')
            ->orderBy('b.booking_date')->limit(20)->get()->toArray();
    }

    /**
     * Reasons a requested booking breaks its reading room's rules (empty = acceptable).
     *
     * @return string[]
     */
    protected function bookingErrors($request): array
    {
        $room = DB::table('research_reading_room')->where('id', (int) $request->getParameter('reading_room_id'))->where('is_active', 1)->first();
        if (!$room) {
            return ['Choose a reading room.'];
        }
        $date = \DateTime::createFromFormat('!Y-m-d', (string) $request->getParameter('booking_date'));
        $start = substr((string) $request->getParameter('start_time'), 0, 5);
        $end = substr((string) $request->getParameter('end_time'), 0, 5);
        if (!$date) {
            return ['Choose the date of your visit.'];
        }
        $errors = [];
        $today = new \DateTime('today');
        if ($date < $today) {
            $errors[] = 'Choose a date from today onwards.';
        }
        $open = array_filter(array_map(static fn ($d) => ucfirst(strtolower(substr(trim($d), 0, 3))), explode(',', (string) $room->days_open)));
        if ($open && !in_array($date->format('D'), $open, true)) {
            $errors[] = sprintf('%s is closed on %ss. It is open %s.', $room->name, $date->format('l'), implode(', ', $open));
        }
        if ((int) $room->advance_booking_days > 0 && $date > (clone $today)->modify('+'.(int) $room->advance_booking_days.' days')) {
            $errors[] = sprintf('Bookings can be made up to %d days ahead.', (int) $room->advance_booking_days);
        }
        $opening = substr((string) $room->opening_time, 0, 5);
        $closing = substr((string) $room->closing_time, 0, 5);
        if ('' === $start || '' === $end || $end <= $start) {
            $errors[] = 'The end time must be after the start time.';
        } elseif (($opening && $start < $opening) || ($closing && $end > $closing)) {
            $errors[] = sprintf('%s is open from %s to %s.', $room->name, $opening, $closing);
        } elseif ((int) $room->max_booking_hours > 0) {
            $minutes = (strtotime('1970-01-01 '.$end) - strtotime('1970-01-01 '.$start)) / 60;
            if ($minutes > 60 * (int) $room->max_booking_hours) {
                $errors[] = sprintf('A booking can be at most %d hours.', (int) $room->max_booking_hours);
            }
        }

        return $errors;
    }

    public function executeBook($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher || $this->researcher->status !== 'approved') {
            $this->getUser()->setFlash('error', 'Must be approved researcher');
            $this->redirect('research/dashboard');
        }
        $this->rooms = $this->service->getReadingRooms();
        $this->objectSlug = $request->getParameter('object');
        $this->object = null;
        if ($this->objectSlug) {
            $this->object = DB::table('slug')
                ->join('information_object_i18n as i18n', function($join) {
                    $join->on('slug.object_id', '=', 'i18n.id')->where('i18n.culture', '=', 'en');
                })->where('slug.slug', $this->objectSlug)
                ->select('slug.object_id', 'i18n.title')->first();
        }
        $this->errors = [];
        if ($request->isMethod('post')) {
            // Check the booking against the room's own rules, which staff set on the room
            // but nothing enforced: any day, any hour and any length used to be accepted.
            $this->errors = $this->bookingErrors($request);
        }
        if ($request->isMethod('post') && !$this->errors) {
            $bookingId = $this->service->createBooking([
                'researcher_id' => $this->researcher->id,
                'reading_room_id' => $request->getParameter('reading_room_id'),
                'booking_date' => $request->getParameter('booking_date'),
                'start_time' => $request->getParameter('start_time'),
                'end_time' => $request->getParameter('end_time'),
                'purpose' => $request->getParameter('purpose'),
                'notes' => $request->getParameter('notes'),
            ]);
            foreach ($request->getParameter('materials', []) as $objectId) {
                $this->service->addMaterialRequest($bookingId, (int) $objectId);
            }
            $this->getUser()->setFlash('success', 'Booking submitted');

            // Notify admin of new booking if configured
            try {
                $notifyEmail = DB::table('email_setting')
                    ->where('setting_key', 'notify_new_booking')
                    ->value('setting_value');
                if ($this->loadEmailService() && \AhgCore\Services\EmailService::addresses($notifyEmail)) {
                    $placeholders = [
                        'researcher_name' => trim($this->researcher->first_name . ' ' . $this->researcher->last_name),
                        'booking_date' => $request->getParameter('booking_date'),
                        'start_time' => $request->getParameter('start_time'),
                        'end_time' => $request->getParameter('end_time'),
                        'purpose' => $request->getParameter('purpose', ''),
                    ];
                    $subject = 'New reading room booking: ' . ($request->getParameter('booking_date'));
                    $body = "A new booking has been submitted.\n\nResearcher: {researcher_name}\nDate: {booking_date}\nTime: {start_time} - {end_time}\nPurpose: {purpose}";
                    $this->sendTemplatedEmail($notifyEmail, 'booking_new', $placeholders, $subject, $body);
                }
            } catch (\Exception $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                // Best-effort notification
            }

            // Auto-journal: booking created
            try {
                require_once sfConfig::get('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/JournalService.php';
                $journal = new JournalService();
                $bookingDate = $request->getParameter('booking_date');
                $journal->createAutoEntry(
                    $this->researcher->id,
                    'auto_booking',
                    'Booked visit for ' . $bookingDate,
                    'Created reading room booking',
                    null,
                    'booking',
                    $bookingId
                );
            } catch (\Exception $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__); /* silent */ }

            $this->redirect('research/viewBooking?id=' . $bookingId);
        }
    }

    public function executeViewBooking($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $bookingId = (int) $request->getParameter('id');
        $this->booking = $this->service->getBooking($bookingId);

        if (!$this->booking) {
            $this->forward404('Booking not found');
        }

        $isStaff = $this->isReadingRoomStaff();
        $own = $this->service->getResearcherByUserId((int) $this->getUser()->getAttribute('user_id'));
        $isOwner = $own && (int) $own->id === (int) $this->booking->researcher_id;
        if (!$isStaff && !$isOwner) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }

        if ($request->isMethod('post')) {
            $action = $request->getParameter('booking_action');
            $adminId = $this->getUser()->getAttribute('user_id');
            // The template hides these buttons, but a posted form must be checked here:
            // only staff confirm or mark a no-show; the researcher may cancel their own.
            if (!$isStaff && 'cancel' !== $action) {
                \AtomExtensions\Services\AclService::forwardUnauthorized();
            }

            if ($action === 'confirm') {
                $this->service->confirmBooking($bookingId, $adminId);
                $this->sendBookingEmail($this->booking, 'confirmed');
                $this->getUser()->setFlash('success', 'Booking confirmed');
            } elseif ($action === 'cancel') {
                $this->service->cancelBooking($bookingId, $isStaff ? 'Cancelled by staff' : 'Cancelled by researcher');
                $this->sendBookingEmail($this->booking, 'cancelled');
                $this->getUser()->setFlash('success', 'Booking cancelled');
            } elseif ($action === 'noshow') {
                DB::table('research_booking')
                    ->where('id', $bookingId)
                    ->update(['status' => 'no_show']);
                $this->getUser()->setFlash('success', 'Marked as no-show');
            }

            $this->redirect('research/viewBooking?id=' . $bookingId);
        }
    }

    public function executeViewBooking_OLD($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $id = (int) $request->getParameter('id');
        $this->booking = $this->service->getBooking($id);
        if (!$this->booking) { $this->forward404('Not found'); }
        if ($request->isMethod('post')) {
            $action = $request->getParameter('booking_action');
            $adminId = $this->getUser()->getAttribute('user_id');
            match($action) {
                'confirm' => $this->service->confirmBooking($id, $adminId),
                'cancel' => $this->service->cancelBooking($id, $request->getParameter('reason')),
                'checkin' => $this->service->checkIn($id),
                'checkout' => $this->service->checkOut($id),
                default => null,
            };
            $this->getUser()->setFlash('success', ucfirst($action) . ' done');
            $this->redirect('research/viewBooking?id=' . $id);
        }
    }

    public function executeWorkspace($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }
        
        // Get all researcher data
        $this->collections = $this->service->getCollections($this->researcher->id);
        $this->savedSearches = $this->service->getSavedSearches($this->researcher->id);
        $this->annotations = $this->service->getAnnotations($this->researcher->id);
        
        // Get bookings
        $this->upcomingBookings = DB::table('research_booking as b')
            ->join('research_reading_room as rm', 'b.reading_room_id', '=', 'rm.id')
            ->where('b.researcher_id', $this->researcher->id)
            ->where('b.booking_date', '>=', date('Y-m-d'))
            ->whereIn('b.status', ['pending', 'confirmed'])
            ->select('b.*', 'rm.name as room_name')
            ->orderBy('b.booking_date')
            ->orderBy('b.start_time')
            ->limit(5)
            ->get()->toArray();
        
        $this->pastBookings = DB::table('research_booking as b')
            ->join('research_reading_room as rm', 'b.reading_room_id', '=', 'rm.id')
            ->where('b.researcher_id', $this->researcher->id)
            ->where(function($q) {
                $q->where('b.booking_date', '<', date('Y-m-d'))
                  ->orWhere('b.status', 'completed');
            })
            ->select('b.*', 'rm.name as room_name')
            ->orderBy('b.booking_date', 'desc')
            ->limit(5)
            ->get()->toArray();
        
        // Get stats
        $this->stats = [
            'total_bookings' => DB::table('research_booking')->where('researcher_id', $this->researcher->id)->count(),
            'total_collections' => count($this->collections),
            'total_saved_searches' => count($this->savedSearches),
            'total_annotations' => count($this->annotations),
            'total_items' => DB::table('research_collection_item as ci')
                ->join('research_collection as c', 'ci.collection_id', '=', 'c.id')
                ->where('c.researcher_id', $this->researcher->id)
                ->count(),
        ];
        
        // Handle collection actions
        if ($request->isMethod('post')) {
            $action = $request->getParameter('booking_action');
            if ($action === 'create_collection') {
                $name = trim($request->getParameter('collection_name'));
                $description = trim($request->getParameter('collection_description'));
                if ($name) {
                    $this->service->createCollection($this->researcher->id, [
                        'name' => $name,
                        'description' => $description,
                        'is_public' => $request->getParameter('is_public') ? 1 : 0,
                    ]);
                    $this->getUser()->setFlash('success', 'Collection created successfully.');
                    $this->redirect('research/workspace');
                }
            }
        }
    }

    public function executeSavedSearches($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }
        if ($request->isMethod('post')) {
            $action = $request->getParameter('booking_action');
            if ($action === 'save') {
                $searchName = $request->getParameter('name');
                $searchId = $this->service->saveSearch($this->researcher->id, [
                    'name' => $searchName,
                    'search_query' => $request->getParameter('search_query'),
                ]);

                // Auto-journal: saved search
                try {
                    require_once sfConfig::get('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/JournalService.php';
                    $journal = new JournalService();
                    $journal->createAutoEntry(
                        $this->researcher->id,
                        'auto_search',
                        'Saved search: ' . ($searchName ?: 'Untitled'),
                        'Saved a search query',
                        null,
                        'search',
                        $searchId
                    );
                } catch (\Exception $e) {
                    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__); /* silent */ }
            } elseif ($action === 'delete') {
                $this->service->deleteSavedSearch((int) $request->getParameter('id'), $this->researcher->id);
            }
            $this->redirect('research/savedSearches');
        }
        $this->savedSearches = $this->service->getSavedSearches($this->researcher->id);
    }

    public function executeCollections($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }
        if ($request->isMethod('post') && $request->getParameter('do') === 'create') {
            $id = $this->service->createCollection($this->researcher->id, [
                'name' => $request->getParameter('name'),
                'description' => $request->getParameter('description'),
            ]);
            $this->redirect('research/viewCollection?id=' . $id);
        }
        $this->collections = $this->service->getCollections($this->researcher->id);
    }

    public function executeViewCollection($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) { $this->redirect('research/register'); }

        $id = (int) $request->getParameter('id');
        $this->collection = $this->service->getCollection($id);
        if (!$this->collection) { $this->forward404('Not found'); }

        // Verify ownership
        if ($this->collection->researcher_id != $researcher->id) {
            $this->getUser()->setFlash('error', 'Access denied');
            $this->redirect('research/collections');
        }

        // ODRL enforcement
        $odrl = $this->enforceOdrl('collection', $id, $researcher->id, 'use');
        if ($odrl && !$odrl['permitted']) { $this->redirect('research/collections'); }
        
        if ($request->isMethod('post')) {
            $action = $request->getParameter('booking_action');
            
            if ($action === 'remove') {
                $this->service->removeFromCollection($id, (int) $request->getParameter('object_id'));
                $this->getUser()->setFlash('success', 'Item removed from collection');
                $this->redirect('research/viewCollection?id=' . $id);
            }
            
            if ($action === 'add_item') {
                $objectId = (int) $request->getParameter('object_id');
                $notes = trim($request->getParameter('notes', ''));
                $includeDescendants = $request->getParameter('include_descendants') ? true : false;
                if ($objectId > 0) {
                    $addedCount = 0;
                    $objectsToAdd = [$objectId];
                    if ($includeDescendants) {
                        $item = DB::table('information_object')->where('id', $objectId)->first();
                        if ($item) {
                            $descendants = DB::table('information_object')
                                ->where('lft', '>', $item->lft)
                                ->where('rgt', '<', $item->rgt)
                                ->pluck('id')->toArray();
                            $objectsToAdd = array_merge($objectsToAdd, $descendants);
                        }
                    }
                    foreach ($objectsToAdd as $oid) {
                        $exists = DB::table('research_collection_item')
                            ->where('collection_id', $id)
                            ->where('object_id', $oid)->exists();
                        if (!$exists) {
                            DB::table('research_collection_item')->insert([
                                'collection_id' => $id,
                                'object_id' => $oid,
                                'notes' => ($oid == $objectId) ? $notes : '',
                                'created_at' => date('Y-m-d H:i:s'),
                            ]);
                            $addedCount++;
                        }
                    }
                    if ($addedCount > 0) {
                        $this->getUser()->setFlash('success', $addedCount . ' item(s) added to collection');

                        // Auto-journal: items added to collection
                        try {
                            require_once sfConfig::get('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/JournalService.php';
                            $journal = new JournalService();
                            $collectionName = $this->collection->name ?? 'Collection';
                            $journal->createAutoEntry(
                                $researcher->id,
                                'auto_collection',
                                'Added ' . $addedCount . ' item(s) to ' . $collectionName,
                                'Added items to collection',
                                null,
                                'collection',
                                $id
                            );
                        } catch (\Exception $e) {
                            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__); /* silent */ }
                    } else {
                        $this->getUser()->setFlash('error', 'Item(s) already in collection');
                    }
                }
                $this->redirect('research/viewCollection?id=' . $id);
            }

            if ($action === 'update_notes') {
                $objectId = (int) $request->getParameter('object_id');
                $notes = trim($request->getParameter('notes'));
                DB::table('research_collection_item')
                    ->where('collection_id', $id)
                    ->where('object_id', $objectId)
                    ->update(['notes' => $notes]);
                $this->getUser()->setFlash('success', 'Notes updated');
                $this->redirect('research/viewCollection?id=' . $id);
            }
            
            if ($action === 'update') {
                $name = trim($request->getParameter('name'));
                $description = trim($request->getParameter('description'));
                $isPublic = $request->getParameter('is_public') ? 1 : 0;
                if ($name) {
                    DB::table('research_collection')->where('id', $id)->update([
                        'name' => $name,
                        'description' => $description,
                        'is_public' => $request->getParameter('is_public') ? 1 : 0,
                        'is_public' => $isPublic,
                        
                    ]);
                    $this->getUser()->setFlash('success', 'Collection updated');
                }
                $this->redirect('research/viewCollection?id=' . $id);
            }
            
            if ($action === 'delete') {
                DB::table('research_collection_item')->where('collection_id', $id)->delete();
                DB::table('research_collection')->where('id', $id)->delete();
                $this->getUser()->setFlash('success', 'Collection deleted');
                $this->redirect('research/collections');
            }
		}
    }

    public function executeAnnotations($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        if ($request->isMethod('post')) {
            $action = $request->getParameter('do');
            
            if ($action === 'delete') {
                $this->service->deleteAnnotation((int) $request->getParameter('id'), $this->researcher->id);
                $this->getUser()->setFlash('success', 'Note deleted');
                $this->redirect('research/annotations');
            }
            
            if ($action === 'create') {
                $title = trim($request->getParameter('title'));
                $content = trim($request->getParameter('content'));
                $objectId = (int) $request->getParameter('object_id') ?: null;
                $collectionId = (int) $request->getParameter('collection_id') ?: null;
                $entityType = $request->getParameter('entity_type', 'information_object');
                $tags = trim($request->getParameter('tags', ''));
                $visibility = $request->getParameter('visibility', 'private');
                $contentFormat = $request->getParameter('content_format', 'text');
                $validEntityTypes = ['information_object', 'actor', 'repository', 'accession', 'term'];
                if ($content) {
                    $newId = DB::table('research_annotation')->insertGetId([
                        'researcher_id' => $this->researcher->id,
                        'object_id' => $objectId,
                        'entity_type' => in_array($entityType, $validEntityTypes) ? $entityType : 'information_object',
                        'collection_id' => $collectionId,
                        'title' => $title,
                        'content' => $content,
                        'tags' => $tags ?: null,
                        'content_format' => in_array($contentFormat, ['text', 'html']) ? $contentFormat : 'text',
                        'visibility' => in_array($visibility, ['private', 'shared', 'public']) ? $visibility : 'private',
                        'created_at' => date('Y-m-d H:i:s'),
                    ]);
                    $this->getUser()->setFlash('success', 'Note created');

                    // Auto-journal: annotation created
                    try {
                        require_once sfConfig::get('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/JournalService.php';
                        $journal = new JournalService();
                        $journal->createAutoEntry(
                            $this->researcher->id,
                            'auto_annotation',
                            'Created note: ' . ($title ?: 'Untitled'),
                            'Created research note',
                            null,
                            'annotation',
                            (int) $newId
                        );
                    } catch (\Exception $e) {
                        \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__); /* silent */ }
                }
                $this->redirect('research/annotations');
            }

            if ($action === 'update') {
                $id = (int) $request->getParameter('id');
                $title = trim($request->getParameter('title'));
                $content = trim($request->getParameter('content'));
                $objectId = (int) $request->getParameter('object_id') ?: null;
                $collectionId = (int) $request->getParameter('collection_id') ?: null;
                $entityType = $request->getParameter('entity_type', 'information_object');
                $tags = trim($request->getParameter('tags', ''));
                $visibility = $request->getParameter('visibility', 'private');
                $contentFormat = $request->getParameter('content_format', 'text');
                $validEntityTypes = ['information_object', 'actor', 'repository', 'accession', 'term'];
                if ($content) {
                    DB::table('research_annotation')
                        ->where('id', $id)
                        ->where('researcher_id', $this->researcher->id)
                        ->update([
                            'title' => $title,
                            'content' => $content,
                            'object_id' => $objectId,
                            'entity_type' => in_array($entityType, $validEntityTypes) ? $entityType : 'information_object',
                            'collection_id' => $collectionId,
                            'tags' => $tags ?: null,
                            'content_format' => in_array($contentFormat, ['text', 'html']) ? $contentFormat : 'text',
                            'visibility' => in_array($visibility, ['private', 'shared', 'public']) ? $visibility : 'private',
                        ]);
                    $this->getUser()->setFlash('success', 'Note updated');

                    // Auto-journal: annotation updated
                    try {
                        require_once sfConfig::get('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/JournalService.php';
                        $journal = new JournalService();
                        $journal->createAutoEntry(
                            $this->researcher->id,
                            'auto_annotation',
                            'Updated note: ' . ($title ?: 'Untitled'),
                            'Updated research note',
                            null,
                            'annotation',
                            $id
                        );
                    } catch (\Exception $e) {
                        \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__); /* silent */ }
                }
                $this->redirect('research/annotations');
            }
        }
        
        // Build annotations query with optional filters
        $q = $request->getParameter('q');
        $visibility = $request->getParameter('visibility');
        $tag = $request->getParameter('tag');

        if ($q) {
            $this->annotations = $this->service->searchAnnotations($this->researcher->id, $q);
        } else {
            $this->annotations = $this->service->getAnnotations($this->researcher->id);
        }

        // Apply post-query filters
        if ($visibility) {
            $this->annotations = array_filter($this->annotations, function ($a) use ($visibility) {
                return ($a->visibility ?? 'private') === $visibility;
            });
        }
        if ($tag) {
            $this->annotations = array_filter($this->annotations, function ($a) use ($tag) {
                if (empty($a->tags)) return false;
                $tags = array_map('trim', explode(',', $a->tags));
                return in_array($tag, $tags);
            });
        }
        $this->annotations = array_values($this->annotations);

        $this->collections = DB::table('research_collection')
            ->where('researcher_id', $this->researcher->id)
            ->orderBy('name')
            ->get();
    }

    public function executeCite($request)
    {
        $slug = $request->getParameter('slug');
        $object = DB::table('slug')->where('slug', $slug)->first();
        if (!$object) { $this->forward404('Not found'); }
        $this->objectId = $object->object_id;
        $this->styles = ['chicago', 'mla', 'turabian', 'apa', 'harvard', 'unisa'];
        $this->citations = [];
        foreach ($this->styles as $style) {
            $this->citations[$style] = $this->service->generateCitation($object->object_id, $style);
        }
        $researcherId = null;
        if ($this->getUser()->isAuthenticated()) {
            $userId = $this->getUser()->getAttribute('user_id');
            $r = $this->service->getResearcherByUserId($userId);
            if ($r) $researcherId = $r->id;
        }
        foreach ($this->citations as $style => $data) {
            if (!isset($data['error'])) {
                $this->service->logCitation($researcherId, $object->object_id, $style, $data['citation']);
            }
        }
	}

    // =========================================================================
    // §2.1 - Per-record citation manager export (RIS / BibTeX / EndNote / APA / MLA / Chicago)
    // =========================================================================

    public function executeCiteExport($request)
    {
        $slug = $request->getParameter('slug');
        $format = strtolower($request->getParameter('format'));

        if (!in_array($format, array_keys(CitationService::FORMATS), true)) {
            $this->forward404("Unknown citation format: {$format}");
        }

        $object = DB::table('slug')->where('slug', $slug)->first();
        if (!$object) {
            $this->forward404('Record not found');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/CitationService.php';
        $service = new CitationService();

        try {
            $export = $service->export((int) $object->object_id, $format);
        } catch (\Throwable $e) {
            $this->forward404('Citation export failed: ' . $e->getMessage());
        }

        // Log the export for analytics (§2.2)
        $researcherId = null;
        if ($this->getUser()->isAuthenticated()) {
            $userId = $this->getUser()->getAttribute('user_id');
            $r = $this->service->getResearcherByUserId($userId);
            if ($r) {
                $researcherId = $r->id;
            }
        }
        if ($researcherId) {
            try {
                DB::table('research_activity_log')->insert([
                    'researcher_id' => $researcherId,
                    'activity_type' => 'cite_export',
                    'entity_type'   => 'information_object',
                    'entity_id'     => (int) $object->object_id,
                    'entity_title'  => $slug,
                    'details'       => json_encode(['format' => $format]),
                    'created_at'    => date('Y-m-d H:i:s'),
                ]);
            } catch (\Throwable $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                // non-fatal
            }
        }

        $this->getResponse()->setContentType($export['mime']);
        $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="' . $export['filename'] . '"');
        $this->getResponse()->setContent($export['body']);
        return sfView::NONE;
    }

    // =========================================================================
    // PUBLIC REGISTRATION (No login required)
    // =========================================================================

    public function executePublicRegister($request)
    {
        if ($this->getUser()->isAuthenticated()) {
            $this->redirect('research/register');
        }

        if ($request->isMethod('post')) {
            $email = trim($request->getParameter('email'));
            $username = trim($request->getParameter('username'));
            $password = $request->getParameter('password');
            $confirmPassword = $request->getParameter('confirm_password');

            $errors = [];
            if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Valid email address is required';
            }
            if (empty($username) || strlen($username) < 3) {
                $errors[] = 'Username must be at least 3 characters';
            }
            if (empty($password) || strlen($password) < 8) {
                $errors[] = 'Password must be at least 8 characters';
            }
            if ($password !== $confirmPassword) {
                $errors[] = 'Passwords do not match';
            }
            // Check for existing users - allow reactivation of rejected/deactivated users
            $existingUser = DB::table('user')->where('email', $email)->first();
            $existingByUsername = DB::table('user')->where('username', $username)->first();
            
            // If user exists, check if they can re-register
            if ($existingUser) {
                if ($existingUser->active) {
                    $errors[] = 'Email address is already registered';
                } else {
                    // Check if disabled due to rejection (can re-register) or other reason (cannot)
                    $wasRejected = DB::table('research_researcher_audit')
                        ->where('user_id', $existingUser->id)
                        ->where('status', 'rejected')
                        ->exists();
                    if (!$wasRejected) {
                        $errors[] = 'This account has been disabled. Please contact the administrator.';
                    }
                }
            }
            if ($existingByUsername && $existingByUsername->active && (!$existingUser || $existingByUsername->id != $existingUser->id)) {
                $errors[] = 'Username is already taken';
            }

            if (!empty($errors)) {
                $this->getUser()->setFlash('error', implode('<br>', $errors));
                return sfView::SUCCESS;
            }

            try {
                DB::beginTransaction();
                
                // Check if this is a reactivation of a previously rejected researcher
                // Only allow if they have a rejected entry in audit table
                $wasRejected = $existingUser && !$existingUser->active && 
                    DB::table('research_researcher_audit')
                        ->where('user_id', $existingUser->id)
                        ->where('status', 'rejected')
                        ->exists();
                
                if ($wasRejected) {
                    // Reactivate existing user with new password
                    // Argon2id over plaintext, empty salt (migration P4, 2026-06-15).
                    $ph = $this->atomCompatiblePassword($password);
                    $passwordHash = $ph['password_hash'];
                    $salt = $ph['salt'];
                    
                    DB::table('user')->where('id', $existingUser->id)->update([
                        'username' => $username,
                        'password_hash' => $passwordHash,
                        'salt' => $salt,
                        'active' => 0, // Keep inactive until approved
                        
                    ]);
                    $userId = $existingUser->id;
                } else {
                    $userId = $this->createAtomUser($username, $email, $password);
                }
                
                // No acl_user_group row for group 99.
                //
                // QubitUser::getAclGroups() already prepends AUTHENTICATED_ID to
                // every user (lib/model/QubitUser.php:108-119), so an explicit row
                // makes the group appear twice - and Zend's ACL registry throws
                // "Role id '99' already exists in the registry" on the second
                // registration, which is a 500 on every page the user opens.
                //
                // It only bit self-registered researchers: an administrator holds
                // group 100 explicitly and 99 implicitly, so nothing repeats. A
                // researcher whose only group IS 99 could not use the account they
                // had just been approved for.
                //
                // A researcher needs no explicit group. Being authenticated is the
                // entitlement; what they may do is decided by research_researcher
                // status, not by an ACL group.
                $this->service->registerResearcher([
                    'user_id' => $userId,
                    'title' => $request->getParameter('title'),
                    'first_name' => $request->getParameter('first_name'),
                    'last_name' => $request->getParameter('last_name'),
                    'email' => $email,
                    'phone' => $request->getParameter('phone'),
                    'affiliation_type' => $request->getParameter('affiliation_type', 'independent'),
                    'institution' => $request->getParameter('institution'),
                    'department' => $request->getParameter('department'),
                    'position' => $request->getParameter('position'),
                    'research_interests' => $request->getParameter('research_interests'),
                    'current_project' => $request->getParameter('current_project'),
                    'orcid_id' => $request->getParameter('orcid_id'),
                    'id_type' => $request->getParameter('id_type'),
                    'id_number' => $request->getParameter('id_number'),
                    'student_id' => $request->getParameter('student_id'),
                ]);
                DB::commit();
                // Send email notification
                $this->sendResearcherEmail('pending', [
                    'user_id' => $userId,
                    'first_name' => $request->getParameter('first_name'),
                    'last_name' => $request->getParameter('last_name'),
                    'email' => $email,
                    'institution' => $request->getParameter('institution'),
                ]);
                $this->getUser()->setFlash('success', 'Registration successful! Pending approval.');
                $this->redirect('research/registrationComplete');
            } catch (\sfStopException $stop) {
                throw $stop;
            } catch (Exception $e) {
                DB::rollBack();
                if ($e->getMessage()) { $this->getUser()->setFlash('error', 'Registration failed: ' . $e->getMessage()); }
            }
        }
    }

    public function executeRegistrationComplete($request)
    {
    }

    protected function createAtomUser(string $username, string $email, string $password): int
    {
        // Argon2id over plaintext, empty salt (migration P4, 2026-06-15).
        $ph = $this->atomCompatiblePassword($password);
        $passwordHash = $ph['password_hash'];
        $salt = $ph['salt'];
        $now = date('Y-m-d H:i:s');
        
        // AtoM inheritance: object -> actor -> user
        // 1. Insert into object table
        $objectId = DB::table('object')->insertGetId([
            'class_name' => 'QubitUser',
            'created_at' => $now,
            'updated_at' => $now,
            'serial_number' => 0,
        ]);
        
        // 2. Insert into actor table (user inherits from actor)
        DB::table('actor')->insert([
            'id' => $objectId,
            'corporate_body_identifiers' => null,
            'entity_type_id' => null,
            'description_status_id' => null,
            'description_detail_id' => null,
            'description_identifier' => null,
            'source_standard' => null,
            'source_culture' => \AtomExtensions\Helpers\CultureHelper::getCulture(),
        ]);
        
        // 3. Insert into user table
        DB::table('user')->insert([
            'id' => $objectId,
            'username' => $username,
            'email' => $email,
            'password_hash' => $passwordHash,
            'salt' => $salt,
            'active' => 0,
        ]);
        
        // 4. Insert into slug table
        DB::table('slug')->insert([
            'object_id' => $objectId,
            'slug' => preg_replace('/[^a-zA-Z0-9-]/', '-', $username),
        ]);
        return $objectId;
    }

    // =========================================================================
    // PASSWORD RESET
    // =========================================================================

    /**
     * Base URL for a link we are about to email.
     *
     * The fallback used to be the literal string 'https://psis.theahg.co.za'.
     * On any instance that has not set app_siteBaseUrl, that put one customer's
     * domain into another customer's password-reset email - so the researcher
     * either followed a link to a site they have no account on, or handed their
     * reset token to a third party. A reset link is a bearer credential; it must
     * never point somewhere the site does not control.
     *
     * Same defect as the annotation identifiers in #294, and the same order of
     * precedence as the fix there: configuration first, because an emailed link
     * should be stable rather than following whichever hostname a request
     * happened to arrive on; then the request; and localhost last, which is
     * obviously local and obviously wrong, so it cannot be mistaken for a real
     * published address the way another site's domain can.
     */
    /**
     * A password hash stock AtoM can actually verify.
     *
     * WHY NOT PasswordService::hash()
     *
     * PasswordService writes Argon2id over the plaintext and leaves user.salt
     * empty, which is the better scheme and is what an AHG instance verifies.
     * Stock AtoM does not: QubitUser::checkCredentials() computes exactly
     *
     *     password_verify(sha1($user->getSalt() . $password), $user->getPasswordHash())
     *
     * and nothing else. Feed it an Argon2id-over-plaintext hash with an empty
     * salt and it can never match - so a self-registered researcher was created,
     * approved, activated, and then locked out of the account permanently. The
     * hash was right and the verifier was looking for a different one.
     *
     * The alternative was patching base AtoM, which is not on the table: a base
     * patch reverts silently on the next upgrade and takes every researcher's
     * login with it, with no error to show for it.
     *
     * So this writes the shape stock AtoM verifies - but with a real salt.
     * AtoM's own generator is md5(rand(100000, 999999) . email): six digits of
     * entropy keyed on a value the attacker already knows. This uses
     * random_bytes(16), so the outer password_hash() is still doing real work
     * over an unpredictable input.
     *
     * Verifies on both kinds of instance. A non-empty salt is exactly what
     * PasswordService::verify() uses to route to its legacy branch, so an AHG
     * instance reads these correctly too.
     */
    private function atomCompatiblePassword(string $plaintext): array
    {
        $salt = bin2hex(random_bytes(16));

        return [
            'password_hash' => password_hash(sha1($salt.$plaintext), PASSWORD_DEFAULT),
            'salt' => $salt,
        ];
    }

    private function resetBaseUrl(): string
    {
        $configured = (string) $this->config('app_siteBaseUrl', '');

        if ('' !== trim($configured)) {
            return rtrim(trim($configured), '/');
        }

        $host = $_SERVER['HTTP_HOST'] ?? '';

        if ('' !== $host) {
            $https = (!empty($_SERVER['HTTPS']) && 'off' !== $_SERVER['HTTPS'])
                || 'https' === ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')
                || '443' === (string) ($_SERVER['SERVER_PORT'] ?? '');

            return ($https ? 'https://' : 'http://').$host;
        }

        return 'http://localhost';
    }

    public function executePasswordResetRequest($request)
    {
        if ($request->isMethod('post')) {
            $email = trim($request->getParameter('email'));
            $user = DB::table('user')->where('email', $email)->first();
            if ($user) {
                $token = bin2hex(random_bytes(32));
                $expires = date('Y-m-d H:i:s', strtotime('+2 hours'));
                DB::table('research_password_reset')->updateOrInsert(
                    ['user_id' => $user->id],
                    ['token' => $token, 'expires_at' => $expires, 'created_at' => date('Y-m-d H:i:s')]
                );
                $resetUrl = $this->resetBaseUrl() . '/index.php/research/passwordReset?token=' . $token;

                // Actually send it.
                //
                // This was error_log($resetUrl) and nothing else, so the only way
                // to reset a password was for someone with shell access to read
                // the log and pass the link on by hand. A researcher who forgot
                // their password had no route back into the account.
                //
                // \AhgCore\Services\EmailService is the canonical path - settings
                // driven, via email_setting - and it already has a password-reset
                // template. Failure is non-fatal and deliberately not reported to
                // the visitor: the flash below is identical whether or not the
                // address exists, so the form cannot be used to discover which
                // email addresses hold accounts.
                try {
                    if (class_exists('\AhgCore\Services\EmailService')) {
                        \AhgCore\Services\EmailService::sendPasswordReset($user, $resetUrl);
                    } else {
                        error_log('ahgResearchPlugin: ahgCorePlugin not loaded, password reset for '.$email.' not sent');
                    }
                } catch (\Throwable $e) {
                    error_log('ahgResearchPlugin: password reset email failed for '.$email.': '.$e->getMessage());
                }
            }
            $this->getUser()->setFlash('success', 'If an account exists, you will receive reset instructions.');
            $this->redirect('research/passwordResetRequest');
        }
    }

    public function executePasswordReset($request)
    {
        $token = $request->getParameter('token');
        if (empty($token)) {
            $this->getUser()->setFlash('error', 'Invalid reset link');
            $this->redirect('research/passwordResetRequest');
        }
        $reset = DB::table('research_password_reset')
            ->where('token', $token)
            ->where('expires_at', '>', date('Y-m-d H:i:s'))
            ->first();
        if (!$reset) {
            $this->getUser()->setFlash('error', 'Reset link expired or invalid');
            $this->redirect('research/passwordResetRequest');
        }
        $this->token = $token;
        $this->user = DB::table('user')->where('id', $reset->user_id)->first();

        if ($request->isMethod('post')) {
            $password = $request->getParameter('password');
            $confirmPassword = $request->getParameter('confirm_password');
            if (strlen($password) < 8) {
                $this->getUser()->setFlash('error', 'Password must be at least 8 characters');
                return sfView::SUCCESS;
            }
            if ($password !== $confirmPassword) {
                $this->getUser()->setFlash('error', 'Passwords do not match');
                return sfView::SUCCESS;
            }
            // Argon2id over plaintext, empty salt (migration P4, 2026-06-15) - was
            // argon(plaintext) with a random salt, which the scheme-aware verify
            // would have mis-treated as legacy and rejected.
            $ph = $this->atomCompatiblePassword($password);
            $passwordHash = $ph['password_hash'];
            $salt = $ph['salt'];
            DB::table('user')->where('id', $reset->user_id)->update([
                'password_hash' => $passwordHash,
                'salt' => $salt,
            ]);
            DB::table('research_password_reset')->where('user_id', $reset->user_id)->delete();
            $this->getUser()->setFlash('success', 'Password updated. You can now log in.');
            $this->redirect('user/login');
        }
    }

    // =========================================================================
    // ADMIN: READING ROOM MANAGEMENT
    // =========================================================================

    public function executeRooms($request)
    {
        if (!$this->getUser()->isAuthenticated() || !$this->getUser()->isAdministrator()) {
            $this->getUser()->setFlash('error', 'Administrator access required');
            $this->redirect('@homepage');
        }
        $this->rooms = $this->service->getReadingRooms(false);
    }

    public function executeEditRoom($request)
    {
        if (!$this->getUser()->isAuthenticated() || !$this->getUser()->isAdministrator()) {
            $this->getUser()->setFlash('error', 'Administrator access required');
            $this->redirect('@homepage');
        }
        $id = (int) $request->getParameter('id');
        $this->room = $id ? $this->service->getReadingRoom($id) : null;
        $this->isNew = !$this->room;

        if ($request->isMethod('post')) {
            $data = [
                'name' => $request->getParameter('name'),
                'code' => $request->getParameter('code'),
                'location' => $request->getParameter('location'),
                'capacity' => (int) $request->getParameter('capacity', 10),
                'description' => $request->getParameter('description'),
                'amenities' => $request->getParameter('amenities'),
                'rules' => $request->getParameter('rules'),
                'opening_time' => $request->getParameter('opening_time', '09:00:00'),
                'closing_time' => $request->getParameter('closing_time', '17:00:00'),
                'days_open' => $request->getParameter('days_open', 'Mon,Tue,Wed,Thu,Fri'),
                'is_active' => $request->getParameter('is_active') ? 1 : 0,
                'advance_booking_days' => (int) $request->getParameter('advance_booking_days', 14),
                'max_booking_hours' => (int) $request->getParameter('max_booking_hours', 4),
                'cancellation_hours' => (int) $request->getParameter('cancellation_hours', 24),
                
            ];
            if ($id && $this->room) {
                DB::table('research_reading_room')->where('id', $id)->update($data);
                $this->getUser()->setFlash('success', 'Reading room updated');
            } else {
                $data['created_at'] = date('Y-m-d H:i:s');
                DB::table('research_reading_room')->insert($data);
                $this->getUser()->setFlash('success', 'Reading room created');
            }
            $this->redirect('research/rooms');
        }
    }

    // =========================================================================
    // ADMIN: RESEARCHER APPROVAL
    // =========================================================================

    public function executeApproveResearcher($request)
    {
        if (!$this->getUser()->isAuthenticated() || !$this->getUser()->isAdministrator()) {
            $this->getUser()->setFlash('error', 'Administrator access required');
            $this->redirect('@homepage');
        }
        $id = (int) $request->getParameter('id');
        $researcher = $this->service->getResearcher($id);
        if (!$researcher) {
            $this->forward404('Researcher not found');
        }
        $adminId = $this->getUser()->getAttribute('user_id');
        $this->service->approveResearcher($id, $adminId);
        DB::table('user')->where('id', $researcher->user_id)->update(['active' => 1]);

        // Close the access request this registration opened.
        //
        // Registration creates an access_request alongside the researcher record
        // (ResearchService::registerResearcher). Rejection resolved it, setting
        // it to 'denied' with the reviewer and timestamp - but approval did not
        // touch it at all, so every approved researcher left a request sitting in
        // the queue as pending, permanently. Each one reads as outstanding work
        // that nobody can clear, and a review queue that cannot be emptied stops
        // being trusted.
        //
        // Mirrors the reject path exactly, including the guard on 'pending' so a
        // request already resolved by another route is not overwritten.
        DB::table('access_request')
            ->where('user_id', $researcher->user_id)
            ->where('request_type', 'researcher')
            ->where('status', 'pending')
            ->update([
                'status' => 'approved',
                'reviewed_by' => $adminId,
                'reviewed_at' => date('Y-m-d H:i:s'),
            ]);

        // Send approval email
        $this->sendResearcherEmail('approved', $researcher);
        $this->getUser()->setFlash('success', 'Researcher approved and account activated');
        $this->redirect('research/viewResearcher?id=' . $id);
    }

    public function executeRejectResearcher($request)
    {
        if (!$this->getUser()->isAuthenticated() || !$this->getUser()->isAdministrator()) {
            $this->getUser()->setFlash('error', 'Administrator access required');
            $this->redirect('@homepage');
        }
        $id = (int) $request->getParameter('id');
        $researcher = $this->service->getResearcher($id);
        if (!$researcher) {
            $this->forward404('Researcher not found');
        }
        $reason = $request->getParameter('reason', '');
        $adminId = $this->getUser()->getAttribute('user_id');
        
        // Move to audit table
        DB::table('research_researcher_audit')->insert([
            'original_id' => $researcher->id,
            'user_id' => $researcher->user_id,
            'title' => $researcher->title,
            'first_name' => $researcher->first_name,
            'last_name' => $researcher->last_name,
            'email' => $researcher->email,
            'phone' => $researcher->phone,
            'affiliation_type' => $researcher->affiliation_type,
            'institution' => $researcher->institution,
            'department' => $researcher->department,
            'position' => $researcher->position,
            'research_interests' => $researcher->research_interests,
            'current_project' => $researcher->current_project,
            'orcid_id' => $researcher->orcid_id,
            'id_type' => $researcher->id_type,
            'id_number' => $researcher->id_number,
            'status' => 'rejected',
            'rejection_reason' => $reason,
            'archived_by' => $adminId,
            'archived_at' => date('Y-m-d H:i:s'),
            'original_created_at' => $researcher->created_at,
            'original_updated_at' => $researcher->updated_at,
        ]);
        
        // Delete from main table
        DB::table('research_researcher')->where('id', $id)->delete();

        // Deactivate the user account
        DB::table('user')->where('id', $researcher->user_id)->update(['active' => 0]);
        
        // Update access request to rejected
        DB::table('access_request')
            ->where('user_id', $researcher->user_id)
            ->where('request_type', 'researcher')
            ->where('status', 'pending')
            ->update([
                'status' => 'denied',
                'reviewed_by' => $adminId,
                'reviewed_at' => date('Y-m-d H:i:s'),
                'review_notes' => $reason,
            ]);
        
        // Send rejection email
        $this->sendResearcherEmail('rejected', $researcher, $reason);
        $this->getUser()->setFlash('success', 'Researcher registration rejected and archived');
        $this->redirect('research/researchers');
    }

    public function executeAdminResetPassword($request)
    {
        if (!$this->getUser()->isAuthenticated() || !$this->getUser()->isAdministrator()) {
            $this->getUser()->setFlash('error', 'Administrator access required');
            $this->redirect('@homepage');
        }
        // POST only: a link or image on another page could otherwise reset the password.
        $this->forward404Unless($request->isMethod('post'));
        $researcherId = (int) $request->getParameter('id');
        $researcher = $this->service->getResearcher($researcherId);
        if (!$researcher) {
            $this->forward404('Researcher not found');
        }
        $newPassword = substr(str_shuffle('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'), 0, 12);
        // Argon2id over plaintext, empty salt (migration P4, 2026-06-15) - was a
        // raw sha1() that AuthService could not verify.
        $ph = $this->atomCompatiblePassword($newPassword);
        DB::table('user')->where('id', $researcher->user_id)->update([
            'password_hash' => $ph['password_hash'],
            'salt' => $ph['salt'],
        ]);
        $this->getUser()->setFlash('success', "Password reset. New password: <strong>{$newPassword}</strong>");
        $this->redirect('research/viewResearcher?id=' . $researcherId);
    }

    // =========================================================================
    // CHECK-IN/CHECK-OUT
    // =========================================================================

    public function executeCheckIn($request)
    {
        $this->requireReadingRoomStaff();
        $bookingId = (int) $request->getParameter('id');
        DB::table('research_booking')->where('id', $bookingId)->update([
            'checked_in_at' => date('Y-m-d H:i:s'),
            'status' => 'confirmed',
        ]);
        $this->getUser()->setFlash('success', 'Researcher checked in');
        $this->redirect('research/viewBooking?id=' . $bookingId);
    }

    public function executeCheckOut($request)
    {
        $this->requireReadingRoomStaff();
        $bookingId = (int) $request->getParameter('id');
        DB::table('research_booking')->where('id', $bookingId)->update([
            'checked_out_at' => date('Y-m-d H:i:s'),
            'status' => 'completed',
        ]);
        DB::table('research_material_request')
            ->where('booking_id', $bookingId)
            ->where('status', '!=', 'returned')
            ->update(['status' => 'returned', 'returned_at' => date('Y-m-d H:i:s')]);
        $this->getUser()->setFlash('success', 'Researcher checked out');
        $this->redirect('research/bookings');
    }

    /**
     * AJAX: Add item to collection.
     */
    public function executeAddToCollection($request)
    {
        $this->getResponse()->setContentType('application/json');
        
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Not authenticated']));
        }
        
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        
        if (!$researcher || $researcher->status !== 'approved') {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Not an approved researcher']));
        }
        
        $collectionId = (int) $request->getParameter('collection_id');
        $objectId = (int) $request->getParameter('object_id');
        $notes = $request->getParameter('notes', '');
        
        // Verify collection belongs to researcher
        $collection = DB::table('research_collection')
            ->where('id', $collectionId)
            ->where('researcher_id', $researcher->id)
            ->first();
        
        if (!$collection) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Evidence set not found.']));
        }
        
        // Check if already in collection
        $exists = DB::table('research_collection_item')
            ->where('collection_id', $collectionId)
            ->where('object_id', $objectId)
            ->exists();
        
        if ($exists) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'This record is already in that evidence set.']));
        }
        
        // Add to collection
        try {
            $this->service->addToCollection($collectionId, $objectId, $notes);
            return $this->renderText(json_encode(['success' => true, 'message' => 'Item added to collection']));
        } catch (Exception $e) {
            return $this->renderText(json_encode(['success' => false, 'error' => $e->getMessage()]));
        }
    }

    /**
     * AJAX: Create collection and optionally add item.
     */
    public function executeCreateCollectionAjax($request)
    {
        $this->getResponse()->setContentType('application/json');
        
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Not authenticated']));
        }
        
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        
        if (!$researcher || $researcher->status !== 'approved') {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Not an approved researcher']));
        }
        
        $name = trim($request->getParameter('name'));
        $description = trim($request->getParameter('description', ''));
        $objectId = (int) $request->getParameter('object_id');
        
        if (empty($name)) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Collection name is required']));
        }
        
        try {
            $collectionId = $this->service->createCollection($researcher->id, [
                'name' => $name,
                'description' => $description,
                        'is_public' => $request->getParameter('is_public') ? 1 : 0,
            ]);
            
            // If object_id provided, add it to the new collection
            if ($objectId > 0) {
                $this->service->addToCollection($collectionId, $objectId);
            }
            
            return $this->renderText(json_encode([
                'success' => true, 
                'message' => 'Collection created',
                'collection_id' => $collectionId,
            ]));
        } catch (Exception $e) {
            return $this->renderText(json_encode(['success' => false, 'error' => $e->getMessage()]));
        }
    }

    /**
     * Generate Finding Aid PDF for a collection.
     */
    public function executeGenerateFindingAid($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }
        
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        
        if (!$researcher || $researcher->status !== 'approved') {
            $this->getUser()->setFlash('error', 'Not authorized');
            $this->redirect('research/workspace');
        }
        
        $collectionId = (int) $request->getParameter('id');
        $includeDescendants = $request->getParameter('include_descendants', 1);
        
        $data = $this->service->getCollectionFindingAidData($collectionId, $researcher->id);
        
        if (!$data) {
            $this->getUser()->setFlash('error', 'Collection not found');
            $this->redirect('research/workspace');
        }
        
        $this->data = $data;
        $this->includeDescendants = $includeDescendants;
        
        // Set for PDF output
        $this->setLayout(false);
        $this->getResponse()->setContentType('text/html');
	}

    /**
     * AJAX: Search items for Tom Select dropdown.
     */
    public function executeSearchItems($request)
    {
        $this->getResponse()->setContentType('application/json');
        
        $query = trim($request->getParameter('q', ''));
        if (strlen($query) < 2) {
            return $this->renderText(json_encode(['items' => []]));
        }
        
        $items = DB::table('information_object as io')
            ->leftJoin('information_object_i18n as ioi', function($join) {
                $join->on('io.id', '=', 'ioi.id')
                     ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->leftJoin('slug as s', 'io.id', '=', 's.object_id')
            ->where('io.id', '!=', 1) // Exclude root
            ->where(function($q) use ($query) {
                $q->where('ioi.title', 'LIKE', '%' . $query . '%')
                  ->orWhere('io.identifier', 'LIKE', '%' . $query . '%');
            })
            ->select('io.id', 'io.identifier', 'ioi.title', 's.slug')
            ->orderBy('ioi.title')
            ->limit(20)
            ->get()
            ->map(function($item) {
                // Check if has children
                $hasChildren = \Illuminate\Database\Capsule\Manager::table('information_object')
                    ->where('parent_id', $item->id)
                    ->exists();
                return [
                    'id' => $item->id,
                    'title' => $item->title ?: 'Untitled [' . $item->id . ']',
                    'identifier' => $item->identifier,
                    'slug' => $item->slug,
                    'has_children' => $hasChildren,
                ];
            })
            ->toArray();
        
        return $this->renderText(json_encode(['items' => $items]));
    }

    /**
     * AJAX: Search entities by type for Tom Select dropdown.
     */
    public function executeSearchEntities($request)
    {
        $this->getResponse()->setContentType('application/json');
        $query = trim($request->getParameter('q', ''));
        $type = $request->getParameter('type', 'information_object');
        if (strlen($query) < 2) {
            return $this->renderText(json_encode(['items' => []]));
        }

        $items = [];
        if ($type === 'actor') {
            $items = DB::table('actor_i18n as ai')
                ->leftJoin('slug as s', 'ai.id', '=', 's.object_id')
                ->where('ai.culture', \AtomExtensions\Helpers\CultureHelper::getCulture())
                ->where('ai.authorized_form_of_name', 'LIKE', '%' . $query . '%')
                ->select('ai.id', 'ai.authorized_form_of_name as title', 's.slug')
                ->orderBy('ai.authorized_form_of_name')
                ->limit(20)->get()->toArray();
        } elseif ($type === 'repository') {
            $items = DB::table('repository_i18n as ri')
                ->leftJoin('slug as s', 'ri.id', '=', 's.object_id')
                ->where('ri.culture', \AtomExtensions\Helpers\CultureHelper::getCulture())
                ->where('ri.authorized_form_of_name', 'LIKE', '%' . $query . '%')
                ->select('ri.id', 'ri.authorized_form_of_name as title', 's.slug')
                ->orderBy('ri.authorized_form_of_name')
                ->limit(20)->get()->toArray();
        } elseif ($type === 'researcher') {
            $items = DB::table('research_researcher')
                ->where('status', 'approved')
                ->where(function ($q) use ($query) {
                    $q->where('email', 'LIKE', '%' . $query . '%')
                      ->orWhere('first_name', 'LIKE', '%' . $query . '%')
                      ->orWhere('last_name', 'LIKE', '%' . $query . '%')
                      ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", ['%' . $query . '%']);
                })
                ->select('id', 'first_name', 'last_name', 'email', 'institution')
                ->orderBy('last_name')
                ->limit(20)->get()->map(function ($r) {
                    return (object) [
                        'id' => $r->id,
                        'title' => $r->first_name . ' ' . $r->last_name,
                        'email' => $r->email,
                        'institution' => $r->institution,
                        'slug' => null,
                    ];
                })->toArray();
        } elseif ($type === 'collection') {
            $userId = $this->getUser()->getAttribute('user_id');
            $researcher = $this->service->getResearcherByUserId((int) $userId);
            $researcherId = $researcher ? $researcher->id : 0;
            $items = DB::table('research_collection')
                ->where('researcher_id', $researcherId)
                ->where('name', 'LIKE', '%' . $query . '%')
                ->select('id', 'name as title', 'description')
                ->orderBy('name')
                ->limit(20)->get()->map(function ($c) {
                    return (object) ['id' => $c->id, 'title' => $c->title, 'slug' => null];
                })->toArray();
        } elseif ($type === 'saved_search') {
            $userId = $this->getUser()->getAttribute('user_id');
            $researcher = $this->service->getResearcherByUserId((int) $userId);
            $researcherId = $researcher ? $researcher->id : 0;
            $items = DB::table('research_saved_search')
                ->where('researcher_id', $researcherId)
                ->where('name', 'LIKE', '%' . $query . '%')
                ->select('id', 'name as title')
                ->orderBy('name')
                ->limit(20)->get()->map(function ($s) {
                    return (object) ['id' => $s->id, 'title' => $s->title, 'slug' => null];
                })->toArray();
        } elseif ($type === 'project') {
            $userId = $this->getUser()->getAttribute('user_id');
            $researcher = $this->service->getResearcherByUserId((int) $userId);
            $researcherId = $researcher ? $researcher->id : 0;
            $items = DB::table('research_project')
                ->where(function ($q) use ($researcherId) {
                    $q->where('owner_id', $researcherId)
                      ->orWhereExists(function ($sub) use ($researcherId) {
                          $sub->select(DB::raw(1))
                              ->from('research_project_collaborator')
                              ->whereColumn('research_project_collaborator.project_id', 'research_project.id')
                              ->where('research_project_collaborator.researcher_id', $researcherId);
                      });
                })
                ->where('title', 'LIKE', '%' . $query . '%')
                ->select('id', 'title')
                ->orderBy('title')
                ->limit(20)->get()->map(function ($p) {
                    return (object) ['id' => $p->id, 'title' => $p->title, 'slug' => null];
                })->toArray();
        } elseif ($type === 'snapshot') {
            $userId = $this->getUser()->getAttribute('user_id');
            $researcher = $this->service->getResearcherByUserId((int) $userId);
            $researcherId = $researcher ? $researcher->id : 0;
            $items = DB::table('research_snapshot as rs')
                ->join('research_project as rp', 'rs.project_id', '=', 'rp.id')
                ->where('rp.owner_id', $researcherId)
                ->where('rs.title', 'LIKE', '%' . $query . '%')
                ->select('rs.id', 'rs.title')
                ->orderBy('rs.title')
                ->limit(20)->get()->map(function ($s) {
                    return (object) ['id' => $s->id, 'title' => $s->title, 'slug' => null];
                })->toArray();
        } elseif ($type === 'annotation') {
            $userId = $this->getUser()->getAttribute('user_id');
            $researcher = $this->service->getResearcherByUserId((int) $userId);
            $researcherId = $researcher ? $researcher->id : 0;
            $items = DB::table('research_annotation')
                ->where('researcher_id', $researcherId)
                ->where(function ($q) use ($query) {
                    $q->where('title', 'LIKE', '%' . $query . '%')
                      ->orWhere('content', 'LIKE', '%' . $query . '%')
                      ->orWhere('annotation_type', 'LIKE', '%' . $query . '%');
                })
                ->select('id', DB::raw("COALESCE(NULLIF(title, ''), CONCAT(annotation_type, ': ', LEFT(content, 60))) as title"))
                ->orderByDesc('created_at')
                ->limit(20)->get()->map(function ($a) {
                    return (object) ['id' => $a->id, 'title' => $a->title, 'slug' => null];
                })->toArray();
        } elseif ($type === 'assertion') {
            $userId = $this->getUser()->getAttribute('user_id');
            $researcher = $this->service->getResearcherByUserId((int) $userId);
            $researcherId = $researcher ? $researcher->id : 0;
            $items = DB::table('research_assertion')
                ->where('researcher_id', $researcherId)
                ->where(function ($q) use ($query) {
                    $q->where('predicate', 'LIKE', '%' . $query . '%')
                      ->orWhere('subject_label', 'LIKE', '%' . $query . '%')
                      ->orWhere('object_label', 'LIKE', '%' . $query . '%');
                })
                ->select('id', DB::raw("CONCAT(COALESCE(subject_label,''), ' ', predicate, ' ', COALESCE(object_label,'')) as title"))
                ->orderByDesc('created_at')
                ->limit(20)->get()->map(function ($a) {
                    return (object) ['id' => $a->id, 'title' => $a->title, 'slug' => null];
                })->toArray();
        } elseif ($type === 'bibliography') {
            $userId = $this->getUser()->getAttribute('user_id');
            $researcher = $this->service->getResearcherByUserId((int) $userId);
            $researcherId = $researcher ? $researcher->id : 0;
            $items = DB::table('research_bibliography')
                ->where('researcher_id', $researcherId)
                ->where('name', 'LIKE', '%' . $query . '%')
                ->select('id', 'name as title')
                ->orderBy('name')
                ->limit(20)->get()->map(function ($b) {
                    return (object) ['id' => $b->id, 'title' => $b->title, 'slug' => null];
                })->toArray();
        } elseif ($type === 'accession') {
            $items = DB::table('accession as a')
                ->leftJoin('accession_i18n as ai', function ($j) { $j->on('a.id', '=', 'ai.id')->where('ai.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture()); })
                ->where(function ($q) use ($query) {
                    $q->where('a.identifier', 'LIKE', '%' . $query . '%')
                      ->orWhere('ai.title', 'LIKE', '%' . $query . '%');
                })
                ->select('a.id', 'a.identifier', 'ai.title')
                ->orderBy('a.identifier')
                ->limit(20)->get()->map(function ($i) {
                    return (object) ['id' => $i->id, 'title' => $i->title ?: $i->identifier, 'slug' => null];
                })->toArray();
        } else {
            // Default: information_object (use existing searchItems logic)
            $items = DB::table('information_object as io')
                ->leftJoin('information_object_i18n as ioi', function ($j) { $j->on('io.id', '=', 'ioi.id')->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture()); })
                ->leftJoin('slug as s', 'io.id', '=', 's.object_id')
                ->where('io.id', '!=', 1)
                ->where(function ($q) use ($query) {
                    $q->where('ioi.title', 'LIKE', '%' . $query . '%')
                      ->orWhere('io.identifier', 'LIKE', '%' . $query . '%');
                })
                ->select('io.id', 'ioi.title', 'io.identifier', 's.slug')
                ->orderBy('ioi.title')->limit(20)->get()->toArray();
        }

        return $this->renderText(json_encode(['items' => array_values(array_map(function ($i) {
            $o = is_object($i) ? $i : (object) $i;
            $item = ['id' => $o->id ?? null, 'title' => $o->title ?? 'Untitled', 'slug' => $o->slug ?? null];
            if (isset($o->email)) { $item['email'] = $o->email; }
            if (isset($o->institution)) { $item['institution'] = $o->institution; }
            if (isset($o->identifier)) { $item['identifier'] = $o->identifier; }
            if (isset($o->description)) { $item['description'] = $o->description; }
            return $item;
        }, $items))]));
    }

    /**
     * Request renewal of expired researcher status
     */
    public function executeRenewal($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);

        if (!$this->researcher) {
            $this->redirect('research/register');
        }

        // Only allow renewal for expired or soon-to-expire
        if (!in_array($this->researcher->status, ['expired', 'approved'])) {
            $this->getUser()->setFlash('error', 'Renewal not available for your current status');
            $this->redirect('research/profile');
        }

        if ($request->isMethod('post')) {
            $reason = trim($request->getParameter('reason', ''));

            // Create renewal request via access_request
            $requestId = DB::table('access_request')->insertGetId([
                'request_type' => 'researcher',
                'scope_type' => 'renewal',
                'user_id' => $userId,
                'reason' => $reason ?: 'Researcher registration renewal request',
                'status' => 'pending',
                'created_at' => date('Y-m-d H:i:s'),

            ]);

            $this->emailStaff('notify_new_researcher', 'Researcher renewal request',
                "A researcher has asked to renew their registration.\n\n"
                . 'Name: ' . $this->researcher->first_name . ' ' . $this->researcher->last_name . "\n"
                . 'Email: ' . $this->researcher->email . "\n"
                . 'Reason: ' . ($reason ?: '-') . "\n\n"
                . "Review it at:\n" . \sfConfig::get('app_siteBaseUrl', '') . '/index.php/security/request/' . $requestId);

            $this->getUser()->setFlash('success', 'Renewal request submitted. You will be notified when reviewed.');
            $this->redirect('research/profile');
        }
    }

    // =========================================================================
    // ORCID INTEGRATION
    // =========================================================================

    /**
     * Initiate ORCID OAuth connection.
     */
    public function executeOrcidConnect($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);

        if (!$researcher) {
            $this->getUser()->setFlash('error', 'You must be a registered researcher');
            $this->redirect('research/register');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/OrcidService.php';
        $orcidService = new OrcidService();

        if (!$orcidService->isConfiguredFor($researcher->id)) {
            $this->getUser()->setFlash('error', 'ORCID is not configured. Add your own ORCID client credentials under Connect & Sync, or contact the administrator.');
            $this->redirect('research/orcid');
        }

        $state = $orcidService->generateState();
        $this->getUser()->setAttribute('orcid_state', $state);

        $authUrl = $orcidService->getAuthorizationUrlFor($researcher->id, $state);
        $this->redirect($authUrl);
    }

    /**
     * ORCID OAuth callback.
     */
    public function executeOrcidCallback($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $code = $request->getParameter('code');
        $state = $request->getParameter('state');
        $error = $request->getParameter('error');

        if ($error) {
            $this->getUser()->setFlash('error', 'ORCID authorization was cancelled or failed');
            $this->redirect('research/profile');
        }

        if (!$code || !$state) {
            $this->getUser()->setFlash('error', 'Invalid ORCID callback');
            $this->redirect('research/profile');
        }

        // Validate CSRF state token
        $savedState = $this->getUser()->getAttribute('orcid_state');
        $this->getUser()->setAttribute('orcid_state', null);

        if (!$savedState || $state !== $savedState) {
            $this->getUser()->setFlash('error', 'Invalid state token. Please try again.');
            $this->redirect('research/profile');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/OrcidService.php';
        $orcidService = new OrcidService();

        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);

        if (!$researcher) {
            $this->getUser()->setFlash('error', 'Researcher profile not found');
            $this->redirect('research/profile');
        }

        if (!$orcidService->isConfiguredFor($researcher->id)) {
            $this->getUser()->setFlash('error', 'ORCID integration is not configured');
            $this->redirect('research/orcid');
        }

        $result = $orcidService->verifyOrcidFor($researcher->id, $code);

        if (isset($result['error'])) {
            $this->getUser()->setFlash('error', $result['error']);
        } else {
            $this->getUser()->setFlash('success', 'ORCID connected successfully: ' . $result['orcid_id']);
        }

        $this->redirect('research/profile');
    }

    /**
     * Disconnect ORCID from researcher profile.
     */
    public function executeOrcidDisconnect($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);

        if (!$researcher) {
            $this->redirect('research/register');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/OrcidService.php';
        $orcidService = new OrcidService();

        $result = $orcidService->disconnectOrcid($researcher->id);

        if ($result['success']) {
            $this->getUser()->setFlash('success', 'ORCID disconnected');
        } else {
            $this->getUser()->setFlash('error', $result['error'] ?? 'Failed to disconnect ORCID');
        }

        $this->redirect('research/profile');
    }

    /**
     * ORCID hub - link status, per-researcher credentials state, and the
     * Connect & Sync / Pull-profile / Disconnect actions in one place.
     */
    public function executeOrcid($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) {
            $this->redirect('research/register');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/OrcidService.php';
        $orcid = new OrcidService();

        $this->link           = $orcid->getLink($this->researcher->id);
        $this->isConfigured   = $orcid->isConfiguredFor($this->researcher->id);
        // researcher_orcid_credential ships with this plugin's migration, which
        // has not run on every instance. Querying it unguarded is a hard 500 on
        // /research/orcid - and only when signed in, so an anonymous check sees
        // the login page at HTTP 200 and reads as healthy. A feature list is the
        // right fallback here: no credentials stored is exactly what an absent
        // table means to this page.
        $this->cred = \AhgCore\Core\AhgDb::hasOptionalTable('researcher_orcid_credential')
            ? \Illuminate\Database\Capsule\Manager::table('researcher_orcid_credential')
                ->where('researcher_id', $this->researcher->id)->first()
            : null;
        $this->hasCredentials = (bool) $this->cred;
    }

    /**
     * Save (or show the form for) a researcher's own ORCID client credentials.
     */
    public function executeOrcidCredentials($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) {
            $this->redirect('research/register');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/OrcidService.php';
        $orcid = new OrcidService();

        if ($request->isMethod('post')) {
            $clientId     = trim((string) $request->getParameter('client_id', ''));
            $clientSecret = trim((string) $request->getParameter('client_secret', ''));
            $apiBase      = trim((string) $request->getParameter('api_base', '')) ?: null;

            $existing = \Illuminate\Database\Capsule\Manager::table('researcher_orcid_credential')
                ->where('researcher_id', $this->researcher->id)->first();

            // Client ID always required; secret required only on first save
            // (blank secret on edit keeps the stored one).
            if ($clientId === '' || ($clientSecret === '' && !$existing)) {
                $this->getUser()->setFlash('error', 'ORCID Client ID and Client Secret are both required.');
                $this->redirect('research/orcidCredentials');
            }

            $orcid->saveCredentials($this->researcher->id, $clientId, $clientSecret, null, $apiBase);
            $this->getUser()->setFlash('success', 'ORCID credentials saved. You can now Connect & Sync.');
            $this->redirect('research/orcid');
        }

        // GET - show the form (client_id only; the secret is never echoed back).
        $this->cred = \Illuminate\Database\Capsule\Manager::table('researcher_orcid_credential')
            ->where('researcher_id', $this->researcher->id)->first();
    }

    /**
     * Remove a researcher's stored ORCID client credentials.
     */
    public function executeOrcidClearCredentials($request)
    {
        if (!$request->isMethod('post')) {
            $this->forward404();
        }
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) {
            $this->redirect('research/register');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/OrcidService.php';
        (new OrcidService())->clearCredentials($researcher->id);

        $this->getUser()->setFlash('success', 'ORCID credentials removed.');
        $this->redirect('research/orcid');
    }

    /**
     * Pull the researcher's public ORCID profile (tokenless) into their record.
     */
    public function executeOrcidPullProfile($request)
    {
        if (!$request->isMethod('post')) {
            $this->forward404();
        }
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) {
            $this->redirect('research/register');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/OrcidService.php';
        $orcid = new OrcidService();

        try {
            $profile = $orcid->pullProfile($researcher->id);
            if ($profile) {
                $this->getUser()->setFlash('success', 'Profile updated from ORCID.');
            } else {
                $this->getUser()->setFlash('error', 'Could not read a public ORCID record (check the iD, or ORCID may be unavailable).');
            }
        } catch (\Throwable $e) {
            $this->getUser()->setFlash('error', $e->getMessage());
        }

        $this->redirect('research/orcid');
    }

    /**
     * Tokenless public ORCID lookup (JSON) used by the Fetch-from-ORCID button
     * on the register/profile forms. Per-session rate-guarded (20 / 60s).
     */
    public function executeOrcidFetchPublic($request)
    {
        $this->setLayout(false);
        $this->setTemplate(false);
        header('Content-Type: application/json; charset=utf-8');

        $now  = time();
        $hits = array_values(array_filter(
            (array) $this->getUser()->getAttribute('orcid_fetch_hits', []),
            fn ($t) => $t > $now - 60
        ));
        if (count($hits) >= 20) {
            echo json_encode(['ok' => false, 'error' => 'Rate limit exceeded - please wait a moment.']);

            return sfView::NONE;
        }
        $hits[] = $now;
        $this->getUser()->setAttribute('orcid_fetch_hits', $hits);

        $orcidId = (string) ($request->getParameter('orcid_id') ?? $request->getParameter('orcid') ?? '');

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/OrcidService.php';
        $profile = (new OrcidService())->fetchPublicRecord($orcidId);

        if (!$profile) {
            echo json_encode(['ok' => false, 'error' => 'No public ORCID record found for that iD.']);

            return sfView::NONE;
        }

        echo json_encode(['ok' => true, 'profile' => $profile]);

        return sfView::NONE;
    }

    // =========================================================================
    // ADMIN: RESEARCHER TYPES
    // =========================================================================

    /**
     * List and manage researcher types.
     */
    public function executeAdminTypes($request)
    {
        if (!$this->getUser()->isAuthenticated() || !$this->getUser()->isAdministrator()) {
            $this->getUser()->setFlash('error', 'Administrator access required');
            $this->redirect('@homepage');
        }

        $this->types = $this->service->getResearcherTypes();

        if ($request->isMethod('post') && $request->getParameter('form_action') === 'delete_type') {
            $typeId = (int) $request->getParameter('type_id');
            $inUse = DB::table('research_researcher')->where('researcher_type_id', $typeId)->exists();
            if ($inUse) {
                $this->getUser()->setFlash('error', 'Cannot delete - type is assigned to researchers');
            } else {
                DB::table('research_researcher_type_i18n')->where('id', $typeId)->delete();
                DB::table('research_researcher_type')->where('id', $typeId)->delete();
                $this->getUser()->setFlash('success', 'Researcher type deleted');
            }
            $this->redirect('research/adminTypes');
        }
    }

    /**
     * Edit or create researcher type.
     */
    public function executeEditResearcherType($request)
    {
        if (!$this->getUser()->isAuthenticated() || !$this->getUser()->isAdministrator()) {
            $this->getUser()->setFlash('error', 'Administrator access required');
            $this->redirect('@homepage');
        }

        $id = (int) $request->getParameter('id');
        $this->type = $id ? $this->service->getResearcherType($id) : null;
        $this->isNew = !$this->type;

        if ($request->isMethod('post')) {
            $data = [
                'name' => $request->getParameter('name'),
                'code' => $request->getParameter('code'),
                'description' => $request->getParameter('description'),
                'max_booking_days_advance' => (int) $request->getParameter('max_booking_days_advance', 14),
                'max_booking_hours_per_day' => (int) $request->getParameter('max_booking_hours_per_day', 4),
                'max_materials_per_booking' => (int) $request->getParameter('max_materials_per_booking', 10),
                'can_remote_access' => $request->getParameter('can_remote_access') ? 1 : 0,
                'can_request_reproductions' => $request->getParameter('can_request_reproductions') ? 1 : 0,
                'can_export_data' => $request->getParameter('can_export_data') ? 1 : 0,
                'requires_id_verification' => $request->getParameter('requires_id_verification') ? 1 : 0,
                'auto_approve' => $request->getParameter('auto_approve') ? 1 : 0,
                'expiry_months' => (int) $request->getParameter('expiry_months', 12),
                'priority_level' => (int) $request->getParameter('priority_level', 5),
                'is_active' => $request->getParameter('is_active') ? 1 : 0,
                'sort_order' => (int) $request->getParameter('sort_order', 100),
            ];

            if ($id && $this->type) {
                $this->service->updateResearcherType($id, $data);
                $this->getUser()->setFlash('success', 'Researcher type updated');
            } else {
                $this->service->createResearcherType($data);
                $this->getUser()->setFlash('success', 'Researcher type created');
            }

            $this->redirect('research/adminTypes');
        }
    }

    // =========================================================================
    // RESEARCH PROJECTS
    // =========================================================================

    /**
     * List researcher's projects.
     */
    public function executeProjects($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);

        if (!$this->researcher) {
            $this->redirect('research/register');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new ProjectService();

        $this->projects = $projectService->getProjects($this->researcher->id, [
            'status' => $request->getParameter('status'),
        ]);

        // Handle project creation
        $this->createError = null;
        $this->old = [];
        if ($request->isMethod('post') && $request->getParameter('form_action') === 'create') {
            $start = $request->getParameter('start_date');
            $end = $request->getParameter('expected_end_date');
            if ($start && $end && $end < $start) {
                // Re-show the dialog with the error and everything typed.
                $this->createError = 'The expected end date is before the start date.';
                $this->old = $request->getPostParameters();
                return sfView::SUCCESS;
            }
            try {
                $projectId = $projectService->createProject($this->researcher->id, [
                    'title' => $request->getParameter('title'),
                    'description' => $request->getParameter('description'),
                    'project_type' => $request->getParameter('project_type', 'personal'),
                    'institution' => $request->getParameter('institution'),
                    'start_date' => $request->getParameter('start_date'),
                    'expected_end_date' => $request->getParameter('expected_end_date'),
                ]);
                $this->getUser()->setFlash('success', 'Project created');
                $this->redirect('research/viewProject?id=' . $projectId);
            } catch (\sfStopException $stop) {
                throw $stop;
            } catch (Exception $e) {
                $this->getUser()->setFlash('error', $e->getMessage());
            }
        }
    }

    /**
     * View project details.
     */
    public function executeViewProject($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);

        if (!$this->researcher) {
            $this->redirect('research/register');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new ProjectService();

        $projectId = (int) $request->getParameter('id');
        $this->project = $projectService->getProject($projectId, $this->researcher->id);

        if (!$this->project) {
            $this->forward404('Project not found');
        }

        // ODRL enforcement
        $odrl = $this->enforceOdrl('project', $projectId, $this->researcher->id, 'use');
        if ($odrl && !$odrl['permitted']) { $this->redirect('research/dashboard'); }

        // The template shows the ceiling on the upload box, so it must come from
        // the same place the action enforces it - a form advertising 20 MB while
        // php.ini caps at 8 sends people into a failure with no explanation.
        $this->documentMaxBytes = $this->projectDocumentMaxBytes();
        $this->documentMaxLabel = $this->formatBytes($this->documentMaxBytes);

        $this->collaborators = $projectService->getCollaborators($projectId);
        // Notes left through a share link by people outside the portal (see executeExternalAccess).
        $this->externalNotes = DB::table('research_activity_log')
            ->where('project_id', $projectId)->where('activity_type', 'external_note')
            ->orderBy('created_at', 'desc')->get()
            ->map(fn ($r) => (object) ((json_decode($r->details ?? '', true) ?: []) + ['created_at' => $r->created_at]))
            ->all();
        $this->resources = DB::table('research_project_resource')
            ->where('project_id', $projectId)
            ->orderBy('added_at', 'desc')
            ->get()->toArray();
        $this->milestones = DB::table('research_project_milestone')
            ->where('project_id', $projectId)
            ->orderBy('sort_order')
            ->get()->toArray();
        $this->activities = DB::table('research_activity_log')
            ->where('project_id', $projectId)
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get()->toArray();

        $this->clipboardItems = DB::table('research_clipboard_project as cp')
            ->leftJoin('information_object_i18n as i', function ($join) {
                $join->on('cp.object_id', '=', 'i.id')->where('i.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->leftJoin('slug', function ($join) {
                $join->on('cp.object_id', '=', 'slug.object_id');
            })
            ->where('cp.project_id', $projectId)
            ->select('cp.*', 'i.title as object_title', 'slug.slug as object_slug')
            ->orderByDesc('cp.is_pinned')
            ->orderByDesc('cp.created_at')
            ->get()->toArray();

        // Handle POST actions
        if ($request->isMethod('post')) {
            $action = $request->getParameter('form_action');

            if ($action === 'add_resource') {
                try {
                    $projectService->addResource($projectId, [
                        'resource_type' => $request->getParameter('resource_type', 'external_link'),
                        'object_id' => $request->getParameter('object_id') ? (int) $request->getParameter('object_id') : null,
                        'external_url' => $request->getParameter('external_url'),
                        'title' => $request->getParameter('title'),
                        'description' => $request->getParameter('notes'),
                    ], (int) $this->researcher->id);
                    $this->getUser()->setFlash('success', 'Resource linked');
                } catch (\Exception $e) {
                    $this->getUser()->setFlash('error', 'Failed to add resource: ' . $e->getMessage());
                }
                $this->redirect('/research/project/' . $projectId);
            }

            if ($action === 'remove_resource') {
                try {
                    DB::table('research_project_resource')
                        ->where('id', (int) $request->getParameter('resource_id'))
                        ->where('project_id', $projectId)
                        ->delete();
                    $this->getUser()->setFlash('success', 'Resource removed');
                } catch (\Exception $e) {
                    $this->getUser()->setFlash('error', 'Failed to remove resource');
                }
                $this->redirect('/research/project/' . $projectId);
            }
        }
    }

    /**
     * Edit project.
     */
    /**
     * The largest document a researcher may attach to a project, in bytes.
     *
     * Admin-settable (AHG Settings > Research), because the right ceiling is a
     * local policy question - disk, what researchers actually deposit, and what
     * the PHP config permits - not something to hardcode.
     *
     * Clamped to what PHP will actually accept: a limit above upload_max_filesize
     * or post_max_size is a promise the interface cannot keep, and the failure
     * mode is the ugly one - the request never reaches this action, so the
     * cataloguer gets an empty POST rather than a size message.
     */
    private function projectDocumentMaxBytes(): int
    {
        $configuredMb = 20;

        // AtomExtensions, not AtomFramework. The class really is
        // AtomExtensions\Services\AhgSettingsService - getting the namespace wrong
        // here did two things, neither of them visibly:
        //
        //   class_exists() returned false, so the admin-configurable limit was never
        //   read and 20 MB was used regardless of the setting; and
        //
        //   on an instance running the generated ahgRuntimePlugin, the autoload
        //   attempt re-included a file whose class that plugin had already declared,
        //   fataling with "Cannot declare class ... because the name is already in
        //   use" - a 500 on the whole project page, not a quiet default.
        if (class_exists('\AtomExtensions\Services\AhgSettingsService')) {
            $configuredMb = (int) \AtomExtensions\Services\AhgSettingsService::getInt('research_document_max_mb', 20);
        }

        if ($configuredMb < 1) {
            $configuredMb = 1;
        }

        $limit = $configuredMb * 1024 * 1024;

        foreach (['upload_max_filesize', 'post_max_size'] as $directive) {
            $bytes = $this->phpSizeToBytes((string) ini_get($directive));

            if ($bytes > 0 && $bytes < $limit) {
                $limit = $bytes;
            }
        }

        return $limit;
    }

    /**
     * "8M" / "512K" / "1G" as a byte count. ini_get returns the shorthand.
     */
    private function phpSizeToBytes(string $value): int
    {
        $value = trim($value);

        if ('' === $value) {
            return 0;
        }

        $unit = strtolower($value[strlen($value) - 1]);
        $number = (int) $value;

        return match ($unit) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => (int) $value,
        };
    }

    /**
     * Resolve the researcher and project, or stop.
     *
     * getProject() returns null when this researcher may not see the project,
     * so it is the authorisation gate as well as the fetch - the same one
     * executeViewProject relies on.
     *
     * @return array{0: object, 1: object, 2: ProjectService}
     */
    private function requireProjectAccess($request): array
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $researcher = $this->service->getResearcherByUserId($this->getUser()->getAttribute('user_id'));

        if (!$researcher) {
            $this->redirect('research/register');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new ProjectService();

        $projectId = (int) $request->getParameter('id');
        $project = $projectService->getProject($projectId, $researcher->id);

        if (!$project) {
            $this->forward404('Project not found');
        }

        return [$researcher, $project, $projectService];
    }

    /**
     * Attach an external source to a project by URL.
     *
     * research_project_resource already modelled this - external_url, link_type,
     * link_metadata have been on the table all along - but nothing in the
     * interface ever wrote them, so a researcher could not cite anything that
     * was not already in the archive.
     */
    public function executeProjectAddLink($request)
    {
        [$researcher, $project, $projectService] = $this->requireProjectAccess($request);

        if (!$request->isMethod('post')) {
            $this->redirect('research/viewProject?id=' . $project->id);
        }

        $url = trim((string) $request->getParameter('external_url'));

        // Accept only http(s). filter_var alone would pass javascript: and
        // data:, which are stored and then rendered as an href.
        $valid = filter_var($url, FILTER_VALIDATE_URL)
            && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);

        if (!$valid) {
            $this->getUser()->setFlash('error', $this->context->i18n->__('Enter a valid http or https address.'));
            $this->redirect('research/viewProject?id=' . $project->id);
        }

        $projectService->addResource($project->id, [
            'resource_type' => 'external_link',
            'external_url' => mb_substr($url, 0, 1000),
            'link_type' => $request->getParameter('link_type') ?: 'other',
            'title' => mb_substr(trim((string) $request->getParameter('title')) ?: $url, 0, 500),
            'description' => trim((string) $request->getParameter('description')) ?: null,
            'tags' => mb_substr(trim((string) $request->getParameter('tags')), 0, 500) ?: null,
        ], $researcher->id);

        $projectService->logActivity($project->id, $researcher->id, 'resource_added', 'Linked an external source');
        $this->getUser()->setFlash('notice', $this->context->i18n->__('External source linked.'));
        $this->redirect('research/viewProject?id=' . $project->id);
    }

    /**
     * Attach an uploaded document to a project.
     *
     * Validation is the framework's FileValidationService, not a hand-rolled
     * check: it tests the extension allowlist, the size, and the MIME from magic
     * bytes rather than the browser's claim. Written by hand here it would be
     * the sixth copy of that logic in this repository.
     */
    public function executeProjectUploadDocument($request)
    {
        [$researcher, $project, $projectService] = $this->requireProjectAccess($request);

        if (!$request->isMethod('post')) {
            $this->redirect('research/viewProject?id=' . $project->id);
        }

        $maxBytes = $this->projectDocumentMaxBytes();
        $file = $_FILES['document'] ?? null;

        // An empty $_FILES with a POST that arrived is the signature of a body
        // over post_max_size: PHP discards it before the script runs. Say so,
        // rather than "no file selected", which sends the researcher looking in
        // the wrong place.
        if (null === $file || UPLOAD_ERR_NO_FILE === ($file['error'] ?? UPLOAD_ERR_NO_FILE)) {
            $message = empty($_POST) && 'POST' === ($_SERVER['REQUEST_METHOD'] ?? '')
                ? $this->context->i18n->__('That file was too large for the server to accept. The limit is %1%.', ['%1%' => $this->formatBytes($maxBytes)])
                : $this->context->i18n->__('Choose a file to upload.');

            $this->getUser()->setFlash('error', $message);
            $this->redirect('research/viewProject?id=' . $project->id);
        }

        if (UPLOAD_ERR_OK !== $file['error']) {
            $this->getUser()->setFlash('error', in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? $this->context->i18n->__('That file is larger than the %1% limit.', ['%1%' => $this->formatBytes($maxBytes)])
                : $this->context->i18n->__('The upload did not complete. Please try again.'));
            $this->redirect('research/viewProject?id=' . $project->id);
        }

        $allowed = ['pdf', 'doc', 'docx', 'odt', 'rtf', 'txt', 'md', 'csv', 'xls', 'xlsx', 'ods', 'ppt', 'pptx', 'odp', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'tif', 'tiff', 'zip'];

        // AtomExtensions, not AtomFramework. src/Services carries BOTH namespaces
        // (38 classes under one, 30 under the other), so it has to be checked per
        // class rather than assumed. Naming the wrong one made class_exists() false
        // here, which skipped validation silently - and on an instance running the
        // generated runtime plugin the autoload attempt re-declared a class that
        // plugin already had, fataling AFTER the file was moved into place but
        // BEFORE the row was written. An orphaned upload with no record of it.
        if (class_exists('\AtomExtensions\Services\FileValidationService')) {
            $check = \AtomExtensions\Services\FileValidationService::validateUpload($file, [
                'allowed_extensions' => $allowed,
                'max_size' => $maxBytes,
                'validate_mime' => true,
            ]);

            if (empty($check['valid'])) {
                $this->getUser()->setFlash('error', implode(' ', $check['errors'] ?? [$this->context->i18n->__('That file was refused.')]));
                $this->redirect('research/viewProject?id=' . $project->id);
            }
        } elseif ($file['size'] > $maxBytes) {
            $this->getUser()->setFlash('error', $this->context->i18n->__('That file is larger than the %1% limit.', ['%1%' => $this->formatBytes($maxBytes)]));
            $this->redirect('research/viewProject?id=' . $project->id);
        }

        $uploadDir = sfConfig::get('sf_root_dir') . '/uploads/research/project-documents/' . $project->id;

        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
            $this->getUser()->setFlash('error', $this->context->i18n->__('The upload directory could not be created.'));
            $this->redirect('research/viewProject?id=' . $project->id);
        }

        // Stored name is generated, never the browser's: the original is kept in
        // file_name for display and download only.
        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        $stored = 'doc_' . $researcher->id . '_' . time() . '_' . bin2hex(random_bytes(4)) . ($ext ? '.' . $ext : '');

        if (!move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $stored)) {
            $this->getUser()->setFlash('error', $this->context->i18n->__('The file could not be saved.'));
            $this->redirect('research/viewProject?id=' . $project->id);
        }

        $mime = null;

        if (function_exists('finfo_open') && false !== $finfo = finfo_open(FILEINFO_MIME_TYPE)) {
            $mime = finfo_file($finfo, $uploadDir . '/' . $stored) ?: null;
            finfo_close($finfo);
        }

        $original = (string) $file['name'];

        if (class_exists('\AtomExtensions\Services\FileValidationService')) {
            $original = \AtomExtensions\Services\FileValidationService::sanitizeFilename($original);
        }

        $projectService->addResource($project->id, [
            'resource_type' => 'document',
            'title' => mb_substr(trim((string) $request->getParameter('title')) ?: $original, 0, 500),
            'description' => trim((string) $request->getParameter('description')) ?: null,
            'tags' => mb_substr(trim((string) $request->getParameter('tags')), 0, 500) ?: null,
            'file_path' => 'uploads/research/project-documents/' . $project->id . '/' . $stored,
            'file_name' => mb_substr($original, 0, 255),
            'file_size' => (int) $file['size'],
            'mime_type' => $mime ? mb_substr($mime, 0, 127) : null,
        ], $researcher->id);

        $projectService->logActivity($project->id, $researcher->id, 'resource_added', 'Uploaded a document');
        $this->getUser()->setFlash('notice', $this->context->i18n->__('Document uploaded.'));
        $this->redirect('research/viewProject?id=' . $project->id);
    }

    /**
     * Detach a linked source or uploaded document from a project.
     *
     * The resource is re-checked against the project rather than trusted from
     * the request: without that, any researcher with access to any project could
     * delete a resource belonging to another by guessing its id.
     */
    public function executeProjectRemoveResource($request)
    {
        [$researcher, $project, $projectService] = $this->requireProjectAccess($request);

        if (!$request->isMethod('post')) {
            $this->redirect('research/viewProject?id=' . $project->id);
        }

        $resourceId = (int) $request->getParameter('resource_id');

        $owned = DB::table('research_project_resource')
            ->where('id', $resourceId)
            ->where('project_id', $project->id)
            ->exists();

        if (!$owned) {
            $this->forward404('No such resource on this project.');
        }

        $projectService->removeResource($resourceId);
        $projectService->logActivity($project->id, $researcher->id, 'resource_removed', 'Removed a project resource');
        $this->getUser()->setFlash('notice', $this->context->i18n->__('Removed.'));
        $this->redirect('research/viewProject?id=' . $project->id);
    }

    /**
     * Bytes as something a person reads. Mirrors FileValidationService's own
     * formatting so a limit reads the same wherever it is shown.
     */
    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1024 * 1024 * 1024) {
            return round($bytes / (1024 * 1024 * 1024), 1) . ' GB';
        }

        if ($bytes >= 1024 * 1024) {
            return round($bytes / (1024 * 1024)) . ' MB';
        }

        return round($bytes / 1024) . ' KB';
    }

    public function executeEditProject($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);

        if (!$this->researcher) {
            $this->redirect('research/register');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new ProjectService();

        $projectId = (int) $request->getParameter('id');
        $this->project = $projectService->getProject($projectId, $this->researcher->id);

        if (!$this->project) {
            $this->forward404('Project not found');
        }

        // Only owner can edit
        if ($this->project->owner_id != $this->researcher->id) {
            $this->getUser()->setFlash('error', 'Only the project owner can edit');
            $this->redirect('research/viewProject?id=' . $projectId);
        }

        if ($request->isMethod('post')) {
            try {
                $projectService->updateProject($projectId, [
                    'title' => $request->getParameter('title'),
                    'description' => $request->getParameter('description'),
                    'project_type' => $request->getParameter('project_type'),
                    'institution' => $request->getParameter('institution'),
                    'supervisor' => $request->getParameter('supervisor'),
                    'funding_source' => $request->getParameter('funding_source'),
                    'start_date' => $request->getParameter('start_date'),
                    'expected_end_date' => $request->getParameter('expected_end_date'),
                    'status' => $request->getParameter('status'),
                    'visibility' => $request->getParameter('visibility'),
                ]);
                $this->getUser()->setFlash('success', 'Project updated');
                $this->redirect('/research/project/' . $projectId);
            } catch (\sfStopException $stop) {
                throw $stop;
            } catch (\Exception $e) {
                $this->getUser()->setFlash('error', 'Failed to update: ' . $e->getMessage());
                $this->redirect('/research/project/' . $projectId . '/edit');
            }
        }
    }

    /**
     * Manage project collaborators.
     */
    public function executeProjectCollaborators($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);

        if (!$this->researcher) {
            $this->redirect('research/register');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new ProjectService();

        $projectId = (int) $request->getParameter('id');
        $this->project = $projectService->getProject($projectId, $this->researcher->id);

        if (!$this->project) {
            $this->forward404('Project not found');
        }

        $this->collaborators = $projectService->getCollaborators($projectId);

        // Handle remove collaborator
        if ($request->isMethod('post') && $request->getParameter('form_action') === 'remove') {
            $collaboratorId = (int) $request->getParameter('collaborator_id');
            DB::table('research_project_collaborator')
                ->where('id', $collaboratorId)
                ->where('project_id', $projectId)
                ->delete();
            $this->getUser()->setFlash('success', 'Collaborator removed');
            $this->redirect('research/projectCollaborators?id=' . $projectId);
        }
    }

    /**
     * Invite collaborator to project.
     */
    public function executeInviteCollaborator($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);

        if (!$this->researcher) {
            $this->redirect('research/register');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new ProjectService();

        $projectId = (int) $request->getParameter('id');
        $this->project = $projectService->getProject($projectId, $this->researcher->id);

        if (!$this->project || $this->project->owner_id != $this->researcher->id) {
            $this->getUser()->setFlash('error', 'Only project owner can invite collaborators');
            $this->redirect('research/projects');
        }

        if ($request->isMethod('post')) {
            $researcherId = (int) $request->getParameter('researcher_id');
            $email = trim($request->getParameter('email'));
            $externalEmail = trim($request->getParameter('external_email', ''));
            $role = $request->getParameter('role', 'contributor');

            $invitedResearcher = null;

            // Try by researcher_id first (Tom Select selection)
            if ($researcherId) {
                $invitedResearcher = DB::table('research_researcher')
                    ->where('id', $researcherId)
                    ->first();
            }

            // Fallback to email lookup
            if (!$invitedResearcher && $email) {
                $invitedResearcher = DB::table('research_researcher')
                    ->where('email', $email)
                    ->first();
            }

            // Handle external invite (not a registered researcher)
            if (!$invitedResearcher && $externalEmail) {
                // Send external invitation email with link to register
                $this->sendCollaboratorInviteEmail(null, $externalEmail, $this->project, $this->researcher, $role, true);
                $this->getUser()->setFlash('success', 'Registration invitation sent to ' . $externalEmail . '. They must register as a researcher first.');
                $this->redirect('/research/project/' . $projectId);
                return;
            }

            if (!$invitedResearcher) {
                $this->getUser()->setFlash('error', 'No researcher found. Try inviting them via external email.');
            } else if ($invitedResearcher->id == $this->researcher->id) {
                $this->getUser()->setFlash('error', 'You cannot invite yourself');
            } else {
                $result = $projectService->inviteCollaborator($projectId, (int) $invitedResearcher->id, $role, (int) $this->researcher->id);

                if (isset($result['error'])) {
                    $this->getUser()->setFlash('error', $result['error']);
                } else {
                    // Send invitation email
                    $this->sendCollaboratorInviteEmail($invitedResearcher, $invitedResearcher->email, $this->project, $this->researcher, $role, false);
                    $this->getUser()->setFlash('success', 'Invitation sent to ' . $invitedResearcher->email);
                    $this->redirect('/research/project/' . $projectId);
                }
            }
        }
    }

    /**
     * Accept collaboration invitation.
     */
    public function executeAcceptInvitation($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);

        if (!$researcher) {
            $this->redirect('research/register');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new ProjectService();

        $token = $request->getParameter('token');
        $result = $projectService->acceptInvitation($token, $researcher->id);

        if (isset($result['error'])) {
            $this->getUser()->setFlash('error', $result['error']);
            $this->redirect('research/projects');
        }

        $this->getUser()->setFlash('success', 'You have joined the project');
        $this->redirect('research/viewProject?id=' . $result['project_id']);
    }

    // =========================================================================
    // REPRODUCTION REQUESTS
    // =========================================================================

    /**
     * List reproduction requests.
     */
    public function executeReproductions($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);

        if (!$this->researcher) {
            $this->redirect('research/register');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ReproductionService.php';
        $reproductionService = new ReproductionService();

        $this->requests = $reproductionService->getRequests($this->researcher->id, [
            'status' => $request->getParameter('status'),
        ]);
    }

    /**
     * Create new reproduction request.
     */
    public function executeNewReproduction($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);

        if (!$this->researcher || $this->researcher->status !== 'approved') {
            $this->getUser()->setFlash('error', 'Must be an approved researcher');
            $this->redirect('research/dashboard');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ReproductionService.php';
        $reproductionService = new ReproductionService();

        if ($request->isMethod('post')) {
            // ODRL enforcement - check all items in the reproduction request
            $itemIds = $request->getParameter('item_ids');
            if ($itemIds && is_array($itemIds)) {
                foreach ($itemIds as $objectId) {
                    $odrl = $this->enforceOdrl('archival_description', (int) $objectId, $this->researcher->id, 'reproduce');
                    if ($odrl && !$odrl['permitted']) {
                        $this->redirect('research/reproductions');
                        return;
                    }
                }
            }
            // Check first item too
            $firstItemId = $request->getParameter('first_item_id');
            if ($firstItemId) {
                $odrl = $this->enforceOdrl('archival_description', (int) $firstItemId, $this->researcher->id, 'reproduce');
                if ($odrl && !$odrl['permitted']) {
                    $this->redirect('research/reproductions');
                    return;
                }
            }

            try {
                $newId = $reproductionService->createRequest($this->researcher->id, [
                    'purpose' => $request->getParameter('purpose'),
                    'intended_use' => $request->getParameter('intended_use'),
                    'publication_details' => $request->getParameter('publication_details'),
                    'delivery_method' => $request->getParameter('delivery_method', 'digital'),
                    'urgency' => $request->getParameter('urgency', 'normal'),
                    'special_instructions' => $request->getParameter('special_instructions'),
                ]);

                // Add first item if provided
                $firstItemId = $request->getParameter('first_item_id');
                if ($firstItemId) {
                    $reproductionService->addItem($newId, [
                        'object_id' => (int) $firstItemId,
                        'reproduction_type' => $request->getParameter('first_item_type', 'digital_scan'),
                        'format' => $request->getParameter('first_item_format', 'pdf'),
                        'specifications' => $request->getParameter('first_item_specs'),
                        'quantity' => 1,
                    ]);
                }

                $this->getUser()->setFlash('success', 'Reproduction request created');
                $this->redirect('/research/reproduction/' . $newId);
            } catch (\sfStopException $stop) {
                throw $stop;
            } catch (\Exception $e) {
                $this->getUser()->setFlash('error', 'Failed to create request: ' . $e->getMessage());
            }
        }
    }

    /**
     * View reproduction request details.
     */
    /** Staff steps on a reproduction request: quote, payment, delivery, completion. */
    protected function processReproduction($request, string $action, int $requestId, $svc): void
    {
        $req = DB::table('research_reproduction_request')->where('id', $requestId)->first();
        $userId = $this->getCurrentUserId();

        if ('send_quote' === $action) {
            $amount = round((float) $request->getParameter('amount'), 2);
            DB::table('research_reproduction_request')->where('id', $requestId)->update([
                'final_cost'     => $amount,
                'currency'       => $req->currency ?: 'ZAR',
                'invoice_number' => $req->invoice_number ?: $svc->generateInvoiceNumber($requestId),
                'invoice_date'   => date('Y-m-d'),
                'admin_notes'    => trim((string) $request->getParameter('admin_notes')) ?: $req->admin_notes,
                'updated_at'     => date('Y-m-d H:i:s'),
            ]);
            // Nothing to pay: straight to production.
            $svc->updateStatus($requestId, $amount > 0 ? 'awaiting_payment' : 'in_production', $userId, $amount > 0 ? 'Quote sent: R' . number_format($amount, 2) : 'No charge');
            $sent = $this->emailReproduction($requestId, $amount > 0
                ? 'Your reproduction request {reference} has been quoted at R' . number_format($amount, 2) . ". Please pay quoting the reference; we will start once payment is received.\n\n" . trim((string) $request->getParameter('admin_notes'))
                : 'Your reproduction request {reference} has been approved at no charge and is now in production.');
            $this->getUser()->setFlash('success', $amount > 0 ? 'Quote sent' . ($sent ? ' and emailed.' : '.') : 'No charge: the request is in production.');
        } elseif ('record_payment' === $action) {
            $svc->recordPayment($requestId, [
                'reference' => trim((string) $request->getParameter('payment_reference')),
                'method'    => (string) $request->getParameter('payment_method'),
                'date'      => $request->getParameter('payment_date') ?: date('Y-m-d'),
                'amount'    => $req->final_cost,
            ]);
            $this->getUser()->setFlash('success', 'Payment recorded; the request is in production.');
        } elseif ('deliver_file' === $action) {
            $itemId = (int) $request->getParameter('item_id');
            $file = $_FILES['delivery_file'] ?? null;
            if (!DB::table('research_reproduction_item')->where('id', $itemId)->where('request_id', $requestId)->exists()) {
                $this->forward404('Item not found');
            }
            if (!$file || UPLOAD_ERR_OK !== ($file['error'] ?? UPLOAD_ERR_NO_FILE)) {
                $this->getUser()->setFlash('error', 'Choose the file to deliver.');

                return;
            }
            // Outside the web root: files are only served through the token download.
            $dir = $this->config('sf_root_dir') . '/downloads/reproductions/' . $requestId;
            if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
                $this->getUser()->setFlash('error', 'The delivery folder could not be created.');

                return;
            }
            $name = basename($file['name']);
            $path = $dir . '/' . uniqid('rf_') . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $name);
            if (!move_uploaded_file($file['tmp_name'], $path)) {
                $this->getUser()->setFlash('error', 'The file could not be stored.');

                return;
            }
            $svc->uploadFile($itemId, [
                'file_name' => $name, 'file_path' => $path, 'file_size' => filesize($path),
                'mime_type' => mime_content_type($path) ?: 'application/octet-stream', 'checksum' => hash_file('sha256', $path),
            ]);
            $svc->completeItem($itemId);
            $this->getUser()->setFlash('success', 'File delivered for this item.');
        } elseif ('complete_request' === $action) {
            $svc->updateStatus($requestId, 'completed', $userId, 'Delivered');
            $sent = $this->emailReproduction($requestId, "Your reproduction request {reference} is ready. Sign in and open the request to download your files; the links stay valid for 30 days.\n\n{link}");
            $this->getUser()->setFlash('success', 'Request completed' . ($sent ? ' and the researcher emailed.' : '.'));
        }
    }

    /** Email the researcher who made a reproduction request. */
    protected function emailReproduction(int $requestId, string $message): bool
    {
        $r = DB::table('research_reproduction_request as q')->join('research_researcher as r', 'r.id', '=', 'q.researcher_id')
            ->where('q.id', $requestId)->select('r.first_name', 'r.last_name', 'r.email', 'q.reference_number')->first();
        if (!$r || empty($r->email)) {
            return false;
        }
        $base = rtrim((string) \sfConfig::get('app_siteBaseUrl', ''), '/');

        return (bool) $this->sendTemplatedEmail($r->email, 'reproduction_update', [
            'name' => trim($r->first_name . ' ' . $r->last_name),
            'reference' => $r->reference_number,
            'link' => $base . '/index.php/research/reproduction/' . $requestId,
        ], 'Your reproduction request ' . $r->reference_number, "Dear {name},\n\n" . $message . "\n\nBest regards,\nThe Archive Team");
    }

    /** Download a delivered reproduction file: its researcher or staff, with an unexpired token. */
    public function executeReproductionDownload($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ReproductionService.php';
        $svc = new ReproductionService();
        $file = $svc->getFileByToken((string) $request->getParameter('token'));
        if (!$file || !is_file($file->file_path)) {
            $this->forward404('File not found or the link has expired');
        }
        $owner = DB::table('research_reproduction_item as i')->join('research_reproduction_request as q', 'q.id', '=', 'i.request_id')
            ->where('i.id', $file->item_id)->value('q.researcher_id');
        $me = $this->service->getResearcherByUserId($this->getUser()->getAttribute('user_id'));
        if (!$this->isReadingRoomStaff() && (!$me || (int) $me->id !== (int) $owner)) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }
        $svc->recordDownload((int) $file->id);

        $response = $this->getResponse();
        $response->clearHttpHeaders();
        $response->setContentType($file->mime_type ?: 'application/octet-stream');
        $response->setHttpHeader('Content-Disposition', 'attachment; filename="' . str_replace('"', '', $file->file_name) . '"');
        $response->setHttpHeader('Content-Length', (string) filesize($file->file_path));
        $response->sendHttpHeaders();
        readfile($file->file_path);

        return sfView::NONE;
    }

    public function executeViewReproduction($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        $isStaff = $this->isReadingRoomStaff();

        // Staff review requests (the notification email links here) without a researcher record.
        if (!$this->researcher && !$isStaff) {
            $this->redirect('research/register');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ReproductionService.php';
        $reproductionService = new ReproductionService();

        $requestId = (int) $request->getParameter('id');
        // getRequest() takes no owner, so ownership is checked here: a researcher sees only their own.
        $this->reproductionRequest = $reproductionService->getRequest($requestId);
        $isOwner = $this->reproductionRequest && $this->researcher
            && (int) $this->reproductionRequest->researcher_id === (int) $this->researcher->id;

        if (!$this->reproductionRequest || (!$isOwner && !$isStaff)) {
            $this->forward404('Request not found');
        }

        $this->items = $reproductionService->getItems($requestId);
        // Staff messages about this request (internal notes stay with staff).
        $this->messages = $this->loadLifecycleService()->getCorrespondence($requestId, 'reproduction', $isStaff);

        $this->isStaff = $isStaff;
        $this->deliveredFiles = [];
        foreach ($this->items as $it) {
            $this->deliveredFiles[$it->id] = $reproductionService->getFiles((int) $it->id);
        }

        // Staff processing: quote, payment, delivery, completion.
        $staffAction = $request->isMethod('post') ? (string) $request->getParameter('form_action') : '';
        if ($isStaff && in_array($staffAction, ['send_quote', 'record_payment', 'deliver_file', 'complete_request'], true)) {
            $this->processReproduction($request, $staffAction, $requestId, $reproductionService);
            $this->redirect('/research/reproduction/' . $requestId);
        }

        // Handle item actions: the owner's to make
        if ($request->isMethod('post')) {
            if (!$isOwner) {
                \AtomExtensions\Services\AclService::forwardUnauthorized();
            }
            $action = $request->getParameter('form_action');

            if ($action === 'add_item') {
                $objectId = (int) $request->getParameter('object_id');
                try {
                    $reproductionService->addItem($requestId, [
                        'object_id' => $objectId,
                        'reproduction_type' => $request->getParameter('reproduction_type', 'digital_scan'),
                        'format' => $request->getParameter('format'),
                        'size' => $request->getParameter('size'),
                        'resolution' => $request->getParameter('resolution'),
                        'color_mode' => $request->getParameter('color_mode', 'color'),
                        'quantity' => (int) $request->getParameter('quantity', 1),
                        'special_instructions' => $request->getParameter('special_instructions'),
                    ]);
                    $this->getUser()->setFlash('success', 'Item added');
                } catch (\Exception $e) {
                    $this->getUser()->setFlash('error', 'Failed to add item: ' . $e->getMessage());
                }
                $this->redirect('/research/reproduction/' . $requestId);
            }

            if ($action === 'remove_item') {
                $itemId = (int) $request->getParameter('item_id');
                if (!DB::table('research_reproduction_item')->where('id', $itemId)->where('request_id', $requestId)->exists()) {
                    $this->forward404('Item not found');
                }
                $reproductionService->removeItem($requestId, $itemId, $this->researcher->id);
                $this->getUser()->setFlash('success', 'Item removed');
                $this->redirect('/research/reproduction/' . $requestId);
            }

            if ($action === 'submit') {
                $result = $reproductionService->submitRequest($requestId, $this->researcher->id);
                if (isset($result['error'])) {
                    $this->getUser()->setFlash('error', $result['error']);
                } else {
                    $this->getUser()->setFlash('success', 'Request submitted');
                    // Send email to admin about reproduction request
                    try {
                        $baseUrl = \sfConfig::get('app_siteBaseUrl', '');
                        $this->sendTemplatedEmail(
                            $this->getAdminNotifyEmail(),
                            'reproduction_request',
                            [
                                'name' => 'Admin',
                                'researcher_name' => $this->researcher->first_name . ' ' . $this->researcher->last_name,
                                'reference_number' => $this->reproductionRequest->reference_number ?? 'N/A',
                                'purpose' => $this->reproductionRequest->purpose ?? '',
                                'delivery_method' => $this->reproductionRequest->delivery_method ?? '',
                                'review_url' => $baseUrl . '/index.php/research/reproduction/' . $requestId,
                            ],
                            'New Reproduction Request: ' . ($this->reproductionRequest->reference_number ?? ''),
                            "Dear {name},\n\nA new reproduction request has been submitted.\n\nResearcher: {researcher_name}\nReference: {reference_number}\nPurpose: {purpose}\nDelivery: {delivery_method}\n\nReview at: {review_url}\n\nBest regards,\nThe Archive Team"
                        );
                        // Also send confirmation to researcher
                        $this->sendTemplatedEmail(
                            $this->researcher->email,
                            'reproduction_confirmation',
                            [
                                'name' => $this->researcher->first_name . ' ' . $this->researcher->last_name,
                                'reference_number' => $this->reproductionRequest->reference_number ?? 'N/A',
                                'purpose' => $this->reproductionRequest->purpose ?? '',
                            ],
                            'Reproduction Request Received: ' . ($this->reproductionRequest->reference_number ?? ''),
                            "Dear {name},\n\nYour reproduction request ({reference_number}) has been received and is being reviewed.\n\nPurpose: {purpose}\n\nYou will be notified when it has been processed.\n\nBest regards,\nThe Archive Team"
                        );
                    } catch (\Exception $e) {
                        \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                        // Email sending is non-blocking
                    }
                }
                $this->redirect('/research/reproduction/' . $requestId);
            }
        }
    }

    // =========================================================================
    // BIBLIOGRAPHY MANAGEMENT
    // =========================================================================

    /**
     * List bibliographies.
     */
    public function executeBibliographies($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);

        if (!$this->researcher) {
            $this->redirect('research/register');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/BibliographyService.php';
        $bibliographyService = new BibliographyService();

        $this->bibliographies = $bibliographyService->getBibliographies($this->researcher->id);

        // Handle create
        if ($request->isMethod('post') && $request->getParameter('form_action') === 'create') {
            try {
                $bibliographyId = $bibliographyService->createBibliography($this->researcher->id, [
                    'name' => $request->getParameter('name'),
                    'description' => $request->getParameter('description'),
                    'citation_style' => $request->getParameter('citation_style', 'chicago'),
                ]);
                $this->getUser()->setFlash('success', 'Bibliography created');
                $this->redirect('research/viewBibliography?id=' . $bibliographyId);
            } catch (\sfStopException $stop) {
                throw $stop;
            } catch (Exception $e) {
                $this->getUser()->setFlash('error', $e->getMessage());
            }
        }
    }

    /**
     * View bibliography details.
     */
    public function executeViewBibliography($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);

        if (!$this->researcher) {
            $this->redirect('research/register');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/BibliographyService.php';
        $bibliographyService = new BibliographyService();

        $bibliographyId = (int) $request->getParameter('id');
        $this->bibliography = $bibliographyService->getBibliography($bibliographyId, $this->researcher->id);

        if (!$this->bibliography) {
            $this->forward404('Bibliography not found');
        }

        $this->entries = DB::table('research_bibliography_entry')
            ->where('bibliography_id', $bibliographyId)
            ->orderBy('sort_order')
            ->get()->toArray();

        // Handle actions
        if ($request->isMethod('post')) {
            $action = $request->getParameter('form_action');

            if ($action === 'add_entry') {
                $objectId = (int) $request->getParameter('object_id');
                if ($objectId) {
                    try {
                        $bibliographyService->addEntryFromObject($bibliographyId, $objectId);
                        $this->getUser()->setFlash('success', 'Entry added');
                    } catch (\Exception $e) {
                        $this->getUser()->setFlash('error', $e->getMessage());
                    }
                } else {
                    $this->getUser()->setFlash('error', 'Please select an archive item');
                }
                $this->redirect('research/viewBibliography?id=' . $bibliographyId);
            }

            if ($action === 'remove_entry') {
                $entryId = (int) $request->getParameter('entry_id');
                DB::table('research_bibliography_entry')
                    ->where('id', $entryId)
                    ->where('bibliography_id', $bibliographyId)
                    ->delete();
                $this->getUser()->setFlash('success', 'Entry removed');
                $this->redirect('research/viewBibliography?id=' . $bibliographyId);
            }

            if ($action === 'delete') {
                DB::table('research_bibliography_entry')->where('bibliography_id', $bibliographyId)->delete();
                DB::table('research_bibliography')->where('id', $bibliographyId)->delete();
                $this->getUser()->setFlash('success', 'Bibliography deleted');
                $this->redirect('research/bibliographies');
            }
        }
    }

    /**
     * Export bibliography in various formats.
     */
    public function executeExportBibliography($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);

        if (!$researcher) {
            $this->redirect('research/register');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/BibliographyService.php';
        $bibliographyService = new BibliographyService();

        $bibliographyId = (int) $request->getParameter('id');

        // SECURITY: verify the bibliography belongs to this researcher before
        // exporting - previously any researcher could export another's by id.
        if (!$bibliographyService->getBibliography($bibliographyId, $researcher->id)) {
            $this->forward404();
        }

        $format = $request->getParameter('format', 'ris');

        $mimeTypes = [
            'bibtex' => 'application/x-bibtex',
            'ris' => 'application/x-research-info-systems',
            'zotero' => 'application/rdf+xml',
            'mendeley' => 'application/json',
            'csl' => 'application/json',
        ];
        $extensions = [
            'bibtex' => 'bib',
            'ris' => 'ris',
            'zotero' => 'rdf',
            'mendeley' => 'json',
            'csl' => 'json',
        ];

        try {
            $content = match ($format) {
                'bibtex' => $bibliographyService->exportBibTeX($bibliographyId),
                'zotero' => $bibliographyService->exportZoteroRDF($bibliographyId),
                'mendeley' => $bibliographyService->exportMendeleyJSON($bibliographyId),
                'csl' => $bibliographyService->exportCSLJSON($bibliographyId),
                default => $bibliographyService->exportRIS($bibliographyId),
            };
        } catch (\Exception $e) {
            $this->getUser()->setFlash('error', 'Export failed: ' . $e->getMessage());
            $this->redirect('research/viewBibliography?id=' . $bibliographyId);
        }

        $mime = $mimeTypes[$format] ?? 'text/plain';
        $ext = $extensions[$format] ?? 'txt';
        $filename = 'bibliography-' . $bibliographyId . '.' . $ext;

        $this->getResponse()->setContentType($mime);
        $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="' . $filename . '"');

        return $this->renderText($content);
    }

    // =========================================================================
    // PRIVATE WORKSPACES (Enhanced)
    // =========================================================================

    /**
     * List researcher's workspaces.
     */
    public function executeWorkspaces($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);

        if (!$this->researcher) {
            $this->redirect('research/register');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/CollaborationService.php';
        $collaborationService = new CollaborationService();

        $this->workspaces = $collaborationService->getWorkspaces($this->researcher->id);

        // Handle create
        if ($request->isMethod('post') && $request->getParameter('form_action') === 'create') {
            $result = $collaborationService->createWorkspace($this->researcher->id, [
                'name' => $request->getParameter('name'),
                'description' => $request->getParameter('description'),
                'visibility' => $request->getParameter('visibility', 'private'),
            ]);

            if (isset($result['error'])) {
                $this->getUser()->setFlash('error', $result['error']);
            } else {
                $this->getUser()->setFlash('success', 'Workspace created');
                $this->redirect('research/viewWorkspace?id=' . $result['id']);
            }
        }
    }

    /**
     * View workspace details.
     */
    public function executeViewWorkspace($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);

        if (!$this->researcher) {
            $this->redirect('research/register');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/CollaborationService.php';
        $collaborationService = new CollaborationService();

        $workspaceId = (int) $request->getParameter('id');
        $this->workspaceData = $collaborationService->getWorkspace($workspaceId, $this->researcher->id);

        if (!$this->workspaceData) {
            $this->forward404('Workspace not found');
        }

        $this->members = $collaborationService->getMembers($workspaceId);
        $this->discussions = $collaborationService->getDiscussions($workspaceId);

        // Handle actions
        if ($request->isMethod('post')) {
            $action = $request->getParameter('form_action');

            if ($action === 'invite') {
                $email = trim($request->getParameter('email'));
                $role = $request->getParameter('role', 'member');

                // Look up researcher by email
                $invitee = $this->service->getResearcherByEmail($email);
                if (!$invitee) {
                    $this->getUser()->setFlash('error', 'No registered researcher found with email: ' . $email);
                } else {
                    $result = $collaborationService->addMember($workspaceId, (int) $invitee->id, $role, (int) $this->researcher->id);
                    if (isset($result['error'])) {
                        $this->getUser()->setFlash('error', $result['error']);
                    } else {
                        $this->getUser()->setFlash('success', 'Member invited');
                    }
                }
                $this->redirect('research/viewWorkspace?id=' . $workspaceId);
            }

            if ($action === 'create_discussion') {
                try {
                    $collaborationService->createDiscussion([
                        'workspace_id' => $workspaceId,
                        'researcher_id' => (int) $this->researcher->id,
                        'subject' => $request->getParameter('title'),
                        'content' => $request->getParameter('content'),
                    ]);
                    $this->getUser()->setFlash('success', 'Discussion created');
                } catch (\Exception $e) {
                    $this->getUser()->setFlash('error', $e->getMessage());
                }
                $this->redirect('/research/workspaces/' . $workspaceId);
            }

            if ($action === 'add_resource') {
                try {
                    $collaborationService->addResource($workspaceId, [
                        'resource_type' => $request->getParameter('resource_type'),
                        'resource_id' => $request->getParameter('resource_id') ? (int) $request->getParameter('resource_id') : null,
                        'external_url' => $request->getParameter('external_url'),
                        'title' => $request->getParameter('title'),
                        'description' => $request->getParameter('notes'),
                    ], (int) $this->researcher->id);
                    $this->getUser()->setFlash('success', 'Resource added');
                } catch (\Exception $e) {
                    $this->getUser()->setFlash('error', $e->getMessage());
                }
                $this->redirect('/research/workspaces/' . $workspaceId);
            }

            if ($action === 'edit_workspace') {
                DB::table('research_workspace')->where('id', $workspaceId)->update([
                    'name' => $request->getParameter('name'),
                    'description' => $request->getParameter('description'),
                    'visibility' => $request->getParameter('visibility', 'private'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                $this->getUser()->setFlash('success', 'Workspace updated');
                $this->redirect('/research/workspaces/' . $workspaceId);
            }

            if ($action === 'edit_discussion') {
                $discId = (int) $request->getParameter('discussion_id');
                DB::table('research_discussion')
                    ->where('id', $discId)->where('workspace_id', $workspaceId)
                    ->update([
                        'subject' => $request->getParameter('title'),
                        'content' => $request->getParameter('content'),
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                $this->getUser()->setFlash('success', 'Discussion updated');
                $this->redirect('/research/workspaces/' . $workspaceId);
            }

            if ($action === 'delete_discussion') {
                $discId = (int) $request->getParameter('discussion_id');
                DB::table('research_discussion')
                    ->where('id', $discId)->where('workspace_id', $workspaceId)->delete();
                $this->getUser()->setFlash('success', 'Discussion deleted');
                $this->redirect('/research/workspaces/' . $workspaceId);
            }

            if ($action === 'edit_resource') {
                $resId = (int) $request->getParameter('resource_id');
                $updateData = [
                    'title' => $request->getParameter('title'),
                    'description' => $request->getParameter('notes'),
                    'external_url' => $request->getParameter('external_url') ?: null,
                    'resource_type' => $request->getParameter('resource_type'),
                ];
                $newResId = $request->getParameter('new_resource_id');
                if ($newResId) {
                    $updateData['resource_id'] = (int) $newResId;
                }
                DB::table('research_workspace_resource')
                    ->where('id', $resId)->where('workspace_id', $workspaceId)
                    ->update($updateData);
                $this->getUser()->setFlash('success', 'Resource updated');
                $this->redirect('/research/workspaces/' . $workspaceId);
            }

            if ($action === 'remove_resource') {
                $resId = (int) $request->getParameter('resource_id');
                DB::table('research_workspace_resource')
                    ->where('id', $resId)->where('workspace_id', $workspaceId)->delete();
                $this->getUser()->setFlash('success', 'Resource removed');
                $this->redirect('/research/workspaces/' . $workspaceId);
            }

            if ($action === 'remove_member') {
                $memberId = (int) $request->getParameter('member_id');
                DB::table('research_workspace_member')
                    ->where('id', $memberId)->where('workspace_id', $workspaceId)->delete();
                $this->getUser()->setFlash('success', 'Member removed');
                $this->redirect('/research/workspaces/' . $workspaceId);
            }

            if ($action === 'change_role') {
                $memberId = (int) $request->getParameter('member_id');
                $newRole = $request->getParameter('role');
                DB::table('research_workspace_member')
                    ->where('id', $memberId)->where('workspace_id', $workspaceId)
                    ->update(['role' => $newRole]);
                $this->getUser()->setFlash('success', 'Role updated');
                $this->redirect('/research/workspaces/' . $workspaceId);
            }
        }
    }

    // =========================================================================
    // ADMIN: STATISTICS & ANALYTICS
    // =========================================================================

    /**
     * Admin statistics dashboard.
     */
    public function executeAdminStatistics($request)
    {
        if (!$this->getUser()->isAuthenticated() || !$this->getUser()->isAdministrator()) {
            $this->getUser()->setFlash('error', 'Administrator access required');
            $this->redirect('@homepage');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/StatisticsService.php';
        $statisticsService = new StatisticsService();

        $dateFrom = $request->getParameter('date_from', date('Y-m-01'));
        $dateTo = $request->getParameter('date_to', date('Y-m-d'));

        $this->stats = $statisticsService->getAdminStats($dateFrom, $dateTo);
        $this->mostViewed = $statisticsService->getMostViewedItems(10, $dateFrom, $dateTo);
        $this->mostCited = $statisticsService->getMostCitedItems(10, $dateFrom, $dateTo);
        $this->activeResearchers = $statisticsService->getActiveResearchers(10);

        // Chart data: registrations by month and bookings by room
        $this->vizData = [
            'registrations' => DB::table('research_researcher')
                ->whereBetween('created_at', [$dateFrom . ' 00:00:00', $dateTo . ' 23:59:59'])
                ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as period, COUNT(*) as count")
                ->groupByRaw("DATE_FORMAT(created_at, '%Y-%m')")
                ->orderBy('period')
                ->get()->toArray(),
            'bookings_by_room' => DB::table('research_booking as b')
                ->join('research_reading_room as rm', 'b.reading_room_id', '=', 'rm.id')
                ->whereBetween('b.created_at', [$dateFrom . ' 00:00:00', $dateTo . ' 23:59:59'])
                ->selectRaw('rm.name as room_name, COUNT(*) as count')
                ->groupBy('rm.name')
                ->orderByDesc('count')
                ->get()->toArray(),
        ];

        $this->dateFrom = $dateFrom;
        $this->dateTo = $dateTo;
    }

    // =========================================================================
    // API KEY MANAGEMENT
    // =========================================================================

    /**
     * Manage API keys.
     */
    public function executeApiKeys($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $userId = (int) $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);

        if (!$this->researcher || $this->researcher->status !== 'approved') {
            $this->getUser()->setFlash('error', 'Must be an approved researcher');
            $this->redirect('research/dashboard');
        }

        // ahg_api_key belongs to ahgAPIPlugin's migration and is absent on
        // instances where that has not run - a hard 500 on /research/profile/api-keys,
        // signed in only. An empty list is the honest answer: no table, no keys.
        $this->apiKeysAvailable = \AhgCore\Core\AhgDb::hasOptionalTable('ahg_api_key');

        $this->apiKeys = $this->apiKeysAvailable
            ? DB::table('ahg_api_key')
                ->where('user_id', $userId)
                ->orderByDesc('created_at')
                ->get()->toArray()
            : [];

        if ($request->isMethod('post')) {
            // A write against a table that is not there is the same 500 the read
            // above used to cause. Refuse the action and say why, rather than
            // letting the user submit a form whose backing store does not exist.
            if (!$this->apiKeysAvailable) {
                $this->getUser()->setFlash('error', 'API keys are unavailable on this instance: the API key store is not installed.');
                $this->redirect('research/apiKeys');
            }

            $action = $request->getParameter('form_action');

            if ($action === 'generate') {
                $name = trim($request->getParameter('name', 'API Key'));
                $permissions = $request->getParameter('permissions', []);
                $expiresAt = $request->getParameter('expires_at');

                $rawKey = bin2hex(random_bytes(32));
                $prefix = substr($rawKey, 0, 8);

                DB::table('ahg_api_key')->insert([
                    'user_id' => $userId,
                    'name' => $name,
                    'api_key' => $rawKey,
                    'api_key_prefix' => $prefix,
                    'scopes' => !empty($permissions) ? json_encode($permissions) : null,
                    'rate_limit' => 1000,
                    'expires_at' => $expiresAt ?: null,
                    'is_active' => 1,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);

                $this->getUser()->setFlash('success', 'API key generated. Key: <strong>' . $rawKey . '</strong> - Save this now, it will not be shown again.');
                $this->redirect('research/apiKeys');
            }

            if ($action === 'revoke') {
                $keyId = (int) $request->getParameter('key_id');
                DB::table('ahg_api_key')
                    ->where('id', $keyId)
                    ->where('user_id', $userId)
                    ->update(['is_active' => 0, 'updated_at' => date('Y-m-d H:i:s')]);
                $this->getUser()->setFlash('success', 'API key revoked');
                $this->redirect('research/apiKeys');
            }
        }
    }

    // =========================================================================
    // RETRIEVAL QUEUE MANAGEMENT
    // =========================================================================

    /**
     * Retrieval queue dashboard for staff.
     */
    public function executeRetrievalQueue($request)
    {
        $this->requireReadingRoomStaff();

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/RetrievalService.php';
        $retrievalService = new RetrievalService();

        $this->queueCounts = $retrievalService->getQueueCounts();
        $this->rooms = $this->service->getReadingRooms();

        $queueCode = $request->getParameter('queue', 'new');
        $queue = $retrievalService->getQueueByCode($queueCode);

        if ($queue) {
            $this->currentQueue = $queue;
            $this->requests = $retrievalService->getQueueRequests($queue->id);
        } else {
            $this->currentQueue = null;
            $this->requests = [];
        }

        // Handle status updates
        if ($request->isMethod('post')) {
            $action = $request->getParameter('form_action');
            $requestIds = $request->getParameter('request_ids', []);
            $userId = $this->getUser()->getAttribute('user_id');

            if ($action === 'update_status' && !empty($requestIds)) {
                $newStatus = $request->getParameter('new_status');
                $notes = $request->getParameter('notes');
                $count = $retrievalService->batchUpdateStatus($requestIds, $newStatus, $userId, $notes);
                $this->getUser()->setFlash('success', "{$count} request(s) updated");
            }

            $this->redirect('research/retrievalQueue?queue=' . $queueCode);
        }
    }

    /**
     * Print call slips.
     */
    public function executePrintCallSlips($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/RetrievalService.php';
        $retrievalService = new RetrievalService();

        $requestIds = $request->getParameter('ids');
        if (is_string($requestIds)) {
            $requestIds = array_map('intval', explode(',', $requestIds));
        }

        if (empty($requestIds)) {
            $this->getUser()->setFlash('error', 'No requests selected');
            $this->redirect('research/retrievalQueue');
        }

        $templateCode = $request->getParameter('template', 'call_slip_standard');
        $userId = $this->getUser()->getAttribute('user_id');

        // Mark as printed
        foreach ($requestIds as $requestId) {
            $retrievalService->markCallSlipPrinted($requestId, $userId);
        }

        // Generate print view
        $this->html = $retrievalService->renderBatchCallSlips($requestIds, $templateCode);
        $this->setLayout(false);
    }

    // =========================================================================
    // SEAT MANAGEMENT
    // =========================================================================

    /**
     * Manage reading room seats.
     */
    public function executeSeats($request)
    {
        if (!$this->getUser()->isAuthenticated() || !$this->getUser()->isAdministrator()) {
            $this->getUser()->setFlash('error', 'Administrator access required');
            $this->redirect('@homepage');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/SeatService.php';
        $seatService = new SeatService();

        $roomId = (int) $request->getParameter('room_id');
        $this->rooms = $this->service->getReadingRooms(false);
        $this->currentRoom = $roomId ? $this->service->getReadingRoom($roomId) : null;

        if ($roomId) {
            $this->seats = $seatService->getSeatsForRoom($roomId, false);
            $this->occupancy = $seatService->getRoomOccupancy($roomId);
        } else {
            $this->seats = [];
            $this->occupancy = null;
        }

        if ($request->isMethod('post')) {
            $action = $request->getParameter('form_action');

            if ($action === 'create') {
                $seatService->createSeat([
                    'reading_room_id' => $roomId,
                    'seat_number' => $request->getParameter('seat_number'),
                    'seat_label' => $request->getParameter('seat_label'),
                    'seat_type' => $request->getParameter('seat_type', 'standard'),
                    'zone' => $request->getParameter('zone'),
                    'has_power' => $request->getParameter('has_power') ? 1 : 0,
                    'has_lamp' => $request->getParameter('has_lamp') ? 1 : 0,
                    'has_computer' => $request->getParameter('has_computer') ? 1 : 0,
                    'notes' => $request->getParameter('notes'),
                ]);
                $this->getUser()->setFlash('success', 'Seat created');
            }

            if ($action === 'bulk_create') {
                $pattern = $request->getParameter('pattern');
                $seatType = $request->getParameter('seat_type', 'standard');
                $zone = $request->getParameter('zone');
                $count = $seatService->bulkCreateSeats($roomId, $pattern, $seatType, $zone);
                $this->getUser()->setFlash('success', "{$count} seat(s) created");
            }

            if ($action === 'update') {
                $seatId = (int) $request->getParameter('seat_id');
                $seatService->updateSeat($seatId, [
                    'seat_number' => $request->getParameter('seat_number'),
                    'seat_label' => $request->getParameter('seat_label'),
                    'seat_type' => $request->getParameter('seat_type'),
                    'zone' => $request->getParameter('zone'),
                    'has_power' => $request->getParameter('has_power') ? 1 : 0,
                    'has_lamp' => $request->getParameter('has_lamp') ? 1 : 0,
                    'has_computer' => $request->getParameter('has_computer') ? 1 : 0,
                    'is_active' => $request->getParameter('is_active') ? 1 : 0,
                    'notes' => $request->getParameter('notes'),
                ]);
                $this->getUser()->setFlash('success', 'Seat updated');
            }

            if ($action === 'delete') {
                $seatId = (int) $request->getParameter('seat_id');
                $seatService->deleteSeat($seatId);
                $this->getUser()->setFlash('success', 'Seat deactivated');
            }

            $this->redirect('research/seats?room_id=' . $roomId);
        }
    }

    /**
     * Seat assignment for a booking.
     */
    public function executeAssignSeat($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/SeatService.php';
        $seatService = new SeatService();

        $bookingId = (int) $request->getParameter('booking_id');
        $this->booking = $this->service->getBooking($bookingId);

        if (!$this->booking) {
            $this->forward404('Booking not found');
        }

        $this->availableSeats = $seatService->getAvailableSeats(
            $this->booking->reading_room_id,
            $this->booking->booking_date,
            $this->booking->start_time,
            $this->booking->end_time
        );

        $this->currentAssignment = $seatService->getSeatAssignment($bookingId);

        if ($request->isMethod('post')) {
            $action = $request->getParameter('form_action');
            $userId = $this->getUser()->getAttribute('user_id');

            if ($action === 'assign') {
                $seatId = (int) $request->getParameter('seat_id');
                try {
                    $seatService->assignSeat($bookingId, $seatId, $userId);
                    $this->getUser()->setFlash('success', 'Seat assigned');
                } catch (Exception $e) {
                    $this->getUser()->setFlash('error', $e->getMessage());
                }
            }

            if ($action === 'release') {
                $seatService->releaseSeat($bookingId, $userId);
                $this->getUser()->setFlash('success', 'Seat released');
            }

            if ($action === 'auto_assign') {
                $assignmentId = $seatService->autoAssignSeat($bookingId, [], $userId);
                if ($assignmentId) {
                    $this->getUser()->setFlash('success', 'Seat auto-assigned');
                } else {
                    $this->getUser()->setFlash('error', 'No available seats');
                }
            }

            $this->redirect('research/viewBooking?id=' . $bookingId);
        }
    }

    /**
     * Get seat map data (AJAX).
     */
    public function executeSeatMap($request)
    {
        $this->getResponse()->setContentType('application/json');

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/SeatService.php';
        $seatService = new SeatService();

        $roomId = (int) $request->getParameter('room_id');
        $date = $request->getParameter('date', date('Y-m-d'));
        $time = $request->getParameter('time', date('H:i:s'));

        $seatMap = $seatService->getSeatMapData($roomId, $date, $time);

        return $this->renderText(json_encode([
            'success' => true,
            'seats' => $seatMap,
        ]));
    }

    // =========================================================================
    // EQUIPMENT MANAGEMENT
    // =========================================================================

    /**
     * Manage reading room equipment.
     */
    public function executeEquipment($request)
    {
        if (!$this->getUser()->isAuthenticated() || !$this->getUser()->isAdministrator()) {
            $this->getUser()->setFlash('error', 'Administrator access required');
            $this->redirect('@homepage');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/EquipmentService.php';
        $equipmentService = new EquipmentService();

        $roomId = (int) $request->getParameter('room_id');
        $this->rooms = $this->service->getReadingRooms(false);
        $this->currentRoom = $roomId ? $this->service->getReadingRoom($roomId) : null;

        if ($roomId) {
            $this->equipment = $equipmentService->getEquipmentForRoom($roomId);
            $this->typeCounts = $equipmentService->getEquipmentTypeCounts($roomId);
        } else {
            $this->equipment = [];
            $this->typeCounts = [];
        }

        if ($request->isMethod('post')) {
            $action = $request->getParameter('form_action');

            if ($action === 'create') {
                $equipmentService->createEquipment([
                    'reading_room_id' => $roomId,
                    'name' => $request->getParameter('name'),
                    'code' => $request->getParameter('code'),
                    'equipment_type' => $request->getParameter('equipment_type'),
                    'brand' => $request->getParameter('brand'),
                    'model' => $request->getParameter('model'),
                    'serial_number' => $request->getParameter('serial_number'),
                    'description' => $request->getParameter('description'),
                    'location' => $request->getParameter('location'),
                    'requires_training' => $request->getParameter('requires_training') ? 1 : 0,
                    'max_booking_hours' => (int) $request->getParameter('max_booking_hours', 4),
                ]);
                $this->getUser()->setFlash('success', 'Equipment added');
            }

            if ($action === 'update') {
                $equipmentId = (int) $request->getParameter('equipment_id');
                $equipmentService->updateEquipment($equipmentId, [
                    'name' => $request->getParameter('name'),
                    'code' => $request->getParameter('code'),
                    'equipment_type' => $request->getParameter('equipment_type'),
                    'brand' => $request->getParameter('brand'),
                    'model' => $request->getParameter('model'),
                    'location' => $request->getParameter('location'),
                    'condition_status' => $request->getParameter('condition_status'),
                    'is_available' => $request->getParameter('is_available') ? 1 : 0,
                    'notes' => $request->getParameter('notes'),
                ]);
                $this->getUser()->setFlash('success', 'Equipment updated');
            }

            if ($action === 'maintenance') {
                $equipmentId = (int) $request->getParameter('equipment_id');
                $equipmentService->logMaintenance(
                    $equipmentId,
                    $request->getParameter('maintenance_description'),
                    $request->getParameter('new_condition', 'good'),
                    $request->getParameter('next_maintenance_date'),
                    (int) $this->getUser()->getAttribute('user_id')
                );
                $this->getUser()->setFlash('success', 'Maintenance logged');
            }

            $this->redirect('research/equipment?room_id=' . $roomId);
        }
    }

    /**
     * AJAX: Get maintenance history for a piece of equipment.
     */
    public function executeEquipmentHistory($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/EquipmentService.php';
        $equipmentService = new EquipmentService();
        $equipmentId = (int) $request->getParameter('equipment_id');
        $items = $equipmentService->getMaintenanceHistory($equipmentId);

        return $this->renderText(json_encode(['items' => $items]));
    }

    /**
     * Book equipment for a session.
     */
    public function executeBookEquipment($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);

        if (!$this->researcher || $this->researcher->status !== 'approved') {
            $this->getUser()->setFlash('error', 'Must be an approved researcher');
            $this->redirect('research/dashboard');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/EquipmentService.php';
        $equipmentService = new EquipmentService();

        $bookingId = (int) $request->getParameter('booking_id');
        $this->booking = $this->service->getBooking($bookingId);

        if (!$this->booking || $this->booking->researcher_id != $this->researcher->id) {
            $this->forward404('Booking not found');
        }

        $this->availableEquipment = $equipmentService->getAvailableEquipment(
            $this->booking->reading_room_id,
            $this->booking->booking_date,
            $this->booking->start_time,
            $this->booking->end_time
        );

        $this->bookedEquipment = $equipmentService->getBookingsForRoomBooking($bookingId);

        if ($request->isMethod('post')) {
            $action = $request->getParameter('form_action');

            if ($action === 'book') {
                $equipmentId = (int) $request->getParameter('equipment_id');
                try {
                    $equipment = $equipmentService->getEquipment($equipmentId);
                    $equipmentService->createBooking([
                        'booking_id' => $bookingId,
                        'researcher_id' => $this->researcher->id,
                        'equipment_id' => $equipmentId,
                        'booking_date' => $this->booking->booking_date,
                        'start_time' => $this->booking->start_time,
                        'end_time' => $this->booking->end_time,
                        'reading_room_id' => $equipment->reading_room_id,
                        'purpose' => $request->getParameter('purpose'),
                    ]);
                    $this->getUser()->setFlash('success', 'Equipment booked');
                } catch (Exception $e) {
                    $this->getUser()->setFlash('error', $e->getMessage());
                }
            }

            if ($action === 'cancel') {
                $equipmentBookingId = (int) $request->getParameter('equipment_booking_id');
                $equipmentService->cancelBooking($equipmentBookingId);
                $this->getUser()->setFlash('success', 'Equipment booking cancelled');
            }

            $this->redirect('research/bookEquipment?booking_id=' . $bookingId);
        }
    }

    // =========================================================================
    // WALK-IN VISITOR MANAGEMENT
    // =========================================================================

    /**
     * Register a walk-in visitor.
     */
    public function executeWalkIn($request)
    {
        $this->requireReadingRoomStaff();

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/RetrievalService.php';
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/SeatService.php';
        $retrievalService = new RetrievalService();
        $seatService = new SeatService();

        $this->rooms = $this->service->getReadingRooms();
        $roomId = (int) $request->getParameter('room_id');
        $this->currentRoom = $roomId ? $this->service->getReadingRoom($roomId) : null;

        if ($roomId) {
            $this->currentWalkIns = $retrievalService->getCurrentWalkIns($roomId);
            $this->availableSeats = $seatService->getAvailableSeats($roomId, date('Y-m-d'), date('H:i:s'), '23:59:59');
        } else {
            $this->currentWalkIns = [];
            $this->availableSeats = [];
        }

        if ($request->isMethod('post')) {
            $action = $request->getParameter('form_action');
            $userId = $this->getUser()->getAttribute('user_id');

            if ($action === 'register') {
                $visitorId = $retrievalService->registerWalkIn([
                    'reading_room_id' => $roomId,
                    'first_name' => $request->getParameter('first_name'),
                    'last_name' => $request->getParameter('last_name'),
                    'email' => $request->getParameter('email'),
                    'phone' => $request->getParameter('phone'),
                    'id_type' => $request->getParameter('id_type'),
                    'id_number' => $request->getParameter('id_number'),
                    'organization' => $request->getParameter('organization'),
                    'purpose' => $request->getParameter('purpose'),
                    'research_topic' => $request->getParameter('research_topic'),
                    'rules_acknowledged' => $request->getParameter('rules_acknowledged') ? 1 : 0,
                    'seat_id' => $request->getParameter('seat_id') ?: null,
                    'checked_in_by' => $userId,
                ]);
                $this->getUser()->setFlash('success', 'Walk-in visitor registered');
            }

            if ($action === 'checkout') {
                $visitorId = (int) $request->getParameter('visitor_id');
                $retrievalService->checkOutWalkIn($visitorId, $userId);
                $this->getUser()->setFlash('success', 'Visitor checked out');
            }

            $this->redirect('research/walkIn?room_id=' . $roomId);
        }
    }

    // =========================================================================
    // ACTIVITIES (Classes, Events)
    // =========================================================================

    /**
     * List and manage activities.
     */
    public function executeActivities($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $this->rooms = $this->service->getReadingRooms();
        $status = $request->getParameter('status');
        $type = $request->getParameter('type');

        // Scheduled reading room activities
        $roomQuery = DB::table('research_activity as a')
            ->leftJoin('research_reading_room as rm', 'a.reading_room_id', '=', 'rm.id');
        if ($status) { $roomQuery->where('a.status', $status); }
        if ($type) { $roomQuery->where('a.activity_type', $type); }
        $this->activities = $roomQuery->select('a.*', 'rm.name as room_name')
            ->orderBy('a.start_date', 'desc')
            ->limit(50)
            ->get()->toArray();

        // Activity log (all research actions). It names every researcher and what they
        // did, so it is for administrators only, like the researchers list.
        $this->showActivityLog = $this->getUser()->isAdministrator();
        $this->activityLog = [];
        $this->logTypes = [];
        if ($this->showActivityLog) {
            $logQuery = DB::table('research_activity_log as al')
                ->leftJoin('research_researcher as r', 'al.researcher_id', '=', 'r.id');
            $filterType = $request->getParameter('log_type');
            if ($filterType) { $logQuery->where('al.activity_type', $filterType); }
            $this->activityLog = $logQuery
                ->select('al.*', 'r.first_name', 'r.last_name')
                ->orderByDesc('al.created_at')
                ->limit(100)
                ->get()->toArray();

            // Activity types for filter
            $this->logTypes = DB::table('research_activity_log')
                ->selectRaw('activity_type, COUNT(*) as cnt')
                ->groupBy('activity_type')
                ->orderByDesc('cnt')
                ->get()->toArray();
        }

        if ($request->isMethod('post') && $request->getParameter('form_action') === 'create') {
            $activityId = DB::table('research_activity')->insertGetId([
                'activity_type' => $request->getParameter('activity_type'),
                'title' => $request->getParameter('title'),
                'description' => $request->getParameter('description'),
                'organizer_name' => $request->getParameter('organizer_name'),
                'organizer_email' => $request->getParameter('organizer_email'),
                'organizer_phone' => $request->getParameter('organizer_phone'),
                'organization' => $request->getParameter('organization'),
                'expected_attendees' => (int) $request->getParameter('expected_attendees'),
                'reading_room_id' => $request->getParameter('reading_room_id') ?: null,
                'start_date' => $request->getParameter('start_date'),
                'end_date' => $request->getParameter('end_date') ?: null,
                'start_time' => $request->getParameter('start_time') ?: null,
                'end_time' => $request->getParameter('end_time') ?: null,
                'setup_requirements' => $request->getParameter('setup_requirements'),
                'av_requirements' => $request->getParameter('av_requirements'),
                'status' => 'requested',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            $this->getUser()->setFlash('success', 'Activity request created');
            $this->redirect('research/viewActivity?id=' . $activityId);
        }
    }

    /**
     * View activity details.
     */
    public function executeViewActivity($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }

        $activityId = (int) $request->getParameter('id');
        $this->activity = DB::table('research_activity as a')
            ->leftJoin('research_reading_room as rm', 'a.reading_room_id', '=', 'rm.id')
            ->where('a.id', $activityId)
            ->select('a.*', 'rm.name as room_name')
            ->first();

        if (!$this->activity) {
            $this->forward404('Activity not found');
        }

        $this->materials = DB::table('research_activity_material as am')
            ->leftJoin('information_object_i18n as ioi', function ($join) {
                $join->on('am.object_id', '=', 'ioi.id')
                    ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->where('am.activity_id', $activityId)
            ->select('am.*', 'ioi.title as item_title')
            ->get()
            ->toArray();

        $this->participants = DB::table('research_activity_participant')
            ->where('activity_id', $activityId)
            ->orderBy('name')
            ->get()
            ->toArray();

        if ($request->isMethod('post')) {
            $action = $request->getParameter('form_action');
            $userId = $this->getUser()->getAttribute('user_id');

            if ($action === 'confirm' && $this->getUser()->isAdministrator()) {
                DB::table('research_activity')
                    ->where('id', $activityId)
                    ->update([
                        'status' => 'confirmed',
                        'confirmed_by' => $userId,
                        'confirmed_at' => date('Y-m-d H:i:s'),
                    ]);
                $this->getUser()->setFlash('success', 'Activity confirmed');
            }

            if ($action === 'cancel') {
                DB::table('research_activity')
                    ->where('id', $activityId)
                    ->update([
                        'status' => 'cancelled',
                        'cancelled_by' => $userId,
                        'cancelled_at' => date('Y-m-d H:i:s'),
                        'cancellation_reason' => $request->getParameter('cancellation_reason'),
                    ]);
                $this->getUser()->setFlash('success', 'Activity cancelled');
            }

            if ($action === 'add_participant') {
                DB::table('research_activity_participant')->insert([
                    'activity_id' => $activityId,
                    'name' => $request->getParameter('participant_name'),
                    'email' => $request->getParameter('participant_email'),
                    'role' => $request->getParameter('participant_role', 'visitor'),
                    'registered_at' => date('Y-m-d H:i:s'),
                ]);
                $this->getUser()->setFlash('success', 'Participant added');
            }

            $this->redirect('research/viewActivity?id=' . $activityId);
        }
    }

    // =========================================================================
    // ISSUE 149 PHASE 1: JOURNAL
    // =========================================================================

    protected function loadJournalService(): \JournalService
    {
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/JournalService.php';
        return new \JournalService();
    }

    public function executeJournal($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $journalService = $this->loadJournalService();
        $filters = [
            'project_id' => $request->getParameter('project_id') ?: null,
            'entry_type' => $request->getParameter('entry_type') ?: null,
            'date_from' => $request->getParameter('date_from') ?: null,
            'date_to' => $request->getParameter('date_to') ?: null,
            'search' => $request->getParameter('q') ?: null,
        ];
        $this->entries = $journalService->getEntries($this->researcher->id, $filters);
        $this->projects = DB::table('research_project as p')
            ->join('research_project_collaborator as pc', function ($j) use ($userId) {
                $j->on('p.id', '=', 'pc.project_id');
            })
            ->where('pc.researcher_id', $this->researcher->id)
            ->where('pc.status', 'accepted')
            ->select('p.id', 'p.title')
            ->orderBy('p.title')
            ->get()->toArray();
        $this->filters = $filters;

        // The entry dialog posts form_action=create; "do" was never sent, so nothing saved.
        if ($request->isMethod('post') && 'create' === ($request->getParameter('form_action') ?: $request->getParameter('do'))) {
            $content = $request->getParameter('content');
            if ($content) {
                $content = $this->service->sanitizeHtml($content);
                $journalService->createEntry($this->researcher->id, [
                    'is_private' => $request->getParameter('is_private') ? 1 : 0,
                    'title' => $request->getParameter('title'),
                    'content' => $content,
                    'content_format' => 'html',
                    'project_id' => $request->getParameter('project_id') ?: null,
                    'entry_type' => $request->getParameter('entry_type') ?: 'manual',
                    'time_spent_minutes' => $request->getParameter('time_spent_minutes') ?: null,
                    'tags' => $request->getParameter('tags'),
                    'entry_date' => $request->getParameter('entry_date') ?: date('Y-m-d'),
                ]);
                $this->getUser()->setFlash('success', 'Journal entry created');
            }
            $this->redirect('research/journal');
        }
    }

    public function executeJournalEntry($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $journalService = $this->loadJournalService();
        $id = (int) $request->getParameter('id');
        $this->entry = $journalService->getEntry($id);
        if (!$this->entry || $this->entry->researcher_id != $this->researcher->id) {
            $this->forward404('Entry not found');
        }

        $this->projects = DB::table('research_project as p')
            ->join('research_project_collaborator as pc', 'p.id', '=', 'pc.project_id')
            ->where('pc.researcher_id', $this->researcher->id)
            ->where('pc.status', 'accepted')
            ->select('p.id', 'p.title')->orderBy('p.title')->get()->toArray();

        if ($request->isMethod('post')) {
            $action = $request->getParameter('form_action');
            if ($action === 'delete') {
                $journalService->deleteEntry($id, $this->researcher->id);
                $this->getUser()->setFlash('success', 'Entry deleted');
                $this->redirect('research/journal');
            }
            $content = $this->service->sanitizeHtml($request->getParameter('content', ''));
            $journalService->updateEntry($id, $this->researcher->id, [
                'title' => $request->getParameter('title'),
                'content' => $content,
                'content_format' => 'html',
                'project_id' => $request->getParameter('project_id') ?: null,
                'entry_type' => $request->getParameter('entry_type') ?: 'manual',
                'time_spent_minutes' => $request->getParameter('time_spent_minutes') ?: null,
                'tags' => $request->getParameter('tags'),
                'entry_date' => $request->getParameter('entry_date') ?: $this->entry->entry_date,
                'is_private' => $request->getParameter('is_private') ? 1 : 0,
            ]);
            $this->getUser()->setFlash('success', 'Entry updated');
            $this->redirect('/research/journal/entry/' . $id);
        }
    }

    public function executeJournalNew($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $this->projects = DB::table('research_project as p')
            ->join('research_project_collaborator as pc', 'p.id', '=', 'pc.project_id')
            ->where('pc.researcher_id', $this->researcher->id)
            ->where('pc.status', 'accepted')
            ->select('p.id', 'p.title')->orderBy('p.title')->get()->toArray();

        if ($request->isMethod('post')) {
            $journalService = $this->loadJournalService();
            $content = $this->service->sanitizeHtml($request->getParameter('content', ''));
            if ($content) {
                $entryId = $journalService->createEntry($this->researcher->id, [
                    'title' => $request->getParameter('title'),
                    'content' => $content,
                    'content_format' => 'html',
                    'project_id' => $request->getParameter('project_id') ?: null,
                    'entry_type' => $request->getParameter('entry_type') ?: 'manual',
                    'time_spent_minutes' => $request->getParameter('time_spent_minutes') ?: null,
                    'tags' => $request->getParameter('tags'),
                    'entry_date' => $request->getParameter('entry_date') ?: date('Y-m-d'),
                ]);
                $this->getUser()->setFlash('success', 'Journal entry created');
                $this->redirect('/research/journal/entry/' . $entryId);
            }
        }
    }

    // =========================================================================
    // ISSUE 149 PHASE 2: REPORTS
    // =========================================================================

    protected function loadReportService(): \ReportService
    {
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ReportService.php';
        return new \ReportService();
    }

    public function executeReports($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $reportService = $this->loadReportService();
        $this->reports = $reportService->getReports($this->researcher->id, [
            'status' => $request->getParameter('status') ?: null,
            'project_id' => $request->getParameter('project_id') ?: null,
        ]);
        $this->currentStatus = $request->getParameter('status');
    }

    public function executeNewReport($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $reportService = $this->loadReportService();
        $this->templates = $reportService->getTemplates();
        $this->projects = DB::table('research_project as p')
            ->join('research_project_collaborator as pc', 'p.id', '=', 'pc.project_id')
            ->where('pc.researcher_id', $this->researcher->id)
            ->where('pc.status', 'accepted')
            ->select('p.id', 'p.title')->orderBy('p.title')->get()->toArray();

        if ($request->isMethod('post')) {
            $title = trim($request->getParameter('title'));
            $templateCode = $request->getParameter('template_type', 'custom');
            if ($title) {
                $reportId = $reportService->createFromTemplate($this->researcher->id, $templateCode, [
                    'title' => $title,
                    'description' => $request->getParameter('description'),
                    'project_id' => $request->getParameter('project_id') ?: null,
                ]);
                $this->getUser()->setFlash('success', 'Report created');
                $this->redirect('/research/report/' . $reportId);
            }
        }
    }

    public function executeViewReport($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $reportService = $this->loadReportService();
        $id = (int) $request->getParameter('id');
        $this->report = $reportService->getReport($id);
        if (!$this->report || $this->report->researcher_id != $this->researcher->id) {
            $this->forward404('Report not found');
        }

        // Load peer reviews
        try {
            require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/PeerReviewService.php';
            $prService = new \PeerReviewService();
            $this->reviews = $prService->getReviews($id);
        } catch (\Exception $e) {
            $this->reviews = [];
        }

        // Load potential reviewers (approved researchers excluding self)
        $this->collaborators = DB::table('research_researcher')
            ->where('status', 'approved')
            ->where('id', '!=', $this->researcher->id)
            ->orderBy('last_name')
            ->get()->toArray();

        // Load comments per section
        try {
            require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/CommentService.php';
            $commentService = new \CommentService();
            $this->sectionComments = [];
            foreach ($this->report->sections as $section) {
                $this->sectionComments[$section->id] = $commentService->getComments('report_section', $section->id);
            }
        } catch (\Exception $e) {
            $this->sectionComments = [];
        }

        if ($request->isMethod('post')) {
            $action = $request->getParameter('form_action');

            if ($action === 'update_header' || $action === 'update_status') {
                $reportService->updateReport($id, ['status' => $request->getParameter('status')]);
                $this->getUser()->setFlash('success', 'Status updated');
                $this->redirect('/research/report/' . $id);
            }

            if ($action === 'add_section') {
                $reportService->addSection($id, [
                    'section_type' => $request->getParameter('section_type', 'text'),
                    'title' => $request->getParameter('title'),
                ]);
                $this->getUser()->setFlash('success', 'Section added');
                $this->redirect('/research/report/' . $id);
            }

            if ($action === 'update_section') {
                $sectionId = (int) $request->getParameter('section_id');
                $content = $this->service->sanitizeHtml($request->getParameter('content', ''));
                $reportService->updateSection($sectionId, [
                    'title' => $request->getParameter('title'),
                    'content' => $content,
                    'content_format' => 'html',
                ]);
                $this->getUser()->setFlash('success', 'Section updated');
                $this->redirect('/research/report/' . $id);
            }

            if ($action === 'move_section') {
                $sectionId = (int) $request->getParameter('section_id');
                $direction = $request->getParameter('direction');
                $reportService->moveSection($sectionId, $direction);
                $this->redirect('/research/report/' . $id);
            }

            if ($action === 'delete_section') {
                $reportService->deleteSection((int) $request->getParameter('section_id'));
                $this->getUser()->setFlash('success', 'Section deleted');
                $this->redirect('/research/report/' . $id);
            }

            if ($action === 'load_template') {
                $templateCode = $request->getParameter('template_code');
                $template = DB::table('research_report_template')->where('code', $templateCode)->first();
                if ($template) {
                    $sectionsConfig = json_decode($template->sections_config, true) ?: [];
                    $maxOrder = DB::table('research_report_section')
                        ->where('report_id', $id)->max('sort_order') ?? -1;
                    $count = 0;
                    foreach ($sectionsConfig as $sectionDef) {
                        $parts = explode(':', $sectionDef, 2);
                        $type = $parts[0];
                        $title = $parts[1] ?? ucwords(str_replace('_', ' ', $type));
                        $reportService->addSection($id, [
                            'section_type' => $type,
                            'title' => $title,
                            'sort_order' => ++$maxOrder,
                        ]);
                        $count++;
                    }
                    $this->getUser()->setFlash('success', $count . ' sections loaded from template');
                }
                $this->redirect('/research/report/' . $id);
            }

            if ($action === 'add_multiple') {
                $types = $request->getParameter('section_types');
                if (is_array($types) && !empty($types)) {
                    $maxOrder = DB::table('research_report_section')
                        ->where('report_id', $id)->max('sort_order') ?? -1;
                    foreach ($types as $type) {
                        $reportService->addSection($id, [
                            'section_type' => $type,
                            'title' => ucwords(str_replace('_', ' ', $type)),
                            'sort_order' => ++$maxOrder,
                        ]);
                    }
                    $this->getUser()->setFlash('success', count($types) . ' sections added');
                }
                $this->redirect('/research/report/' . $id);
            }

            if ($action === 'delete_report') {
                $reportService->deleteReport($id, $this->researcher->id);
                $this->getUser()->setFlash('success', 'Report deleted');
                $this->redirect('research/reports');
            }

            if ($action === 'auto_populate' && $this->report->project_id) {
                $reportService->autoPopulateFromProject($id, $this->report->project_id);
                $this->getUser()->setFlash('success', 'Report populated from project data');
                $this->redirect('/research/report/' . $id);
            }

            if ($action === 'request_review') {
                $reviewerId = (int) $request->getParameter('reviewer_id');
                if ($reviewerId && $reviewerId !== $this->researcher->id) {
                    try {
                        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/PeerReviewService.php';
                        $reviewService = new \PeerReviewService();
                        $reviewService->requestReview($id, $this->researcher->id, $reviewerId);

                        // Send email notification using template
                        $reviewer = DB::table('research_researcher')->where('id', $reviewerId)->first();
                        if ($reviewer && $reviewer->email) {
                            $baseUrl = sfConfig::get('app_siteBaseUrl', '');
                            $this->sendTemplatedEmail($reviewer->email, 'peer_review_request', [
                                'name' => $reviewer->first_name . ' ' . $reviewer->last_name,
                                'requester_name' => $this->researcher->first_name . ' ' . $this->researcher->last_name,
                                'report_title' => $this->report->title ?? 'Report',
                                'review_url' => $baseUrl . '/index.php/research/report/' . $id,
                            ], 'Peer Review Request: ' . ($this->report->title ?? 'Report'),
                               "Dear {name},\n\n{requester_name} has requested your peer review of the report \"{report_title}\".\n\nReview at: {review_url}\n\nBest regards,\nThe Archive Team");
                        }

                        // Create notification
                        try {
                            $notifService = $this->loadNotificationService();
                            $notifService->createNotification(
                                $reviewerId, 'collaboration', 'Peer review requested',
                                $this->researcher->first_name . ' ' . $this->researcher->last_name . ' requested your review of "' . ($this->report->title ?? 'Report') . '"',
                                'research/report/' . $id, 'report', $id
                            );
                        } catch (\Exception $e) {
                            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);}

                        $this->getUser()->setFlash('success', 'Review request sent');
                    } catch (\Exception $e) {
                        $this->getUser()->setFlash('error', 'Failed to request review: ' . $e->getMessage());
                    }
                }
                $this->redirect('/research/report/' . $id);
            }

            if ($action === 'add_comment') {
                $commentContent = trim($request->getParameter('comment_content', ''));
                if ($commentContent) {
                    try {
                        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/CommentService.php';
                        $cs = new \CommentService();
                        $cs->addComment($this->researcher->id, 'report_section', (int) $request->getParameter('section_id'), $commentContent);
                        $this->getUser()->setFlash('success', 'Comment added');
                    } catch (\Exception $e) {
                        $this->getUser()->setFlash('error', 'Failed to add comment');
                    }
                }
                $this->redirect('/research/report/' . $id);
            }
        }
    }

    public function executeEditReport($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) { $this->redirect('research/register'); }

        $reportService = $this->loadReportService();
        $id = (int) $request->getParameter('id');
        $report = $reportService->getReport($id);
        if (!$report || $report->researcher_id != $researcher->id) {
            $this->forward404('Report not found');
        }

        if ($request->isMethod('post')) {
            $reportService->updateReport($id, [
                'title' => $request->getParameter('title'),
                'description' => $request->getParameter('description'),
                'project_id' => $request->getParameter('project_id') ?: null,
            ]);
            $this->getUser()->setFlash('success', 'Report updated');
        }
        $this->redirect('/research/report/' . $id);
    }

    public function executeEditReportSection($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Not authenticated']));
        }

        $reportService = $this->loadReportService();
        $sectionId = (int) $request->getParameter('section_id');

        // SECURITY: verify the section's report belongs to this researcher.
        $secReportId = \Illuminate\Database\Capsule\Manager::table('research_report_section')->where('id', $sectionId)->value('report_id');
        $secReport = $secReportId ? $reportService->getReport((int) $secReportId) : null;
        $secResearcher = $this->service->getResearcherByUserId($this->getUser()->getAttribute('user_id'));
        if (!$secReport || !$secResearcher
            || (!$this->getUser()->isAdministrator() && (int) ($secReport->researcher_id ?? 0) !== (int) $secResearcher->id)) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Not authorized']));
        }

        $content = $this->service->sanitizeHtml($request->getParameter('content', ''));

        $reportService->updateSection($sectionId, [
            'title' => $request->getParameter('title'),
            'content' => $content,
            'content_format' => 'html',
        ]);

        return $this->renderText(json_encode(['success' => true]));
    }

    public function executeReorderReportSections($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Not authenticated']));
        }

        $reportService = $this->loadReportService();
        $reportId = (int) $request->getParameter('id');

        // SECURITY: verify report ownership before reordering its sections.
        $roReport = $reportService->getReport($reportId);
        $roResearcher = $this->service->getResearcherByUserId($this->getUser()->getAttribute('user_id'));
        if (!$roReport || !$roResearcher
            || (!$this->getUser()->isAdministrator() && (int) ($roReport->researcher_id ?? 0) !== (int) $roResearcher->id)) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Not authorized']));
        }

        $sectionIds = $request->getParameter('sections', []);

        if (is_string($sectionIds)) {
            $sectionIds = json_decode($sectionIds, true) ?: [];
        }

        $reportService->reorderSections($reportId, $sectionIds);

        return $this->renderText(json_encode(['success' => true]));
    }

    // =========================================================================
    // ISSUE 149 PHASE 3: EXPORT + IMPORT
    // =========================================================================

    protected function loadExportService(): \ReportExportService
    {
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ReportExportService.php';
        return new \ReportExportService();
    }

    public function executeExportReport($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }

        $id = (int) $request->getParameter('id');

        // SECURITY: verify report ownership before export - previously any
        // researcher could export another researcher's full report by id.
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ReportService.php';
        $reportOwnerCheck = (new ReportService())->getReport($id);
        $exportResearcher = $this->service->getResearcherByUserId($this->getUser()->getAttribute('user_id'));
        if (!$reportOwnerCheck || !$exportResearcher
            || (!$this->getUser()->isAdministrator() && (int) ($reportOwnerCheck->researcher_id ?? 0) !== (int) $exportResearcher->id)) {
            $this->forward404();
        }

        $format = $request->getParameter('format', 'pdf');
        $exportService = $this->loadExportService();

        if ($format === 'docx') {
            $file = $exportService->exportReportDocx($id);
            $mime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
            $ext = 'docx';
        } else {
            $file = $exportService->exportReportPdf($id);
            $mime = 'application/pdf';
            $ext = 'pdf';
        }

        if (!$file) {
            $this->getUser()->setFlash('error', 'Export failed');
            $this->redirect('research/reports');
        }

        $this->getResponse()->setContentType($mime);
        $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="report.' . $ext . '"');
        $this->getResponse()->setContent(file_get_contents($file));
        @unlink($file);
        return sfView::NONE;
    }

    public function executeExportNotes($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) { $this->redirect('research/register'); }

        $format = $request->getParameter('format', 'pdf');
        $noteId = (int) $request->getParameter('id') ?: null;
        $noteIds = $request->getParameter('ids') ? array_filter(array_map('intval', explode(',', $request->getParameter('ids')))) : null;
        $exportService = $this->loadExportService();

        if ($format === 'csv') {
            $file = $exportService->exportNotesCsv($researcher->id, $noteId, $noteIds);
            $mime = 'text/csv';
            $ext = 'csv';
        } elseif ($format === 'docx') {
            $file = $exportService->exportNotesDocx($researcher->id, $noteId, $noteIds);
            $mime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
            $ext = 'docx';
        } else {
            $file = $exportService->exportNotesPdf($researcher->id, $noteId, $noteIds);
            $mime = 'application/pdf';
            $ext = 'pdf';
        }

        if (!$file) {
            $this->getUser()->setFlash('error', 'Export failed');
            $this->redirect('research/annotations');
        }

        $filename = $noteId ? 'note-' . $noteId : ($noteIds ? 'notes-selected' : 'notes');
        $this->getResponse()->setContentType($mime);
        $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="' . $filename . '.' . $ext . '"');
        $this->getResponse()->setContent(file_get_contents($file));
        @unlink($file);
        return sfView::NONE;
    }

    public function executeExportFindingAid($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) { $this->redirect('research/register'); }

        $collectionId = (int) $request->getParameter('id');
        $format = $request->getParameter('format', 'pdf');
        $exportService = $this->loadExportService();

        if ($format === 'docx') {
            $file = $exportService->exportFindingAidDocx($collectionId, $researcher->id);
            $mime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
            $ext = 'docx';
        } else {
            $file = $exportService->exportFindingAidPdf($collectionId, $researcher->id);
            $mime = 'application/pdf';
            $ext = 'pdf';
        }

        if (!$file) {
            $this->getUser()->setFlash('error', 'Export failed');
            $this->redirect('research/collections');
        }

        $this->getResponse()->setContentType($mime);
        $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="finding-aid.' . $ext . '"');
        $this->getResponse()->setContent(file_get_contents($file));
        @unlink($file);
        return sfView::NONE;
    }

    public function executeExportJournal($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) { $this->redirect('research/register'); }

        $format = $request->getParameter('format', 'pdf');
        $exportService = $this->loadExportService();

        if ($format === 'docx') {
            $file = $exportService->exportJournalDocx($researcher->id);
            $mime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
            $ext = 'docx';
        } else {
            $file = $exportService->exportJournalPdf($researcher->id);
            $mime = 'application/pdf';
            $ext = 'pdf';
        }

        if (!$file) {
            $this->getUser()->setFlash('error', 'Export failed');
            $this->redirect('research/journal');
        }

        $this->getResponse()->setContentType($mime);
        $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="journal.' . $ext . '"');
        $this->getResponse()->setContent(file_get_contents($file));
        @unlink($file);
        return sfView::NONE;
    }

    public function executeImportBibliography($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) { $this->redirect('research/register'); }

        $bibliographyId = (int) $request->getParameter('id');

        if ($request->isMethod('post')) {
            require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/BibliographyService.php';
            $bibService = new \BibliographyService();

            $format = $request->getParameter('import_format', 'bibtex');
            $content = '';

            // Handle file upload or pasted content
            if (!empty($_FILES['import_file']['tmp_name'])) {
                $content = file_get_contents($_FILES['import_file']['tmp_name']);
            } else {
                $content = $request->getParameter('import_content', '');
            }

            if (empty($content)) {
                $this->getUser()->setFlash('error', 'No content provided');
                $this->redirect('/research/bibliography/' . $bibliographyId);
            }

            if ($format === 'ris') {
                $result = $bibService->importRIS($bibliographyId, $content);
            } else {
                $result = $bibService->importBibTeX($bibliographyId, $content);
            }

            $msg = "Imported {$result['imported']} of {$result['total']} entries.";
            if (!empty($result['errors'])) {
                $msg .= ' Errors: ' . implode('; ', array_slice($result['errors'], 0, 3));
            }
            $this->getUser()->setFlash($result['imported'] > 0 ? 'success' : 'error', $msg);
            $this->redirect('/research/bibliography/' . $bibliographyId);
        }

        $this->redirect('/research/bibliography/' . $bibliographyId);
    }

    // =========================================================================
    // ISSUE 149 PHASE 4: NOTIFICATIONS + DASHBOARD
    // =========================================================================

    protected function loadNotificationService(): \NotificationService
    {
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/NotificationService.php';
        return new \NotificationService();
    }

    public function executeNotifications($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $notifService = $this->loadNotificationService();

        if ($request->isMethod('post')) {
            $action = ($request->getParameter('form_action') ?: $request->getParameter('do'));

            if ($action === 'mark_read') {
                $notifService->markAsRead((int) $request->getParameter('id'), $this->researcher->id);
            } elseif ($action === 'mark_all_read') {
                $notifService->markAllAsRead($this->researcher->id);
                $this->getUser()->setFlash('success', 'All notifications marked as read');
            } elseif ($action === 'update_preference' || $action === 'update_preferences') {
                $notifService->updatePreference($this->researcher->id, $request->getParameter('notification_type'), [
                    'email_enabled' => $request->getParameter('email_enabled') ? 1 : 0,
                    'in_app_enabled' => $request->getParameter('in_app_enabled') ? 1 : 0,
                    'digest_frequency' => $request->getParameter('digest_frequency', 'immediate'),
                ]);
                $this->getUser()->setFlash('success', 'Preferences updated');
            }
            $this->redirect('research/notifications');
        }

        $filters = [
            'type' => $request->getParameter('type') ?: null,
            'is_read' => $request->getParameter('filter') === 'unread' ? 0 : null,
        ];
        $this->notifications = $notifService->getNotifications($this->researcher->id, $filters);
        $this->unreadCount = $notifService->getUnreadCount($this->researcher->id);
        $this->preferences = $notifService->getPreferences($this->researcher->id);
        $this->currentFilter = $request->getParameter('filter', 'all');
    }

    public function executeNotificationsApi($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['count' => 0]));
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) {
            return $this->renderText(json_encode(['count' => 0]));
        }

        $notifService = $this->loadNotificationService();

        if ($request->isMethod('post') && $request->getParameter('do') === 'mark_read') {
            $notifService->markAsRead((int) $request->getParameter('id'), $researcher->id);
            return $this->renderText(json_encode(['success' => true]));
        }

        $count = $notifService->getUnreadCount($researcher->id);
        $recent = $notifService->getNotifications($researcher->id, ['is_read' => 0, 'limit' => 5]);

        return $this->renderText(json_encode(['count' => $count, 'notifications' => $recent]));
    }

    // =========================================================================
    // ISSUE 149 PHASE 5: VISUALIZATION DATA
    // =========================================================================

    public function executeVisualizationData($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/StatisticsService.php';
        $statsService = new \StatisticsService();

        $type = $request->getParameter('type', 'registrations_timeline');
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);

        $data = $statsService->getVisualizationData($type, [
            'researcher_id' => $researcher ? $researcher->id : null,
            'months' => (int) $request->getParameter('months', 12),
            'date_from' => $request->getParameter('date_from'),
            'date_to' => $request->getParameter('date_to'),
        ]);

        return $this->renderText(json_encode(['data' => $data]));
    }

    // =========================================================================
    // ISSUE 149 PHASE 6: INSTITUTIONAL SHARING
    // =========================================================================

    protected function loadShareService(): \InstitutionalShareService
    {
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/InstitutionalShareService.php';
        return new \InstitutionalShareService();
    }

    public function executeInstitutions($request)
    {
        if (!$this->getUser()->isAuthenticated() || !$this->getUser()->isAdministrator()) {
            $this->getUser()->setFlash('error', 'Administrator access required');
            $this->redirect('@homepage');
        }

        $shareService = $this->loadShareService();
        $this->institutions = $shareService->getInstitutions(false);
    }

    public function executeEditInstitution($request)
    {
        if (!$this->getUser()->isAuthenticated() || !$this->getUser()->isAdministrator()) {
            $this->getUser()->setFlash('error', 'Administrator access required');
            $this->redirect('@homepage');
        }

        $shareService = $this->loadShareService();
        $id = (int) $request->getParameter('id');
        $this->institution = $id ? $shareService->getInstitution($id) : null;
        $this->isNew = !$this->institution;

        if ($request->isMethod('post')) {
            $data = [
                'name' => $request->getParameter('name'),
                'code' => $request->getParameter('code'),
                'description' => $request->getParameter('description'),
                'url' => $request->getParameter('url'),
                'contact_name' => $request->getParameter('contact_name'),
                'contact_email' => $request->getParameter('contact_email'),
                'is_active' => $request->getParameter('is_active') ? 1 : 0,
            ];

            if ($id && $this->institution) {
                $shareService->updateInstitution($id, $data);
                $this->getUser()->setFlash('success', 'Institution updated');
            } else {
                $shareService->createInstitution($data);
                $this->getUser()->setFlash('success', 'Institution created');
            }
            $this->redirect('/research/admin/institutions');
        }
    }

    public function executeShareProject($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $projectId = (int) $request->getParameter('id');
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new \ProjectService();
        $this->project = $projectService->getProject($projectId);
        if (!$this->project) { $this->forward404('Project not found'); }

        // ODRL enforcement - sharing requires 'distribute' permission
        $odrl = $this->enforceOdrl('project', $projectId, $this->researcher->id, 'distribute');
        if ($odrl && !$odrl['permitted']) { $this->redirect('research/dashboard'); }

        $shareService = $this->loadShareService();
        $this->shares = $shareService->getShares($projectId);
        $this->institutions = $shareService->getInstitutions();

        if ($request->isMethod('post')) {
            $action = ($request->getParameter('form_action') ?: $request->getParameter('do'));

            if ($action === 'create_share') {
                $shareService->createShare($projectId, $this->researcher->id, [
                    'share_type' => $request->getParameter('share_type', 'view'),
                    'institution_id' => $request->getParameter('institution_id') ?: null,
                    'message' => $request->getParameter('message'),
                    'expires_at' => $request->getParameter('expires_at') ?: null,
                ]);
                $this->getUser()->setFlash('success', 'Share link created');
            } elseif ($action === 'revoke_share') {
                $shareService->revokeShare((int) $request->getParameter('share_id'));
                $this->getUser()->setFlash('success', 'Share revoked');
            }
            $this->redirect('/research/project/' . $projectId . '/share');
        }
    }

    public function executeAcceptShare($request)
    {
        $token = $request->getParameter('token');
        $shareService = $this->loadShareService();
        $share = $shareService->getShareByToken($token);

        if (!$share || $share->status === 'revoked' || $share->status === 'expired') {
            $this->getUser()->setFlash('error', 'Share link is invalid, revoked, or expired');
            $this->redirect('@homepage');
        }

        if ($this->getUser()->isAuthenticated()) {
            $userId = $this->getUser()->getAttribute('user_id');
            $researcher = $this->service->getResearcherByUserId($userId);
            if ($researcher) {
                $shareService->acceptShare($share->id, $researcher->id);
                $this->getUser()->setFlash('success', 'Share accepted');
                $this->redirect('/research/project/' . $share->project_id);
            }
        }

        // For unauthenticated users, redirect to external access
        $this->redirect('/research/share/' . $token);
    }

    public function executeExternalAccess($request)
    {
        $token = $request->getParameter('token');
        $shareService = $this->loadShareService();
        $this->share = $shareService->getShareByToken($token);

        if (!$this->share || !in_array($this->share->status, ['pending', 'active'])) {
            $this->getUser()->setFlash('error', 'Share link is invalid or expired');
            $this->redirect('@homepage');
        }

        // If posting registration as external collaborator
        if ($request->isMethod('post') && ($request->getParameter('form_action') ?: $request->getParameter('do')) === 'register_external') {
            $collabId = $shareService->addExternalCollaborator($this->share->id, [
                'name' => $request->getParameter('name'),
                'email' => $request->getParameter('email'),
                'institution' => $request->getParameter('institution'),
                'orcid_id' => $request->getParameter('orcid_id'),
                'role' => $this->share->share_type === 'view' ? 'viewer' : 'contributor',
            ]);

            // Activate share if still pending
            if ($this->share->status === 'pending') {
                $shareService->acceptShare($this->share->id, 0);
            }

            $collab = DB::table('research_external_collaborator')->where('id', $collabId)->first();
            $this->getUser()->setFlash('success', 'Access granted');
            $this->redirect('/research/share/' . $token . '?access_token=' . $collab->access_token);
        }

        // A note from an external collaborator: only on a contribute/full share, and
        // only by a collaborator whose token belongs to this share.
        if ($request->isMethod('post') && 'add_note' === $request->getParameter('form_action')) {
            $collab = $shareService->authenticateExternal((string) $request->getParameter('access_token'));
            $content = trim((string) $request->getParameter('content'));
            if (!$collab || (int) $collab->share_id !== (int) $this->share->id
                || !in_array($this->share->share_type, ['contribute', 'full'], true)) {
                \AtomExtensions\Services\AclService::forwardUnauthorized();
            }
            if ('' === $content) {
                $this->getUser()->setFlash('error', 'Write the note before adding it.');
            } else {
                $title = trim((string) $request->getParameter('title')) ?: 'Note';
                // External collaborators have no researcher record, so the note is filed under
                // the project owner with the collaborator named in its details.
                DB::table('research_activity_log')->insert([
                    'researcher_id' => (int) DB::table('research_project')->where('id', $this->share->project_id)->value('owner_id'),
                    'project_id'    => $this->share->project_id,
                    'activity_type' => 'external_note',
                    'entity_type'   => 'external_collaborator',
                    'entity_id'     => $collab->id,
                    'entity_title'  => mb_substr($title, 0, 255),
                    'details'       => json_encode(['name' => $collab->name, 'email' => $collab->email, 'institution' => $collab->institution, 'title' => $title, 'content' => $content]),
                    'created_at'    => date('Y-m-d H:i:s'),
                ]);
                $this->getUser()->setFlash('success', 'Note added. The project owner will see it on the project page.');
            }
            $this->redirect('/research/share/' . $token . '?access_token=' . urlencode($collab->access_token));
        }

        // If already has access token, load project data
        $accessToken = $request->getParameter('access_token');
        $this->externalUser = null;
        $this->projectData = null;

        if ($accessToken) {
            $this->externalUser = $shareService->authenticateExternal($accessToken);
            if ($this->externalUser) {
                require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
                $projectService = new \ProjectService();
                $this->projectData = $projectService->getProject($this->share->project_id);
                if ($this->projectData) {
                    $this->projectData->resources = $projectService->getResources($this->share->project_id);
                    $this->projectData->milestones = $projectService->getMilestones($this->share->project_id);
                }
            }
        }

        $this->setLayout(false);
    }

    // =========================================================================
    // ISSUE 149 PHASE 7: COMMENTS + PEER REVIEW
    // =========================================================================

    public function executeCommentApi($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Not authenticated']));
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Not a researcher']));
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/CommentService.php';
        $commentService = new \CommentService();

        $action = $request->getParameter('do', 'add');

        if ($action === 'add') {
            $id = $commentService->addComment(
                $researcher->id,
                $request->getParameter('entity_type'),
                (int) $request->getParameter('entity_id'),
                $request->getParameter('content'),
                $request->getParameter('parent_id') ? (int) $request->getParameter('parent_id') : null
            );
            return $this->renderText(json_encode(['success' => true, 'id' => $id]));
        }

        if ($action === 'resolve') {
            $commentService->resolveComment((int) $request->getParameter('id'), $researcher->id);
            return $this->renderText(json_encode(['success' => true]));
        }

        if ($action === 'delete') {
            $commentService->deleteComment((int) $request->getParameter('id'), $researcher->id);
            return $this->renderText(json_encode(['success' => true]));
        }

        if ($action === 'list') {
            $comments = $commentService->getComments(
                $request->getParameter('entity_type'),
                (int) $request->getParameter('entity_id')
            );
            return $this->renderText(json_encode(['success' => true, 'comments' => $comments]));
        }

        return $this->renderText(json_encode(['success' => false, 'error' => 'Unknown action']));
    }

    public function executeRequestReview($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) { $this->redirect('research/register'); }

        $reportId = (int) $request->getParameter('id');

        if ($request->isMethod('post')) {
            require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/PeerReviewService.php';
            $prService = new \PeerReviewService();

            $reviewerId = (int) $request->getParameter('reviewer_id');
            if ($reviewerId && $reviewerId !== $researcher->id) {
                $prService->requestReview($reportId, $researcher->id, $reviewerId);

                // Create notification for reviewer
                try {
                    $notifService = $this->loadNotificationService();
                    $report = DB::table('research_report')->where('id', $reportId)->first();
                    $notifService->createNotification(
                        $reviewerId,
                        'collaboration',
                        'Peer review requested',
                        $researcher->first_name . ' ' . $researcher->last_name . ' requested your review of "' . ($report->title ?? 'Report') . '"',
                        'research/report/' . $reportId,
                        'report',
                        $reportId
                    );
                } catch (\Exception $e) {
                    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                    // Notification is non-critical
                }

                $this->getUser()->setFlash('success', 'Review requested');
            }
        }
        $this->redirect('/research/report/' . $reportId);
    }

    public function executeSubmitReview($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) { $this->redirect('research/register'); }

        $reportId = (int) $request->getParameter('id');
        $reviewId = (int) $request->getParameter('review_id');

        if ($request->isMethod('post')) {
            require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/PeerReviewService.php';
            $prService = new \PeerReviewService();

            $action = $request->getParameter('do', 'submit');

            if ($action === 'decline') {
                $prService->declineReview($reviewId, $researcher->id);
                $this->getUser()->setFlash('success', 'Review declined');
            } else {
                $prService->submitReview($reviewId, $researcher->id, [
                    'feedback' => $request->getParameter('feedback'),
                    'rating' => $request->getParameter('rating') ?: null,
                ]);
                $this->getUser()->setFlash('success', 'Review submitted');
            }
        }
        $this->redirect('/research/report/' . $reportId);
    }

    /**
     * AJAX: Add AtoM clipboard items to a project.
     */
    public function executeClipboardToProject($request)
    {
        $this->getResponse()->setContentType('application/json');

        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) {
            return $this->renderText(json_encode(['error' => 'Not a researcher']));
        }

        $projectId = (int) $request->getParameter('project_id');
        $slugsRaw = $request->getParameter('slugs', '');
        $notes = trim($request->getParameter('notes', ''));

        if (!$projectId || !$slugsRaw) {
            return $this->renderText(json_encode(['error' => 'Missing project_id or slugs']));
        }

        // Resolve slugs to object IDs
        $slugs = is_array($slugsRaw) ? $slugsRaw : array_filter(array_map('trim', explode(',', $slugsRaw)));
        $objectIds = [];
        if (!empty($slugs)) {
            $objectIds = DB::table('slug')
                ->whereIn('slug', $slugs)
                ->pluck('object_id')
                ->toArray();
        }

        if (empty($objectIds)) {
            return $this->renderText(json_encode(['error' => 'No valid items found']));
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new ProjectService();

        // Verify access
        if (!$projectService->canAccess($projectId, $researcher->id, 'contributor')) {
            return $this->renderText(json_encode(['error' => 'Access denied']));
        }

        $added = $projectService->addClipboardItems($projectId, $researcher->id, $objectIds, $notes ?: null);

        return $this->renderText(json_encode([
            'success' => true,
            'added' => $added,
            'total_slugs' => count($slugs),
            'message' => $added . ' item(s) added to project',
        ]));
    }

    /**
     * AJAX: Manage clipboard items in a project (pin, remove, update notes).
     */
    public function executeManageClipboardItem($request)
    {
        $this->getResponse()->setContentType('application/json');

        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) {
            return $this->renderText(json_encode(['error' => 'Not a researcher']));
        }

        $itemId = (int) $request->getParameter('item_id');
        $action = $request->getParameter('do', '');

        if (!$itemId) {
            return $this->renderText(json_encode(['error' => 'Missing item_id']));
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new ProjectService();

        if ($action === 'pin') {
            $projectService->toggleClipboardPin($itemId, $researcher->id);
            return $this->renderText(json_encode(['success' => true, 'message' => 'Pin toggled']));
        } elseif ($action === 'remove') {
            $projectService->removeClipboardItem($itemId, $researcher->id);
            return $this->renderText(json_encode(['success' => true, 'message' => 'Item removed']));
        } elseif ($action === 'notes') {
            $notes = trim($request->getParameter('notes', ''));
            $projectService->updateClipboardNotes($itemId, $researcher->id, $notes ?: null);
            return $this->renderText(json_encode(['success' => true, 'message' => 'Notes updated']));
        }

        return $this->renderText(json_encode(['error' => 'Invalid action']));
    }

    /**
     * AJAX: Manage milestones (add/complete/delete).
     */
    public function executeManageMilestone($request)
    {
        $this->getResponse()->setContentType('application/json');

        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) {
            return $this->renderText(json_encode(['error' => 'Not a researcher']));
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new ProjectService();

        $action = $request->getParameter('do', '');

        if ($action === 'add') {
            $projectId = (int) $request->getParameter('project_id');
            $project = $projectService->getProject($projectId, $researcher->id);
            if (!$project || $project->owner_id != $researcher->id) {
                return $this->renderText(json_encode(['error' => 'Not authorized']));
            }
            $title = trim($request->getParameter('title', ''));
            if (!$title) {
                return $this->renderText(json_encode(['error' => 'Title is required']));
            }
            $id = $projectService->addMilestone($projectId, [
                'title' => $title,
                'description' => trim($request->getParameter('description', '')),
                'due_date' => $request->getParameter('due_date') ?: null,
                'status' => $request->getParameter('status', 'pending'),
            ]);
            return $this->renderText(json_encode(['success' => true, 'id' => $id, 'message' => 'Milestone added']));
        } elseif ($action === 'complete') {
            $milestoneId = (int) $request->getParameter('milestone_id');
            $projectService->completeMilestone($milestoneId, $researcher->id);
            return $this->renderText(json_encode(['success' => true, 'message' => 'Milestone completed']));
        } elseif ($action === 'delete') {
            $milestoneId = (int) $request->getParameter('milestone_id');
            $projectService->deleteMilestone($milestoneId);
            return $this->renderText(json_encode(['success' => true, 'message' => 'Milestone deleted']));
        }

        return $this->renderText(json_encode(['error' => 'Invalid action']));
    }

    /**
     * AJAX: Remove a collaborator from a project.
     */
    public function executeRemoveCollaborator($request)
    {
        $this->getResponse()->setContentType('application/json');

        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) {
            return $this->renderText(json_encode(['error' => 'Not a researcher']));
        }

        $projectId = (int) $request->getParameter('project_id');
        $researcherId = (int) $request->getParameter('researcher_id');

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new ProjectService();
        $project = $projectService->getProject($projectId, $researcher->id);

        if (!$project || $project->owner_id != $researcher->id) {
            return $this->renderText(json_encode(['error' => 'Not authorized']));
        }

        $projectService->removeCollaborator($projectId, $researcherId);
        return $this->renderText(json_encode(['success' => true, 'message' => 'Collaborator removed']));
    }

    /**
     * AJAX: Upload an image for a note (Quill editor).
     */
    public function executeUploadNoteImage($request)
    {
        $this->getResponse()->setContentType('application/json');

        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) {
            return $this->renderText(json_encode(['error' => 'Not a researcher']));
        }

        if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
            return $this->renderText(json_encode(['error' => 'No file uploaded']));
        }

        $file = $_FILES['image'];
        $maxSize = 5 * 1024 * 1024; // 5MB
        if ($file['size'] > $maxSize) {
            return $this->renderText(json_encode(['error' => 'File too large (max 5MB)']));
        }

        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        if (!in_array($mimeType, $allowedTypes)) {
            return $this->renderText(json_encode(['error' => 'Invalid file type. Allowed: JPEG, PNG, GIF, WebP']));
        }

        $uploadDir = sfConfig::get('sf_root_dir') . '/uploads/research/notes';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $ext = match ($mimeType) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            default => 'jpg',
        };
        $filename = 'note_' . $researcher->id . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;

        if (!move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $filename)) {
            return $this->renderText(json_encode(['error' => 'Failed to save file']));
        }

        return $this->renderText(json_encode([
            'url' => $this->getController()->genUrl('@research_note_image?file=' . $filename),
        ]));
    }

    /**
     * Serve an image embedded in a note. The file is named note_<researcher>_...,
     * so its owner is known without a lookup. Others see it only where the note
     * holding it is visible to them: signed in for a shared note or journal
     * entry, anyone for a public annotation. Staff see all.
     */
    public function executeNoteImage($request)
    {
        $file = basename((string) $request->getParameter('file'));
        if (!preg_match('/^note_(\d+)_\d+_[0-9a-f]+\.(jpg|png|gif|webp)$/', $file, $m)) {
            $this->forward404();
        }

        $user = $this->getUser();
        $allowed = $this->isReadingRoomStaff();
        if (!$allowed && $user->isAuthenticated()) {
            $researcher = $this->service->getResearcherByUserId($user->getAttribute('user_id'));
            $allowed = $researcher && (int) $researcher->id === (int) $m[1];
        }
        if (!$allowed) {
            $like = '%/' . $file . '%';
            $public = DB::table('research_annotation')->where('content', 'like', $like)->where('visibility', 'public')->exists();
            $allowed = $public || ($user->isAuthenticated() && (
                DB::table('research_annotation')->where('content', 'like', $like)
                    ->where(fn ($q) => $q->where('is_private', 0)->orWhereIn('visibility', ['shared', 'public']))->exists()
                || DB::table('research_journal_entry')->where('content', 'like', $like)->where('is_private', 0)->exists()
            ));
        }
        if (!$allowed) {
            $this->forward404();
        }

        return $this->sendStoredFile(sfConfig::get('sf_root_dir') . '/uploads/research/notes/' . $file, $file, true);
    }

    /**
     * Download a document uploaded to a project, for those who can open the
     * project: the same checks as viewProject.
     */
    public function executeProjectDocument($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');
        }
        $researcher = $this->service->getResearcherByUserId($this->getUser()->getAttribute('user_id'));
        $resource = DB::table('research_project_resource')
            ->where('id', (int) $request->getParameter('id'))
            ->where('resource_type', 'document')
            ->first();
        if (!$researcher || !$resource || empty($resource->file_path)) {
            $this->forward404();
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        if (!(new ProjectService())->getProject((int) $resource->project_id, $researcher->id)) {
            $this->forward404();
        }
        $odrl = $this->enforceOdrl('project', (int) $resource->project_id, $researcher->id, 'use');
        if ($odrl && !$odrl['permitted']) {
            $this->forward404();
        }

        return $this->sendStoredFile(sfConfig::get('sf_root_dir') . '/' . ltrim($resource->file_path, '/'), (string) $resource->file_name, false);
    }

    /**
     * Stream a file from uploads/research. Confined to that folder, since the
     * path is built from a stored value. Raster images may show inline; anything
     * else downloads, so an uploaded HTML or SVG file never renders on this site.
     */
    private function sendStoredFile(string $path, string $name, bool $inline)
    {
        $base = realpath(sfConfig::get('sf_root_dir') . '/uploads/research');
        $real = realpath($path);
        if (false === $base || false === $real || 0 !== strpos($real, $base . '/') || !is_file($real)) {
            $this->forward404('The file is missing from storage.');
        }

        $type = (string) mime_content_type($real);
        $inline = $inline && in_array($type, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true);
        $name = '' !== $name ? $name : basename($real);

        $response = $this->getResponse();
        $response->clearHttpHeaders();
        $response->setContentType($type ?: 'application/octet-stream');
        $response->setHttpHeader('Content-Disposition', sprintf(
            '%s; filename="%s"; filename*=UTF-8\'\'%s',
            $inline ? 'inline' : 'attachment',
            str_replace('"', '', $name),
            rawurlencode($name)
        ));
        $response->setHttpHeader('Content-Length', (string) filesize($real));
        $response->setHttpHeader('Cache-Control', 'private, max-age=3600');
        $response->setHttpHeader('X-Content-Type-Options', 'nosniff');
        $response->sendHttpHeaders();
        readfile($real);

        return sfView::NONE;
    }

    /**
     * AJAX: Resolve an internal AtoM URL or search query to a record with thumbnail.
     * Used by TipTap "Embed Record" button to insert linked thumbnails into journal entries.
     *
     * GET params:
     *   q     - search query (title/identifier) or slug
     *   slug  - direct slug lookup
     *
     * Returns JSON: { results: [{ id, title, slug, url, thumbnailUrl, identifier }] }
     */
    public function executeResolveThumbnail($request)
    {
        $this->getResponse()->setContentType('application/json');

        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }

        $slug = trim($request->getParameter('slug', ''));
        $query = trim($request->getParameter('q', ''));

        // Extract slug from a pasted URL (e.g., /index.php/some-slug or https://host/index.php/some-slug)
        if ($slug && preg_match('#(?:/index\.php)?/([a-z0-9][a-z0-9\-]+)$#i', $slug, $m)) {
            $slug = $m[1];
        }

        $culture = 'en';
        try {
            $culture = \sfContext::getInstance()->getUser()->getCulture() ?: 'en';
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
        }

        $results = [];

        if ($slug) {
            // Direct slug lookup
            $row = DB::table('slug as s')
                ->join('information_object_i18n as ioi', function ($j) use ($culture) {
                    $j->on('s.object_id', '=', 'ioi.id')->where('ioi.culture', '=', $culture);
                })
                ->leftJoin('information_object as io', 'io.id', '=', 's.object_id')
                ->where('s.slug', $slug)
                ->select('s.object_id as id', 'ioi.title', 's.slug', 'io.identifier')
                ->first();

            if ($row) {
                $row->thumbnailUrl = $this->resolveThumbnailUrl($row->id);
                $row->url = '/index.php/' . $row->slug;
                $results[] = $row;
            }
        } elseif ($query && strlen($query) >= 2) {
            // Search by title or identifier
            $rows = DB::table('information_object as io')
                ->leftJoin('information_object_i18n as ioi', function ($j) use ($culture) {
                    $j->on('io.id', '=', 'ioi.id')->where('ioi.culture', '=', $culture);
                })
                ->leftJoin('slug as s', 'io.id', '=', 's.object_id')
                ->where('io.id', '!=', 1)
                ->where(function ($q) use ($query) {
                    $q->where('ioi.title', 'LIKE', '%' . $query . '%')
                      ->orWhere('io.identifier', 'LIKE', '%' . $query . '%');
                })
                ->select('io.id', 'ioi.title', 's.slug', 'io.identifier')
                ->orderBy('ioi.title')
                ->limit(12)
                ->get();

            foreach ($rows as $row) {
                $row->thumbnailUrl = $this->resolveThumbnailUrl($row->id);
                $row->url = '/index.php/' . $row->slug;
                $results[] = $row;
            }
        }

        return $this->renderText(json_encode(['results' => $results]));
    }

    /**
     * Resolve the thumbnail URL for an information object.
     */
    private function resolveThumbnailUrl(int $objectId): ?string
    {
        $thumb = DB::table('digital_object as m')
            ->join('digital_object as t', function ($j) {
                $j->on('t.parent_id', '=', 'm.id')->where('t.usage_id', '=', 142);
            })
            ->where('m.object_id', $objectId)
            ->where('m.usage_id', 140)
            ->select(DB::raw("CONCAT(t.path, t.name) as thumb_url"))
            ->first();

        return $thumb ? $thumb->thumb_url : null;
    }

    // =========================================================================
    // EMAIL NOTIFICATION HELPERS
    // =========================================================================

    /**
     * Send researcher-related email notification via core EmailService
     */
    protected function sendResearcherEmail($type, $researcher, $reason = '')
    {
        if (!$this->isResearchEmailEnabled() || !$this->loadEmailService()) {
            return;
        }
        try {
            // Convert array to object if needed (registration passes array)
            if (is_array($researcher)) {
                $researcher = (object) $researcher;
                if (empty($researcher->id) && !empty($researcher->user_id)) {
                    $dbResearcher = DB::table('research_researcher')
                        ->where('user_id', $researcher->user_id)
                        ->first();
                    if ($dbResearcher) {
                        $researcher->id = $dbResearcher->id;
                    }
                }
            }

            $email = $researcher->email ?? null;
            if (!$email) {
                return;
            }

            $baseUrl = \sfConfig::get('app_siteBaseUrl', '');
            $name = ($researcher->first_name ?? '') . ' ' . ($researcher->last_name ?? '');
            $placeholders = [
                'name' => trim($name),
                'email' => $email,
                'login_url' => $baseUrl . '/index.php/user/login',
                'reason' => $reason,
            ];

            switch ($type) {
                case 'pending':
                    $this->sendTemplatedEmail($email, 'researcher_pending', $placeholders,
                        'Registration Received',
                        "Dear {name},\n\nThank you for registering as a researcher. Your application is being reviewed.\n\nYou will be notified once approved.\n\nBest regards,\nThe Archive Team");
                    // Also notify staff: the New Researcher addresses at AHG Settings > Email
                    $placeholders['institution'] = ($researcher->institution ?? '') ?: 'Not specified';
                    $placeholders['review_url'] = $baseUrl . '/index.php/research/' . (empty($researcher->id) ? 'researchers' : 'viewResearcher?id=' . $researcher->id);
                    $staff = trim((string) \AhgCore\Services\EmailService::getSetting('notify_new_researcher', ''));
                    $this->sendTemplatedEmail($staff ?: $this->getAdminNotifyEmail(), 'admin_new_researcher', $placeholders,
                        'New Researcher Registration: ' . trim($name),
                        "Dear Admin,\n\nA new researcher has registered:\n\nName: {name}\nEmail: {email}\n\nPlease review and approve/reject.\n\nBest regards,\nThe Archive Team");
                    break;
                case 'approved':
                    $placeholders['login_url'] = $baseUrl . '/index.php/user/login';
                    $this->sendTemplatedEmail($email, 'researcher_approved', $placeholders,
                        'Registration Approved',
                        "Dear {name},\n\nYour researcher registration has been approved.\n\nYou can now log in and access the research workspace:\n{login_url}\n\nBest regards,\nThe Archive Team");
                    break;
                case 'rejected':
                    $this->sendTemplatedEmail($email, 'researcher_rejected', $placeholders,
                        'Registration Update',
                        "Dear {name},\n\nYour researcher registration could not be approved at this time.\n\nReason: {reason}\n\nPlease contact us if you have questions.\n\nBest regards,\nThe Archive Team");
                    break;
            }
        } catch (\Exception $e) {
            error_log('Research email notification failed: ' . $e->getMessage());
        }
    }

    /**
     * Check if research email notifications are enabled.
     */
    protected function isResearchEmailEnabled(): bool
    {
        // Default to enabled if not set (or unreadable)
        $enabled = \AtomExtensions\Services\AhgSettingsService::get('research_email_notifications');
        if ($enabled === null) {
            return true;
        }
        return $enabled !== 'false' && $enabled !== '0';
    }

    /**
     * Ensure EmailService is loaded and enabled.
     */
    protected function loadEmailService(): bool
    {
        $emailServicePath = \sfConfig::get('sf_plugins_dir', '')
            . '/ahgCorePlugin/lib/Services/EmailService.php';
        if (!class_exists('AhgCore\Services\EmailService') && file_exists($emailServicePath)) {
            require_once $emailServicePath;
        }
        return class_exists('AhgCore\Services\EmailService') && \AhgCore\Services\EmailService::isEnabled();
    }

    /**
     * Send booking-related email notification using template from settings.
     */
    protected function sendBookingEmail($booking, $status)
    {
        if (!$this->isResearchEmailEnabled() || !$this->loadEmailService()) {
            return;
        }
        try {
            $researcher = DB::table('research_researcher')
                ->where('id', $booking->researcher_id)
                ->first();
            if (!$researcher || empty($researcher->email)) {
                return;
            }

            $placeholders = [
                'name' => $researcher->first_name . ' ' . $researcher->last_name,
                'date' => $booking->booking_date,
                'time' => substr($booking->start_time, 0, 5) . ' - ' . substr($booking->end_time, 0, 5),
                'room' => $booking->room_name ?? 'Reading Room',
            ];

            if ($status === 'confirmed') {
                $this->sendTemplatedEmail($researcher->email, 'booking_confirmed', $placeholders,
                    'Booking Confirmed',
                    "Dear {name},\n\nYour reading room booking has been confirmed.\n\nDate: {date}\nTime: {time}\nRoom: {room}\n\nBest regards,\nThe Archive Team");
            } elseif ($status === 'cancelled') {
                $this->sendTemplatedEmail($researcher->email, 'booking_cancelled', $placeholders,
                    'Booking Cancelled',
                    "Dear {name},\n\nYour reading room booking for {date} has been cancelled.\n\nIf you have questions, please contact us.\n\nBest regards,\nThe Archive Team");
            }
        } catch (\Exception $e) {
            error_log('Research booking email failed: ' . $e->getMessage());
        }
    }

    /**
     * Send collaborator invitation email using template from settings.
     */
    protected function sendCollaboratorInviteEmail($invitedResearcher, $email, $project, $inviter, $role, $isExternal = false)
    {
        if (!$this->isResearchEmailEnabled() || !$this->loadEmailService()) {
            return;
        }
        try {
            $baseUrl = \sfConfig::get('app_siteBaseUrl', '');
            $recipientName = $invitedResearcher
                ? $invitedResearcher->first_name . ' ' . $invitedResearcher->last_name
                : 'Colleague';

            $placeholders = [
                'name' => $recipientName,
                'inviter_name' => $inviter->first_name . ' ' . $inviter->last_name,
                'project_title' => $project->title,
                'role' => ucfirst($role),
                'project_url' => $baseUrl . '/index.php/research/project/' . $project->id,
                'register_url' => $baseUrl . '/index.php/research/register',
            ];

            $templateKey = $isExternal ? 'collaborator_external' : 'collaborator_invite';
            $fallbackSubject = 'You have been invited to collaborate on a research project';
            $fallbackBody = $isExternal
                ? "Dear Colleague,\n\n{inviter_name} has invited you to collaborate on the research project \"{project_title}\" as a {role}.\n\nTo accept this invitation, you first need to register as a researcher:\n{register_url}\n\nAfter registration and approval, you will be able to join the project.\n\nBest regards,\nThe Archive Team"
                : "Dear {name},\n\n{inviter_name} has invited you to collaborate on the research project \"{project_title}\" as a {role}.\n\nView the project and accept the invitation:\n{project_url}\n\nBest regards,\nThe Archive Team";

            $this->sendTemplatedEmail($email, $templateKey, $placeholders, $fallbackSubject, $fallbackBody);
        } catch (\Exception $e) {
            error_log('Collaborator invite email failed: ' . $e->getMessage());
        }
    }

    /**
     * Send a templated email using template from email_setting table.
     * Checks research_email_notifications toggle first.
     * Hardcoded fallback subject/body used ONLY if no template found in DB.
     */
    protected function sendTemplatedEmail($toEmail, $templateKey, array $placeholders, $fallbackSubject = '', $fallbackBody = '')
    {
        if (!$this->isResearchEmailEnabled() || !$this->loadEmailService()) {
            return false;
        }
        try {
            $subject = \AhgCore\Services\EmailService::getSetting('email_' . $templateKey . '_subject', $fallbackSubject);
            $body = \AhgCore\Services\EmailService::getSetting('email_' . $templateKey . '_body', $fallbackBody);
            $body = \AhgCore\Services\EmailService::parseTemplate($body, $placeholders);

            return \AhgCore\Services\EmailService::send($toEmail, $subject, $body);
        } catch (\Exception $e) {
            error_log('Research templated email failed (' . $templateKey . '): ' . $e->getMessage());
            return false;
        }
    }

    /** Plain notice to the staff addresses in an email setting. Never breaks the page. */
    private function emailStaff(string $setting, string $subject, string $body): void
    {
        try {
            if (!$this->isResearchEmailEnabled() || !$this->loadEmailService()) {
                return;
            }
            $to = (string) \AhgCore\Services\EmailService::getSetting($setting, '');
            if ('' !== trim($to)) {
                \AhgCore\Services\EmailService::send($to, $subject, $body . "\n\n" . \sfConfig::get('app_siteTitle', ''));
            }
        } catch (\Throwable $e) {
            error_log('Research staff email failed: ' . $e->getMessage());
        }
    }

    /** The admin address in the settings, else the active administrators of this site. */
    protected function getAdminNotifyEmail(): string
    {
        try {
            return DB::table('email_setting')->where('setting_key', 'notify_admin_email')->value('setting_value')
                ?: \sfConfig::get('app_siteAdminEmail')
                ?: DB::table('user as u')->join('acl_user_group as g', 'g.user_id', '=', 'u.id')
                    ->where('g.group_id', 100)->where('u.active', 1)->pluck('u.email')->implode(',');
        } catch (\Exception $e) {
            error_log('Admin notify address: ' . $e->getMessage());

            return '';
        }
    }

    // =========================================================================
    // ISSUE 159 PHASE 2a: SNAPSHOTS
    // =========================================================================

    protected function loadSnapshotService(): \SnapshotService
    {
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/SnapshotService.php';
        return new \SnapshotService();
    }

    public function executeSnapshots($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $projectId = (int) $request->getParameter('project_id');
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new \ProjectService();
        $this->project = $projectService->getProject($projectId, $this->researcher->id);
        if (!$this->project) { $this->forward404('Project not found'); }

        $snapshotService = $this->loadSnapshotService();
        $this->snapshots = $snapshotService->getProjectSnapshots($projectId);
        $this->collections = $this->service->getCollections($this->researcher->id);
    }

    public function executeCreateSnapshot($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) { $this->redirect('research/register'); }

        $snapshotService = $this->loadSnapshotService();
        $projectId = (int) $request->getParameter('project_id');

        if ($request->isMethod('post')) {
            try {
                $collectionId = $request->getParameter('collection_id');
                if ($collectionId) {
                    $id = $snapshotService->freezeCollectionAsSnapshot($projectId, (int) $collectionId, $researcher->id);
                } else {
                    $id = $snapshotService->createSnapshot($projectId, $researcher->id, [
                        'title' => $request->getParameter('title'),
                        'description' => $request->getParameter('description'),
                    ]);
                }
                $this->getUser()->setFlash('success', 'Snapshot created');
                $this->redirect('/research/snapshot/' . $id);
            } catch (\sfStopException $stop) {
                throw $stop;
            } catch (\Exception $e) {
                $this->getUser()->setFlash('error', $e->getMessage());
            }
        }
        $this->redirect('/research/snapshots/' . $projectId);
    }

    /**
     * A snapshot belongs to a project: only its owner, an accepted collaborator or
     * an administrator may open, compare or delete it (audit, Dec 2026: any
     * researcher could, by id).
     */
    protected function requireSnapshotAccess(?object $snapshot): void
    {
        if (!$snapshot) {
            $this->forward404('Snapshot not found');
        }
        if ($this->getUser()->isAdministrator()) {
            return;
        }
        $researcher = $this->service->getResearcherByUserId((int) $this->getUser()->getAttribute('user_id'));
        $pid = (int) $snapshot->project_id;
        $ok = $researcher && (
            DB::table('research_project')->where('id', $pid)->where('owner_id', $researcher->id)->exists()
            || DB::table('research_project_collaborator')->where('project_id', $pid)->where('researcher_id', $researcher->id)
                ->where('status', 'accepted')->exists()
        );
        if (!$ok) {
            $this->forward404('Snapshot not found');
        }
    }

    public function executeViewSnapshot($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $snapshotService = $this->loadSnapshotService();
        $id = (int) $request->getParameter('id');
        $this->snapshot = $snapshotService->getSnapshot($id);
        $this->requireSnapshotAccess($this->snapshot);

        // ODRL enforcement
        $odrl = $this->enforceOdrl('snapshot', $id, $this->researcher->id, 'use');
        if ($odrl && !$odrl['permitted']) { $this->redirect('research/dashboard'); }

        $page = (int) $request->getParameter('page', 1);
        $this->items = $snapshotService->getSnapshotItems($id, $page, 50);
    }

    public function executeCompareSnapshots($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $snapshotService = $this->loadSnapshotService();
        $snapshotA = (int) $request->getParameter('snapshot_a');
        $snapshotB = (int) $request->getParameter('snapshot_b');

        $this->snapshotA = $snapshotService->getSnapshot($snapshotA);
        $this->snapshotB = $snapshotService->getSnapshot($snapshotB);
        $this->requireSnapshotAccess($this->snapshotA);
        $this->requireSnapshotAccess($this->snapshotB);

        $this->diff = $snapshotService->compareSnapshots($snapshotA, $snapshotB);
    }

    public function executeDeleteSnapshot($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $snapshotService = $this->loadSnapshotService();
        $id = (int) $request->getParameter('id');
        $snapshot = $snapshotService->getSnapshot($id);
        $this->requireSnapshotAccess($snapshot);

        if ($request->isMethod('post')) {
            $snapshotService->deleteSnapshot($id);
            $this->getUser()->setFlash('success', 'Snapshot deleted');
            $this->redirect('/research/snapshots/' . $snapshot->project_id);
        }
        $this->redirect('/research/snapshot/' . $id);
    }

    // =========================================================================
    // ISSUE 159 PHASE 2a: HYPOTHESES
    // =========================================================================

    protected function loadHypothesisService(): \HypothesisService
    {
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/HypothesisService.php';
        return new \HypothesisService();
    }

    public function executeHypotheses($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $projectId = (int) $request->getParameter('project_id');
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new \ProjectService();
        $this->project = $projectService->getProject($projectId, $this->researcher->id);
        if (!$this->project) { $this->forward404('Project not found'); }

        $hypothesisService = $this->loadHypothesisService();
        $this->hypotheses = $hypothesisService->getProjectHypotheses($projectId);

        if ($request->isMethod('post') && $request->getParameter('form_action') === 'create') {
            try {
                $id = $hypothesisService->createHypothesis($projectId, $this->researcher->id, [
                    'statement' => $request->getParameter('statement'),
                    'tags' => $request->getParameter('tags'),
                ]);
                $this->getUser()->setFlash('success', 'Hypothesis created');
                $this->redirect('/research/hypothesis/' . $id);
            } catch (\sfStopException $stop) {
                throw $stop;
            } catch (\Exception $e) {
                $this->getUser()->setFlash('error', $e->getMessage());
            }
        }
    }

    public function executeViewHypothesis($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $hypothesisService = $this->loadHypothesisService();
        $id = (int) $request->getParameter('id');
        $this->hypothesis = $hypothesisService->getHypothesis($id);
        if (!$this->hypothesis) { $this->forward404('Hypothesis not found'); }
    }

    public function executeUpdateHypothesis($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $hypothesisService = $this->loadHypothesisService();
        $id = (int) $request->getParameter('id');

        // SECURITY: verify the current researcher owns this hypothesis -
        // previously any researcher could update/delete/add-evidence by id.
        $hypo = $hypothesisService->getHypothesis($id);
        $hypoResearcher = $this->service->getResearcherByUserId($this->getUser()->getAttribute('user_id'));
        if (!$hypo || !$hypoResearcher
            || (!$this->getUser()->isAdministrator() && (int) ($hypo->researcher_id ?? 0) !== (int) $hypoResearcher->id)) {
            $this->forward404();
        }

        if ($request->isMethod('post')) {
            $formAction = $request->getParameter('form_action');
            try {
                if ($formAction === 'update_status') {
                    $hypothesisService->updateStatus($id, $request->getParameter('status'));
                    $this->getUser()->setFlash('success', 'Status updated');
                } elseif ($formAction === 'add_evidence') {
                    $hypothesisService->addEvidence($id, [
                        'source_type' => $request->getParameter('source_type'),
                        'source_id' => (int) $request->getParameter('source_id'),
                        'relationship' => $request->getParameter('relationship'),
                        'confidence' => $request->getParameter('confidence'),
                        'note' => $request->getParameter('note'),
                        'added_by' => (int) $this->service->getResearcherByUserId($this->getUser()->getAttribute('user_id'))->id,
                    ]);
                    $this->getUser()->setFlash('success', 'Evidence added');
                } elseif ($formAction === 'remove_evidence') {
                    $hypothesisService->removeEvidence((int) $request->getParameter('evidence_id'));
                    $this->getUser()->setFlash('success', 'Evidence removed');
                } elseif ($formAction === 'delete') {
                    $hypothesis = $hypothesisService->getHypothesis($id);
                    $projectId = $hypothesis->project_id ?? null;
                    $hypothesisService->deleteHypothesis($id);
                    $this->getUser()->setFlash('success', 'Hypothesis deleted');
                    if ($projectId) {
                        $this->redirect('/research/hypotheses/' . $projectId);
                    }
                    $this->redirect('/research/projects');
                } else {
                    $hypothesisService->updateHypothesis($id, [
                        'statement' => $request->getParameter('statement'),
                        'tags' => $request->getParameter('tags'),
                    ]);
                    $this->getUser()->setFlash('success', 'Hypothesis updated');
                }
            } catch (\sfStopException $stop) {
                throw $stop;
            } catch (\Exception $e) {
                $this->getUser()->setFlash('error', $e->getMessage());
            }
        }
        $this->redirect('/research/hypothesis/' . $id);
    }

    // =========================================================================
    // ISSUE 159 PHASE 2a: SOURCE ASSESSMENT & TRUST SCORING
    // =========================================================================

    protected function loadTrustScoringService(): \TrustScoringService
    {
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/TrustScoringService.php';
        return new \TrustScoringService();
    }

    /**
     * Browse all source assessments.
     * URL: /research/assessments
     */
    public function executeBrowseAssessments($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $culture = \AtomExtensions\Helpers\CultureHelper::getCulture();
        $filterResearcher = $request->getParameter('researcher_id');

        $query = DB::table('research_source_assessment as sa')
            ->leftJoin('information_object_i18n as ioi', function ($j) use ($culture) {
                $j->on('sa.object_id', '=', 'ioi.id')->where('ioi.culture', '=', $culture);
            })
            ->leftJoin('slug as s', 'sa.object_id', '=', 's.object_id')
            ->leftJoin('research_researcher as r', 'sa.researcher_id', '=', 'r.id')
            ->select(
                'sa.*',
                'ioi.title as object_title',
                's.slug',
                'r.first_name',
                'r.last_name'
            )
            ->orderByDesc('sa.assessed_at');

        if ($filterResearcher) {
            $query->where('sa.researcher_id', (int) $filterResearcher);
        }

        $this->assessments = $query->limit(100)->get()->toArray();
        $this->filterResearcherId = $filterResearcher;

        // Metrics summary per object
        $objectIds = array_unique(array_column($this->assessments, 'object_id'));
        $this->metricCounts = [];
        if (!empty($objectIds)) {
            $counts = DB::table('research_quality_metric')
                ->whereIn('object_id', $objectIds)
                ->selectRaw('object_id, COUNT(*) as cnt')
                ->groupBy('object_id')
                ->pluck('cnt', 'object_id')->toArray();
            $this->metricCounts = $counts;
        }
    }

    public function executeSourceAssessment($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $objectId = (int) $request->getParameter('object_id');
        $trustService = $this->loadTrustScoringService();

        // Handle metric add/delete
        if ($request->isMethod('post')) {
            $action = $request->getParameter('form_action');
            if ($action === 'add_metric') {
                DB::table('research_quality_metric')->insert([
                    'object_id' => $objectId,
                    'metric_type' => $request->getParameter('metric_type'),
                    'metric_value' => (float) $request->getParameter('metric_value'),
                    'source_service' => $request->getParameter('source_service') ?: 'manual_check',
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
                $this->getUser()->setFlash('success', 'Metric added');
                $this->redirect('/research/source-assessment/' . $objectId);
            }
            if ($action === 'delete_metric') {
                DB::table('research_quality_metric')
                    ->where('id', (int) $request->getParameter('metric_id'))
                    ->where('object_id', $objectId)
                    ->delete();
                $this->getUser()->setFlash('success', 'Metric deleted');
                $this->redirect('/research/source-assessment/' . $objectId);
            }
        }

        $this->assessment = $trustService->getAssessment($objectId, $this->researcher->id);
        $this->history = $trustService->getAssessmentHistory($objectId);
        $this->metrics = $trustService->getQualityMetrics($objectId);
        $this->objectId = $objectId;

        // Get object title for display
        $this->objectTitle = DB::table('information_object_i18n')
            ->where('id', $objectId)->where('culture', \AtomExtensions\Helpers\CultureHelper::getCulture())
            ->value('title') ?? 'Object #' . $objectId;
    }

    public function executeSaveSourceAssessment($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) { $this->redirect('research/register'); }

        $objectId = (int) $request->getParameter('object_id');
        $trustService = $this->loadTrustScoringService();

        if ($request->isMethod('post')) {
            try {
                $trustService->assessSource($objectId, $researcher->id, [
                    'source_type' => $request->getParameter('source_type'),
                    'source_form' => $request->getParameter('source_form'),
                    'completeness' => $request->getParameter('completeness'),
                    'rationale' => $request->getParameter('rationale'),
                    'bias_context' => $request->getParameter('bias_context'),
                ]);
                $this->getUser()->setFlash('success', 'Assessment saved');
            } catch (\Exception $e) {
                $this->getUser()->setFlash('error', $e->getMessage());
            }
        }
        $this->redirect('/research/source-assessment/' . $objectId);
    }

    public function executeTrustScore($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            if ($request->getParameter('format') === 'json') {
                $this->getResponse()->setContentType('application/json');
                return $this->renderText(json_encode(['error' => 'Not authenticated']));
            }
            $this->redirect('user/login');
        }

        $objectId = (int) $request->getParameter('object_id');
        $trustService = $this->loadTrustScoringService();
        $score = $trustService->computeTrustScore($objectId);

        // JSON mode
        if ($request->getParameter('format') === 'json') {
            $this->getResponse()->setContentType('application/json');
            return $this->renderText(json_encode(['object_id' => $objectId, 'trust_score' => $score]));
        }

        // HTML mode
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $this->objectId = $objectId;
        $this->score = $score;
        $this->assessment = $trustService->getAssessment($objectId);
        $this->assessmentHistory = $trustService->getAssessmentHistory($objectId);
        $this->qualityMetrics = $trustService->getQualityMetrics($objectId);

        // Get object info for display
        $this->objectInfo = DB::table('information_object as io')
            ->leftJoin('information_object_i18n as i18n', function ($j) {
                $j->on('io.id', '=', 'i18n.id')->where('i18n.culture', '=', 'en');
            })
            ->leftJoin('slug as s', 's.object_id', '=', 'io.id')
            ->where('io.id', $objectId)
            ->select('io.id', 'i18n.title', 's.slug', 'io.identifier')
            ->first();

        $this->sidebarActive = $this->getSidebarActiveKey();
    }

    // =========================================================================
    // ISSUE 159 PHASE 2a: W3C WEB ANNOTATIONS v2
    // =========================================================================

    protected function loadWebAnnotationService(): \WebAnnotationService
    {
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/WebAnnotationService.php';
        return new \WebAnnotationService();
    }

    public function executeAnnotationStudio($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $objectId = (int) $request->getParameter('object_id');
        $annotationService = $this->loadWebAnnotationService();
        $this->annotations = $annotationService->getObjectAnnotations($objectId, null, [
            'researcher_id' => $this->researcher->id,
        ]);
        $this->objectId = $objectId;

        // Get object title
        $this->objectTitle = DB::table('information_object_i18n')
            ->where('id', $objectId)->where('culture', \AtomExtensions\Helpers\CultureHelper::getCulture())
            ->value('title') ?? 'Object #' . $objectId;

        // Load digital object image URL for the canvas
        $this->imageUrl = null;
        $do = DB::table('digital_object')->where('object_id', $objectId)->first();
        if ($do) {
            // Try reference image (usage_id=141) first, then master (usage_id=140)
            $ref = DB::table('digital_object')
                ->where('parent_id', $do->id)
                ->where('usage_id', 141)
                ->first();
            if ($ref) {
                $this->imageUrl = '/' . ltrim($ref->path, '/') . $ref->name;
            } else {
                // Fall back to master digital object
                $this->imageUrl = '/' . ltrim($do->path, '/') . $do->name;
            }
        }

        // Detect 3D model for media-aware annotation (direct DB query to avoid helper redeclaration conflicts)
        $this->has3DModel = false;
        $this->model3D = null;
        try {
            $model3d = DB::table('object_3d_model')
                ->where('object_id', $objectId)
                ->where('is_public', 1)
                ->orderByDesc('is_primary')
                ->orderBy('display_order')
                ->first();
            if ($model3d) {
                $this->has3DModel = true;
                $this->model3D = $model3d;
            }
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // object_3d_model table doesn't exist - ahg3DModelPlugin not installed
        }

        // Fallback: detect 3D digital objects (glb/gltf/obj) when object_3d_model has no entry
        if (!$this->has3DModel && $do) {
            $threeDMimes = ['model/gltf-binary', 'model/gltf+json', 'model/obj', 'model/stl', 'model/vnd.usdz+zip'];
            $threeDExts = ['glb', 'gltf', 'obj', 'stl', 'usdz', 'ply'];
            $doMime = $do->mime_type ?? '';
            $doExt = strtolower(pathinfo($do->name ?? '', PATHINFO_EXTENSION));

            if (in_array($doMime, $threeDMimes) || in_array($doExt, $threeDExts)) {
                $this->has3DModel = true;
                // Build a compatible object mimicking object_3d_model structure
                $this->model3D = (object) [
                    'id' => $do->id,
                    'object_id' => $objectId,
                    'filename' => $do->name,
                    'original_filename' => $do->name,
                    'file_path' => $do->path,
                    'file_size' => $do->byte_size ?? 0,
                    'mime_type' => $doMime,
                    'format' => $doExt ?: 'glb',
                    'auto_rotate' => 1,
                    'shadow_intensity' => '1.00',
                    'background_color' => '#1a1a2e',
                    'is_primary' => 1,
                    'is_public' => 1,
                ];
                // Only clear imageUrl if no reference image was already found
                if (empty($this->imageUrl)) {
                    $this->imageUrl = null;
                }
            }
        }

        // Slug for "View Full Record" link
        $this->objectSlug = DB::table('slug')->where('object_id', $objectId)->value('slug');
    }

    public function executeCreateAnnotationV2($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) {
            return $this->renderText(json_encode(['error' => 'Not a researcher']));
        }

        $annotationService = $this->loadWebAnnotationService();

        if ($request->isMethod('post')) {
            try {
                $body = json_decode($request->getContent(), true) ?: [];

                // Delete annotation
                if (!empty($body['delete_annotation'])) {
                    $annId = (int) ($body['annotation_id'] ?? 0);
                    DB::table('research_annotation_target')->where('annotation_id', $annId)->delete();
                    DB::table('research_annotation_v2')->where('id', $annId)->delete();
                    return $this->renderText(json_encode(['success' => true]));
                }

                // Update annotation
                if (!empty($body['update_annotation'])) {
                    $annId = (int) ($body['annotation_id'] ?? 0);
                    $update = [];
                    if (isset($body['body'])) {
                        $update['body_json'] = json_encode($body['body']);
                    }
                    if (isset($body['motivation'])) {
                        $update['motivation'] = $body['motivation'];
                    }
                    if (!empty($update)) {
                        $update['updated_at'] = date('Y-m-d H:i:s');
                        DB::table('research_annotation_v2')->where('id', $annId)->update($update);
                    }
                    return $this->renderText(json_encode(['success' => true]));
                }

                // Delete target
                if (!empty($body['delete_target'])) {
                    $targetId = (int) ($body['target_id'] ?? 0);
                    DB::table('research_annotation_target')->where('id', $targetId)->delete();
                    return $this->renderText(json_encode(['success' => true]));
                }

                // Add target to existing annotation
                if (!empty($body['add_target'])) {
                    $annId = (int) ($body['annotation_id'] ?? 0);
                    DB::table('research_annotation_target')->insert([
                        'annotation_id' => $annId,
                        'source_type' => $body['source_type'] ?? 'information_object',
                        'source_id' => (int) ($body['source_id'] ?? 0),
                        'selector_type' => $body['selector_type'] ?? null,
                        'selector_json' => isset($body['selector_json']) ? json_encode($body['selector_json']) : null,
                        'created_at' => date('Y-m-d H:i:s'),
                    ]);
                    return $this->renderText(json_encode(['success' => true]));
                }

                // Create annotation
                $id = $annotationService->createAnnotation($researcher->id, array_merge($body, [
                    'project_id' => $request->getParameter('project_id') ?: ($body['project_id'] ?? null),
                ]));
                return $this->renderText(json_encode(['success' => true, 'id' => $id]));
            } catch (\Exception $e) {
                return $this->renderText(json_encode(['error' => $e->getMessage()]));
            }
        }
        return $this->renderText(json_encode(['error' => 'POST required']));
    }

    public function executeViewAnnotationV2($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }
        $annotationService = $this->loadWebAnnotationService();
        $id = (int) $request->getParameter('id');
        $annotation = $annotationService->getAnnotation($id);
        if (!$annotation) {
            return $this->renderText(json_encode(['error' => 'Not found']));
        }
        return $this->renderText(json_encode(['annotation' => $annotation]));
    }

    public function executeExportAnnotationsIIIF($request)
    {
        $this->getResponse()->setContentType('application/ld+json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }
        $annotationService = $this->loadWebAnnotationService();
        $objectId = (int) $request->getParameter('object_id');
        $annotationList = $annotationService->exportAsIIIFAnnotationList($objectId);
        return $this->renderText(json_encode($annotationList, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    public function executeImportAnnotationsIIIF($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) {
            return $this->renderText(json_encode(['error' => 'Not a researcher']));
        }

        $annotationService = $this->loadWebAnnotationService();
        $objectId = (int) $request->getParameter('object_id');

        if ($request->isMethod('post')) {
            try {
                $iiifData = json_decode($request->getContent(), true) ?: [];
                $count = $annotationService->importIIIFAnnotations($researcher->id, $objectId, $iiifData);
                return $this->renderText(json_encode(['success' => true, 'imported' => $count]));
            } catch (\Exception $e) {
                return $this->renderText(json_encode(['error' => $e->getMessage()]));
            }
        }
        return $this->renderText(json_encode(['error' => 'POST required']));
    }

    // =========================================================================
    // ISSUE 159 PHASE 2a: ASSERTIONS (KNOWLEDGE GRAPH)
    // =========================================================================

    protected function loadAssertionService(): \AssertionService
    {
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/AssertionService.php';
        return new \AssertionService();
    }

    public function executeAssertions($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $projectId = (int) $request->getParameter('project_id');
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new \ProjectService();
        $this->project = $projectService->getProject($projectId, $this->researcher->id);
        if (!$this->project) { $this->forward404('Project not found'); }

        $assertionService = $this->loadAssertionService();
        $this->assertions = $assertionService->getProjectAssertions($projectId, [
            'assertion_type' => $request->getParameter('assertion_type'),
            'status' => $request->getParameter('status'),
        ]);
    }

    public function executeCreateAssertion($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) {
            return $this->renderText(json_encode(['error' => 'Not a researcher']));
        }

        $assertionService = $this->loadAssertionService();

        if ($request->isMethod('post')) {
            try {
                $body = json_decode($request->getContent(), true) ?: [];
                $id = $assertionService->createAssertion($researcher->id, $body);
                return $this->renderText(json_encode(['success' => true, 'id' => $id]));
            } catch (\Exception $e) {
                return $this->renderText(json_encode(['error' => $e->getMessage()]));
            }
        }
        return $this->renderText(json_encode(['error' => 'POST required']));
    }

    public function executeViewAssertion($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $assertionService = $this->loadAssertionService();
        $id = (int) $request->getParameter('id');
        $this->assertion = $assertionService->getAssertion($id);
        if (!$this->assertion) { $this->forward404('Assertion not found'); }

        $this->conflicts = $assertionService->detectConflicts($id);
    }

    public function executeUpdateAssertionStatus($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) {
            return $this->renderText(json_encode(['error' => 'Not a researcher']));
        }

        $assertionService = $this->loadAssertionService();
        $id = (int) $request->getParameter('id');

        if ($request->isMethod('post')) {
            try {
                $status = $request->getParameter('status') ?: json_decode($request->getContent(), true)['status'] ?? '';
                $assertionService->updateStatus($id, $status, $researcher->id);
                return $this->renderText(json_encode(['success' => true]));
            } catch (\Exception $e) {
                return $this->renderText(json_encode(['error' => $e->getMessage()]));
            }
        }
        return $this->renderText(json_encode(['error' => 'POST required']));
    }

    public function executeAddAssertionEvidence($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) {
            return $this->renderText(json_encode(['error' => 'Not a researcher']));
        }

        $assertionService = $this->loadAssertionService();
        $assertionId = (int) $request->getParameter('id');

        if ($request->isMethod('post')) {
            try {
                $body = json_decode($request->getContent(), true) ?: [];
                $body['added_by'] = $researcher->id;
                $evidenceId = $assertionService->addEvidence($assertionId, $body);
                return $this->renderText(json_encode(['success' => true, 'id' => $evidenceId]));
            } catch (\Exception $e) {
                return $this->renderText(json_encode(['error' => $e->getMessage()]));
            }
        }
        return $this->renderText(json_encode(['error' => 'POST required']));
    }

    public function executeAssertionConflicts($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }
        $assertionService = $this->loadAssertionService();
        $id = (int) $request->getParameter('id');
        $conflicts = $assertionService->detectConflicts($id);
        return $this->renderText(json_encode(['conflicts' => $conflicts]));
    }

    public function executeKnowledgeGraph($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $projectId = (int) $request->getParameter('project_id');
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new \ProjectService();
        $this->project = $projectService->getProject($projectId, $this->researcher->id);
        if (!$this->project) { $this->forward404('Project not found'); }

        $this->projectId = $projectId;
    }

    public function executeKnowledgeGraphData($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/GraphService.php';
        $graphService = new \GraphService();

        $projectId = (int) $request->getParameter('project_id');
        $graph = $graphService->buildRelationshipGraph($projectId, [
            'assertion_type' => $request->getParameter('assertion_type'),
            'status' => $request->getParameter('status'),
        ]);
        return $this->renderText(json_encode($graph));
    }

    // =========================================================================
    // ISSUE 159 PHASE 2b: EXTRACTION ORCHESTRATION
    // =========================================================================

    protected function loadExtractionService(): \ExtractionOrchestrationService
    {
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ExtractionOrchestrationService.php';
        return new \ExtractionOrchestrationService();
    }

    public function executeExtractionJobs($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $projectId = (int) $request->getParameter('project_id');
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new \ProjectService();
        $this->project = $projectService->getProject($projectId, $this->researcher->id);
        if (!$this->project) { $this->forward404('Project not found'); }

        $extractionService = $this->loadExtractionService();
        $this->jobs = $extractionService->getProjectJobs($projectId);
        $this->collections = $this->service->getCollections($this->researcher->id);
    }

    public function executeCreateExtractionJob($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) { $this->redirect('research/register'); }

        $extractionService = $this->loadExtractionService();
        $projectId = (int) $request->getParameter('project_id');

        if ($request->isMethod('post')) {
            try {
                $params = [];
                if ($request->getParameter('language')) { $params['language'] = $request->getParameter('language'); }
                if ($request->getParameter('model')) { $params['model'] = $request->getParameter('model'); }

                $jobId = $extractionService->createJob(
                    $projectId,
                    (int) $request->getParameter('collection_id'),
                    $researcher->id,
                    $request->getParameter('extraction_type'),
                    $params
                );
                $this->getUser()->setFlash('success', 'Extraction job created');
                $this->redirect('/research/extraction-job/' . $jobId);
            } catch (\sfStopException $stop) {
                throw $stop;
            } catch (\Exception $e) {
                $this->getUser()->setFlash('error', $e->getMessage());
            }
        }
        $this->redirect('/research/extraction-jobs/' . $projectId);
    }

    public function executeViewExtractionJob($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $extractionService = $this->loadExtractionService();
        $id = (int) $request->getParameter('id');
        $this->job = $extractionService->getJob($id);
        if (!$this->job) { $this->forward404('Extraction job not found'); }

        $this->results = $extractionService->getJobResults($id, [
            'result_type' => $request->getParameter('result_type'),
        ]);
    }

    // =========================================================================
    // ISSUE 159 PHASE 2b: VALIDATION QUEUE
    // =========================================================================

    protected function loadValidationService(): \ValidationQueueService
    {
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ValidationQueueService.php';
        return new \ValidationQueueService();
    }

    public function executeValidationQueue($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $validationService = $this->loadValidationService();
        $page = max(1, (int) $request->getParameter('page', 1));
        $this->queue = $validationService->getQueue($this->researcher->id, [
            'status' => $request->getParameter('status', 'pending'),
            'result_type' => $request->getParameter('result_type'),
            'extraction_type' => $request->getParameter('extraction_type'),
            'min_confidence' => $request->getParameter('min_confidence'),
        ], $page, 25);
        $this->pendingCount = $validationService->getPendingCount($this->researcher->id);
        $this->stats = $validationService->getQueueStats($this->researcher->id);
    }

    public function executeValidateResult($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) {
            return $this->renderText(json_encode(['error' => 'Not a researcher']));
        }

        $validationService = $this->loadValidationService();
        $resultId = (int) $request->getParameter('id');

        if ($request->isMethod('post')) {
            try {
                $body = json_decode($request->getContent(), true) ?: [];
                $action = $body['form_action'] ?? $request->getParameter('form_action');

                if ($action === 'accept') {
                    $validationService->acceptResult($resultId, $researcher->id);
                    return $this->renderText(json_encode(['success' => true, 'action' => 'accepted']));
                } elseif ($action === 'reject') {
                    $reason = $body['reason'] ?? $request->getParameter('reason', '');
                    $validationService->rejectResult($resultId, $researcher->id, $reason);
                    return $this->renderText(json_encode(['success' => true, 'action' => 'rejected']));
                } elseif ($action === 'modify') {
                    $modifiedData = $body['modified_data'] ?? [];
                    $validationService->modifyResult($resultId, $researcher->id, $modifiedData);
                    return $this->renderText(json_encode(['success' => true, 'action' => 'modified']));
                }
                return $this->renderText(json_encode(['error' => 'Invalid action']));
            } catch (\Exception $e) {
                return $this->renderText(json_encode(['error' => $e->getMessage()]));
            }
        }
        return $this->renderText(json_encode(['error' => 'POST required']));
    }

    public function executeBulkValidate($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) {
            return $this->renderText(json_encode(['error' => 'Not a researcher']));
        }

        $validationService = $this->loadValidationService();

        if ($request->isMethod('post')) {
            try {
                $body = json_decode($request->getContent(), true) ?: [];
                $ids = $body['result_ids'] ?? [];
                $action = $body['form_action'] ?? 'accept';

                if ($action === 'accept') {
                    $count = $validationService->bulkAccept($ids, $researcher->id);
                    return $this->renderText(json_encode(['success' => true, 'count' => $count]));
                } elseif ($action === 'reject') {
                    $reason = $body['reason'] ?? '';
                    $count = $validationService->bulkReject($ids, $researcher->id, $reason);
                    return $this->renderText(json_encode(['success' => true, 'count' => $count]));
                }
                return $this->renderText(json_encode(['error' => 'Invalid action']));
            } catch (\Exception $e) {
                return $this->renderText(json_encode(['error' => $e->getMessage()]));
            }
        }
        return $this->renderText(json_encode(['error' => 'POST required']));
    }

    // =========================================================================
    // ISSUE 159 PHASE 2b: DOCUMENT TEMPLATES
    // =========================================================================

    public function executeDocumentTemplates($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $extractionService = $this->loadExtractionService();
        $this->templates = $extractionService->getDocumentTemplates();
    }

    public function executeEditDocumentTemplate($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $extractionService = $this->loadExtractionService();
        $id = $request->getParameter('id');

        if ($id) {
            $this->template = DB::table('research_document_template')->where('id', (int) $id)->first();
            if (!$this->template) { $this->forward404('Template not found'); }
        } else {
            $this->template = null;
        }

        if ($request->isMethod('post')) {
            // Handle delete
            if ($request->getParameter('form_action') === 'delete' && $id) {
                $extractionService->deleteDocumentTemplate((int) $id);
                $this->getUser()->setFlash('success', 'Template deleted');
                $this->redirect('research/document-templates');
            }

            try {
                $data = [
                    'name' => $request->getParameter('name'),
                    'document_type' => $request->getParameter('document_type'),
                    'description' => $request->getParameter('description'),
                    'fields_json' => $request->getParameter('fields_json') ?: '[]',
                    'created_by' => (int) $this->getUser()->getAttribute('user_id'),
                ];

                if ($id) {
                    $extractionService->updateDocumentTemplate((int) $id, $data);
                    $this->getUser()->setFlash('success', 'Template updated');
                } else {
                    $id = $extractionService->createDocumentTemplate($data);
                    $this->getUser()->setFlash('success', 'Template created');
                }
                $this->redirect('research/document-templates');
            } catch (\sfStopException $stop) {
                throw $stop;
            } catch (\Exception $e) {
                $this->getUser()->setFlash('error', $e->getMessage());
            }
        }
    }

    // =========================================================================
    // ISSUE 159 PHASE 2c: ENTITY RESOLUTION
    // =========================================================================

    protected function loadEntityResolutionService(): \EntityResolutionService
    {
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/EntityResolutionService.php';
        return new \EntityResolutionService();
    }

    public function executeEntityResolution($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $erService = $this->loadEntityResolutionService();
        $page = max(1, (int) $request->getParameter('page', 1));
        $this->proposals = $erService->getProposals([
            'status' => $request->getParameter('status'),
            'entity_type' => $request->getParameter('entity_type'),
            'relationship_type' => $request->getParameter('relationship_type'),
        ], $page, 25);
    }

    public function executeProposeEntityMatch($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }

        $erService = $this->loadEntityResolutionService();

        if ($request->isMethod('post')) {
            try {
                $body = json_decode($request->getContent(), true) ?: [];
                $id = $erService->proposeMatch($body);
                return $this->renderText(json_encode(['success' => true, 'id' => $id]));
            } catch (\Exception $e) {
                return $this->renderText(json_encode(['error' => $e->getMessage()]));
            }
        }
        return $this->renderText(json_encode(['error' => 'POST required']));
    }

    public function executeResolveEntityMatch($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) {
            return $this->renderText(json_encode(['error' => 'Not a researcher']));
        }

        $erService = $this->loadEntityResolutionService();
        $id = (int) $request->getParameter('id');

        if ($request->isMethod('post')) {
            try {
                $body = json_decode($request->getContent(), true) ?: [];

                // Conflict check mode
                if (!empty($body['check_conflicts'])) {
                    $conflicts = $erService->getConflictingAssertions($id);
                    return $this->renderText(json_encode(['conflicts' => array_values($conflicts)]));
                }

                $status = $body['status'] ?? $request->getParameter('status');
                $erService->resolveMatch($id, $status, $researcher->id);
                return $this->renderText(json_encode(['success' => true]));
            } catch (\Exception $e) {
                return $this->renderText(json_encode(['error' => $e->getMessage()]));
            }
        }
        return $this->renderText(json_encode(['error' => 'POST required']));
    }

    public function executeFindEntityCandidates($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }

        $erService = $this->loadEntityResolutionService();
        $entityType = $request->getParameter('entity_type', 'actor');
        $entityId = (int) $request->getParameter('entity_id');
        $candidates = $erService->findCandidates($entityType, $entityId);
        return $this->renderText(json_encode(['candidates' => $candidates]));
    }

    // =========================================================================
    // ISSUE 159 PHASE 2c: TIMELINE
    // =========================================================================

    protected function loadTimelineService(): \TimelineService
    {
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/TimelineService.php';
        return new \TimelineService();
    }

    public function executeTimelineBuilder($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $projectId = (int) $request->getParameter('project_id');
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new \ProjectService();
        $this->project = $projectService->getProject($projectId, $this->researcher->id);
        if (!$this->project) { $this->forward404('Project not found'); }

        $timelineService = $this->loadTimelineService();
        $this->events = $timelineService->getProjectTimeline($projectId);
        $this->projectId = $projectId;
    }

    public function executeTimelineEventApi($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) {
            return $this->renderText(json_encode(['error' => 'Not a researcher']));
        }

        $timelineService = $this->loadTimelineService();

        if ($request->isMethod('post')) {
            try {
                $body = json_decode($request->getContent(), true) ?: [];
                $action = $body['form_action'] ?? $request->getParameter('form_action', 'create');

                if ($action === 'create') {
                    $id = $timelineService->createEvent(
                        (int) ($body['project_id'] ?? $request->getParameter('project_id')),
                        $researcher->id,
                        $body
                    );
                    return $this->renderText(json_encode(['success' => true, 'id' => $id]));
                } elseif ($action === 'update') {
                    $timelineService->updateEvent((int) ($body['id'] ?? $request->getParameter('id')), $body);
                    return $this->renderText(json_encode(['success' => true]));
                } elseif ($action === 'delete') {
                    $timelineService->deleteEvent((int) ($body['id'] ?? $request->getParameter('id')));
                    return $this->renderText(json_encode(['success' => true]));
                } elseif ($action === 'auto_populate') {
                    $count = $timelineService->autoPopulateFromCollection(
                        (int) ($body['project_id'] ?? $request->getParameter('project_id')),
                        (int) ($body['collection_id'] ?? $request->getParameter('collection_id'))
                    );
                    return $this->renderText(json_encode(['success' => true, 'count' => $count]));
                }
                return $this->renderText(json_encode(['error' => 'Invalid action']));
            } catch (\Exception $e) {
                return $this->renderText(json_encode(['error' => $e->getMessage()]));
            }
        }
        return $this->renderText(json_encode(['error' => 'POST required']));
    }

    public function executeTimelineData($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }
        $timelineService = $this->loadTimelineService();
        $projectId = (int) $request->getParameter('project_id');
        $events = $timelineService->getProjectTimeline($projectId);
        return $this->renderText(json_encode(['events' => $events]));
    }

    // =========================================================================
    // ISSUE 159 PHASE 2c: MAP
    // =========================================================================

    protected function loadMapService(): \MapService
    {
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/MapService.php';
        return new \MapService();
    }

    public function executeMapBuilder($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $projectId = (int) $request->getParameter('project_id');
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new \ProjectService();
        $this->project = $projectService->getProject($projectId, $this->researcher->id);
        if (!$this->project) { $this->forward404('Project not found'); }

        $mapService = $this->loadMapService();
        $this->points = $mapService->getProjectPoints($projectId);
        $this->projectId = $projectId;
    }

    public function executeMapPointApi($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) {
            return $this->renderText(json_encode(['error' => 'Not a researcher']));
        }

        $mapService = $this->loadMapService();

        if ($request->isMethod('post')) {
            try {
                $body = json_decode($request->getContent(), true) ?: [];
                $action = $body['form_action'] ?? $request->getParameter('form_action', 'create');

                if ($action === 'create') {
                    $id = $mapService->createPoint(
                        (int) ($body['project_id'] ?? $request->getParameter('project_id')),
                        $researcher->id,
                        $body
                    );
                    return $this->renderText(json_encode(['success' => true, 'id' => $id]));
                } elseif ($action === 'update') {
                    $mapService->updatePoint((int) ($body['id'] ?? $request->getParameter('id')), $body);
                    return $this->renderText(json_encode(['success' => true]));
                } elseif ($action === 'delete') {
                    $mapService->deletePoint((int) ($body['id'] ?? $request->getParameter('id')));
                    return $this->renderText(json_encode(['success' => true]));
                }
                return $this->renderText(json_encode(['error' => 'Invalid action']));
            } catch (\Exception $e) {
                return $this->renderText(json_encode(['error' => $e->getMessage()]));
            }
        }
        return $this->renderText(json_encode(['error' => 'POST required']));
    }

    public function executeMapData($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }
        $mapService = $this->loadMapService();
        $projectId = (int) $request->getParameter('project_id');
        $points = $mapService->getProjectPoints($projectId);
        return $this->renderText(json_encode(['points' => $points]));
    }

    // =========================================================================
    // ISSUE 159 PHASE 2c: NETWORK GRAPH EXPLORER
    // =========================================================================

    public function executeNetworkGraph($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $projectId = (int) $request->getParameter('project_id');
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new \ProjectService();
        $this->project = $projectService->getProject($projectId, $this->researcher->id);
        if (!$this->project) { $this->forward404('Project not found'); }

        $this->projectId = $projectId;
    }

    public function executeNetworkGraphData($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/GraphService.php';
        $graphService = new \GraphService();

        $projectId = (int) $request->getParameter('project_id');
        $graph = $graphService->buildRelationshipGraph($projectId, [
            'assertion_type' => $request->getParameter('assertion_type'),
            'status' => $request->getParameter('status'),
        ]);
        return $this->renderText(json_encode($graph));
    }

    public function executeExportGraphGEXF($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/GraphService.php';
        $graphService = new \GraphService();

        $projectId = (int) $request->getParameter('project_id');
        $gexf = $graphService->exportGEXF($projectId);

        $this->getResponse()->setContentType('application/xml');
        $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="graph-project-' . $projectId . '.gexf"');
        return $this->renderText($gexf);
    }

    public function executeExportGraphML($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/GraphService.php';
        $graphService = new \GraphService();

        $projectId = (int) $request->getParameter('project_id');
        $graphml = $graphService->exportGraphML($projectId);

        $this->getResponse()->setContentType('application/xml');
        $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="graph-project-' . $projectId . '.graphml"');
        return $this->renderText($graphml);
    }

    public function executeEvidenceViewer($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $this->objectId = (int) $request->getParameter('object_id');

        // Object title
        $this->objectTitle = DB::table('information_object_i18n')
            ->where('id', $this->objectId)
            ->where('culture', \AtomExtensions\Helpers\CultureHelper::getCulture())
            ->value('title') ?? 'Object #' . $this->objectId;

        // Object slug for link
        $this->objectSlug = DB::table('slug')
            ->where('object_id', $this->objectId)
            ->value('slug');

        // Thumbnail - look for the _thumbnail derivative digital object
        $do = DB::table('digital_object')->where('object_id', $this->objectId)->first();
        $this->thumbnail = null;
        $this->iiifAvailable = (bool) $do;
        if ($do) {
            // AtoM stores thumbnails as child digital objects with usage_id = 142 (thumbnail)
            $thumb = DB::table('digital_object')
                ->where('parent_id', $do->id)
                ->where('usage_id', 142)
                ->first();
            if ($thumb) {
                $this->thumbnail = '/' . ltrim($thumb->path, '/') . $thumb->name;
            } else {
                // Fallback: try path + name_thumbnail convention
                $ext = pathinfo($do->name, PATHINFO_EXTENSION);
                $basename = pathinfo($do->name, PATHINFO_FILENAME);
                $thumbName = $basename . '_thumbnail.' . ($ext ?: 'png');
                $thumbPath = '/' . ltrim($do->path, '/') . $thumbName;
                if (file_exists(sfConfig::get('sf_web_dir', '/usr/share/nginx/archive') . $thumbPath)) {
                    $this->thumbnail = $thumbPath;
                }
            }
        }

        // Provenance - activity log for this object
        $this->provenance = DB::table('research_activity_log as al')
            ->leftJoin('research_researcher as r', 'al.researcher_id', '=', 'r.id')
            ->leftJoin('actor_i18n as ai', function($join) {
                $join->on('r.user_id', '=', 'ai.id')
                    ->where('ai.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->where('al.entity_id', $this->objectId)
            // Other researchers' activity is for administrators only
            ->when(!$this->getUser()->isAdministrator(), fn ($q) => $q->where('al.researcher_id', $this->researcher->id))
            ->orderBy('al.created_at', 'desc')
            ->limit(50)
            ->select('al.*', 'ai.authorized_form_of_name as first_name')
            ->get()->toArray();

        // Security clearance
        $this->securityClearance = null;
        try {
            $this->securityClearance = DB::table('object_security_classification')
                ->where('object_id', $this->objectId)
                ->first();
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__); /* table may not exist */ }

        // ODRL policies
        $this->odrlPolicies = [];
        try {
            $this->odrlPolicies = DB::table('research_rights_policy')
                ->where('target_id', $this->objectId)
                ->orderBy('created_at', 'desc')
                ->get()->toArray();
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__); /* table may not exist */ }

        // Trust score
        $trustService = $this->loadTrustScoringService();
        try {
            $this->trustScore = $trustService->computeTrustScore($this->objectId);
        } catch (\Exception $e) {
            $this->trustScore = null;
        }

        // Source assessment
        $this->sourceAssessment = DB::table('research_source_assessment')
            ->where('object_id', $this->objectId)
            ->orderBy('assessed_at', 'desc')
            ->first();

        // Annotations
        $annotationService = $this->loadWebAnnotationService();
        $this->annotations = $annotationService->getObjectAnnotations($this->objectId);

        // Assertions where this object is subject
        $assertionService = $this->loadAssertionService();
        $this->assertions = DB::table('research_assertion')
            ->where('subject_id', $this->objectId)
            ->orWhere('object_id', $this->objectId)
            ->orderBy('created_at', 'desc')
            ->limit(50)
            ->get()->toArray();

        // Quality metrics
        $this->qualityMetrics = DB::table('research_quality_metric')
            ->where('object_id', $this->objectId)
            ->orderBy('created_at', 'desc')
            ->get()->toArray();
    }

    public function executeComplianceDashboard($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $projectId = (int) $request->getParameter('project_id');
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new \ProjectService();
        $this->project = $projectService->getProject($projectId, $this->researcher->id);
        if (!$this->project) { $this->forward404('Project not found'); }

        // Ethics milestones
        $this->ethicsMilestones = DB::table('research_project_milestone')
            ->where('project_id', $projectId)
            ->orderBy('sort_order')
            ->get()->toArray();

        // Compute overall ethics status
        $milestoneStatuses = array_column($this->ethicsMilestones, 'status');
        if (empty($milestoneStatuses)) {
            $this->ethicsStatus = 'not_started';
        } elseif (in_array('rejected', $milestoneStatuses)) {
            $this->ethicsStatus = 'rejected';
        } elseif (count(array_filter($milestoneStatuses, function($s) { return $s === 'completed' || $s === 'approved'; })) === count($milestoneStatuses)) {
            $this->ethicsStatus = 'approved';
        } else {
            $this->ethicsStatus = 'pending';
        }

        // ODRL policies for project
        $this->odrlPolicies = DB::table('research_rights_policy')
            ->where('target_type', 'project')
            ->where('target_id', $projectId)
            ->orderBy('created_at', 'desc')
            ->get()->toArray();
        $this->odrlPolicyCount = count($this->odrlPolicies);

        // Security levels of linked resources
        $resourceIds = DB::table('research_project_resource')
            ->where('project_id', $projectId)
            ->pluck('object_id');

        $this->sensitivityBreakdown = [];
        $this->sensitivitySummary = ['max_level' => 'none'];
        try {
            if ($resourceIds->count() > 0) {
                $clearances = DB::table('object_security_classification as osc')
                    ->join('security_classification as sc', 'osc.classification_id', '=', 'sc.id')
                    ->whereIn('osc.object_id', $resourceIds)
                    ->where('osc.active', 1)
                    ->select('sc.name as level')
                    ->get();
                $breakdown = [];
                $levelOrder = ['public' => 0, 'internal' => 1, 'restricted' => 2, 'confidential' => 3, 'secret' => 4, 'top secret' => 5];
                $maxLevel = 'none';
                foreach ($clearances as $c) {
                    $lev = strtolower($c->level ?? 'public');
                    $breakdown[$lev] = ($breakdown[$lev] ?? 0) + 1;
                    if (($levelOrder[$lev] ?? 0) > ($levelOrder[$maxLevel] ?? -1)) {
                        $maxLevel = $lev;
                    }
                }
                $this->sensitivityBreakdown = $breakdown;
                $this->sensitivitySummary = ['max_level' => $maxLevel];
            }
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__); /* security_clearance table may not exist */ }

        // Trust scores for project sources
        $this->trustScores = [];
        $this->avgTrustScore = null;
        try {
            $assessments = DB::table('research_source_assessment as sa')
                ->leftJoin('information_object_i18n as ioi', function($join) {
                    $join->on('sa.object_id', '=', 'ioi.id')
                        ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
                })
                ->whereIn('sa.object_id', $resourceIds->count() > 0 ? $resourceIds : [0])
                ->select('sa.object_id', 'sa.trust_score as score', 'ioi.title')
                ->orderBy('sa.assessed_at', 'desc')
                ->limit(20)
                ->get()->toArray();
            $this->trustScores = $assessments;
            if (!empty($assessments)) {
                $scores = array_filter(array_column($assessments, 'score'), function($s) { return $s !== null; });
                $this->avgTrustScore = count($scores) > 0 ? array_sum($scores) / count($scores) / 10 : null;
            }
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__); /* silent */ }
    }

    // =========================================================================
    // ISSUE 159 PHASE 2d: RO-CRATE PACKAGING
    // =========================================================================

    protected function loadRoCrateService(): \RoCrateService
    {
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/RoCrateService.php';
        return new \RoCrateService();
    }

    public function executePackageProject($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            if ($request->getParameter('format') === 'json') {
                $this->getResponse()->setContentType('application/json');
                return $this->renderText(json_encode(['error' => 'Not authenticated']));
            }
            $this->redirect('user/login');
        }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $roCrateService = $this->loadRoCrateService();
        $projectId = (int) $request->getParameter('project_id');

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new \ProjectService();
        $this->project = $projectService->getProject($projectId, $this->researcher->id);
        if (!$this->project) { $this->forward404('Project not found'); }

        // JSON download mode
        if ($request->getParameter('format') === 'json') {
            $this->getResponse()->setContentType('application/ld+json');
            try {
                $metadata = $roCrateService->generateManifest($projectId);
                return $this->renderText(json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            } catch (\Exception $e) {
                return $this->renderText(json_encode(['error' => $e->getMessage()]));
            }
        }

        // HTML mode - render roCrateSuccess.php template
        try {
            $this->roCrate = $roCrateService->generateManifest($projectId);
        } catch (\Exception $e) {
            $this->roCrate = ['error' => $e->getMessage(), 'items' => [], 'creators' => []];
        }
        $this->setTemplate('roCrate');
    }

    public function executePackageCollection($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) { $this->redirect('research/register'); }

        $roCrateService = $this->loadRoCrateService();
        $collectionId = (int) $request->getParameter('id');

        try {
            $filePath = $roCrateService->packageCollection($collectionId);
            $this->getUser()->setFlash('success', 'RO-Crate package generated');
        } catch (\Exception $e) {
            $this->getUser()->setFlash('error', $e->getMessage());
        }
        $this->redirect('/research/collection/' . $collectionId);
    }

    // =========================================================================
    // ISSUE 159 PHASE 2d: ODRL POLICIES
    // =========================================================================

    protected function loadOdrlService(): \OdrlService
    {
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/OdrlService.php';
        return new \OdrlService();
    }

    /**
     * Enforce ODRL policy for a given target + action.
     * Returns the evaluation result array or null if no policies apply.
     * If denied and $blockOnDeny is true, sends a 403 JSON/flash response.
     *
     * @param string $targetType  e.g. 'archival_description', 'project', 'collection', 'snapshot'
     * @param int    $targetId
     * @param int    $researcherId
     * @param string $action      e.g. 'use', 'reproduce', 'distribute', 'modify', 'archive', 'display'
     * @param bool   $jsonMode    If true, render 403 JSON; otherwise set flash + redirect
     * @return array|null ['permitted' => bool, 'rationale' => string, ...] or null if check skipped
     */
    protected function enforceOdrl(string $targetType, int $targetId, int $researcherId, string $action, bool $jsonMode = false): ?array
    {
        try {
            $odrlService = $this->loadOdrlService();
            $result = $odrlService->evaluateAccess($targetType, $targetId, $researcherId, $action);
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            return null; // ODRL tables may not exist; fail open
        }

        if (!$result['permitted']) {
            if ($jsonMode) {
                $this->getResponse()->setStatusCode(403);
                $this->getResponse()->setContentType('application/json');
                echo json_encode(['error' => 'Access denied', 'rationale' => $result['rationale']]);
            } else {
                $this->getUser()->setFlash('error', 'Access denied: ' . $result['rationale']);
            }
        }

        return $result;
    }

    public function executeOdrlPolicies($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect(url_for(['module' => 'user', 'action' => 'login']));
            return;
        }

        // JSON API mode: when target_type and target_id are provided
        $targetType = $request->getParameter('target_type');
        $targetId = $request->getParameter('target_id');
        if ($targetType && $targetId) {
            $this->getResponse()->setContentType('application/json');
            $odrlService = $this->loadOdrlService();
            $policies = $odrlService->getPolicies($targetType, (int) $targetId);
            return $this->renderText(json_encode(['policies' => $policies]));
        }

        // HTML page mode: list all policies
        $odrlService = $this->loadOdrlService();
        $filters = [];
        if ($request->getParameter('filter_target_type')) {
            $filters['target_type'] = $request->getParameter('filter_target_type');
        }
        if ($request->getParameter('filter_policy_type')) {
            $filters['policy_type'] = $request->getParameter('filter_policy_type');
        }
        if ($request->getParameter('filter_action_type')) {
            $filters['action_type'] = $request->getParameter('filter_action_type');
        }

        $page = max(1, (int) $request->getParameter('page', 1));
        $limit = 50;
        $offset = ($page - 1) * $limit;

        $result = $odrlService->getAllPolicies($filters, $limit, $offset);

        // Resolve target names for display
        $culture = \AtomExtensions\Helpers\CultureHelper::getCulture();
        foreach ($result['items'] as &$p) {
            $p->target_label = null;
            try {
                switch ($p->target_type) {
                    case 'archival_description':
                        $row = DB::table('information_object_i18n')
                            ->where('id', $p->target_id)->where('culture', $culture)
                            ->value('title');
                        $p->target_label = $row ?: null;
                        break;
                    case 'collection':
                        $p->target_label = DB::table('research_collection')
                            ->where('id', $p->target_id)->value('name');
                        break;
                    case 'project':
                        $p->target_label = DB::table('research_project')
                            ->where('id', $p->target_id)->value('title');
                        break;
                    case 'snapshot':
                        $p->target_label = DB::table('research_snapshot')
                            ->where('id', $p->target_id)->value('title');
                        break;
                    case 'annotation':
                        $p->target_label = DB::table('research_annotation')
                            ->where('id', $p->target_id)->value('title');
                        break;
                    case 'assertion':
                        $row = DB::table('research_assertion')
                            ->where('id', $p->target_id)
                            ->select('assertion_type', 'subject_label', 'predicate', 'object_label')
                            ->first();
                        if ($row) {
                            $p->target_label = trim(($row->subject_label ?? '') . ' ' . ($row->predicate ?? '') . ' ' . ($row->object_label ?? ''));
                        }
                        break;
                }
            } catch (\Exception $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__); /* table may not exist */ }

            // Resolve researcher names from constraints
            $p->researcher_labels = [];
            if (!empty($p->constraints_json)) {
                $constraints = json_decode($p->constraints_json, true);
                if (is_array($constraints) && !empty($constraints['researcher_ids'])) {
                    try {
                        $researchers = DB::table('research_researcher')
                            ->whereIn('id', $constraints['researcher_ids'])
                            ->select('id', 'first_name', 'last_name')
                            ->get();
                        foreach ($researchers as $r) {
                            $p->researcher_labels[$r->id] = trim($r->first_name . ' ' . $r->last_name);
                        }
                    } catch (\Exception $e) {
                        \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);}
                }
            }
        }
        unset($p);

        $this->policies = $result;
        $this->currentPage = $page;
        $this->totalPages = ceil($result['total'] / $limit);
        $this->filters = $filters;
    }

    public function executeDeleteOdrlPolicy($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }

        $id = (int) $request->getParameter('id');
        if (!$id) {
            return $this->renderText(json_encode(['error' => 'Policy ID required']));
        }

        $odrlService = $this->loadOdrlService();

        // SECURITY: only the policy's creator (or an admin) may delete it -
        // otherwise any authenticated researcher could remove another dataset's
        // ODRL policy and re-open restricted (POPIA/embargoed) downloads.
        $policy = $odrlService->getPolicy($id);
        if (!$policy) {
            $this->getResponse()->setStatusCode(404);
            return $this->renderText(json_encode(['error' => 'Policy not found']));
        }
        if (!$this->getUser()->isAdministrator()
            && (int) ($policy->created_by ?? 0) !== (int) $this->getUser()->getAttribute('user_id')) {
            $this->getResponse()->setStatusCode(403);
            return $this->renderText(json_encode(['error' => 'Not authorized to modify this policy']));
        }

        try {
            $deleted = $odrlService->deletePolicy($id);
            return $this->renderText(json_encode(['success' => $deleted]));
        } catch (\Exception $e) {
            return $this->renderText(json_encode(['error' => $e->getMessage()]));
        }
    }

    public function executeCreateOdrlPolicy($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }

        $odrlService = $this->loadOdrlService();

        if ($request->isMethod('post')) {
            try {
                $body = json_decode($request->getContent(), true) ?: [];
                $body['created_by'] = (int) $this->getUser()->getAttribute('user_id');
                $id = $odrlService->createPolicy($body);
                return $this->renderText(json_encode(['success' => true, 'id' => $id]));
            } catch (\Exception $e) {
                return $this->renderText(json_encode(['error' => $e->getMessage()]));
            }
        }
        return $this->renderText(json_encode(['error' => 'POST required']));
    }

    public function executeUpdateOdrlPolicy($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }

        $id = (int) $request->getParameter('id');
        if (!$id) {
            return $this->renderText(json_encode(['error' => 'Policy ID required']));
        }

        $odrlService = $this->loadOdrlService();

        // SECURITY: only the policy's creator (or an admin) may update it.
        $policy = $odrlService->getPolicy($id);
        if (!$policy) {
            $this->getResponse()->setStatusCode(404);
            return $this->renderText(json_encode(['error' => 'Policy not found']));
        }
        if (!$this->getUser()->isAdministrator()
            && (int) ($policy->created_by ?? 0) !== (int) $this->getUser()->getAttribute('user_id')) {
            $this->getResponse()->setStatusCode(403);
            return $this->renderText(json_encode(['error' => 'Not authorized to modify this policy']));
        }

        if ($request->isMethod('post')) {
            try {
                $body = json_decode($request->getContent(), true) ?: [];
                unset($body['created_by']); // do not allow reassigning ownership
                $updated = $odrlService->updatePolicy($id, $body);
                return $this->renderText(json_encode(['success' => $updated]));
            } catch (\Exception $e) {
                return $this->renderText(json_encode(['error' => $e->getMessage()]));
            }
        }
        return $this->renderText(json_encode(['error' => 'POST required']));
    }

    public function executeEvaluateAccess($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) {
            return $this->renderText(json_encode(['error' => 'Not a researcher']));
        }

        $odrlService = $this->loadOdrlService();
        $targetType = $request->getParameter('target_type');
        $targetId = (int) $request->getParameter('target_id');
        $action = $request->getParameter('action_type', 'use');

        $result = $odrlService->evaluateAccess($targetType, $targetId, $researcher->id, $action);
        return $this->renderText(json_encode($result));
    }

    // =========================================================================
    // ISSUE 159 PHASE 2d: REPRODUCIBILITY
    // =========================================================================

    protected function loadReproducibilityService(): \ReproducibilityService
    {
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ReproducibilityService.php';
        return new \ReproducibilityService();
    }

    public function executeReproducibilityPack($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            if ($request->getParameter('format') === 'json') {
                $this->getResponse()->setContentType('application/json');
                return $this->renderText(json_encode(['error' => 'Not authenticated']));
            }
            $this->redirect('user/login');
        }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $projectId = (int) $request->getParameter('project_id');

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new \ProjectService();
        $this->project = $projectService->getProject($projectId, $this->researcher->id);
        if (!$this->project) { $this->forward404('Project not found'); }

        // ODRL enforcement
        $isJson = $request->getParameter('format') === 'json';
        $odrl = $this->enforceOdrl('project', $projectId, $this->researcher->id, 'use', $isJson);
        if ($odrl && !$odrl['permitted']) {
            if ($isJson) { return sfView::NONE; }
            $this->redirect('research/dashboard');
        }

        // Query each table directly (matches Heratio)
        $this->milestones = DB::table('research_project_milestone')->where('project_id', $projectId)->orderBy('sort_order')->get()->toArray();
        $this->resources = DB::table('research_project_resource')->where('project_id', $projectId)->get()->toArray();
        $this->assertions = DB::table('research_assertion')->where('project_id', $projectId)->get()->toArray();
        $this->hypotheses = DB::table('research_hypothesis')->where('project_id', $projectId)->get()->toArray();
        $this->snapshots = DB::table('research_snapshot')->where('project_id', $projectId)->get()->toArray();
        $this->extractionJobs = DB::table('research_extraction_job')->where('project_id', $projectId)->get()->toArray();

        $this->searchQueries = [];
        try {
            $this->searchQueries = DB::table('research_saved_search')->where('researcher_id', $this->researcher->id)->get()->toArray();
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);}

        // JSON download mode
        if ($request->getParameter('format') === 'json') {
            $this->getResponse()->setContentType('application/json');
            return $this->renderText(json_encode([
                'project' => $this->project,
                'milestones' => $this->milestones,
                'resources' => $this->resources,
                'assertions' => $this->assertions,
                'hypotheses' => $this->hypotheses,
                'snapshots' => $this->snapshots,
                'extraction_jobs' => $this->extractionJobs,
                'search_queries' => $this->searchQueries,
                'integrity_hash' => hash('sha256', json_encode([$this->project->id, count($this->assertions), count($this->snapshots), count($this->milestones)])),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }
    }

    public function executeProjectJsonLd($request)
    {
        $this->getResponse()->setContentType('application/ld+json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }

        $reproService = $this->loadReproducibilityService();
        $projectId = (int) $request->getParameter('project_id');

        try {
            $jsonLd = $reproService->exportJsonLd($projectId);
            return $this->renderText($jsonLd);
        } catch (\Exception $e) {
            return $this->renderText(json_encode(['error' => $e->getMessage()]));
        }
    }

    public function executeMintDoi($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            if ($request->isMethod('post')) {
                $this->getResponse()->setContentType('application/json');
                return $this->renderText(json_encode(['error' => 'Not authenticated']));
            }
            $this->redirect('user/login');
        }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $reproService = $this->loadReproducibilityService();
        $projectId = (int) $request->getParameter('project_id');

        // POST = AJAX mint request
        if ($request->isMethod('post')) {
            $this->getResponse()->setContentType('application/json');
            try {
                $result = $reproService->mintDoi($projectId);
                return $this->renderText(json_encode($result));
            } catch (\Exception $e) {
                return $this->renderText(json_encode(['error' => $e->getMessage()]));
            }
        }

        // GET = HTML page
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new \ProjectService();
        $this->project = $projectService->getProject($projectId, $this->researcher->id);
        if (!$this->project) { $this->forward404('Project not found'); }

        // Get current DOI status
        $this->currentDoi = $this->project->doi ?? null;
        $this->doiMintedAt = $this->project->doi_minted_at ?? null;

        // Build creators string from collaborators
        $collaborators = DB::table('research_project_collaborator as pc')
            ->join('research_researcher as r', 'pc.researcher_id', '=', 'r.id')
            ->join('actor_i18n as ai', function($join) {
                $join->on('r.user_id', '=', 'ai.id')
                    ->where('ai.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->where('pc.project_id', $projectId)
            ->select('ai.authorized_form_of_name')
            ->get()->toArray();
        $names = array_map(function($c) { return $c->authorized_form_of_name ?? ''; }, $collaborators);
        $this->creatorsString = implode(', ', array_filter($names));
    }

    // =========================================================================
    // ISSUE 159 PHASE 2e: ENHANCED COLLABORATION
    // =========================================================================

    public function executeEthicsMilestones($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $projectId = (int) $request->getParameter('project_id');
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $projectService = new \ProjectService();
        $this->project = $projectService->getProject($projectId, $this->researcher->id);
        if (!$this->project) { $this->forward404('Project not found'); }

        $this->milestones = DB::table('research_project_milestone')
            ->where('project_id', $projectId)
            ->orderBy('sort_order')
            ->get()->toArray();

        if ($request->isMethod('post')) {
            $formAction = $request->getParameter('form_action');
            try {
                if ($formAction === 'add_milestone') {
                    $maxOrder = DB::table('research_project_milestone')
                        ->where('project_id', $projectId)
                        ->max('sort_order') ?? 0;

                    DB::table('research_project_milestone')->insert([
                        'project_id' => $projectId,
                        'title' => $request->getParameter('title'),
                        'description' => $request->getParameter('description'),
                        'milestone_type' => $request->getParameter('milestone_type', 'ethics'),
                        'status' => 'pending',
                        'sort_order' => $maxOrder + 1,
                        'created_at' => date('Y-m-d H:i:s'),
                    ]);
                    $this->getUser()->setFlash('success', 'Ethics milestone added');
                } elseif ($formAction === 'update_status') {
                    $milestoneId = (int) $request->getParameter('milestone_id');
                    $newStatus = $request->getParameter('status');
                    DB::table('research_project_milestone')
                        ->where('id', $milestoneId)
                        ->where('project_id', $projectId)
                        ->update(['status' => $newStatus, 'updated_at' => date('Y-m-d H:i:s')]);
                    $this->getUser()->setFlash('success', 'Milestone status updated');
                } elseif ($formAction === 'edit_milestone') {
                    $milestoneId = (int) $request->getParameter('milestone_id');
                    DB::table('research_project_milestone')
                        ->where('id', $milestoneId)
                        ->where('project_id', $projectId)
                        ->update([
                            'title' => $request->getParameter('title'),
                            'description' => $request->getParameter('description'),
                            'milestone_type' => $request->getParameter('milestone_type', 'ethics'),
                            'due_date' => $request->getParameter('due_date') ?: null,
                            'updated_at' => date('Y-m-d H:i:s'),
                        ]);
                    $this->getUser()->setFlash('success', 'Milestone updated');
                } elseif ($formAction === 'delete_milestone') {
                    $milestoneId = (int) $request->getParameter('milestone_id');
                    DB::table('research_project_milestone')
                        ->where('id', $milestoneId)
                        ->where('project_id', $projectId)
                        ->delete();
                    $this->getUser()->setFlash('success', 'Milestone deleted');
                }
                $this->redirect('/research/ethics-milestones/' . $projectId);
            } catch (\sfStopException $stop) {
                throw $stop;
            } catch (\Exception $e) {
                $this->getUser()->setFlash('error', $e->getMessage());
            }
        }
    }

    public function executeAssertionBatchReview($request)
    {
        if (!$this->getUser()->isAuthenticated()) { $this->redirect('user/login'); }
        $userId = $this->getUser()->getAttribute('user_id');
        $this->researcher = $this->service->getResearcherByUserId($userId);
        if (!$this->researcher) { $this->redirect('research/register'); }

        $projectId = (int) $request->getParameter('project_id');
        $assertionService = $this->loadAssertionService();
        $this->assertions = $assertionService->getProjectAssertions($projectId, [
            'status' => 'proposed',
        ]);
        $this->projectId = $projectId;

        if ($request->isMethod('post') && $request->getParameter('form_action') === 'batch_review') {
            try {
                $ids = $request->getParameter('assertion_ids', []);
                $newStatus = $request->getParameter('new_status', 'verified');
                $count = 0;
                foreach ($ids as $id) {
                    $assertionService->updateStatus((int) $id, $newStatus, $this->researcher->id);
                    $count++;
                }
                $this->getUser()->setFlash('success', $count . ' assertions updated to ' . $newStatus);
                $this->redirect('/research/assertion-batch-review/' . $projectId);
            } catch (\sfStopException $stop) {
                throw $stop;
            } catch (\Exception $e) {
                $this->getUser()->setFlash('error', $e->getMessage());
            }
        }
    }

    // =========================================================================
    // ISSUE 159 ENHANCEMENT 5: DISCOVERY - SEARCH DIFF + SNAPSHOT
    // =========================================================================

    public function executeDiffSearchResults($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) {
            return $this->renderText(json_encode(['error' => 'Not a researcher']));
        }

        $searchId = (int) $request->getParameter('id');

        // Verify ownership
        $search = DB::table('research_saved_search')
            ->where('id', $searchId)
            ->where('researcher_id', $researcher->id)
            ->first();

        if (!$search) {
            return $this->renderText(json_encode(['error' => 'Saved search not found']));
        }

        // Run the saved query to get current result IDs
        $currentIds = [];
        try {
            $query = $search->search_query;
            if (!empty($query)) {
                $currentIds = DB::table('information_object as io')
                    ->leftJoin('information_object_i18n as i18n', function ($join) {
                        $join->on('io.id', '=', 'i18n.id')->where('i18n.culture', '=', 'en');
                    })
                    ->where('io.id', '>', 1) // skip root
                    ->where(function ($q) use ($query) {
                        $q->where('i18n.title', 'LIKE', '%' . $query . '%')
                            ->orWhere('i18n.scope_and_content', 'LIKE', '%' . $query . '%')
                            ->orWhere('io.identifier', 'LIKE', '%' . $query . '%');
                    })
                    ->pluck('io.id')
                    ->toArray();
            }
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // Silent - just use empty
        }

        $diff = $this->service->diffSearchResults($searchId, $currentIds);
        return $this->renderText(json_encode($diff));
    }

    public function executeSnapshotSearchResults($request)
    {
        $this->getResponse()->setContentType('application/json');
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderText(json_encode(['error' => 'Not authenticated']));
        }
        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) {
            return $this->renderText(json_encode(['error' => 'Not a researcher']));
        }

        $searchId = (int) $request->getParameter('id');

        // Verify ownership
        $search = DB::table('research_saved_search')
            ->where('id', $searchId)
            ->where('researcher_id', $researcher->id)
            ->first();

        if (!$search) {
            return $this->renderText(json_encode(['error' => 'Saved search not found']));
        }

        // Run the saved query to get current result IDs
        $currentIds = [];
        try {
            $query = $search->search_query;
            if (!empty($query)) {
                $currentIds = DB::table('information_object as io')
                    ->leftJoin('information_object_i18n as i18n', function ($join) {
                        $join->on('io.id', '=', 'i18n.id')->where('i18n.culture', '=', 'en');
                    })
                    ->where('io.id', '>', 1)
                    ->where(function ($q) use ($query) {
                        $q->where('i18n.title', 'LIKE', '%' . $query . '%')
                            ->orWhere('i18n.scope_and_content', 'LIKE', '%' . $query . '%')
                            ->orWhere('io.identifier', 'LIKE', '%' . $query . '%');
                    })
                    ->pluck('io.id')
                    ->toArray();
            }
        } catch (\Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // Silent
        }

        $success = $this->service->snapshotSearchResults($searchId, $currentIds);
        return $this->renderText(json_encode(['success' => $success, 'count' => count($currentIds)]));
    }

    // =========================================================================
    // ISSUE 164: IIIF RESEARCH ROOMS
    // =========================================================================

    protected function loadRoomService(): \ResearchRoomService
    {
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ResearchRoomService.php';
        return new \ResearchRoomService();
    }

    /**
     * List IIIF research rooms for a project.
     * GET /research/project/:project_id/iiif-rooms
     */
    public function executeIiifRooms($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->forward($this->config('sf_secure_module'), $this->config('sf_secure_action'));
        }

        $projectId = (int) $request->getParameter('project_id');
        $roomService = $this->loadRoomService();

        $this->projectId = $projectId;
        $this->rooms = $roomService->listRooms($projectId);
        $this->userId = (int) $this->getUser()->getAttribute('user_id');

        // Load project name
        $this->project = \Illuminate\Database\Capsule\Manager::table('research_project')
            ->where('id', $projectId)
            ->first();

        $this->response->setTitle('Research Rooms');
        $this->setTemplate('rooms');
    }

    /**
     * View a research room with IIIF viewer + participants.
     * GET /research/room/:id
     */
    public function executeViewRoom($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->forward($this->config('sf_secure_module'), $this->config('sf_secure_action'));
        }

        $roomId = (int) $request->getParameter('id');
        $roomService = $this->loadRoomService();
        $userId = (int) $this->getUser()->getAttribute('user_id');

        $room = $roomService->getRoom($roomId);

        // Fall back to reading rooms table if not found in IIIF rooms
        if (!$room) {
            $readingRoom = DB::table('research_reading_room')->where('id', $roomId)->first();
            if ($readingRoom) {
                $this->redirect('/research/rooms/edit?id=' . $roomId);
            }
            $this->forward404('Room not found');
        }

        if (!$roomService->hasAccess($roomId, $userId) && !$this->getUser()->isAdministrator()) {
            $this->forward($this->config('sf_secure_module'), $this->config('sf_secure_action'));
        }

        $this->room = $room;
        $this->participants = $roomService->getParticipants($roomId);
        $this->manifests = $roomService->getManifests($roomId);
        $this->isOwner = $roomService->isOwner($roomId, $userId);
        $this->userId = $userId;

        $this->response->setTitle($room->name);
        $this->setTemplate('viewRoom');
    }

    /**
     * Create or update a research room.
     * GET/POST /research/room/create/:project_id
     */
    public function executeCreateRoom($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->forward($this->config('sf_secure_module'), $this->config('sf_secure_action'));
        }

        $projectId = (int) $request->getParameter('project_id');
        $userId = (int) $this->getUser()->getAttribute('user_id');

        if ($request->isMethod('post')) {
            $roomService = $this->loadRoomService();
            $name = trim($request->getParameter('name', ''));
            $description = trim($request->getParameter('description', ''));
            $maxParticipants = (int) $request->getParameter('max_participants', 10);

            if (empty($name)) {
                $this->getUser()->setFlash('error', 'Room name is required.');
                $this->redirect('@research_view_project?id=' . $projectId);
            }

            $roomId = $roomService->createRoom($projectId, $name, $userId, $description ?: null, $maxParticipants);

            $this->getUser()->setFlash('notice', 'Research room created successfully.');
            $this->redirect('@research_view_room?id=' . $roomId);
        }

        $this->projectId = $projectId;
        $this->response->setTitle('Create Research Room');
        $this->setTemplate('rooms'); // Re-use rooms list with create modal
    }

    /**
     * Update a research room.
     * POST /research/room/:id/update
     */
    public function executeUpdateRoom($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->forward($this->config('sf_secure_module'), $this->config('sf_secure_action'));
        }

        $roomId = (int) $request->getParameter('id');
        $roomService = $this->loadRoomService();
        $userId = (int) $this->getUser()->getAttribute('user_id');

        if (!$roomService->isOwner($roomId, $userId) && !$this->getUser()->isAdministrator()) {
            $this->forward($this->config('sf_secure_module'), $this->config('sf_secure_action'));
        }

        $data = [
            'name' => trim($request->getParameter('name', '')),
            'description' => trim($request->getParameter('description', '')),
            'status' => $request->getParameter('status', 'draft'),
            'max_participants' => (int) $request->getParameter('max_participants', 10),
        ];

        $roomService->updateRoom($roomId, $data);

        $this->getUser()->setFlash('notice', 'Room updated.');
        $this->redirect('@research_view_room?id=' . $roomId);
    }

    /**
     * Room derivative manifest (IIIF Collection).
     * GET /research/room/:id/manifest.json
     */
    public function executeRoomManifest($request)
    {
        $roomId = (int) $request->getParameter('id');
        $roomService = $this->loadRoomService();

        $room = $roomService->getRoom($roomId);
        if (!$room || $room->status === 'archived') {
            $this->getResponse()->setStatusCode(404);
            return $this->renderText(json_encode(['error' => 'Room not found']));
        }

        $manifest = $roomService->generateRoomManifest($roomId);

        $this->getResponse()->setContentType('application/json');
        $this->getResponse()->setHttpHeader('Access-Control-Allow-Origin', '*');

        return $this->renderText(json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Export room annotations as W3C AnnotationCollection.
     * GET /research/room/:id/annotations.json
     */
    public function executeRoomAnnotationExport($request)
    {
        $roomId = (int) $request->getParameter('id');
        $roomService = $this->loadRoomService();

        $room = $roomService->getRoom($roomId);
        if (!$room) {
            $this->getResponse()->setStatusCode(404);
            return $this->renderText(json_encode(['error' => 'Room not found']));
        }

        $annotations = $roomService->exportAnnotations($roomId);

        $this->getResponse()->setContentType('application/ld+json');
        $this->getResponse()->setHttpHeader('Access-Control-Allow-Origin', '*');

        return $this->renderText(json_encode($annotations, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    // =========================================================================
    // ISSUE 178: REQUEST LIFECYCLE (SLA, Triage, Correspondence)
    // =========================================================================

    private function loadLifecycleService(): RequestLifecycleService
    {
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/RequestLifecycleService.php';
        return new RequestLifecycleService();
    }

    private function loadCustodyService(): CustodyHandoffService
    {
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/CustodyHandoffService.php';
        return new CustodyHandoffService();
    }

    /**
     * Combined requests dashboard with SLA badges.
     * GET /research/requests-dashboard
     */
    public function executeRequestsDashboard($request)
    {
        $this->requireReadingRoomStaff(); // every researcher's requests: staff only
        $lifecycle = $this->loadLifecycleService();

        $filters = [
            'status' => $request->getParameter('status'),
            'type' => $request->getParameter('type'),
            'search' => $request->getParameter('search'),
            'assigned_to' => $request->getParameter('assigned_to'),
            'overdue_only' => $request->getParameter('overdue_only'),
        ];
        $filters = array_filter($filters);

        $this->dashboard = $lifecycle->getRequestsDashboard($filters);
        $this->filters = $filters;
        $this->slaColors = \WorkflowSlaService::STATUS_COLORS;
        $this->slaIcons = \WorkflowSlaService::STATUS_ICONS;

        $this->setTemplate('requestsDashboard');
    }

    /**
     * Triage form (approve/deny/needs-info).
     * GET+POST /research/request/:id/triage/:type
     */
    public function executeRequestTriage($request)
    {
        $this->requireReadingRoomStaff(); // every researcher's requests: staff only
        $requestId = (int) $request->getParameter('id');
        $requestType = $request->getParameter('type', 'material');
        $lifecycle = $this->loadLifecycleService();

        if ($request->isMethod('post')) {
            $decision = $request->getParameter('decision');
            $notes = $request->getParameter('triage_notes', '');
            $userId = $this->getCurrentUserId();

            $result = $lifecycle->triageRequest($requestId, $requestType, $decision, $userId, $notes);

            if ($result['success']) {
                $this->getUser()->setFlash('notice', 'Request triaged successfully.');
            } else {
                $this->getUser()->setFlash('error', $result['error'] ?? 'Triage failed.');
            }

            $this->redirect("research/requests-dashboard");
        }

        $this->requestData = $lifecycle->getRequestWithSla($requestId, $requestType);
        $this->requestType = $requestType;
        $this->timeline = $lifecycle->getRequestTimeline($requestId, $requestType);

        $this->setTemplate('requestTriage');
    }

    /**
     * Assign request to staff.
     * POST /research/request/:id/assign/:type
     */
    public function executeRequestAssign($request)
    {
        $this->requireReadingRoomStaff(); // every researcher's requests: staff only
        $requestId = (int) $request->getParameter('id');
        $requestType = $request->getParameter('type', 'material');
        $staffId = (int) $request->getParameter('staff_id');
        $lifecycle = $this->loadLifecycleService();

        $result = $lifecycle->assignRequest($requestId, $requestType, $staffId, $this->getCurrentUserId());

        if ($request->isXmlHttpRequest()) {
            $this->getResponse()->setContentType('application/json');
            return $this->renderText(json_encode($result));
        }

        if ($result['success']) {
            $this->getUser()->setFlash('notice', 'Request assigned successfully.');
        } else {
            $this->getUser()->setFlash('error', $result['error'] ?? 'Assignment failed.');
        }

        $this->redirect("research/requests-dashboard");
    }

    /**
     * Correspondence thread + reply form.
     * GET+POST /research/request/:id/correspond/:type
     */
    /** Email a staff message about a request to the researcher who made it. */
    protected function emailRequestMessage(int $requestId, string $requestType, string $subject, string $body): bool
    {
        $researcher = 'reproduction' === $requestType
            ? DB::table('research_reproduction_request as q')->join('research_researcher as r', 'r.id', '=', 'q.researcher_id')
                ->where('q.id', $requestId)->select('r.first_name', 'r.last_name', 'r.email', 'q.reference_number as ref')->first()
            : DB::table('research_material_request as q')->join('research_booking as b', 'b.id', '=', 'q.booking_id')
                ->join('research_researcher as r', 'r.id', '=', 'b.researcher_id')
                ->where('q.id', $requestId)->select('r.first_name', 'r.last_name', 'r.email', DB::raw("CONCAT('#', q.id) as ref"))->first();
        if (!$researcher || empty($researcher->email)) {
            return false;
        }

        return (bool) $this->sendTemplatedEmail(
            $researcher->email,
            'request_message',
            ['name' => trim($researcher->first_name . ' ' . $researcher->last_name), 'reference' => $researcher->ref, 'message' => $body],
            $subject ?: 'About your request ' . $researcher->ref,
            "Dear {name},\n\n{message}\n\nReference: {reference}\n\nBest regards,\nThe Archive Team"
        );
    }

    public function executeRequestCorrespond($request)
    {
        $this->requireReadingRoomStaff(); // every researcher's requests: staff only
        $requestId = (int) $request->getParameter('id');
        $requestType = $request->getParameter('type', 'material');
        $lifecycle = $this->loadLifecycleService();

        if ($request->isMethod('post')) {
            $body = trim($request->getParameter('body', ''));
            $isInternal = (bool) $request->getParameter('is_internal', false);
            $subject = $request->getParameter('subject');
            $userId = $this->getCurrentUserId();

            if ($body !== '') {
                $lifecycle->addCorrespondence($requestId, $requestType, $userId, 'staff', $body, $isInternal, $subject);
                $sent = $isInternal ? false : $this->emailRequestMessage($requestId, $requestType, (string) $subject, $body);
                $this->getUser()->setFlash('notice', $isInternal ? 'Internal note saved.' : ($sent ? 'Message sent and emailed to the researcher.' : 'Message saved; it could not be emailed (research email is off or the researcher has no address).'));
            }

            $this->redirect('@research_request_correspond?id=' . $requestId . '&type=' . $requestType);
        }

        $this->requestData = $lifecycle->getRequestWithSla($requestId, $requestType);
        $this->requestType = $requestType;
        $this->correspondence = $lifecycle->getCorrespondence($requestId, $requestType, true);
        $this->timeline = $lifecycle->getRequestTimeline($requestId, $requestType);

        $this->setTemplate('requestCorrespond');
    }

    /**
     * Close a request.
     * POST /research/request/:id/close/:type
     */
    public function executeRequestClose($request)
    {
        $this->requireReadingRoomStaff(); // every researcher's requests: staff only
        $requestId = (int) $request->getParameter('id');
        $requestType = $request->getParameter('type', 'material');
        $reason = $request->getParameter('closure_reason', 'fulfilled');
        $notes = $request->getParameter('notes', '');
        $lifecycle = $this->loadLifecycleService();

        $result = $lifecycle->closeRequest($requestId, $requestType, $this->getCurrentUserId(), $reason, $notes);

        if ($result['success']) {
            $this->getUser()->setFlash('notice', 'Request closed.');
        } else {
            $this->getUser()->setFlash('error', $result['error'] ?? 'Close failed.');
        }

        $this->redirect("research/requests-dashboard");
    }

    /**
     * View SLA details for a request (AJAX).
     * GET /research/request/:id/sla/:type
     */
    public function executeRequestSla($request)
    {
        $this->requireReadingRoomStaff();
        $requestId = (int) $request->getParameter('id');
        $requestType = $request->getParameter('type', 'material');
        $lifecycle = $this->loadLifecycleService();

        $sla = $lifecycle->getRequestSla($requestId, $requestType);

        $this->getResponse()->setContentType('application/json');
        return $this->renderText(json_encode($sla));
    }

    /**
     * AJAX: "Request this item" from information object view.
     * POST /research/ajax/request-item
     */
    public function executeRequestItemAjax($request)
    {
        $this->getResponse()->setContentType('application/json');

        if (!$this->getUser()->isAuthenticated()) {
            $this->getResponse()->setStatusCode(401);
            return $this->renderText(json_encode(['error' => 'Authentication required']));
        }

        $objectId = (int) $request->getParameter('object_id');
        $requestType = $request->getParameter('request_type', 'reading_room');
        $notes = $request->getParameter('notes', '');

        if (!$objectId) {
            $this->getResponse()->setStatusCode(400);
            return $this->renderText(json_encode(['error' => 'Missing object_id']));
        }

        $userId = $this->getCurrentUserId();
        $researcher = $this->service->getResearcherByUserId($userId);

        if (!$researcher) {
            $this->getResponse()->setStatusCode(403);
            return $this->renderText(json_encode(['error' => 'Not a registered researcher']));
        }

        // Find active booking or create an ad-hoc request
        $booking = DB::table('research_booking')
            ->where('researcher_id', $researcher->id)
            ->whereIn('status', ['pending', 'confirmed'])
            ->where('booking_date', '>=', date('Y-m-d'))
            ->orderBy('booking_date')
            ->first();

        if (!$booking) {
            return $this->renderText(json_encode([
                'error' => 'No active booking found. Please book a reading room visit first.',
                'redirect' => url_for(['module' => 'research', 'action' => 'book']),
            ]));
        }

        // Create material request
        $requestId = DB::table('research_material_request')->insertGetId([
            'booking_id' => $booking->id,
            'object_id' => $objectId,
            'request_type' => $requestType,
            'priority' => 'normal',
            'status' => 'requested',
            'notes' => $notes,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/RetrievalService.php';
        $this->emailStaff('notify_new_booking', 'Reading room item requested',
            "A researcher has requested an item for their reading room visit.\n\n"
            . 'Name: ' . $researcher->first_name . ' ' . $researcher->last_name . "\n"
            . 'Visit: ' . $booking->booking_date . "\n"
            . 'Item: ' . RetrievalService::itemLabel($objectId) . "\n"
            . 'Notes: ' . ($notes ?: '-') . "\n\n"
            . "See the retrieval queue at:\n" . \sfConfig::get('app_siteBaseUrl', '') . '/index.php/research/retrievalQueue');

        return $this->renderText(json_encode([
            'success' => true,
            'request_id' => $requestId,
            'message' => 'Item requested successfully. You will be notified when it is ready.',
        ]));
    }

    // =========================================================================
    // ISSUE 179: CUSTODY HANDOFF (Chain of Custody)
    // =========================================================================

    /**
     * Checkout form: condition, barcode, confirmation.
     * GET+POST /research/custody/:id/checkout
     */
    public function executeCustodyCheckout($request)
    {
        $this->requireReadingRoomStaff(); // custody moves are staff work
        $requestId = (int) $request->getParameter('id');
        $custody = $this->loadCustodyService();

        if ($request->isMethod('post')) {
            $condition = $request->getParameter('condition', 'good');
            $barcode = $request->getParameter('barcode');
            $notes = $request->getParameter('notes');
            $toLocation = $request->getParameter('to_location');

            // Determine researcher from material request → booking
            $mr = DB::table('research_material_request as mr')
                ->join('research_booking as b', 'mr.booking_id', '=', 'b.id')
                ->where('mr.id', $requestId)
                ->select('b.researcher_id')
                ->first();

            $researcherId = $mr ? $mr->researcher_id : 0;

            $result = $custody->recordCheckout(
                $requestId,
                $this->getCurrentUserId(),
                $researcherId,
                $condition,
                $barcode,
                $notes,
                $toLocation
            );

            if ($result['success']) {
                $this->getUser()->setFlash('notice', 'Material checked out successfully.');
            } else {
                $this->getUser()->setFlash('error', $result['error'] ?? 'Checkout failed.');
            }

            $this->redirect('research/retrieval-queue');
        }

        // GET - show checkout form
        $this->materialRequest = DB::table('research_material_request as mr')
            ->join('research_booking as b', 'mr.booking_id', '=', 'b.id')
            ->join('research_researcher as r', 'b.researcher_id', '=', 'r.id')
            ->leftJoin('information_object_i18n as ioi', function ($join) {
                $join->on('mr.object_id', '=', 'ioi.id')
                     ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->where('mr.id', $requestId)
            ->select('mr.*', 'r.first_name', 'r.last_name', 'ioi.title as item_title')
            ->first();

        $this->conditionOptions = DB::table('ahg_dropdown')
            ->where('taxonomy', 'custody_condition')
            ->where('is_active', 1)
            ->orderBy('sort_order')
            ->get()
            ->toArray();

        $this->setTemplate('custodyCheckout');
    }

    /**
     * Check-in (return) material.
     * GET+POST /research/custody/:id/checkin
     */
    public function executeCustodyCheckin($request)
    {
        $this->requireReadingRoomStaff(); // custody moves are staff work
        $requestId = (int) $request->getParameter('id');
        $custody = $this->loadCustodyService();

        if ($request->isMethod('post')) {
            $conditionBefore = $request->getParameter('condition_before', 'good');
            $conditionAfter = $request->getParameter('condition_after', 'good');
            $notes = $request->getParameter('notes');

            $result = $custody->recordReturn($requestId, $this->getCurrentUserId(), $conditionBefore, $conditionAfter, $notes);

            if ($result['success']) {
                $this->getUser()->setFlash('notice', 'Material returned successfully.');
            } else {
                $this->getUser()->setFlash('error', $result['error'] ?? 'Return failed.');
            }

            $this->redirect('research/retrieval-queue?queue=return');
        }

        $this->materialRequest = DB::table('research_material_request as mr')
            ->join('research_booking as b', 'mr.booking_id', '=', 'b.id')
            ->join('research_researcher as r', 'b.researcher_id', '=', 'r.id')
            ->leftJoin('information_object_i18n as ioi', function ($join) {
                $join->on('mr.object_id', '=', 'ioi.id')
                     ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->where('mr.id', $requestId)
            ->select('mr.*', 'r.first_name', 'r.last_name', 'ioi.title as item_title')
            ->first();

        $this->conditionOptions = DB::table('ahg_dropdown')
            ->where('taxonomy', 'custody_condition')
            ->where('is_active', 1)
            ->orderBy('sort_order')
            ->get()
            ->toArray();

        $this->handoffHistory = $custody->getHandoffHistory($requestId);

        $this->setTemplate('custodyReturnVerify');
    }

    /**
     * Confirm receipt (signature).
     * POST /research/custody/:id/confirm
     */
    public function executeCustodyConfirm($request)
    {
        $this->requireAuth();
        $handoffId = (int) $request->getParameter('id');
        $custody = $this->loadCustodyService();

        // Reading-room staff, or the person the item was handed to, may sign for it.
        $to = DB::table('research_custody_handoff')->where('id', $handoffId)->value('to_handler_id');
        if (!$this->isReadingRoomStaff() && (int) $to !== (int) $this->getCurrentUserId()) {
            \AtomExtensions\Services\AclService::forwardUnauthorized();
        }

        $result = $custody->confirmReceipt($handoffId, $this->getCurrentUserId());

        if ($request->isXmlHttpRequest()) {
            $this->getResponse()->setContentType('application/json');
            return $this->renderText(json_encode($result));
        }

        if ($result['success']) {
            $this->getUser()->setFlash('notice', 'Receipt confirmed.');
        }

        $this->redirect($request->getReferer() ?? 'research/retrieval-queue');
    }

    /**
     * Return verification: condition reassessment.
     * POST /research/custody/:id/return-verify
     */
    public function executeCustodyReturnVerify($request)
    {
        $this->requireReadingRoomStaff(); // custody moves are staff work
        $requestId = (int) $request->getParameter('id');
        $custody = $this->loadCustodyService();

        if ($request->isMethod('post')) {
            $condition = $request->getParameter('condition', 'good');
            $notes = $request->getParameter('notes');

            $result = $custody->verifyReturn($requestId, $this->getCurrentUserId(), $condition, $notes);

            if ($result['success']) {
                $this->getUser()->setFlash('notice', 'Return verified. Material re-shelved.');
            } else {
                $this->getUser()->setFlash('error', $result['error'] ?? 'Verification failed.');
            }

            $this->redirect('research/retrieval-queue?queue=return');
        }

        // GET: re-use custodyReturnVerify template
        $this->executeCustodyCheckin($request);
    }

    /**
     * Full custody chain timeline for an object.
     * GET /research/custody/chain/:object_id
     */
    public function executeCustodyChain($request)
    {
        $this->requireReadingRoomStaff(); // custody moves are staff work
        $objectId = (int) $request->getParameter('object_id');
        $custody = $this->loadCustodyService();

        $this->chain = $custody->getCustodyChain($objectId);
        $this->objectId = $objectId;

        // Get object title
        $this->objectTitle = DB::table('information_object_i18n')
            ->where('id', $objectId)
            ->where('culture', \AtomExtensions\Helpers\CultureHelper::getCulture())
            ->value('title') ?? 'Object #' . $objectId;

        $this->setTemplate('custodyChain');
    }

    /**
     * Batch checkout with default condition.
     * POST /research/custody/batch-checkout
     */
    public function executeBatchCheckout($request)
    {
        $this->requireReadingRoomStaff(); // custody moves are staff work

        if ($request->isMethod('post')) {
            $requestIds = $request->getParameter('request_ids', []);
            $condition = $request->getParameter('condition', 'good');
            $toLocation = $request->getParameter('to_location');
            $researcherId = (int) $request->getParameter('researcher_id', 0);

            if (empty($requestIds)) {
                $this->getUser()->setFlash('error', 'No requests selected.');
                $this->redirect('research/retrieval-queue');
            }

            $custody = $this->loadCustodyService();
            $result = $custody->batchCheckout(
                $requestIds,
                $this->getCurrentUserId(),
                $researcherId,
                $condition,
                $toLocation
            );

            $this->getUser()->setFlash('notice', "Batch checkout: {$result['success']} successful, {$result['failed']} failed.");
            $this->redirect('research/retrieval-queue');
        }

        // GET - show batch checkout form
        $selectedIds = $request->getParameter('ids', '');
        $ids = array_filter(array_map('intval', explode(',', $selectedIds)));

        $this->requests = DB::table('research_material_request as mr')
            ->join('research_booking as b', 'mr.booking_id', '=', 'b.id')
            ->join('research_researcher as r', 'b.researcher_id', '=', 'r.id')
            ->leftJoin('information_object_i18n as ioi', function ($join) {
                $join->on('mr.object_id', '=', 'ioi.id')
                     ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->whereIn('mr.id', $ids ?: [0])
            ->select('mr.*', 'r.first_name', 'r.last_name', 'r.id as researcher_id', 'ioi.title as item_title')
            ->get()
            ->toArray();

        $this->conditionOptions = DB::table('ahg_dropdown')
            ->where('taxonomy', 'custody_condition')
            ->where('is_active', 1)
            ->orderBy('sort_order')
            ->get()
            ->toArray();

        $this->setTemplate('batchCheckout');
    }

    /**
     * Batch return with per-item condition.
     * POST /research/custody/batch-return
     */
    public function executeBatchReturn($request)
    {
        $this->requireReadingRoomStaff(); // custody moves are staff work

        if ($request->isMethod('post')) {
            $items = [];
            $requestIds = $request->getParameter('request_ids', []);
            foreach ($requestIds as $id) {
                $items[] = [
                    'request_id' => (int) $id,
                    'condition_before' => $request->getParameter("condition_before_{$id}", 'good'),
                    'condition_after' => $request->getParameter("condition_after_{$id}", 'good'),
                    'notes' => $request->getParameter("notes_{$id}"),
                ];
            }

            if (empty($items)) {
                $this->getUser()->setFlash('error', 'No requests selected.');
                $this->redirect('research/retrieval-queue?queue=return');
            }

            $custody = $this->loadCustodyService();
            $result = $custody->batchReturn($items, $this->getCurrentUserId());

            $this->getUser()->setFlash('notice', "Batch return: {$result['success']} successful, {$result['failed']} failed.");
            $this->redirect('research/retrieval-queue?queue=return');
        }

        // GET - show batch return form
        $selectedIds = $request->getParameter('ids', '');
        $ids = array_filter(array_map('intval', explode(',', $selectedIds)));

        $this->requests = DB::table('research_material_request as mr')
            ->join('research_booking as b', 'mr.booking_id', '=', 'b.id')
            ->join('research_researcher as r', 'b.researcher_id', '=', 'r.id')
            ->leftJoin('information_object_i18n as ioi', function ($join) {
                $join->on('mr.object_id', '=', 'ioi.id')
                     ->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->whereIn('mr.id', $ids ?: [0])
            ->select('mr.*', 'r.first_name', 'r.last_name', 'ioi.title as item_title')
            ->get()
            ->toArray();

        $this->conditionOptions = DB::table('ahg_dropdown')
            ->where('taxonomy', 'custody_condition')
            ->where('is_active', 1)
            ->orderBy('sort_order')
            ->get()
            ->toArray();

        $this->setTemplate('batchReturn');
    }

    // =========================================================================
    // §1.1 - §1.3 STUDIO (grounded AI artefact generator)
    // =========================================================================

    /**
     * GET /research/studio/:projectId - list artefacts + show generator form.
     */
    public function executeStudio($request)
    {
        $this->requireLogin();
        $projectId = (int) $request->getParameter('projectId');
        $this->project = $this->loadProjectForUser($projectId);

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ResearchStudioService.php';
        $svc = new ResearchStudioService();

        $this->artefacts   = $svc->listForProject($projectId);
        $this->sourcePool  = $svc->sourcePool($projectId);
        $this->outputTypes = ResearchStudioService::OUTPUT_TYPES;
    }

    /**
     * POST /research/studio/:projectId/generate
     */
    public function executeStudioGenerate($request)
    {
        $this->requireLogin();
        $projectId = (int) $request->getParameter('projectId');
        $project = $this->loadProjectForUser($projectId);

        if (!$request->isMethod('post')) {
            $this->redirect(url_for(['module' => 'research', 'action' => 'studio', 'projectId' => $projectId]));
        }

        $sources    = array_filter(array_map('intval', (array) $request->getParameter('source_ids', [])));
        $outputType = (string) $request->getParameter('output_type');

        if (empty($sources)) {
            $this->getUser()->setFlash('error', 'Please select at least one source.');
            $this->redirect(url_for(['module' => 'research', 'action' => 'studio', 'projectId' => $projectId]));
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ResearchStudioService.php';
        $svc = new ResearchStudioService();

        $researcherId = null;
        $r = $this->service->getResearcherByUserId($this->getUser()->getAttribute('user_id'));
        if ($r) {
            $researcherId = $r->id;
        }

        try {
            $artefactId = $svc->generate($projectId, $sources, $outputType, [], $researcherId);
            $this->getUser()->setFlash('success', 'Artefact generated successfully.');
            $this->redirect(url_for(['module' => 'research', 'action' => 'studioShow', 'projectId' => $projectId, 'artefactId' => $artefactId]));
        } catch (\sfStopException $stop) {
            throw $stop;
        } catch (\Throwable $e) {
            $this->getUser()->setFlash('error', 'Generation failed: ' . $e->getMessage());
            $this->redirect(url_for(['module' => 'research', 'action' => 'studio', 'projectId' => $projectId]));
        }
    }

    /**
     * GET /research/studio/:projectId/artefact/:artefactId
     */
    public function executeStudioShow($request)
    {
        $this->requireLogin();
        $projectId  = (int) $request->getParameter('projectId');
        $artefactId = (int) $request->getParameter('artefactId');
        $this->project = $this->loadProjectForUser($projectId);

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ResearchStudioService.php';
        $svc = new ResearchStudioService();
        $this->artefact = $svc->get($artefactId);

        if (!$this->artefact || (int) $this->artefact->project_id !== $projectId) {
            $this->forward404('Artefact not found');
        }

        $this->citations = $this->artefact->citations ? (json_decode($this->artefact->citations, true) ?: []) : [];
    }

    /**
     * GET /research/studio/:projectId/artefact/:artefactId/download - .xlsx for spreadsheet artefacts
     */
    public function executeStudioDownload($request)
    {
        $this->requireLogin();
        $projectId  = (int) $request->getParameter('projectId');
        $artefactId = (int) $request->getParameter('artefactId');
        $this->loadProjectForUser($projectId);

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ResearchStudioService.php';
        $svc = new ResearchStudioService();
        $artefact = $svc->get($artefactId);

        if (!$artefact || (int) $artefact->project_id !== $projectId) {
            $this->forward404('Artefact not found');
        }

        if ($artefact->output_type === 'spreadsheet' && $artefact->xlsx_path && is_file($artefact->xlsx_path)) {
            $filename = 'studio-' . $artefactId . '.xlsx';
            $this->getResponse()->setContentType('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="' . $filename . '"');
            $this->getResponse()->setContent(file_get_contents($artefact->xlsx_path));
            return sfView::NONE;
        }

        if ($artefact->output_type === 'audio' && $artefact->audio_url) {
            $this->redirect($artefact->audio_url);
        }

        $this->forward404('No downloadable file for this artefact');
    }

    /**
     * POST /research/studio/:projectId/artefact/:artefactId/delete
     */
    public function executeStudioDelete($request)
    {
        $this->requireLogin();
        if (!$request->isMethod('post')) {
            $this->forward404('POST required');
        }
        $projectId  = (int) $request->getParameter('projectId');
        $artefactId = (int) $request->getParameter('artefactId');
        $this->loadProjectForUser($projectId);

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ResearchStudioService.php';
        $svc = new ResearchStudioService();
        $artefact = $svc->get($artefactId);
        if ($artefact && (int) $artefact->project_id === $projectId) {
            $svc->delete($artefactId);
            $this->getUser()->setFlash('success', 'Artefact deleted.');
        }
        $this->redirect(url_for(['module' => 'research', 'action' => 'studio', 'projectId' => $projectId]));
    }

    /**
     * Helper: load a project the current user can access (owner or collaborator).
     */
    protected function loadProjectForUser(int $projectId): object
    {
        $project = DB::table('research_project')->where('id', $projectId)->first();
        if (!$project) {
            $this->forward404('Project not found');
        }
        $r = $this->service->getResearcherByUserId($this->getUser()->getAttribute('user_id'));
        $ownerId = $r ? $r->id : null;
        if ($project->owner_id == $ownerId) {
            return $project;
        }
        // Check collaborator membership
        $collab = DB::table('research_project_collaborator')
            ->where('project_id', $projectId)
            ->where('researcher_id', $ownerId ?? 0)
            ->where('status', 'accepted')
            ->first();
        if (!$collab && $project->visibility !== 'public') {
            $this->forward404('You do not have access to this project');
        }
        return $project;
    }

    protected function requireLogin(): void
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('@research_register');
        }
    }

    // =========================================================================
    // §1.5 NOTEBOOKS
    // =========================================================================

    public function executeNotebooks($request)
    {
        $this->requireLogin();
        $r = $this->service->getResearcherByUserId($this->getUser()->getAttribute('user_id'));
        if (!$r) {
            $this->forward404('Researcher profile required');
        }
        $this->researcher = $r;

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/NotebookService.php';
        $svc = new NotebookService();

        if ($request->isMethod('post')) {
            $title = trim((string) $request->getParameter('title'));
            if ($title !== '') {
                $svc->create((int) $r->id, [
                    'title'   => $title,
                    'summary' => trim((string) $request->getParameter('summary')),
                ]);
                $this->getUser()->setFlash('success', 'Notebook created.');
                $this->redirect(url_for(['module' => 'research', 'action' => 'notebooks']));
            }
            $this->getUser()->setFlash('error', 'Title is required.');
        }

        $this->notebooks = $svc->listForResearcher((int) $r->id);
    }

    public function executeNotebookShow($request)
    {
        $this->requireLogin();
        $r = $this->service->getResearcherByUserId($this->getUser()->getAttribute('user_id'));
        if (!$r) {
            $this->forward404('Researcher profile required');
        }
        $id = (int) $request->getParameter('id');

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/NotebookService.php';
        $svc = new NotebookService();

        $notebook = $svc->get($id);
        if (!$notebook || $notebook->researcher_id != $r->id) {
            $this->forward404('Notebook not found');
        }

        if ($request->isMethod('post')) {
            $action = (string) $request->getParameter('form_action');
            if ($action === 'add_item') {
                $svc->addItem($id, [
                    'item_type'        => $request->getParameter('item_type', 'note'),
                    'title'            => trim((string) $request->getParameter('item_title')),
                    'body'             => trim((string) $request->getParameter('item_body')),
                    'source_object_id' => $request->getParameter('source_object_id') ?: null,
                    'pinned'           => $request->getParameter('pinned') ? 1 : 0,
                ]);
                // Activity log
                try {
                    DB::table('research_activity_log')->insert([
                        'researcher_id' => (int) $r->id,
                        'activity_type' => 'notebook_item_added',
                        'entity_type'   => 'research_notebook',
                        'entity_id'     => $id,
                        'created_at'    => date('Y-m-d H:i:s'),
                    ]);
                } catch (\Throwable $e) {
                    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__); /* non-fatal */ }
                $this->getUser()->setFlash('success', 'Item added.');
            } elseif ($action === 'remove_item') {
                $svc->removeItem((int) $request->getParameter('item_id'));
                $this->getUser()->setFlash('success', 'Item removed.');
            } elseif ($action === 'update_meta') {
                $svc->update($id, [
                    'title'   => trim((string) $request->getParameter('title')) ?: $notebook->title,
                    'summary' => trim((string) $request->getParameter('summary')),
                ]);
                $this->getUser()->setFlash('success', 'Notebook updated.');
            }
            $this->redirect(url_for(['module' => 'research', 'action' => 'notebookShow', 'id' => $id]));
        }

        $this->notebook = $notebook;
        $this->items    = $svc->getItems($id);
    }

    public function executeNotebookDelete($request)
    {
        $this->requireLogin();
        if (!$request->isMethod('post')) {
            $this->forward404('POST required');
        }
        $r = $this->service->getResearcherByUserId($this->getUser()->getAttribute('user_id'));
        $id = (int) $request->getParameter('id');

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/NotebookService.php';
        $svc = new NotebookService();
        $notebook = $svc->get($id);
        if ($notebook && $r && $notebook->researcher_id == $r->id) {
            $svc->delete($id);
            $this->getUser()->setFlash('success', 'Notebook deleted.');
        }
        $this->redirect(url_for(['module' => 'research', 'action' => 'notebooks']));
    }

    public function executeNotebookPromote($request)
    {
        $this->requireLogin();
        if (!$request->isMethod('post')) {
            $this->forward404('POST required');
        }
        $r = $this->service->getResearcherByUserId($this->getUser()->getAttribute('user_id'));
        if (!$r) {
            $this->forward404('Researcher required');
        }
        $id = (int) $request->getParameter('id');

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/NotebookService.php';
        $svc = new NotebookService();
        try {
            $projectId = $svc->promoteToProject($id, (int) $r->id);
        } catch (\Throwable $e) {
            $this->getUser()->setFlash('error', 'Promote failed: ' . $e->getMessage());
            $this->redirect(url_for(['module' => 'research', 'action' => 'notebookShow', 'id' => $id]));
        }
        if ($projectId) {
            $this->getUser()->setFlash('success', 'Notebook promoted to project.');
            $this->redirect(url_for(['module' => 'research', 'action' => 'viewProject', 'id' => $projectId]));
        }
        $this->getUser()->setFlash('error', 'Could not promote this notebook.');
        $this->redirect(url_for(['module' => 'research', 'action' => 'notebookShow', 'id' => $id]));
    }

    // =========================================================================
    // §1.6 CROSS-FONDS REASONING QUERY
    // =========================================================================

    public function executeCrossFondsQuery($request)
    {
        $this->requireLogin();
        $r = $this->service->getResearcherByUserId($this->getUser()->getAttribute('user_id'));

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/CrossFondsQueryService.php';
        $svc = new CrossFondsQueryService();

        $this->fonds = $svc->availableFonds();
        $this->q     = trim((string) $request->getParameter('q'));
        $this->selectedFondsIds = array_filter(array_map('intval', (array) $request->getParameter('fonds', [])));
        $this->expand = (bool) $request->getParameter('expand', false);
        $this->results = null;

        if ($this->q !== '' && !empty($this->selectedFondsIds)) {
            $this->results = $svc->query(
                $this->q,
                $this->selectedFondsIds,
                $r ? (int) $r->id : null,
                ['expand' => $this->expand]
            );
        }
    }

    // =========================================================================
    // §2.2 RESEARCH ANALYTICS DASHBOARD
    // =========================================================================

    public function executeAnalytics($request)
    {
        $this->requireLogin();
        $from = (string) $request->getParameter('from');
        $to   = (string) $request->getParameter('to');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = null;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))   $to   = null;

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ResearchAnalyticsService.php';
        $svc = new ResearchAnalyticsService();
        $dashboard = $svc->dashboard($from, $to);
        // The list that names researchers is for administrators only; the totals are anonymous.
        $this->showResearchers = $this->getUser()->isAdministrator();
        if (!$this->showResearchers) {
            $dashboard['top_researchers'] = [];
        }
        $this->dashboard = $dashboard;
    }

    // =========================================================================
    // §2.3 REAL-TIME COLLABORATION (polling)
    // =========================================================================

    /** Helper: load CollaborationRealtimeService + the researcher id. */
    protected function collabSetup(): array
    {
        $this->requireLogin();
        $r = $this->service->getResearcherByUserId($this->getUser()->getAttribute('user_id'));
        if (!$r) {
            $this->forward404('Researcher profile required');
        }
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/CollaborationRealtimeService.php';
        return [new CollaborationRealtimeService(), (int) $r->id];
    }

    protected function jsonResponse(array $payload): string
    {
        $this->getResponse()->setContentType('application/json');
        return $this->renderText(json_encode($payload));
    }

    public function executeCollabPanel($request)
    {
        $this->requireLogin();
        $projectId = (int) $request->getParameter('projectId');
        $this->project = $this->loadProjectForUser($projectId);
    }

    public function executeCollabJoin($request)
    {
        [$svc, $researcherId] = $this->collabSetup();
        $projectId = (int) $request->getParameter('projectId');
        $this->loadProjectForUser($projectId);
        $payload = json_decode((string) $request->getContent(), true) ?: [];
        $result = $svc->join($projectId, $researcherId, $payload['cursor_target'] ?? null);
        return $this->jsonResponse(['ok' => true, 'presence' => $result]);
    }

    public function executeCollabPoll($request)
    {
        [$svc, $researcherId] = $this->collabSetup();
        $projectId = (int) $request->getParameter('projectId');
        $this->loadProjectForUser($projectId);
        $payload = json_decode((string) $request->getContent(), true) ?: [];
        $since   = (int) ($payload['since'] ?? $request->getParameter('since', 0));
        $cursor  = $payload['cursor_target'] ?? null;
        // Heartbeat as a side-effect of polling
        $svc->join($projectId, $researcherId, $cursor);
        $data = $svc->poll($projectId, $since);
        $data['ok'] = true;
        return $this->jsonResponse($data);
    }

    public function executeCollabComment($request)
    {
        [$svc, $researcherId] = $this->collabSetup();
        $projectId = (int) $request->getParameter('projectId');
        $this->loadProjectForUser($projectId);
        $payload = json_decode((string) $request->getContent(), true) ?: [];
        $body = (string) ($payload['body'] ?? '');
        if (trim($body) === '') {
            return $this->jsonResponse(['ok' => false, 'error' => 'Body required']);
        }
        $parentId = isset($payload['parent_id']) ? (int) $payload['parent_id'] : null;
        $id = $svc->comment($projectId, $researcherId, $body, $parentId);
        return $this->jsonResponse(['ok' => true, 'id' => $id]);
    }

    public function executeCollabCommentResolve($request)
    {
        [$svc, $researcherId] = $this->collabSetup();
        $projectId  = (int) $request->getParameter('projectId');
        $commentId  = (int) $request->getParameter('commentId');
        $this->loadProjectForUser($projectId);
        $svc->resolveComment($commentId, $researcherId);
        return $this->jsonResponse(['ok' => true]);
    }

    // =========================================================================
    // §2.4 ORCID Works push / pull (extends existing OrcidService)
    // =========================================================================

    public function executeOrcidWorks($request)
    {
        $this->requireLogin();
        $r = $this->service->getResearcherByUserId($this->getUser()->getAttribute('user_id'));
        if (!$r) {
            $this->forward404('Researcher required');
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/OrcidService.php';
        $svc = new OrcidService();

        $this->link    = $svc->getLink((int) $r->id);
        $this->config_ok = $svc->isConfigured();
        $this->works   = [];
        $this->error   = null;

        if ($request->isMethod('post')) {
            $action = (string) $request->getParameter('form_action');
            if ($action === 'pull') {
                try {
                    $this->works = $svc->pullWorks((int) $r->id);
                    $this->getUser()->setFlash('success', 'Pulled ' . count($this->works) . ' works from ORCID.');
                } catch (\Throwable $e) {
                    $this->error = $e->getMessage();
                }
            } elseif ($action === 'unlink') {
                $svc->unlink((int) $r->id);
                $this->getUser()->setFlash('success', 'ORCID link removed.');
                $this->redirect(url_for(['module' => 'research', 'action' => 'orcidWorks']));
            }
        } elseif ($this->link) {
            // Auto-pull on GET if we have a link (cached behavior - small list)
            try {
                $this->works = $svc->pullWorks((int) $r->id);
            } catch (\Throwable $e) {
                $this->error = $e->getMessage();
            }
        }
    }

    // =========================================================================
    // §2.5 ResearcherView - lightweight JSON endpoint for external tools.
    //
    // The spec called for 5 new GraphQL queries. The existing ahgGraphQLPlugin
    // is a heavyweight webonyx-based schema; per spec ("keep it simple - the
    // Laravel side is a hand-rolled regex matcher") we ship a single JSON
    // endpoint that returns the consolidated researcher view in one round trip.
    // External tools (Zotero, Tropy, LMS) can poll this in lieu of GraphQL.
    // =========================================================================

    // =========================================================================
    // §2.6 MOBILE / PWA SHELL
    // =========================================================================

    public function executeMobileHome($request)
    {
        $this->requireLogin();
        $r = $this->service->getResearcherByUserId($this->getUser()->getAttribute('user_id'));
        if (!$r) {
            $this->forward404('Researcher profile required');
        }
        $this->researcher = $r;
        $userId = (int) $this->getUser()->getAttribute('user_id');

        // Selection lists: the researcher's own collections, projects and
        // favourites folders (with item counts) to choose what to take offline.
        $this->collections = DB::table('research_collection as c')
            ->leftJoin('research_collection_item as ci', 'ci.collection_id', '=', 'c.id')
            ->where('c.researcher_id', $r->id)
            ->groupBy('c.id', 'c.name')
            ->select('c.id', 'c.name', DB::raw('COUNT(ci.id) as item_count'))
            ->orderBy('c.name')
            ->get()->all();

        // A project's records come from TWO tables: research_project_resource
        // (resource_type object/archive_record) AND research_clipboard_project
        // (the "add to project" clipboard). Count the distinct union of both.
        $projects = DB::table('research_project')->where('owner_id', $r->id)
            ->orderBy('title')->get(['id', 'title']);
        foreach ($projects as $p) {
            $ids = [];
            foreach (DB::table('research_project_resource')->where('project_id', $p->id)
                ->whereIn('resource_type', ['object', 'archive_record'])->get() as $x) {
                $o = (int) ($x->object_id ?: $x->resource_id);
                if ($o) {
                    $ids[$o] = true;
                }
            }
            foreach (DB::table('research_clipboard_project')->where('project_id', $p->id)
                ->pluck('object_id') as $o) {
                if ($o) {
                    $ids[(int) $o] = true;
                }
            }
            $p->item_count = count($ids);
        }
        $this->projects = $projects->all();

        // ahgFavoritesPlugin is optional. Without it this page 500s instead of
        // simply showing no folders - issue #302.
        if (!\AhgCore\Core\AhgDb::hasOptionalTable('favorites_folder')) {
            $this->folders = [];
        } else {
        $this->folders = DB::table('favorites_folder as f')
            ->leftJoin('favorites as fav', function ($j) {
                $j->on('fav.folder_id', '=', 'f.id')->where('fav.object_type', '=', 'information_object');
            })
            ->where('f.user_id', $userId)
            ->groupBy('f.id', 'f.name')
            ->select('f.id', 'f.name', DB::raw('COUNT(fav.id) as item_count'))
            ->orderBy('f.name')
            ->get()->all();
        }
    }

    /**
     * Build a downloadable offline research package from the selected sources and
     * stream it as a ZIP. Synchronous (no background queue) so it can never hang.
     */
    public function executeBuildOfflinePackage($request)
    {
        $this->requireLogin();
        $userId = (int) $this->getUser()->getAttribute('user_id');
        $r = $this->service->getResearcherByUserId($userId);
        if (!$r) {
            $this->forward404('Researcher profile required');
        }

        $sources = [
            'collection' => (array) $request->getParameter('collection_ids', []),
            'project'    => (array) $request->getParameter('project_ids', []),
            'favorites'  => (array) $request->getParameter('folder_ids', []),
            'records'    => (array) $request->getParameter('record_ids', []),
        ];
        $includeNotes = (bool) $request->getParameter('include_notes', false);

        if (empty($sources['collection']) && empty($sources['project']) && empty($sources['favorites']) && empty($sources['records'])) {
            $this->getUser()->setFlash('error', 'Select at least one collection, project, favourites folder or search result.');
            $this->redirect(url_for(['module' => 'research', 'action' => 'mobileHome']));
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ResearchOfflinePackageService.php';
        $svc = new ResearchOfflinePackageService();
        $culture = \AtomExtensions\Helpers\CultureHelper::getCulture();

        try {
            $result = $svc->build($r, $userId, $sources, $includeNotes, $culture);
        } catch (\Throwable $e) {
            $this->getUser()->setFlash('error', 'Could not build the package: ' . $e->getMessage());
            $this->redirect(url_for(['module' => 'research', 'action' => 'mobileHome']));
        }

        if (($result['count'] ?? 0) === 0) {
            $this->getUser()->setFlash('error', 'No records you can access were found in the selected items.');
            @unlink($result['zip']);
            $this->redirect(url_for(['module' => 'research', 'action' => 'mobileHome']));
        }

        $filename = 'research-offline-' . date('Ymd') . '.zip';
        $response = $this->getResponse();
        $response->clearHttpHeaders();
        $response->setContentType('application/zip');
        $response->setHttpHeader('Content-Disposition', 'attachment; filename="' . $filename . '"');
        $response->setHttpHeader('Content-Length', (string) filesize($result['zip']));
        $response->sendHttpHeaders();
        readfile($result['zip']);
        @unlink($result['zip']);

        throw new sfStopException();
    }

    /**
     * Upload a researcher-sync.json produced offline and apply it via
     * OfflineSyncService::applyQueue (notes/sources → annotations, suggestions →
     * review queue, files → attachments).
     */
    public function executeSyncUpload($request)
    {
        $this->requireLogin();
        $r = $this->service->getResearcherByUserId($this->getUser()->getAttribute('user_id'));
        if (!$r) {
            $this->forward404('Researcher profile required');
        }

        if ($request->isMethod('post')) {
            $file = $request->getFiles('sync_file');
            $tmp = $file['tmp_name'] ?? '';
            if (!$tmp || !is_uploaded_file($tmp)) {
                $this->getUser()->setFlash('error', 'Please choose a researcher-sync.json file to upload.');
                $this->redirect(url_for(['module' => 'research', 'action' => 'mobileHome']));
            }
            $payload = json_decode((string) file_get_contents($tmp), true);
            $queue = (is_array($payload) && !empty($payload['queue']) && is_array($payload['queue'])) ? $payload['queue'] : null;
            if (!$queue) {
                $this->getUser()->setFlash('error', 'That file does not look like a valid sync file (no changes found).');
                $this->redirect(url_for(['module' => 'research', 'action' => 'mobileHome']));
            }

            require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/OfflineSyncService.php';
            $svc = new OfflineSyncService();
            $res = $svc->applyQueue((int) $r->id, $queue);

            $applied = (int) ($res['applied'] ?? 0);
            $conflicts = (int) ($res['conflicts'] ?? 0);
            $this->getUser()->setFlash('success', sprintf(
                'Synced %d change(s) back into your research. Metadata suggestions are queued for curator review.',
                $applied
            ));
            if ($conflicts > 0) {
                $why = !empty($res['errors']) ? (': ' . implode('; ', $res['errors'])) : '.';
                $this->getUser()->setFlash('error', $conflicts . ' change(s) could not be applied' . $why);
            }
        }

        $this->redirect(url_for(['module' => 'research', 'action' => 'mobileHome']));
    }

    /**
     * Search the catalogue for records to add to an offline package (JSON).
     * Matches title/identifier, scoped to what the researcher may see (ACL deny-set
     * + published). Lets researchers include individual records beyond their
     * collections/projects/favourites.
     */
    public function executeOfflineSearch($request)
    {
        $this->getResponse()->setContentType('application/json');
        $this->requireLogin();
        $userId = (int) $this->getUser()->getAttribute('user_id');
        $r = $this->service->getResearcherByUserId($userId);
        if (!$r) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Researcher profile required']));
        }

        $q = trim((string) $request->getParameter('q', ''));
        if (mb_strlen($q) < 2) {
            return $this->renderText(json_encode(['success' => true, 'records' => []]));
        }

        $culture = \AtomExtensions\Helpers\CultureHelper::getCulture();
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';

        $rows = DB::table('information_object as io')
            ->leftJoin('information_object_i18n as i18n', function ($j) use ($culture) {
                $j->on('io.id', '=', 'i18n.id')->where('i18n.culture', '=', $culture);
            })
            ->leftJoin('slug', 'slug.object_id', '=', 'io.id')
            ->where('io.id', '!=', 1)
            ->where(function ($w) use ($like) {
                $w->where('i18n.title', 'like', $like)->orWhere('io.identifier', 'like', $like);
            })
            ->select('io.id', 'io.identifier', 'i18n.title', 'slug.slug')
            ->limit(40)->get();

        $ids = $rows->pluck('id')->map(fn ($v) => (int) $v)->all();

        // ACL deny-set + published only.
        $allowed = [];
        if (!empty($ids)) {
            try {
                $restricted = array_flip(array_map('intval',
                    \AtomExtensions\Services\Search\SearchAccessFilterService::getInstance()
                        ->getRestrictedObjectIds($userId)));
            } catch (\Throwable $e) {
                $restricted = array_flip($ids); // fail closed
            }
            $published = array_flip(array_map('intval', DB::table('status')
                ->whereIn('object_id', $ids)->where('type_id', 158)->where('status_id', 160)
                ->pluck('object_id')->all()));
            $allowed = array_filter(array_flip($ids), function ($_, $id) use ($restricted, $published) {
                return !isset($restricted[$id]) && isset($published[$id]);
            }, ARRAY_FILTER_USE_BOTH);
        }

        $records = [];
        foreach ($rows as $row) {
            if (!isset($allowed[(int) $row->id])) {
                continue;
            }
            $records[] = [
                'id' => (int) $row->id,
                'title' => $row->title ?: ('#' . $row->id),
                'identifier' => $row->identifier,
                'slug' => $row->slug,
            ];
        }

        return $this->renderText(json_encode(['success' => true, 'records' => $records], JSON_UNESCAPED_UNICODE));
    }

    /**
     * The information-object ids this researcher has COLLECTED across all three
     * sources (Collections, Favourites, Projects), scoped to what they are
     * permitted to see: the per-user ACL deny-set is subtracted and unpublished
     * records are dropped. Fails closed if the ACL lookup errors.
     *
     * @return int[]
     */
    protected function collectedOfflineIds($researcher, int $userId): array
    {
        $ids = [];

        foreach (DB::table('research_collection_item as ci')
            ->join('research_collection as c', 'c.id', '=', 'ci.collection_id')
            ->where('c.researcher_id', $researcher->id)
            ->pluck('ci.object_id') as $id) {
            $ids[(int) $id] = true;
        }

        foreach (DB::table('favorites')
            ->where('user_id', $userId)
            ->where('object_type', 'information_object')
            ->pluck('archival_description_id') as $id) {
            $ids[(int) $id] = true;
        }

        foreach (DB::table('research_project_resource as pr')
            ->join('research_project as p', 'p.id', '=', 'pr.project_id')
            ->where('p.owner_id', $researcher->id)
            ->whereIn('pr.resource_type', ['object', 'archive_record'])
            ->get() as $r) {
            $oid = (int) ($r->object_id ?: $r->resource_id);
            if ($oid) {
                $ids[$oid] = true;
            }
        }

        $ids = array_values(array_filter(array_keys($ids)));
        if (empty($ids)) {
            return [];
        }

        // Per-user ACL: subtract the deny-set. Fail closed on error.
        try {
            $restricted = array_flip(array_map('intval',
                \AtomExtensions\Services\Search\SearchAccessFilterService::getInstance()
                    ->getRestrictedObjectIds($userId)));
            $ids = array_values(array_filter($ids, function ($id) use ($restricted) {
                return !isset($restricted[$id]);
            }));
        } catch (\Throwable $e) {
            return [];
        }
        if (empty($ids)) {
            return [];
        }

        // Published only (status type 158 / status 160).
        $published = array_flip(array_map('intval', DB::table('status')
            ->whereIn('object_id', $ids)
            ->where('type_id', 158)
            ->where('status_id', 160)
            ->pluck('object_id')
            ->all()));

        return array_values(array_filter($ids, function ($id) use ($published) {
            return isset($published[$id]);
        }));
    }

    /**
     * JSON payload of the researcher's collected records + their own notes, for
     * the offline PWA to cache and render with no connection.
     */
    public function executeOfflineData($request)
    {
        $this->getResponse()->setContentType('application/json');
        $this->requireLogin();
        $userId = (int) $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) {
            return $this->renderText(json_encode(['success' => false, 'error' => 'Researcher profile required']));
        }

        $culture = \AtomExtensions\Helpers\CultureHelper::getCulture();
        $ids = $this->collectedOfflineIds($researcher, $userId);

        $records = [];
        if (!empty($ids)) {
            $rows = DB::table('information_object as io')
                ->leftJoin('information_object_i18n as i18n', function ($j) use ($culture) {
                    $j->on('io.id', '=', 'i18n.id')->where('i18n.culture', '=', $culture);
                })
                ->leftJoin('slug', 'slug.object_id', '=', 'io.id')
                ->whereIn('io.id', $ids)
                ->select('io.id', 'io.identifier', 'slug.slug', 'i18n.title',
                    'i18n.scope_and_content', 'i18n.extent_and_medium',
                    'i18n.archival_history', 'i18n.acquisition', 'i18n.access_conditions')
                ->get();

            // Thumbnails: master (usage 140) -> thumb (usage 142, parent_id=master.id).
            $masters = DB::table('digital_object')
                ->whereIn('object_id', $ids)->where('usage_id', 140)
                ->select('id', 'object_id')->get()->keyBy('object_id');
            $masterIds = $masters->pluck('id')->all();
            $thumbs = empty($masterIds) ? collect() : DB::table('digital_object')
                ->whereIn('parent_id', $masterIds)->where('usage_id', 142)
                ->select('parent_id', 'path', 'name')->get()->keyBy('parent_id');

            // Researcher's own existing notes/annotations per record.
            $notesByObj = DB::table('research_annotation')
                ->where('researcher_id', $researcher->id)
                ->whereIn('object_id', $ids)
                ->select('object_id', 'annotation_type', 'title', 'content')
                ->get()->groupBy('object_id');

            foreach ($rows as $r) {
                $thumbUrl = null;
                if (isset($masters[$r->id])) {
                    $t = $thumbs[$masters[$r->id]->id] ?? null;
                    if ($t) {
                        $thumbUrl = $t->path . $t->name;
                    }
                }
                $recNotes = [];
                foreach ($notesByObj[$r->id] ?? [] as $n) {
                    $recNotes[] = ['type' => $n->annotation_type, 'title' => $n->title, 'content' => $n->content];
                }
                $records[] = [
                    'id' => (int) $r->id,
                    'slug' => $r->slug,
                    'title' => $r->title,
                    'identifier' => $r->identifier,
                    'scope_and_content' => $r->scope_and_content,
                    'extent_and_medium' => $r->extent_and_medium,
                    'archival_history' => $r->archival_history,
                    'acquisition' => $r->acquisition,
                    'access_conditions' => $r->access_conditions,
                    'thumbnail' => $thumbUrl,
                    'notes' => $recNotes,
                ];
            }
        }

        return $this->renderText(json_encode([
            'success' => true,
            'count' => count($records),
            'generated_at' => date('c'),
            'records' => $records,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Curator review queue for metadata suggestions captured offline. Lists
     * research_metadata_suggestion rows and lets a curator accept/reject them.
     * Accept/reject records the decision only - it never edits the live catalogue
     * automatically; the curator applies accepted changes to the record manually.
     */
    public function executeMetadataSuggestions($request)
    {
        if (!$this->getUser()->isAuthenticated() || !$this->getUser()->isAdministrator()) {
            $this->getUser()->setFlash('error', 'Administrator access required');
            $this->redirect('@homepage');
        }

        if ($request->isMethod('post')) {
            $id = (int) $request->getParameter('id');
            $do = $request->getParameter('do');
            if ($id && in_array($do, ['accept', 'reject'], true)) {
                DB::table('research_metadata_suggestion')->where('id', $id)->update([
                    'status'      => $do === 'accept' ? 'accepted' : 'rejected',
                    'reviewed_by' => (int) $this->getUser()->getAttribute('user_id'),
                    'reviewed_at' => date('Y-m-d H:i:s'),
                ]);
                $this->getUser()->setFlash('success', 'Suggestion ' . ($do === 'accept' ? 'accepted' : 'rejected') . '.');
            }
            $this->redirect(url_for([
                'module' => 'research', 'action' => 'metadataSuggestions',
                'status' => $request->getParameter('status', 'open'),
            ]));
        }

        $status = $request->getParameter('status', 'open');
        if (!in_array($status, ['open', 'accepted', 'rejected'], true)) {
            $status = 'open';
        }
        $this->filterStatus = $status;

        $culture = \AtomExtensions\Helpers\CultureHelper::getCulture();
        $this->suggestions = DB::table('research_metadata_suggestion as ms')
            ->leftJoin('information_object_i18n as i18n', function ($j) use ($culture) {
                $j->on('ms.object_id', '=', 'i18n.id')->where('i18n.culture', '=', $culture);
            })
            ->leftJoin('slug', 'slug.object_id', '=', 'ms.object_id')
            ->leftJoin('research_researcher as r', 'r.id', '=', 'ms.researcher_id')
            ->where('ms.status', $status)
            ->select('ms.id', 'ms.object_id', 'ms.field', 'ms.suggestion', 'ms.status',
                'ms.created_at', 'ms.reviewed_at', 'i18n.title as record_title',
                'slug.slug as record_slug', 'r.first_name', 'r.last_name')
            ->orderByDesc('ms.created_at')
            ->limit(200)
            ->get()
            ->all();

        $this->counts = [
            'open'     => DB::table('research_metadata_suggestion')->where('status', 'open')->count(),
            'accepted' => DB::table('research_metadata_suggestion')->where('status', 'accepted')->count(),
            'rejected' => DB::table('research_metadata_suggestion')->where('status', 'rejected')->count(),
        ];
    }

    // =========================================================================
    // §2.7 OFFLINE SYNC ENDPOINT
    // =========================================================================

    public function executeOfflineSync($request)
    {
        $this->requireLogin();
        $r = $this->service->getResearcherByUserId($this->getUser()->getAttribute('user_id'));
        if (!$r) {
            $this->getResponse()->setStatusCode(403);
            return $this->jsonResponse(['ok' => false, 'error' => 'Researcher profile required']);
        }
        if (!$request->isMethod('post')) {
            $this->getResponse()->setStatusCode(405);
            return $this->jsonResponse(['ok' => false, 'error' => 'POST required']);
        }
        $payload = json_decode((string) $request->getContent(), true);
        if (!is_array($payload) || empty($payload['queue']) || !is_array($payload['queue'])) {
            return $this->jsonResponse(['ok' => false, 'error' => 'queue array required']);
        }

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/OfflineSyncService.php';
        $svc = new OfflineSyncService();
        $result = $svc->applyQueue((int) $r->id, $payload['queue']);
        $result['ok'] = true;
        return $this->jsonResponse($result);
    }

    public function executeResearcherView($request)
    {
        $researcherId = (int) $request->getParameter('researcherId');
        $researcher = DB::table('research_researcher')->where('id', $researcherId)->first();
        if (!$researcher) {
            $this->getResponse()->setStatusCode(404);
            return $this->jsonResponse(['error' => 'Researcher not found']);
        }

        $projects = DB::table('research_project')
            ->where('owner_id', $researcherId)
            ->where('visibility', '!=', 'private')
            ->select('id', 'title', 'description', 'project_type', 'status', 'visibility', 'created_at')
            ->orderBy('id', 'desc')
            ->limit(50)
            ->get()
            ->all();

        $recentAnnotations = DB::table('research_annotation')
            ->where('researcher_id', $researcherId)
            ->whereIn('visibility', ['shared', 'public'])
            ->select('id', 'project_id', 'object_id', 'annotation_type', 'title', 'content', 'visibility', 'created_at')
            ->orderBy('id', 'desc')
            ->limit(50)
            ->get()
            ->all();

        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/OrcidService.php';
        $orcid = new OrcidService();
        $link  = $orcid->getLink($researcherId);
        $orcidSummary = $link ? [
            'orcid_id'         => $link->orcid_id,
            'scope'            => $link->scope,
            'expires_at'       => $link->expires_at,
            'last_synced_at'   => $link->last_synced_at,
            'last_works_count' => $link->last_works_count,
        ] : null;

        return $this->jsonResponse([
            'researcher' => [
                'id'         => (int) $researcher->id,
                'first_name' => $researcher->first_name,
                'last_name'  => $researcher->last_name,
                'email'      => $researcher->email,
            ],
            'projects'           => $projects,
            'recent_annotations' => $recentAnnotations,
            'orcid_link'         => $orcidSummary,
            'generated_at'       => date('c'),
        ]);
    }

    // =====================================================================
    // Data Management Plans (DMP) - Science Europe / Horizon Europe core
    // =====================================================================

    protected function dmpService(): DmpService
    {
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/DmpService.php';

        return new DmpService();
    }

    /** Resolve the current researcher or redirect; returns the researcher row. */
    protected function currentResearcherOrRedirect()
    {
        if (!$this->getUser()->isAuthenticated()) {
            $this->redirect('user/login');

            return null;
        }
        $researcher = $this->service->getResearcherByUserId($this->getUser()->getAttribute('user_id'));
        if (!$researcher) {
            $this->redirect('research/register');

            return null;
        }

        return $researcher;
    }

    public function executeDmps($request)
    {
        $researcher = $this->currentResearcherOrRedirect();
        if (!$researcher) {
            return sfView::NONE;
        }
        $svc = $this->dmpService();

        if ($request->isMethod('post') && 'create' === $request->getParameter('form_action')) {
            $id = $svc->create((int) $researcher->id, $request->getParameterHolder()->getAll());
            $this->getUser()->setFlash('success', 'DMP created');
            $this->redirect('research/dmpEdit?id=' . $id);

            return sfView::NONE;
        }

        $this->researcher = $researcher;
        $this->dmps = $svc->listForResearcher((int) $researcher->id);
        $this->svc = $svc;

        return sfView::SUCCESS;
    }

    public function executeDmpEdit($request)
    {
        $researcher = $this->currentResearcherOrRedirect();
        if (!$researcher) {
            return sfView::NONE;
        }
        $svc = $this->dmpService();
        $id = (int) $request->getParameter('id');

        if (!$id || !$svc->ownsDmp($id, (int) $researcher->id)) {
            $this->getUser()->setFlash('error', 'DMP not found');
            $this->redirect('research/dmps');

            return sfView::NONE;
        }

        if ($request->isMethod('post')) {
            $svc->update($id, $request->getParameterHolder()->getAll());
            $this->getUser()->setFlash('success', 'DMP saved');
            $this->redirect('research/dmpView?id=' . $id);

            return sfView::NONE;
        }

        $this->researcher = $researcher;
        $this->dmp = $svc->get($id);
        $this->svc = $svc;
        // Researcher's projects for the optional link dropdown.
        require_once $this->config('sf_plugins_dir') . '/ahgResearchPlugin/lib/Services/ProjectService.php';
        $this->projects = (new ProjectService())->getProjects((int) $researcher->id, []);

        return sfView::SUCCESS;
    }

    public function executeDmpView($request)
    {
        $researcher = $this->currentResearcherOrRedirect();
        if (!$researcher) {
            return sfView::NONE;
        }
        $svc = $this->dmpService();
        $id = (int) $request->getParameter('id');

        if (!$id || !$svc->ownsDmp($id, (int) $researcher->id)) {
            $this->getUser()->setFlash('error', 'DMP not found');
            $this->redirect('research/dmps');

            return sfView::NONE;
        }

        if ($request->isMethod('post')) {
            $action = $request->getParameter('form_action');
            if ('add_dataset' === $action) {
                $svc->addDataset($id, $request->getParameterHolder()->getAll());
                $this->getUser()->setFlash('success', 'Dataset added');
            } elseif ('delete_dataset' === $action) {
                $svc->deleteDataset((int) $request->getParameter('dataset_id'), $id);
                $this->getUser()->setFlash('success', 'Dataset removed');
            } elseif ('delete_dmp' === $action) {
                $svc->delete($id);
                $this->getUser()->setFlash('success', 'DMP deleted');
                $this->redirect('research/dmps');

                return sfView::NONE;
            }
            $this->redirect('research/dmpView?id=' . $id);

            return sfView::NONE;
        }

        $this->researcher = $researcher;
        $this->dmp = $svc->get($id);
        $this->datasets = $svc->datasets($id);
        $this->completeness = $svc->completeness($this->dmp);
        $this->svc = $svc;

        return sfView::SUCCESS;
    }

    public function executeDmpExport($request)
    {
        $researcher = $this->currentResearcherOrRedirect();
        if (!$researcher) {
            return sfView::NONE;
        }
        $svc = $this->dmpService();
        $id = (int) $request->getParameter('id');
        if (!$id || !$svc->ownsDmp($id, (int) $researcher->id)) {
            $this->forward404('DMP not found');
        }

        $dmp = $svc->get($id);
        $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $dmp->title)) ?: 'dmp';

        if ('json' === $request->getParameter('format')) {
            $payload = (array) $dmp;
            $payload['datasets'] = $svc->datasets($id);
            $body = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            $this->getResponse()->setContentType('application/json; charset=utf-8');
            $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="' . $slug . '.json"');

            return $this->renderText($body);
        }

        $body = $svc->exportMarkdown($id);
        $this->getResponse()->setContentType('text/markdown; charset=utf-8');
        $this->getResponse()->setHttpHeader('Content-Disposition', 'attachment; filename="' . $slug . '.md"');

        return $this->renderText($body);
    }

    /**
     * POST /research/experience-level - save the current researcher's research
     * mode (beginning/intermediate/advanced). Cloned from Heratio: the mode
     * curates the research sidebar (Beginning = essentials, Intermediate adds the
     * working tools, Advanced reveals everything). Returns JSON; the client
     * reloads so the server-rendered sidebar re-curates.
     */
    public function executeSaveExperienceLevel($request)
    {
        if (!$this->getUser()->isAuthenticated()) {
            return $this->renderJsonError('unauthenticated', 401);
        }

        $payload = json_decode((string) $request->getContent(), true) ?: [];
        $level = (string) ($payload['level'] ?? $request->getParameter('level', ''));
        if (!in_array($level, ['beginning', 'intermediate', 'advanced'], true)) {
            return $this->renderJsonError('invalid_level', 400);
        }

        $userId = $this->getUser()->getAttribute('user_id');
        $researcher = $this->service->getResearcherByUserId($userId);
        if (!$researcher) {
            return $this->renderJsonError('no_researcher', 404);
        }

        $this->service->updateResearcher((int) $researcher->id, ['experience_level' => $level]);

        return $this->renderJson(['ok' => true, 'level' => $level]);
    }

}
