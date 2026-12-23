<?php
// Included by the role-gated operations controller.
require_once __DIR__.'/purchasing.php';
$directory=$moduleId==='suppliers';
$base='operations.php?module='.$moduleId;
$error='';
if (!is_string($accessToken)||$accessToken==='') {http_response_code(403);exit('Sign in again.');}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!is_string($_POST['csrf_token']??null)||!verifyCsrfToken($_POST['csrf_token'])) {
        http_response_code(403);exit('Invalid security token.');
    }
    try {
        if ($directory) {
            $id=supplierAction($_POST,$accessToken);
            $destination=$base.'&id='.$id;
        } else {
            receiveSupplierLine($_POST,$accessToken);
            $destination=$base.'#po-'.(int)$_POST['order_id'];
        }
        $_SESSION['purchase_notice']=match($_POST['action']) {
            'receive'=>'Receipt recorded and inventory updated.',
            'order'=>'Purchase order recorded. Stock changes only when received.',
            'archive'=>'Supplier archived. Purchase history retained.',
            'restore'=>'Supplier reactivated.',
            default=>'Supplier saved.'
        };
        header('Location: '.$destination,true,303);exit;
    } catch (InvalidArgumentException $e) {
        http_response_code(400);$error=$e->getMessage();
    } catch (RuntimeException $e) {
        http_response_code(409);
        $error='Change not confirmed. Check for an existing name or reference and refresh the remaining quantities before retrying.';
    }
}
try {
    [$suppliers,$products,$orders]=purchasingRows($accessToken,$directory);
} catch (Throwable $e) {
    http_response_code(503);exit('Purchasing data is unavailable. Please refresh or sign in again.');
}
$selected=null;
if ($directory && isset($_GET['id'])) {
    $selected=$suppliers[filter_var($_GET['id'],FILTER_VALIDATE_INT)]??null;
    if (!$selected) {http_response_code(404);exit('Supplier unavailable.');}
}
$notice=$_SESSION['purchase_notice']??'';
unset($_SESSION['purchase_notice']);
$q=is_string($_GET['q']??null)?trim(substr($_GET['q'],0,120)):'';
$filter=in_array($_GET['status']??'',['active','inactive'],true)?$_GET['status']:'';
$fields=['supplier_name'=>'Supplier name','contact_person'=>'Contact person','phone'=>'Phone number','email'=>'Email','address'=>'Address'];
$csrf=escapeOutput(generateCsrfToken());
function supplierFields(array $record): void {
    global $products,$fields,$csrf;
    $links=array_column($record['supplier_products']??[],'product_id');
?>
<input type="hidden" name="csrf_token" value="<?= $csrf ?>">
<input type="hidden" name="action" value="<?= $record?'update':'create' ?>">
<input type="hidden" name="supplier_id" value="<?= (int)($record['id']??0) ?>">
<div class="purchase-fields">
<?php foreach ($fields as $field=>$label): ?>
<label><?= $label ?><input type="<?= $field==='email'?'email':($field==='phone'?'tel':'text') ?>" name="<?= $field ?>"
 value="<?= escapeOutput((string)($record[$field]??'')) ?>" <?= $field==='supplier_name'?'required':'' ?>></label>
<?php endforeach ?>
</div>
<fieldset><legend>Supplied products</legend><div class="purchase-checks">
<?php foreach ($products as $p): ?>
<label><input type="checkbox" name="products[]" value="<?= (int)$p['id'] ?>" <?= in_array($p['id'],$links,true)?'checked':'' ?>> <?= escapeOutput($p['name']) ?></label>
<?php endforeach ?>
</div></fieldset>
<button class="management-filter-submit"><?= $record?'Save changes':'Add supplier' ?></button>
<?php }
renderManagementHeader($module['title'],$moduleId);
?>
<link rel="stylesheet" href="../assets/css/purchasing.css">
<div class="purchasing">
<?php if ($notice): ?><p class="data-notice" role="status"><?= escapeOutput($notice) ?></p><?php endif ?>
<?php if ($error): ?><p class="management-error" role="alert"><?= escapeOutput($error) ?></p><?php endif ?>
<?php if (!$selected): ?>
<form class="management-filter-form" method="get">
<input type="hidden" name="module" value="<?= $moduleId ?>">
<label>Search <?= $directory?'suppliers or products':'orders or products' ?><input type="search" name="q" value="<?= escapeOutput($q) ?>"></label>
<?php if ($directory): ?>
<label>Status<select name="status"><option value="">All</option>
<?php foreach (['active','inactive'] as $state): ?><option value="<?= $state ?>" <?= $state===$filter?'selected':'' ?>><?= ucfirst($state) ?></option><?php endforeach ?>
</select></label>
<?php endif ?>
<button class="management-filter-submit">Search</button><a href="<?= $base ?>">Clear</a></form>
<?php endif ?>
<?php if ($directory && !$selected): ?>
<details class="dashboard-panel"><summary>Add supplier</summary>
<form method="post"><?php supplierFields([]); ?></form></details>
<div class="management-table-wrap"><table class="management-table">
<thead><tr><th>Supplier</th><th>Contact</th><th>Supplied products</th><th>Status</th><th>Details</th></tr></thead><tbody>
<?php $shown=0;foreach ($suppliers as $supplier):
    $links=array_intersect_key($products,array_flip(array_column($supplier['supplier_products'],'product_id')));
    $names=implode(', ',array_column($links,'name'));
    $values=array_intersect_key($supplier,$fields);
    if (($filter && ($filter==='active')!==$supplier['is_active']) ||
        ($q!=='' && stripos(implode(' ',$values).' '.$names.' '.implode(' ',array_column($links,'sku')),$q)===false)) continue;
    $shown++; ?>
