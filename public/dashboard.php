<?php
require __DIR__ . '/../includes/bootstrap.php';
$viewer = require_login();
$userId = $viewer['user_id'];
$demoEnabled = (int) app_config()['demo_enabled'];

$orgs = db_one(
    "SELECT COUNT(*) AS total FROM organizations o
     LEFT JOIN memberships m ON m.org_id = o.org_id AND m.user_id = ? AND m.status = 'ACTIVE'
     WHERE m.membership_id IS NOT NULL OR EXISTS
         (SELECT 1 FROM projects p WHERE p.org_id = o.org_id AND p.visibility = 'PUBLIC')",
    [$userId]
);
$projects = db_one(
    "SELECT COUNT(*) AS total FROM projects p
     LEFT JOIN memberships m ON m.org_id = p.org_id AND m.user_id = ? AND m.status = 'ACTIVE'
     WHERE p.visibility = 'PUBLIC' OR m.membership_id IS NOT NULL",
    [$userId]
);
$activity = db_one(
    "SELECT COUNT(*) AS repositories, COALESCE(SUM(i.total), 0) AS issues,
            COALESCE(SUM(i.available), 0) AS available,
            COALESCE(SUM(pr.total), 0) AS pulls
     FROM repositories r JOIN projects p ON p.project_id = r.project_id
     LEFT JOIN memberships m ON m.org_id = p.org_id AND m.user_id = ? AND m.status = 'ACTIVE'
     LEFT JOIN (
         SELECT src.repo_id, COUNT(*) AS total,
                COUNT(CASE WHEN (src.github_issue_id IS NULL OR src.github_assignees_synced = 1)
                  AND NOT EXISTS (
                    SELECT 1 FROM assignments a WHERE a.issue_id = src.issue_id AND a.status = 'ASSIGNED'
                ) AND NOT EXISTS (
                    SELECT 1 FROM issue_github_assignees ga WHERE ga.issue_id = src.issue_id
                ) THEN 1 END) AS available
         FROM issues src WHERE src.status = 'OPEN' GROUP BY src.repo_id
     ) i ON i.repo_id = r.repo_id
     LEFT JOIN (SELECT repo_id, COUNT(*) AS total FROM pull_requests WHERE status = 'OPEN' GROUP BY repo_id) pr ON pr.repo_id = r.repo_id
     WHERE ((r.visibility = 'PUBLIC' AND p.visibility = 'PUBLIC') OR m.membership_id IS NOT NULL)
       AND (r.is_demo = 0 OR ? = 1)",
    [$userId, $demoEnabled]
);

// Count the viewer's own work and work they can manage in accessible repositories.
$assignmentScope = "
    JOIN issues i ON i.issue_id = work.issue_id
    JOIN repositories r ON r.repo_id = i.repo_id JOIN projects p ON p.project_id = r.project_id
    LEFT JOIN memberships m ON m.org_id = p.org_id AND m.user_id = ? AND m.status = 'ACTIVE'
    WHERE (r.is_demo = 0 OR ? = 1)
      AND ((r.visibility = 'PUBLIC' AND p.visibility = 'PUBLIC') OR m.membership_id IS NOT NULL)
      AND (work.user_id = ? OR ((? = 0 OR r.is_demo = 1) AND EXISTS (
          SELECT 1 FROM role_permissions rp JOIN permissions perm ON perm.permission_id = rp.permission_id
          WHERE rp.role_id = m.role_id AND perm.code = 'ISSUE_ASSIGN'
      )))";
