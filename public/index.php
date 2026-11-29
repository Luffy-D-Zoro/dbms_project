<?php
require __DIR__ . '/../includes/bootstrap.php';
if (!in_array(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), ['/', '/index.php'], true)) {
    abort_page(404, 'Page not found.');
}
redirect(current_user() ? '/dashboard.php' : '/login.php');
