<?php
require_once __DIR__.'/../../app/authorization.php';
requireManagementAccess(['admin','manager']);
require_once __DIR__.'/../../app/management_analytics.php';
[$year,$demo,$from,$until]=dashboardPeriod();
try {
    [$series]=dashboardSales(getCurrentUser()['access_token']);
} catch (Throwable $e) {
    http_response_code(503);
    exit('Reports unavailable');
}
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="krahila-sales.csv"');
header('Cache-Control: private, no-store');
$out=fopen('php://output','w');
fputcsv($out,['Source','From','Through','Period','Amount PHP','Orders','Distinct buyers'],escape:'');
foreach ($series as $period=>$row) {
    fputcsv($out,[$demo?'Simulated':'Paid and completed',$from,$until,$period,number_format($row['amount']/100,2,'.',''),$row['orders'],count($row['buyers'])],escape:'');
}
