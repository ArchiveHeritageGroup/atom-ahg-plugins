<?php

/**
 * Discussion threads on archival descriptions (#296).
 *
 * @package    ahgDiscussionPlugin
 * @author     The Archive and Heritage Group (Pty) Ltd
 */

use AhgDiscussion\Services\DiscussionService;
use AtomFramework\Http\Controllers\AhgController;

class discussionActions extends AhgController
{
    protected function service(): DiscussionService
    {
        require_once dirname(__DIR__, 3).'/lib/Services/DiscussionService.php';

        return new DiscussionService();
    }

    protected function userId(): ?int
    {
        $id = $this->getUser()->getAttribute('user_id');

        return $id ? (int) $id : null;
    }

    /**
     * GET: the thread of a description. POST: add a post to it.
     * Anyone who may not take part gets a 404, so a thread never reveals that a
     * hidden record exists.
     */
    public function executeThread($request)
    {
        $svc = $this->service();
        $this->record = $svc->recordBySlug((string) $request->getParameter('slug'));
        $userId = $this->userId();
        if (!$this->record || !$svc->mayAccess($userId, (int) $this->record->id)) {
            $this->forward404();
        }
        $objectId = (int) $this->record->id;

        if ($request->isMethod('post')) {
            try {
                $postId = $svc->addPost($objectId, $userId, (string) $request->getParameter('body'));
                $this->redirect($this->getController()->genUrl('@ahg_discussion_thread?slug='.$this->record->slug).'#post-'.$postId);
            } catch (\InvalidArgumentException $e) {
                $this->getUser()->setFlash('error', $this->getContext()->getI18N()->__('Write something before posting.'));
            }
        }

        $this->isModerator = $svc->mayModerate($userId);
        $this->posts = $svc->posts($objectId, $this->isModerator);

        // Mark which @names in each post are real, permitted users.
        $names = [];
        foreach ($this->posts as $post) {
            $names = array_merge($names, DiscussionService::parseMentions((string) $post->body));
        }
        $this->resolved = array_keys($svc->resolveMentions(array_values(array_unique($names)), $objectId));
    }

    /**
     * POST: hide, unhide or delete a post. Editors and administrators only.
     */
    public function executeModerate($request)
    {
        if (!$request->isMethod('post')) {
            $this->forward404();
        }
        $svc = $this->service();
        $userId = $this->userId();
        $postId = (int) $request->getParameter('post_id');
        $post = \Illuminate\Database\Capsule\Manager::table('discussion_post')->where('id', $postId)->first(['object_id']);
        if (!$post || !$svc->mayModerate($userId) || !$svc->mayAccess($userId, (int) $post->object_id)) {
            $this->forward404();
        }
        $svc->moderate($postId, (string) $request->getParameter('moderation'), $userId, (string) $request->getParameter('reason'));

        $slug = \Illuminate\Database\Capsule\Manager::table('slug')->where('object_id', $post->object_id)->value('slug');
        $this->redirect($this->getController()->genUrl('@ahg_discussion_thread?slug='.$slug).'#post-'.$postId);
    }

    /**
     * The signed-in user's mentions and replies. Opening the page marks them read.
     */
    public function executeNotifications($request)
    {
        $svc = $this->service();
        $userId = $this->userId();
        if (!$svc->mayUse($userId)) {
            $this->forward404();
        }
        $this->notifications = $svc->notificationsFor($userId);
        $svc->markAllRead($userId);
    }

    /**
     * Administrator settings: researchers on or off, email on or off.
     */
    public function executeSettings($request)
    {
        if (!$this->getUser()->isAdministrator()) {
            $this->forward404();
        }
        $keys = ['discussion_researchers_enabled', 'discussion_email_notifications'];
        if ($request->isMethod('post')) {
            foreach ($keys as $key) {
                \AtomExtensions\Services\AhgSettingsService::set($key, $request->getParameter($key) ? '1' : '0', 'discussion');
            }
            $this->getUser()->setFlash('notice', $this->getContext()->getI18N()->__('Discussion settings saved.'));
            $this->redirect('@ahg_discussion_settings');
        }
        $this->values = [];
        foreach ($keys as $key) {
            $value = \Illuminate\Database\Capsule\Manager::table('ahg_settings')->where('setting_key', $key)->value('setting_value');
            // Same defaults as DiscussionService: researchers off, email on.
            $this->values[$key] = null === $value ? 'discussion_email_notifications' === $key : '1' === (string) $value;
        }
    }
}
