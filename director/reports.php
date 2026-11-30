<?php
require_once __DIR__.'/../includes/bootstrap.php';require_role('director');$pageTitle='Payment Reports';ob_start();include APP_ROOT.'/shared/report_view.php';$reportHtml=ob_get_clean();include APP_ROOT.'/includes/header.php';echo $reportHtml;include APP_ROOT.'/includes/footer.php';
