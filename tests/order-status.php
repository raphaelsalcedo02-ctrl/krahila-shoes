<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/order_status.php';
require_once __DIR__ . '/../app/management_orders.php';
require_once __DIR__ . '/../app/management_navigation.php';

// 1. Badge color mappings
assert(statusBadgeClass('pending') === 'badge-yellow');
assert(statusBadgeClass('unpaid') === 'badge-yellow');
assert(statusBadgeClass('processing') === 'badge-blue');
assert(statusBadgeClass('shipped') === 'badge-blue');
assert(statusBadgeClass('out_for_delivery') === 'badge-purple');
assert(statusBadgeClass('delivered') === 'badge-green');
assert(statusBadgeClass('completed') === 'badge-green');
assert(statusBadgeClass('paid') === 'badge-green');
assert(statusBadgeClass('cancelled') === 'badge-red');
assert(statusBadgeClass('failed') === 'badge-red');
assert(statusBadgeClass('returned') === 'badge-gray');
assert(statusBadgeClass('refunded') === 'badge-gray');

// 2. Customer tracking steps
$steps = customerTrackingSteps('confirmed', 'preparing_for_shipment');
assert($steps['halted'] === false);
assert($steps['steps'][0]['state'] === 'done');
assert($steps['steps'][1]['state'] === 'done');
assert($steps['steps'][2]['state'] === 'current');
assert($steps['steps'][3]['state'] === 'upcoming');

$halted = customerTrackingSteps('cancelled', 'pending');
assert($halted['halted'] === true);
assert($halted['halt_label'] === 'Cancelled');

// 3. Metrics & COD decoupling (delivered but unpaid must NOT be counted as collected revenue)
$sampleOrders = [
    normalizeManagementOrderRow([
        'id' => 1,
        'sale_number' => 'ORD-001',
        'sale_date' => '2026-05-10T10:00:00+08:00',
        'total_amount' => '1500.00',
        'payment_method' => 'cod',
        'order_status' => 'completed',
        'delivery_status' => 'delivered',
        'payment_status' => 'pending',
        'customers' => ['full_name' => 'Ana Santos'],
        'sale_items' => [['quantity' => 1, 'product_name_snapshot' => 'Runner', 'line_total' => '1500.00']],
    ]),
    normalizeManagementOrderRow([
        'id' => 2,
        'sale_number' => 'ORD-002',
        'sale_date' => '2026-06-11T10:00:00+08:00',
        'total_amount' => '2200.00',
        'payments' => [['id'=>10,'amount'=>2200,'status'=>'completed','paid_at'=>'2026-06-11T11:00:00+08:00']],
        'payment_method' => 'gcash',
        'order_status' => 'processing',
        'delivery_status' => 'shipped',
        'payment_status' => 'paid',
        'customers' => ['full_name' => 'Ben Cruz'],
        'sale_items' => [['quantity' => 2, 'product_name_snapshot' => 'Loafer', 'line_total' => '2200.00']],
    ]),
    normalizeManagementOrderRow([
        'id' => 3,
        'sale_number' => 'ORD-003',
        'sale_date' => '2026-07-12T10:00:00+08:00',
        'total_amount' => '900.00',
        'payment_method' => 'cod',
        'order_status' => 'cancelled',
        'delivery_status' => 'pending',
        'payment_status' => 'pending',
        'customers' => ['full_name' => 'Cara Reyes'],
        'sale_items' => [],
    ]),
];

assert($sampleOrders[0]['delivery_status'] === 'delivered');
assert($sampleOrders[0]['payment_status'] === 'unpaid');

$metrics = computeOrderManagementMetrics($sampleOrders);
assert($metrics['total_orders'] === 3);
assert($metrics['delivered_orders'] === 1);
assert($metrics['shipped_orders'] === 1);
assert($metrics['processing_orders'] === 1);
assert($metrics['cancelled_orders'] === 1);
assert($metrics['paid_orders'] === 1);
assert($metrics['unpaid_orders'] === 2);
assert($metrics['collected_revenue_cents'] === 220000);
assert($metrics['outstanding_payments_cents'] === 150000);

// 4. Filtering
$byCustomer = filterManagementOrders($sampleOrders, ['q' => 'ana']);
assert(count($byCustomer) === 1 && $byCustomer[0]['id'] === 1);
$byDate = filterManagementOrders($sampleOrders, ['from' => '2026-06-01', 'until' => '2026-06-30']);
assert(count($byDate) === 1 && $byDate[0]['id'] === 2);
$byDelivery = filterManagementOrders($sampleOrders, ['delivery_status' => 'delivered']);
assert(count($byDelivery) === 1 && $byDelivery[0]['id'] === 1);

// 5. Role navigation checks
foreach (['admin', 'manager', 'sales'] as $role) {
    $pages = array_column(getManagementNavigationItems($role), 'page');
    assert(in_array('orders', $pages, true));
}
foreach (['inventory', 'customer'] as $role) {
    $pages = array_column(getManagementNavigationItems($role), 'page');
    assert(!in_array('orders', $pages, true));
}

echo "Order status, COD decoupling, metrics, filtering, and role navigation tests passed.\n";
