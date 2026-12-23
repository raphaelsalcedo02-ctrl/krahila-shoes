<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../app/management_analytics.php';
require __DIR__.'/../app/shopping.php';
function checkResult(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
}
$products = getDemoCatalogProducts();
checkResult(count($products) === 20 && count(getDemoCatalogCategories()) === 5, 'catalog');
foreach ($products as $product) {
    checkResult(is_file(__DIR__.'/../public/'.$product['image']), $product['id']);
}
checkResult(isset(findDemoCatalogProduct('demo-021')['color_images']['Navy']), 'slip-ons');
$_SESSION = [];
checkResult(addDemoCartItem('demo-001', '1', '38', 'Ivory')['ok'], 'cart');
checkResult(!addDemoCartItem('demo-001','0','38','Ivory')['ok'], 'invalid quantity');
$key = demoCartLineKey('demo-001','38','Ivory');
checkResult(updateDemoCartItem($key,'2')['ok'] && removeDemoCartItem($key)['ok'], 'update/remove');
$sale = ['sale_number'=>'DEMO-1','sale_date'=>'2023-12-31T16:00:00Z','sale_status'=>'completed',
    'payment_status'=>'paid','customer_id'=>11,'total_amount'=>'100.51','sale_items'=>[
        ['product_name_snapshot'=>'Court','quantity'=>2]]];
$real = array_replace($sale,['sale_number'=>'ORD-1','total_amount'=>'50','payments'=>[['id'=>1,'status'=>'completed','amount'=>50,'paid_at'=>'2024-01-01']]]);
$rows = [$sale,$sale,$real,array_replace($real,['payment_status'=>'pending','payments'=>[]])];
[$months,$top] = salesSeries($rows,'2024',true);
checkResult(count($months)===12 && $months['2024-01']['amount']===20102 && count($months['2024-01']['buyers'])===1 && $top['Court']===4, 'monthly');
[$years] = salesSeries($rows,'all',false);
checkResult(count($years)===3 && $years[2024]['amount']===5000, 'revenue');
echo "Catalog, images, cart and analytics fixtures passed.\n";

require __DIR__.'/../app/checkout_variants.php';
require __DIR__.'/../app/management_navigation.php';
require __DIR__.'/../app/management_operations.php';
foreach (['admin','manager','sales','inventory','customer'] as $role) {
    $pages = array_column(getManagementNavigationItems($role), 'page');
    checkResult(in_array('staff',$pages,true) === ($role === 'admin'), 'staff visibility');
    foreach (getManagementOperationsModules() as $id=>$module) {
        $page = $id === 'shipping' ? 'shipments' : $id;
        checkResult(in_array($page,$pages,true) === in_array($role,$module['allowed_roles'],true), "$role/$page");
    }
}
checkResult(addDemoCartItem('demo-021','1','40','Black')['ok'], 'black variant');
$cart = getDemoCartItems();
checkResult(str_ends_with($cart[0]['product']['image'],'-black.jpg'), 'cart image');
$p = $cart[0]['product'];
$p['is_active'] = true;
$p['product_variants'] = [['id'=>42,'size'=>'40','color'=>'Black','stock_quantity'=>1]];
checkResult(matchCheckoutItems($cart,[$p])['ok'], 'matching variant');
checkResult(!matchCheckoutItems($cart,[$p,$p])['ok'], 'ambiguous variant');
$p['is_active'] = false;
checkResult(!matchCheckoutItems($cart,[$p])['ok'], 'inactive product');
echo "Role navigation, cart color and checkout fixtures passed.\n";
