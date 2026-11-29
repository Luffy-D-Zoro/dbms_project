<?php
require __DIR__ . '/../../../includes/bootstrap.php';
$viewer = require_login();
page_header('Branches and reviews', $viewer);
?>
<p>Planned. Branch, commit, review, approval and review comment history will appear here.</p>
<p><a href="/modules/repositories/">View synchronized pull requests</a></p>
<?php page_footer(); ?>
