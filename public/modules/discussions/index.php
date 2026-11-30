<?php
require __DIR__ . '/../../../includes/bootstrap.php';
$viewer = require_login();
$userId = $viewer['user_id'];
$repo = null;
if (isset($_GET['repo'])) {
    $repo = accessible_repository(input_id($_GET, 'repo'), $userId);
}
$topic = null;
if (isset($_GET['topic']) && $repo) {
    $topic = db_one(
        'SELECT d.*, u.username FROM discussions d JOIN users u ON u.user_id = d.author_id
         WHERE d.discussion_id = ? AND d.repo_id = ?',
        [input_id($_GET, 'topic'), $repo['repo_id']]
    );
    if (!$topic) {
        abort_page(404, 'Discussion not found.');
    }
}
$canPost = $repo && (bool) $repo['is_demo'] === (bool) $viewer['is_demo'];
$error = '';
if (is_post()) {
    require_post();
    $action = input($_POST, 'action');
    if ($action === 'read') {
        db_run('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0', [$userId]);
        redirect('/modules/discussions/');
    }
    if (!$canPost) {
        abort_page(403, 'This repository is unavailable for posting from your account.');
    }
    $body = input($_POST, 'body');
    $title = input($_POST, 'title');
    $path = '/modules/discussions/?repo=' . $repo['repo_id'];
    if ($body === '' || strlen($body) > 6000) {
        $error = 'Enter a message of up to 6,000 bytes.';
    } elseif ($action === 'topic' && !$topic) {
        if ($title === '' || strlen($title) > 200) {
            $error = 'Enter a topic title of up to 200 bytes.';
        } else {
            db_run('INSERT INTO discussions (repo_id, author_id, title, body) VALUES (?, ?, ?, ?)',
                [$repo['repo_id'], $userId, $title, $body]);
            redirect($path . '&topic=' . db()->insert_id);
        }
    } elseif ($action === 'comment' && $topic) {
        db()->begin_transaction();
        try {
            $locked = db_one('SELECT is_locked FROM discussions WHERE discussion_id = ? FOR UPDATE', [$topic['discussion_id']]);
            if (!$locked || $locked['is_locked']) {
                throw new DomainException('This discussion is closed to comments.');
            }
            db_run('INSERT INTO comments (author_id, discussion_id, body) VALUES (?, ?, ?)',
                [$userId, $topic['discussion_id'], $body]);
            db()->commit();
            redirect($path . '&topic=' . $topic['discussion_id']);
        } catch (DomainException $problem) {
            db()->rollback();
            $error = $problem->getMessage();
        } catch (Throwable $problem) {
            db()->rollback();
            throw $problem;
        }
    } else {
        abort_page(400, 'Choose a discussion action.');
    }
}

if (!$repo) {
    $notifications = db_all(
        'SELECT message, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY notification_id DESC LIMIT 30',
        [$userId]
    );
    page_header('Discussions and notifications', $viewer);
    ?>
    <p>Open a <a href="/modules/repositories/">repository</a> and choose Repository discussions to post a topic or comment.</p>
    <h2>Your notifications</h2>
    <?php if (!$notifications): ?><p>No notifications yet.</p><?php endif; ?>
    <?php if ($notifications): ?>
        <form method="post"><?= csrf_field() ?><button name="action" value="read">Mark all read</button></form>
        <div class="table-scroll"><table>
            <thead><tr><th>Message</th><th>Status</th><th>Time (UTC)</th></tr></thead>
            <tbody><?php foreach ($notifications as $notification): ?>
                <tr><td><?= e($notification['message']) ?></td><td><?= $notification['is_read'] ? 'Read' : 'New' ?></td>
                    <td><?= e($notification['created_at']) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    <?php endif; ?>
    <?php page_footer(); exit;
}

page_header($topic ? $topic['title'] : 'Repository discussions', $viewer);
?>
<p><a href="/modules/repositories/view.php?id=<?= e($repo['repo_id']) ?>"><?= e($repo['name']) ?></a>
    <?php if ($topic): ?> · <a href="?repo=<?= e($repo['repo_id']) ?>">All discussions</a><?php endif; ?></p>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($topic): ?>
    <p>Posted by <?= e($topic['username']) ?> · <?= e($topic['created_at']) ?> UTC</p>
    <p class="issue-body"><?= e($topic['body']) ?></p>
    <h2>Comments</h2>
    <?php
    $comments = db_all(
        'SELECT c.body, c.created_at, u.username FROM comments c JOIN users u ON u.user_id = c.author_id
         WHERE c.discussion_id = ? AND c.parent_comment_id IS NULL ORDER BY c.comment_id',
        [$topic['discussion_id']]
    );
    ?>
    <?php if (!$comments): ?><p>No comments yet.</p><?php endif; ?>
    <?php foreach ($comments as $comment): ?>
        <p><strong><?= e($comment['username']) ?></strong> · <?= e($comment['created_at']) ?> UTC</p>
        <p class="issue-body"><?= e($comment['body']) ?></p>
    <?php endforeach; ?>
    <?php if ($canPost && !$topic['is_locked']): ?>
        <form method="post" class="fields">
            <?= csrf_field() ?><input type="hidden" name="action" value="comment">
            <label>Comment <textarea name="body" rows="3" maxlength="6000" required></textarea></label>
            <button>Post comment</button>
        </form>
    <?php endif; ?>
<?php else: ?>
    <?php
    $topics = db_all(
        'SELECT d.discussion_id, d.title, u.username FROM discussions d JOIN users u ON u.user_id = d.author_id
         WHERE d.repo_id = ? ORDER BY d.discussion_id DESC',
        [$repo['repo_id']]
    );
    ?>
    <?php if (!$topics): ?><p>No discussions yet.</p><?php endif; ?>
    <?php if ($topics): ?>
        <ul><?php foreach ($topics as $entry): ?>
            <li><a href="?repo=<?= e($repo['repo_id']) ?>&amp;topic=<?= e($entry['discussion_id']) ?>"><?= e($entry['title']) ?></a> · <?= e($entry['username']) ?></li>
        <?php endforeach; ?></ul>
    <?php endif; ?>
    <?php if ($canPost): ?>
        <h2>New discussion</h2>
        <form method="post" class="fields">
            <?= csrf_field() ?><input type="hidden" name="action" value="topic">
            <label>Title <input name="title" maxlength="200" required></label>
            <label>Message <textarea name="body" rows="4" maxlength="6000" required></textarea></label>
            <button>Start discussion</button>
        </form>
    <?php endif; ?>
<?php endif; ?>
<?php page_footer(); ?>
