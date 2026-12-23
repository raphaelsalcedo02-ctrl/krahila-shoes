<?php
require __DIR__.'/../app/sales_report.php';
function verifySale(bool $test,string $message): void {
    if (!$test) throw new RuntimeException($message);
}
$payment=['id'=>1,'payment_reference'=>'P1','amount'=>'100.01','status'=>'completed','paid_at'=>'2026-01-01'];
$refund=['id'=>2,'payment_reference'=>'P2','amount'=>'20.02','status'=>'refunded'];
$item=['id'=>1,'product_name_snapshot'=>'Archived trainer','quantity'=>3,'unit_price'=>20,'line_total'=>60,
    'product_variants'=>['products'=>['categories'=>['name'=>'Sports Shoes']]]];
$sale=['id'=>4,'sale_number'=>'ORD-4','sale_date'=>'2025-12-31T16:00:00Z','customer_id'=>4,
    'payment_method'=>'cash','payment_status'=>'paid','order_status'=>'completed','sale_status'=>'completed',
    'total_amount'=>'100.01','payments'=>[$payment,$payment,$refund],
    'sale_items'=>[$item,array_replace($item,['id'=>2,'quantity'=>2,'line_total'=>40,'product_name_snapshot'=>'Oxford',
    'product_variants'=>['products'=>['categories'=>['name'=>'Formal Shoes']]]])],
    'sales_returns'=>[['status'=>'completed','sales_return_items'=>[['sale_item_id'=>1,'quantity_returned'=>1]]]]];
$row=normalizeSale($sale);
verifySale($row['stamp']==='2026-01-01 00:00','Manila boundary');
verifySale($row['ledger']['revenue']===7999 && $row['ledger']['status']==='partially_refunded','Duplicate and refund');
foreach ([
    ['payments'=>[]],['payments'=>[array_replace($payment,['paid_at'=>null])]],
    ['sale_status'=>'cancelled'],['order_status'=>'cancelled'],['payment_status'=>'refunded'],
    ['sale_number'=>'KRA-DEMO-WEB-X'],['sale_number'=>'DEMO-01'],['notes'=>'[DEMO DATA]'],
    ['payments'=>[array_replace($payment,['status'=>'failed'])]],
    ['payments'=>[array_replace($payment,['status'=>'pending'])]],
    ['sale_status'=>'pending','order_status'=>'processing']
] as $case) verifySale(salesLedger(array_replace($sale,$case))['revenue']===0,'Unverified revenue');
$filter=salesFilters(['source'=>'customer','year'=>'2026','month'=>'01','q'=>'trainer']);
$report=salesSummary([$row],$filter,2026);
verifySale($report['count']===1 && $report['average']===7999 && $report['annual'][2026]===7999 && $report['monthly'][1]===7999,'Periods');
verifySale(array_sum($report['categories'])===7999 && $report['products']['Archived trainer']===2,'Category allocation or returns');
verifySale(salesSummary([$row],array_replace($filter,['category'=>'Formal Shoes']),2026)['total']===3200,'Category filter');
foreach ([['year'=>'2025'],['from'=>'2026-01-02'],['status'=>'unpaid'],['q'=>'missing'],['source'=>'history']] as $case) {
    verifySale(!salesMatch($row,array_replace($filter,$case)),'Filter');
}
verifySale(salesGrowth(110,100)===10.0 && salesGrowth(0,0)===null,'Growth');
verifySale(salesLedger(array_replace($sale,['payments'=>[array_replace($payment,['amount'=>30])]]))['revenue']===3000,'Partial collection');
echo "Sales ledger, return quantities, filters, allocations, time zone and growth passed.\n";
