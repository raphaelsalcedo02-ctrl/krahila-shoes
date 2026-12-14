<?php

require_once __DIR__ . '/../app/session.php';
require_once __DIR__ . '/../app/security.php';
require_once __DIR__ . '/../app/live_catalog.php';
require_once __DIR__ . '/../app/customer_account.php';
require_once __DIR__ . '/../app/customer_orders.php';
require_once __DIR__ . '/../app/auth.php';

if (!isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$user = getCurrentUser();
$userId = is_array($user) ? getCustomerAccountId($user) : null;
$accessToken = is_array($user) ? ($user['access_token'] ?? null) : null;

if (
    !is_array($user) ||
    $userId === null ||
    !is_string($accessToken) ||
    $accessToken === ''
) {
    http_response_code(403);
    exit('Your account could not be verified. Please sign in again.');
}

if (fetchSupabaseProfileRole($userId, $accessToken) !== 'customer') {
    http_response_code(403);
    exit('Checkout is available to customer accounts only.');
}

$addressLoad = loadCustomerAddressesFromSupabase($userId, $accessToken);
$shippingLoad = loadActiveShippingMethodsFromSupabase($accessToken);
$zoneLoad = loadActiveShippingZonesFromSupabase($accessToken);
$cartLoad = getLiveCartItems($accessToken);

$addresses = $addressLoad['ok'] ? $addressLoad['addresses'] : [];
$shippingMethods = $shippingLoad['ok'] ? $shippingLoad['methods'] : [];
$shippingZones = $zoneLoad['ok'] ? $zoneLoad['zones'] : [];
$cartItems = $cartLoad['ok'] ? $cartLoad['items'] : [];
$cartHasUnavailable = !$cartLoad['ok'] || ($cartLoad['has_unavailable'] ?? false);

$selectedAddressId = '';
foreach ($addresses as $address) {
    if (($address['is_default'] ?? false) === true) {
        $selectedAddressId = (string) $address['id'];
        break;
    }
}
if ($selectedAddressId === '' && $addresses !== []) {
    $firstAddress = reset($addresses);
    $selectedAddressId = is_array($firstAddress) ? (string) $firstAddress['id'] : '';
}

$selectedShippingMethodId = '';
$errorMessage = '';
$responseStatus = 200;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? null;

    if (!is_string($csrfToken) || !verifyCsrfToken($csrfToken)) {
        $responseStatus = 403;
        $errorMessage = 'Your request could not be verified. Refresh the page and try again.';
    } else {
        $submittedNonce = $_POST['submission_nonce'] ?? null;
        $storedNonce = $_SESSION['checkout_submission_nonce'] ?? null;
        unset($_SESSION['checkout_submission_nonce']);

        if (
            !is_string($submittedNonce) ||
            !is_string($storedNonce) ||
            !hash_equals($storedNonce, $submittedNonce)
        ) {
            $responseStatus = 409;
            $errorMessage = 'This checkout form was already used or has expired. Review your cart and try again.';
        } else {
            $rawAddressId = $_POST['address_id'] ?? null;
            $rawShippingMethodId = $_POST['shipping_method_id'] ?? null;
            $action = $_POST['action'] ?? null;

            if (is_string($rawAddressId)) {
                $selectedAddressId = $rawAddressId;
            }
            if (is_string($rawShippingMethodId)) {
                $selectedShippingMethodId = $rawShippingMethodId;
            }

            if ($action !== 'place_order') {
                $responseStatus = 400;
                $errorMessage = 'The checkout request is invalid. No order was placed.';
            } elseif (!$addressLoad['ok']) {
                $responseStatus = 503;
                $errorMessage = 'Saved addresses could not be verified. No order was placed.';
            } elseif (
                !is_string($rawAddressId) ||
                !isValidCustomerAddressId($rawAddressId) ||
                !isset($addresses[$rawAddressId]) ||
                ($addresses[$rawAddressId]['storage'] ?? null) !== 'supabase'
            ) {
                $responseStatus = 400;
                $errorMessage = 'Choose a saved address belonging to your account.';
            } elseif (!$shippingLoad['ok'] || !$zoneLoad['ok']) {
                $responseStatus = 503;
                $errorMessage = 'Shipping settings could not be verified. No order was placed.';
            } elseif (!is_string($rawShippingMethodId) ||
                !isset($shippingMethods[$rawShippingMethodId])) {
                $responseStatus = 400;
                $errorMessage = 'Choose an active shipping method.';
            } elseif ($cartItems === [] || $cartHasUnavailable) {
                $responseStatus = 400;
                $errorMessage = 'Your cart is empty or contains an unavailable product option. Update it before ordering.';
            } else {
                $selectedAddress = $addresses[$rawAddressId];
                $matchedZone = findActiveShippingZoneForAddress($shippingZones, $selectedAddress);

                if ($matchedZone === null) {
                    $responseStatus = 400;
                    $errorMessage = 'No active delivery zone covers this saved address. Choose another address or contact the store.';
                } else {
                    $verifiedItems = buildVerifiedRpcCartItems($cartItems);
                    if (!$verifiedItems['ok']) {
                        $responseStatus = 400;
                        $errorMessage = $verifiedItems['message'] . ' No order was created and your cart was kept.';
                    } else {
                        $idempotencyKey = $_SESSION['checkout_idempotency_key'] ?? null;
                        if (
                            !is_string($idempotencyKey) ||
                            !preg_match(
                                '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
                                $idempotencyKey
                            )
                        ) {
                            $idempotencyKey = generateCustomerOrderIdempotencyKey();
                            $_SESSION['checkout_idempotency_key'] = $idempotencyKey;
                        }

                        $rpcResult = callCreateCustomerOrderRpc(
                            $accessToken,
                            $idempotencyKey,
                            $rawAddressId,
                            (int) $rawShippingMethodId,
                            $verifiedItems['items']
                        );

                        if (!$rpcResult['ok']) {
                            $responseStatus = (int) $rpcResult['status'];
                            $errorMessage = $rpcResult['message'];
                        } else {
                            clearLiveCartAfterConfirmedOrder();
                            unset($_SESSION['checkout_submission_nonce']);
                            unset($_SESSION['checkout_idempotency_key']);
                            $_SESSION['confirmed_order'] = $rpcResult['order'];
                            header('Location: orders.php', true, 303);
                            exit;
                        }
                    }
                }
            }
        }
    }
}

