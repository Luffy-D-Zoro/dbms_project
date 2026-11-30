<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../services/discussions.php';
$viewer = require_login();
$userId = $viewer['user_id'];
$repo = isset($_GET['repo']) ? accessible_repository(input_id($_GET, 'repo'), $userId) : null;

$error = '';
$title = input($_POST, 'title');
$body = input($_POST, 'body');
$category = input($_POST, 'category') ?: 'GENERAL';
if ($repo && is_post()) {
    require_post();
    if (!can_participate($viewer, $repo)) {
        abort_page(403, 'Sample accounts post only in demo repositories, and real accounts only in real ones.');
    }
    try {
        $discussionId = create_discussion($repo, $viewer, $title, $body, $category);
        flash('Discussion started. You are watching it.');
        redirect('/modules/discussions/view.php?id=' . $discussionId);
    } catch (DomainException $problem) {
        $error = $problem->getMessage();
    }
}

// Same visibility rule as the dashboard: public workspaces, or organizations the viewer belongs to.
$discussions = db_all(
    "SELECT d.discussion_id, d.title, d.category, d.is_locked, d.created_at,
            r.repo_id, r.name AS repository, u.username,
            (SELECT COUNT(*) FROM comments c WHERE c.discussion_id = d.discussion_id) AS comment_count
     FROM discussions d
     JOIN repositories r ON r.repo_id = d.repo_id
     JOIN projects p ON p.project_id = r.project_id
     JOIN users u ON u.user_id = d.author_id
     LEFT JOIN memberships m ON m.org_id = p.org_id AND m.user_id = ? AND m.status = 'ACTIVE'
     WHERE (r.is_demo = 0 OR ? = 1)
       AND ((r.visibility = 'PUBLIC' AND p.visibility = 'PUBLIC') OR m.membership_id IS NOT NULL)
       AND (? = 0 OR d.repo_id = ?)
     ORDER BY d.created_at DESC, d.discussion_id DESC
     LIMIT 100",
    [$userId, (int) app_config()['demo_enabled'], $repo ? 1 : 0, $repo['repo_id'] ?? 0]
);
$watchingRepo = $repo && is_watching($userId, 'REPO', $repo['repo_id']);

page_header($repo ? 'Discussions · ' . $repo['name'] : 'Discussions', $viewer);
?>
<p><a href="notifications.php">Notifications</a> · <a href="activity.php">My activity</a></p>

<?php if ($repo): ?>
    <p>Repository <a href="/modules/repositories/view.php?id=<?= e($repo['repo_id']) ?>"><?= e($repo['name']) ?></a>
        · <a href="/modules/discussions/">All discussions</a></p>
    <?php if (can_participate($viewer, $repo)): ?>
        <form method="post" action="watch.php">
            <?= csrf_field() ?>
            <input type="hidden" name="target_type" value="REPO">
            <input type="hidden" name="target_id" value="<?= e($repo['repo_id']) ?>">
            <input type="hidden" name="watch" value="<?= $watchingRepo ? '0' : '1' ?>">
            <button><?= $watchingRepo ? 'Stop watching this repository' : 'Watch this repository' ?></button>
            <?= $watchingRepo ? '' : ' Get a notification when someone starts a discussion or the repository is synced.' ?>
        </form>
    <?php endif; ?>
<?php else: ?>
    <p>Open a repository from <a href="/modules/repositories/">Repositories</a> and choose Discussions to start a new one.</p>
<?php endif; ?>

<h2><?= $repo ? 'Discussions in this repository' : 'Recent discussions' ?></h2>
<?php if (!$discussions): ?><p>No discussions yet.</p><?php endif; ?>
<?php if ($discussions): ?>
<div class="table-scroll"><table>
    <thead><tr>
        <th scope="col">Discussion</th><th scope="col">Category</th>
        <?php if (!$repo): ?><th scope="col">Repository</th><?php endif; ?>
        <th scope="col">Started by</th><th scope="col">Comments</th><th scope="col">Started (UTC)</th>
    </tr></thead>
    <tbody><?php foreach ($discussions as $row): ?>
        <tr>
            <td><a href="view.php?id=<?= e($row['discussion_id']) ?>"><?= e($row['title']) ?></a>
                <?= $row['is_locked'] ? ' <strong>(locked)</strong>' : '' ?></td>
            <td><?= e(DISCUSSION_CATEGORIES[$row['category']] ?? $row['category']) ?></td>
            <?php if (!$repo): ?>
                <td><a href="?repo=<?= e($row['repo_id']) ?>"><?= e($row['repository']) ?></a></td>
            <?php endif; ?>
            <td><?= e($row['username']) ?></td>
            <td><?= e($row['comment_count']) ?></td>
            <td><?= e($row['created_at']) ?></td>
        </tr>
    <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>

<?php if ($repo && can_participate($viewer, $repo)): ?>
    <h2>Start a discussion</h2>
    <?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
    <form method="post" class="fields">
        <?= csrf_field() ?>
        <label>Title <input name="title" value="<?= e($title) ?>" maxlength="<?= DISCUSSION_TITLE_MAX ?>" required></label>
        <label>Category <select name="category">
            <?php foreach (DISCUSSION_CATEGORIES as $value => $label): ?>
                <option value="<?= e($value) ?>"<?= $value === $category ? ' selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select></label>
        <label>Description <textarea name="body" rows="5" maxlength="<?= DISCUSSION_BODY_MAX ?>" required><?= e($body) ?></textarea></label>
        <button>Start discussion</button>
    </form>
<?php elseif ($repo): ?>
    <p>Sample accounts post only in demo repositories, and real accounts only in real ones.</p>
<?php endif; ?>
<?php page_footer(); ?>
