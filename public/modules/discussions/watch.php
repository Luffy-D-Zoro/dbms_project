<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../services/discussions.php';
$viewer = require_login();
require_post();
$targetType = input($_POST, 'target_type');
$targetId = input_id($_POST, 'target_id');
if ($targetType === 'REPO') {
    $repo = accessible_repository($targetId, $viewer['user_id']);
    $back = '/modules/discussions/?repo=' . $targetId;
} elseif ($targetType === 'DISCUSSION') {
    $repo = accessible_discussion($targetId, $viewer['user_id'])['repository'];
    $back = '/modules/discussions/view.php?id=' . $targetId;
} else {
    abort_page(400, 'Unknown watch target.');
}
if (!can_participate($viewer, $repo)) {
    abort_page(403, 'Sample accounts watch only demo repositories, and real accounts only real ones.');
}
if (input($_POST, 'watch') === '1') {
    watch_target($viewer['user_id'], $targetType, $targetId);
    flash('Watching. You will get notifications for new activity.');
} else {
    unwatch_target($viewer['user_id'], $targetType, $targetId);
    flash('You stopped watching.');
}
redirect($back);
