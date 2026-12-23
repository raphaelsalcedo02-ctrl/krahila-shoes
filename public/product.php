<?php

require_once __DIR__ . '/../app/session.php';
require_once __DIR__ . '/../app/security.php';
require_once __DIR__ . '/../app/demo_catalog.php';
require_once __DIR__ . '/../app/shopping.php';
require_once __DIR__ . '/../app/storefront_presentation.php';

$stock = presentationEnabled() ? schoolStock(schoolDb()) : [];
$user = isLoggedIn() ? getCurrentUser() : null;
$sizes = [];
$colors = [];
$rawProductId = $_GET['id'] ?? '';
$product = is_string($rawProductId)
    ? findDemoCatalogProduct($rawProductId)
    : null;

if ($product === null) {
    http_response_code(404);
} else {
    $sizes = getDemoProductOptionValues($product, 'sizes');
    $colors = getDemoProductOptionValues($product, 'colors');
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        <?= $product === null
            ? 'Product Not Found | KRAHILA'
            : escapeOutput($product['name']) . ' | KRAHILA' ?>
    </title>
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
        <?php if (isLoggedIn()): ?>
            <a href="account.php">My Account</a>
            <span>Welcome, <?= escapeOutput($user['email'] ?? 'User') ?></span>
            <form method="POST" action="logout.php">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= escapeOutput(generateCsrfToken()) ?>"
                >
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
            <h1>Product not found</h1>
            <p>This product is not available in the current collection.</p>
            <a class="btn btn-primary" href="catalog.php">Return to catalog</a>
        </section>
    <?php else: ?>
        <section class="section product-detail">
            <p class="product-breadcrumb">
                <a href="index.php">Home</a>
                <span aria-hidden="true">/</span>
                <a href="catalog.php">Catalog</a>
                <span aria-hidden="true">/</span>
                <span><?= escapeOutput($product['category_name']) ?></span>
            </p>

            <aside class="demo-data-notice" role="note">
                <strong>School demonstration</strong>
                Prices and availability are illustrative. No real purchases.
            </aside>

            <div class="product-detail-layout">
                <figure class="product-detail-figure">
                    <div class="product-detail-image product-image">
                        <?php if ($product['image'] !== null): ?>
                            <img
                                src="<?= escapeOutput($product['image']) ?>"
                                alt="<?= escapeOutput(getStorefrontProductImageAlt($product)) ?>"
                                decoding="async"
                            >
                        <?php else: ?>
                            <div class="neutral-product-fallback neutral-product-fallback-large"
                                role="img" aria-label="Dedicated photograph pending">
                                <span>Dedicated photograph pending</span>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php if ($product['generated_preview']): ?>
                        <figcaption class="product-image-caption">
                            AI-generated style preview.
                        </figcaption>
                    <?php endif; ?>
                <div class="color-gallery" aria-label="Preview by color">
                    <?php foreach ($product['color_images'] as $shade=>$photo): ?>
                    <button type="button" data-shade="<?= escapeOutput($shade) ?>"><img width="65" height="58" src="<?= escapeOutput($photo) ?>" alt="" loading="lazy" decoding="async"><?= escapeOutput($shade) ?></button>
                    <?php endforeach ?>
                </div>
                <figcaption id="variant-note" aria-live="polite"></figcaption>
                </figure>
                <div class="product-detail-info">
                    <p class="product-category">
                        <?= escapeOutput($product['category_name']) ?>
                    </p>
                    <h1><?= escapeOutput($product['name']) ?></h1>
                    <p class="product-detail-price">
                        ₱<?= number_format($product['price'], 2) ?>
                    </p>
                    <p><?= escapeOutput(getStorefrontProductDescription($product)) ?></p>
                    <div class="availability-panel">
                        <strong id="stock-level" data-stock="<?= escapeOutput(json_encode($stock[$product['sku']] ?? [])) ?>"><?= $stock ? 'Select size and color for demo stock' : 'Display collection' ?></strong>
                        <span>Sizes and colors listed for this style.</span>
                    </div>
                    <?php if ($sizes === [] && $colors === []): ?>
                        <p class="option-note">
                            Size and color options are not currently listed.
                        </p>
                    <?php endif; ?>
                    <form class="shopping-action-form" method="POST" action="cart.php">
                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= escapeOutput(generateCsrfToken()) ?>"
                        >
                        <input type="hidden" name="action" value="add">
                        <input
                            type="hidden"
                            name="product_id"
                            value="<?= escapeOutput($product['id']) ?>"
                        >
                        <?php if ($sizes !== []): ?>
                            <label class="shopping-field" for="product-size">
                                Size
                                <select id="product-size" name="size" required>
                                    <option value="">Select a size</option>
                                    <?php foreach ($sizes as $size): ?>
                                        <option <?= ($_GET['size'] ?? '') === $size ? 'selected' : '' ?> value="<?= escapeOutput($size) ?>">
                                            <?= escapeOutput($size) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        <?php endif; ?>
                        <?php if ($colors !== []): ?>
                            <label class="shopping-field" for="product-color">
                                Color
                                <select id="product-color" name="color" required>
                                    <option value="">Select a color</option>
                                    <?php foreach ($colors as $color): ?>
                                        <option <?= ($_GET['color'] ?? '') === $color ? 'selected' : '' ?> data-sizes="<?= escapeOutput(implode(',', $product['sizes_by_color'][$color] ?? [])) ?>"
                                            data-photo="<?= escapeOutput($product['color_images'][$color] ?? '') ?>" value="<?= escapeOutput($color) ?>">
                                            <?= escapeOutput($color) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        <?php endif; ?>
                        <label class="shopping-field" for="product-quantity">
                            Quantity
                            <input
                                id="product-quantity"
                                type="number"
                                name="quantity"
                                value="1"
                                min="1"
                                max="99"
                                step="1"
                                required
                            >
                        </label>
                        <button class="btn btn-primary" type="submit">
                            Add to cart
                        </button>
                    </form>
                    <form class="shopping-action-form" method="POST" action="wishlist.php">
                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= escapeOutput(generateCsrfToken()) ?>"
                        >
                        <input type="hidden" name="action" value="add">
                        <input
                            type="hidden"
                            name="product_id"
                            value="<?= escapeOutput($product['id']) ?>"
                        >
                        <button class="btn btn-secondary" type="submit">
                            Save to wishlist
                        </button>
                    </form>
                    <a class="btn btn-primary" href="catalog.php">
                        Back to collection
                    </a>
                </div>
            </div>
        </section>
    <?php endif; ?>
</main>

<footer class="site-footer">
    <p>&copy; <?= date('Y') ?> KRAHILA. All rights reserved.</p>
</footer>
<script src="assets/variant.js" defer></script>
</body>
</html>
