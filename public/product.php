<?php

require_once __DIR__ . '/../app/session.php';
require_once __DIR__ . '/../app/security.php';
require_once __DIR__ . '/../app/live_catalog.php';

$user = isLoggedIn() ? getCurrentUser() : null;
$accessToken = is_array($user) && is_string($user['access_token'] ?? null)
    ? $user['access_token']
    : null;
$catalogResult = liveCatalogLoad($accessToken);
$rawId = $_GET['id'] ?? '';
$product = null;
if ($catalogResult['ok'] && is_string($rawId)) {
    foreach ($catalogResult['products'] as $candidate) {
        if ($candidate['id'] === $rawId) {
            $product = $candidate;
            break;
        }
    }
}
$errorMessage = '';
$successMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? null;
    $variantId = $_POST['variant_id'] ?? null;
    $quantity = $_POST['quantity'] ?? '1';
    if (!is_string($csrfToken) || !verifyCsrfToken($csrfToken)) {
        http_response_code(403);
        $errorMessage = 'Your request could not be verified. Refresh and try again.';
    } elseif (!is_string($variantId) || liveCatalogPositiveId($variantId) === null) {
        http_response_code(400);
        $errorMessage = 'Choose a valid size and color option.';
    } else {
        $result = liveCartAddItem($variantId, $quantity, $accessToken);
        if ($result['ok']) {
            header('Location: cart.php', true, 303);
            exit;
        }
        http_response_code(400);
        $errorMessage = $result['message'];
    }

    $catalogResult = liveCatalogLoad($accessToken);
    $product = null;
    if ($catalogResult['ok'] && is_string($rawId)) {
        foreach ($catalogResult['products'] as $candidate) {
            if ($candidate['id'] === $rawId) {
                $product = $candidate;
                break;
            }
        }
    }
}

if ($product === null) {
    http_response_code(404);
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $product !== null ? escapeOutput($product['name']) . ' | KRAHILA' : 'Product unavailable | KRAHILA' ?></title>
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

<main>
    <?php if ($product === null): ?>
        <section class="section product-not-found">
            <span class="section-kicker">KRAHILA COLLECTION</span>
            <h1>Product unavailable</h1>
            <p>This item is not currently active or does not have stock available.</p>
            <a class="btn btn-primary" href="catalog.php">Return to products</a>
        </section>
    <?php else: ?>
        <section class="section product-detail">
            <p class="product-breadcrumb">
                <a href="index.php">Home</a>
                <span aria-hidden="true">/</span>
                <a href="catalog.php">Products</a>
                <span aria-hidden="true">/</span>
                <span><?= escapeOutput($product['category_name']) ?></span>
            </p>
            <div class="product-detail-layout">
                <figure class="product-detail-figure">
                    <div class="product-detail-image product-image">
                        <?php if ($product['image'] !== null): ?>
                            <img src="<?= escapeOutput($product['image']) ?>"
                                alt="<?= escapeOutput($product['name']) ?>">
                        <?php else: ?>
                            <div class="neutral-product-fallback neutral-product-fallback-large"
                                role="img" aria-label="Product photograph pending">
                                <span>Photography pending</span>
                            </div>
                        <?php endif; ?>
                    </div>
                </figure>
                <div class="product-detail-info">
                    <p class="product-category"><?= escapeOutput($product['category_name']) ?></p>
                    <h1><?= escapeOutput($product['name']) ?></h1>
                    <?php if ($product['brand'] !== ''): ?>
                        <p><?= escapeOutput($product['brand']) ?></p>
                    <?php endif; ?>
                    <p class="product-detail-price">₱<?= number_format($product['price'], 2) ?></p>
                    <?php if ($product['description'] !== ''): ?>
                        <p><?= escapeOutput($product['description']) ?></p>
                    <?php endif; ?>
                    <div class="availability-panel">
                        <strong>In stock: <?= (int) $product['available_stock'] ?></strong>
                        <span>Only live, active variants with available stock are shown.</span>
                    </div>
                    <?php if ($errorMessage !== ''): ?>
                        <p class="shopping-message shopping-message-error" role="alert">
                            <?= escapeOutput($errorMessage) ?>
                        </p>
                    <?php endif; ?>
                    <form class="shopping-action-form" method="POST" action="product.php?id=<?= rawurlencode($product['id']) ?>">
                        <input type="hidden" name="csrf_token"
                            value="<?= escapeOutput(generateCsrfToken()) ?>">
                        <label class="shopping-field" for="product-variant">
                            Size / Color
                            <select id="product-variant" name="variant_id" required>
                                <option value="">Choose an available option</option>
                                <?php foreach ($product['variants'] as $variant): ?>
                                    <option value="<?= escapeOutput($variant['id']) ?>">
                                        <?= escapeOutput((string) ($variant['size'] ?? 'Standard')) ?>
                                        / <?= escapeOutput((string) ($variant['color'] ?? 'Standard')) ?>
                                        — <?= (int) $variant['stock_quantity'] ?> available
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="shopping-field" for="product-quantity">
                            Quantity
                            <input id="product-quantity" name="quantity" type="number"
                                value="1" min="1" max="99" step="1" required>
                        </label>
                        <button class="btn btn-primary" type="submit">Add to cart</button>
                    </form>
                    <a class="btn btn-secondary" href="catalog.php">Back to products</a>
                </div>
            </div>
        </section>
    <?php endif; ?>
</main>

<footer class="site-footer">
    <p>&copy; <?= date('Y') ?> KRAHILA. All rights reserved.</p>
</footer>
</body>
</html>
