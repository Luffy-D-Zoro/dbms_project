<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/../services/activity.php';

ini_set('display_errors', '0');
date_default_timezone_set('UTC');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

set_exception_handler(function (Throwable $error): void {
    $status = 500;
    $message = 'An unexpected error occurred.';
    if ($error instanceof mysqli_sql_exception) {
        $status = 503;
        $message = 'The database is unavailable or could not complete the operation. Check the local setup and try again.';
    }
    // Log the error category without printing connection details or form data.
    error_log(get_class($error) . ' (' . $error->getCode() . ') at ' . $error->getFile() . ':' . $error->getLine());
    abort_page($status, $message);
});

session_name('oss_phase1');
session_start([
    'use_strict_mode' => true,
    'cookie_httponly' => true,
    'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'cookie_samesite' => 'Lax',
]);
