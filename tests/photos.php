<?php
if (PHP_SAPI !== 'cli') exit;
putenv('KRAHILA_CATALOG_SIZE=75');
require __DIR__.'/../app/demo_catalog.php';
$manifest = require __DIR__.'/../app/generated_catalog_images.php';
if (!is_array($manifest) || count($manifest)!==69) throw new RuntimeException('Invalid photo manifest');
$hashes = [];
$missing = [];
foreach ($manifest as $id=>$image) {
    $file = __DIR__.'/../public/'.$image;
    $product = findDemoCatalogProduct($id);
    if (!is_file($file)) {
        $missing[] = $id;
        continue;
    }
    $info = getimagesize($file);
    $hash = hash_file('sha256',$file);
    if (!$info || $info[2] !== IMAGETYPE_JPEG || isset($hashes[$hash]) ||
        $product['image'] !== $image || $product['color_images'][$product['colors'][0]] !== $image ||
        !str_contains($image,'/'.$product['category_id'].'/')) throw new RuntimeException($id);
    $hashes[$hash] = $id;
}
echo count($hashes)." unique JPEGs mapped. Missing: ".implode(',',$missing)."\n";
if ($missing) exit(1);
