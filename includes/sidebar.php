<nav aria-label="Main navigation">
    <?php if ($viewer): ?>
        <a href="/dashboard.php">Dashboard</a>
        <a href="/modules/organizations/">Organizations</a>
        <a href="/modules/projects/">Projects</a>
        <a href="/modules/repositories/">Repositories</a>
        <a href="/modules/repositories/issues.php?status=Available">Issues</a>
        <a href="/modules/assignments/">Assignments</a>
        <a href="/modules/contributions/">Contributions</a>
        <a href="/modules/reviews/">Reviews</a>
        <a href="/modules/discussions/">Discussions</a>
        <a href="/modules/users/">My account</a>
        <form action="/logout.php" method="post"><?= csrf_field() ?><button>Log out</button></form>
    <?php else: ?>
        <a href="/login.php">Log in</a>
        <a href="/register.php">Register</a>
    <?php endif; ?>
</nav>