http_response_code($responseStatus);

if (
    !is_string($_SESSION['checkout_submission_nonce'] ?? null) ||
    preg_match('/^[a-f0-9]{64}$/', $_SESSION['checkout_submission_nonce']) !== 1
) {
    $_SESSION['checkout_submission_nonce'] = bin2hex(random_bytes(32));
}

$selectedAddress = $addresses[$selectedAddressId] ?? null;
$matchedZone = is_array($selectedAddress)
    ? findActiveShippingZoneForAddress($shippingZones, $selectedAddress)
    : null;
$selectedMethod = $shippingMethods[$selectedShippingMethodId] ?? null;

$cartSubtotal = 0.0;
foreach ($cartItems as $item) {
    if ($item['available'] ?? false) {
        $cartSubtotal += (float) $item['subtotal'];
    }
}

$addressLoadMessage = !$addressLoad['ok']
    ? 'Saved addresses could not be loaded from your account.'
    : ($addresses === [] ? 'Add a saved delivery address before continuing.' : '');

$shippingLoadMessage = '';
if (!$shippingLoad['ok']) {
    $shippingLoadMessage = 'Active shipping methods could not be loaded.';
} elseif ($shippingMethods === []) {
    $shippingLoadMessage = 'No active shipping methods are configured yet. A manager must enter the actual method and fee in Fulfillment Setup.';
} elseif (!$zoneLoad['ok']) {
    $shippingLoadMessage = 'Delivery coverage zones could not be loaded.';
} elseif ($shippingZones === []) {
    $shippingLoadMessage = 'No active delivery zones are configured yet. A manager must enter the actual covered locations and fees in Fulfillment Setup.';
} elseif ($addresses !== [] && $matchedZone === null) {
    $shippingLoadMessage = 'No active delivery zone covers the selected saved address.';
}

