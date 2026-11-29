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
    flash('Assignment requested. A maintainer can review it.');
} catch (DomainException $error) {
    flash($error->getMessage());
}
redirect('/modules/repositories/issue.php?id=' . $issueId);
