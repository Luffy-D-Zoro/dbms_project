<?php
require __DIR__ . '/../../../includes/bootstrap.php';
$viewer = require_login();
$repoId = isset($_GET['repo']) ? input_id($_GET, 'repo') : null;
$filter = input($_GET, 'status');
if (!in_array($filter, ['Available', 'Assigned', 'Closed'], true)) {
    $filter = '';
}
if ($repoId) {
    accessible_repository($repoId, $viewer['user_id']);
}
$issues = db_all(
    "SELECT i.issue_id, i.title, i.github_number, r.repo_id, r.name AS repository, p.name AS project,
            local_user.username AS local_assignee, ga.logins AS github_assignees,
            (i.github_issue_id IS NOT NULL AND i.github_assignees_synced = 0) AS awaits_assignee_sync,
            CASE WHEN i.status = 'CLOSED' THEN 'Closed'
                 WHEN a.assignment_id IS NOT NULL OR ga.logins IS NOT NULL THEN 'Assigned'
                 WHEN i.status = 'OPEN' AND i.github_issue_id IS NOT NULL AND i.github_assignees_synced = 0
                    THEN 'Awaiting GitHub sync'
                 WHEN i.status = 'OPEN' THEN 'Available' ELSE 'In progress' END AS availability
     FROM issues i JOIN repositories r ON r.repo_id = i.repo_id JOIN projects p ON p.project_id = r.project_id
     LEFT JOIN memberships m ON m.org_id = p.org_id AND m.user_id = ? AND m.status = 'ACTIVE'
     LEFT JOIN assignments a ON a.issue_id = i.issue_id AND a.status = 'ASSIGNED'
     LEFT JOIN users local_user ON local_user.user_id = a.user_id
     LEFT JOIN (
        SELECT issue_id, GROUP_CONCAT(github_login ORDER BY github_login SEPARATOR ', ') AS logins
        FROM issue_github_assignees GROUP BY issue_id
     ) ga ON ga.issue_id = i.issue_id
     WHERE ((r.visibility = 'PUBLIC' AND p.visibility = 'PUBLIC') OR m.membership_id IS NOT NULL)
       AND (r.is_demo = 0 OR ? = 1) AND (? IS NULL OR r.repo_id = ?)
     HAVING (? = '' OR availability = ?)
     ORDER BY p.name, r.name, i.github_number DESC, i.issue_id DESC",
    [$viewer['user_id'], (int) app_config()['demo_enabled'], $repoId, $repoId, $filter, $filter]
);
page_header('Issues', $viewer);
?>
<form method="get">
    <?php if ($repoId): ?><input type="hidden" name="repo" value="<?= e($repoId) ?>"><?php endif; ?>
    <label>Status <select name="status">
        <option value="">All</option>
        <?php foreach (['Available', 'Assigned', 'Closed'] as $choice): ?>
            <option <?= $filter === $choice ? 'selected' : '' ?>><?= e($choice) ?></option>
        <?php endforeach; ?>
    </select></label>
    <button>Filter issues</button>
    <?php if ($repoId): ?><a href="issues.php">Browse across repositories</a><?php endif; ?>
</form>
<?php if (!$issues): ?><p>No issues match this filter.</p><?php endif; ?>
<?php if ($issues): ?>
<div class="table-scroll"><table>
    <thead><tr><th>Issue</th><th>Repository</th><th>Project</th><th>Status</th><th>GitHub assignees</th><th>Local assignee</th></tr></thead>
    <tbody><?php foreach ($issues as $issue): ?>
        <tr><td><a href="issue.php?id=<?= e($issue['issue_id']) ?>"><?= e($issue['title']) ?></a></td>
            <td><a href="view.php?id=<?= e($issue['repo_id']) ?>"><?= e($issue['repository']) ?></a></td>
            <td><?= e($issue['project']) ?></td><td><?= e($issue['availability']) ?></td>
            <td><?= e($issue['github_assignees'] ?? ($issue['awaits_assignee_sync'] ? 'Awaiting sync' : '—')) ?></td>
            <td><?= e($issue['local_assignee'] ?? '—') ?></td></tr>
    <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
<?php page_footer(); ?>
