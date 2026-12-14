<?php
/**
 * Admin/Approver notification bar - shows pending items requiring action
 */
$isAdmin = $sf_user->isAdministrator();
$userId = $sf_user->getUserID();
$isAuthenticated = $sf_user->isAuthenticated();

// Check if user is an approver
$isApprover = false;
if ($isAuthenticated && !$isAdmin) {
    try {
        $isApprover = \AtomExtensions\Services\AccessRequestService::isApprover($userId);
    } catch (Exception $e) {
        \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
        // Service may not exist
    }
}

// Check if Spectrum plugin is available
$routing = sfContext::getInstance()->getRouting();
$hasSpectrum = $routing->hasRouteName('spectrum_my_tasks');

// Get Spectrum task count for any authenticated user (exclude final states)
$spectrumTaskCount = 0;
if ($isAuthenticated && $hasSpectrum) {
    try {
        // Judged per procedure against the workflow config - a flat union of every
        // procedure's final states would hide open tasks, since 'approved' ends a
        // valuation but sits mid-flow in an acquisition.
        $spectrumTaskCount = ahgSpectrumWorkflowService::countOpenTasksForUser($userId);
    } catch (Exception $e) {
        \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
        // Plugin or table may not be present.
    }
}

// Only show to admin, approvers, or users with spectrum tasks
if (!$isAdmin && !$isApprover && $spectrumTaskCount === 0) {
    return;
}

$notifications = [];

