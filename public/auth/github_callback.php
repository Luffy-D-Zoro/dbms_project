<?php
require __DIR__ . '/../../includes/bootstrap.php';
require __DIR__ . '/../../services/github.php';
$viewer = require_login();
$pending = $_SESSION['github_oauth'] ?? null;
unset($_SESSION['github_oauth']); // Consume the state before any network call.

if ($_SERVER['REQUEST_METHOD'] !== 'GET' || $viewer['is_demo'] || !github_configured()
    || !$pending || $pending['user_id'] !== $viewer['user_id'] || $pending['expires'] < time()
    || !hash_equals($pending['state'], input($_GET, 'state'))) {
    abort_page(403, 'GitHub verification expired or was invalid. Start again from My account.');
}
$code = input($_GET, 'code');
if ($code === '') {
    flash('GitHub authorization was cancelled or did not supply a code.');
    redirect('/modules/users/');
}

$config = app_config();
try {
    $response = github_json('https://github.com/login/oauth/access_token', ['Accept: application/json'], [
        'client_id' => $config['github_client_id'],
        'client_secret' => $config['github_client_secret'],
        'redirect_uri' => $config['github_callback_url'],
        'code' => $code,
        'code_verifier' => $pending['verifier'],
    ])['data'];
    $token = $response['access_token'] ?? '';
    if (!is_string($token) || $token === '' || preg_match('/[\r\n]/', $token)) {
        throw new RuntimeException('GitHub could not exchange the authorization code. Start a new connection.');
    }
    $identity = github_identity($token);
    // The conditional update prevents switching identities through a second session.
    db_run('UPDATE users SET github_user_id = ?, github_username = ?
            WHERE user_id = ? AND (github_user_id IS NULL OR github_user_id = ?)',
        [$identity['id'], $identity['login'], $viewer['user_id'], $identity['id']]);
    $linked = current_user();
    if ((string) ($linked['github_user_id'] ?? '') !== $identity['id']) {
        throw new RuntimeException('Reconnect with the GitHub account already linked to this local account.');
    }
    $_SESSION['github_token'] = $token;
    $_SESSION['github_scopes'] = preg_split('/[ ,]+/', (string) ($response['scope'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
    flash('GitHub account verified.');
} catch (mysqli_sql_exception $error) {
    if ($error->getCode() !== 1062) {
        throw $error;
    }
    flash('This GitHub account is already linked to another local account.');
} catch (RuntimeException $error) {
    flash($error->getMessage());
}
redirect('/modules/users/');
