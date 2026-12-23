<?php
require_once __DIR__.'/../../app/authorization.php';
requireManagementAccess(['admin','manager']);
require_once __DIR__.'/../../app/security.php';
require_once __DIR__.'/../../app/management_analytics.php';
header('Cache-Control: private, no-store');
$accessToken = getCurrentUser()['access_token'];
require __DIR__.'/../../app/dashboard_chart.php';
