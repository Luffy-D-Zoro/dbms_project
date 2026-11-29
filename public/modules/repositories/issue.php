<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../services/assignments.php';
$viewer = require_login();
$data = accessible_issue(input_id($_GET, 'id'), $viewer['user_id']);
$issue = $data['issue'];
$repo = $data['repository'];
$active = active_issue_assignment($issue['issue_id']);
$request = db_one('SELECT status FROM assignment_requests WHERE issue_id = ? AND user_id = ?',
    [$issue['issue_id'], $viewer['user_id']]);
page_header($issue['title'], $viewer);
?>
<p>Repository <a href="view.php?id=<?= e($repo['repo_id']) ?>"><?= e($repo['name']) ?></a>
    <?php if ($repo['is_demo']): ?> · Offline demo<?php endif; ?></p>
<p>Status <strong><?= e(ucfirst(strtolower($issue['status']))) ?></strong><?= $active ? ' · Assigned locally' : '' ?></p>
<?php if ($repo['github_repo_id'] && $issue['github_number']): ?>
    <p><a href="https://github.com/<?= e($repo['github_full_name']) ?>/issues/<?= e($issue['github_number']) ?>">Open issue #<?= e($issue['github_number']) ?> on GitHub</a></p>
<?php endif; ?>
<?php if ($issue['body']): ?><p class="issue-body"><?= e($issue['body']) ?></p><?php endif; ?>
<h2>Assignment</h2>
<?php if ($request): ?>
    <p>Your request is <strong><?= e(strtolower($request['status'])) ?></strong>. <a href="/modules/assignments/">View your assignments</a>.</p>
<?php elseif ($active || $issue['status'] !== 'OPEN'): ?>
    <p>This issue is currently unavailable for assignment.</p>
<?php elseif (can_request_assignment($viewer, $repo)): ?>
    <form method="post" action="/modules/assignments/request.php">
        <?= csrf_field() ?><input type="hidden" name="issue_id" value="<?= e($issue['issue_id']) ?>">
        <button>Request assignment</button>
    </form>
<?php elseif ($repo['is_demo'] || $viewer['is_demo']): ?>
    <p>Use a sample account and a demo issue to try the offline assignment workflow.</p>
<?php else: ?>
    <p><a href="/modules/users/">Verify your GitHub account</a> to request an assignment.</p>
<?php endif; ?>
<?php page_footer(); ?>
