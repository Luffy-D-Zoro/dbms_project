<?php
require __DIR__ . '/../../../includes/bootstrap.php';
$viewer = require_login();
$repo = accessible_repository(input_id($_GET, 'id'), $viewer['user_id']);
$canManage = !$repo['is_demo'] && !$viewer['is_demo'] && $repo['github_repo_id']
    && has_org_permission($viewer['user_id'], $repo['org_id'], 'REPO_CREATE');
$issues = db_all(
    "SELECT i.issue_id, i.github_number, i.title, i.status,
        EXISTS (SELECT 1 FROM assignments a WHERE a.issue_id = i.issue_id AND a.status = 'ASSIGNED') AS assigned
     FROM issues i WHERE i.repo_id = ? ORDER BY i.status = 'OPEN' DESC, i.github_number DESC, i.issue_id DESC",
    [$repo['repo_id']]
);
$pulls = db_all(
    'SELECT github_number, title, github_author_login, status FROM pull_requests
     WHERE repo_id = ? ORDER BY github_number DESC, pr_id DESC',
    [$repo['repo_id']]
);
page_header($repo['github_full_name'] ?? $repo['name'], $viewer);
?>
<p>Project <a href="/modules/projects/view.php?id=<?= e($repo['project_id']) ?>"><?= e($repo['project_name']) ?></a>
    · <a href="/modules/discussions/?repo=<?= e($repo['repo_id']) ?>">Discussions</a></p>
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
    <p><a href="/modules/users/">Connect GitHub</a> to synchronize as a verified owner.</p>
<?php endif; ?>

<h2>Issues</h2>
<?php if (!$issues): ?><p>No issues recorded.</p><?php endif; ?>
<?php if ($issues): ?>
<div class="table-scroll"><table>
    <thead><tr><th>Issue</th><th>GitHub status</th><th>Local assignment</th></tr></thead>
    <tbody><?php foreach ($issues as $issue): ?>
        <tr>
            <td><a href="issue.php?id=<?= e($issue['issue_id']) ?>"><?= $issue['github_number'] ? '#' . e($issue['github_number']) . ' ' : '' ?><?= e($issue['title']) ?></a></td>
            <td><?= e(ucfirst(strtolower($issue['status']))) ?></td>
            <td><?= $issue['assigned'] ? 'Assigned' : ($issue['status'] === 'OPEN' ? 'Available' : 'Unavailable') ?></td>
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
            <td><?php if ($repo['github_repo_id'] && $pull['github_number']): ?>
                <a href="https://github.com/<?= e($repo['github_full_name']) ?>/pull/<?= e($pull['github_number']) ?>">#<?= e($pull['github_number']) ?> <?= e($pull['title']) ?></a>
            <?php else: ?><?= e($pull['title']) ?><?php endif; ?></td>
            <td><?= e($pull['github_author_login'] ?? '—') ?></td>
            <td><?= e(ucfirst(strtolower($pull['status']))) ?></td>
        </tr>
    <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
<?php page_footer(); ?>
