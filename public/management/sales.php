<?php
declare(strict_types=1);
require_once __DIR__.'/../../app/authorization.php';
requireManagementAccess(['admin','manager','sales']);
require_once __DIR__.'/../../app/management_layout.php';
require_once __DIR__.'/../../app/sales_report.php';
header('Cache-Control: private, no-store');
try {
    $filters=salesFilters($_GET);
    $all=iterator_to_array(salesRecords(getCurrentUser()['access_token']), false);
} catch (InvalidArgumentException $e) {
    http_response_code(400); exit('Check the date range and filters.');
} catch (Throwable $e) {
    http_response_code(503); exit('Sales records could not be verified. Please refresh or sign in again.');
}
$source=$filters['source'];
$yearMax=max(2026,(int)(new DateTimeImmutable('now',new DateTimeZone('Asia/Manila')))->format('Y'));
$focus=(int)($filters['year'] ?: ($source==='history'?2026:$yearMax));
$years=range(2024,$yearMax);
$categoryNames=[];
foreach ($all as $record) foreach ($record['lines'] as $line) $categoryNames[$line['category']]=$line['category'];
ksort($categoryNames);
$report=salesSummary($all,$filters,$focus);
$customerTotals=salesSummary($all,array_replace($filters,['source'=>'customer']),$focus);
$mode=is_string($_GET['view']??null)?$_GET['view']:'';
if ($mode==='csv') {
    requireManagementAccess(['admin','manager']);
    exportSales($report['records']); exit;
}
function salesLink(array $changes): string
{
    global $filters;
    return escapeOutput('sales.php?'.http_build_query(array_filter(array_replace($filters,$changes),fn($v)=>$v!=='')));
}
function saleText($value): string {
    return escapeOutput(ucwords(str_replace('_',' ',(string)$value)));
}
function salesSelect(string $key,string $label,array $options): void {
    global $filters;
    echo '<label>'.escapeOutput($label).'<select name="'.$key.'">';
    if ($key!=='source') echo '<option value="">All</option>';
    foreach ($options as $v=>$name) {
        echo '<option value="'.escapeOutput((string)$v).'"'.((string)$v===$filters[$key]?' selected':'').'>'.escapeOutput((string)$name).'</option>';
    }
    echo '</select></label>';
}
function salesChart(string $title,array $series,string $key,bool $currency=true): void {
    global $focus;
    $peak=max(1,...array_values($series ?: [0]));
    echo '<section class="dashboard-panel"><h3>'.escapeOutput($title).'</h3>';
    if (!$series) echo '<p>No matching activity</p>';
    foreach ($series as $label=>$number) {
        $filter=[$key=>$label];
        $text=(string)$label;
        if ($key==='month') {
            $filter=['year'=>$focus,'month'=>sprintf('%02d',$label)];
            $text=DateTimeImmutable::createFromFormat('!m',(string)$label)->format('M');
        }
        if ($key==='status') $text=ucwords(str_replace('_',' ',$text));
        echo '<a class="sales-bar" href="'.salesLink($filter).'"><span>'.escapeOutput($text).'</span><progress aria-hidden="true" max="'.$peak.'" value="'.$number.'"></progress><strong>'.($currency?salesMoney($number):number_format($number)).'</strong></a>';
    }
    echo '</section>';
}
$heading=['history'=>'Simulated sales value','customer'=>'Verified net revenue','web'=>'Demo collections'][$source];
$print=$mode==='print';
$detail=isset($_GET['id']);
if ($detail) {
    $id=filter_var($_GET['id'],FILTER_VALIDATE_INT);
    $matches=array_filter($report['records'],fn($r)=>(int)$r['sale']['id']===$id);
    if (!$matches) {http_response_code(404);exit('Transaction unavailable.');}
    $row=reset($matches);
    $s=$row['sale'];
    $ledger=$row['ledger'];
}
renderManagementHeader('Sales','sales');
?>
<link rel="stylesheet" href="../assets/css/sales.css">
<div class="sales-sheet">
<div class="sales-tools">
<?php if ($detail || $print): ?>
<a href="<?= salesLink([]) ?>">Back to results</a>
<button type="button" id="sales-print">Print / Save as PDF</button>
<?php else: ?>
<a href="<?= salesLink(['source'=>'customer']) ?>">Customer revenue · <?= salesMoney($customerTotals['total']) ?></a>
<a href="<?= salesLink(['source'=>'history']) ?>">Historical simulation</a>
<a href="<?= salesLink(['source'=>'web']) ?>">Demo orders</a>
<a href="operations.php?module=sales">Staff sales &amp; cancellations</a>
<a href="orders.php">Orders</a>
<a href="operations.php?module=payments">Payments</a>
<?php if (canAccessManagementArea(['admin','manager'])): ?><a href="<?= salesLink(['view'=>'csv']) ?>">Export CSV</a><?php endif ?>
<a href="<?= salesLink(['view'=>'print']) ?>">Print / PDF</a>
<?php endif ?>
</div>
<?php if ($detail): ?>
<article class="dashboard-panel sales-receipt">
<span class="management-section-kicker">KRAHILA SHOES · <?= SALES_SOURCES[$source] ?></span>
<h2><?= $source==='customer' && $ledger['status']==='paid' ? 'Payment receipt' : 'Transaction summary' ?> · <?= escapeOutput($s['sale_number']) ?></h2>
<p>#<?= (int)$s['id'] ?> · <?= $row['stamp'] ?> Manila · <?= escapeOutput($row['customer']) ?></p>
<p>Recorded payment status <?= saleText($s['payment_status']) ?> · Sale <?= saleText($s['sale_status']) ?></p>
<p>Order <?= saleText($s['order_status']) ?> · Delivery <?= saleText($s['delivery_status']) ?> · <?= saleText($s['payment_method']) ?> · <?= saleText($ledger['status']) ?></p>
<?php if ($source!=='customer'): ?><strong>Simulation only. No actual payment receipt.</strong><?php endif ?>
<table><thead><tr><th>Product / SKU</th><th>Units</th><th>Price</th><th>Amount</th></tr></thead><tbody>
<?php foreach ($row['lines'] as $i): ?>
<tr><td><?= escapeOutput($i['name'].' · '.$i['option'].' · '.$i['sku']) ?></td><td><?= $i['qty'] ?><?= $i['returned']?' ('.$i['returned'].' returned)':'' ?></td><td><?= salesMoney($i['unit']) ?></td><td><?= salesMoney($i['amount']) ?></td></tr>
<?php endforeach ?>
</tbody></table>
<p>Subtotal <?= salesMoney(salesCents($s['subtotal'])) ?> · Discount <?= salesMoney(salesCents($s['discount'])) ?> · Shipping <?= salesMoney(salesCents($s['shipping_total'])) ?></p>
<h3>Total <?= salesMoney($ledger['total']) ?></h3>
<p>Received <?= salesMoney($ledger['received']) ?> · Refund entries <?= salesMoney($ledger['refund']) ?> · Net revenue <?= salesMoney($ledger['revenue']) ?></p>
<h3>Payment records</h3>
<?php if (!$s['payments']): ?><p>No payment entries.</p><?php endif ?>
<?php foreach ($s['payments'] as $payment): ?>
<p>#<?= (int)$payment['id'] ?> · <?= saleText($payment['payment_method']) ?> · <?= saleText($payment['status']) ?> · <?= salesMoney(salesCents($payment['amount'])) ?>
<?= $payment['paid_at']?(new DateTimeImmutable($payment['paid_at']))->setTimezone(new DateTimeZone('Asia/Manila'))->format('Y-m-d H:i'):'' ?></p>
<?php endforeach ?>
<?php foreach ($s['sales_returns'] as $return): ?><p>Return <?= escapeOutput($return['return_number']) ?> · <?= saleText($return['status']) ?></p><?php endforeach ?>
</article>
<?php else: ?>

