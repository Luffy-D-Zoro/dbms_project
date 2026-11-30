<?php

function github_history_page(string $path, string $token): array
{
    $page = github_api($path, $token);
    if (!array_is_list($page['data'])) {
        throw new RuntimeException('GitHub returned an unexpected history list.');
    }
    return $page;
}

function save_github_history(int $repoId, ?string $default, array $branches, array $commits): void
{
    db()->begin_transaction();
    try {
        db_one('SELECT repo_id FROM repositories WHERE repo_id = ? FOR UPDATE', [$repoId]);
        foreach ($branches as $branch) {
            if (empty($branch['name'])) {
                continue;
            }
            $protected = isset($branch['protected']) ? (int) $branch['protected'] : null;
            db_run(
                'INSERT INTO branches (repo_id, name, is_protected) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE is_protected = VALUES(is_protected)',
                [$repoId, $branch['name'], $protected]
            );
        }
        if ($default && $commits) {
            // This branch name comes from the repository metadata, even if outside the branch page.
            db_run(
                'INSERT INTO branches (repo_id, name, is_protected) VALUES (?, ?, NULL)
                 ON DUPLICATE KEY UPDATE name = VALUES(name)',
                [$repoId, $default]
            );
            $branch = db_one('SELECT branch_id FROM branches WHERE repo_id = ? AND name = ?', [$repoId, $default]);
            foreach ($commits as $commit) {
                $hash = $commit['sha'] ?? '';
                $message = $commit['commit']['message'] ?? null;
                if (!preg_match('/^[0-9a-f]{40}$/D', $hash) || !is_string($message)) {
                    continue;
                }
                $author = $commit['commit']['author'] ?? [];
                $updated = github_date($commit['commit']['committer']['date'] ?? null);
                db_run(
                    'INSERT INTO commits (branch_id, commit_hash, message, committed_at, github_author_login, author_name)
                     VALUES (?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE message = VALUES(message), committed_at = VALUES(committed_at),
                         github_author_login = VALUES(github_author_login), author_name = VALUES(author_name)',
                    [$branch['branch_id'], $hash, $message, $updated, $commit['author']['login'] ?? null, $author['name'] ?? null]
                );
            }
        }
        db()->commit();
    } catch (Throwable $error) {
        db()->rollback();
        throw $error;
    }
}

function save_github_pr_history(int $repoId, int $prId, array $reviews, array $comments): bool
{
    $limited = $reviews['has_next'] || $comments['has_next'];
    db()->begin_transaction();
    try {
        db_one('SELECT repo_id FROM repositories WHERE repo_id = ? FOR UPDATE', [$repoId]);
        foreach ($reviews['data'] as $review) {
            $reviewId = github_id($review['id'] ?? null);
            $state = $review['state'] ?? '';
            if (!$reviewId || !in_array($state, ['APPROVED', 'CHANGES_REQUESTED', 'COMMENTED', 'DISMISSED', 'PENDING'], true)) {
                $limited = true;
                continue;
            }
            db_run(
                'INSERT INTO reviews (pr_id, github_review_id, github_reviewer_id, github_reviewer_login, state, body, submitted_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE github_reviewer_id = VALUES(github_reviewer_id),
                     github_reviewer_login = VALUES(github_reviewer_login), state = VALUES(state), body = VALUES(body),
                     submitted_at = VALUES(submitted_at)',
                [$prId, $reviewId, github_id($review['user']['id'] ?? null), $review['user']['login'] ?? null,
                 $state, $review['body'] ?? null, github_date($review['submitted_at'] ?? null)]
            );
        }
        foreach ($comments['data'] as $comment) {
            $commentId = github_id($comment['id'] ?? null);
            $reviewId = github_id($comment['pull_request_review_id'] ?? null);
            $parent = null;
            if ($reviewId) {
                $parent = db_one('SELECT review_id FROM reviews WHERE pr_id = ? AND github_review_id = ?', [$prId, $reviewId]);
            }
            if (!$commentId || !$parent || !is_string($comment['body'] ?? null) || empty($comment['path'])) {
                $limited = true;
                continue;
            }
            db_run(
                'INSERT INTO review_comments (review_id, github_comment_id, file_path, line_number, comment_text, created_at, github_author_login)
                 VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE file_path = VALUES(file_path), line_number = VALUES(line_number),
                     comment_text = VALUES(comment_text), github_author_login = VALUES(github_author_login)',
                [$parent['review_id'], $commentId, $comment['path'], $comment['line'] ?? null,
                 $comment['body'], github_date($comment['created_at'] ?? null), $comment['user']['login'] ?? null]
            );
        }
        db_run('UPDATE pull_requests SET reviews_synced_at = UTC_TIMESTAMP(), reviews_limited = ? WHERE pr_id = ? AND repo_id = ?',
            [(int) $limited, $prId, $repoId]);
        db()->commit();
    } catch (Throwable $error) {
        db()->rollback();
        throw $error;
    }
    return $limited;
}

function synchronize_github_history(int $repoId, string $path, ?string $default, string $token): bool
{
    $branches = github_history_page($path . '/branches?per_page=15', $token);
    $commits = ['data' => [], 'has_next' => false];
    if ($default) {
        try {
            $commits = github_history_page($path . '/commits?per_page=15&sha=' . rawurlencode($default), $token);
        } catch (RuntimeException $error) {
            if ($error->getCode() !== 409) {
                throw $error;
            }
            // GitHub returns conflict for commit history in an empty repository.
        }
    }
    save_github_history($repoId, $default, $branches['data'], $commits['data']);
    $limited = $branches['has_next'] || $commits['has_next'];
    $pulls = db_all(
        "SELECT pr.pr_id, pr.github_number FROM pull_requests pr
         LEFT JOIN assignments a ON a.linked_pr_id = pr.pr_id
         WHERE pr.repo_id = ? AND pr.github_number IS NOT NULL AND pr.github_pr_id IS NOT NULL
         ORDER BY COALESCE(a.status = 'ASSIGNED', 0) DESC, pr.reviews_synced_at IS NULL DESC,
                  pr.reviews_synced_at, pr.github_updated_at DESC, pr.pr_id DESC LIMIT 6",
        [$repoId]
    );
    if (count($pulls) > 5) {
        $limited = true;
        array_pop($pulls);
    }
    foreach ($pulls as $pr) {
        $prPath = $path . '/pulls/' . $pr['github_number'];
        $reviews = github_history_page($prPath . '/reviews?per_page=30', $token);
        $comments = github_history_page($prPath . '/comments?per_page=30', $token);
        if (save_github_pr_history($repoId, $pr['pr_id'], $reviews, $comments)) {
            $limited = true;
        }
    }
    return $limited;
}
