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
// Requests that are still pending now; approval also rejects the other pending requests for this issue.
$pendingUsers = array_column(db_all("SELECT user_id FROM assignment_requests WHERE issue_id = ? AND status = 'PENDING'",
    [$request['issue_id']]), 'user_id');
try {
    review_assignment_request($requestId, $request['issue_id'], $viewer['user_id'], $decision, $deadline ?: null);
    $issueTitle = $data['issue']['title'];
    $requester = db_one('SELECT user_id FROM assignment_requests WHERE request_id = ?', [$requestId])['user_id'];
    foreach ($pendingUsers as $pendingUser) {
        $approved = $pendingUser === $requester && $decision === 'APPROVED';
        if ($pendingUser === $requester || $decision === 'APPROVED') {
            notify_user($pendingUser, $approved ? 'ASSIGNMENT_APPROVED' : 'ASSIGNMENT_REJECTED',
                'Your request for "' . $issueTitle . '" was ' . ($approved ? 'approved' : 'rejected'), 'ISSUE', $request['issue_id']);
        }
    }
    log_activity($viewer['user_id'], 'ASSIGNMENT_' . $decision, 'ISSUE', $request['issue_id'],
        ucfirst(strtolower($decision)) . ' a request for "' . $issueTitle . '"');
    flash($decision === 'APPROVED' ? 'Assignment approved.' : 'Assignment request rejected.');
} catch (DomainException $error) {
    flash($error->getMessage());
}
redirect('/modules/assignments/');
