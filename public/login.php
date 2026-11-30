<?php
require __DIR__ . '/../includes/bootstrap.php';

if (current_user()) {
    redirect('/dashboard.php');
}

$error = '';
$email = input($_POST, 'email');
if (is_post()) {
    require_post();
    $password = $_POST['password'] ?? null;
    $user = db_one(
        "SELECT user_id, password_hash, is_demo FROM users WHERE email = ? AND status = 'ACTIVE'",
        [$email]
    );
    if ($user && (!$user['is_demo'] || app_config()['demo_enabled'])
        && is_string($password) && strlen($password) <= 72 && !str_contains($password, "\0")
        && password_verify($password, $user['password_hash'])) {
        start_login($user['user_id']);
        log_activity($user['user_id'], 'USER_LOGIN', 'USER', $user['user_id'], 'Logged in with email');
        redirect('/dashboard.php');
    }
    $error = 'Invalid email or password.';
}

page_header('Log in');
?>
<p>Browse projects, coordinate issue assignments, and track contributor deadlines.</p>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form method="post" class="fields">
    <?= csrf_field() ?>
    <label>Email <input type="email" name="email" value="<?= e($email) ?>" maxlength="120" autocomplete="email" required></label>
    <label>Password <input type="password" name="password" maxlength="72" autocomplete="current-password" required></label>
    <button>Log in</button>
</form>
<?php if (app_config()['demo_enabled']): ?>
    <h2>Sample accounts</h2>
    <p>Maintainer <code>maintainer@example.test</code> · Contributor <code>contributor@example.test</code></p>
    <p>Sample password for both accounts <code>CollegeDemo2026!</code></p>
<?php endif; ?>
<?php page_footer(); ?>
