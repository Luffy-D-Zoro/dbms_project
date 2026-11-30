<?php
require __DIR__ . '/../../../includes/bootstrap.php';
$viewer = require_login();
$logs = db_all(
    'SELECT action, entity_type, entity_id, details, ip_address, created_at FROM activity_logs
     WHERE user_id = ? ORDER BY created_at DESC, log_id DESC LIMIT 100',
    [$viewer['user_id']]
);
page_header('My activity', $viewer);
?>
<p><a href="/modules/discussions/">Discussions</a> · <a href="notifications.php">Notifications</a></p>
<p>Your last 100 recorded actions. Activity records are kept even if an account is removed.</p>
<?php if (!$logs): ?><p>No activity recorded yet.</p><?php endif; ?>
<?php if ($logs): ?>
<div class="table-scroll"><table>
    <thead><tr><th scope="col">Time (UTC)</th><th scope="col">Action</th><th scope="col">Details</th><th scope="col">IP address</th></tr></thead>
    <tbody><?php foreach ($logs as $row): ?>
        <?php $link = target_link($row['entity_type'], $row['entity_id']); ?>
        <tr>
            <td><?= e($row['created_at']) ?></td>
            <td><?= e(ucfirst(strtolower(str_replace('_', ' ', $row['action'])))) ?></td>
            <td><?php if ($link): ?><a href="<?= e($link) ?>"><?= e($row['details']) ?></a><?php else: ?><?= e($row['details']) ?><?php endif; ?></td>
            <td><?= e($row['ip_address'] ?? '—') ?></td>
        </tr>
    <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
<?php page_footer(); ?>
