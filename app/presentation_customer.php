<?php
// Included after customer role verification by checkout.php and orders.php.
require_once __DIR__.'/shopping.php';
$db=schoolDb();
$error='';
$csrf=generateCsrfToken();
$userId=getCustomerAccountId(getCurrentUser());
$config=require __DIR__.'/../config/presentation.php';
$items=getDemoCartItems();
$method=is_string($_POST['method'] ?? null) ? $_POST['method'] : 'standard';
$zone=is_string($_POST['zone'] ?? null) ? $_POST['zone'] : 'bacolod';
$street=is_string($_POST['street'] ?? null) ? trim($_POST['street']) : '';
$city=is_string($_POST['city'] ?? null) ? trim($_POST['city']) : '';
$quote=null;
$preview=null;
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!is_string($_POST['csrf_token'] ?? null) || !verifyCsrfToken($_POST['csrf_token'])) {
        http_response_code(403); exit('Invalid session.');
    }
    try {
        if ($history) {
            schoolTransition($db,(int)($_POST['order'] ?? 0),'Cancelled',$userId);
            header('Location: orders.php',true,303);exit;
        }
        if (($_POST['action'] ?? '')==='pay') {
            $preview=$_SESSION['school_preview'] ?? null;
            if (!$preview || $preview['owner']!==$userId || ($preview['request']!==($_POST['request'] ?? null))
                || $preview['cart']!==getDemoCartState()) throw new DomainException('Review the current cart before confirming.');
            $id=schoolOrder($db,$userId,$preview['request'],$items,$preview['method'],$preview['zone'],$preview['city']);
            unset($_SESSION['school_preview'],$_SESSION['demo_cart']);
            $_SESSION['school_receipt']=$id;
            header('Location: orders.php',true,303);exit;
        }
        unset($_SESSION['school_preview']);
        if (!isset($config['methods'][$method],$config['zones'][$zone]) ||
            !preg_match('/^[\pL\d .,#\x27-]{5,120}$/uD',$street) ||
            !preg_match('/^[\pL .-]{2,70}$/uD',$city) ||
            ($zone==='bacolod') !== (bool)preg_match('/^Bacolod( City)?$/iD',$city)) {
            throw new DomainException('Enter a sample address and select the matching delivery zone.');
        }
        $quote=schoolQuote($db,$items,$method,$zone);
        $preview=$_SESSION['school_preview']=['owner'=>$userId,'request'=>bin2hex(random_bytes(16)),
            'cart'=>getDemoCartState(),'method'=>$method,'zone'=>$zone,'city'=>$config['zones'][$zone][0]];
    } catch (DomainException $e) { $error=$e->getMessage(); }
}
$products=array_column(getDemoCatalogProducts(),null,'sku');
?>
<!doctype html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>KRAHILA · <?= $history?'Orders':'Checkout' ?></title><link rel="stylesheet" href="assets/css/style.css"></head>
<body><header class="site-header"><a class="logo" href="index.php">KRAHILA</a>
<nav class="main-nav"><a href="catalog.php">Shop</a><a href="cart.php">Cart</a><a href="orders.php">Orders</a><a href="account.php">Account</a></nav></header>
<main class="section school">
<span class="section-kicker">SCHOOL DEMONSTRATION · NO REAL CHARGES OR DELIVERIES</span>
<h1><?= $history?'Order history':'Checkout' ?></h1>
<?php if ($error): ?><p role="alert"><?= escapeOutput($error) ?></p><?php endif ?>
<?php if ($history):
$orders=schoolQuery($db,'SELECT o.*,p.status AS payment FROM orders o JOIN payments p ON p.sale=o.id WHERE owner=? ORDER BY o.id DESC',[$userId])->fetchAll(PDO::FETCH_ASSOC);
if (isset($_SESSION['school_receipt'])) {
    echo '<p role="status">Order #'.(int)$_SESSION['school_receipt'].' confirmed. Simulated payment received.</p>';
    unset($_SESSION['school_receipt']);
}
if (!$orders) echo '<p>No simulated orders yet.</p>';
foreach ($orders as $order): ?>
<article class="school-panel"><h2>#<?= $order['id'] ?> · <?= escapeOutput($order['status']) ?></h2>
<p><?= escapeOutput($order['created']) ?> UTC · <?= escapeOutput($order['payment']) ?> · <?= schoolMoney($order['total']) ?></p>
<?php foreach (schoolQuery($db,'SELECT * FROM lines l JOIN stock s ON l.variant=s.id WHERE sale=?',[$order['id']]) as $line): ?>
<p><?= escapeOutput($products[$line['sku']]['name'].' · '.$line['color'].' / '.$line['size']) ?> × <?= $line['units'] ?></p>
<?php endforeach ?>
<?php if ($order['status']==='Confirmed'): ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><button class="btn btn-secondary" name="order" value="<?= $order['id'] ?>">Cancel simulated order</button></form>
<?php endif ?></article>
<?php endforeach; elseif (!$items): ?><p>Your cart is empty.</p>
<?php else: ?>
<section class="school-panel">
<?php foreach ($items as $item): ?>
<p class="school-line"><img width="80" height="66" src="<?= escapeOutput($item['product']['image']) ?>" alt="">
<span><?= escapeOutput($item['product']['name'].' · '.$item['color'].' / '.$item['size']) ?> × <?= $item['quantity'] ?></span>
<strong><?= schoolMoney((int)round($item['subtotal']*100)) ?></strong></p>
<?php endforeach ?></section>
<?php if ($quote): ?>
<section class="school-panel"><h2>Review order</h2>
<p><?= escapeOutput($street.', '.$city.', Negros Occidental') ?> · <?= escapeOutput($config['methods'][$method][0]) ?></p>
<?php foreach (['subtotal','discount','shipping','total'] as $key): ?>
<p><?= ucfirst($key) ?> <?= schoolMoney($quote[$key]) ?></p>
<?php endforeach ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="request" value="<?= $preview['request'] ?>">
<button class="btn btn-primary" name="action" value="pay">Simulate payment · <?= schoolMoney($quote['total']) ?></button> <a href="checkout.php">Edit delivery</a></form></section>
<?php else: ?>
<form method="post" class="account-form school-panel">
<input type="hidden" name="csrf_token" value="<?= $csrf ?>">
<h2>Negros Occidental delivery</h2><p>Use fictional details only. Only the zone is retained. <?= $config['discount_percent'] ?>% off from <?= schoolMoney($config['discount_threshold']) ?>.</p>
<label>Sample street and barangay<input required name="street" minlength="5" maxlength="120" value="<?= escapeOutput($street) ?>"></label>
<label>City or municipality<input required name="city" maxlength="70" value="<?= escapeOutput($city) ?>"></label>
<?php foreach (['zone'=>'zones','method'=>'methods'] as $key=>$list): ?>
<label><?= ucfirst($key) ?><select name="<?= $key ?>">
<?php foreach ($config[$list] as $code=>[$label,$fee]): ?>
<option value="<?= escapeOutput($code) ?>" <?= $$key===$code?'selected':'' ?>><?= escapeOutput($label).' · '.schoolMoney($fee) ?></option>
<?php endforeach ?></select></label>
<?php endforeach ?><button class="btn btn-primary">Review order</button></form>
<?php endif; endif ?>
</main></body></html>
