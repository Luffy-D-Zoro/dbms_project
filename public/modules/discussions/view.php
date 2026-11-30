<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../services/discussions.php';
$viewer = require_login();
$data = accessible_discussion(input_id($_GET, 'id'), $viewer['user_id']);
$discussion = $data['discussion'];
$repo = $data['repository'];
$discussionId = $discussion['discussion_id'];

$canPost = can_participate($viewer, $repo);
$canReply = $canPost && !$discussion['is_locked'];
$canModerate = can_moderate($viewer, $repo);
$watching = is_watching($viewer['user_id'], 'DISCUSSION', $discussionId);

$comments = db_all(
    'SELECT c.comment_id, c.parent_comment_id, c.body, c.created_at, u.username
     FROM comments c JOIN users u ON u.user_id = c.author_id
     WHERE c.discussion_id = ? ORDER BY c.created_at, c.comment_id',
    [$discussionId]
);
// Build the reply tree from parent_comment_id (self-referencing foreign key).
// A comment whose parent is missing from this thread is shown at the top level.
$ids = array_column($comments, 'comment_id');
$children = [];
foreach ($comments as $comment) {
    $parent = in_array($comment['parent_comment_id'], $ids, true) ? $comment['parent_comment_id'] : 0;
    $children[$parent][] = $comment;
}

function render_thread(array $children, int $parentId, bool $canReply, int $discussionId): void
{
    if (empty($children[$parentId])) {
        return;
    }
    echo '<ul class="thread">';
    foreach ($children[$parentId] as $comment) {
        $id = $comment['comment_id'];
        echo '<li id="comment-' . e($id) . '"><p class="comment-meta"><strong>' . e($comment['username']) . '</strong> · '
            . e($comment['created_at']) . ' UTC · #' . e($id) . '</p>';
        echo '<div class="issue-body">' . e($comment['body']) . '</div>';
        if ($canReply) {
            echo '<details><summary>Reply</summary><form method="post" action="comment.php" class="fields">'
                . csrf_field()
                . '<input type="hidden" name="discussion_id" value="' . e($discussionId) . '">'
                . '<input type="hidden" name="parent_comment_id" value="' . e($id) . '">'
                . '<label>Reply to #' . e($id) . ' <textarea name="body" rows="3" maxlength="' . DISCUSSION_BODY_MAX . '" required></textarea></label>'
                . '<button>Post reply</button></form></details>';
        }
        render_thread($children, $id, $canReply, $discussionId);
        echo '</li>';
    }
    echo '</ul>';
}

page_header($discussion['title'], $viewer);
?>
<p>Repository <a href="/modules/discussions/?repo=<?= e($repo['repo_id']) ?>"><?= e($repo['name']) ?></a>
    · <?= e(DISCUSSION_CATEGORIES[$discussion['category']] ?? $discussion['category']) ?>
    · Started by <strong><?= e($discussion['username']) ?></strong> on <?= e($discussion['created_at']) ?> UTC</p>
<?php if ($discussion['is_locked']): ?>
    <p class="notice">This discussion is locked. New comments are not allowed.</p>
<?php endif; ?>
<div class="issue-body"><?= e($discussion['body']) ?></div>

<?php if ($canPost): ?>
    <form method="post" action="watch.php" class="inline-form">
        <?= csrf_field() ?>
        <input type="hidden" name="target_type" value="DISCUSSION">
        <input type="hidden" name="target_id" value="<?= e($discussionId) ?>">
        <input type="hidden" name="watch" value="<?= $watching ? '0' : '1' ?>">
        <button><?= $watching ? 'Stop watching' : 'Watch' ?></button>
    </form>
<?php endif; ?>
<?php if ($canModerate): ?>
    <form method="post" action="lock.php" class="inline-form">
        <?= csrf_field() ?>
        <input type="hidden" name="discussion_id" value="<?= e($discussionId) ?>">
        <input type="hidden" name="locked" value="<?= $discussion['is_locked'] ? '0' : '1' ?>">
        <button><?= $discussion['is_locked'] ? 'Unlock discussion' : 'Lock discussion' ?></button>
    </form>
<?php endif; ?>

<h2>Comments (<?= e(count($comments)) ?>)</h2>
<?php if (!$comments): ?><p>No comments yet.</p><?php endif; ?>
<?php render_thread($children, 0, $canReply, $discussionId); ?>

<?php if ($canReply): ?>
    <h2>Add a comment</h2>
    <form method="post" action="comment.php" class="fields">
        <?= csrf_field() ?>
        <input type="hidden" name="discussion_id" value="<?= e($discussionId) ?>">
        <label>Comment <textarea name="body" rows="4" maxlength="<?= DISCUSSION_BODY_MAX ?>" required></textarea></label>
        <button>Post comment</button>
    </form>
<?php elseif (!$canPost): ?>
    <p>Sample accounts post only in demo repositories, and real accounts only in real ones.</p>
<?php endif; ?>
<?php page_footer(); ?>
