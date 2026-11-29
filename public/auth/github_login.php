<?php
require __DIR__ . '/../../includes/bootstrap.php';
require __DIR__ . '/../../services/github.php';
$viewer = require_login();
require_post();

if ($viewer['is_demo'] || !github_configured()) {
    abort_page(403, 'GitHub linking is unavailable for this account or environment.');
}

$config = app_config();
$state = bin2hex(random_bytes(32));
$verifier = bin2hex(random_bytes(32));
$_SESSION['github_oauth'] = [
    'state' => $state,
    'verifier' => $verifier,
    'user_id' => $viewer['user_id'],
    'expires' => time() + 600,
];

redirect('https://github.com/login/oauth/authorize?' . http_build_query([
    'client_id' => $config['github_client_id'],
    'redirect_uri' => $config['github_callback_url'],
    'scope' => input($_POST, 'organization') === '1' ? 'read:org' : '',
    'state' => $state,
    'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
    'code_challenge_method' => 'S256',
]));
