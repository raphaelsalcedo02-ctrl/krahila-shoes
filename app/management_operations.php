<?php

require_once __DIR__ . '/supabase_client.php';

function getManagementOperationsModules(): array
{
    return [
        'shipping' => [
            'label' => 'Shipments',
            'title' => 'Shipping configuration',
            'table' => 'shipping_methods',
            'select' => 'id,method_name,description,shipping_fee,estimated_days,is_active,created_at',
            'allowed_roles' => ['admin', 'manager'],
            'columns' => [
                'id' => 'Method ID', 'method_name' => 'Method',
                'description' => 'Description', 'shipping_fee' => 'Fee',
                'estimated_days' => 'Estimate', 'is_active' => 'Status',
                'created_at' => 'Created'
            ]
        ],
        'customers' => [
            'label' => 'Customers',
            'title' => 'Customers',
            'table' => 'customers',
            'select' => 'id,full_name,email,phone,address,notes,created_at',
            'allowed_roles' => ['admin', 'manager', 'sales'],
            'columns' => [
                'id' => 'Customer ID', 'full_name' => 'Name',
                'email' => 'Email', 'phone' => 'Phone',
                'address' => 'Address', 'notes' => 'Notes',
                'created_at' => 'Created'
            ]
        ],
        'inventory' => [
            'label' => 'Inventory',
            'title' => 'Inventory movements',
            'table' => 'inventory_movements',
            'select' => 'id,variant_id,movement_type,quantity_change,reference_number,notes,created_at',
            'allowed_roles' => ['admin', 'manager', 'inventory'],
            'columns' => [
                'id' => 'Movement ID',
                'variant_id' => 'Variant ID',
                'movement_type' => 'Type',
                'quantity_change' => 'Quantity',
                'reference_number' => 'Reference',
                'notes' => 'Notes',
                'created_at' => 'Created'
            ]
        ],
        'suppliers' => [
            'label' => 'Suppliers',
            'title' => 'Suppliers',
            'table' => 'suppliers',
            'select' => 'id,supplier_name,contact_person,email,phone,address,is_active,created_at',
            'allowed_roles' => ['admin', 'manager'],
            'columns' => [
                'id' => 'Supplier ID',
                'supplier_name' => 'Supplier',
                'contact_person' => 'Contact',
                'email' => 'Email',
                'phone' => 'Phone',
                'address' => 'Address',
                'is_active' => 'Status',
                'created_at' => 'Created'
            ]
        ],
        'purchase-orders' => [
            'label' => 'Purchase Orders',
            'title' => 'Purchase orders',
            'table' => 'purchase_orders',
            'select' => 'id,supplier_id,order_number,order_date,expected_date,status,total_amount,notes,created_at',
            'allowed_roles' => ['admin', 'manager', 'inventory'],
            'columns' => [
                'id' => 'Order ID',
                'supplier_id' => 'Supplier ID',
                'order_number' => 'Order number',
                'order_date' => 'Order date',
                'expected_date' => 'Expected',
                'status' => 'Status',
                'total_amount' => 'Total',
                'notes' => 'Notes',
                'created_at' => 'Created'
            ]
        ],
        'sales' => [
            'label' => 'Sales',
            'title' => 'Sales',
            'table' => 'sales',
            'select' => 'id,customer_id,sale_number,sale_date,subtotal,discount,total_amount,payment_method,payment_status,sale_status,notes,created_at',
            'allowed_roles' => ['admin', 'manager', 'sales'],
            'columns' => [
                'id' => 'Sale ID',
                'customer_id' => 'Customer ID',
                'sale_number' => 'Sale number',
                'sale_date' => 'Sale date',
                'subtotal' => 'Subtotal',
                'discount' => 'Discount',
                'total_amount' => 'Total',
                'payment_method' => 'Payment method',
                'payment_status' => 'Payment',
                'sale_status' => 'Status',
                'notes' => 'Notes',
                'created_at' => 'Created'
            ]
        ],
        'returns' => [
            'label' => 'Returns',
            'title' => 'Sales returns',
            'table' => 'sales_returns',
            'select' => 'id,sale_id,return_number,return_date,reason,status,notes,created_at',
            'allowed_roles' => ['admin', 'manager', 'sales'],
            'columns' => [
                'id' => 'Return ID',
                'sale_id' => 'Sale ID',
                'return_number' => 'Return number',
                'return_date' => 'Return date',
                'reason' => 'Reason',
                'status' => 'Status',
                'notes' => 'Notes',
                'created_at' => 'Created'
            ]
        ],
        'payments' => [
            'label' => 'Payments',
            'title' => 'Payments',
            'table' => 'payments',
            'select' => 'id,sale_id,payment_reference,payment_method,amount,status,paid_at,notes,created_at',
            'allowed_roles' => ['admin', 'manager', 'sales'],
            'columns' => [
                'id' => 'Payment ID',
                'sale_id' => 'Sale ID',
                'payment_reference' => 'Reference',
                'payment_method' => 'Method',
                'amount' => 'Amount',
                'status' => 'Status',
                'paid_at' => 'Paid at',
                'notes' => 'Notes',
                'created_at' => 'Created'
            ]
        ]
    ];
}

