<?php
function targetCatalog(array $products): array
{
    $bySku = array_column($products, null, 'sku');
    $target = [];
    $file = fopen(__DIR__.'/../database/catalog-40.csv', 'r');
    try {
        fgetcsv($file, escape: '');
        while ($row = fgetcsv($file, escape: '')) {
            [$id,$sku,$dbId,$category,$name,$price] = $row;
            $p = $bySku[$sku] ?? null;
            if (!$p || $p['id'] !== $id || $p['category_name'] !== $category ||
                $p['name'] !== $name || (float)$price !== $p['price'] || isset($target[$sku])) {
                throw new RuntimeException('Catalog mapping mismatch');
            }
            // The full demo lists extra sizes. Only offer the reconciled pairs here.
            $p['sizes_by_color'] = [];
            foreach ($p['variants'] as &$variant) {
                $p['sizes_by_color'][$variant['color']][] = $variant['size'];
                unset($variant['stock_quantity'], $variant['reorder_level']);
            }
            unset($variant);
            $p['sizes'] = array_values(array_unique(array_column($p['variants'], 'size')));
            $p['colors'] = array_keys($p['sizes_by_color']);
            $target[$sku] = $p;
        }
    } finally {
        fclose($file);
    }
    $counts = array_count_values(array_column($target, 'category_id'));
    if (count($counts) !== 5 || min($counts) !== 8 || max($counts) !== 8) {
        throw new RuntimeException('Unbalanced catalog');
    }
    return array_values($target);
}
