<?php

declare(strict_types=1);

require_once __DIR__ . '/supabase_client.php';
require_once __DIR__ . '/order_status.php';
require_once __DIR__ . '/sales_ledger.php';
require_once __DIR__ . '/management_analytics.php';

function buildOrderShippingAddress(array $sale): string
{
    $parts = [];
    foreach ([
        $sale['shipping_address_snapshot'] ?? null,
        $sale['shipping_recipient_name'] ?? null,
        $sale['shipping_address_line'] ?? null,
        $sale['shipping_city'] ?? null,
        $sale['shipping_province'] ?? null,
        $sale['shipping_zone_name_snapshot'] ?? null,
    ] as $part) {
        if (is_string($part) && trim($part) !== '') {
            $trimmed = trim($part);
            if (!in_array($trimmed, $parts, true)) {
                $parts[] = $trimmed;
            }
        }
    }

    if ($parts === [] && is_array($sale['customers'] ?? null)) {
        $customerAddress = $sale['customers']['address'] ?? null;
        if (is_string($customerAddress) && trim($customerAddress) !== '') {
            $parts[] = trim($customerAddress);
        }
    }

    return $parts !== [] ? implode(', ', $parts) : 'Not provided';
}

function normalizeManagementOrderRow(array $row): array
{
    $items = [];
    $totalQty = 0;
    foreach (($row['sale_items'] ?? []) as $item) {
        if (!is_array($item)) {
            continue;
        }
        $qty = (int) ($item['quantity'] ?? 0);
        $totalQty += $qty;
        $name = $item['product_name_snapshot']
            ?? ($item['product_variants']['products']['name'] ?? 'Product');
        $size = $item['size_snapshot'] ?? ($item['product_variants']['size'] ?? null);
        $color = $item['color_snapshot'] ?? ($item['product_variants']['color'] ?? null);
        $label = (string) $name;
        $details = array_filter([
            is_string($size) && $size !== '' ? 'Size ' . $size : null,
            is_string($color) && $color !== '' ? $color : null,
        ]);
        if ($details !== []) {
            $label .= ' (' . implode(', ', $details) . ')';
        }
        $items[] = [
            'label' => $label,
            'quantity' => $qty,
            'line_total' => (float) ($item['line_total'] ?? 0),
        ];
    }

    $customerName = is_array($row['customers'] ?? null)
        ? (string) ($row['customers']['full_name'] ?? 'Walk-in / Guest')
        : 'Walk-in / Guest';

    $orderStatus = normalizeOrderStatusValue(
        $row['order_status'] ?? null,
        $row['sale_status'] ?? null
    );
    $deliveryStatus = normalizeDeliveryStatusValue(
        $row['delivery_status'] ?? null,
        $row['sale_status'] ?? null
    );
    $paymentStatus = normalizePaymentStatusValue($row['payment_status'] ?? null);

    $history = [];
    if (is_array($row['order_status_history'] ?? null)) {
        $history = $row['order_status_history'];
        usort($history, static function ($a, $b): int {
            return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
        });
    }

    return [
        'id' => (int) ($row['id'] ?? 0),
        'sale_number' => (string) ($row['sale_number'] ?? ('#' . ($row['id'] ?? ''))),
        'customer_name' => $customerName,
        'items' => $items,
        'total_quantity' => $totalQty,
        'total_amount' => (float) ($row['total_amount'] ?? 0),
        'ledger' => salesLedger($row),
        'sale_date' => (string) ($row['sale_date'] ?? ''),
        'shipping_address' => buildOrderShippingAddress($row),
        'payment_method' => (string) ($row['payment_method'] ?? ''),
        'order_status' => $orderStatus,
        'delivery_status' => $deliveryStatus,
        'payment_status' => $paymentStatus,
        'estimated_delivery_date' => is_string($row['estimated_delivery_date'] ?? null)
            ? $row['estimated_delivery_date']
            : null,
        'history' => $history,
        'notes' => (string) ($row['notes'] ?? ''),
    ];
}

function loadManagementOrdersFromSupabase(string $accessToken): array
{
    if ($accessToken === '') {
        return ['ok' => false, 'orders' => [], 'schema_ready' => false, 'error' => 'Session unavailable.'];
    }

    $extendedSelect = 'id,sale_number,sale_date,total_amount,payment_method,payment_status,sale_status,'
        . 'order_status,delivery_status,estimated_delivery_date,shipping_address_snapshot,'
        . 'shipping_zone_name_snapshot,notes,'
        . 'payments(id,payment_reference,status,amount,paid_at),customers(id,full_name,email,phone,address),'
        . 'sale_items(id,quantity,unit_price,line_total,product_name_snapshot,size_snapshot,color_snapshot,'
        . 'product_variants(size,color,products(name))),'
        . 'order_status_history(id,status_type,previous_status,new_status,changed_by_email,note,created_at)';

    $baseSelect = 'id,sale_number,sale_date,total_amount,payment_method,payment_status,sale_status,'
        . 'shipping_zone_name_snapshot,notes,'
        . 'payments(id,payment_reference,status,amount,paid_at),customers(id,full_name,email,phone,address),'
        . 'sale_items(id,quantity,unit_price,line_total,product_name_snapshot,size_snapshot,color_snapshot,'
        . 'product_variants(size,color,products(name)))';

    $schemaReady = true;
    $rows = [];

    try {
        $rows = iterator_to_array(reportRows('sales?select=' . $extendedSelect, $accessToken), false);
    } catch (RuntimeException $e) {
        $schemaReady = false;
        try {
            $rows = iterator_to_array(reportRows('sales?select=' . $baseSelect, $accessToken), false);
        } catch (RuntimeException $fallbackError) {
            return [
                'ok' => false,
                'orders' => [],
                'schema_ready' => false,
                'error' => 'Unable to load orders from Supabase.',
            ];
        }
    }

    usort($rows, static function ($a, $b): int {
        return strcmp((string) ($b['sale_date'] ?? ''), (string) ($a['sale_date'] ?? ''));
    });

    $orders = array_map('normalizeManagementOrderRow', $rows);

    return [
        'ok' => true,
        'orders' => $orders,
        'schema_ready' => $schemaReady,
        'error' => '',
    ];
}

