<?php

require_once __DIR__ . '/../../app/authorization.php';
requireManagementAccess(['admin', 'manager', 'sales']);

require_once __DIR__ . '/../../app/security.php';
require_once __DIR__ . '/../../app/management_layout.php';
require_once __DIR__ . '/../../app/management_orders.php';

$user = getCurrentUser();
$accessToken = is_array($user) ? (string) ($user['access_token'] ?? '') : '';

$actionMessage = '';
$actionError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? null;
    if (!is_string($csrfToken) || !verifyCsrfToken($csrfToken)) {
        http_response_code(403);
        $actionError = 'Invalid security token. Please refresh and try again.';
    } else {
        $saleId = filter_var($_POST['sale_id'] ?? null, FILTER_VALIDATE_INT);
        $orderStatus = is_string($_POST['order_status'] ?? null) ? trim($_POST['order_status']) : '';
        $deliveryStatus = is_string($_POST['delivery_status'] ?? null) ? trim($_POST['delivery_status']) : '';
        $paymentStatus = is_string($_POST['payment_status'] ?? null) ? trim($_POST['payment_status']) : '';
        $eta = is_string($_POST['estimated_delivery_date'] ?? null) ? trim($_POST['estimated_delivery_date']) : null;
        $note = is_string($_POST['status_note'] ?? null) ? trim($_POST['status_note']) : null;
        $confirmSensitive = ($_POST['confirm_sensitive'] ?? '') === '1';

        if (
            $saleId === false || $saleId <= 0 ||
            !array_key_exists($orderStatus, krahilaOrderStatuses()) ||
            !array_key_exists($deliveryStatus, krahilaDeliveryStatuses()) ||
            !array_key_exists($paymentStatus, krahilaPaymentStatuses())
        ) {
            http_response_code(400);
            $actionError = 'Please select valid order, delivery, and payment statuses.';
        } else {
            $res = updateOrderManagementStatusViaRpc(
                $accessToken,
                (int) $saleId,
                $orderStatus,
                $deliveryStatus,
                $paymentStatus,
                $eta,
                $note,
                $confirmSensitive
            );
            if ($res['ok']) {
                $qs = http_build_query(array_filter([
                    'q' => $_GET['q'] ?? null,
                    'from' => $_GET['from'] ?? null,
                    'until' => $_GET['until'] ?? null,
                    'order_status' => $_GET['order_status'] ?? null,
                    'delivery_status' => $_GET['delivery_status'] ?? null,
                    'payment_status' => $_GET['payment_status'] ?? null,
                    'updated' => (string) $saleId,
                ], static fn($v) => $v !== null && $v !== ''));
                header('Location: orders.php' . ($qs !== '' ? '?' . $qs : ''), true, 303);
                exit;
            }
            http_response_code($res['status'] >= 400 ? $res['status'] : 400);
            $actionError = $res['message'];
        }
    }
}

if (isset($_GET['updated'])) {
    $actionMessage = 'Order #' . escapeOutput((string) $_GET['updated']) . ' statuses updated and saved to Supabase.';
}

$filters = [
    'q' => is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '',
    'from' => is_string($_GET['from'] ?? null) ? trim($_GET['from']) : '',
    'until' => is_string($_GET['until'] ?? null) ? trim($_GET['until']) : '',
    'order_status' => is_string($_GET['order_status'] ?? null) ? trim($_GET['order_status']) : '',
    'delivery_status' => is_string($_GET['delivery_status'] ?? null) ? trim($_GET['delivery_status']) : '',
    'payment_status' => is_string($_GET['payment_status'] ?? null) ? trim($_GET['payment_status']) : '',
];

$loaded = loadManagementOrdersFromSupabase($accessToken);
$allOrders = $loaded['orders'];
$metrics = computeOrderManagementMetrics($allOrders);
$filteredOrders = filterManagementOrders($allOrders, $filters);

$limit = 100;
$visibleOrders = array_slice($filteredOrders, 0, $limit);

