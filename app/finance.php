<?php
require_once __DIR__.'/management_analytics.php';

function storeStatement(iterable $sales, iterable $expenses, string $period=''): array
{
    $net=$cost=$spent=$discount=$refund=$count=$pending=0;
    $known=true;
    $zone=new DateTimeZone('Asia/Manila');
    foreach ($sales as $sale) {
        $ledger=salesLedger($sale);
        if ($ledger['source']!=='customer' || !$sale['sale_date']) continue;
        $date=(new DateTimeImmutable($sale['sale_date'],$zone))->setTimezone($zone);
        if (!str_starts_with($date->format('Y-m'),$period)) continue;
        if ($ledger['outstanding']) $pending++;
        if (!$ledger['completed'] || $ledger['status']==='cancelled') continue;
        $count++;
        $refund+=$ledger['refund'];
        if (!$ledger['revenue']) continue;
        $net+=$ledger['revenue'];
        $discount+=salesCents($sale['discount']??0);
        if (empty($sale['sale_items']) || $ledger['revenue']!==$ledger['total']) $known=false;
        foreach ($sale['sale_items']??[] as $line) {
            if (!isset($line['unit_cost_snapshot'])) $known=false;
            else $cost+=salesCents($line['unit_cost_snapshot'])*$line['quantity'];
        }
    }
    foreach ($expenses as $e) {
        if (!$e['archived'] && !$e['inventory_purchase'] && str_starts_with($e['expense_date'],$period))
            $spent+=salesCents($e['amount']);
    }
    return ['Completed orders'=>$count,'Pending payments'=>$pending,'Verified net sales'=>$net,
        'Recorded discounts'=>$discount,'Recorded refunds'=>$refund,'Cost of goods sold'=>$known?$cost:null,
        'Gross profit'=>$known?$net-$cost:null,'Operating expenses'=>$spent,'Net profit'=>$known?$net-$cost-$spent:null];
}

function liveStatement(string $token,string $period=''): array
{
    return storeStatement(reportRows('sales?select=id,sale_number,notes,sale_date,discount,total_amount,sale_status,order_status,payment_status,payment_method,payments(id,payment_reference,status,amount,paid_at),sale_items(quantity,unit_cost_snapshot)',$token),
        reportRows('expenses?select=id,expense_date,amount,inventory_purchase,archived&archived=eq.false',$token),$period);
}

function statementCards(array $values): void
{
    echo '<section class="dashboard-metrics">';
    foreach ($values as $label=>$amount) {
        $value=$amount===null?'Cost unavailable':(in_array($label,['Completed orders','Pending payments'],true)?$amount:'₱'.number_format($amount/100,2));
        echo '<article class="metric-card"><span class="metric-label">'.escapeOutput($label).'</span><strong class="metric-value">'.$value.'</strong></article>';
    }
    echo '</section>';
}
