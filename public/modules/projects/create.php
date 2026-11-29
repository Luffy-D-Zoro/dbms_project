<?php
require __DIR__ . '/../../../includes/bootstrap.php';
$viewer = require_login();
$orgId = input_id($_GET, 'org');
require_org_permission($viewer['user_id'], $orgId, 'REPO_CREATE');
$org = db_one('SELECT name FROM organizations WHERE org_id = ?', [$orgId]);
$name = input($_POST, 'name');
$description = input($_POST, 'description');
$visibility = is_post() ? input($_POST, 'visibility') : 'PUBLIC';
$error = '';
if (is_post()) {
    require_post();
    if ($name === '' || strlen($name) > 100 || strlen($description) > 2000
        || !in_array($visibility, ['PUBLIC', 'PRIVATE'], true)) {
        $error = 'Enter a valid name, description and visibility. Name limit is 100 bytes and description limit is 2,000 bytes.';
    } else {
        db_run('INSERT INTO projects (org_id, name, description, visibility) VALUES (?, ?, ?, ?)',
            [$orgId, $name, $description, $visibility]);
        flash('Project created.');
        redirect('/modules/projects/view.php?id=' . db()->insert_id);
    }
}
page_header('Create a project', $viewer);
?>
<p>Organization <strong><?= e($org['name']) ?></strong></p>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form method="post" class="fields">
    <?= csrf_field() ?>
    <label>Name <input name="name" maxlength="100" value="<?= e($name) ?>" required></label>
    <label>Description <textarea name="description" maxlength="2000" rows="3"><?= e($description) ?></textarea></label>
    <label>Visibility <select name="visibility">
        <option value="PUBLIC">Public</option>
        <option value="PRIVATE" <?= $visibility === 'PRIVATE' ? 'selected' : '' ?>>Private</option>
    </select></label>
    <button>Create project</button>
</form>
<?php page_footer(); ?>