<tr><th><?= escapeOutput($supplier['supplier_name']) ?></th>
<td><?= escapeOutput(implode(' · ',array_filter([$supplier['contact_person'],$supplier['phone'],$supplier['email']]))) ?></td>
<td><?= escapeOutput($names?:'None assigned') ?></td><td><?= $supplier['is_active']?'Active':'Inactive' ?></td>
<td><a href="<?= $base ?>&amp;id=<?= (int)$supplier['id'] ?>">View / Edit</a></td></tr>
<?php endforeach ?>
</tbody></table></div>
<?php if (!$shown): ?><p>No matching suppliers.</p><?php endif ?>
<?php else: ?>

<?php if ($selected):
    $links=array_intersect_key($products,array_flip(array_column($selected['supplier_products'],'product_id')));
    $orders=array_filter($orders,fn($po)=>$po['supplier_id']===$selected['id']);
?>
<a href="<?= $base ?>">All suppliers</a>
<section class="dashboard-panel">
<span class="management-section-kicker"><?= $selected['is_active']?'Active':'Inactive' ?></span>
<h2><?= escapeOutput($selected['supplier_name']) ?></h2>
<?php foreach (array_slice($fields,1) as $key=>$label): ?>
<p><strong><?= $label ?></strong> · <?= escapeOutput((string)($selected[$key]?:'—')) ?></p>
<?php endforeach ?>
<p><strong>Supplied products</strong> · <?= escapeOutput(implode(', ',array_column($links,'name'))?:'None assigned') ?></p>
<details><summary>Edit supplier</summary><form method="post"><?php supplierFields($selected); ?></form></details>
<form method="post">
<input type="hidden" name="csrf_token" value="<?= $csrf ?>">
<input type="hidden" name="supplier_id" value="<?= (int)$selected['id'] ?>">
<button class="management-filter-submit" name="action" value="<?= $selected['is_active']?'archive':'restore' ?>"><?= $selected['is_active']?'Archive supplier':'Reactivate supplier' ?></button>
</form>
</section>
<?php if ($selected['is_active'] && $links): ?>
<details class="dashboard-panel"><summary>New demonstration purchase order</summary>
<p>Enter quantities and unit costs for the variants being ordered. Leave the others blank.</p>
<form method="post">
<input type="hidden" name="csrf_token" value="<?= $csrf ?>">
<input type="hidden" name="supplier_id" value="<?= (int)$selected['id'] ?>">
<input type="hidden" name="action" value="order">
<label>Unique PO reference<input required name="reference" pattern="[A-Za-z0-9\-]{3,32}" maxlength="32" placeholder="PO-2026-001"></label>
<?php foreach ($links as $p): ?>
<details><summary><?= escapeOutput($p['name']) ?></summary>
<?php foreach ($p['product_variants'] as $v): ?>
<div class="purchase-fields">
<strong><?= escapeOutput($v['color'].' / '.$v['size']) ?> · <?= (int)$v['stock_quantity'] ?> in stock</strong>
<label>Quantity<input name="qty[<?= (int)$v['id'] ?>]" type="number" min="0" max="10000"></label>
<label>Unit cost (₱)<input name="cost[<?= (int)$v['id'] ?>]" type="number" min="0" step="0.01" max="999999"></label>
</div>
<?php endforeach ?>
</details>
<?php endforeach ?>
<button class="management-filter-submit">Place demo order</button>
</form></details>
<?php endif ?>
<h2>Purchase history</h2>
<?php elseif (canAccessManagementArea(['admin','manager'])): ?>
<p><a href="operations.php?module=suppliers">Select a supplier to create an order</a></p>
<?php endif ?>
<?php $shown=0;foreach ($orders as $po):
    $lines=$po['purchase_order_items'];
    $labels=[];
    foreach ($lines as $line) {
        $v=$line['product_variants']??[];
        $labels[$line['id']]=implode(' ',[$v['products']['name']??'Variant #'.$line['variant_id'],$v['products']['sku']??'',$v['color']??'',$v['size']??'']);
    }
    if (!$selected && $q!=='' && stripos(implode(' ',[$po['order_number'],$po['status'],$po['supplier_id'],implode(' ',$labels)]),$q)===false) continue;
    $shown++;
