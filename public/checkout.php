<?php

require_once __DIR__ . '/../app/session.php';
require_once __DIR__ . '/../app/security.php';
require_once __DIR__ . '/../app/shopping.php';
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
$addresses = $addressLoad['ok'] ? $addressLoad['addresses'] : [];
$shippingMethods = $shippingLoad['ok'] ? $shippingLoad['methods'] : [];
$cartItems = getDemoCartItems();
$cartTotal = array_sum(array_column($cartItems, 'subtotal'));
$selectedAddressId = '';
$selectedShippingMethodId = '';
$errorMessage = '';
$responseStatus = 200;
$orderRpcEnabled = false;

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

            if ($action !== 'validate') {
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
            } elseif (!$shippingLoad['ok']) {
                $responseStatus = 503;
                $errorMessage = 'Available shipping methods could not be verified. No order was placed.';
            } elseif (
                !is_string($rawShippingMethodId) ||
                !isset($shippingMethods[$rawShippingMethodId])
            ) {
                $responseStatus = 400;
                $errorMessage = 'Choose an available shipping method.';
            } elseif ($cartItems === []) {
                $responseStatus = 400;
                $errorMessage = 'Your cart is empty. No order was placed.';
            } else {
                $verifiedItems = buildVerifiedRpcCartItems($cartItems);

                if (!$verifiedItems['ok']) {
                    $responseStatus = 400;
                    $errorMessage = $verifiedItems['message']
                        . ' No order was created and your cart was kept.';
                } elseif (!$orderRpcEnabled) {
                    $responseStatus = 503;
                    $errorMessage = 'The secure database order service is not yet deployed. No order was created and your cart was kept.';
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
                        clearVerifiedCartAfterConfirmedOrder();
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

http_response_code($responseStatus);

if (
    !is_string($_SESSION['checkout_submission_nonce'] ?? null) ||
    preg_match(
        '/^[a-f0-9]{64}$/',
        $_SESSION['checkout_submission_nonce']
    ) !== 1
) {
    $_SESSION['checkout_submission_nonce'] = bin2hex(random_bytes(32));
}

$addressLoadMessage = !$addressLoad['ok']
    ? 'Saved addresses could not be loaded from Supabase. Checkout selection is unavailable.'
    : ($addresses === []
        ? 'Add an address saved to your Supabase account before continuing.'
        : '');
$shippingLoadMessage = !$shippingLoad['ok']
    ? 'Shipping methods could not be loaded. Checkout selection is unavailable.'
    : ($shippingMethods === []
        ? 'There are no active shipping methods available.'
        : '');
$canValidateSelections = $cartItems !== []
    && $addressLoad['ok']
    && $addresses !== []
    && $shippingLoad['ok']
    && $shippingMethods !== [];

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout Preparation | KRAHILA</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<header class="site-header">
    <a href="index.php" class="logo">KRAHILA</a>
    <nav class="main-nav" aria-label="Main navigation">
        <a href="index.php">Home</a>
        <a href="catalog.php#categories">Categories</a>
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
        <h1>Checkout preparation</h1>
        <aside class="demo-data-notice" role="note">
            <strong>Order service status.</strong>
            The secure database order RPC is deployed, but this fictional
            catalog cart is not connected to verified live variants. No order
            or payment is created from these display items.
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

        <?php if ($cartItems === []): ?>
            <div class="shopping-empty">
                <h2>Your cart is empty</h2>
                <p>Add items to the cart to review checkout preparation.</p>
                <a class="btn btn-primary" href="catalog.php">Browse collection</a>
            </div>
        <?php else: ?>
            <div class="checkout-preview">
                <h2>Display cart</h2>
                <ul class="checkout-items">
                    <?php foreach ($cartItems as $item): ?>
                        <li>
                            <span>
                                <?= escapeOutput($item['product']['name']) ?>
                                × <?= (int) $item['quantity'] ?>
                                <?php if ($item['size'] !== null): ?>
                                    (Size <?= escapeOutput($item['size']) ?>)
                                <?php endif; ?>
                                <?php if ($item['color'] !== null): ?>
                                    (<?= escapeOutput($item['color']) ?>)
                                <?php endif; ?>
                            </span>
                            <strong>₱<?= number_format((float) $item['subtotal'], 2) ?></strong>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <p class="checkout-demo-total">
                    <span>Reference subtotal</span>
                    <strong>₱<?= number_format((float) $cartTotal, 2) ?></strong>
                </p>
                <p class="availability-note">
                    These display prices have not been verified and are not
                    submitted as an order total.
                </p>

                <?php if ($canValidateSelections): ?>
                    <form class="account-form" method="POST" action="checkout.php">
                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= escapeOutput(generateCsrfToken()) ?>"
                        >
                        <input
                            type="hidden"
                            name="submission_nonce"
                            value="<?= escapeOutput($_SESSION['checkout_submission_nonce']) ?>"
                        >
                        <input type="hidden" name="action" value="validate">
                        <label class="account-form-field" for="checkout-address">
                            Delivery address
                            <select
                                id="checkout-address"
                                name="address_id"
                                required
                            >
                                <option value="">Choose a saved address</option>
                                <?php foreach ($addresses as $address): ?>
                                    <?php
                                    $addressId = (string) $address['id'];
                                    $addressParts = [
                                        $address['full_name'],
                                        $address['street_address'],
                                        $address['barangay'],
                                        $address['city_or_municipality'],
                                        $address['province'],
                                        $address['postal_code']
                                    ];
                                    $addressLabel = implode(
                                        ', ',
                                        array_filter(
                                            $addressParts,
                                            static function ($part): bool {
                                                return is_string($part) && trim($part) !== '';
                                            }
                                        )
                                    );
                                    ?>
                                    <option
                                        value="<?= escapeOutput($addressId) ?>"
                                        <?= $selectedAddressId === $addressId ? 'selected' : '' ?>
                                    >
                                        <?= escapeOutput($addressLabel) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>

                        <label class="account-form-field" for="checkout-shipping-method">
                            Shipping method
                            <select
                                id="checkout-shipping-method"
                                name="shipping_method_id"
                                required
                            >
                                <option value="">Choose an available method</option>
                                <?php foreach ($shippingMethods as $method): ?>
                                    <option
                                        value="<?= escapeOutput($method['id']) ?>"
                                        <?= $selectedShippingMethodId === $method['id'] ? 'selected' : '' ?>
                                    >
                                        <?= escapeOutput($method['method_name']) ?>
                                        — ₱<?= number_format((float) $method['shipping_fee'], 2) ?>
                                        <?php if ($method['estimated_days'] !== null && $method['estimated_days'] !== ''): ?>
                                            (<?= escapeOutput($method['estimated_days']) ?>)
                                        <?php endif; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>

                        <div class="account-form-actions">
                            <button class="btn btn-primary" type="submit">
                                Validate selections — no order will be placed
                            </button>
                            <a class="btn btn-secondary" href="cart.php">Return to cart</a>
                        </div>
                    </form>
                <?php else: ?>
                    <a class="btn btn-secondary" href="addresses.php">Manage saved addresses</a>
                    <a class="continue-shopping" href="cart.php">Return to cart</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>
</main>

<footer class="site-footer">
    <p>&copy; <?= date('Y') ?> KRAHILA. All rights reserved.</p>
</footer>
</body>
</html>
