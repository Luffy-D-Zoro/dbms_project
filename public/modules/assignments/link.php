<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../services/assignments.php';
$viewer = require_login();
require_post();

$assignmentId = input_id($_POST, 'assignment_id');
$prId = input_id($_POST, 'pr_id');
$assignment = db_one('SELECT issue_id, user_id FROM assignments WHERE assignment_id = ?', [$assignmentId]);
if (!$assignment || $assignment['user_id'] !== $viewer['user_id']) {
    abort_page(403, 'Only the assignee can link a pull request.');
}
$data = accessible_issue($assignment['issue_id'], $viewer['user_id']);

try {
    $completed = link_assignment_pr($assignmentId, $assignment['issue_id'], $data['repository'], $viewer, $prId);
    flash($completed ? 'Pull request linked. The merge completed your assignment.' : 'Pull request linked.');
} catch (DomainException $error) {
    flash($error->getMessage());
}
redirect('/modules/assignments/');
