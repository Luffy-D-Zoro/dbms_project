<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../services/github.php';
$viewer = require_login();
$profile = db_one('SELECT full_name, bio, location, website FROM profiles WHERE user_id = ?', [$viewer['user_id']]);
$roles = db_all(
    "SELECT o.name AS organization, r.name AS role FROM memberships m
     JOIN organizations o ON o.org_id = m.org_id JOIN roles r ON r.role_id = m.role_id
     WHERE m.user_id = ? AND m.status = 'ACTIVE' ORDER BY o.name",
    [$viewer['user_id']]
);
$error = '';
if (is_post()) {
    require_post();
    $profile = [
        'full_name' => input($_POST, 'full_name'),
        'bio' => input($_POST, 'bio'),
        'location' => input($_POST, 'location'),
        'website' => input($_POST, 'website'),
    ];
    $website = $profile['website'];
    if ($profile['full_name'] === '' || strlen($profile['full_name']) > 100 || strlen($profile['bio']) > 2000
        || strlen($profile['location']) > 100 || strlen($website) > 255
        || ($website !== '' && (!filter_var($website, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $website)))) {
        $error = 'Enter a name and use a valid HTTP or HTTPS website address. Check the field lengths.';
    } else {
        db_run(
            'INSERT INTO profiles (user_id, full_name, bio, location, website) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE full_name = VALUES(full_name), bio = VALUES(bio),
                                     location = VALUES(location), website = VALUES(website)',
            [$viewer['user_id'], $profile['full_name'], $profile['bio'], $profile['location'], $website]
        );
        flash('Profile saved.');
        redirect('/modules/users/');
    }
}
page_header('My account', $viewer);
?>
<dl>
    <dt>Username</dt><dd><?= e($viewer['username']) ?></dd>
    <dt>Email</dt><dd><?= e($viewer['email']) ?></dd>
    <dt>GitHub identity</dt><dd><?= $viewer['github_user_id'] ? e($viewer['github_username']) . ' (verified)' : 'Unlinked' ?></dd>
</dl>
<?php if ($viewer['is_demo']): ?>
    <p>Sample accounts use fictional repositories and cannot connect to GitHub.</p>
<?php elseif (!github_configured()): ?>
    <p>GitHub linking is unavailable until the local OAuth app is configured.</p>
<?php else: ?>
    <p>Connect or reconnect to GitHub before importing or synchronizing repositories in this session.</p>
    <form action="/auth/github_login.php" method="post">
        <?= csrf_field() ?>
        <button><?= $viewer['github_user_id'] ? 'Reconnect GitHub Account' : 'Connect GitHub Account' ?></button>
        <button name="organization" value="1">Connect with organization read access</button>
    </form>
<?php endif; ?>
<h2>Profile</h2>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form method="post" class="fields">
    <?= csrf_field() ?>
    <label>Full name <input name="full_name" value="<?= e($profile['full_name'] ?? '') ?>" maxlength="100" required></label>
    <label>Location <input name="location" value="<?= e($profile['location'] ?? '') ?>" maxlength="100"></label>
    <label>Website <input name="website" type="url" value="<?= e($profile['website'] ?? '') ?>" maxlength="255"></label>
    <label>Bio <textarea name="bio" rows="4" maxlength="2000"><?= e($profile['bio'] ?? '') ?></textarea></label>
    <button>Save profile</button>
</form>
<h2>Your organization roles</h2>
<?php if (!$roles): ?><p>You have no active organization memberships.</p><?php endif; ?>
<?php if ($roles): ?>
<ul><?php foreach ($roles as $entry): ?>
    <li><?= e($entry['organization']) ?> · <?= e($entry['role']) ?></li>
<?php endforeach; ?></ul>
<?php endif; ?>
<?php page_footer(); ?>
