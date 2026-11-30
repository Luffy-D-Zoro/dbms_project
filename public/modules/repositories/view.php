<?php
require __DIR__ . '/../../../includes/bootstrap.php';
$viewer = require_login();
$repo = accessible_repository(input_id($_GET, 'id'), $viewer['user_id']);
$canManage = !$repo['is_demo'] && !$viewer['is_demo'] && $repo['github_repo_id']
    && has_org_permission($viewer['user_id'], $repo['org_id'], 'REPO_CREATE');
$issues = db_all(
    "SELECT i.issue_id, i.github_number, i.title, i.status, local_user.username AS local_assignee,
        (i.github_issue_id IS NOT NULL AND i.github_assignees_synced = 0) AS awaits_assignee_sync,
        (SELECT GROUP_CONCAT(ga.github_login ORDER BY ga.github_login SEPARATOR ', ')
         FROM issue_github_assignees ga WHERE ga.issue_id = i.issue_id) AS github_assignees
     FROM issues i LEFT JOIN assignments a ON a.issue_id = i.issue_id AND a.status = 'ASSIGNED'
     LEFT JOIN users local_user ON local_user.user_id = a.user_id
     WHERE i.repo_id = ? ORDER BY i.status = 'OPEN' DESC, i.github_number DESC, i.issue_id DESC",
    [$repo['repo_id']]
);
$canDemoMerge = $repo['is_demo'] && $viewer['is_demo'] && app_config()['demo_enabled']
    && has_org_permission($viewer['user_id'], $repo['org_id'], 'REPO_CREATE');
$pulls = db_all(
    'SELECT pr_id, github_number, title, github_author_login, status FROM pull_requests
     WHERE repo_id = ? ORDER BY github_number DESC, pr_id DESC',
    [$repo['repo_id']]
);
page_header($repo['github_full_name'] ?? $repo['name'], $viewer);
?>
<p>Project <a href="/modules/projects/view.php?id=<?= e($repo['project_id']) ?>"><?= e($repo['project_name']) ?></a></p>
<?php if ($repo['description']): ?><p><?= e($repo['description']) ?></p><?php endif; ?>
<?php if ($repo['is_demo']): ?>
    <p class="notice">Offline demo repository · Fictional issues and pull requests</p>
<?php elseif ($repo['github_repo_id']): ?>
    <p><a href="https://github.com/<?= e($repo['github_full_name']) ?>">Open on GitHub</a>
        <?php if ($repo['default_branch']): ?> · Default branch <?= e($repo['default_branch']) ?><?php endif; ?></p>
    <p>Last synced (UTC) <?= e($repo['last_synced_at'] ?? 'Never') ?>.
        Live lists show locally stored snapshots.
        <?php if ($repo['sync_limited']): ?>GitHub has additional pages beyond the last sync window.<?php endif; ?></p>
<?php endif; ?>
<?php if ($canManage && $viewer['github_user_id'] && !empty($_SESSION['github_token'])): ?>
    <form method="post" action="sync.php">
        <?= csrf_field() ?><input type="hidden" name="repo_id" value="<?= e($repo['repo_id']) ?>">
        <button>Sync from GitHub</button>
    </form>
<?php elseif ($canManage): ?>
    <p><a href="/modules/users/"><?= $viewer['github_user_id'] ? 'Reconnect GitHub' : 'Connect GitHub' ?></a> to sync this repository.</p>
<?php endif; ?>

<?php if ($canDemoMerge): ?>
    <form method="post" action="sync.php">
        <?= csrf_field() ?><input type="hidden" name="repo_id" value="<?= e($repo['repo_id']) ?>">
        <button name="demo_merge" value="1">Simulate merge of linked demo PR</button>
    </form>
<?php endif; ?>

<p><a href="/modules/reviews/?repo=<?= e($repo['repo_id']) ?>">Branches and recent commits</a>
    · <a href="/modules/discussions/?repo=<?= e($repo['repo_id']) ?>">Repository discussions</a></p>
<h2>Issues</h2>
<p><a href="issues.php?repo=<?= e($repo['repo_id']) ?>">Filter issues by availability</a></p>
<?php if (!$issues): ?><p>No issues recorded.</p><?php endif; ?>
<?php if ($issues): ?>
<div class="table-scroll"><table>
    <thead><tr><th>Issue</th><th>GitHub status</th><th>Availability</th><th>GitHub assignees</th><th>Local assignee</th></tr></thead>
    <tbody><?php foreach ($issues as $issue): ?>
        <?php
        $availability = 'In progress';
        if ($issue['status'] === 'CLOSED') {
            $availability = 'Closed';
        } elseif ($issue['local_assignee'] !== null || $issue['github_assignees'] !== null) {
            $availability = 'Assigned';
        } elseif ($issue['status'] === 'OPEN') {
            $availability = $issue['awaits_assignee_sync'] ? 'Awaiting GitHub sync' : 'Available';
        }
        ?>
        <tr>
            <td><a href="issue.php?id=<?= e($issue['issue_id']) ?>"><?= $issue['github_number'] ? '#' . e($issue['github_number']) . ' ' : '' ?><?= e($issue['title']) ?></a></td>
            <td><?= e(ucfirst(strtolower($issue['status']))) ?></td>
            <td><?= e($availability) ?></td>
            <td><?= e($issue['github_assignees'] ?? ($issue['awaits_assignee_sync'] ? 'Awaiting sync' : '—')) ?></td>
            <td><?= e($issue['local_assignee'] ?? '—') ?></td>
        </tr>
    <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>

<h2>Pull requests</h2>
<?php if (!$pulls): ?><p>No pull requests recorded.</p><?php endif; ?>
<?php if ($pulls): ?>
<div class="table-scroll"><table>
    <thead><tr><th>Pull request</th><th>Author</th><th>Status</th></tr></thead>
    <tbody><?php foreach ($pulls as $pull): ?>
        <tr>
            <td><a href="/modules/reviews/?pr=<?= e($pull['pr_id']) ?>"><?= e($pull['title']) ?></a></td>
            <td><?= e($pull['github_author_login'] ?? '—') ?></td>
            <td><?= e(ucfirst(strtolower($pull['status']))) ?></td>
        </tr>
    <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
<?php page_footer(); ?>
