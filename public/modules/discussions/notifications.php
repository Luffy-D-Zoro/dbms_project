<?php
require __DIR__ . '/../../../includes/bootstrap.php';
$viewer = require_login();
$userId = $viewer['user_id'];

if (is_post()) {
    require_post();
    db_run('UPDATE notifications SET is_read = TRUE WHERE user_id = ? AND is_read = FALSE', [$userId]);
    flash('All notifications are marked as read.');
    redirect('/modules/discussions/notifications.php');
}

$unread = unread_notification_count($userId);
$notifications = db_all(
    'SELECT type, message, target_type, target_id, is_read, created_at FROM notifications
     WHERE user_id = ? ORDER BY created_at DESC, notification_id DESC LIMIT 100',
    [$userId]
);
page_header('Notifications', $viewer);
?>
<p><a href="/modules/discussions/">Discussions</a> · <a href="activity.php">My activity</a></p>
<p>You have <strong><?= e($unread) ?></strong> unread notification<?= $unread === 1 ? '' : 's' ?>.</p>
<?php if ($unread): ?>
    <form method="post"><?= csrf_field() ?><button>Mark all as read</button></form>
<?php endif; ?>
<?php if (!$notifications): ?>
    <p>No notifications yet. Watch a repository or a discussion to hear about new activity.</p>
<?php endif; ?>
<?php if ($notifications): ?>
<div class="table-scroll"><table>
    <thead><tr><th scope="col">Status</th><th scope="col">Message</th><th scope="col">Type</th><th scope="col">Time (UTC)</th></tr></thead>
    <tbody><?php foreach ($notifications as $row): ?>
        <?php $link = target_link($row['target_type'], $row['target_id']); ?>
        <tr>
            <td><?= $row['is_read'] ? 'Read' : '<strong>Unread</strong>' ?></td>
            <td><?php if ($link): ?><a href="<?= e($link) ?>"><?= e($row['message']) ?></a><?php else: ?><?= e($row['message']) ?><?php endif; ?></td>
            <td><?= e(ucfirst(strtolower(str_replace('_', ' ', $row['type'])))) ?></td>
            <td><?= e($row['created_at']) ?></td>
        </tr>
    <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
<?php page_footer(); ?>
