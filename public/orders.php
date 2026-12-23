<?php

require_once __DIR__ . '/../app/session.php';
require_once __DIR__ . '/../app/security.php';
require_once __DIR__ . '/../app/customer_account.php';
require_once __DIR__ . '/../app/customer_orders.php';
require_once __DIR__ . '/../app/auth.php';

if (!isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$user = getCurrentUser();
$userId = is_array($user) ? getCustomerAccountId($user) : null;

if (
    !is_array($user) ||
    $userId === null ||
    !is_string($user['access_token'] ?? null) ||
    $user['access_token'] === ''
) {
    http_response_code(403);
    exit('Your account information could not be verified.');
}

if (fetchSupabaseProfileRole(
    $userId,
    $user['access_token']
) !== 'customer') {
    http_response_code(403);
    exit('Order history is available to customer accounts only.');
}

require_once __DIR__.'/../app/presentation.php';
if (presentationEnabled()) {
    $history=true;
    require __DIR__.'/../app/presentation_customer.php';
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf_token'] ?? null) || !verifyCsrfToken($_POST['csrf_token'])) {
        http_response_code(403);
        exit('Refresh your orders before trying again.');
    }
    if (!cancelDemoReservation($user['access_token'], $_POST['cancel_number'] ?? null)) {
        http_response_code(409);
        exit('Cancellation could not be confirmed. Refresh your orders.');
    }
    header('Location: orders.php', true, 303);
    exit;
}
$orderLoad = loadCustomerOrdersFromSupabase($user['access_token']);
$confirmedOrder = $_SESSION['confirmed_order'] ?? null;
unset($_SESSION['confirmed_order']);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Orders | KRAHILA</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<header class="site-header">
    <a href="index.php" class="logo">KRAHILA</a>
    <nav class="main-nav" aria-label="Main navigation">
        <a href="index.php">Home</a>
        <a href="catalog.php">Products</a>
        <a href="cart.php">Cart</a>
        <a href="wishlist.php">Wishlist</a>
        <a href="account.php">My Account</a>
        <form method="POST" action="logout.php">
            <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
            <button type="submit" class="btn btn-primary">Log Out</button>
        </form>
    </nav>
</header>

