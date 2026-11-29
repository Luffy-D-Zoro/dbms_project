<?php
require __DIR__ . '/../../../includes/bootstrap.php';
$viewer = require_login();
$userId = $viewer['user_id'];
$demoEnabled = (int) app_config()['demo_enabled'];
$mine = db_all(
    "SELECT q.status AS request_status, q.requested_at, i.issue_id, i.title, r.name AS repository,
            r.is_demo, a.status AS assignment_status, a.due_date
     FROM assignment_requests q JOIN issues i ON i.issue_id = q.issue_id
     JOIN repositories r ON r.repo_id = i.repo_id JOIN projects p ON p.project_id = r.project_id
     LEFT JOIN assignments a ON a.assignment_id = q.assignment_id
     LEFT JOIN memberships m ON m.org_id = p.org_id AND m.user_id = q.user_id AND m.status = 'ACTIVE'
     WHERE q.user_id = ? AND (r.is_demo = 0 OR ? = 1)
       AND ((p.visibility = 'PUBLIC' AND r.visibility = 'PUBLIC') OR m.membership_id IS NOT NULL)
     ORDER BY q.requested_at DESC, q.request_id DESC",
    [$userId, $demoEnabled]
);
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
page_header('Assignments', $viewer);
?>
<h2>Your requests and assignments</h2>
<?php if (!$mine): ?><p>No requests yet. <a href="/modules/repositories/">Browse repository issues</a> to find an available task.</p><?php endif; ?>
<?php if ($mine): ?>
<div class="table-scroll"><table>
    <thead><tr><th>Issue</th><th>Repository</th><th>Request status</th><th>Assignment</th><th>Deadline (UTC)</th></tr></thead>
    <tbody><?php foreach ($mine as $row): ?>
        <tr>
            <td><a href="/modules/repositories/issue.php?id=<?= e($row['issue_id']) ?>"><?= e($row['title']) ?></a></td>
            <td><?= e($row['repository']) ?><?= $row['is_demo'] ? ' (demo)' : '' ?></td>
            <td><?= e(ucfirst(strtolower($row['request_status']))) ?></td>
            <td><?= e($row['assignment_status'] ? ucfirst(strtolower($row['assignment_status'])) : '—') ?></td>
            <td><?= e($row['due_date'] ?? '—') ?>
                <?php if ($row['assignment_status'] === 'ASSIGNED' && $row['due_date'] && $row['due_date'] < date('Y-m-d')): ?>
                    <strong class="error">(overdue)</strong>
                <?php endif; ?>
            </td>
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
                Another maintainer must review your request.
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
<?php page_footer(); ?>
