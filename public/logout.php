<?php
require __DIR__ . '/../includes/bootstrap.php';
require_post();
if (isset($_SESSION['user_id'])) {
    log_activity($_SESSION['user_id'], 'USER_LOGOUT', 'USER', $_SESSION['user_id'], 'Logged out');
}
end_login();
redirect('/login.php');
