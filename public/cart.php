<?php

require_once __DIR__ . '/../app/session.php';
require_once __DIR__ . '/../app/security.php';
require_once __DIR__ . '/../app/shopping.php';
require_once __DIR__ . '/../app/storefront_presentation.php';

$user = isLoggedIn() ? getCurrentUser() : null;
$actionError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? null;

    if (!is_string($csrfToken) || !verifyCsrfToken($csrfToken)) {
        http_response_code(403);
        $actionError = 'Invalid security token. Refresh the page and try again.';
    } else {
        $action = $_POST['action'] ?? null;
        $result = ['ok' => false, 'message' => 'Invalid cart action.'];

        if ($action === 'add') {
            $productId = $_POST['product_id'] ?? null;
            $rawQuantity = $_POST['quantity'] ?? '1';
            $rawSize = $_POST['size'] ?? null;
            $rawColor = $_POST['color'] ?? null;

            if (
                !is_string($productId) ||
                ($rawSize !== null && !is_string($rawSize)) ||
                ($rawColor !== null && !is_string($rawColor))
            ) {
                $result['message'] = 'Product or option values are invalid.';
            } else {
                $result = addDemoCartItem(
                    $productId,
                    $rawQuantity,
                    $rawSize,
                    $rawColor
                );
            }
        } elseif ($action === 'update') {
            $lineKey = $_POST['line_key'] ?? null;
            $rawQuantity = $_POST['quantity'] ?? null;

            if (!is_string($lineKey)) {
                $result['message'] = 'That cart item is invalid.';
            } else {
                $result = updateDemoCartItem($lineKey, $rawQuantity);
            }
        } elseif ($action === 'remove') {
            $lineKey = $_POST['line_key'] ?? null;

            if (!is_string($lineKey)) {
                $result['message'] = 'That cart item is invalid.';
            } else {
                $result = removeDemoCartItem($lineKey);
            }
        }

        if ($result['ok']) {
            setShoppingFlashMessage($result['message']);
            header('Location: cart.php', true, 303);
            exit;
        }

        http_response_code(400);
        $actionError = $result['message'];
    }
}

$cartItems = getDemoCartItems();
$cartTotal = array_sum(array_column($cartItems, 'subtotal'));
$flashMessage = consumeShoppingFlashMessage();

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
        <a href="catalog.php#categories">Categories</a>
        <a href="catalog.php">Products</a>
        <a href="cart.php" aria-current="page">Cart</a>
        <a href="wishlist.php">Wishlist</a>
        <?php if (isLoggedIn()): ?>
            <a href="account.php">My Account</a>
            <span>Welcome, <?= escapeOutput($user['email'] ?? 'User') ?></span>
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
        <aside class="demo-data-notice" role="note">
            <strong>Cart preview — no purchase will be made.</strong>
            Product information is provided for display purposes. Prices and
            availability have not yet been verified.
        </aside>

        <?php if ($actionError !== ''): ?>
            <p class="shopping-message shopping-message-error" role="alert">
                <?= escapeOutput($actionError) ?>
            </p>
        <?php endif; ?>
        <?php if ($flashMessage !== null): ?>
            <p class="shopping-message shopping-message-success" role="status">
                <?= escapeOutput($flashMessage) ?>
            </p>
        <?php endif; ?>

        <?php if ($cartItems === []): ?>
            <div class="shopping-empty">
                <h2>Your cart is empty</h2>
                <p>Browse the collection to find a style you like.</p>
                <a class="btn btn-primary" href="catalog.php">Continue shopping</a>
            </div>
        <?php else: ?>
            <div class="shopping-cart-layout">
                <div class="cart-lines">
                    <?php foreach ($cartItems as $item): ?>
                        <?php $product = $item['product']; ?>
                        <article class="cart-line">
                            <a
                                class="cart-line-image product-image"
                                href="product.php?id=<?= rawurlencode($product['id']) ?>"
                            >
                                <?php if ($product['image'] !== null): ?>
                                    <img
                                        src="<?= escapeOutput($product['image']) ?>"
                                        alt="<?= escapeOutput(getStorefrontProductImageAlt($product)) ?>"
                                        data-product-image
                                        loading="lazy"
                                        decoding="async"
                                    >
                                    <?php $imageNotice = getStorefrontProductImageNotice($product); ?>
                                    <?php if ($imageNotice !== ''): ?>
                                        <span class="product-image-notice"><?= escapeOutput($imageNotice) ?></span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <div class="neutral-product-fallback" role="img"
                                        aria-label="Dedicated photograph pending">
                                        <span>Photography pending</span>
                                    </div>
                                <?php endif; ?>
                            </a>
                            <div class="cart-line-main">
                                <h2>
                                    <a href="product.php?id=<?= rawurlencode($product['id']) ?>">
                                        <?= escapeOutput($product['name']) ?>
                                    </a>
                                </h2>
                                <p class="product-category">
                                    <?= escapeOutput($product['category_name']) ?>
                                </p>
                                <?php if ($item['size'] !== null): ?>
                                    <p class="cart-option">Size: <?= escapeOutput($item['size']) ?></p>
                                <?php endif; ?>
                                <?php if ($item['color'] !== null): ?>
                                    <p class="cart-option">Color: <?= escapeOutput($item['color']) ?></p>
                                <?php endif; ?>
                                <p class="cart-unit-price">
                                    Reference price: ₱<?= number_format($product['price'], 2) ?>
                                </p>
                                <p class="availability-note">Availability not verified</p>
                            </div>
                            <div class="cart-line-total">
                                <p class="cart-subtotal">
                                    ₱<?= number_format($item['subtotal'], 2) ?>
                                </p>
                                <form class="cart-quantity-form" method="POST" action="cart.php">
                                    <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
                                    <input type="hidden" name="action" value="update">
                                    <input
                                        type="hidden"
                                        name="line_key"
                                        value="<?= escapeOutput($item['line_key']) ?>"
                                    >
                                    <label for="quantity-<?= escapeOutput($item['line_key']) ?>">
                                        Quantity
                                    </label>
                                    <input
                                        id="quantity-<?= escapeOutput($item['line_key']) ?>"
                                        type="number"
                                        name="quantity"
                                        min="1"
                                        max="99"
                                        step="1"
                                        value="<?= $item['quantity'] ?>"
                                        required
                                    >
                                    <button class="btn btn-secondary" type="submit">Update</button>
                                </form>
                                <form method="POST" action="cart.php">
                                    <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
                                    <input type="hidden" name="action" value="remove">
                                    <input
                                        type="hidden"
                                        name="line_key"
                                        value="<?= escapeOutput($item['line_key']) ?>"
                                    >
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
                        Shipping, payment, and live inventory are not connected.
                    </p>
                    <div class="cart-summary-total">
                        <span>Reference total</span>
                        <strong>₱<?= number_format($cartTotal, 2) ?></strong>
                    </div>
                    <a class="btn btn-primary checkout-button" href="checkout.php">
                        Continue to checkout preparation
                    </a>
                    <a class="continue-shopping" href="catalog.php">Continue shopping</a>
                </aside>
            </div>
        <?php endif; ?>
    </section>
</main>

<footer class="site-footer">
    <p>&copy; <?= date('Y') ?> KRAHILA. All rights reserved.</p>
</footer>
<script src="assets/product-images.js" defer></script>
</body>
</html>
