<?php
use AhgDiscussion\Services\DiscussionService;

$record = $sf_data->getRaw('record');
$posts = $sf_data->getRaw('posts');
$resolved = $sf_data->getRaw('resolved');
$csrf = htmlspecialchars(class_exists('\AtomFramework\Services\CsrfService') ? \AtomFramework\Services\CsrfService::generateToken() : '', ENT_QUOTES);
$recordTitle = htmlspecialchars((string) ($record->title ?: ($record->identifier ?: $record->slug)), ENT_QUOTES);
?>
<h1><?php echo __('Discussion') ?></h1>

<nav aria-label="breadcrumb">
  <ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="<?php echo url_for(['module' => 'informationobject', 'slug' => $record->slug]) ?>"><?php echo $recordTitle ?></a></li>
    <li class="breadcrumb-item active" aria-current="page"><?php echo __('Discussion') ?></li>
  </ol>
</nav>

<?php if ($sf_user->hasFlash('error')): ?>
  <div class="alert alert-danger" role="alert"><?php echo $sf_user->getFlash('error') ?></div>
<?php endif; ?>

<p class="text-muted small"><?php echo __('Kept with this description and visible only to signed-in colleagues who may see it. Type @username to mention someone; they will be notified.') ?></p>

<?php if (!$posts): ?>
  <p><?php echo __('No posts yet. Start the discussion below.') ?></p>
<?php endif; ?>

<ol class="list-unstyled discussion-posts">
  <?php foreach ($posts as $post): ?>
    <li id="post-<?php echo (int) $post->id ?>" class="card mb-2<?php echo 'visible' !== $post->status ? ' border-warning' : '' ?>">
      <div class="card-body">
        <p class="card-subtitle mb-2 small text-muted">
          <strong><?php echo htmlspecialchars((string) ($post->username ?? __('Former user')), ENT_QUOTES) ?></strong>
          - <time datetime="<?php echo htmlspecialchars((string) $post->created_at, ENT_QUOTES) ?>"><?php echo htmlspecialchars((string) $post->created_at, ENT_QUOTES) ?></time>
          <?php if ('hidden' === $post->status): ?><span class="badge bg-warning text-dark"><?php echo __('Hidden by a moderator') ?></span><?php endif; ?>
        </p>
        <?php if ('deleted' === $post->status): ?>
          <p class="fst-italic text-muted mb-0"><?php echo __('This post was deleted by a moderator.') ?></p>
        <?php elseif ('hidden' === $post->status && !$isModerator): ?>
          <p class="fst-italic text-muted mb-0"><?php echo __('This post was hidden by a moderator.') ?></p>
        <?php else: ?>
          <div class="mb-0"><?php echo DiscussionService::renderBody((string) $post->body, $resolved) ?></div>
        <?php endif; ?>

        <?php if ($isModerator && 'deleted' !== $post->status): ?>
          <form method="post" action="<?php echo url_for('@ahg_discussion_moderate') ?>" class="row g-2 align-items-end mt-2">
            <input type="hidden" name="_ahg_csrf_token" value="<?php echo $csrf ?>">
            <input type="hidden" name="post_id" value="<?php echo (int) $post->id ?>">
            <div class="col-auto">
              <label class="form-label small" for="reason-<?php echo (int) $post->id ?>"><?php echo __('Reason (recorded)') ?></label>
              <input type="text" class="form-control form-control-sm" name="reason" id="reason-<?php echo (int) $post->id ?>" maxlength="500">
            </div>
            <div class="col-auto">
              <?php if ('hidden' === $post->status): ?>
                <button type="submit" name="moderation" value="unhide" class="btn btn-sm btn-outline-secondary"><?php echo __('Show again') ?></button>
              <?php else: ?>
                <button type="submit" name="moderation" value="hide" class="btn btn-sm btn-outline-secondary"><?php echo __('Hide') ?></button>
              <?php endif; ?>
              <button type="submit" name="moderation" value="delete" class="btn btn-sm btn-outline-danger"><?php echo __('Delete') ?></button>
            </div>
          </form>
        <?php endif; ?>
      </div>
    </li>
  <?php endforeach; ?>
</ol>

<form method="post" action="<?php echo url_for('@ahg_discussion_thread?slug='.$record->slug) ?>" class="mt-4">
  <input type="hidden" name="_ahg_csrf_token" value="<?php echo $csrf ?>">
  <div class="mb-3">
    <label for="discussion-body" class="form-label"><?php echo __('Your post') ?></label>
    <textarea class="form-control" id="discussion-body" name="body" rows="4" maxlength="<?php echo DiscussionService::MAX_BODY ?>" required aria-describedby="discussion-body-help"></textarea>
    <div id="discussion-body-help" class="form-text"><?php echo __('Plain text. Mention a colleague with @username.') ?></div>
  </div>
  <button type="submit" class="btn btn-primary"><?php echo __('Post') ?></button>
  <a href="<?php echo url_for('@ahg_discussion_notifications') ?>" class="btn btn-link"><?php echo __('My discussion notifications') ?></a>
</form>
