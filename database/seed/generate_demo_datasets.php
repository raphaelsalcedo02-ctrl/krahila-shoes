<?php
if (PHP_SAPI !== 'cli') exit;
putenv('KRAHILA_CATALOG_SIZE=75');

require_once __DIR__ . '/../../app/demo_catalog.php';

$seedDirectory = __DIR__;

function writeSeedJson(string $directory, string $filename, array $data): void
{
    $json = json_encode(
        $data,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );

    if ($json === false || file_put_contents(
        $directory . '/' . $filename,
        $json . PHP_EOL
    ) === false) {
        throw new RuntimeException('Could not write ' . $filename);
    }
}

$categories = [];
$categoryId = 1;

foreach (getDemoCatalogCategories() as $category) {
    $categories[] = [
        'id' => $categoryId++,
        'demo_key' => $category['id'],
        'name' => $category['name'],
        'description' => $category['description'],
        'is_active' => true,
        'local_seed_only' => true
    ];
}

writeSeedJson($seedDirectory, 'categories.json', $categories);

$categoryIds = [
    'sneakers' => 1,
    'casual-shoes' => 2,
    'formal-shoes' => 3,
    'sports-shoes' => 4,
    'sandals' => 5
];
$products = [];
$variants = [];
$productId = 1001;
$variantId = 5001;

foreach (getDemoCatalogProducts() as $demoProduct) {
    $products[] = [
        'id' => $productId,
        'category_id' => $categoryIds[$demoProduct['category_id']],
        'demo_key' => $demoProduct['id'],
        'sku' => $demoProduct['sku'],
        'name' => $demoProduct['name'],
        'brand' => $demoProduct['brand'],
        'description' => $demoProduct['description'],
        'price' => number_format($demoProduct['price'], 2, '.', ''),
        'image_url' => '/' . $demoProduct['image'],
        'is_active' => true,
        'created_at' => '2024-01-01T08:00:00+08:00',
        'local_seed_only' => true
    ];

    foreach ($demoProduct['variants'] as $demoVariant) {
        $variants[] = [
            'id' => $variantId,
            'product_id' => $productId,
            'demo_variant_key' => $demoVariant['id'],
            'size' => $demoVariant['size'],
            'color' => $demoVariant['color'],
            'stock_quantity' => $demoVariant['stock_quantity'],
            'reorder_level' => $demoVariant['reorder_level'],
            'created_at' => '2024-01-01T08:00:00+08:00',
            'local_seed_only' => true
        ];
        $variantId++;
    }

    $productId++;
}

writeSeedJson($seedDirectory, 'products.json', $products);
writeSeedJson($seedDirectory, 'product_variants.json', $variants);

$suppliers = [];
for ($index = 1; $index <= 10; $index++) {
    $suppliers[] = [
        'id' => 2000 + $index,
        'name' => 'Fictional Footwear Supply ' . str_pad((string) $index, 2, '0', STR_PAD_LEFT),
        'contact_name' => 'Demo Representative ' . $index,
        'email' => 'supplier' . $index . '@example.invalid',
        'phone' => '+63 900 000 00' . str_pad((string) $index, 2, '0', STR_PAD_LEFT),
        'address' => 'Demo Supplier Address, Philippines',
        'is_active' => true,
        'local_seed_only' => true,
        'schema_unverified' => true
    ];
}
writeSeedJson($seedDirectory, 'suppliers.json', $suppliers);

$purchaseOrders = [];
$purchaseOrderItems = [];
$purchaseOrderItemId = 4001;
$purchaseOrderItemCount = 0;

