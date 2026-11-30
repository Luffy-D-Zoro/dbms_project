<?php
require __DIR__ . '/../../../includes/bootstrap.php';
$viewer = require_login();
$orgId = input_id($_GET, 'id');
if (!organization_role($viewer['user_id'], $orgId)) {
    abort_page(403, 'Only organization members can open the roster.');
}
$org = db_one('SELECT name FROM organizations WHERE org_id = ?', [$orgId]);
$canManage = has_org_permission($viewer['user_id'], $orgId, 'ORG_MANAGE');
$error = '';
if (is_post()) {
    require_post();
    require_org_permission($viewer['user_id'], $orgId, 'ORG_MANAGE');
    $action = input($_POST, 'action');
    if ($action === 'team') {
        $name = input($_POST, 'name');
        $description = input($_POST, 'description');
        if ($name === '' || strlen($name) > 100 || strlen($description) > 2000) {
            $error = 'Enter a team name and check the field lengths.';
        } else {
            try {
                db_run('INSERT INTO teams (org_id, name, description) VALUES (?, ?, ?)', [$orgId, $name, $description]);
                flash('Team created.');
            } catch (mysqli_sql_exception $problem) {
                if ($problem->getCode() !== 1062) {
                    throw $problem;
                }
                flash('This organization already has a team with that name.');
            }
            redirect('/modules/organizations/view.php?id=' . $orgId);
        }
    } elseif ($action === 'member') {
        $username = input($_POST, 'username');
        $choice = input($_POST, 'role');
        $account = db_one("SELECT user_id FROM users WHERE username = ? AND status = 'ACTIVE' AND is_demo = ?",
            [$username, $viewer['is_demo']]);
        if (!$account || !in_array($choice, ['Maintainer', 'Contributor', 'REMOVE'], true)) {
            $error = 'Choose an active local account and a valid member action.';
        } else {
            db()->begin_transaction();
            try {
                db_one('SELECT org_id FROM organizations WHERE org_id = ? FOR UPDATE', [$orgId]);
                require_org_permission($viewer['user_id'], $orgId, 'ORG_MANAGE');
                $target = $account['user_id'];
                if (organization_role($target, $orgId) === 'Admin') {
                    throw new DomainException('Administrator memberships are fixed in this MVP.');
                }
                if ($choice === 'REMOVE') {
                    db_run("UPDATE memberships SET status = 'REMOVED' WHERE org_id = ? AND user_id = ?", [$orgId, $target]);
                    db_run('DELETE tm FROM team_members tm JOIN teams t ON t.team_id = tm.team_id WHERE t.org_id = ? AND tm.user_id = ?',
                        [$orgId, $target]);
                } else {
                    db_run(
                        "INSERT INTO memberships (org_id, user_id, role_id, status)
                         SELECT ?, ?, role_id, 'ACTIVE' FROM roles WHERE name = ?
                         ON DUPLICATE KEY UPDATE role_id = VALUES(role_id), status = 'ACTIVE'",
                        [$orgId, $target, $choice]
                    );
                }
                db()->commit();
                flash('Membership saved.');
                redirect('/modules/organizations/view.php?id=' . $orgId);
            } catch (DomainException $problem) {
                db()->rollback();
                $error = $problem->getMessage();
            } catch (Throwable $problem) {
                db()->rollback();
                throw $problem;
            }
        }
    } else {
        abort_page(400, 'Choose a roster action.');
    }
}
$members = db_all(
    "SELECT u.username, r.name AS role FROM memberships m JOIN users u ON u.user_id = m.user_id
     JOIN roles r ON r.role_id = m.role_id WHERE m.org_id = ? AND m.status = 'ACTIVE' ORDER BY u.username",
    [$orgId]
);
$teams = db_all(
    'SELECT t.name, t.description, COUNT(tm.user_id) AS members FROM teams t
     LEFT JOIN team_members tm ON tm.team_id = t.team_id WHERE t.org_id = ?
     GROUP BY t.team_id, t.name, t.description ORDER BY t.name',
    [$orgId]
);
page_header($org['name'] . ' roster', $viewer);
?>
<p><a href="/modules/projects/?org=<?= e($orgId) ?>">Organization projects</a></p>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<h2>Members</h2>
<div class="table-scroll"><table>
    <thead><tr><th>Username</th><th>Organization role</th></tr></thead>
    <tbody><?php foreach ($members as $member): ?>
        <tr><td><?= e($member['username']) ?></td><td><?= e($member['role']) ?></td></tr>
    <?php endforeach; ?></tbody>
</table></div>
<?php if ($canManage): ?>
<form method="post" class="fields">
    <?= csrf_field() ?><input type="hidden" name="action" value="member">
    <label>Existing username <input name="username" maxlength="50" required></label>
    <label>Member action <select name="role"><option>Contributor</option><option>Maintainer</option><option value="REMOVE">Remove membership</option></select></label>
    <button>Save membership</button>
</form>
<?php endif; ?>
<h2>Teams</h2>
<?php if (!$teams): ?><p>No teams yet.</p><?php endif; ?>
<?php if ($teams): ?>
<div class="table-scroll"><table>
    <thead><tr><th>Team</th><th>Description</th><th>Members</th></tr></thead>
    <tbody><?php foreach ($teams as $team): ?>
        <tr><td><?= e($team['name']) ?></td><td><?= e($team['description']) ?></td><td><?= e($team['members']) ?></td></tr>
    <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
<?php if ($canManage): ?>
<form method="post" class="fields">
    <?= csrf_field() ?><input type="hidden" name="action" value="team">
    <label>Team name <input name="name" maxlength="100" required></label>
    <label>Description <textarea name="description" maxlength="2000" rows="3"></textarea></label>
    <button>Create team</button>
</form>
<?php endif; ?>
<?php page_footer(); ?>
