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
            COALESCE(SUM(pr.total), 0) AS pulls
     FROM repositories r JOIN projects p ON p.project_id = r.project_id
     LEFT JOIN memberships m ON m.org_id = p.org_id AND m.user_id = ? AND m.status = 'ACTIVE'
     LEFT JOIN (SELECT repo_id, COUNT(*) AS total FROM issues WHERE status = 'OPEN' GROUP BY repo_id) i ON i.repo_id = r.repo_id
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
    "SELECT COUNT(*) AS active, COUNT(CASE WHEN work.due_date < UTC_DATE() THEN 1 END) AS overdue
     FROM assignments work " . $assignmentScope . " AND work.status = 'ASSIGNED'",
    $assignmentParams
);
$totals = [
    'Organizations' => $orgs['total'],
    'Projects' => $projects['total'],
    'Repositories' => $activity['repositories'],
    'Open issues' => $activity['issues'],
    'Open pull requests' => $activity['pulls'],
    'Pending assignment requests' => $requests['total'],
    'Active assignments' => $assignments['active'],
    'Overdue assignments' => $assignments['overdue'],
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
<h2>Remaining modules</h2>
<ul>
    <li><a href="/modules/contributions/">Contributions</a></li>
    <li><a href="/modules/reviews/">Branches and reviews</a></li>
    <li><a href="/modules/discussions/">Discussions and notifications</a></li>
</ul>
<?php page_footer(); ?>
