<?php

require_once __DIR__ . '/../app/session.php';
require_once __DIR__ . '/../app/security.php';
require_once __DIR__ . '/../app/demo_catalog.php';
require_once __DIR__ . '/../app/storefront_presentation.php';

$user = isLoggedIn() ? getCurrentUser() : null;
$demoCategories = getDemoCatalogCategories();
$demoProducts = getDemoCatalogProducts();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>KRAHILA | Step Into Your Style</title>

    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

<header class="site-header">

    <a href="index.php" class="logo">KRAHILA</a>

    <nav class="main-nav">
        <a href="index.php">Home</a>
        <a href="#categories">Categories</a>
        <a href="catalog.php">Products</a>
        <a href="cart.php">Cart</a>
        <a href="wishlist.php">Wishlist</a>

        <?php if (isLoggedIn()): ?>
            <a href="account.php">My Account</a>

            <span>
                Welcome, <?= escapeOutput($user['email'] ?? 'User') ?>
            </span>

            <form method="POST" action="logout.php">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= escapeOutput(generateCsrfToken()) ?>"
                >
                <button type="submit" class="btn btn-primary">
                    Log Out
                </button>
            </form>

        <?php else: ?>

            <a href="login.php">Log In</a>
            <a href="register.php" class="btn btn-primary">Register</a>

        <?php endif; ?>
    </nav>

</header>

<main>

    <section class="hero hero--image-ready">
        <div class="hero-media" aria-hidden="true"></div>

        <div class="hero-content">

            <h1>Step Into Your Style.</h1>

            <p>
                Welcome to KRAHILA, your shoes retail and
                operations platform. Discover footwear and
                experience a simpler shopping journey.
            </p>

            <a href="catalog.php" class="btn btn-primary">
                Explore Collection
            </a>

        </div>
    </section>

    <section class="campaign-banner campaign-banner--image-ready" aria-labelledby="campaign-heading">
        <div class="campaign-media" aria-hidden="true"></div>
        <div class="campaign-content">
            <p class="campaign-eyebrow">KRAHILA SHOES</p>
            <h2 id="campaign-heading">Find your next favorite pair.</h2>
            <p>Explore footwear for everyday comfort, movement, and style.</p>
            <a href="catalog.php" class="btn btn-primary">Explore Collection</a>
        </div>
    </section>

    <aside class="demo-data-notice" role="note">
        <strong>Display collection:</strong>
        Product information is provided for display purposes. Prices and
        availability have not yet been verified.
    </aside>

    <section class="section" id="categories">

        <div class="section-heading">
            <h2>Shop by Category</h2>
            <p>Find footwear that matches your style.</p>
        </div>

        <div class="category-grid">
            <?php foreach ($demoCategories as $category): ?>
                <?php
                $categoryCount = 0;
                foreach ($demoProducts as $product) {
                    if ($product['category_id'] === $category['id']) {
                        $categoryCount++;
                    }
                }
                ?>
                <a
                    class="category-card"
                    href="catalog.php?category=<?= rawurlencode($category['id']) ?>#products"
                >
                    <div class="category-image">
                        <?php if ($category['image'] !== null): ?>
                            <img
                                src="<?= escapeOutput($category['image']) ?>"
                                alt="<?= escapeOutput(getStorefrontCategoryImageAlt($category)) ?>"
                                loading="lazy"
                            >
                        <?php else: ?>
                            <div class="neutral-category-fallback" role="img"
                                aria-label="Photography pending for <?= escapeOutput($category['name']) ?>">
                                <span>Photography pending</span>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="category-info">
                        <h3><?= escapeOutput($category['name']) ?></h3>
                        <p>Explore <?= escapeOutput($category['name']) ?> styles.</p>
                        <span class="category-count">
                            <?= $categoryCount ?> style<?= $categoryCount === 1 ? '' : 's' ?>
                        </span>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>

    </section>

    <section class="section" id="products">

        <div class="section-heading">
            <h2>Featured Collection</h2>
            <p>Explore selected styles from the KRAHILA collection.</p>
        </div>

        <div class="product-grid">
            <?php foreach ($demoProducts as $product): ?>
                <article class="product-card">
                    <a
                        class="product-image-link"
                        href="product.php?id=<?= rawurlencode($product['id']) ?>"
                        aria-label="View details for <?= escapeOutput($product['name']) ?>"
                    >
                        <div class="product-image">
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
                        </div>
                    </a>
                    <div class="product-info">
                        <p class="product-category"><?= escapeOutput($product['category_name']) ?></p>
                        <h3>
                            <a href="product.php?id=<?= rawurlencode($product['id']) ?>">
                                <?= escapeOutput($product['name']) ?>
                            </a>
                        </h3>
                        <p class="product-price">
                            Reference price: ₱<?= number_format($product['price'], 2) ?>
                        </p>
                        <p class="availability-note">Availability not verified</p>
                        <a
                            class="text-link"
                            href="product.php?id=<?= rawurlencode($product['id']) ?>"
                        >
                            View product details
                        </a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <p class="catalog-more-link">
            <a class="btn btn-secondary" href="catalog.php">Browse collection</a>
        </p>
    </section>

</main>

<footer class="site-footer">
    <p>
        &copy; <?= date('Y') ?> KRAHILA.
        All rights reserved.
    </p>
</footer>

<script src="assets/product-images.js" defer></script>
</body>
</html>
