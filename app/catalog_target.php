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
    // Keep the first four reconciled SKUs per category, matching the live catalog.
    $activeSkus = [1,2,3,4,21,22,23,24,36,37,38,39,48,49,50,51,63,64,65,66];
    $activeSkus = array_map(static fn(int $n): string => sprintf('KRA-DEMO-%03d', $n), $activeSkus);
    $target = array_intersect_key($target, array_flip($activeSkus));
    $counts = array_count_values(array_column($target, 'category_id'));
    if (count($target) !== 20 || count($counts) !== 5 || min($counts) !== 4 || max($counts) !== 4) {
        throw new RuntimeException('Unbalanced active catalog');
    }
    return array_values($target);
}