<main class="account-main">
    <section class="section account-content">
        <span class="section-kicker">KRAHILA / ORDERS</span>
        <h1>Order history</h1>
        <p class="account-back-link"><a href="account.php">Back to your account</a></p>
        <?php if (is_array($confirmedOrder) && is_string($confirmedOrder['sale_number'] ?? null)): ?>
            <p class="account-message account-message-success" role="status">
                Order <?= escapeOutput($confirmedOrder['sale_number']) ?> was
                confirmed by Supabase. Payment remains pending.
            </p>
        <?php endif; ?>
        <?php if (!$orderLoad['ok']): ?>
            <div class="shopping-empty">
                <h2>Order history is unavailable</h2>
                <p>
                    Your account could not load order records. No order was
                    assumed or shown; please try again later.
                </p>
            </div>
        <?php elseif ($orderLoad['orders'] === []): ?>
            <div class="shopping-empty">
                <h2>No visible orders</h2>
                <p>
                    Supabase returned no orders visible to this account. If you
                    expect an existing order, your customer account may not be
                    linked to it yet.
                </p>
            </div>
        <?php else: ?>
            <p class="account-notice">
                Showing up to the 50 most recent orders visible to your
                authenticated account.
            </p>
            <div class="address-list">
                <?php foreach ($orderLoad['orders'] as $order):
                    $orderStatus = $order['order_status'] ?? normalizeOrderStatusValue(null, $order['sale_status']);
                    $deliveryStatus = $order['delivery_status'] ?? normalizeDeliveryStatusValue(null, $order['sale_status']);
                    $paymentStatus = $order['payment_status_normalized'] ?? normalizePaymentStatusValue($order['payment_status']);
                    $tracking = customerTrackingSteps($orderStatus, $deliveryStatus);
                ?>
                    <article class="address-card customer-order-card">
                        <div class="address-card-heading">
                            <div>
                                <span class="section-kicker">ORDER</span>
                                <h2><?= escapeOutput($order['sale_number']) ?></h2>
                            </div>
                            <strong>
                                ₱<?= number_format((float) $order['total_amount'], 2) ?>
                            </strong>
                        </div>
                        <div class="order-status-badges" aria-label="Order statuses">
                            <span class="status-badge <?= escapeOutput(statusBadgeClass($orderStatus)) ?>">
                                Order: <?= escapeOutput(statusDisplayLabel($orderStatus, 'order')) ?>
                            </span>
                            <span class="status-badge <?= escapeOutput(statusBadgeClass($deliveryStatus)) ?>">
                                Delivery: <?= escapeOutput(statusDisplayLabel($deliveryStatus, 'delivery')) ?>
                            </span>
                            <span class="status-badge <?= escapeOutput(statusBadgeClass($paymentStatus)) ?>">
                                Payment: <?= escapeOutput(statusDisplayLabel($paymentStatus, 'payment')) ?>
                            </span>
                        </div>

                        <ol class="delivery-tracker" aria-label="Delivery progress">
                            <?php foreach ($tracking['steps'] as $step): ?>
                                <li class="delivery-step is-<?= escapeOutput($step['state']) ?>">
                                    <span class="delivery-step-dot" aria-hidden="true"></span>
                                    <span class="delivery-step-label"><?= escapeOutput($step['label']) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                        <?php if ($tracking['halted']): ?>
                            <p class="delivery-halted-note">
                                Delivery status: <strong><?= escapeOutput($tracking['halt_label']) ?></strong>
                            </p>
                        <?php endif; ?>

                        <div class="order-meta-grid">
                            <p>
                                <strong>Placed:</strong>
                                <time><?= escapeOutput(substr($order['sale_date'], 0, 10)) ?></time>
                            </p>
                            <?php if (!empty($order['payment_method'])): ?>
                                <p>
                                    <strong>Payment method:</strong>
                                    <?= escapeOutput(formatPaymentMethodLabel($order['payment_method'])) ?>
                                </p>
                            <?php endif; ?>
                            <?php if (!empty($order['estimated_delivery_date'])): ?>
                                <p>
                                    <strong>Estimated delivery:</strong>
                                    <time><?= escapeOutput($order['estimated_delivery_date']) ?></time>
                                </p>
                            <?php endif; ?>
                            <?php if (!empty($order['shipping_address'])): ?>
                                <p>
                                    <strong>Shipping address:</strong>
                                    <?= escapeOutput($order['shipping_address']) ?>
                                </p>
                            <?php endif; ?>
                            <?php if ($order['shipping_method_name'] !== null): ?>
                                <p>
                                    <strong>Shipping:</strong>
                                    <?= escapeOutput($order['shipping_method_name']) ?>
                                    <?php if ($order['shipping_method_fee'] !== null): ?>
                                        — ₱<?= number_format((float) ($order['shipping_total'] ?? $order['shipping_method_fee']), 2) ?>
                                    <?php endif; ?>
                                </p>
                            <?php endif; ?>
                        </div>
                        <?php if ($order['sale_status'] === 'pending') renderCancellationForm($order['sale_number']); ?>
                        <?php if ($order['items'] !== []): ?>
                            <ul class="checkout-items">
                                <?php foreach ($order['items'] as $item): ?>
                                    <li>
                                        <span>
                                            <?= escapeOutput($item['product_name']) ?>
                                            × <?= (int) $item['quantity'] ?>
                                            <?php if ($item['size'] !== null): ?>
                                                — Size <?= escapeOutput($item['size']) ?>
                                            <?php endif; ?>
                                            <?php if ($item['color'] !== null): ?>
                                                — <?= escapeOutput($item['color']) ?>
                                            <?php endif; ?>
                                        </span>
                                        <strong>
                                            ₱<?= number_format((float) $item['line_total'], 2) ?>
                                        </strong>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <?php if (!empty($order['history'])): ?>
                            <details class="order-history-details">
                                <summary>Order status history (<?= count($order['history']) ?>)</summary>
                                <ul class="order-history-list">
                                    <?php foreach ($order['history'] as $entry): ?>
                                        <li>
                                            <span class="order-history-type"><?= escapeOutput(ucfirst((string) ($entry['status_type'] ?? ''))) ?></span>
                                            <span>
                                                <?= escapeOutput(statusDisplayLabel((string) ($entry['previous_status'] ?? ''), (string) ($entry['status_type'] ?? 'order'))) ?>
                                                →
                                                <strong><?= escapeOutput(statusDisplayLabel((string) ($entry['new_status'] ?? ''), (string) ($entry['status_type'] ?? 'order'))) ?></strong>
                                            </span>
                                            <time><?= escapeOutput(substr((string) ($entry['created_at'] ?? ''), 0, 16)) ?></time>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </details>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</main>

<footer class="site-footer">
    <p>&copy; <?= date('Y') ?> KRAHILA. All rights reserved.</p>
</footer>
</body>
</html>
