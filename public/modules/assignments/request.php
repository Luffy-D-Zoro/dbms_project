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

$action = input($_POST, 'action');
if ($action === '') {
    $action = 'request';
}
$deadline = null;
if ($action === 'self') {
    require_org_permission($viewer['user_id'], $data['repository']['org_id'], 'ISSUE_ASSIGN');
    $deadline = input($_POST, 'deadline');
    if (!valid_deadline($deadline)) {
        flash('Use today or a future date for the deadline (UTC).');
        redirect('/modules/repositories/issue.php?id=' . $issueId);
    }
}
try {
    if ($action === 'self' || $action === 'claim') {
        assign_issue_to_self($issueId, $viewer['user_id'], $deadline ?: null, $action === 'claim');
        flash('Assignment created. See your deadlines and PR links under Assignments.');
    } elseif ($action === 'request') {
        submit_assignment_request($issueId, $viewer['user_id']);
        flash('Assignment requested. A maintainer can review it.');
    } else {
        abort_page(400, 'Choose an assignment action.');
    }
} catch (DomainException $error) {
    flash($error->getMessage());
}
redirect('/modules/repositories/issue.php?id=' . $issueId);
