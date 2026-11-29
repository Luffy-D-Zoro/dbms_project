<?php
require __DIR__ . '/../../../includes/bootstrap.php';
$viewer = require_login();
$repositories = db_all(
    "SELECT r.repo_id, r.name, r.github_full_name, r.last_synced_at, r.is_demo, p.name AS project
     FROM repositories r JOIN projects p ON p.project_id = r.project_id
     LEFT JOIN memberships m ON m.org_id = p.org_id AND m.user_id = ? AND m.status = 'ACTIVE'
     WHERE ((r.visibility = 'PUBLIC' AND p.visibility = 'PUBLIC') OR m.membership_id IS NOT NULL)
       AND (r.is_demo = 0 OR ? = 1)
     ORDER BY p.name, r.name",
    [$viewer['user_id'], (int) app_config()['demo_enabled']]
);
page_header('Repositories', $viewer);
?>
<p>Open a project to import a repository you own or manage as a GitHub organization owner.</p>
<?php if (!$repositories): ?><p>No repositories are visible to your account yet.</p><?php endif; ?>
<?php if ($repositories): ?>
<div class="table-scroll"><table>
    <thead><tr><th>Repository</th><th>Project</th><th>Last synced (UTC)</th></tr></thead>
    <tbody><?php foreach ($repositories as $repo): ?>
        <tr>
            <td><a href="view.php?id=<?= e($repo['repo_id']) ?>"><?= e($repo['github_full_name'] ?? $repo['name']) ?></a></td>
            <td><?= e($repo['project']) ?></td>
            <td><?= e($repo['is_demo'] ? 'Offline demo' : ($repo['last_synced_at'] ?? 'Never')) ?></td>
        </tr>
    <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
<?php page_footer(); ?>