for ($index = 1; $index <= 12; $index++) {
    $poMonthOffset = (int) floor((($index - 1) * 35) / 11);
    $poYear = 2024 + intdiv($poMonthOffset, 12);
    $poMonth = 1 + ($poMonthOffset % 12);
    $poDay = 2 + (($index - 1) % 20);
    $purchaseOrders[] = [
        'id' => 3000 + $index,
        'supplier_id' => 2000 + (($index - 1) % 10) + 1,
        'po_number' => 'KRA-DEMO-PO-' . str_pad((string) $index, 4, '0', STR_PAD_LEFT),
        'order_date' => sprintf('%04d-%02d-%02dT08:00:00+08:00', $poYear, $poMonth, $poDay),
        'status' => $index % 4 === 0 ? 'pending' : 'received',
        'total_amount' => null,
        'notes' => 'Fictional demonstration purchase order.',
        'local_seed_only' => true,
        'schema_unverified' => true
    ];

    for ($itemIndex = 0; $itemIndex < 5; $itemIndex++) {
        $variantIndex = (($index - 1) * 5 + $itemIndex) % count($variants);
        $variant = $variants[$variantIndex];
        $productIndex = array_search($variant['product_id'], array_column($products, 'id'), true);
        $unitCost = (float) $products[$productIndex]['price'] * 0.55;
        $quantity = 10 + (($index + $itemIndex) % 20);
        $lineTotal = $unitCost * $quantity;

        $purchaseOrderItems[] = [
            'id' => $purchaseOrderItemId++,
            'purchase_order_id' => 3000 + $index,
            'variant_id' => $variant['id'],
            'quantity' => $quantity,
            'unit_cost' => number_format($unitCost, 2, '.', ''),
            'line_total' => number_format($lineTotal, 2, '.', ''),
            'local_seed_only' => true,
            'schema_unverified' => true
        ];
        $purchaseOrderItemCount++;
    }
}

foreach ($purchaseOrders as &$purchaseOrder) {
    $total = 0.0;
    foreach ($purchaseOrderItems as $item) {
        if ($item['purchase_order_id'] === $purchaseOrder['id']) {
            $total += (float) $item['line_total'];
        }
    }
    $purchaseOrder['total_amount'] = number_format($total, 2, '.', '');
}
unset($purchaseOrder);

writeSeedJson($seedDirectory, 'purchase_orders.json', $purchaseOrders);
writeSeedJson($seedDirectory, 'purchase_order_items.json', $purchaseOrderItems);

$customers = [];
for ($index = 1; $index <= 10; $index++) {
    $customers[] = [
        'id' => 6000 + $index,
        'full_name' => 'Demo Customer ' . str_pad((string) $index, 2, '0', STR_PAD_LEFT),
        'email' => 'demo.customer.' . $index . '@example.invalid',
        'phone' => '+63 900 100 1' . str_pad((string) $index, 3, '0', STR_PAD_LEFT),
        'address' => 'Fictional Address ' . $index . ', Philippines',
        'notes' => 'Synthetic demonstration customer.',
        'created_at' => '2024-01-01T08:00:00+08:00',
        'local_seed_only' => true
    ];
}
writeSeedJson($seedDirectory, 'customers.json', $customers);

$sales = [];
$saleItems = [];
$inventoryMovements = [];
$payments = [];
$saleItemId = 8001;
$movementId = 9001;
$paymentId = 12001;

