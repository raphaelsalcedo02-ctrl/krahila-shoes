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
        $productId = $_POST['product_id'] ?? null;

        if (!is_string($action) || !is_string($productId)) {
            $result = ['ok' => false, 'message' => 'Invalid wishlist request.'];
        } elseif ($action === 'add') {
            $result = addDemoWishlistProduct($productId);
        } elseif ($action === 'remove') {
            $result = removeDemoWishlistProduct($productId);
        } else {
            $result = ['ok' => false, 'message' => 'Invalid wishlist action.'];
        }

        if ($result['ok']) {
            setShoppingFlashMessage($result['message']);
            header('Location: wishlist.php', true, 303);
            exit;
        }

        http_response_code(400);
        $actionError = $result['message'];
    }
}

$wishlistProducts = getDemoWishlistProducts();
$flashMessage = consumeShoppingFlashMessage();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Wishlist | KRAHILA</title>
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
        <a href="wishlist.php" aria-current="page">Wishlist</a>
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
        <span class="section-kicker">KRAHILA / WISHLIST</span>
        <h1>Your Wishlist</h1>
        <aside class="demo-data-notice" role="note">
            Saved items are stored only in this browser session. Product details
            and prices are for display purposes.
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

        <?php if ($wishlistProducts === []): ?>
            <div class="shopping-empty">
                <h2>Your wishlist is empty</h2>
                <p>Save products to keep them in your current session.</p>
                <a class="btn btn-primary" href="catalog.php">Browse collection</a>
            </div>
        <?php else: ?>
            <div class="product-grid">
                <?php foreach ($wishlistProducts as $product): ?>
                    <article class="product-card">
                        <a
                            class="product-image-link"
                            href="product.php?id=<?= rawurlencode($product['id']) ?>"
                        >
                            <div class="product-image">
                                <?php if ($product['image'] !== null): ?>
                                    <img
                                        src="<?= escapeOutput($product['image']) ?>"
                                        alt="<?= escapeOutput(getStorefrontProductImageAlt($product)) ?>"
                                        loading="lazy"
                                        decoding="async"
                                    >
                                <?php else: ?>
                                    <div class="neutral-product-fallback" role="img"
                                        aria-label="Dedicated photograph pending">
                                        <span>Photography pending</span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </a>
                        <div class="product-info">
                            <p class="product-category">
                                <?= escapeOutput($product['category_name']) ?>
                            </p>
                            <h2>
                                <a href="product.php?id=<?= rawurlencode($product['id']) ?>">
                                    <?= escapeOutput($product['name']) ?>
                                </a>
                            </h2>
                            <p class="product-price">
                                Reference price: ₱<?= number_format($product['price'], 2) ?>
                            </p>
                            <p class="availability-note">Availability not verified</p>
                            <div class="wishlist-actions">
                                <a
                                    class="text-link"
                                    href="product.php?id=<?= rawurlencode($product['id']) ?>"
                                >
                                    View product details
                                </a>
                                <form method="POST" action="wishlist.php">
                                    <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
                                    <input type="hidden" name="action" value="remove">
                                    <input
                                        type="hidden"
                                        name="product_id"
                                        value="<?= escapeOutput($product['id']) ?>"
                                    >
                                    <button class="remove-link" type="submit">
                                        Remove from wishlist
                                    </button>
                                </form>
                            </div>
                        </div>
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
