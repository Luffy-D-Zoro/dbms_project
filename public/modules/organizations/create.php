<?php
require __DIR__ . '/../../../includes/bootstrap.php';
$viewer = require_login();
$error = '';
$name = input($_POST, 'name');
$description = input($_POST, 'description');
if (is_post()) {
    require_post();
    if ($name === '' || strlen($name) > 100 || strlen($description) > 2000) {
        $error = 'Enter an organization name (up to 100 bytes) and a description up to 2,000 bytes.';
    } else {
        $admin = db_one("SELECT role_id FROM roles WHERE name = 'Admin'");
        if (!$admin) {
            abort_page(503, 'Load the foundation roles from database/schema.sql.');
        }
        db()->begin_transaction();
        try {
            db_run('INSERT INTO organizations (name, description, created_by) VALUES (?, ?, ?)',
                [$name, $description, $viewer['user_id']]);
            $orgId = db()->insert_id;
            db_run('INSERT INTO memberships (org_id, user_id, role_id) VALUES (?, ?, ?)',
                [$orgId, $viewer['user_id'], $admin['role_id']]);
            db()->commit();
            flash('Local organization created.');
            redirect('/modules/projects/?org=' . $orgId);
        } catch (mysqli_sql_exception $problem) {
            db()->rollback();
            if ($problem->getCode() !== 1062) {
                throw $problem;
            }
            $error = 'This organization name already exists.';
        }
    }
}
page_header('Create a local organization', $viewer);
?>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form method="post" class="fields">
    <?= csrf_field() ?>
    <label>Name <input name="name" maxlength="100" value="<?= e($name) ?>" required></label>
    <label>Description <textarea name="description" maxlength="2000" rows="3"><?= e($description) ?></textarea></label>
    <button>Create organization</button>
</form>
<?php page_footer(); ?>
