<?php
require __DIR__ . '/../../../includes/bootstrap.php';
$viewer = require_login();
$rows = db_all(
    "SELECT u.username, r.name AS repository, pr.pr_id, pr.title, c.type, c.description, c.contributed_at
     FROM contributions c JOIN users u ON u.user_id = c.user_id
     JOIN repositories r ON r.repo_id = c.repo_id JOIN projects p ON p.project_id = r.project_id
     LEFT JOIN pull_requests pr ON pr.pr_id = c.pr_id AND pr.repo_id = c.repo_id
     LEFT JOIN memberships m ON m.org_id = p.org_id AND m.user_id = ? AND m.status = 'ACTIVE'
     WHERE (r.is_demo = 0 OR ? = 1)
       AND ((r.visibility = 'PUBLIC' AND p.visibility = 'PUBLIC') OR m.membership_id IS NOT NULL)
       AND (c.user_id = ? OR ((? = 0 OR r.is_demo = 1) AND EXISTS (
           SELECT 1 FROM role_permissions rp JOIN permissions perm ON perm.permission_id = rp.permission_id
           WHERE rp.role_id = m.role_id AND perm.code = 'ISSUE_ASSIGN'
       )))
     ORDER BY c.contributed_at DESC, c.contribution_id DESC",
    [$viewer['user_id'], (int) app_config()['demo_enabled'], $viewer['user_id'], (int) $viewer['is_demo']]
);
page_header('Contributions', $viewer);
?>
<p>Merged PRs for assignments appear here after completion.</p>
<?php if (!$rows): ?><p>No contributions in your scope yet.</p><?php endif; ?>
<?php if ($rows): ?>
<div class="table-scroll"><table>
    <thead><tr><th>Contributor</th><th>Repository</th><th>Contribution</th><th>Pull request</th><th>Date (UTC)</th></tr></thead>
    <tbody><?php foreach ($rows as $row): ?>
        <tr><td><?= e($row['username']) ?></td><td><?= e($row['repository']) ?></td>
            <td><?= e($row['description'] ?? $row['type']) ?></td>
            <td><?php if ($row['pr_id']): ?><a href="/modules/reviews/?pr=<?= e($row['pr_id']) ?>"><?= e($row['title']) ?></a><?php else: ?>—<?php endif; ?></td>
            <td><?= e($row['contributed_at']) ?></td></tr>
    <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
<?php page_footer(); ?>
