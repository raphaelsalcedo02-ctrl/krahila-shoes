<?php
require_once __DIR__.'/../../app/authorization.php';
require_once __DIR__.'/../../app/security.php';
require_once __DIR__.'/../../app/presentation.php';
require_once __DIR__.'/../../app/management_layout.php';
requireManagementAccess(['admin','manager','inventory','sales']);
if (!presentationEnabled()) {http_response_code(404);exit;}
$role=getAuthenticatedUserRole();
$actor=getAuthenticatedUserId();
$stockRole=in_array($role,['admin','manager','inventory'],true);
$saleRole=in_array($role,['admin','manager','sales'],true);
$db=schoolDb();
$products=array_column(getDemoCatalogProducts(),null,'sku');
$variants = [];
$totals = ['units'=>0,'missing'=>0,'low'=>0];
foreach ($db->query('SELECT * FROM stock ORDER BY id', PDO::FETCH_ASSOC) as $variant) {
    if (!isset($products[$variant['sku']])) continue;
    $variants[$variant['id']] = $variant;
    $totals['units'] += $variant['qty'];
    $totals['missing'] += (int)($variant['qty'] == 0);
    $totals['low'] += (int)($variant['qty'] > 0 && $variant['qty'] <= 5);
}
$csrf=generateCsrfToken();
$message=$_SESSION['school_message'] ?? '';
unset($_SESSION['school_message']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $request=$_POST['request'] ?? null;
    if (!is_string($_POST['csrf_token'] ?? null) || !verifyCsrfToken($_POST['csrf_token'])
        || !is_string($request) || !preg_match('/^[a-f0-9]{32}$/D',$request)) {
        http_response_code(403); exit('Invalid request.');
    }
    $action=$_POST['action'] ?? '';
    $id=filter_var($_POST['id'] ?? '',FILTER_VALIDATE_INT);
    $qty=filter_var($_POST['quantity'] ?? '',FILTER_VALIDATE_INT);
    try {
        if (!$id) throw new DomainException('Select a valid record.');
        if (in_array($action,['Receive','Adjust','Sell'],true) && !isset($variants[$id])) {
            throw new DomainException('Choose an active variant.');
        }
        if ($stockRole && in_array($action,['Receive','Adjust'],true)) {
            schoolAdjust($db,$id,(int)$qty,$action,$request,$actor);
        } elseif ($saleRole && $action==='Sell') {
            $v=schoolQuery($db,'SELECT * FROM stock WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC);
            if (!$v) throw new DomainException('Choose a valid variant.');
            $line=['product'=>$products[$v['sku']],'quantity'=>$qty,'color'=>$v['color'],'size'=>$v['size']];
            schoolOrder($db,$actor,$request,[$line],'pos','counter','counter');
        } elseif ($saleRole && in_array($action,['Cancelled','Shipped','Completed','Returned'],true)) {
            schoolTransition($db,$id,$action,$actor,true);
        } else {
            http_response_code(403);exit('Access denied.');
        }
        $_SESSION['school_message']='Simulation updated.';
        header('Location: simulation.php',true,303);exit;
    } catch (DomainException $e) { $message=$e->getMessage(); }
}
function schoolFields(string $csrf): void {
    echo '<input type="hidden" name="csrf_token" value="'.$csrf.'"><input type="hidden" name="request" value="'.bin2hex(random_bytes(16)).'">';
}

renderManagementHeader('School simulation','simulation');
?>
<section class="dashboard-panel trends">
<h2>Presentation inventory</h2><p>Local simulation only. No real stock, charges or shipments.</p>
<p role="status"><?= escapeOutput($message) ?></p>
<h3><?= $totals['units'] ?> units · <?= $totals['low'] ?> low · <?= $totals['missing'] ?> out of stock</h3>
<form method="post"><?php schoolFields($csrf) ?>
<label>Product and variant<select name="id" required><option value="">Choose a pair</option>
<?php foreach ($variants as $v): ?>
<option value="<?= $v['id'] ?>"><?= escapeOutput($products[$v['sku']]['name'].' · '.$v['color'].' / '.$v['size'].' · '.$v['qty'].' available') ?></option>
<?php endforeach ?>
</select></label>
<label>Quantity<input type="number" name="quantity" min="<?= $stockRole?'-999':'1' ?>" max="999" value="1" required></label>
<?php if ($stockRole): ?><button name="action" value="Receive">Receive</button><button name="action" value="Adjust">Adjust (+/−)</button><?php endif ?>
<?php if ($saleRole): ?><button name="action" value="Sell">Simulate POS sale</button><?php endif ?>
</form>
<?php if ($saleRole): ?>
<h3>Orders and payments</h3>
<div class="management-table-wrap"><table class="management-table">
<thead><tr><th>Order</th><th>Items</th><th>Total</th><th>Payment</th><th>Status</th><th>Update</th></tr></thead><tbody>
<?php foreach ($db->query('SELECT o.*,p.status paid FROM orders o JOIN payments p ON o.id=p.sale ORDER BY o.id DESC') as $o): ?>
<tr><td>#<?= $o['id'].' '.escapeOutput($o['channel']) ?></td><td>
<?php foreach(schoolQuery($db,'SELECT * FROM lines l JOIN stock s ON l.variant=s.id WHERE sale=?',[$o['id']]) as $line) {
echo escapeOutput($line['sku'].' '.$line['color'].' / '.$line['size'].' × '.$line['units']).'<br>';
} ?></td>
<td><?= schoolMoney($o['total']) ?></td><td><?= escapeOutput($o['paid']) ?></td><td><?= escapeOutput($o['status']) ?></td>
<td><form method="post"><?php schoolFields($csrf) ?><input type="hidden" name="id" value="<?= $o['id'] ?>">
<?php foreach ((['Confirmed'=>['Shipped','Cancelled'],'Shipped'=>['Completed'],'Completed'=>['Returned']][$o['status']] ?? []) as $next): ?>
<button name="action" value="<?= $next ?>"><?= $next ?></button>
<?php endforeach ?></form></td></tr>
<?php endforeach ?></tbody></table></div>
<?php endif ?>
<h3>Reorder alerts · five units or fewer</h3><div class="management-table-wrap"><table class="management-table"><thead><tr><th>Product</th><th>Color</th><th>Size</th><th>Units</th></tr></thead><tbody>
<?php foreach ($variants as $v): if ($v['qty']>5) continue; ?>
<tr><td><?= escapeOutput($products[$v['sku']]['name']) ?></td><td><?= escapeOutput($v['color']) ?></td><td><?= escapeOutput($v['size']) ?></td><td><?= $v['qty'] ?></td></tr>
<?php endforeach ?></tbody></table></div>
<h3>Latest stock movements</h3>
<?php foreach ($db->query('SELECT * FROM movements ORDER BY id DESC LIMIT 20') as $m): ?>
<p><?= escapeOutput($m['created'].' UTC · '.$m['reason'].' · variant '.$m['variant'].' · '.sprintf('%+d',$m['delta'])) ?></p>
<?php endforeach ?>
</section>
<?php renderManagementFooter(); ?>
