<?php

require_once __DIR__ . '/../app/session.php';
require_once __DIR__ . '/../app/security.php';
require_once __DIR__ . '/../app/demo_catalog.php';
require_once __DIR__ . '/../app/storefront_presentation.php';

require_once __DIR__.'/../app/authorization.php';
$user = isLoggedIn() ? getCurrentUser() : null;
$demoCategories = getDemoCatalogCategories();
$demoProducts = getDemoCatalogProducts();
$featuredProducts = [];
foreach ([0,1] as $index) {
    foreach ($demoCategories as $cat) {
        $group = array_values(array_filter($demoProducts, fn($p) => $p['category_id'] === $cat['id']));
        if (isset($group[$index])) $featuredProducts[] = $group[$index];
    }
}
$featuredProducts = array_slice($featuredProducts,0,8);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#173d2d">
    <title>KRAHILA Shoes | Step Forward in Style</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="storefront-home">
<div class="announcement-bar">
    <span>Delivery options pending confirmation</span>
    <span class="announcement-separator">•</span>
    <span>Secure shopping experience</span>
</div>
<header class="site-header">
    <a href="index.php" class="logo" aria-label="KRAHILA Shoes home">KRAHILA<span>SHOES</span></a>
    <nav class="main-nav" aria-label="Main navigation">
        <a href="index.php" aria-current="page">Home</a>
        <a href="catalog.php">Shop</a>
        <a href="#categories">Categories</a>
        <a href="#about-krahila">About</a>
        <a href="catalog.php">Explore</a>
        <a class="nav-icon-link" href="wishlist.php" aria-label="Wishlist">♡</a>
        <a class="nav-icon-link" href="cart.php" aria-label="Shopping cart">▱</a>
        <?php if (isLoggedIn()): ?>
            <?php if (in_array($user['role'] ?? '',['admin','manager','sales','inventory'],true)): ?>
                <a href="<?= match ($user['role']) {
                    'sales'=>'management/operations.php?module=sales',
                    'inventory'=>'management/operations.php?module=inventory',
                    default=>'management/index.php'
                } ?>">Management</a>
            <?php else: ?><a class="account-nav-link" href="account.php">My Account</a><?php endif ?>
            <form method="POST" action="logout.php" class="nav-logout-form">
                <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
                <button type="submit" class="btn btn-primary nav-logout">Log Out</button>
            </form>
        <?php else: ?>
            <a class="account-nav-link" href="login.php">Log In</a>
            <a class="btn btn-primary nav-register" href="register.php">Join KRAHILA</a>
        <?php endif; ?>
    </nav>
