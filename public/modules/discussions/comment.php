<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../services/discussions.php';
$viewer = require_login();
require_post();
$data = accessible_discussion(input_id($_POST, 'discussion_id'), $viewer['user_id']);
$discussionId = $data['discussion']['discussion_id'];
if (!can_participate($viewer, $data['repository'])) {
    abort_page(403, 'Sample accounts post only in demo repositories, and real accounts only in real ones.');
}
$parentId = input($_POST, 'parent_comment_id') === '' ? null : input_id($_POST, 'parent_comment_id');
$anchor = '';
try {
    $commentId = add_comment($data['discussion'], $viewer, input($_POST, 'body'), $parentId);
    flash('Comment posted.');
    $anchor = '#comment-' . $commentId;
} catch (DomainException $error) {
    flash($error->getMessage());
}
redirect('/modules/discussions/view.php?id=' . $discussionId . $anchor);
