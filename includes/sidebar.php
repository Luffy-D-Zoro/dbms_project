<nav aria-label="Main navigation">
    <?php if ($viewer): ?>
        <a href="/dashboard.php">Dashboard</a>
        <a href="/modules/organizations/">Organizations</a>
        <a href="/modules/projects/">Projects</a>
        <a href="/modules/repositories/">Repositories</a>
        <a href="/modules/assignments/">Assignments</a>
        <a href="/modules/discussions/">Discussions</a>
        <?php $unreadNotifications = unread_notification_count($viewer['user_id']); ?>
        <a href="/modules/discussions/notifications.php">Notifications<?= $unreadNotifications ? ' (' . e($unreadNotifications) . ')' : '' ?></a>
        <a href="/modules/users/">My account</a>
        <form action="/logout.php" method="post"><?= csrf_field() ?><button>Log out</button></form>
    <?php else: ?>
        <a href="/login.php">Log in</a>
        <a href="/register.php">Register</a>
    <?php endif; ?>
</nav>
