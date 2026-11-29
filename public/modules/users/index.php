<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../services/github.php';
$viewer = require_login();
page_header('My account', $viewer);
?>
<dl>
    <dt>Username</dt><dd><?= e($viewer['username']) ?></dd>
    <dt>Email</dt><dd><?= e($viewer['email']) ?></dd>
    <dt>GitHub identity</dt><dd><?= $viewer['github_user_id'] ? e($viewer['github_username']) . ' (verified)' : 'Unlinked' ?></dd>
</dl>
<?php if ($viewer['is_demo']): ?>
    <p>Sample accounts use fictional repositories and cannot connect to GitHub.</p>
<?php elseif (!github_configured()): ?>
    <p>GitHub linking is unavailable until the local OAuth app is configured.</p>
<?php else: ?>
    <p>Connect or reconnect to GitHub before importing or synchronizing repositories in this session.</p>
    <form action="/auth/github_login.php" method="post">
        <?= csrf_field() ?>
        <button><?= $viewer['github_user_id'] ? 'Reconnect GitHub Account' : 'Connect GitHub Account' ?></button>
        <button name="organization" value="1">Connect with organization read access</button>
    </form>
<?php endif; ?>
<?php page_footer(); ?>
