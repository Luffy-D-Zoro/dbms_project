<?php
require __DIR__ . '/../../../includes/bootstrap.php';
$viewer = require_login();
$project = accessible_project(input_id($_GET, 'id'), $viewer['user_id']);
$member = organization_role($viewer['user_id'], $project['org_id']);
$repos = db_all(
    "SELECT repo_id, name, is_demo FROM repositories
     WHERE project_id = ? AND (visibility = 'PUBLIC' OR ? IS NOT NULL) AND (is_demo = 0 OR ? = 1)
     ORDER BY name",
    [$project['project_id'], $member, (int) app_config()['demo_enabled']]
);
$canImport = !$viewer['is_demo'] && has_org_permission($viewer['user_id'], $project['org_id'], 'REPO_CREATE');
page_header($project['name'], $viewer);
?>
<p><a href="/modules/projects/?org=<?= e($project['org_id']) ?>"><?= e($project['organization']) ?></a> · <?= e(ucfirst(strtolower($project['visibility']))) ?> project</p>
<p><?= e($project['description']) ?></p>
<h2>Repositories</h2>
<?php if ($canImport): ?><p><a href="/modules/repositories/import.php?project=<?= e($project['project_id']) ?>">Import a GitHub repository</a></p><?php endif; ?>
<?php if (!$repos): ?><p>No repositories are visible in this project.</p><?php endif; ?>
<?php if ($repos): ?>
<ul>
<?php foreach ($repos as $repo): ?>
    <li><a href="/modules/repositories/view.php?id=<?= e($repo['repo_id']) ?>"><?= e($repo['name']) ?></a><?= $repo['is_demo'] ? ' (offline demo)' : '' ?></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<?php page_footer(); ?>
