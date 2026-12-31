# ahgDiscussionPlugin

Discussion threads on archival descriptions (#296). Each description has one
thread, reached from the **Discussion** button on the description page
(`/informationobject/SLUG/discussion`).

- **Who takes part:** staff (administrator, editor, contributor, translator)
  always; researchers (other signed-in users) only when an administrator
  switches it on at `/discussion/settings`. Off by default. Guests never see
  threads or the button.
- **Record access:** a thread is open only to users who may see the record:
  drafts are for staff, and classification, donor restriction, embargo, ICIP
  and ODRL rules apply as in search and export. Anyone else gets "not found".
- **Mentions:** `@username` notifies that user, but only if they may see the
  record and use threads. Anything else stays plain text.
- **Notifications:** mentioned users and earlier posters in the thread get an
  in-app notification (`/discussion/notifications`, with a count in the user
  menu) and, when email is switched on, an email through the core email
  service. The email names the record and links to it; the post text stays on
  the site.
- **Moderation:** editors and administrators can hide, show again or delete a
  post, with an optional reason. Every step is kept in `discussion_moderation`;
  a deleted post leaves a "deleted by a moderator" marker.

Tables: `discussion_post`, `discussion_notification`, `discussion_moderation`
(`database/install.sql`).

Check without a database: `php ahgDiscussionPlugin/tests/discussion-check.php`