?>
<article class="dashboard-panel" id="po-<?= (int)$po['id'] ?>">
<span class="management-section-kicker"><?= escapeOutput(str_replace('_',' ',$po['status'])) ?></span>
<h3><?= escapeOutput($po['order_number']) ?> · ₱<?= number_format((float)$po['total_amount'],2) ?></h3>
<p><?= escapeOutput($po['order_date']) ?> · Supplier #<?= (int)$po['supplier_id'] ?>
<?php if (!$selected && canAccessManagementArea(['admin','manager'])): ?><a href="operations.php?module=suppliers&amp;id=<?= (int)$po['supplier_id'] ?>">View supplier</a><?php endif ?></p>
<?php foreach ($lines as $line):
    $remaining=$line['quantity_ordered']-$line['quantity_received']; ?>
<section class="purchase-line">
<strong><?= escapeOutput($labels[$line['id']]) ?></strong>
<p><?= (int)$line['quantity_received'] ?> of <?= (int)$line['quantity_ordered'] ?> received · ₱<?= number_format((float)$line['unit_cost'],2) ?> each</p>
<?php foreach ($line['purchase_receipts'] as $receipt): ?>
<p>Receipt <?= escapeOutput($receipt['receipt_ref']) ?> · <?= (int)$receipt['units'] ?> units · <?= (new DateTimeImmutable($receipt['received_at']))->setTimezone(new DateTimeZone('Asia/Manila'))->format('M j, Y H:i') ?> PHT</p>
<?php endforeach ?>
<?php if ($remaining>0 && in_array($po['status'],['ordered','partially_received'],true) && $po['notes']==='[DEMO DATA] Academic receiving only'): ?>
<form class="purchase-fields" action="operations.php?module=purchase-orders" method="post">
<input type="hidden" name="csrf_token" value="<?= $csrf ?>">
<input type="hidden" name="action" value="receive">
<input type="hidden" name="order_id" value="<?= (int)$po['id'] ?>">
<input type="hidden" name="item_id" value="<?= (int)$line['id'] ?>">
<input type="hidden" name="prior" value="<?= (int)$line['quantity_received'] ?>">
<label>Delivery reference<input required name="reference" pattern="[A-Za-z0-9\-]{3,32}" maxlength="32" placeholder="DR-001"></label>
<label>Received now<input type="number" name="units" required min="1" max="<?= (int)$remaining ?>"></label>
<button class="management-filter-submit">Receive demo stock</button>
</form>
<?php endif ?>
</section>
<?php endforeach ?>
</article>
<?php endforeach ?>
<?php if (!$shown): ?><p>No purchase orders found.</p><?php endif ?>
<?php endif ?>
</div>
<?php renderManagementFooter(); ?>
