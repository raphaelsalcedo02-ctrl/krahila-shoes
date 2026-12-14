<?php

require_once __DIR__ . '/../app/session.php';
require_once __DIR__ . '/../app/security.php';
require_once __DIR__ . '/../app/live_catalog.php';

$user = isLoggedIn() ? getCurrentUser() : null;
$accessToken = is_array($user) && is_string($user['access_token'] ?? null)
    ? $user['access_token']
    : null;
$actionError = '';
$flashMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? null;
    if (!is_string($csrfToken) || !verifyCsrfToken($csrfToken)) {
        http_response_code(403);
        $actionError = 'Invalid security token. Refresh the page and try again.';
    } else {
        $action = $_POST['action'] ?? '';
        $variantId = $_POST['variant_id'] ?? '';
        if (!is_string($variantId)) {
            $result = ['ok' => false, 'message' => 'That cart item is invalid.'];
        } elseif ($action === 'add') {
            $result = liveCartAddItem($variantId, $_POST['quantity'] ?? '1', $accessToken);
        } elseif ($action === 'update') {
            $result = liveCartUpdateItem($variantId, $_POST['quantity'] ?? null, $accessToken);
        } elseif ($action === 'remove') {
            $result = liveCartRemoveItem($variantId);
        } else {
            $result = ['ok' => false, 'message' => 'Invalid cart action.'];
        }

        if ($result['ok']) {
            header('Location: cart.php', true, 303);
            exit;
        }
        http_response_code(400);
        $actionError = $result['message'];
    }
}

$cartResult = getLiveCartItems($accessToken);
$cartItems = $cartResult['ok'] ? $cartResult['items'] : [];
$cartTotal = 0.0;
$hasUnavailable = !$cartResult['ok'] || ($cartResult['has_unavailable'] ?? false);
foreach ($cartItems as $item) {
    if ($item['available']) {
        $cartTotal += $item['subtotal'];
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shopping Cart | KRAHILA</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<header class="site-header">
    <a href="index.php" class="logo">KRAHILA</a>
    <nav class="main-nav" aria-label="Main navigation">
        <a href="index.php">Home</a>
        <a href="catalog.php">Products</a>
        <a href="cart.php" aria-current="page">Cart</a>
        <a href="wishlist.php">Wishlist</a>
        <?php if (isLoggedIn()): ?>
            <a href="account.php">My Account</a>
            <span>Welcome, <?= escapeOutput($user['email'] ?? 'Customer') ?></span>
            <form method="POST" action="logout.php">
                <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
                <button type="submit" class="btn btn-primary">Log Out</button>
            </form>
        <?php else: ?>
            <a href="login.php">Log In</a>
            <a href="register.php" class="btn btn-primary">Register</a>
        <?php endif; ?>
    </nav>
</header>

<main class="shopping-page">
    <section class="section shopping-content">
        <span class="section-kicker">KRAHILA / CART</span>
        <h1>Your Shopping Cart</h1>
        <?php if ($actionError !== ''): ?>
            <p class="shopping-message shopping-message-error" role="alert">
                <?= escapeOutput($actionError) ?>
            </p>
        <?php endif; ?>
        <?php if (!$cartResult['ok']): ?>
            <p class="shopping-message shopping-message-error" role="alert">
                <?= escapeOutput($cartResult['message']) ?>
            </p>
        <?php endif; ?>

        <?php if ($cartItems === []): ?>
            <div class="shopping-empty">
                <h2>Your cart is empty</h2>
                <p>Choose a live product with available stock to begin.</p>
                <a class="btn btn-primary" href="catalog.php">Browse available products</a>
            </div>
        <?php else: ?>
            <div class="shopping-cart-layout">
                <div class="cart-lines">
                    <?php foreach ($cartItems as $item): ?>
                        <article class="cart-line">
                            <div class="cart-line-main">
                                <h2><?= escapeOutput($item['product_name']) ?></h2>
                                <?php if ($item['available']): ?>
                                    <p class="product-category"><?= escapeOutput($item['product']['category_name']) ?></p>
                                    <p class="cart-option">SKU: <?= escapeOutput($item['product']['sku']) ?></p>
                                    <?php if ($item['size'] !== null): ?>
                                        <p class="cart-option">Size: <?= escapeOutput($item['size']) ?></p>
                                    <?php endif; ?>
                                    <?php if ($item['color'] !== null): ?>
                                        <p class="cart-option">Color: <?= escapeOutput($item['color']) ?></p>
                                    <?php endif; ?>
                                    <p class="cart-unit-price">Unit price: ₱<?= number_format($item['unit_price'], 2) ?></p>
                                    <p class="availability-note"><?= (int) $item['stock_quantity'] ?> currently available</p>
                                <?php else: ?>
                                    <p class="shopping-message shopping-message-error">This option is no longer active or in stock. Remove it to continue.</p>
                                <?php endif; ?>
                            </div>
                            <div class="cart-line-total">
                                <p class="cart-subtotal">
                                    <?= $item['available'] ? '₱' . number_format($item['subtotal'], 2) : 'Unavailable' ?>
                                </p>
                                <?php if ($item['available']): ?>
                                    <form class="cart-quantity-form" method="POST" action="cart.php">
                                        <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
                                        <input type="hidden" name="action" value="update">
                                        <input type="hidden" name="variant_id" value="<?= escapeOutput($item['variant_id']) ?>">
                                        <label>Quantity
                                            <input type="number" name="quantity" min="1" max="<?= (int) min(99, $item['stock_quantity']) ?>"
                                                value="<?= (int) $item['quantity'] ?>" required>
                                        </label>
                                        <button class="btn btn-secondary" type="submit">Update</button>
                                    </form>
                                <?php endif; ?>
                                <form method="POST" action="cart.php">
                                    <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
                                    <input type="hidden" name="action" value="remove">
                                    <input type="hidden" name="variant_id" value="<?= escapeOutput($item['variant_id']) ?>">
                                    <button class="remove-link" type="submit">Remove item</button>
                                </form>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <aside class="cart-summary">
                    <h2>Cart summary</h2>
                    <div class="cart-summary-row">
                        <span>Items subtotal</span>
                        <strong>₱<?= number_format($cartTotal, 2) ?></strong>
                    </div>
                    <p class="cart-summary-note">
                        Shipping is calculated from the active method and destination zone at checkout.
                    </p>
                    <div class="cart-summary-total">
                        <span>Current product subtotal</span>
                        <strong>₱<?= number_format($cartTotal, 2) ?></strong>
                    </div>
                    <?php if ($hasUnavailable): ?>
                        <p class="shopping-message shopping-message-error">
                            Remove unavailable items before continuing.
                        </p>
                    <?php else: ?>
                        <a class="btn btn-primary checkout-button" href="checkout.php">
                            Continue to checkout
                        </a>
                    <?php endif; ?>
                    <a class="continue-shopping" href="catalog.php">Continue shopping</a>
                </aside>
            </div>
        <?php endif; ?>
    </section>
</main>

<footer class="site-footer">
    <p>&copy; <?= date('Y') ?> KRAHILA. All rights reserved.</p>
</footer>
</body>
</html>