<?php
$months=[];
foreach (range(1,12) as $m) $months[sprintf('%02d',$m)]=DateTimeImmutable::createFromFormat('!m',(string)$m)->format('F');
$states=[];
foreach (SALES_STATES as $state) $states[$state]=ucwords(str_replace('_',' ',$state));
$compare=$filters;
$compare['year']='';
$annual=salesSummary($all,$compare,$focus)['annual'];
$growth=salesGrowth($annual[$focus]??0,$annual[$focus-1]??0);
?>
<?php if (!$print): ?>
<form method="get" class="management-filter-form sales-filters">
<?php salesSelect('source','Records',SALES_SOURCES); salesSelect('year','Year',array_combine($years,$years));
salesSelect('month','Month',$months); salesSelect('category','Category',$categoryNames); salesSelect('status','Payment',$states); salesSelect('channel','Channel',['pos'=>'Walk-in POS','online'=>'Online','simulation'=>'Simulation']); ?>
<label>From<input name="from" type="date" value="<?= escapeOutput($filters['from']) ?>"></label>
<label>Through<input name="until" type="date" value="<?= escapeOutput($filters['until']) ?>"></label>
<label>Search<input name="q" value="<?= escapeOutput($filters['q']) ?>" placeholder="Customer, ID, SKU, product"></label>
<button class="management-filter-submit">Apply filters</button><a href="<?= salesLink(array_fill_keys(['year','month','from','until','category','status','channel','q'],'')) ?>">Clear</a>
</form>
<?php endif ?>
<section class="dashboard-intro">
<div><span class="management-section-kicker">KRAHILA · <?= SALES_SOURCES[$source] ?> · PHP · Manila time</span>
<h2><?= $heading ?> · <?= salesMoney($report['total']) ?></h2>
<p><?= $source==='customer'?'Completed orders with dated payments, net of refunds. Cancelled orders excluded.':'Simulated data only. Excluded from actual revenue.' ?></p>
<?php if ($filters['category']): ?><p>Category value includes a proportional share of discounts, shipping and refunds. Transaction totals show the whole order.</p><?php endif ?>
<?php if ($print): ?><p><?= escapeOutput(implode(' · ',array_filter(array_slice($filters,1))) ?: 'All periods and categories') ?></p><?php endif ?>
</div></section>
<div class="sales-kpis">
<?php foreach ([
    'Transactions'=>$report['count'],
    'Paid'=>$report['statuses']['paid']??0,
    'Unpaid'=>$report['statuses']['unpaid']??0,
    'Average per contributing sale'=>salesMoney($report['average']),
    $focus.' vs '.($focus-1)=>$growth===null?'No baseline':number_format($growth,1).'%',
    'Leading product by units'=>array_key_first($report['products'])??'—',
    'Leading category by units'=>array_key_first($report['units'])??'—'
] as $name=>$metric): ?>
<article class="metric-card"><span class="metric-label"><?= escapeOutput((string)$name) ?></span><strong><?= escapeOutput((string)$metric) ?></strong></article>
<?php endforeach ?>
</div>
<?php if (!$print): ?>
<p>Choose a bar to filter the report. Annual comparison spans years within the date range. Monthly bars show <?= $focus ?>. Refreshes every two minutes while idle.</p>
<div class="sales-charts">
<?php
salesChart('Monthly trend · '.$focus,$report['monthly'],'month');
?><div><?php salesChart('Annual comparison',$annual,'year');
salesChart('Payment status · transactions',$report['statuses'],'status',false); ?></div>
<?php salesChart('Top five products · units',array_slice($report['products'],0,5,true),'q',false);
salesChart($source==='customer'?'Revenue by category':'Simulated value by category',$report['categories'],'category'); ?>
</div>
<?php endif ?>
<?php
$pages=max(1,(int)ceil($report['count']/25));
$page=min($pages,max(1,(int)($_GET['page']??1)));
$records=$print?$report['records']:array_slice($report['records'],($page-1)*25,25);
?>
<section class="dashboard-panel"><h2>Transactions · <?= $report['count'] ?></h2>
<?php if (!$records): ?><p>No transactions match these filters.</p>
<?php else: ?>
<div class="sales-scroll"><table>
<thead><tr><th>Transaction / Manila</th><th>Customer</th><th>Items · quantity × unit price</th><th>Total</th><th>Payment</th><th>Delivery</th></tr></thead>
<tbody>
<?php foreach ($records as $record): $sale=$record['sale']; ?>
<tr>
<td><a href="<?= salesLink(['id'=>$sale['id']]) ?>">#<?= (int)$sale['id'] ?> · <?= escapeOutput($sale['sale_number']) ?></a><br><?= $record['stamp'] ?><br><small><?= SALES_SOURCES[$source] ?> · <?= escapeOutput(salesChannel($sale)) ?></small></td>
<td><?= escapeOutput($record['customer']) ?></td>
<td><?php foreach ($record['lines'] as $item): ?><div><?= escapeOutput($item['name'].' '.$item['option']) ?> · <?= $item['qty'] ?> × <?= salesMoney($item['unit']) ?></div><?php endforeach ?></td>
<td><?= salesMoney($record['ledger']['total']) ?><br><small><?= $source==='customer'?'Revenue':'Value' ?> <?= salesMoney($record['selected']) ?></small></td>
<td><?= saleText($sale['payment_method']) ?><br><?= saleText($record['ledger']['status']) ?></td>
<td><?= saleText($sale['delivery_status']) ?><br><small><?= saleText($sale['order_status']) ?></small></td>
</tr>
<?php endforeach ?>
</tbody></table></div>
<?php if (!$print): ?><nav class="sales-tools">
<?php if ($page>1): ?><a href="<?= salesLink(['page'=>$page-1]) ?>">Previous</a><?php endif ?>
Page <?= $page ?> of <?= $pages ?>
<?php if ($page<$pages): ?><a href="<?= salesLink(['page'=>$page+1]) ?>">Next</a><?php endif ?>
</nav><?php endif ?>
<?php endif ?>
</section>
<?php endif ?>
</div>
<script src="../assets/sales.js" defer></script>
<?php renderManagementFooter(); ?>