function loadManagementOperationsRows(
    string $table,
    string $select,
    string $accessToken
): array {
    if ($table === '' || $select === '' || $accessToken === '') {
        return ['ok' => false, 'rows' => [], 'status' => 400];
    }

    try {
        $response = supabaseRequest(
            'GET',
            $table . '?select=' . rawurlencode($select)
                . '&limit=100',
            null,
            $accessToken,
            15
        );
    } catch (RuntimeException $exception) {
        error_log('KRAHILA management operations read failed.');
        return ['ok' => false, 'rows' => [], 'status' => 502];
    }

    $status = (int) ($response['status'] ?? 0);
    $rows = $response['data'] ?? null;

    if ($status < 200 || $status >= 300 || !is_array($rows)) {
        error_log(
            'KRAHILA management operations read returned HTTP '
            . $status
            . '.'
        );
        return ['ok' => false, 'rows' => [], 'status' => $status];
    }

    $validRows = [];

    foreach ($rows as $row) {
        if (!is_array($row)) {
            return ['ok' => false, 'rows' => [], 'status' => 502];
        }
        $validRows[] = $row;
    }

    return ['ok' => true, 'rows' => $validRows, 'status' => $status];
}

function validateManagementSupplierAction(array $input): array
{
    $action = $input['action'] ?? 'create';

    if (!is_string($action) || !in_array($action, ['create', 'update'], true)) {
        return [
            'ok' => false,
            'action' => null,
            'supplier_id' => null,
            'error' => 'Choose a valid supplier action.'
        ];
    }

    if ($action === 'create') {
        return [
            'ok' => true,
            'action' => 'create',
            'supplier_id' => null,
            'error' => null
        ];
    }

    $supplierId = filter_var(
        $input['supplier_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    if ($supplierId === false || $supplierId <= 0) {
        return [
            'ok' => false,
            'action' => null,
            'supplier_id' => null,
            'error' => 'A valid supplier ID is required.'
        ];
    }

    return [
        'ok' => true,
        'action' => 'update',
        'supplier_id' => $supplierId,
        'error' => null
    ];
}

function validateManagementSupplierInput(array $input): array
{
    $allowed = [
        'supplier_name',
        'contact_person',
        'email',
        'phone',
        'address',
        'is_active'
    ];
    $payload = [];
    $errors = [];

    foreach ($allowed as $field) {
        $value = $input[$field] ?? '';
        if ($field === 'is_active') {
            $payload[$field] = is_string($value) && in_array($value, ['1', 'true'], true);
            continue;
        }
        if (!is_string($value)) {
            $errors[] = 'Invalid supplier field.';
            continue;
        }
        $value = trim($value);
        $max = match ($field) {
            'supplier_name' => 150,
            'contact_person' => 100,
            'email' => 150,
            'phone' => 30,
            'address' => 1000,
            default => 150
        };
        if ($value !== '' && strlen($value) > $max) {
            $errors[] = ucfirst(str_replace('_', ' ', $field)) . ' is too long.';
        }
        if ($field === 'email' && $value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = 'Enter a valid supplier email.';
        }
        $payload[$field] = $value === '' ? null : $value;
    }

    if (!is_string($payload['supplier_name'] ?? null) || trim((string) $payload['supplier_name']) === '') {
        $errors[] = 'Supplier name is required.';
    }

    return ['ok' => $errors === [], 'payload' => $payload, 'errors' => $errors];
}

function createManagementSupplier(string $accessToken, array $payload): array
{
    try {
        $response = supabaseRequest(
            'POST',
            'suppliers?select=id,supplier_name',
            $payload,
            $accessToken,
            15
        );
    } catch (RuntimeException $exception) {
        return ['ok' => false, 'status' => 502];
    }
    $status = (int) ($response['status'] ?? 0);
    $rows = $response['data'] ?? null;
    return [
        'ok' => $status >= 200 && $status < 300 && is_array($rows),
        'status' => $status
    ];
}

function updateManagementSupplier(
    string $accessToken,
    int $supplierId,
    array $payload
): array {
    try {
        $response = supabaseRequest(
            'PATCH',
            'suppliers?id=eq.' . $supplierId
                . '&select=id,supplier_name',
            $payload,
            $accessToken,
            15
        );
    } catch (RuntimeException $exception) {
        return ['ok' => false, 'status' => 502];
    }
    $status = (int) ($response['status'] ?? 0);
    $rows = $response['data'] ?? null;
    return [
        'ok' => $status >= 200 && $status < 300 && is_array($rows) && $rows !== [],
        'status' => $status
    ];
}

function adjustManagementVariantStock(
    string $accessToken,
    int $variantId,
    int $quantityChange,
    string $referenceNumber,
    string $notes
): array {
    try {
        $response = supabaseRequest(
            'POST',
            'rpc/adjust_product_variant_stock',
            [
                'p_variant_id' => $variantId,
                'p_quantity_change' => $quantityChange,
                'p_movement_type' => 'adjustment',
                'p_reference_number' => $referenceNumber,
                'p_notes' => $notes
            ],
            $accessToken,
            15
        );
    } catch (RuntimeException $exception) {
        return ['ok' => false, 'status' => 502];
    }
    $status = (int) ($response['status'] ?? 0);
    $data = $response['data'] ?? null;
    return [
        'ok' => $status >= 200 && $status < 300 && is_array($data),
        'status' => $status
    ];
}

function createManagementStaffSale(
    string $accessToken,
    ?int $customerId,
    int $variantId,
    int $quantity,
    string $paymentMethod,
    string $notes
): array {
    try {
        $response = supabaseRequest(
            'POST',
            'rpc/create_staff_sale',
            [
                'p_customer_id' => $customerId,
                'p_items' => [['variant_id' => $variantId, 'quantity' => $quantity]],
                'p_payment_method' => $paymentMethod,
                'p_notes' => $notes
            ],
            $accessToken,
            15
        );
    } catch (RuntimeException $exception) {
        return ['ok' => false, 'status' => 502];
    }
    $status = (int) ($response['status'] ?? 0);
    return ['ok' => $status >= 200 && $status < 300, 'status' => $status];
}

function createManagementSalesReturn(
    string $accessToken,
    int $saleId,
    int $saleItemId,
    int $quantity,
    string $condition,
    string $reason,
    string $notes
): array {
    try {
        $response = supabaseRequest(
            'POST',
            'rpc/create_sales_return',
            [
                'p_sale_id' => $saleId,
                'p_reason' => $reason,
                'p_notes' => $notes,
                'p_items' => [[
                    'sale_item_id' => $saleItemId,
                    'quantity_returned' => $quantity,
                    'condition' => $condition,
                    'notes' => $notes
                ]]
            ],
            $accessToken,
            15
        );
    } catch (RuntimeException $exception) {
        return ['ok' => false, 'status' => 502];
    }
    $status = (int) ($response['status'] ?? 0);
    return ['ok' => $status >= 200 && $status < 300, 'status' => $status];
}

function recordManagementSalesPayment(
    string $accessToken,
    int $saleId,
    string $reference,
    string $paymentMethod,
    string $amount,
    string $paymentStatus,
    string $notes
): array {
    if (!is_numeric($amount) || (float) $amount <= 0) {
        return ['ok' => false, 'status' => 400];
    }
    try {
        $response = supabaseRequest(
            'POST',
            'rpc/record_sales_payment',
            [
                'p_sale_id' => $saleId,
                'p_payment_reference' => $reference,
                'p_payment_method' => $paymentMethod,
                'p_amount' => (float) $amount,
                'p_status' => $paymentStatus,
                'p_notes' => $notes
            ],
            $accessToken,
            15
        );
    } catch (RuntimeException $exception) {
        return ['ok' => false, 'status' => 502];
    }
    $status = (int) ($response['status'] ?? 0);
    return ['ok' => $status >= 200 && $status < 300, 'status' => $status];
}

function receiveManagementPurchaseOrder(
    string $accessToken,
    int $purchaseOrderId,
    int $purchaseOrderItemId,
    int $quantityReceived
): array {
    try {
        $response = supabaseRequest(
            'POST',
            'rpc/receive_purchase_order',
            [
                'p_purchase_order_id' => $purchaseOrderId,
                'p_items' => [[
                    'purchase_order_item_id' => $purchaseOrderItemId,
                    'quantity_received' => $quantityReceived
                ]]
            ],
            $accessToken,
            15
        );
    } catch (RuntimeException $exception) {
        return ['ok' => false, 'status' => 502];
    }
    $status = (int) ($response['status'] ?? 0);
    return ['ok' => $status >= 200 && $status < 300, 'status' => $status];
}