function computeOrderManagementMetrics(array $orders): array
{
    $metrics = [
        'total_orders' => 0,
        'pending_orders' => 0,
        'processing_orders' => 0,
        'shipped_orders' => 0,
        'delivered_orders' => 0,
        'cancelled_orders' => 0,
        'paid_orders' => 0,
        'unpaid_orders' => 0,
        'collected_revenue_cents' => 0,
        'outstanding_payments_cents' => 0,
    ];

    foreach ($orders as $order) {
        $metrics['total_orders']++;
        $orderStatus = $order['order_status'];
        $deliveryStatus = $order['delivery_status'];
        $paymentStatus = $order['payment_status'];
        $metrics['collected_revenue_cents'] += $order['ledger']['collected'];
        $metrics['outstanding_payments_cents'] += $order['ledger']['outstanding'];

        if ($orderStatus === 'pending') {
            $metrics['pending_orders']++;
        }
        if ($orderStatus === 'processing') {
            $metrics['processing_orders']++;
        }
        if ($orderStatus === 'cancelled') {
            $metrics['cancelled_orders']++;
        }
        if ($deliveryStatus === 'shipped') {
            $metrics['shipped_orders']++;
        }
        if ($deliveryStatus === 'delivered') {
            $metrics['delivered_orders']++;
        }

        if ($paymentStatus === 'paid') {
            $metrics['paid_orders']++;
        } elseif ($paymentStatus === 'unpaid') {
            $metrics['unpaid_orders']++;
        }
    }

    return $metrics;
}

function filterManagementOrders(array $orders, array $filters): array
{
    $query = strtolower(trim((string) ($filters['q'] ?? '')));
    $from = trim((string) ($filters['from'] ?? ''));
    $until = trim((string) ($filters['until'] ?? ''));
    $orderStatus = trim((string) ($filters['order_status'] ?? ''));
    $deliveryStatus = trim((string) ($filters['delivery_status'] ?? ''));
    $paymentStatus = trim((string) ($filters['payment_status'] ?? ''));
    $zone = new DateTimeZone('Asia/Manila');

    return array_values(array_filter($orders, static function (array $order) use (
        $query,
        $from,
        $until,
        $orderStatus,
        $deliveryStatus,
        $paymentStatus,
        $zone
    ): bool {
        if ($query !== '') {
            $haystack = strtolower(
                $order['sale_number'] . ' ' . $order['id'] . ' ' . $order['customer_name']
            );
            if (!str_contains($haystack, $query)) {
                return false;
            }
        }

        if ($orderStatus !== '' && $order['order_status'] !== $orderStatus) {
            return false;
        }
        if ($deliveryStatus !== '' && $order['delivery_status'] !== $deliveryStatus) {
            return false;
        }
        if ($paymentStatus !== '' && $order['payment_status'] !== $paymentStatus) {
            return false;
        }

        if ($from !== '' || $until !== '') {
            if ($order['sale_date'] === '') {
                return false;
            }
            try {
                $day = (new DateTimeImmutable($order['sale_date'], $zone))
                    ->setTimezone($zone)
                    ->format('Y-m-d');
            } catch (Exception $e) {
                return false;
            }
            if ($from !== '' && $day < $from) {
                return false;
            }
            if ($until !== '' && $day > $until) {
                return false;
            }
        }

        return true;
    }));
}

function updateOrderManagementStatusViaRpc(
    string $accessToken,
    int $saleId,
    string $orderStatus,
    string $deliveryStatus,
    string $paymentStatus,
    ?string $estimatedDeliveryDate,
    ?string $note,
    bool $confirmSensitive
): array {
    if ($accessToken === '' || $saleId <= 0) {
        return ['ok' => false, 'status' => 400, 'message' => 'Invalid order request.'];
    }

    $eta = ($estimatedDeliveryDate !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $estimatedDeliveryDate))
        ? $estimatedDeliveryDate
        : null;

    try {
        $response = supabaseRequest(
            'POST',
            'rpc/update_order_management_status',
            [
                'p_sale_id' => $saleId,
                'p_order_status' => $orderStatus,
                'p_delivery_status' => $deliveryStatus,
                'p_payment_status' => $paymentStatus,
                'p_estimated_delivery_date' => $eta,
                'p_note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'p_confirm_sensitive' => $confirmSensitive,
            ],
            $accessToken,
            20
        );
    } catch (RuntimeException $e) {
        return ['ok' => false, 'status' => 502, 'message' => 'Unable to reach Supabase to update order status.'];
    }

    $status = (int) ($response['status'] ?? 0);
    if ($status >= 200 && $status < 300) {
        return ['ok' => true, 'status' => $status, 'message' => 'Order status updated.'];
    }

    $data = $response['data'] ?? null;
    $msg = is_array($data)
        ? ($data['message'] ?? $data['error_description'] ?? $data['hint'] ?? 'Status update rejected.')
        : 'Status update rejected.';

    return ['ok' => false, 'status' => $status, 'message' => (string) $msg];
}
