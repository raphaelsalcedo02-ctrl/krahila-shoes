<?php
// Only mapped styles have verified product photos and size/color combinations.
function targetCatalog(array $products): array
{
    $bySku = array_column($products, null, 'sku');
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
    // Keep CLI audits and the isolated school ledger independent of external services.
    if (PHP_SAPI !== 'cli' && (getenv('VERCEL') === '1' || getenv('KRAHILA_DEMO') !== '1')) {
        require_once __DIR__.'/supabase_client.php';
        try {
            $result = supabaseRequest('GET', 'products?select=sku&is_active=eq.true&sku=in.('
                . implode(',', array_keys($target)) . ')', null, null, 8);
            if ($result['status'] !== 200 || !is_array($result['data'])) {
                throw new RuntimeException('Invalid catalog response');
            }
            $target = array_intersect_key($target, array_flip(array_column($result['data'], 'sku')));
        } catch (RuntimeException $e) {
            http_response_code(503);
            exit('The catalog is temporarily unavailable. Please try again shortly.');
        }
    }
    return array_values($target);
}
