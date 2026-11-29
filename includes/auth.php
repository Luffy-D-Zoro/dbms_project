<?php

function current_user(): ?array
{
    if (!isset($_SESSION['user_id'])) {
        return null;
    }

    $user = db_one(
        "SELECT user_id, username, email, github_user_id, github_username, is_demo
         FROM users WHERE user_id = ? AND status = 'ACTIVE'",
        [$_SESSION['user_id']]
    );
    if (!$user || ($user['is_demo'] && !app_config()['demo_enabled'])) {
        unset($_SESSION['user_id'], $_SESSION['github_token'], $_SESSION['github_oauth']);
        return null;
    }
    return $user;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        flash('Log in to access the platform.');
        redirect('/login.php');
    }
    return $user;
}

function start_login(int $userId): void
{
    db_run('UPDATE users SET last_login = CURRENT_TIMESTAMP WHERE user_id = ?', [$userId]);
    session_regenerate_id(true);
    $_SESSION = ['user_id' => $userId];
}

function end_login(): void
{
    $_SESSION = [];
    $cookie = session_get_cookie_params();
    setcookie(session_name(), '', time() - 3600, $cookie['path'], $cookie['domain'], $cookie['secure'], $cookie['httponly']);
    session_destroy();
}
