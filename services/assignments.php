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
        "SELECT a.assignment_id, a.user_id, a.due_date, u.username
         FROM assignments a JOIN users u ON u.user_id = a.user_id
         WHERE a.issue_id = ? AND a.status = 'ASSIGNED'",
        [$issueId]
    );
}

function issue_github_assignees(int $issueId): array
{
    return db_all(
        'SELECT github_user_id, github_login FROM issue_github_assignees WHERE issue_id = ? ORDER BY github_login',
        [$issueId]
    );
}

function is_github_issue_assignee(array $assignees, ?string $githubId): bool
{
    foreach ($assignees as $assignee) {
        if ((string) $assignee['github_user_id'] === $githubId) {
            return true;
        }
    }
    return false;
}

// Call only after locking the issue. Synchronization takes the same issue lock.
function require_assignable_issue(int $issueId, ?array $issue, int $userId, bool $claimGithub = false): void
{
    if (($issue['status'] ?? '') !== 'OPEN' || active_issue_assignment($issueId)) {
        throw new DomainException('Only open issues without an active local assignment can be claimed.');
    }
    if ($issue['github_issue_id'] && !$issue['github_assignees_synced']) {
        throw new DomainException('Synchronize GitHub assignees for this issue before assigning it.');
    }

    $assignees = issue_github_assignees($issueId);
    if ($assignees || $claimGithub) {
        $user = db_one("SELECT github_user_id FROM users WHERE user_id = ? AND status = 'ACTIVE' AND is_demo = 0",
            [$userId]);
        $githubId = $user['github_user_id'] ?? null;
        if (!is_github_issue_assignee($assignees, $githubId === null ? null : (string) $githubId)) {
            if ($claimGithub) {
                throw new DomainException('Only a verified GitHub assignee can claim this issue directly.');
            }
            throw new DomainException('This issue is reserved for its GitHub assignees.');
        }
    }
}

