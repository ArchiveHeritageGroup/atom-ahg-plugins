<?php

/**
 * ahgDiscussionPlugin configuration (#296): discussion threads on descriptions.
 */
class ahgDiscussionPluginConfiguration extends sfPluginConfiguration
{
    public static $summary = 'Discussion threads on archival descriptions, with mentions, notifications and moderation';
    public static $version = '1.0.0';

    public function initialize()
    {
        require_once __DIR__.'/../lib/Services/DiscussionService.php';
        require_once __DIR__.'/../lib/Listeners/DiscussionButtonInjector.php';

        if (class_exists('AhgNav')) {
            AhgNav::register('user', 'discussion_notifications', [
                'route' => '@ahg_discussion_notifications',
                'label' => 'My discussion notifications',
                'icon' => 'fas fa-comments',
                'weight' => 40,
                // The plugin's own rule, and its own query for the badge.
                'visible' => static function ($user): bool {
                    $id = $user ? (int) $user->getAttribute('user_id') : 0;

                    return $id && (new \AhgDiscussion\Services\DiscussionService())->mayUse($id);
                },
                'badge' => static function (): ?int {
                    $id = (int) sfContext::getInstance()->getUser()->getAttribute('user_id');
                    $n = $id ? (new \AhgDiscussion\Services\DiscussionService())->unreadCount($id) : 0;

                    return $n ?: null;
                },
            ]);
            AhgNav::register('admin', 'discussion_settings', [
                'route' => '@ahg_discussion_settings',
                'label' => 'Discussion settings',
                'credentials' => ['administrator'],
                'weight' => 90,
            ]);
        }

        $this->dispatcher->connect('response.filter_content', ['\AhgDiscussion\Listeners\DiscussionButtonInjector', 'filter']);

        $enabledModules = sfConfig::get('sf_enabled_modules', []);
        $enabledModules[] = 'discussion';
        sfConfig::set('sf_enabled_modules', $enabledModules);
    }
}
