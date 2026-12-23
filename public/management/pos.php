<?php
require_once __DIR__.'/../../app/authorization.php';
requireManagementAccess(['admin','manager','sales']);
require_once __DIR__.'/../../app/management_layout.php';
require_once __DIR__.'/../../app/management_analytics.php';
require_once __DIR__.'/../../app/presentation.php';
$token=getCurrentUser()['access_token']??'';
if (!$token) {http_response_code(403);exit;}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (presentationEnabled()||!is_string($_POST['csrf_token']??null)||!verifyCsrfToken($_POST['csrf_token'])) {http_response_code(403);exit;}
    if (empty($_SESSION['counter']) || ($_POST['nonce']??null)!==$_SESSION['counter']) {http_response_code(409);exit('Refresh the register.');}
    $items=[];
    foreach (is_array($_POST['qty']??null)?$_POST['qty']:[] as $id=>$qty) {
        if ($qty==='0'||$qty==='') continue;
        if (!is_int($id)||$id<1||!is_string($qty)||!preg_match('/^[1-9]\d?$/D',$qty)) {http_response_code(400);exit;}
        $items[]=['variant_id'=>$id,'quantity'=>(int)$qty];
    }
    foreach (['discount','tender','due'] as $key) {
        if (!is_string($_POST[$key]??null)||!preg_match('/^\d{1,9}(\.\d\d?)?$/D',$_POST[$key])) {http_response_code(400);exit('Invalid amounts.');}
    }
    if (!$items || empty($_POST['confirm']) || !is_string($_POST['reference']??null) || !in_array($_POST['method']??null,['cash','gcash','maya','bank_transfer'],true)) {http_response_code(400);exit('Confirm payment and check items.');}
    unset($_SESSION['counter']);
    try {
        $r=supabaseRequest('POST','rpc/checkout_counter',['p_items'=>$items,'p_method'=>$_POST['method'],'p_reference'=>trim($_POST['reference']),
            'p_tender'=>$_POST['tender'],'p_due'=>$_POST['due'],'p_discount'=>$_POST['discount'],'p_confirmed'=>true],$token);
        if ($r['status']!==200||!is_int($r['data'])) throw new RuntimeException();
        header('Location: sales.php?source=customer&id='.$r['data'],true,303);exit;
    } catch (Throwable $e) {http_response_code(409);exit('Sale not confirmed. Check payment history and the original reference before retrying.');}
}
try {
    $products=iterator_to_array(reportRows('products?select=id,sku,name,price,product_variants(id,color,size,stock_quantity)&is_active=eq.true&sku=not.like.KRA-DEMO-*',$token),false);
} catch (Throwable $e) {http_response_code(503);exit('Register unavailable.');}
renderManagementHeader('Point of Sale','pos');
$_SESSION['counter']=bin2hex(random_bytes(16));
?>
<section class="dashboard-panel">
<h2>Walk-in checkout</h2>
<p>Only non-demo stock is eligible. <a href="sales.php?source=customer&amp;channel=pos">Sales history and receipts</a></p>
<form method="post" id="counter">
<input type="hidden" name="nonce" value="<?= $_SESSION['counter'] ?>">
<input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
<label>Search products <input type="search" id="find-style"></label>
<?php $available=0; foreach ($products as $p): foreach ($p['product_variants'] as $v):
if ($v['stock_quantity']<=0||str_starts_with($p['sku'],'KRA-DEMO-')) continue; $available++; ?>
<p data-line><label><?= escapeOutput(implode(' · ',[$p['sku'],$p['name'],$v['color'],$v['size']])) ?> · ₱<?= number_format($p['price'],2) ?> · <?= (int)$v['stock_quantity'] ?> available
<input name="qty[<?= (int)$v['id'] ?>]" data-cents="<?= salesCents($p['price']) ?>" type="number" min="0" max="<?= min(99,(int)$v['stock_quantity']) ?>" value="0"></label></p>
<?php endforeach; endforeach; if (!$available): ?><p>No eligible stock. Demonstration items cannot be sold as actual revenue.</p><?php endif ?>
<div class="management-filter-form">
<label>Discount (₱)<input type="number" min="0" step=".01" name="discount" value="0" required <?= getAuthenticatedUserRole()==='sales'?'readonly':'' ?>></label>
<label>Method<select name="method"><option value="cash">Cash</option><option value="gcash">GCash</option><option value="maya">Maya</option><option value="bank_transfer">Bank transfer</option></select></label>
<label>Receipt or transfer reference<input name="reference" required pattern="[A-Za-z0-9_\-]{6,60}"></label>
<label>Received (₱)<input name="tender" type="number" step=".01" min=".01" required></label>
<input type="hidden" name="due">
<output aria-live="polite"></output>
<label><input name="confirm" type="checkbox" required>I verified receipt of payment</label>
<button disabled>Complete sale</button>
</div></form></section>
<script src="../assets/counter.js" defer></script>
<?php renderManagementFooter(); ?>