for ($index = 1; $index <= 20; $index++) {
    $saleId = 7000 + $index;
    $saleMonthOffset = (int) floor((($index - 1) * 35) / 19);
    $saleYear = 2024 + intdiv($saleMonthOffset, 12);
    $saleMonth = 1 + ($saleMonthOffset % 12);
    $saleDay = 5 + (($index - 1) % 20);
    $saleTimestamp = sprintf('%04d-%02d-%02dT10:00:00+08:00', $saleYear, $saleMonth, $saleDay);
    $subtotal = 0.0;
    $itemsForSale = [];

    for ($itemIndex = 0; $itemIndex < 3; $itemIndex++) {
        $variantIndex = (($index - 1) * 3 + $itemIndex) % count($variants);
        $variant = $variants[$variantIndex];
        $productIndex = array_search($variant['product_id'], array_column($products, 'id'), true);
        $unitPrice = (float) $products[$productIndex]['price'];
        $quantity = 1 + (($index + $itemIndex) % 3);
        $discount = 0.0;
        $lineTotal = ($unitPrice * $quantity) - $discount;
        $subtotal += $lineTotal;

        $saleItems[] = [
            'id' => $saleItemId,
            'sale_id' => $saleId,
            'variant_id' => $variant['id'],
            'quantity' => $quantity,
            'unit_price' => number_format($unitPrice, 2, '.', ''),
            'discount' => '0.00',
            'line_total' => number_format($lineTotal, 2, '.', ''),
            'created_at' => $saleTimestamp,
            'local_seed_only' => true
        ];
        $itemsForSale[] = [
            'id' => $saleItemId,
            'variant_id' => $variant['id'],
            'quantity' => $quantity
        ];
        $saleItemId++;

        $inventoryMovements[] = [
            'id' => $movementId++,
            'variant_id' => $variant['id'],
            'movement_type' => 'sale',
            'quantity_change' => -$quantity,
            'reference_number' => 'KRA-DEMO-SALE-' . str_pad((string) $index, 4, '0', STR_PAD_LEFT),
            'notes' => 'Fictional demo sale stock deduction.',
            'created_at' => $saleTimestamp,
            'local_seed_only' => true
        ];
    }

    $sales[] = [
        'id' => $saleId,
        'customer_id' => 6000 + (($index - 1) % 10) + 1,
        'sale_number' => 'KRA-DEMO-SALE-' . str_pad((string) $index, 4, '0', STR_PAD_LEFT),
        'sale_date' => $saleTimestamp,
        'subtotal' => number_format($subtotal, 2, '.', ''),
        'discount' => '0.00',
        'total_amount' => number_format($subtotal, 2, '.', ''),
        'payment_method' => 'demo_pending',
        'payment_status' => 'pending',
        'sale_status' => 'pending',
        'notes' => 'Synthetic demonstration sale. No real payment was collected.',
        'created_at' => $saleTimestamp,
        'local_seed_only' => true
    ];

    $payments[] = [
        'id' => $paymentId++,
        'sale_id' => $saleId,
        'payment_reference' => 'KRA-DEMO-PAY-' . str_pad((string) $index, 4, '0', STR_PAD_LEFT),
        'payment_method' => 'demo_pending',
        'amount' => number_format($subtotal, 2, '.', ''),
        'status' => 'pending',
        'paid_at' => null,
        'notes' => 'Synthetic pending demonstration payment.',
        'created_at' => $saleTimestamp,
        'local_seed_only' => true
    ];
}

foreach ($variants as $variantIndex => $variant) {
    $inventoryMovements[] = [
        'id' => $movementId++,
        'variant_id' => $variant['id'],
        'movement_type' => 'purchase',
        'quantity_change' => $variant['stock_quantity'],
        'reference_number' => 'KRA-DEMO-STOCK-' . str_pad((string) ($variantIndex + 1), 4, '0', STR_PAD_LEFT),
        'notes' => 'Fictional demonstration opening stock.',
        'created_at' => '2024-01-01T08:00:00+08:00',
        'local_seed_only' => true
    ];
}

writeSeedJson($seedDirectory, 'sales.json', $sales);
writeSeedJson($seedDirectory, 'sale_items.json', $saleItems);
writeSeedJson($seedDirectory, 'inventory_movements.json', $inventoryMovements);
writeSeedJson($seedDirectory, 'payments.json', $payments);

$salesReturns = [];
$salesReturnItems = [];

$saleDatesById = array_column($sales, 'sale_date', 'id');

for ($index = 1; $index <= 10; $index++) {
    $saleItem = $saleItems[($index - 1) * 3];
    $returnBaseDate = new DateTimeImmutable($saleDatesById[$saleItem['sale_id']]);
    $returnDate = $returnBaseDate->modify('+2 days')->format('Y-m-d') . 'T11:00:00+08:00';
    $salesReturns[] = [
        'id' => 10000 + $index,
        'sale_id' => $saleItem['sale_id'],
        'return_number' => 'KRA-DEMO-RET-' . str_pad((string) $index, 4, '0', STR_PAD_LEFT),
        'return_date' => $returnDate,
        'status' => 'pending',
        'refund_amount' => $saleItem['line_total'],
        'notes' => 'Fictional sample return request.',
        'local_seed_only' => true,
        'schema_unverified' => true
    ];

    $salesReturnItems[] = [
        'id' => 11000 + $index,
        'sales_return_id' => 10000 + $index,
        'sale_item_id' => $saleItem['id'],
        'variant_id' => $saleItem['variant_id'],
        'quantity' => 1,
        'line_total' => $saleItem['unit_price'],
        'local_seed_only' => true,
        'schema_unverified' => true
    ];
}

writeSeedJson($seedDirectory, 'sales_returns.json', $salesReturns);
writeSeedJson($seedDirectory, 'sales_return_items.json', $salesReturnItems);
