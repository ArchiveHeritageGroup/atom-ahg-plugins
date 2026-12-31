<?php

/**
 * DiscussionService - threads on archival descriptions (#296).
 *
 * Who may take part:
 *   - guests: never;
 *   - staff (administrator, editor, contributor, translator): always;
 *   - researchers (any other signed-in user): only while the setting
 *     discussion_researchers_enabled is on (on by default).
 * Everyone must also be able to see the record itself: published (drafts are
 * for staff only) and not hidden from them by classification, donor
 * restriction, embargo, ICIP or ODRL (SearchAccessFilterService, the same filter
 * search and export use). Mentions resolve only to users who pass both tests,
 * and notifications go only to them.
 *
 * Moderation (hide, unhide, delete) is for editors and administrators, and every
 * step is written to discussion_moderation.
 *
 * @package    ahgDiscussionPlugin
 * @author     The Archive and Heritage Group (Pty) Ltd
 */

namespace AhgDiscussion\Services;

use Illuminate\Database\Capsule\Manager as DB;

class DiscussionService
{
    public const ADMINISTRATOR = 100;
    public const EDITOR = 101;
    public const CONTRIBUTOR = 102;
    public const TRANSLATOR = 103;

    public const PUBLISHED = 160;
    public const MAX_BODY = 10000;

    // ---------------------------------------------------------------- rules
    // Free of the database so tests/discussion-check.php can prove them.

    /**
     * @param int[] $groupIds acl_user_group ids of the user
     *
     * @return string admin, staff or researcher
     */
    public static function roleFromGroups(array $groupIds): string
    {
        $groupIds = array_map('intval', $groupIds);
        if (in_array(self::ADMINISTRATOR, $groupIds, true)) {
            return 'admin';
        }
        if (array_intersect([self::EDITOR, self::CONTRIBUTOR, self::TRANSLATOR], $groupIds)) {
            return 'staff';
        }

        return 'researcher';
    }

    public static function roleMayUse(?string $role, bool $researchersEnabled): bool
    {
        return in_array($role, ['admin', 'staff'], true) || ('researcher' === $role && $researchersEnabled);
    }

    /**
     * @param int[] $groupIds
     */
    public static function groupsMayModerate(array $groupIds): bool
    {
        return (bool) array_intersect([self::ADMINISTRATOR, self::EDITOR], array_map('intval', $groupIds));
    }

    public static function roleMaySeeRecord(string $role, ?int $statusId, bool $restricted): bool
    {
        if ('admin' === $role) {
            return true;
        }
        if ($restricted) {
            return false;
        }

        return 'staff' === $role || self::PUBLISHED === $statusId;
    }