renderManagementHeader('Orders', 'orders');
?>
<section class="dashboard-intro" aria-labelledby="orders-heading">
    <div>
        <span class="management-section-kicker">ORDER &amp; PAYMENT MANAGEMENT</span>
        <h2 id="orders-heading">Customer orders &amp; fulfillment</h2>
        <p>Manage order, delivery, and payment statuses independently. Marking an order delivered never auto-marks COD as paid.</p>
    </div>
</section>

<?php if (!$loaded['schema_ready'] && $loaded['ok']): ?>
    <section class="data-notice" role="status">
        <span class="data-notice-mark" aria-hidden="true">!</span>
        <p>
            <strong>Migration pending in Supabase.</strong>
            Run <code>database/migrations/20261223_order_payment_status_management.sql</code> in Supabase to enable
            persistent delivery status, status history audit logs, and staff status updates.
        </p>
    </section>
<?php endif; ?>

<?php if ($actionMessage !== ''): ?>
    <p class="management-feedback management-feedback-success" role="status"><?= $actionMessage ?></p>
<?php endif; ?>
<?php if ($actionError !== ''): ?>
    <p class="management-feedback management-feedback-error" role="alert"><?= escapeOutput($actionError) ?></p>
<?php endif; ?>
<?php if (!$loaded['ok']): ?>
    <p class="management-feedback management-feedback-error" role="alert"><?= escapeOutput($loaded['error']) ?></p>
<?php endif; ?>

<section class="dashboard-metrics order-kpi-grid" aria-label="Order and payment metrics">
    <article class="metric-card">
        <span class="metric-label">Total Orders</span>
        <strong class="metric-value"><?= $metrics['total_orders'] ?></strong>
    </article>
    <article class="metric-card">
        <span class="metric-label">Pending Orders</span>
        <strong class="metric-value"><?= $metrics['pending_orders'] ?></strong>
    </article>
    <article class="metric-card">
        <span class="metric-label">Processing Orders</span>
        <strong class="metric-value"><?= $metrics['processing_orders'] ?></strong>
    </article>
    <article class="metric-card">
        <span class="metric-label">Shipped Orders</span>
        <strong class="metric-value"><?= $metrics['shipped_orders'] ?></strong>
    </article>
    <article class="metric-card">
        <span class="metric-label">Delivered Orders</span>
        <strong class="metric-value"><?= $metrics['delivered_orders'] ?></strong>
    </article>
    <article class="metric-card">
        <span class="metric-label">Cancelled Orders</span>
        <strong class="metric-value"><?= $metrics['cancelled_orders'] ?></strong>
    </article>
    <article class="metric-card">
        <span class="metric-label">Paid Orders</span>
        <strong class="metric-value"><?= $metrics['paid_orders'] ?></strong>
    </article>
    <article class="metric-card">
        <span class="metric-label">Unpaid Orders</span>
        <strong class="metric-value"><?= $metrics['unpaid_orders'] ?></strong>
    </article>
    <article class="metric-card">
        <span class="metric-label">Net customer collections</span>
        <strong class="metric-value">₱<?= number_format($metrics['collected_revenue_cents'] / 100, 2) ?></strong>
        <span class="metric-detail">Paid orders only</span>
    </article>
    <article class="metric-card">
        <span class="metric-label">Outstanding Payments</span>
        <strong class="metric-value">₱<?= number_format($metrics['outstanding_payments_cents'] / 100, 2) ?></strong>
        <span class="metric-detail">Unpaid non-cancelled orders</span>
    </article>
</section>

