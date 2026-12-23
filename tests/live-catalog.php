<?php
require __DIR__.'/../app/demo_catalog.php';
require __DIR__.'/../app/live_catalog.php';
putenv('KRAHILA_CATALOG_SIZE=75');
$library=array_column(getDemoCatalogProducts(),null,'sku');
$rows=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
$live=liveCatalogRows($rows,$library,'https://example.invalid/');
$styles=$lines=0;
foreach ($live as $p) {
    $styles++;
    foreach ($p['variants'] as $v) {
        $lines++;
        assert(is_file(__DIR__.'/../public/'.$p['color_images'][$v['color']]));
    }
}
assert(count($rows)===$styles);
assert(array_sum(array_map(fn($p)=>count($p['product_variants']),$rows))===$lines);
echo "$styles live styles, $lines photo matches\n";