    /**
     * Usernames named as @username, in order, without duplicates. An address
     * such as name@example.org is not a mention.
     *
     * @return string[]
     */
    public static function parseMentions(string $body): array
    {
        preg_match_all('/(?<![\w@.])@([A-Za-z0-9][A-Za-z0-9._-]{0,254})/u', $body, $m);
        $names = [];
        foreach ($m[1] as $name) {
            $name = rtrim($name, '.-_');
            if ('' !== $name && !in_array(strtolower($name), array_map('strtolower', $names), true)) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * Post text as safe HTML: escaped, line breaks kept, resolved mentions marked.
     *
     * @param string[] $resolved usernames that resolved to a user
     */
    public static function renderBody(string $body, array $resolved = []): string
    {
        $html = nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8'));
        foreach ($resolved as $name) {
            $safe = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
            $html = preg_replace('/(?<![\w@.])@'.preg_quote($safe, '/').'(?![\w])/u', '<strong class="discussion-mention">@'.$safe.'</strong>', $html);
        }

        return $html;
    }

    // ---------------------------------------------------------------- access

    /** @var array<int, string|null> */
    protected $roles = [];

    /** @var array<int, int[]> */
    protected $groups = [];

    public function researchersEnabled(): bool
    {
        // On unless an administrator has switched it off.
        return '0' !== (string) (DB::table('ahg_settings')->where('setting_key', 'discussion_researchers_enabled')->value('setting_value') ?? '1');
    }

    /**
     * @return int[]
     */
    protected function groupsOf(int $userId): array
    {
        return $this->groups[$userId] ??= array_map('intval', DB::table('acl_user_group')->where('user_id', $userId)->pluck('group_id')->all());
    }

    /**
     * The user's role, or null for an unknown or inactive account.
     */
    public function roleOf(?int $userId): ?string
    {
        if (!$userId) {
            return null;
        }
        if (!array_key_exists($userId, $this->roles)) {
            $active = DB::table('user')->where('id', $userId)->value('active');
            $this->roles[$userId] = $active ? self::roleFromGroups($this->groupsOf($userId)) : null;
        }

        return $this->roles[$userId];
    }

    public function mayUse(?int $userId): bool
    {
        return self::roleMayUse($this->roleOf($userId), $this->researchersEnabled());
    }

    public function mayModerate(?int $userId): bool
    {
        return $userId && null !== $this->roleOf($userId) && self::groupsMayModerate($this->groupsOf($userId));
    }

    /**
     * May this user take part in the thread of this record?
     */
    public function mayAccess(?int $userId, int $objectId): bool
    {
        if (!$this->mayUse($userId) || $objectId <= 1) {
            return false;
        }
        $status = DB::table('status')->where('object_id', $objectId)->where('type_id', 158)->value('status_id');
        $restricted = 'admin' !== $this->roleOf($userId)
            && \AtomExtensions\Services\Search\SearchAccessFilterService::getInstance()->isRestricted($objectId, $userId);

        return self::roleMaySeeRecord($this->roleOf($userId), null === $status ? null : (int) $status, $restricted);
    }

    // ---------------------------------------------------------------- reading

    public function recordBySlug(string $slug): ?object
    {
        return DB::table('slug as s')
            ->join('information_object as io', 'io.id', '=', 's.object_id')
            ->leftJoin('information_object_i18n as i', function ($j) {
                $j->on('i.id', '=', 'io.id')->where('i.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->where('s.slug', $slug)
            ->first(['io.id', 'io.identifier', 's.slug', 'i.title']);
    }

    /**
     * Posts of a record's thread. Moderators also see hidden posts; deleted
     * posts are shown to nobody, only their place in the record.
     */
    public function posts(int $objectId, bool $moderator): array
    {
        $rows = DB::table('discussion_post as p')
            ->leftJoin('user as u', 'u.id', '=', 'p.user_id')
            ->where('p.object_id', $objectId)
            ->orderBy('p.created_at')->orderBy('p.id')
            ->get(['p.*', 'u.username'])->all();

        $out = [];
        foreach ($rows as $row) {
            if ('deleted' === $row->status || ('hidden' === $row->status && !$moderator)) {
                $row->body = '';
            }
            $out[] = $row;
        }

        return $out;
    }

    public function countVisible(int $objectId): int
    {
        return (int) DB::table('discussion_post')->where('object_id', $objectId)->where('status', 'visible')->count();
    }

    /**
     * Usernames in $names that are users allowed into this record's thread.
     *
     * @param string[] $names
     *
     * @return array<string, int> username => user id
     */
    public function resolveMentions(array $names, int $objectId): array
    {
        if (!$names) {
            return [];
        }
        $resolved = [];
        foreach (DB::table('user')->whereIn('username', $names)->where('active', 1)->get(['id', 'username']) as $user) {
            if ($this->mayAccess((int) $user->id, $objectId)) {
                $resolved[$user->username] = (int) $user->id;
            }
        }

        return $resolved;
    }

    // ---------------------------------------------------------------- writing

    /**
     * Add a post and its notifications. Returns the post id.
     * The caller has already checked mayAccess for the author.
     */
    public function addPost(int $objectId, int $userId, string $body): int
    {
        $body = trim($body);
        if ('' === $body) {
            throw new \InvalidArgumentException('empty');
        }
        $body = mb_substr($body, 0, self::MAX_BODY);

        $postId = (int) DB::table('discussion_post')->insertGetId([
            'object_id' => $objectId,
            'user_id' => $userId,
            'body' => $body,
            'status' => 'visible',
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        // Mentioned users first, then everyone who posted before; never the author.
        $notify = [];
        foreach ($this->resolveMentions(self::parseMentions($body), $objectId) as $id) {
            $notify[$id] = 'mention';
        }
        $earlier = DB::table('discussion_post')->where('object_id', $objectId)->where('id', '<', $postId)
            ->where('status', '!=', 'deleted')->distinct()->pluck('user_id')->all();
        foreach ($earlier as $id) {
            $id = (int) $id;
            if (!isset($notify[$id]) && $this->mayAccess($id, $objectId)) {
                $notify[$id] = 'reply';
            }
        }
        unset($notify[$userId]);

        foreach ($notify as $id => $reason) {
            DB::table('discussion_notification')->insertOrIgnore([
                'user_id' => $id,
                'post_id' => $postId,
                'reason' => $reason,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
        if ($notify) {
            $this->email($postId, $objectId, $userId, $notify);
        }

        return $postId;
    }

    /**
     * hide, unhide or delete a post, recorded. The caller has checked mayModerate.
     */
    public function moderate(int $postId, string $action, int $moderatorId, string $reason = ''): bool
    {
        $status = ['hide' => 'hidden', 'unhide' => 'visible', 'delete' => 'deleted'][$action] ?? null;
        $post = DB::table('discussion_post')->where('id', $postId)->first();
        if (!$status || !$post || 'deleted' === $post->status) {
            return false;
        }
        $now = date('Y-m-d H:i:s');
        DB::table('discussion_post')->where('id', $postId)->update(['status' => $status, 'moderated_by' => $moderatorId, 'moderated_at' => $now]);
        DB::table('discussion_moderation')->insert([
            'post_id' => $postId,
            'action' => $action,
            'reason' => '' === trim($reason) ? null : mb_substr(trim($reason), 0, 500),
            'moderator_id' => $moderatorId,
            'created_at' => $now,
        ]);

        return true;
    }

    // ---------------------------------------------------------------- notifications

    /**
     * The user's notifications, newest first, limited to records they may still
     * see and posts still visible.
     */
    public function notificationsFor(int $userId, int $limit = 100): array
    {
        $rows = DB::table('discussion_notification as n')
            ->join('discussion_post as p', 'p.id', '=', 'n.post_id')
            ->join('slug as s', 's.object_id', '=', 'p.object_id')
            ->leftJoin('user as u', 'u.id', '=', 'p.user_id')
            ->leftJoin('information_object_i18n as i', function ($j) {
                $j->on('i.id', '=', 'p.object_id')->where('i.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->where('n.user_id', $userId)
            ->where('p.status', 'visible')
            ->orderByDesc('n.id')
            ->limit($limit)
            ->get(['n.id', 'n.reason', 'n.read_at', 'n.created_at', 'p.object_id', 's.slug', 'i.title', 'u.username'])->all();

        return array_values(array_filter($rows, function ($row) use ($userId) {
            return $this->mayAccess($userId, (int) $row->object_id);
        }));
    }

    public function unreadCount(int $userId): int
    {
        return (int) DB::table('discussion_notification')->where('user_id', $userId)->whereNull('read_at')->count();
    }

    public function markAllRead(int $userId): void
    {
        DB::table('discussion_notification')->where('user_id', $userId)->whereNull('read_at')->update(['read_at' => date('Y-m-d H:i:s')]);
    }

    /**
     * Email through the core email service, after the page has gone out. The
     * email names the record and links to the thread; the post text stays on the
     * site, behind the same checks as the page.
     *
     * @param array<int, string> $notify user id => reason
     */
    protected function email(int $postId, int $objectId, int $authorId, array $notify): void
    {
        try {
            if (!class_exists('\AhgCore\Services\EmailService') || !\AhgCore\Services\EmailService::isEnabled()
                || '0' === (string) DB::table('ahg_settings')->where('setting_key', 'discussion_email_notifications')->value('setting_value')) {
                return;
            }
            $record = DB::table('information_object as io')->join('slug as s', 's.object_id', '=', 'io.id')
                ->leftJoin('information_object_i18n as i', function ($j) {
                    $j->on('i.id', '=', 'io.id')->where('i.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
                })
                ->where('io.id', $objectId)->first(['io.identifier', 's.slug', 'i.title']);
            if (!$record) {
                return;
            }
            // Where site names are restricted a title can hold one, and an email cannot be masked.
            $restricted = '1' === (string) DB::table('ahg_settings')->where('setting_key', 'site_names_restricted')->value('setting_value');
            $about = implode(' - ', array_filter([$record->identifier, $restricted ? null : $record->title])) ?: 'Record '.$objectId;
            $author = (string) DB::table('user')->where('id', $authorId)->value('username');
            $link = rtrim((string) \sfConfig::get('app_siteBaseUrl', ''), '/').'/index.php/informationobject/'.$record->slug.'/discussion#post-'.$postId;
            $site = (string) \sfConfig::get('app_siteTitle', '');

            $messages = [];
            foreach (DB::table('user')->whereIn('id', array_keys($notify))->where('active', 1)->get(['id', 'email']) as $user) {
                if (!filter_var((string) $user->email, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                $what = 'mention' === $notify[(int) $user->id] ? $author.' mentioned you in the discussion on' : $author.' posted in a discussion you took part in, on';
                $messages[(int) $user->id] = [$user->email, 'Discussion - '.$about, $what."\n".$about."\n\nRead it at:\n".$link."\n\n".$site];
            }

            register_shutdown_function(static function () use ($messages, $postId) {
                if (function_exists('fastcgi_finish_request')) {
                    session_write_close();
                    fastcgi_finish_request();
                }
                foreach ($messages as $userId => [$to, $subject, $body]) {
                    if (\AhgCore\Services\EmailService::send($to, $subject, $body, ['log_as' => 'Discussion notification'])) {
                        DB::table('discussion_notification')->where('user_id', $userId)->where('post_id', $postId)->update(['emailed' => 1]);
                    }
                }
            });
        } catch (\Throwable $e) {
            error_log('DiscussionService email: '.$e->getMessage());
        }
    }
}
