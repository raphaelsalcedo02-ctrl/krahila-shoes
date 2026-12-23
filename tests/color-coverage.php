<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/../app/shopping.php';
$seen=[]; $variants=0; $missing=[];
$products=getDemoCatalogProducts();
foreach (getDemoCatalogCategories() as $category) {
    $styles = array_filter($products, fn($p) => $p['category_id'] === $category['id']);
    if (count($styles) !== 4 || !str_ends_with($category['image'], '.jpg')
        || !in_array($category['image'], array_column($styles, 'image'), true)) {
        throw new RuntimeException('Invalid category photograph for ' . $category['id']);
    }
}
foreach($products as $p) {
    foreach ($p['colors'] as $color) {
        $file=$p['color_images'][$color] ?? '';
        if (!$file || !is_file(__DIR__.'/../public/'.$file)) {
            $missing[]=$p['id'].' '.$color;
            continue;
        }
        $path=__DIR__.'/../public/'.$file;
        $hash=hash_file('sha256',$path);
        if (!getimagesize($path) || isset($seen[$hash])) throw new RuntimeException('Bad image '.$file);
        $seen[$hash]=true;
    }
    foreach ($p['variants'] as $v) {
        $_SESSION=[];
        if(!addDemoCartItem($p['id'],'1',$v['size'],$v['color'])['ok']) throw new RuntimeException('Cart option failed');
        if(getDemoCartItems()[0]['product']['image']===($p['color_images'][$v['color']] ?? null)) $variants++;
    }
}
echo count($seen)." unique colors, $variants matching cart images. Missing ".implode(', ',$missing)."\n";
if ($missing || count($seen)!==56 || $variants!==100) exit(1);
