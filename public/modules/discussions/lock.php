<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../services/discussions.php';
$viewer = require_login();
require_post();
$data = accessible_discussion(input_id($_POST, 'discussion_id'), $viewer['user_id']);
if (!can_moderate($viewer, $data['repository'])) {
    abort_page(403, 'Only maintainers of this organization can lock a discussion.');
}
$locked = input($_POST, 'locked') === '1';
set_discussion_lock($data['discussion'], $viewer, $locked);
flash($locked ? 'Discussion locked. New comments are blocked.' : 'Discussion unlocked.');
redirect('/modules/discussions/view.php?id=' . $data['discussion']['discussion_id']);
