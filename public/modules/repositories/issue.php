<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../services/assignments.php';
$viewer = require_login();
$data = accessible_issue(input_id($_GET, 'id'), $viewer['user_id']);
$issue = $data['issue'];
$repo = $data['repository'];
$active = active_issue_assignment($issue['issue_id']);
$githubAssignees = issue_github_assignees($issue['issue_id']);
$githubId = $viewer['github_user_id'] === null ? null : (string) $viewer['github_user_id'];
$isGitHubAssignee = is_github_issue_assignee($githubAssignees, $githubId);
$needsSync = $issue['github_issue_id'] && !$issue['github_assignees_synced'];
$canAssign = $issue['status'] === 'OPEN' && !$active && !$needsSync && (!$githubAssignees || $isGitHubAssignee);
$canManage = has_org_permission($viewer['user_id'], $repo['org_id'], 'ISSUE_ASSIGN');
$eligibleAccount = can_request_assignment($viewer, $repo);
$request = db_one('SELECT status FROM assignment_requests WHERE issue_id = ? AND user_id = ?',
    [$issue['issue_id'], $viewer['user_id']]);
$availability = 'In progress';
if ($issue['status'] === 'CLOSED') {
    $availability = 'Closed';
} elseif ($active || $githubAssignees) {
    $availability = 'Assigned';
} elseif ($needsSync && $issue['status'] === 'OPEN') {
    $availability = 'Awaiting GitHub sync';
} elseif ($issue['status'] === 'OPEN') {
    $availability = 'Available';
}
$milestone = db_one('SELECT title, due_date FROM milestones WHERE milestone_id = ? AND project_id = ?',
    [$issue['milestone_id'], $repo['project_id']]);
$labels = db_all(
    'SELECT l.name FROM issue_labels il JOIN labels l ON l.label_id = il.label_id
     WHERE il.issue_id = ? AND l.project_id = ? ORDER BY l.name',
    [$issue['issue_id'], $repo['project_id']]
);
page_header($issue['title'], $viewer);
?>
<p>Repository <a href="view.php?id=<?= e($repo['repo_id']) ?>"><?= e($repo['name']) ?></a>
    <?php if ($repo['is_demo']): ?> · Offline demo<?php endif; ?></p>
<p>Status <strong><?= e($availability) ?></strong></p>
<p>GitHub assignees: <?= e($githubAssignees ? implode(', ', array_column($githubAssignees, 'github_login')) : ($needsSync ? 'Awaiting sync' : 'None')) ?></p>
<p>Local assignee: <?= e($active['username'] ?? 'None') ?></p>
<?php if ($repo['github_repo_id'] && $issue['github_number']): ?>
    <p><a href="https://github.com/<?= e($repo['github_full_name']) ?>/issues/<?= e($issue['github_number']) ?>">Open issue #<?= e($issue['github_number']) ?> on GitHub</a></p>
<?php endif; ?>
<?php if ($issue['body']): ?><p class="issue-body"><?= e($issue['body']) ?></p><?php endif; ?>
<?php if ($milestone): ?><p>Milestone <strong><?= e($milestone['title']) ?></strong> <?= e($milestone['due_date']) ?></p><?php endif; ?>
<?php if ($labels): ?><p>Labels: <?= e(implode(', ', array_column($labels, 'name'))) ?></p><?php endif; ?>
<h2>Assignment</h2>
<?php if ($request): ?>
    <p>Your request is <strong><?= e(strtolower($request['status'])) ?></strong>. <a href="/modules/assignments/">View your assignments</a>.</p>
<?php endif; ?>
<?php if ($active): ?>
    <p><a href="/modules/assignments/">View your assignments</a> to check deadlines and linked PRs.</p>
<?php elseif ($needsSync && $issue['status'] === 'OPEN'): ?>
    <p>A maintainer must synchronize GitHub assignees before this issue can be claimed.</p>
<?php elseif (!$canAssign): ?>
    <p>This issue is currently unavailable for assignment.</p>
<?php elseif (!$eligibleAccount && !$repo['is_demo'] && !$viewer['is_demo']): ?>
    <p><a href="/modules/users/">Verify your GitHub account</a> to request an assignment.</p>
<?php elseif ($eligibleAccount): ?>
    <?php if ($canManage): ?>
        <form method="post" action="/modules/assignments/request.php">
            <?= csrf_field() ?><input type="hidden" name="issue_id" value="<?= e($issue['issue_id']) ?>">
            <label>Optional deadline (UTC) <input type="date" name="deadline" min="<?= e(date('Y-m-d')) ?>"></label>
            <button name="action" value="self">Assign to myself</button>
        </form>
    <?php endif; ?>
    <?php if (($isGitHubAssignee && !$canManage) || (!$githubAssignees && !$request)): ?>
        <form method="post" action="/modules/assignments/request.php">
            <?= csrf_field() ?><input type="hidden" name="issue_id" value="<?= e($issue['issue_id']) ?>">
            <?php if ($isGitHubAssignee): ?>
                <button name="action" value="claim">Claim my GitHub assignment</button>
            <?php else: ?>
                <button name="action" value="request">Request assignment</button>
            <?php endif; ?>
        </form>
    <?php endif; ?>
<?php else: ?>
    <p>Use a sample account and a demo issue to try the offline assignment workflow.</p>
<?php endif; ?>
<?php page_footer(); ?>
