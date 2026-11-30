<?php
require_once __DIR__ . '/assignments.php';
require_once __DIR__ . '/reviews_sync.php';

function github_date(mixed $value): ?string
{
    if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $value)) {
        return str_replace('T', ' ', substr($value, 0, -1));
    }
    return null;
}

// Rows missing essential identifiers or state stop the sync instead of guessing.
function github_item_fields(array $item): array
{
    $id = github_id($item['id'] ?? null);
    $number = $item['number'] ?? null;
    $title = $item['title'] ?? null;
    $state = $item['state'] ?? null;
    $updated = github_date($item['updated_at'] ?? null);
    if (!$id || !is_int($number) || $number <= 0 || !is_string($title)
        || !in_array($state, ['open', 'closed'], true) || !$updated) {
        throw new RuntimeException('GitHub returned a record with missing or invalid fields. Sync was rolled back.');
    }
    return [
        'id' => $id,
        'number' => $number,
        'title' => $title,
        'body' => $item['body'] ?? null,
        'state' => strtoupper($state),
        'author_id' => github_id($item['user']['id'] ?? null),
        'author_login' => $item['user']['login'] ?? null,
        'created' => github_date($item['created_at'] ?? null),
        'updated' => $updated,
    ];
}

// The parent issue is already locked by the snapshot transaction.
function save_github_issue_assignees(int $issueId, array $issue): void
{
    if (!array_key_exists('assignees', $issue)) {
        return;
    }
    if (!is_array($issue['assignees']) || !array_is_list($issue['assignees'])) {
        throw new RuntimeException('GitHub returned an invalid issue assignee list.');
    }

    $assignees = [];
    foreach ($issue['assignees'] as $assignee) {
        $id = github_id($assignee['id'] ?? null);
        $login = $assignee['login'] ?? null;
        if (!$id || !is_string($login) || $login === '' || strlen($login) > 100) {
            throw new RuntimeException('GitHub returned an invalid issue assignee.');
        }
        $assignees[$id] = $login;
    }

    db_run('DELETE FROM issue_github_assignees WHERE issue_id = ?', [$issueId]);
    foreach ($assignees as $id => $login) {
        db_run('INSERT INTO issue_github_assignees (issue_id, github_user_id, github_login) VALUES (?, ?, ?)',
            [$issueId, $id, $login]);
    }
    db_run('UPDATE issues SET github_assignees_synced = 1 WHERE issue_id = ?', [$issueId]);
}

function save_github_issue(int $repoId, array $issue): void
{
    $fields = github_item_fields($issue);
    $existing = db_one(
        'SELECT issue_id, github_issue_id, github_number, github_updated_at
         FROM issues WHERE repo_id = ? AND (github_issue_id = ? OR github_number = ?) FOR UPDATE',
        [$repoId, $fields['id'], $fields['number']]
    );
    $values = [$fields['title'], $fields['body'], $fields['state'], $fields['author_id'], $fields['author_login'],
        $fields['created'], github_date($issue['closed_at'] ?? null), $fields['updated']];
    if ($existing) {
        if ((string) $existing['github_issue_id'] !== $fields['id'] || $existing['github_number'] !== $fields['number']) {
            throw new RuntimeException('A GitHub issue identity conflicts with the local database. Sync was rolled back.');
        }
        if ($existing['github_updated_at'] > $fields['updated']) {
            return;
        }
        $issueId = $existing['issue_id'];
        db_run('UPDATE issues SET title = ?, body = ?, status = ?, github_author_id = ?, github_author_login = ?,
                created_at = ?, closed_at = ?, github_updated_at = ? WHERE issue_id = ?',
            [...$values, $issueId]);
    } else {
        db_run('INSERT INTO issues (title, body, status, github_author_id, github_author_login, created_at,
                closed_at, github_updated_at, repo_id, github_issue_id, github_number) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [...$values, $repoId, $fields['id'], $fields['number']]);
        $issueId = db()->insert_id;
    }
    save_github_issue_assignees($issueId, $issue);
}

function save_github_pull(int $repoId, array $pull): void
{
    $fields = github_item_fields($pull);
    $merged = github_date($pull['merged_at'] ?? null);
    $existing = db_one(
        'SELECT pr_id, github_pr_id, github_number, github_updated_at
         FROM pull_requests WHERE repo_id = ? AND (github_pr_id = ? OR github_number = ?) FOR UPDATE',
        [$repoId, $fields['id'], $fields['number']]
    );
    $values = [$fields['title'], $fields['body'], $merged ? 'MERGED' : $fields['state'],
        $fields['author_id'], $fields['author_login'], $fields['created'], $merged,
        $pull['head']['ref'] ?? null, $pull['base']['ref'] ?? null, $fields['updated']];
    if ($existing) {
        if ((string) $existing['github_pr_id'] !== $fields['id'] || $existing['github_number'] !== $fields['number']) {
            throw new RuntimeException('A GitHub pull request identity conflicts with the local database. Sync was rolled back.');
        }
        if ($existing['github_updated_at'] <= $fields['updated']) {
            db_run('UPDATE pull_requests SET title = ?, description = ?, status = ?, github_author_id = ?,
                    github_author_login = ?, created_at = ?, merged_at = ?, head_ref = ?, base_ref = ?,
                    github_updated_at = ? WHERE pr_id = ?',
                [...$values, $existing['pr_id']]);
        }
    } else {
        db_run('INSERT INTO pull_requests (title, description, status, github_author_id, github_author_login, created_at,
                merged_at, head_ref, base_ref, github_updated_at, repo_id, github_pr_id, github_number)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [...$values, $repoId, $fields['id'], $fields['number']]);
    }
}

