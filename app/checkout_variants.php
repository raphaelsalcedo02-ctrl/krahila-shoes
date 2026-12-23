<?php
require_once __DIR__ . '/customer_orders.php';

function matchCheckoutItems(array $cart, array $products): array
{
    $verified = [];
    foreach ($cart as $line) {
        $local = $line['product'];
        $matches = [];
        foreach ($products as $product) {
            if ($product['is_active'] !== true || $product['sku'] !== $local['sku']
                || $product['name'] !== $local['name']
                || !is_numeric($product['price']) || (float)$product['price'] !== (float)$local['price']) continue;
            foreach ($product['product_variants'] as $variant) {
                if ((string)$variant['size'] === $line['size'] && $variant['color'] === $line['color']
                    && $variant['stock_quantity'] >= $line['quantity']) {
                    $matches[] = $variant['id'];
                }
            }
        }
        if (count($matches) !== 1) {
            return ['ok'=>false, 'items'=>[], 'message'=>'A product, price or stock selection could not be verified.'];
        }
        $verified[] = ['variant_id'=>$matches[0], 'quantity'=>$line['quantity']];
    }
    return buildVerifiedRpcCartItems($verified);
}

function verifyCheckoutItems(array $cart, string $token): array
{
    $skus = array_unique(array_column(array_column($cart, 'product'), 'sku'));
    try {
        $response = supabaseRequest('GET',
            'products?select=sku,name,price,is_active,product_variants(id,size,color,stock_quantity)'
            . '&is_active=eq.true&sku=in.(' . implode(',', array_map('rawurlencode', $skus)) . ')',
            null, $token, 12);
        if ($response['status'] === 200 && is_array($response['data'])) {
            return matchCheckoutItems($cart, $response['data']);
        }
    } catch (RuntimeException $e) {
        // Never fall back to an unverified local ID.
    }
    return ['ok'=>false, 'items'=>[], 'message'=>'Live product checks are unavailable.'];
}
