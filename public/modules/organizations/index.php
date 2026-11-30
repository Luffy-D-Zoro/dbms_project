<?php
require __DIR__ . '/../../../includes/bootstrap.php';
$viewer = require_login();

$organizations = db_all(
    "SELECT o.org_id, o.name, o.description, r.name AS role
     FROM organizations o
     LEFT JOIN memberships m ON m.org_id = o.org_id AND m.user_id = ? AND m.status = 'ACTIVE'
     LEFT JOIN roles r ON r.role_id = m.role_id
     WHERE m.membership_id IS NOT NULL OR EXISTS
         (SELECT 1 FROM projects p WHERE p.org_id = o.org_id AND p.visibility = 'PUBLIC')
     ORDER BY o.name",
    [$viewer['user_id']]
);
page_header('Organizations', $viewer);
?>
<p><a href="create.php">Create an organization</a></p>
<p>Organizations are local workspaces. Public projects are open to contributors outside their membership.</p>
<?php if (!$organizations): ?><p>No organizations are visible to your account yet.</p><?php endif; ?>
<?php if ($organizations): ?>
<div class="table-scroll"><table>
    <thead><tr><th>Organization</th><th>Description</th><th>Your role</th></tr></thead>
    <tbody><?php foreach ($organizations as $org): ?>
        <tr>
            <td><a href="/modules/projects/?org=<?= e($org['org_id']) ?>"><?= e($org['name']) ?></a></td>
            <td><?= e($org['description']) ?></td>
            <td><?= e($org['role'] ?? 'Public visitor') ?>
                <?php if ($org['role']): ?><br><a href="view.php?id=<?= e($org['org_id']) ?>">Members and teams</a><?php endif; ?></td>
        </tr>
    <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
<?php page_footer(); ?>