function save_github_snapshot(int $repoId, array $remote, array $issues, array $pulls): array
{
    $limited = $issues['limited'] || $pulls['limited'];
    $issueCount = 0;
    db()->begin_transaction();
    try {
        // Lock this repository while writing the snapshot. The GitHub calls have finished.
        $locked = db_one('SELECT github_repo_id, project_id FROM repositories WHERE repo_id = ? FOR UPDATE', [$repoId]);
        if ((string) ($locked['github_repo_id'] ?? '') !== $remote['id']) {
            throw new RuntimeException('The GitHub repository no longer matches the local import.');
        }
        if (db_one('SELECT repo_id FROM repositories WHERE project_id = ? AND name = ? AND repo_id <> ?',
            [$locked['project_id'], $remote['name'], $repoId])) {
            throw new RuntimeException('The updated GitHub repository name conflicts with another repository in this project.');
        }
        foreach ($issues['items'] as $issue) {
            if (array_key_exists('pull_request', $issue)) {
                continue;
            }
            save_github_issue($repoId, $issue);
            $issueCount++;
        }
        foreach ($pulls['items'] as $pull) {
            save_github_pull($repoId, $pull);
        }
        $completed = complete_merged_assignments($repoId);
        db_run('UPDATE repositories SET github_owner_id = ?, github_full_name = ?, name = ?, url = ?,
                description = ?, default_branch = ?, last_synced_at = UTC_TIMESTAMP(), sync_limited = ? WHERE repo_id = ?',
            [$remote['owner_id'], $remote['full_name'], $remote['name'], $remote['url'], $remote['description'],
             $remote['default_branch'], (int) $limited, $repoId]);
        db()->commit();
    } catch (Throwable $error) {
        db()->rollback();
        throw $error;
    }
    return ['issue_count' => $issueCount, 'pull_count' => count($pulls['items']), 'limited' => $limited, 'completed' => $completed];
}

function synchronize_repository(array $repo, array $viewer): array
{
    if ($repo['is_demo'] || !$repo['github_repo_id']) {
        throw new RuntimeException('Only verified live imports can be synchronized.');
    }
    $remote = github_owned_repository('/repositories/' . $repo['github_repo_id'], $viewer);
    if ($remote['id'] !== (string) $repo['github_repo_id']) {
        throw new RuntimeException('The GitHub repository ID has changed.');
    }
    $path = '/repos/' . $remote['full_name'];
    $token = $_SESSION['github_token'];
    if ($remote['issues_enabled']) {
        $issues = github_recent($path . '/issues', $token);
    } else {
        $issues = [
            'items' => [],
            'limited' => false
        ];
    }
    $pulls = github_recent($path . '/pulls', $token);
    $summary = save_github_snapshot($repo['repo_id'], $remote, $issues, $pulls);
    // Save core work first. History can be unavailable while issues and PRs are usable.
    try {
        $summary['history_limited'] = synchronize_github_history($repo['repo_id'], $path, $remote['default_branch'], $token);
    } catch (mysqli_sql_exception $error) {
        throw $error;
    } catch (RuntimeException $error) {
        $summary['history_error'] = $error->getMessage();
    }
    return $summary;
}

// Advance one known fictional PR for the offline presentation.
function synchronize_demo_merge(int $repoId): int
{
    db()->begin_transaction();
    try {
        $demoRepo = db_one('SELECT is_demo FROM repositories WHERE repo_id = ? FOR UPDATE', [$repoId]);
        if (!$demoRepo || !$demoRepo['is_demo'] || !app_config()['demo_enabled']) {
            throw new RuntimeException('The demo action requires an offline repository.');
        }
        db_run(
            "UPDATE pull_requests SET status = 'MERGED', merged_at = UTC_TIMESTAMP()
             WHERE repo_id = ? AND github_number = 101 AND status = 'OPEN'
               AND EXISTS (SELECT 1 FROM assignments a WHERE a.linked_pr_id = pull_requests.pr_id AND a.status = 'ASSIGNED')",
            [$repoId]
        );
        $completed = complete_merged_assignments($repoId);
        db()->commit();
        return $completed;
    } catch (Throwable $error) {
        db()->rollback();
        throw $error;
    }
}
