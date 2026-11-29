<?php
// Copy to config/.env.php (ignored by Git) and fill in local values.
return [
    'db_host' => 'localhost',
    'db_port' => 3306,
    'db_socket' => null,
    'db_name' => 'oss_phase1',
    'db_user' => 'oss_app',
    'db_password' => 'change-this-local-password',
    'demo_enabled' => false,
    'github_client_id' => '',
    'github_client_secret' => '',
    'github_callback_url' => 'http://127.0.0.1:8000/auth/github_callback.php',
];
