<?php
require __DIR__ . '/../includes/bootstrap.php';

if (current_user()) {
    redirect('/dashboard.php');
}

$error = '';
$username = input($_POST, 'username');
$email = input($_POST, 'email');
if (is_post()) {
    require_post();
    $password = $_POST['password'] ?? null;
    if (!preg_match('/^[a-zA-Z0-9_-]{3,50}$/D', $username)) {
        $error = 'Use 3–50 letters, numbers, underscores or hyphens for the username.';
    } elseif (strlen($email) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email address.';
    } elseif (!is_string($password) || strlen($password) < 8 || strlen($password) > 72 || str_contains($password, "\0")) {
        $error = 'Use a password between 8 and 72 bytes.';
    } else {
        try {
            db_run('INSERT INTO users (username, email, password_hash) VALUES (?, ?, ?)',
                [$username, $email, password_hash($password, PASSWORD_DEFAULT)]);
            log_activity(db()->insert_id, 'USER_REGISTERED', 'USER', db()->insert_id, 'Registered as ' . $username);
            flash('Account created. Log in with your email and password.');
            redirect('/login.php');
        } catch (mysqli_sql_exception $errorInfo) {
            if ($errorInfo->getCode() !== 1062) {
                throw $errorInfo;
            }
            $error = 'This username or email is already registered.';
        }
    }
}

page_header('Register');
?>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form method="post" class="fields">
    <?= csrf_field() ?>
    <label>Username <input name="username" value="<?= e($username) ?>" maxlength="50" autocomplete="username" required></label>
    <label>Email <input type="email" name="email" value="<?= e($email) ?>" maxlength="120" autocomplete="email" required></label>
    <label>Password <input type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
    <button>Create account</button>
</form>
<?php page_footer(); ?>