$canPlaceOrder = $cartItems !== [] &&
    !$cartHasUnavailable &&
    $addressLoad['ok'] &&
    $addresses !== [] &&
    $shippingLoad['ok'] &&
    $shippingMethods !== [] &&
    $zoneLoad['ok'] &&
    $matchedZone !== null;

$shippingTotal = $selectedMethod !== null && $matchedZone !== null
    ? (float) $selectedMethod['shipping_fee'] + (float) $matchedZone['shipping_fee']
    : 0.0;
$checkoutTotal = $cartSubtotal + $shippingTotal;

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout | KRAHILA</title>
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
        <span>Welcome, <?= escapeOutput($user['email'] ?? 'Customer') ?></span>
        <form method="POST" action="logout.php">
            <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
            <button type="submit" class="btn btn-primary">Log Out</button>
        </form>
    </nav>
</header>

<main class="shopping-page">
    <section class="section shopping-content">
        <span class="section-kicker">KRAHILA / CHECKOUT</span>
        <h1>Checkout</h1>
        <aside class="demo-data-notice" role="note">
            <strong>Live order processing.</strong>
            Product prices and stock are read from the database and checked again
            when the order is submitted. An order is saved as pending; this site
            does not collect or confirm an online payment.
        </aside>

        <?php if ($errorMessage !== ''): ?>
            <p class="shopping-message shopping-message-error" role="alert">
                <?= escapeOutput($errorMessage) ?>
            </p>
        <?php endif; ?>
        <?php if ($addressLoadMessage !== ''): ?>
            <p class="shopping-message shopping-message-error" role="alert">
                <?= escapeOutput($addressLoadMessage) ?>
            </p>
        <?php endif; ?>
        <?php if ($shippingLoadMessage !== ''): ?>
            <p class="shopping-message shopping-message-error" role="alert">
                <?= escapeOutput($shippingLoadMessage) ?>
            </p>
        <?php endif; ?>
        <?php if (!$cartLoad['ok']): ?>
            <p class="shopping-message shopping-message-error" role="alert">
                <?= escapeOutput($cartLoad['message']) ?>
            </p>
        <?php elseif ($cartHasUnavailable): ?>
            <p class="shopping-message shopping-message-error" role="alert">
                One or more cart options are no longer active or have insufficient stock. Return to your cart and remove or update those items.
            </p>
        <?php endif; ?>

        <?php if ($cartItems === []): ?>
            <div class="shopping-empty">
                <h2>Your cart is empty</h2>
                <p>Add products that are currently active and in stock.</p>
                <a class="btn btn-primary" href="catalog.php">Browse products</a>
            </div>
        <?php else: ?>
            <div class="checkout-preview">
                <h2>Order summary</h2>
                <ul class="checkout-items">
                    <?php foreach ($cartItems as $item): ?>
                        <li>
                            <span>
                                <?= escapeOutput($item['product_name']) ?>
                                × <?= (int) $item['quantity'] ?>
                                <?php if ($item['size'] !== null): ?>
                                    (Size <?= escapeOutput($item['size']) ?>)
                                <?php endif; ?>
                                <?php if ($item['color'] !== null): ?>
                                    (<?= escapeOutput($item['color']) ?>)
                                <?php endif; ?>
                            </span>
                            <strong>
                                <?= ($item['available'] ?? false)
                                    ? '₱' . number_format((float) $item['subtotal'], 2)
                                    : 'Unavailable' ?>
                            </strong>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <form class="account-form" method="POST" action="checkout.php">
                    <input type="hidden" name="csrf_token"
                        value="<?= escapeOutput(generateCsrfToken()) ?>">
                    <input type="hidden" name="submission_nonce"
                        value="<?= escapeOutput($_SESSION['checkout_submission_nonce']) ?>">
                    <input type="hidden" name="action" value="place_order">

                    <label class="account-form-field" for="checkout-address">
                        Delivery address
                        <select id="checkout-address" name="address_id" required>
                            <option value="">Choose a saved address</option>
                            <?php foreach ($addresses as $address): ?>
                                <?php
                                $addressId = (string) $address['id'];
                                $parts = [
                                    $address['full_name'],
                                    $address['street_address'],
                                    $address['barangay'],
                                    $address['city_or_municipality'],
                                    $address['province'],
                                    $address['postal_code']
                                ];
                                $addressLabel = implode(', ', array_filter($parts, static function ($part): bool {
                                    return is_string($part) && trim($part) !== '';
                                }));
                                ?>
                                <option value="<?= escapeOutput($addressId) ?>"
                                    <?= $selectedAddressId === $addressId ? 'selected' : '' ?>>
                                    <?= escapeOutput($addressLabel) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="account-form-field" for="checkout-shipping-method">
                        Shipping method
                        <select id="checkout-shipping-method" name="shipping_method_id" required>
                            <option value="">Choose an active method</option>
                            <?php foreach ($shippingMethods as $method): ?>
                                <option value="<?= escapeOutput($method['id']) ?>"
                                    <?= $selectedShippingMethodId === $method['id'] ? 'selected' : '' ?>>
                                    <?= escapeOutput($method['method_name']) ?>
                                    — ₱<?= number_format((float) $method['shipping_fee'], 2) ?>
                                    <?php if ($method['estimated_days'] !== null && $method['estimated_days'] !== ''): ?>
                                        (<?= escapeOutput($method['estimated_days']) ?>)
                                    <?php endif; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <?php if ($matchedZone !== null): ?>
                        <p class="account-notice">
                            Delivery coverage: <?= escapeOutput($matchedZone['zone_name']) ?>
                            — zone fee ₱<?= number_format((float) $matchedZone['shipping_fee'], 2) ?>.
                        </p>
                    <?php endif; ?>

                    <div class="cart-summary">
                        <div class="cart-summary-row">
                            <span>Products</span>
                            <strong>₱<?= number_format($cartSubtotal, 2) ?></strong>
                        </div>
                        <div class="cart-summary-row">
                            <span>Shipping method</span>
                            <strong><?= $selectedMethod !== null
                                ? '₱' . number_format((float) $selectedMethod['shipping_fee'], 2)
                                : 'Choose a method' ?></strong>
                        </div>
                        <div class="cart-summary-row">
                            <span>Delivery zone</span>
                            <strong><?= $matchedZone !== null
                                ? '₱' . number_format((float) $matchedZone['shipping_fee'], 2)
                                : 'Not covered' ?></strong>
                        </div>
                        <div class="cart-summary-total">
                            <span>Estimated order total</span>
                            <strong>₱<?= number_format($checkoutTotal, 2) ?></strong>
                        </div>
                    </div>

                    <div class="account-form-actions">
                        <button class="btn btn-primary" type="submit"
                            <?= !$canPlaceOrder ? 'disabled' : '' ?>>
                            Place pending order
                        </button>
                        <a class="btn btn-secondary" href="cart.php">Return to cart</a>
                    </div>
                    <p class="availability-note">
                        Submitting creates a pending order and reserves stock.
                        No card, GCash, Maya, or bank payment is collected here.
                    </p>
                </form>
            </div>
        <?php endif; ?>
    </section>
</main>

<footer class="site-footer">
    <p>&copy; <?= date('Y') ?> KRAHILA. All rights reserved.</p>
</footer>
</body>
</html>
