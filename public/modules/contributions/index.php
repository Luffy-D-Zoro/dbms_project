<?php
require __DIR__ . '/../../../includes/bootstrap.php';
$viewer = require_login();
page_header('Contributions', $viewer);
?>
<p>Planned. Contribution history and links between GitHub pull requests and assigned issues will appear here.</p>
<p><a href="/modules/assignments/">View assignment status</a></p>
<?php page_footer(); ?>
