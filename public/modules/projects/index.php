<?php
require __DIR__ . '/../../../includes/bootstrap.php';
$viewer = require_login();
$orgId = isset($_GET['org']) ? input_id($_GET, 'org') : null;
$sql = "SELECT p.project_id, p.name, p.description, p.visibility, o.name AS organization
        FROM projects p JOIN organizations o ON o.org_id = p.org_id
        LEFT JOIN memberships m ON m.org_id = p.org_id AND m.user_id = ? AND m.status = 'ACTIVE'
        WHERE (p.visibility = 'PUBLIC' OR m.membership_id IS NOT NULL)";
$params = [$viewer['user_id']];
$title = 'Projects';
if ($orgId) {
    $org = db_one(
        "SELECT o.name FROM organizations o WHERE o.org_id = ? AND (
            EXISTS (SELECT 1 FROM memberships m WHERE m.org_id = o.org_id AND m.user_id = ? AND m.status = 'ACTIVE')
            OR EXISTS (SELECT 1 FROM projects p WHERE p.org_id = o.org_id AND p.visibility = 'PUBLIC')
        )",
        [$orgId, $viewer['user_id']]
    );
    if (!$org) {
        abort_page(404, 'Organization not found.');
    }
    $title = $org['name'] . ' projects';
    $sql .= ' AND p.org_id = ?';
    $params[] = $orgId;
}
$projects = db_all($sql . ' ORDER BY o.name, p.name', $params);
$canCreate = $orgId && has_org_permission($viewer['user_id'], $orgId, 'REPO_CREATE');
page_header($title, $viewer);
?>
<?php if ($canCreate): ?>
    <p><a href="create.php?org=<?= e($orgId) ?>">Create a project</a></p>
<?php elseif (!$orgId): ?>
    <p>Open an organization to create a project there.</p>
<?php endif; ?>
<?php if (!$projects): ?><p>No projects are visible here yet.</p><?php endif; ?>
<?php if ($projects): ?>
<div class="table-scroll"><table>
    <thead><tr><th>Project</th><th>Organization</th><th>Description</th><th>Visibility</th></tr></thead>
    <tbody><?php foreach ($projects as $project): ?>
        <tr>
            <td><a href="view.php?id=<?= e($project['project_id']) ?>"><?= e($project['name']) ?></a></td>
            <td><?= e($project['organization']) ?></td><td><?= e($project['description']) ?></td>
            <td><?= e(ucfirst(strtolower($project['visibility']))) ?></td>
        </tr>
    <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
<?php page_footer(); ?>
