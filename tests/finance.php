<?php
require __DIR__.'/../app/finance.php';
$s=['sale_number'=>'QA','total_amount'=>100,'sale_date'=>'2026-02-28T16:00:00Z','sale_status'=>'completed','payments'=>[['id'=>1,'status'=>'completed','paid_at'=>'2026-03-01','amount'=>100]],'sale_items'=>[['quantity'=>2,'unit_cost_snapshot'=>30]]];
$e=['archived'=>false,'inventory_purchase'=>false,'amount'=>10,'expense_date'=>'2026-03-01'];
$values=storeStatement([$s,['sale_number'=>'DEMO-1']+$s,['sale_status'=>'cancelled']+$s],[$e,['archived'=>true]+$e,['inventory_purchase'=>true]+$e],'2026-03');
assert($values['Net profit']===3000 && $values['Gross profit']===4000);
assert(storeStatement([$s],[],'2026-02')['Verified net sales']===0);
assert(storeStatement([['sale_items'=>[]]+$s],[])['Net profit']===null);
$_GET=['period'=>'2028','month'=>'02'];
assert(dashboardPeriod(true)[3]==='2028-02-29');
echo "Finance and future leap year passed\n";