try {
    // Check for pending bookings (admin only for now)
    if ($isAdmin) {
        $pendingBookings = (int) \Illuminate\Database\Capsule\Manager::table('research_booking')
            ->where('status', 'pending')
            ->count();
        if ($pendingBookings > 0) {
            $notifications[] = [
                'type' => 'warning',
                'icon' => 'fa-calendar-check',
                'text' => sprintf(__('%d booking request(s) awaiting confirmation'), $pendingBookings),
                'url' => url_for(['module' => 'research', 'action' => 'bookings']),
                'action' => __('Review')
            ];
        }

        // Check for pending researchers (admin only)
        $pendingResearchers = (int) \Illuminate\Database\Capsule\Manager::table('research_researcher')
            ->where('status', 'pending')
            ->count();
        if ($pendingResearchers > 0) {
            $notifications[] = [
                'type' => 'info',
                'icon' => 'fa-user-clock',
                'text' => sprintf(__('%d researcher registration(s) awaiting approval'), $pendingResearchers),
                'url' => url_for(['module' => 'research', 'action' => 'researchers']),
                'action' => __('Review')
            ];
        }
    }

    // Check for pending access requests (admin and approvers)
    if ($isAdmin || $isApprover) {
        $pendingAccess = (int) \Illuminate\Database\Capsule\Manager::table('access_request')
            ->where('status', 'pending')
            ->count();
        if ($pendingAccess > 0) {
            $notifications[] = [
                'type' => 'secondary',
                'icon' => 'fa-shield-alt',
                'text' => sprintf(__('%d access request(s) awaiting approval'), $pendingAccess),
                'url' => url_for(['module' => 'accessRequest', 'action' => 'pending']),
                'action' => __('Review')
            ];
        }
    }
    // Requests to publish still pending (administrators only, like the list itself)
    if ($isAdmin && $routing->hasRouteName('requesttopublish_browse')) {
        try {
            $pendingPublish = (int) \Illuminate\Database\Capsule\Manager::table('request_to_publish_i18n')
                ->where('status_id', 220)
                ->distinct()->count('id');
            if ($pendingPublish > 0) {
                $notifications[] = [
                    'type' => 'warning',
                    'icon' => 'fa-paper-plane',
                    'text' => sprintf(__('%d request(s) to publish awaiting review'), $pendingPublish),
                    'url' => url_for(['module' => 'requestToPublish', 'action' => 'browse', 'filter' => 'pending']),
                    'action' => __('Review')
                ];
            }
        } catch (Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // Table may not exist
        }
    }
    // Feedback nobody has dealt with yet (counted like the Pending list it opens)
    if ($isAdmin && $routing->hasRouteName('ahg_feedback_browse')) {
        try {
            $pendingFeedback = (int) \Illuminate\Database\Capsule\Manager::table('feedback_i18n')
                ->where('culture', $sf_user->getCulture())
                ->where('status', 'pending')
                ->count();
            if ($pendingFeedback > 0) {
                $notifications[] = [
                    'type' => 'info',
                    'icon' => 'fa-comments',
                    'text' => sprintf(__('%d feedback message(s) awaiting action'), $pendingFeedback),
                    'url' => url_for(['module' => 'feedback', 'action' => 'browse', 'filter' => 'pending']),
                    'action' => __('Review')
                ];
            }
        } catch (Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // Table may not exist
        }
    }
    // Check for account registration requests needing review (admin only)
    if ($isAdmin) {
        try {
            $pendingRegistrations = (int) \Illuminate\Database\Capsule\Manager::table('ahg_registration_request')
                ->whereIn('status', ['pending', 'verified'])
                ->count();
            if ($pendingRegistrations > 0) {
                $notifications[] = [
                    'type' => 'info',
                    'icon' => 'fa-user-plus',
                    'text' => sprintf(__('%d account registration request(s) awaiting review'), $pendingRegistrations),
                    'url' => url_for(['module' => 'userRegistration', 'action' => 'pending']),
                    'action' => __('Review')
                ];
            }
        } catch (Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // Table may not exist
        }
    }

    // Check for open (unresolved) error log entries (admin only).
    //
    // Suppressible via `hide_error_notifications`. A red "N open system
    // error(s)" banner is right for an operator and wrong in front of an
    // audience, and the demand to hide it arrives at the worst possible moment
    // - minutes before someone presents the site.
    //
    // It hides the BANNER ONLY. Errors are still recorded and still readable at
    // Admin > AHG Settings > Error Log, because the alternative people reach for
    // otherwise is clearing the log, which destroys the evidence to remove the
    // symptom.
    $hideSystemErrors = false;
    try {
        // The settings form writes the STRING "true"; SQL or a script would
        // write "1". (int) "true" is 0, so a numeric cast would read a ticked
        // box as off - the setting would save cleanly and do nothing.
        $raw = \Illuminate\Database\Capsule\Manager::table('ahg_settings')
            ->where('setting_key', 'hide_error_notifications')
            ->value('setting_value');
        $hideSystemErrors = in_array(strtolower(trim((string) $raw)), ['1', 'true', 'yes', 'on'], true);
    } catch (Exception $e) {
        \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
        // Settings table absent on an older install - show the banner.
    }

    if ($isAdmin && !$hideSystemErrors) {
        try {
            $openErrors = (int) \Illuminate\Database\Capsule\Manager::table('ahg_error_log')
                ->whereNull('resolved_at')
                ->count();
            if ($openErrors > 0) {
                $notifications[] = [
                    'type' => 'danger',
                    'icon' => 'fa-exclamation-triangle',
                    'text' => sprintf(__('%d open system error(s)'), $openErrors),
                    'url' => url_for(['module' => 'ahgSettings', 'action' => 'errorLog']),
                    'action' => __('View Errors')
                ];
            }
        } catch (Exception $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            // Table may not exist
        }
    }
} catch (Exception $e) {
    \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
    // Tables may not exist - silently fail
}

// Add Spectrum task notifications for any authenticated user
if ($spectrumTaskCount > 0) {
    $notifications[] = [
        'type' => 'primary',
        'icon' => 'fa-clipboard-list',
        'text' => sprintf(__('You have %d task(s) assigned to you'), $spectrumTaskCount),
        'url' => AhgNav::safeUrl('@spectrum_my_tasks', '#'),
        'action' => __('View Tasks')
    ];
}

if (empty($notifications)) {
    return;
}
?>
<div class="ahg-admin-notifications">
  <?php foreach ($notifications as $n): ?>
  <div class="alert alert-<?php echo $n['type']; ?> alert-dismissible fade show d-flex align-items-center justify-content-center py-2 mb-0 rounded-0 border-0" role="alert">
    <div class="container-xxl d-flex align-items-center">
      <i class="fas <?php echo $n['icon']; ?> me-2"></i>
      <span class="flex-grow-1"><?php echo $n['text']; ?></span>
      <a href="<?php echo $n['url']; ?>" class="btn btn-sm btn-light ms-2">
        <?php echo $n['action']; ?>
      </a>
      <button type="button" class="btn-close ms-2" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
  </div>
  <?php endforeach; ?>
</div>