<form class="management-filter-form order-filter-form" method="get" action="orders.php">
    <label>
        <span>Search</span>
        <input type="search" name="q" value="<?= escapeOutput($filters['q']) ?>" placeholder="Customer or Order ID">
    </label>
    <label>
        <span>From</span>
        <input type="date" name="from" value="<?= escapeOutput($filters['from']) ?>">
    </label>
    <label>
        <span>Through</span>
        <input type="date" name="until" value="<?= escapeOutput($filters['until']) ?>">
    </label>
    <label>
        <span>Order Status</span>
        <select name="order_status">
            <option value="">All</option>
            <?php foreach (krahilaOrderStatuses() as $val => $label): ?>
                <option value="<?= escapeOutput($val) ?>" <?= $filters['order_status'] === $val ? 'selected' : '' ?>><?= escapeOutput($label) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>
        <span>Delivery Status</span>
        <select name="delivery_status">
            <option value="">All</option>
            <?php foreach (krahilaDeliveryStatuses() as $val => $label): ?>
                <option value="<?= escapeOutput($val) ?>" <?= $filters['delivery_status'] === $val ? 'selected' : '' ?>><?= escapeOutput($label) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>
        <span>Payment Status</span>
        <select name="payment_status">
            <option value="">All</option>
            <?php foreach (krahilaPaymentStatuses() as $val => $label): ?>
                <option value="<?= escapeOutput($val) ?>" <?= $filters['payment_status'] === $val ? 'selected' : '' ?>><?= escapeOutput($label) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <button type="submit" class="management-filter-submit">Filter</button>
    <a class="management-filter-reset" href="orders.php">Reset</a>
</form>

<p class="management-result-summary">
    Showing <?= count($visibleOrders) ?> of <?= count($filteredOrders) ?> matching orders (<?= count($allOrders) ?> total).
</p>