function submit_assignment_request(int $issueId, int $userId): void
{
    db()->begin_transaction();
    try {
        $issue = db_one('SELECT status, github_issue_id, github_assignees_synced FROM issues WHERE issue_id = ? FOR UPDATE',
            [$issueId]);
        require_assignable_issue($issueId, $issue, $userId);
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

function record_assignment_decision(array $request, int $issueId, int $reviewerId, string $decision, ?int $assignmentId): void
{
    db_run('UPDATE assignment_requests SET status = ?, reviewed_by = ?, reviewed_at = UTC_TIMESTAMP(),
            assignment_id = ? WHERE request_id = ?', [$decision, $reviewerId, $assignmentId, $request['request_id']]);
    db_run(
        "INSERT INTO notifications (user_id, type, message, target_type, target_id)
         VALUES (?, 'ASSIGNMENT_DECISION', ?, 'ISSUE', ?)",
        [$request['user_id'], 'Your assignment request was ' . strtolower($decision) . '.', $issueId]
    );
}

// The caller already holds the issue lock and has checked the assignee's eligibility.
function create_issue_assignment(int $issueId, int $userId, int $reviewerId, ?string $deadline, ?array $request): void
{
    db_run('INSERT INTO assignments (issue_id, user_id, assigned_by, due_date) VALUES (?, ?, ?, ?)',
        [$issueId, $userId, $reviewerId, $deadline]);
    $assignmentId = db()->insert_id;
    if ($request) {
        record_assignment_decision($request, $issueId, $reviewerId, 'APPROVED', $assignmentId);
    }

    db_run(
        "INSERT INTO notifications (user_id, type, message, target_type, target_id)
         SELECT user_id, 'ASSIGNMENT_DECISION', 'Your request was rejected because the issue was assigned.', 'ISSUE', issue_id
         FROM assignment_requests WHERE issue_id = ? AND status = 'PENDING'",
        [$issueId]
    );
    db_run("UPDATE assignment_requests SET status = 'REJECTED', reviewed_by = ?, reviewed_at = UTC_TIMESTAMP()
            WHERE issue_id = ? AND status = 'PENDING'", [$reviewerId, $issueId]);
}

function assign_issue_to_self(int $issueId, int $userId, ?string $deadline, bool $claimGithub): void
{
    db()->begin_transaction();
    try {
        $issue = db_one('SELECT status, github_issue_id, github_assignees_synced FROM issues WHERE issue_id = ? FOR UPDATE',
            [$issueId]);
        require_assignable_issue($issueId, $issue, $userId, $claimGithub);
        $pending = db_one(
            "SELECT request_id, user_id FROM assignment_requests
             WHERE issue_id = ? AND user_id = ? AND status = 'PENDING' FOR UPDATE",
            [$issueId, $userId]
        );
        create_issue_assignment($issueId, $userId, $userId, $deadline, $pending);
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
        $issue = db_one('SELECT status, github_issue_id, github_assignees_synced FROM issues WHERE issue_id = ? FOR UPDATE',
            [$issueId]);
        $request = db_one(
            'SELECT request_id, user_id, status FROM assignment_requests WHERE request_id = ? AND issue_id = ? FOR UPDATE',
            [$requestId, $issueId]
        );
        if (($request['status'] ?? '') !== 'PENDING') {
            throw new DomainException('This request has already been decided.');
        }
        if (!in_array($decision, ['APPROVED', 'REJECTED'], true)) {
            throw new DomainException('Invalid assignment decision.');
        }
        if ($request['user_id'] === $reviewerId) {
            throw new DomainException('Use Assign to myself on the issue page to assign this work to yourself.');
        }
        if ($decision === 'APPROVED') {
            require_assignable_issue($issueId, $issue, $request['user_id']);
            create_issue_assignment($issueId, $request['user_id'], $reviewerId, $deadline, $request);
        } else {
            record_assignment_decision($request, $issueId, $reviewerId, $decision, null);
        }
        db()->commit();
    } catch (Throwable $error) {
        db()->rollback();
        throw $error;
    }
}

// The SQL runs inside a transaction that already holds the repository lock.
function complete_merged_assignments(int $repoId): int
{
    $ready = db_all(
        "SELECT a.assignment_id, a.user_id, pr.pr_id, pr.merged_at
         FROM assignments a
         JOIN issues i ON i.issue_id = a.issue_id
         JOIN repositories r ON r.repo_id = i.repo_id
         JOIN pull_requests pr ON pr.pr_id = a.linked_pr_id AND pr.repo_id = i.repo_id
         JOIN pr_issue_relations link ON link.pr_id = pr.pr_id AND link.issue_id = i.issue_id
         JOIN users u ON u.user_id = a.user_id
         WHERE r.repo_id = ? AND a.status = 'ASSIGNED' AND pr.status = 'MERGED'
           AND ((r.is_demo = 1 AND u.is_demo = 1 AND pr.author_id = u.user_id)
             OR (r.is_demo = 0 AND u.is_demo = 0 AND pr.github_pr_id IS NOT NULL AND pr.github_author_id = u.github_user_id))
         ORDER BY a.assignment_id FOR UPDATE",
        [$repoId]
    );

    foreach ($ready as $row) {
        db_run("UPDATE assignments SET status = 'COMPLETED' WHERE assignment_id = ?", [$row['assignment_id']]);
        $key = [$row['user_id'], $repoId, $row['pr_id']];
        $alreadyRecorded = db_one(
            "SELECT contribution_id FROM contributions WHERE user_id = ? AND repo_id = ?
             AND pr_id = ? AND type = 'PR_MERGED' LIMIT 1",
            $key
        );
        if (!$alreadyRecorded) {
            db_run(
                "INSERT INTO contributions (user_id, repo_id, pr_id, type, description, contributed_at)
                 VALUES (?, ?, ?, 'PR_MERGED', 'Completed an assignment with a merged pull request',
                         COALESCE(?, UTC_TIMESTAMP()))",
                [...$key, $row['merged_at']]
            );
        }
    }
    return count($ready);
}

function link_assignment_pr(int $assignmentId, int $issueId, array $repo, array $viewer, int $prId): bool
{
    db()->begin_transaction();
    try {
        // Match snapshot lock order so a merge and a link cannot miss each other.
        db_one('SELECT repo_id FROM repositories WHERE repo_id = ? FOR UPDATE', [$repo['repo_id']]);
        db_one('SELECT issue_id FROM issues WHERE issue_id = ? AND repo_id = ? FOR UPDATE', [$issueId, $repo['repo_id']]);
        $assignment = db_one(
            'SELECT user_id, status, linked_pr_id FROM assignments WHERE assignment_id = ? AND issue_id = ? FOR UPDATE',
            [$assignmentId, $issueId]
        );
        if (!$assignment || $assignment['user_id'] !== $viewer['user_id'] || $assignment['status'] !== 'ASSIGNED') {
            throw new DomainException('Only the contributor with the active assignment can link a pull request.');
        }
        if ($assignment['linked_pr_id']) {
            throw new DomainException('This assignment already has a linked pull request.');
        }
        $pr = db_one(
            'SELECT author_id, github_author_id, github_pr_id, status FROM pull_requests WHERE pr_id = ? AND repo_id = ? FOR UPDATE',
            [$prId, $repo['repo_id']]
        );
        if (!$pr || !can_request_assignment($viewer, $repo)) {
            throw new DomainException('Choose a pull request from the assignment repository.');
        }

        if ($repo['is_demo']) {
            $ownPr = $pr['author_id'] === $viewer['user_id'];
        } else {
            $ownPr = $pr['github_pr_id'] && $pr['github_author_id']
                && (string) $pr['github_author_id'] === (string) $viewer['github_user_id'];
        }
        if (!$ownPr || !in_array($pr['status'], ['OPEN', 'APPROVED', 'MERGED'], true)) {
            throw new DomainException('Choose your own open or merged pull request.');
        }
        if (db_one('SELECT assignment_id FROM assignments WHERE linked_pr_id = ?', [$prId])) {
            throw new DomainException('This pull request already belongs to an assignment.');
        }

        db_run('UPDATE assignments SET linked_pr_id = ? WHERE assignment_id = ?', [$prId, $assignmentId]);
        db_run("INSERT INTO pr_issue_relations (pr_id, issue_id, relation_type) VALUES (?, ?, 'FIXES')
                ON DUPLICATE KEY UPDATE issue_id = VALUES(issue_id)", [$prId, $issueId]);
        $merged = $pr['status'] === 'MERGED';
        if ($merged) {
            complete_merged_assignments($repo['repo_id']);
        }
        db()->commit();
        return $merged;
    } catch (Throwable $error) {
        db()->rollback();
        throw $error;
    }
}
