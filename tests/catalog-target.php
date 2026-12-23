<?php
if (PHP_SAPI !== 'cli') exit;
putenv('KRAHILA_CATALOG_SIZE');
require __DIR__.'/../app/demo_catalog.php';
require __DIR__.'/../app/shopping.php';
$items = getDemoCatalogProducts();
$active = array_column($items, null, 'sku');
if (findDemoCatalogProduct('demo-005') !== null || addDemoCartItem('demo-005','1','38','Tan')['ok']) {
    throw new RuntimeException('Archived style accessible');
}
$expected = [];
foreach ($items as $p) foreach ($p['variants'] as $variant) {
    $expected[implode('|',[$p['sku'],$variant['size'],$variant['color']])] = true;
}
$file = fopen(__DIR__.'/../database/inventory-review.csv','r');
fgetcsv($file, escape:'');
$ids = [];
while ($line = fgetcsv($file, escape:'')) {
    [$sku,$id,$size,$color] = $line;
    if (!isset($active[$sku])) continue;
    $key = implode('|',[$sku,$size,$color]);
    if (!isset($expected[$key]) || isset($ids[$id])) throw new RuntimeException($key);
    unset($expected[$key]);
    $ids[$id] = true;
}
if ($expected || count($items)!==20 || count($ids)!==100) throw new RuntimeException('Mapping mismatch');
if (addDemoCartItem('demo-001','1','38','Black')['ok'] ||
    !addDemoCartItem('demo-001','1','39','Black')['ok']) throw new RuntimeException('Pair validation failed');
echo "20 products and 100 exact variant matches passed.\n";
