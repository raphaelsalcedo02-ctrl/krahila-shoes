<?php
// Only mapped styles have verified product photos and size/color combinations.
function targetCatalog(array $products): array
{
    $bySku = array_column($products, null, 'sku');
    if (PHP_SAPI !== 'cli' && (getenv('VERCEL') === '1' || getenv('KRAHILA_DEMO') !== '1')) {
        require_once __DIR__.'/live_catalog.php';
        static $live;
        try {
            return $live ??= loadLiveCatalog($bySku);
        } catch (Throwable $e) {
            http_response_code(503);
            exit('The catalog is temporarily unavailable. Please try again shortly.');
        }
    }
    $target = [];
    $file = fopen(__DIR__.'/../database/catalog-active.csv', 'r');
    try {
        fgetcsv($file, escape: '');
        while ($row = fgetcsv($file, escape: '')) {
            [$id,$sku,$dbId,$category,$name,$price] = $row;
            $p = $bySku[$sku] ?? null;
            if (!$p || $p['id'] !== $id || $p['category_name'] !== $category ||
                $p['name'] !== $name || (float)$price !== $p['price'] || isset($target[$sku])) {
                throw new RuntimeException('Catalog mapping mismatch');
            }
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
    if (count($counts) !== 5 || min($counts) !== 4 || max($counts) !== 4) {
        throw new RuntimeException('Unbalanced active catalog');
    }
    return array_values($target);
}
