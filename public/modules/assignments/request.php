<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../services/assignments.php';
$viewer = require_login();
require_post();
$issueId = input_id($_POST, 'issue_id');
$data = accessible_issue($issueId, $viewer['user_id']);
if (!can_request_assignment($viewer, $data['repository'])) {
    abort_page(403, 'A verified GitHub account is required for live issues. Sample accounts can request demo issues.');
}
try {
    submit_assignment_request($issueId, $viewer['user_id']);
    log_activity($viewer['user_id'], 'ASSIGNMENT_REQUESTED', 'ISSUE', $issueId, 'Requested "' . $data['issue']['title'] . '"');
    notify_org_permission($data['repository']['org_id'], 'ISSUE_ASSIGN', $viewer['user_id'], 'ASSIGNMENT_REQUESTED',
        $viewer['username'] . ' requested "' . $data['issue']['title'] . '"', 'ISSUE', $issueId);
    flash('Assignment requested. A maintainer can review it.');
} catch (DomainException $error) {
    flash($error->getMessage());
}
redirect('/modules/repositories/issue.php?id=' . $issueId);
