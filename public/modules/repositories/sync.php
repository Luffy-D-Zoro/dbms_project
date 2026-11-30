<?php
require __DIR__ . '/../../../includes/bootstrap.php';
require __DIR__ . '/../../../services/github.php';
require __DIR__ . '/../../../services/sync.php';
$viewer = require_login();
require_post();
$repo = accessible_repository(input_id($_POST, 'repo_id'), $viewer['user_id']);
require_org_permission($viewer['user_id'], $repo['org_id'], 'REPO_CREATE');

try {
    if (input($_POST, 'demo_merge') === '1') {
        if (!$repo['is_demo'] || !$viewer['is_demo'] || !app_config()['demo_enabled']) {
            abort_page(403, 'This action is available only for the offline demo.');
        }
        $completed = synchronize_demo_merge($repo['repo_id']);
        if ($completed > 0) {
            flash('Fictional merge synchronized. Completed assignments: ' . $completed . '.');
        } else {
            flash('No new demo merge. Link the keyboard navigation PR to its active assignment first.');
        }
        redirect('/modules/repositories/view.php?id=' . $repo['repo_id']);
    }
    $summary = synchronize_repository($repo, $viewer);
    $message = sprintf('Sync processed %d issues and %d pull requests.', $summary['issue_count'], $summary['pull_count']);
    $message .= ' Completed assignments: ' . $summary['completed'] . '.';
    if ($summary['limited']) {
        $message .= ' GitHub has additional pages beyond the sync limit.';
    }
    if (!empty($summary['history_limited'])) {
        $message .= ' Branch, commit and review data use a limited history window.';
    }
    if (!empty($summary['history_error'])) {
        $message .= ' Some history could not be loaded. ' . $summary['history_error'];
    }
    flash($message);
} catch (mysqli_sql_exception $error) {
    throw $error;
} catch (RuntimeException $error) {
    flash($error->getMessage());
}
redirect('/modules/repositories/view.php?id=' . $repo['repo_id']);
