<?php
require __DIR__ . '/../../../includes/bootstrap.php';
$viewer = require_login();

if (isset($_GET['pr'])) {
    $pr = db_one(
        'SELECT pr.*, COALESCE(pr.github_author_login, u.username) AS author
         FROM pull_requests pr LEFT JOIN users u ON u.user_id = pr.author_id WHERE pr.pr_id = ?',
        [input_id($_GET, 'pr')]
    );
    if (!$pr) {
        abort_page(404, 'Pull request not found.');
    }
    $repo = accessible_repository($pr['repo_id'], $viewer['user_id']);
    $reviews = db_all(
        'SELECT rv.*, COALESCE(rv.github_reviewer_login, u.username) AS reviewer
         FROM reviews rv LEFT JOIN users u ON u.user_id = rv.reviewer_id
         WHERE rv.pr_id = ? ORDER BY rv.submitted_at, rv.github_review_id, rv.review_id',
        [$pr['pr_id']]
    );
    $comments = db_all(
        'SELECT c.file_path, c.line_number, c.comment_text, c.github_author_login, c.created_at
         FROM review_comments c JOIN reviews rv ON rv.review_id = c.review_id
         WHERE rv.pr_id = ? ORDER BY c.created_at, c.review_comment_id',
        [$pr['pr_id']]
    );
    $latest = [];
    $uncertain = false;
    foreach ($reviews as $review) {
        if (!in_array($review['state'], ['APPROVED', 'CHANGES_REQUESTED', 'DISMISSED'], true)) {
            continue;
        }
        if ($review['github_reviewer_id']) {
            $person = 'github:' . $review['github_reviewer_id'];
        } elseif ($review['reviewer_id']) {
            $person = 'local:' . $review['reviewer_id'];
        } else {
            $uncertain = true;
            continue;
        }
        $latest[$person] = $review['state'];
    }
    $counts = array_count_values($latest);
    page_header($pr['title'], $viewer);
    ?>
    <p><a href="/modules/repositories/view.php?id=<?= e($repo['repo_id']) ?>"><?= e($repo['name']) ?></a> · PR status <strong><?= e($pr['status']) ?></strong>
        <?php if ($repo['is_demo']): ?> · Offline demo<?php endif; ?></p>
    <?php if ($repo['github_full_name'] && $pr['github_number']): ?>
        <p><a href="https://github.com/<?= e($repo['github_full_name']) ?>/pull/<?= e($pr['github_number']) ?>">Open PR #<?= e($pr['github_number']) ?> on GitHub</a></p>
    <?php endif; ?>
    <?php if ($pr['author']): ?><p>Author <?= e($pr['author']) ?></p><?php endif; ?>
    <?php if ($pr['description']): ?><p class="issue-body"><?= e($pr['description']) ?></p><?php endif; ?>
    <h2>Review decisions</h2>
    <?php if ($pr['reviews_limited'] || $uncertain): ?>
        <p>The stored review history is incomplete. Check GitHub for current approval.</p>
    <?php elseif ($pr['reviews_synced_at'] || $repo['is_demo']): ?>
        <p>Latest recorded decision per reviewer: <?= e($counts['APPROVED'] ?? 0) ?> approvals,
            <?= e($counts['CHANGES_REQUESTED'] ?? 0) ?> changes requested.
            GitHub determines branch protection and merge eligibility.</p>
    <?php else: ?>
        <p>Review history has yet to be synchronized for this PR.</p>
    <?php endif; ?>
    <?php if ($pr['reviews_synced_at']): ?><p>Review snapshot (UTC) <?= e($pr['reviews_synced_at']) ?></p><?php endif; ?>
    <h2>Review history</h2>
    <?php if (!$reviews): ?><p>No review events recorded.</p><?php endif; ?>
    <?php if ($reviews): ?>
        <div class="table-scroll"><table>
            <thead><tr><th>Reviewer</th><th>Historical state</th><th>Notes</th><th>Submitted (UTC)</th></tr></thead>
            <tbody><?php foreach ($reviews as $review): ?>
                <tr><td><?= e($review['reviewer'] ?? '—') ?></td><td><?= e($review['state']) ?></td>
                    <td class="issue-body"><?= e($review['body']) ?></td><td><?= e($review['submitted_at'] ?? '—') ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    <?php endif; ?>
    <h2>Review comments</h2>
    <?php if (!$comments): ?><p>No inline review comments recorded.</p><?php endif; ?>
    <?php if ($comments): ?>
        <div class="table-scroll"><table>
            <thead><tr><th>File</th><th>Line</th><th>Author</th><th>Comment</th></tr></thead>
            <tbody><?php foreach ($comments as $comment): ?>
                <tr><td><?= e($comment['file_path']) ?></td><td><?= e($comment['line_number'] ?? '—') ?></td>
                    <td><?= e($comment['github_author_login'] ?? '—') ?></td><td class="issue-body"><?= e($comment['comment_text']) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    <?php endif; ?>
    <?php page_footer(); exit;
}

if (isset($_GET['repo'])) {
    $repo = accessible_repository(input_id($_GET, 'repo'), $viewer['user_id']);
    $branches = db_all('SELECT name, is_protected FROM branches WHERE repo_id = ? ORDER BY name', [$repo['repo_id']]);
    $commits = db_all(
        'SELECT c.commit_hash, c.message, c.committed_at, b.name,
                COALESCE(c.github_author_login, u.username, c.author_name) AS author
         FROM commits c JOIN branches b ON b.branch_id = c.branch_id LEFT JOIN users u ON u.user_id = c.author_id
         WHERE b.repo_id = ? ORDER BY c.committed_at DESC, c.commit_id DESC LIMIT 15',
        [$repo['repo_id']]
    );
    page_header('Branches and commits', $viewer);
    ?>
    <p><a href="/modules/repositories/view.php?id=<?= e($repo['repo_id']) ?>"><?= e($repo['name']) ?></a></p>
    <p>Stored branch records and up to 15 recent stored commits. Live synchronization imports commits from the default branch.</p>
    <h2>Branches</h2>
    <?php if (!$branches): ?><p>No branches recorded.</p><?php endif; ?>
    <?php if ($branches): ?>
        <div class="table-scroll"><table>
            <thead><tr><th>Branch</th><th>Protected</th></tr></thead>
            <tbody><?php foreach ($branches as $branch): ?>
                <tr><td><?= e($branch['name']) ?></td><td><?= $branch['is_protected'] === null ? 'Unknown' : ($branch['is_protected'] ? 'Yes' : 'No') ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    <?php endif; ?>
    <h2>Commits</h2>
    <?php if (!$commits): ?><p>No commits recorded.</p><?php endif; ?>
    <?php if ($commits): ?>
        <div class="table-scroll"><table>
            <thead><tr><th>Commit</th><th>Branch</th><th>Author</th><th>Message</th><th>Date (UTC)</th></tr></thead>
            <tbody><?php foreach ($commits as $commit): ?>
                <tr><td><code><?= e(substr($commit['commit_hash'], 0, 8)) ?></code></td><td><?= e($commit['name']) ?></td>
                    <td><?= e($commit['author'] ?? '—') ?></td><td class="issue-body"><?= e($commit['message']) ?></td>
                    <td><?= e($commit['committed_at'] ?? '—') ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    <?php endif; ?>
    <?php page_footer(); exit;
}

page_header('Branches and reviews', $viewer);
?>
<p>Open a <a href="/modules/repositories/">repository</a> to view its branches and commits, or select a pull request there to read its reviews.</p>
<?php page_footer(); ?>
