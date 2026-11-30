<?php
require __DIR__ . '/../../../includes/bootstrap.php';
$viewer = require_login();
$userId = $viewer['user_id'];
$demoEnabled = (int) app_config()['demo_enabled'];
$mine = db_all(
    "SELECT q.status AS request_status, q.requested_at, i.issue_id, i.title, r.name AS repository,
            r.is_demo, r.repo_id, a.assignment_id, a.status AS assignment_status, a.due_date,
            pr.pr_id, pr.title AS pr_title, pr.status AS pr_status
     FROM assignment_requests q JOIN issues i ON i.issue_id = q.issue_id
     JOIN repositories r ON r.repo_id = i.repo_id JOIN projects p ON p.project_id = r.project_id
     LEFT JOIN assignments a ON a.assignment_id = q.assignment_id
     LEFT JOIN pull_requests pr ON pr.pr_id = a.linked_pr_id AND pr.repo_id = r.repo_id
     LEFT JOIN memberships m ON m.org_id = p.org_id AND m.user_id = q.user_id AND m.status = 'ACTIVE'
     WHERE q.user_id = ? AND (r.is_demo = 0 OR ? = 1)
       AND ((p.visibility = 'PUBLIC' AND r.visibility = 'PUBLIC') OR m.membership_id IS NOT NULL)
     ORDER BY q.requested_at DESC, q.request_id DESC",
    [$userId, $demoEnabled]
);
// Older direct assignments have no request row but still belong to the contributor.
$direct = db_all(
    "SELECT NULL AS request_status, i.issue_id, i.title, r.name AS repository, r.is_demo, r.repo_id,
            a.assignment_id, a.status AS assignment_status, a.due_date,
            pr.pr_id, pr.title AS pr_title, pr.status AS pr_status
     FROM assignments a JOIN issues i ON i.issue_id = a.issue_id
     JOIN repositories r ON r.repo_id = i.repo_id JOIN projects p ON p.project_id = r.project_id
     LEFT JOIN assignment_requests q ON q.assignment_id = a.assignment_id
     LEFT JOIN pull_requests pr ON pr.pr_id = a.linked_pr_id AND pr.repo_id = r.repo_id
     LEFT JOIN memberships m ON m.org_id = p.org_id AND m.user_id = a.user_id AND m.status = 'ACTIVE'
     WHERE a.user_id = ? AND q.request_id IS NULL AND (r.is_demo = 0 OR ? = 1)
       AND ((p.visibility = 'PUBLIC' AND r.visibility = 'PUBLIC') OR m.membership_id IS NOT NULL)
     ORDER BY a.assignment_id DESC",
    [$userId, $demoEnabled]
);
$mine = array_merge($mine, $direct);
$pending = db_all(
    "SELECT q.request_id, i.issue_id, i.title, i.status AS issue_status, r.name AS repository,
            r.is_demo, u.username, q.requested_at, q.user_id
     FROM assignment_requests q JOIN issues i ON i.issue_id = q.issue_id
     JOIN repositories r ON r.repo_id = i.repo_id JOIN projects p ON p.project_id = r.project_id
     JOIN users u ON u.user_id = q.user_id
     JOIN memberships m ON m.org_id = p.org_id AND m.user_id = ? AND m.status = 'ACTIVE'
     JOIN role_permissions rp ON rp.role_id = m.role_id
     JOIN permissions perm ON perm.permission_id = rp.permission_id AND perm.code = 'ISSUE_ASSIGN'
     WHERE q.status = 'PENDING' AND (r.is_demo = 0 OR ? = 1) AND (? = 0 OR r.is_demo = 1)
     ORDER BY q.requested_at, q.request_id",
    [$userId, $demoEnabled, (int) $viewer['is_demo']]
);
$managed = db_all(
    "SELECT u.username, i.issue_id, i.title, r.name AS repository, a.due_date,
            a.status AS assignment_status, pr.pr_id, pr.title AS pr_title, pr.status AS pr_status
     FROM assignments a JOIN users u ON u.user_id = a.user_id
     JOIN issues i ON i.issue_id = a.issue_id JOIN repositories r ON r.repo_id = i.repo_id
     JOIN projects p ON p.project_id = r.project_id
     JOIN memberships m ON m.org_id = p.org_id AND m.user_id = ? AND m.status = 'ACTIVE'
     JOIN role_permissions rp ON rp.role_id = m.role_id
     JOIN permissions perm ON perm.permission_id = rp.permission_id AND perm.code = 'ISSUE_ASSIGN'
     LEFT JOIN pull_requests pr ON pr.pr_id = a.linked_pr_id AND pr.repo_id = r.repo_id
     WHERE (r.is_demo = 0 OR ? = 1) AND (? = 0 OR r.is_demo = 1)
     ORDER BY a.status, a.due_date, a.assignment_id",
    [$userId, $demoEnabled, (int) $viewer['is_demo']]
);
$choices = db_all(
    "SELECT pr.pr_id, pr.repo_id, pr.title, pr.status FROM pull_requests pr
     JOIN repositories r ON r.repo_id = pr.repo_id
     LEFT JOIN assignments a ON a.linked_pr_id = pr.pr_id
     WHERE a.assignment_id IS NULL AND pr.status IN ('OPEN', 'APPROVED', 'MERGED')
       AND ((? = 1 AND r.is_demo = 1 AND pr.author_id = ?)
         OR (? = 0 AND r.is_demo = 0 AND pr.github_pr_id IS NOT NULL AND pr.github_author_id = ?))
     ORDER BY pr.github_number DESC, pr.pr_id DESC",
    [(int) $viewer['is_demo'], $userId, (int) $viewer['is_demo'], $viewer['github_user_id']]
);
$byRepo = [];
foreach ($choices as $choice) {
    $byRepo[$choice['repo_id']][] = $choice;
}
page_header('Assignments', $viewer);
?>
<h2>Your requests and assignments</h2>
<?php if (!$mine): ?><p>No requests yet. <a href="/modules/repositories/">Browse repository issues</a> to find an available task.</p><?php endif; ?>
<?php if ($mine): ?>
<div class="table-scroll"><table>
    <thead><tr><th>Issue</th><th>Repository</th><th>Request status</th><th>Assignment</th><th>Deadline (UTC)</th><th>Linked pull request</th><th>PR status</th></tr></thead>
    <tbody><?php foreach ($mine as $row): ?>
        <tr>
            <td><a href="/modules/repositories/issue.php?id=<?= e($row['issue_id']) ?>"><?= e($row['title']) ?></a></td>
            <td><?= e($row['repository']) ?><?= $row['is_demo'] ? ' (demo)' : '' ?></td>
            <td><?= $row['request_status'] ? e(ucfirst(strtolower($row['request_status']))) : 'Direct assignment' ?></td>
            <td><?= e($row['assignment_status'] ? ucfirst(strtolower($row['assignment_status'])) : '—') ?></td>
            <td><?= e($row['due_date'] ?? '—') ?>
                <?php if ($row['assignment_status'] === 'ASSIGNED' && $row['due_date'] && $row['due_date'] < date('Y-m-d')): ?>
                    <strong class="error">(overdue)</strong>
                <?php endif; ?>
            </td>
            <td>
                <?php if ($row['pr_id']): ?>
                    <a href="/modules/reviews/?pr=<?= e($row['pr_id']) ?>"><?= e($row['pr_title']) ?></a>
                <?php elseif ($row['assignment_status'] === 'ASSIGNED' && !empty($byRepo[$row['repo_id']])): ?>
                    <form action="link.php" method="post">
                        <?= csrf_field() ?><input type="hidden" name="assignment_id" value="<?= e($row['assignment_id']) ?>">
                        <label>Choose your PR <select name="pr_id" required>
                            <option value="">Select a pull request</option>
                            <?php foreach ($byRepo[$row['repo_id']] as $pr): ?>
                                <option value="<?= e($pr['pr_id']) ?>"><?= e($pr['title']) ?> (<?= e($pr['status']) ?>)</option>
                            <?php endforeach; ?>
                        </select></label>
                        <button>Link PR</button>
                    </form>
                <?php elseif ($row['assignment_status'] === 'ASSIGNED'): ?>
                    Waiting for your PR to be synchronized.
                <?php else: ?>—<?php endif; ?>
            </td>
            <td><?= e($row['pr_status'] ?? '—') ?></td>
        </tr>
    <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
