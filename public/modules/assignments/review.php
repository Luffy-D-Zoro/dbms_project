<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../services/assignments.php';
$viewer = require_login();
require_post();
$requestId = input_id($_POST, 'request_id');
$request = db_one('SELECT issue_id FROM assignment_requests WHERE request_id = ?', [$requestId]);
if (!$request) {
    abort_page(404, 'Assignment request not found.');
}
$data = accessible_issue($request['issue_id'], $viewer['user_id']);
require_org_permission($viewer['user_id'], $data['repository']['org_id'], 'ISSUE_ASSIGN');
if ($viewer['is_demo'] && !$data['repository']['is_demo']) {
    abort_page(403, 'Sample accounts cannot review live assignments.');
}
$decision = input($_POST, 'decision');
$deadline = $decision === 'APPROVED' ? input($_POST, 'deadline') : '';
if (!in_array($decision, ['APPROVED', 'REJECTED'], true) || !valid_deadline($deadline)) {
    flash('Choose a decision and, when approving, use today or a future date for the deadline (UTC).');
    redirect('/modules/assignments/');
}
try {
    review_assignment_request($requestId, $request['issue_id'], $viewer['user_id'], $decision, $deadline ?: null);
    flash($decision === 'APPROVED' ? 'Assignment approved.' : 'Assignment request rejected.');
} catch (DomainException $error) {
    flash($error->getMessage());
}
redirect('/modules/assignments/');