$assignmentParams = [$userId, $demoEnabled, $userId, (int) $viewer['is_demo']];
$requests = db_one(
    "SELECT COUNT(*) AS total FROM assignment_requests work " . $assignmentScope . " AND work.status = 'PENDING'",
    $assignmentParams
);
$assignments = db_one(
    "SELECT COUNT(CASE WHEN work.status = 'ASSIGNED' THEN 1 END) AS active,
            COUNT(CASE WHEN work.status = 'ASSIGNED' AND work.due_date < UTC_DATE() THEN 1 END) AS overdue,
            COUNT(CASE WHEN work.status = 'COMPLETED' THEN 1 END) AS completed,
            COUNT(CASE WHEN pr.repo_id = r.repo_id AND pr.status IN ('OPEN', 'APPROVED') THEN 1 END) AS submitted,
            COUNT(CASE WHEN pr.repo_id = r.repo_id AND pr.status = 'MERGED' THEN 1 END) AS merged
     FROM assignments work LEFT JOIN pull_requests pr ON pr.pr_id = work.linked_pr_id " . $assignmentScope,
    $assignmentParams
);
$managedProgress = db_all(
    "SELECT o.name AS organization, p.name AS project, u.username,
            COUNT(CASE WHEN a.status = 'ASSIGNED' THEN 1 END) AS active,
            COUNT(CASE WHEN a.status = 'ASSIGNED' AND a.due_date < UTC_DATE() THEN 1 END) AS overdue,
            COUNT(CASE WHEN a.status = 'COMPLETED' THEN 1 END) AS completed
     FROM assignments a JOIN users u ON u.user_id = a.user_id JOIN issues i ON i.issue_id = a.issue_id
     JOIN repositories r ON r.repo_id = i.repo_id JOIN projects p ON p.project_id = r.project_id
     JOIN organizations o ON o.org_id = p.org_id
     JOIN memberships m ON m.org_id = o.org_id AND m.user_id = ? AND m.status = 'ACTIVE'
     JOIN role_permissions rp ON rp.role_id = m.role_id
     JOIN permissions perm ON perm.permission_id = rp.permission_id AND perm.code = 'ISSUE_ASSIGN'
     WHERE (r.is_demo = 0 OR ? = 1) AND (? = 0 OR r.is_demo = 1)
     GROUP BY o.org_id, o.name, p.project_id, p.name, u.user_id, u.username
     ORDER BY o.name, p.name, u.username",
    [$userId, $demoEnabled, (int) $viewer['is_demo']]
);
$totals = [
    'Organizations' => $orgs['total'],
    'Projects' => $projects['total'],
    'Repositories' => $activity['repositories'],
    'Available issues' => $activity['available'],
    'Open issues' => $activity['issues'],
    'Open pull requests' => $activity['pulls'],
    'Pending assignment requests' => $requests['total'],
    'Active assignments' => $assignments['active'],
    'Overdue assignments' => $assignments['overdue'],
    'Completed assignments' => $assignments['completed'],
    'Open linked PRs' => $assignments['submitted'],
    'Merged linked PRs' => $assignments['merged'],
];
page_header('Dashboard', $viewer);
?>
<p>Signed in as <strong><?= e($viewer['username']) ?></strong>.</p>
<p>Repository counts use local snapshots. Assignment counts cover your work and work you manage.</p>
<div class="table-scroll"><table>
    <thead><tr><th scope="col">Measure</th><th scope="col">Count</th></tr></thead>
    <tbody><?php foreach ($totals as $label => $total): ?>
        <tr><th scope="row"><?= e($label) ?></th><td><?= e($total) ?></td></tr>
    <?php endforeach; ?></tbody>
</table></div>
<?php if ($managedProgress): ?>
<h2>Contributor progress by project</h2>
<div class="table-scroll"><table>
    <thead><tr><th>Organization</th><th>Project</th><th>Contributor</th><th>Active</th><th>Overdue</th><th>Completed</th></tr></thead>
    <tbody><?php foreach ($managedProgress as $row): ?>
        <tr><td><?= e($row['organization']) ?></td><td><?= e($row['project']) ?></td><td><?= e($row['username']) ?></td>
            <td><?= e($row['active']) ?></td><td><?= e($row['overdue']) ?></td><td><?= e($row['completed']) ?></td></tr>
    <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
<?php page_footer(); ?>