<h2>Requests you can review</h2>
<?php if (!$pending): ?><p>No pending requests in organizations where you manage assignments.</p><?php endif; ?>
<?php if ($pending): ?>
<div class="table-scroll"><table>
    <thead><tr><th>Issue</th><th>Contributor</th><th>Requested (UTC)</th><th>Decision</th></tr></thead>
    <tbody><?php foreach ($pending as $row): ?>
        <tr>
            <td><a href="/modules/repositories/issue.php?id=<?= e($row['issue_id']) ?>"><?= e($row['title']) ?></a><br>
                <?= e($row['repository']) ?><?= $row['is_demo'] ? ' (demo)' : '' ?></td>
            <td><?= e($row['username']) ?></td>
            <td><?= e($row['requested_at']) ?></td>
            <td><?php if ($row['user_id'] === $userId): ?>
                Open the issue and use Assign to myself.
                <?php else: ?>
                <form action="review.php" method="post">
                    <?= csrf_field() ?><input type="hidden" name="request_id" value="<?= e($row['request_id']) ?>">
                    <?php if ($row['issue_status'] === 'OPEN'): ?>
                        <label>Optional deadline <input type="date" name="deadline" min="<?= e(date('Y-m-d')) ?>"></label>
                        <button name="decision" value="APPROVED">Approve</button>
                    <?php endif; ?>
                    <button name="decision" value="REJECTED" formnovalidate>Reject</button>
                </form>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
<?php if ($managed): ?>
<h2>Assignments you manage</h2>
<div class="table-scroll"><table>
    <thead><tr><th>Contributor</th><th>Assigned issue</th><th>Deadline (UTC)</th><th>Pull request</th><th>Progress</th></tr></thead>
    <tbody><?php foreach ($managed as $row): ?>
        <tr><td><?= e($row['username']) ?></td>
            <td><a href="/modules/repositories/issue.php?id=<?= e($row['issue_id']) ?>"><?= e($row['title']) ?></a><br><?= e($row['repository']) ?></td>
            <td><?= e($row['due_date'] ?? '—') ?></td>
            <td><?php if ($row['pr_id']): ?>
                <a href="/modules/reviews/?pr=<?= e($row['pr_id']) ?>"><?= e($row['pr_title']) ?></a> (<?= e($row['pr_status']) ?>)
            <?php else: ?>—<?php endif; ?></td>
            <td><?= e(ucfirst(strtolower($row['assignment_status']))) ?>
                <?php if ($row['assignment_status'] === 'ASSIGNED' && $row['pr_id']): ?> · PR submitted<?php endif; ?></td></tr>
    <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
<?php page_footer(); ?>
