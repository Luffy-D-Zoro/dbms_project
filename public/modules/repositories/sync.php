<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../services/github.php';
require __DIR__ . '/../../../services/sync.php';
$viewer = require_login();
require_post();
$repo = accessible_repository(input_id($_POST, 'repo_id'), $viewer['user_id']);
require_org_permission($viewer['user_id'], $repo['org_id'], 'REPO_CREATE');

try {
    $summary = synchronize_repository($repo, $viewer);
    $message = sprintf('Sync processed %d issues and %d pull requests.', $summary['issue_count'], $summary['pull_count']);
    if ($summary['limited']) {
        $message .= ' GitHub has additional pages beyond the sync limit.';
    }
    log_activity($viewer['user_id'], 'REPO_SYNCED', 'REPO', $repo['repo_id'], $message);
    notify_watchers('REPO', $repo['repo_id'], $viewer['user_id'], 'REPO_SYNCED', $repo['name'] . ': ' . $message);
    flash($message);
} catch (mysqli_sql_exception $error) {
    throw $error;
} catch (RuntimeException $error) {
    flash($error->getMessage());
}
redirect('/modules/repositories/view.php?id=' . $repo['repo_id']);