</header>
<main>
    <section class="hero hero--image-ready redesign-hero">
        <div class="hero-content">
            <p class="hero-kicker">KRAHILA SHOES · EVERYDAY, ELEVATED</p>
            <h1>Step forward<br><em>in your style.</em></h1>
            <p>Discover footwear made for the pace of your day—from easy everyday essentials to your next bold move.</p>
            <div class="hero-actions">
                <a href="catalog.php" class="btn btn-primary">Shop the collection <span aria-hidden="true">→</span></a>
                <a href="#categories" class="hero-secondary-link">Explore categories</a>
            </div>
            <div class="hero-proof"><span class="proof-mark">✦</span> Find your next favorite pair.</div>
        </div>
        <div class="hero-product-visual" aria-label="KRAHILA footwear collection">
            <img src="assets/images/product-photos/sports-shoes/demo-048-blue.jpg" alt="KRAHILA RunFlex running shoe, illustrative demo product photograph">
            <div class="hero-image-caption"><span>MOVE WITH PURPOSE</span><strong>Made for your next step.</strong></div>
        </div>
        <span class="hero-decor hero-decor-one" aria-hidden="true">K</span>
    </section>

    <section class="benefit-strip" aria-label="Store highlights">
        <div><span class="benefit-icon">✓</span><span><strong>Thoughtful selection</strong><small>Styles for every day</small></span></div>
        <div><span class="benefit-icon">↗</span><span><strong>Easy browsing</strong><small>Find your fit faster</small></span></div>
        <div><span class="benefit-icon">♡</span><span><strong>Your own style</strong><small>Save your favorites</small></span></div>
        <div><span class="benefit-icon">⌂</span><span><strong>Customer account</strong><small>Keep details in one place</small></span></div>
    </section>

    <section class="section redesigned-section" id="categories">
        <div class="section-heading section-heading-row">
            <div><span class="section-kicker">FIND YOUR FIT</span><h2>Shop by category</h2><p>Start with the styles that move you.</p></div>
            <a class="section-view-link" href="catalog.php">View all products <span>→</span></a>
        </div>
        <div class="category-grid redesigned-category-grid">
            <?php foreach ($demoCategories as $category): ?>
                <?php $categoryCount = count(array_filter($demoProducts, static fn($product) => $product['category_id'] === $category['id'])); ?>
                <a class="category-card redesigned-category-card" href="catalog.php?category=<?= rawurlencode($category['id']) ?>#products">
                    <div class="category-image">
                        <?php if ($category['image'] !== null): ?>
                            <img src="<?= escapeOutput($category['image']) ?>" alt="<?= escapeOutput(getStorefrontCategoryImageAlt($category)) ?>" loading="lazy" decoding="async">
                        <?php endif; ?>
                    </div>
                    <div class="category-info"><h3><?= escapeOutput($category['name']) ?></h3><p><?= $categoryCount ?> styles to explore</p><span class="category-arrow" aria-hidden="true">↗</span></div>
                </a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="section redesigned-section featured-section" id="products">
        <div class="section-heading section-heading-row">
            <div><span class="section-kicker">THE KRAHILA EDIT</span><h2>Featured footwear</h2><p>Explore our latest selection.</p></div>
            <a class="section-view-link" href="catalog.php">Shop all styles <span>→</span></a>
        </div>
        <aside class="demo-data-notice" role="note"><strong>Demo collection:</strong> Product names, images, prices, and availability are illustrative and are not verified live stock or offers.</aside>
        <div class="product-grid redesigned-product-grid">
            <?php foreach ($featuredProducts as $product): ?>
                <article class="product-card redesigned-product-card">
                    <a class="product-image-link" href="product.php?id=<?= rawurlencode($product['id']) ?>" aria-label="View <?= escapeOutput($product['name']) ?>">
                        <div class="product-image"><img src="<?= escapeOutput($product['image']) ?>" alt="<?= escapeOutput(getStorefrontProductImageAlt($product)) ?>" loading="lazy" decoding="async"></div>
                    </a>
                    <div class="product-info"><p class="product-category"><?= escapeOutput($product['category_name']) ?></p><h3><a href="product.php?id=<?= rawurlencode($product['id']) ?>"><?= escapeOutput($product['name']) ?></a></h3><p class="product-price">₱<?= number_format($product['price'], 2) ?></p><a class="product-card-link" href="product.php?id=<?= rawurlencode($product['id']) ?>">View details <span>→</span></a></div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="brand-story" id="about-krahila"><div><span class="section-kicker">THE KRAHILA POINT OF VIEW</span><h2>Good shoes.<br><em>Good days ahead.</em></h2></div><p>KRAHILA brings together everyday comfort and confident style. Explore the collection, find a pair that feels like you, and make every step your own.</p><a href="catalog.php" class="btn btn-light">Discover KRAHILA <span>→</span></a></section>
</main>
<footer class="site-footer redesigned-footer"><a href="index.php" class="logo footer-logo">KRAHILA<span>SHOES</span></a><p>Step forward in style.</p><div><a href="catalog.php">Shop</a><?php $landing=match ($user['role'] ?? '') {
    'admin','manager'=>'management/index.php',
    'sales'=>'management/operations.php?module=sales',
    'inventory'=>'management/operations.php?module=inventory',
    default=>'account.php'
}; ?><a href="<?= escapeOutput($landing) ?>"><?= $landing==='account.php'?'My Account':'Management' ?></a><a href="wishlist.php">Wishlist</a></div><small>&copy; <?= date('Y') ?> KRAHILA Shoes. Demo storefront.</small></footer>
</body>
</html>