<div class="management-table-wrap">
    <table class="management-table order-management-table">
        <thead>
        <tr>
            <th>Order ID</th>
            <th>Customer</th>
            <th>Ordered Products</th>
            <th>Qty</th>
            <th>Total (PHP)</th>
            <th>Order Date</th>
            <th>Shipping Address</th>
            <th>Payment Method</th>
            <th>Order Status</th>
            <th>Delivery Status</th>
            <th>Payment Status</th>
            <th>Actions</th>
        </tr>
        </thead>
        <tbody>
        <?php if ($visibleOrders === []): ?>
            <tr><td colspan="12">No orders match the current filters.</td></tr>
        <?php else: ?>
            <?php foreach ($visibleOrders as $order):
                $formId = 'order-form-' . $order['id'];
            ?>
            <tr>
                <th scope="row">
                    <strong><?= escapeOutput($order['sale_number']) ?></strong>
                    <small class="order-id-sub">#<?= $order['id'] ?></small>
                </th>
                <td><?= escapeOutput($order['customer_name']) ?></td>
                <td>
                    <?php if ($order['items'] === []): ?>
                        <span>—</span>
                    <?php else: ?>
                        <ul class="order-products-list">
                            <?php foreach ($order['items'] as $item): ?>
                                <li><?= escapeOutput($item['label']) ?> × <?= (int) $item['quantity'] ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </td>
                <td><?= (int) $order['total_quantity'] ?></td>
                <td><strong>₱<?= number_format($order['total_amount'], 2) ?></strong></td>
                <td><time><?= escapeOutput(substr($order['sale_date'], 0, 10)) ?></time></td>
                <td class="order-address-cell"><?= escapeOutput($order['shipping_address']) ?></td>
                <td><?= escapeOutput(formatPaymentMethodLabel($order['payment_method'])) ?></td>
                <td>
                    <span class="status-badge <?= escapeOutput(statusBadgeClass($order['order_status'])) ?>">
                        <?= escapeOutput(statusDisplayLabel($order['order_status'], 'order')) ?>
                    </span>
                    <select form="<?= escapeOutput($formId) ?>" name="order_status" aria-label="Order status for <?= escapeOutput($order['sale_number']) ?>">
                        <?php foreach (krahilaOrderStatuses() as $val => $label): ?>
                            <option value="<?= escapeOutput($val) ?>" <?= $order['order_status'] === $val ? 'selected' : '' ?>><?= escapeOutput($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </td>
                <td>
                    <span class="status-badge <?= escapeOutput(statusBadgeClass($order['delivery_status'])) ?>">
                        <?= escapeOutput(statusDisplayLabel($order['delivery_status'], 'delivery')) ?>
                    </span>
                    <select form="<?= escapeOutput($formId) ?>" name="delivery_status" aria-label="Delivery status for <?= escapeOutput($order['sale_number']) ?>">
                        <?php foreach (krahilaDeliveryStatuses() as $val => $label): ?>
                            <option value="<?= escapeOutput($val) ?>" <?= $order['delivery_status'] === $val ? 'selected' : '' ?>><?= escapeOutput($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </td>
                <td>
                    <span class="status-badge <?= escapeOutput(statusBadgeClass($order['payment_status'])) ?>">
                        <?= escapeOutput(statusDisplayLabel($order['payment_status'], 'payment')) ?>
                    </span>
                    <select form="<?= escapeOutput($formId) ?>" name="payment_status" aria-label="Payment status for <?= escapeOutput($order['sale_number']) ?>">
                        <?php foreach (krahilaPaymentStatuses() as $val => $label): ?>
                            <option value="<?= escapeOutput($val) ?>" <?= $order['payment_status'] === $val ? 'selected' : '' ?>><?= escapeOutput($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </td>
                <td>
                    <form id="<?= escapeOutput($formId) ?>" method="post" class="order-action-form"
                          data-prev-order="<?= escapeOutput($order['order_status']) ?>"
                          data-prev-payment="<?= escapeOutput($order['payment_status']) ?>">
                        <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
                        <input type="hidden" name="sale_id" value="<?= $order['id'] ?>">
                        <input type="hidden" name="confirm_sensitive" value="0" class="confirm-sensitive-input">
                        <input type="date" name="estimated_delivery_date" value="<?= escapeOutput((string) ($order['estimated_delivery_date'] ?? '')) ?>" aria-label="Estimated delivery date" title="Estimated delivery date">
                        <input type="text" name="status_note" placeholder="Audit note (optional)" maxlength="250" aria-label="Status change note">
                        <button type="submit" class="management-filter-submit order-save-btn">Save</button>
                    </form>
                    <?php if ($order['history'] !== []): ?>
                        <details class="order-history-details">
                            <summary>History (<?= count($order['history']) ?>)</summary>
                            <ul>
                                <?php foreach (array_slice($order['history'], 0, 5) as $entry): ?>
                                    <li>
                                        <strong><?= escapeOutput(ucfirst((string) ($entry['status_type'] ?? ''))) ?>:</strong>
                                        <?= escapeOutput((string) ($entry['previous_status'] ?? '—')) ?> → <?= escapeOutput((string) ($entry['new_status'] ?? '')) ?>
                                        <small><?= escapeOutput(substr((string) ($entry['created_at'] ?? ''), 0, 16)) ?></small>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </details>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<script>
document.querySelectorAll('.order-action-form').forEach(function (form) {
    form.addEventListener('submit', function (event) {
        var id = form.id;
        var orderSelect = document.querySelector('select[name="order_status"][form="' + id + '"]');
        var paymentSelect = document.querySelector('select[name="payment_status"][form="' + id + '"]');
        var prevOrder = form.dataset.prevOrder || '';
        var prevPayment = form.dataset.prevPayment || '';
        var nextOrder = orderSelect ? orderSelect.value : prevOrder;
        var nextPayment = paymentSelect ? paymentSelect.value : prevPayment;

        var needsConfirm =
            (nextOrder === 'cancelled' && prevOrder !== 'cancelled') ||
            (nextPayment === 'refunded' && prevPayment !== 'refunded') ||
            (prevPayment === 'paid' && nextPayment !== 'paid');

        var hiddenConfirm = form.querySelector('.confirm-sensitive-input');
        if (needsConfirm) {
            var ok = window.confirm('Confirm sensitive status change (cancellation, refund, or modifying a paid order)?');
            if (!ok) {
                event.preventDefault();
                return;
            }
            if (hiddenConfirm) hiddenConfirm.value = '1';
        } else if (hiddenConfirm) {
            hiddenConfirm.value = '0';
        }
    });
});
</script>
<?php renderManagementFooter(); ?>
