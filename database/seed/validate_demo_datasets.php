<?php
if (PHP_SAPI !== 'cli') exit;
putenv('KRAHILA_CATALOG_SIZE=75');

require_once __DIR__ . '/../../app/demo_catalog.php';

$products = getDemoCatalogProducts();
$categories = getDemoCatalogCategories();
$categoryIds = [];

foreach ($categories as $category) {
    $categoryIds[$category['id']] = $category['name'];
}

if (count($products) !== 75) {
    throw new RuntimeException(
        'Expected 75 catalog products, got ' . count($products) . '.'
    );
}

$productIds = [];
$skus = [];
$variantKeys = [];
$variantCount = 0;
$missingImages = [];
$categoryCounts = [];

foreach ($products as $product) {
    if (isset($productIds[$product['id']])) {
        throw new RuntimeException('Duplicate product ID: ' . $product['id']);
    }
    $productIds[$product['id']] = true;

    if (isset($skus[$product['sku']])) {
        throw new RuntimeException('Duplicate SKU: ' . $product['sku']);
    }
    $skus[$product['sku']] = true;

    if (!isset($categoryIds[$product['category_id']])) {
        throw new RuntimeException(
            'Unknown category: ' . $product['category_id']
        );
    }

    $categoryCounts[$product['category_name']] =
        ($categoryCounts[$product['category_name']] ?? 0) + 1;

    $imagePath = __DIR__ . '/../../public/' . $product['image'];
    if (!is_file($imagePath)) {
        $missingImages[$product['id']] = $product['image'];
    }

    if (count($product['sizes']) < 3 || count($product['colors']) < 2) {
        throw new RuntimeException(
            'Insufficient product options: ' . $product['id']
        );
    }

    foreach ($product['variants'] as $variant) {
        if ($variant['product_id'] !== $product['id']) {
            throw new RuntimeException(
                'Variant references an invalid demo product.'
            );
        }

        $key = $variant['product_id'] . '|'
            . $variant['size'] . '|'
            . $variant['color'];

        if (isset($variantKeys[$key])) {
            throw new RuntimeException('Duplicate variant: ' . $key);
        }
        $variantKeys[$key] = true;

        if (
            $variant['stock_quantity'] < 0 ||
            $variant['reorder_level'] < 0
        ) {
            throw new RuntimeException(
                'Invalid stock values: ' . $variant['id']
            );
        }

        $variantCount++;
    }
}

if ($missingImages !== []) {
    throw new RuntimeException(
        'Missing product images: ' . json_encode($missingImages)
    );
}

$datasetFiles = glob(__DIR__ . '/*.json');
$datasetData = [];

foreach ($datasetFiles as $datasetFile) {
    $name = basename($datasetFile, '.json');
    $rows = json_decode(file_get_contents($datasetFile), true);

    if (!is_array($rows)) {
        throw new RuntimeException('Invalid JSON: ' . $name);
    }

    $datasetData[$name] = $rows;
}

$datasets = [
    'categories',
    'products',
    'product_variants',
    'suppliers',
    'purchase_orders',
    'purchase_order_items',
    'customers',
    'sales',
    'sale_items',
    'inventory_movements',
    'sales_returns',
    'sales_return_items',
    'payments'
];

foreach ($datasets as $dataset) {
    if (!isset($datasetData[$dataset])) {
        throw new RuntimeException('Missing dataset: ' . $dataset);
    }
}

$idFields = [
    'categories' => 'id',
    'products' => 'id',
    'product_variants' => 'id',
    'suppliers' => 'id',
    'purchase_orders' => 'id',
    'purchase_order_items' => 'id',
    'customers' => 'id',
    'sales' => 'id',
    'sale_items' => 'id',
    'inventory_movements' => 'id',
    'sales_returns' => 'id',
    'sales_return_items' => 'id',
    'payments' => 'id'
];

foreach ($idFields as $dataset => $field) {
    $seen = [];

    foreach ($datasetData[$dataset] as $row) {
        $id = $row[$field];

        if (isset($seen[$id])) {
            throw new RuntimeException(
                'Duplicate ' . $dataset . ' ID: ' . $id
            );
        }
        $seen[$id] = true;
    }
}

$productIdsInSeed = array_column($datasetData['products'], 'id');
$variantIdsInSeed = array_column($datasetData['product_variants'], 'id');

foreach ($datasetData['product_variants'] as $variant) {
    if (!in_array($variant['product_id'], $productIdsInSeed, true)) {
        throw new RuntimeException(
            'Invalid seeded variant product: ' . $variant['id']
        );
    }
}

$customerIds = array_column($datasetData['customers'], 'id');
$saleIds = array_column($datasetData['sales'], 'id');
$saleItemIds = array_column($datasetData['sale_items'], 'id');
$returnIds = array_column($datasetData['sales_returns'], 'id');
$purchaseOrderIds = array_column($datasetData['purchase_orders'], 'id');

foreach ($datasetData['purchase_order_items'] as $item) {
    if (!in_array($item['purchase_order_id'], $purchaseOrderIds, true)) {
        throw new RuntimeException(
            'Invalid purchase-order item reference: ' . $item['id']
        );
    }
}

foreach ($datasetData['sales'] as $sale) {
    if (
        !in_array($sale['customer_id'], $customerIds, true) ||
        $sale['sale_status'] !== 'pending' ||
        $sale['payment_status'] !== 'pending'
    ) {
        throw new RuntimeException(
            'Invalid sample sale reference/status: ' . $sale['id']
        );
    }
}

foreach ($datasetData['sale_items'] as $item) {
    if (
        !in_array($item['sale_id'], $saleIds, true) ||
        !in_array($item['variant_id'], $variantIdsInSeed, true)
    ) {
        throw new RuntimeException(
            'Invalid sale-item reference: ' . $item['id']
        );
    }

    $line = (float) $item['unit_price'] * (int) $item['quantity']
        - (float) $item['discount'];

    if (abs($line - (float) $item['line_total']) > 0.001) {
        throw new RuntimeException(
            'Sale-item total mismatch: ' . $item['id']
        );
    }
}

foreach ($datasetData['inventory_movements'] as $movement) {
    if (!in_array($movement['variant_id'], $variantIdsInSeed, true)) {
        throw new RuntimeException(
            'Invalid inventory movement variant: ' . $movement['id']
        );
    }
}

foreach ($datasetData['payments'] as $payment) {
    if (
        !in_array($payment['sale_id'], $saleIds, true) ||
        $payment['status'] !== 'pending' ||
        $payment['paid_at'] !== null
    ) {
        throw new RuntimeException(
            'Invalid demo payment: ' . $payment['id']
        );
    }
}

foreach ($datasetData['sales_return_items'] as $item) {
    if (
        !in_array($item['sales_return_id'], $returnIds, true) ||
        !in_array($item['sale_item_id'], $saleItemIds, true) ||
        !in_array($item['variant_id'], $variantIdsInSeed, true)
    ) {
        throw new RuntimeException(
            'Invalid sales-return item reference: ' . $item['id']
        );
    }
}

foreach ($categoryCounts as $name => $count) {
    echo $name . '=' . $count . PHP_EOL;
}

echo 'Products=' . count($products) . PHP_EOL;
echo 'Variants=' . $variantCount . PHP_EOL;
echo 'JSON datasets=' . count($datasets) . PHP_EOL;
