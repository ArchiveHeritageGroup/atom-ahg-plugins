<?php

declare(strict_types=1);

namespace AhgDiscussion\Listeners;

use AhgDiscussion\Services\DiscussionService;
use AtomFramework\Views\RecordActionBar;

/**
 * The Discussion button on a description page, with the number of visible
 * posts. Shown only to users who may take part in that record's thread, so
 * guests never see it, nor researchers where an administrator has switched them off.
 */
class DiscussionButtonInjector
{
    public static function filter(\sfEvent $event, $content)
    {
        return RecordActionBar::render(
            $event,
            $content,
            'ahg-discussion-btn',
            static function (string $slug): string {
                $user = \sfContext::getInstance()->getUser();
                if (!$user->isAuthenticated()) {
                    return '';
                }
                $objectId = RecordActionBar::objectId($slug);
                $svc = new DiscussionService();
                $userId = (int) $user->getAttribute('user_id');
                if (!$objectId || !$svc->mayAccess($userId, $objectId)) {
                    return '';
                }
                $count = $svc->countVisible($objectId);
                $url = \url_for('@ahg_discussion_thread?slug='.$slug);
                $label = __('Discussion').($count ? ' ('.$count.')' : '');

                return '<a class="btn btn-sm btn-outline-secondary ahg-discussion-btn"'
                    .' href="'.htmlspecialchars($url, ENT_QUOTES).'">'
                    .'<i class="fas fa-comments me-1" aria-hidden="true"></i>'
                    .htmlspecialchars($label)
                    .'</a>';
            }
        );
    }
}
