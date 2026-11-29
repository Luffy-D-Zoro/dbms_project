<?php

function accessible_issue(int $issueId, int $userId): array
{
    $issue = db_one('SELECT * FROM issues WHERE issue_id = ?', [$issueId]);
    if (!$issue) {
        abort_page(404, 'Issue not found.');
    }
    $repo = accessible_repository($issue['repo_id'], $userId);
    return ['issue' => $issue, 'repository' => $repo];
}

function can_request_assignment(array $viewer, array $repo): bool
{
    if ($repo['is_demo']) {
        return (bool) $viewer['is_demo'] && app_config()['demo_enabled'];
    }
    return !$viewer['is_demo'] && !empty($viewer['github_user_id']) && !empty($repo['github_repo_id']);
}

function active_issue_assignment(int $issueId): ?array
{
    return db_one(
        "SELECT assignment_id, user_id, due_date FROM assignments
         WHERE issue_id = ? AND status = 'ASSIGNED'",
        [$issueId]
    );
}

function submit_assignment_request(int $issueId, int $userId): void
{
    db()->begin_transaction();
    try {
        // Requests, approvals, and future direct assignments must lock the issue first.
        $issue = db_one('SELECT status FROM issues WHERE issue_id = ? FOR UPDATE', [$issueId]);
        if (($issue['status'] ?? '') !== 'OPEN' || active_issue_assignment($issueId)) {
            throw new DomainException('The issue is no longer available for an assignment.');
        }
        if (db_one('SELECT request_id FROM assignment_requests WHERE issue_id = ? AND user_id = ?', [$issueId, $userId])) {
            throw new DomainException('You already requested this issue. See your status under Assignments.');
        }
        db_run('INSERT INTO assignment_requests (issue_id, user_id) VALUES (?, ?)', [$issueId, $userId]);
        db()->commit();
    } catch (Throwable $error) {
        db()->rollback();
        throw $error;
    }
}

function review_assignment_request(int $requestId, int $issueId, int $reviewerId, string $decision, ?string $deadline): void
{
    db()->begin_transaction();
    try {
        $issue = db_one('SELECT status FROM issues WHERE issue_id = ? FOR UPDATE', [$issueId]);
        $request = db_one(
            "SELECT user_id, status FROM assignment_requests WHERE request_id = ? AND issue_id = ? FOR UPDATE",
            [$requestId, $issueId]
        );
        if (($request['status'] ?? '') !== 'PENDING') {
            throw new DomainException('This request has already been decided.');
        }
        if ($request['user_id'] === $reviewerId) {
            throw new DomainException('Another maintainer must review your request.');
        }
        $assignmentId = null;
        if ($decision === 'APPROVED') {
            if (($issue['status'] ?? '') !== 'OPEN' || active_issue_assignment($issueId)) {
                throw new DomainException('Only available open issues can be assigned.');
            }
            db_run('INSERT INTO assignments (issue_id, user_id, assigned_by, due_date) VALUES (?, ?, ?, ?)',
                [$issueId, $request['user_id'], $reviewerId, $deadline]);
            $assignmentId = db()->insert_id;
        }
        db_run('UPDATE assignment_requests SET status = ?, reviewed_by = ?, reviewed_at = UTC_TIMESTAMP(),
                assignment_id = ? WHERE request_id = ?', [$decision, $reviewerId, $assignmentId, $requestId]);
        if ($decision === 'APPROVED') {
            // A Phase 1 issue has one active assignee.
            db_run("UPDATE assignment_requests SET status = 'REJECTED', reviewed_by = ?, reviewed_at = UTC_TIMESTAMP()
                    WHERE issue_id = ? AND status = 'PENDING'", [$reviewerId, $issueId]);
        }
        db()->commit();
    } catch (Throwable $error) {
        db()->rollback();
        throw $error;
    }
}
