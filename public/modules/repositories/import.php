<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../services/github.php';
$viewer = require_login();
$project = accessible_project(input_id($_GET, 'project'), $viewer['user_id']);
require_org_permission($viewer['user_id'], $project['org_id'], 'REPO_CREATE');
if ($viewer['is_demo']) {
    abort_page(403, 'Sample accounts cannot import GitHub repositories.');
}

$error = '';
$url = input($_POST, 'url');
$connected = $viewer['github_user_id'] && !empty($_SESSION['github_token']);
if (is_post()) {
    require_post();
    $path = github_repository_path($url);
    if (!$path) {
        $error = 'Enter a public GitHub repository URL, for example https://github.com/owner/project.';
    } else {
        try {
            $repo = github_owned_repository($path, $viewer);
            db_run(
                'INSERT INTO repositories (project_id, name, url, default_branch, github_repo_id,
                    github_owner_id, github_full_name, description) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$project['project_id'], $repo['name'], $repo['url'], $repo['default_branch'], $repo['id'],
                    $repo['owner_id'], $repo['full_name'], $repo['description']]
            );
            $newRepoId = db()->insert_id;
            log_activity($viewer['user_id'], 'REPO_IMPORTED', 'REPO', $newRepoId, 'Imported ' . $repo['full_name']);
            flash('Repository ownership verified and metadata imported. Use Sync from GitHub to load issues and pull requests.');
            redirect('/modules/repositories/view.php?id=' . $newRepoId);
        } catch (mysqli_sql_exception $problem) {
            if ($problem->getCode() !== 1062) {
                throw $problem;
            }
            $error = 'This GitHub repository is already imported, or its name is already used in this project.';
        } catch (RuntimeException $problem) {
            $error = $problem->getMessage();
        }
    }
}
page_header('Import a GitHub repository', $viewer);
?>
<p>Project <a href="/modules/projects/view.php?id=<?= e($project['project_id']) ?>"><?= e($project['name']) ?></a></p>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($connected): ?>
<form method="post" class="fields">
    <?= csrf_field() ?>
    <label>Public GitHub repository URL <input type="url" name="url" value="<?= e($url) ?>" maxlength="255" required></label>
    <button>Verify and import</button>
</form>
<?php else: ?>
<p><a href="/modules/users/">Connect GitHub from My account</a> to verify repository ownership.</p>
<?php endif; ?>
<?php page_footer(); ?>
