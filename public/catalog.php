<?php

require_once __DIR__ . '/../app/session.php';
require_once __DIR__ . '/../app/security.php';
require_once __DIR__ . '/../app/demo_catalog.php';
require_once __DIR__ . '/../app/storefront_presentation.php';

$user = isLoggedIn() ? getCurrentUser() : null;
$allProducts = getDemoCatalogProducts();
$categories = getDemoCatalogCategories();

$rawSearch = $_GET['q'] ?? '';
$search = is_string($rawSearch) ? trim(substr($rawSearch, 0, 100)) : '';

$rawCategory = $_GET['category'] ?? '';
$requestedCategory = is_string($rawCategory) ? $rawCategory : '';
$validCategoryIds = array_column($categories, 'id');
$categoryError = '';
$categoryFilter = '';

if ($requestedCategory !== '') {
    if (in_array($requestedCategory, $validCategoryIds, true)) {
        $categoryFilter = $requestedCategory;
    } else {
        $categoryError = 'That category is not available in the current collection.';
    }
}

$sortOptions = [
    'featured' => 'Featured',
    'price-asc' => 'Price: low to high',
    'price-desc' => 'Price: high to low',
    'name-asc' => 'Name: A to Z',
    'name-desc' => 'Name: Z to A'
];
$rawSort = $_GET['sort'] ?? 'featured';
$sort = is_string($rawSort) && isset($sortOptions[$rawSort])
    ? $rawSort
    : 'featured';
$sortError = is_string($rawSort) && !isset($sortOptions[$rawSort])
    ? 'That sort option is invalid; showing featured order.'
    : '';

$products = array_values(array_filter(
    $allProducts,
    function (array $product) use ($search, $categoryFilter): bool {
        if (
            $categoryFilter !== '' &&
            $product['category_id'] !== $categoryFilter
        ) {
            return false;
        }

        if ($search === '') {
            return true;
        }

        $searchableText = $product['name'] . ' '
            . $product['category_name'] . ' '
            . ($product['brand'] ?? '') . ' '
            . ($product['sku'] ?? '') . ' '
            . $product['description'];

        return stripos($searchableText, $search) !== false;
    }
));

if ($sort !== 'featured') {
    usort(
        $products,
        function (array $first, array $second) use ($sort): int {
            if ($sort === 'price-asc' || $sort === 'price-desc') {
                $comparison = $first['price'] <=> $second['price'];

                if ($comparison === 0) {
                    $comparison = strcasecmp($first['name'], $second['name']);
                }
            } else {
                $comparison = strcasecmp($first['name'], $second['name']);
            }

            return $sort === 'price-desc' || $sort === 'name-desc'
                ? -$comparison
                : $comparison;
        }
    );
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Product Catalog | KRAHILA</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<header class="site-header">
    <a href="index.php" class="logo">KRAHILA</a>
    <nav class="main-nav" aria-label="Main navigation">
        <a href="index.php">Home</a>
        <a href="#categories">Categories</a>
        <a href="#products" aria-current="page">Products</a>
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

<main class="catalog-main">
    <section class="catalog-intro section">
        <span class="section-kicker">KRAHILA / SHOP</span>
        <h1>Product Catalog</h1>
        <p>Search and browse the KRAHILA collection.</p>
        <aside class="demo-data-notice" role="note">
            <strong>Display collection:</strong>
            Product information is provided for display purposes. Prices and
            availability have not yet been verified.
        </aside>
    </section>

    <section class="section catalog-categories" id="categories">
        <div class="section-heading">
            <h2>Browse Categories</h2>
            <p>Choose a category to filter the collection.</p>
        </div>
        <div class="category-grid">
            <?php foreach ($categories as $category): ?>
                <?php
                $categoryCount = 0;
                foreach ($allProducts as $product) {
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

    <section class="section catalog-listing" id="products">
        <div class="section-heading catalog-listing-heading">
            <div>
                <span class="section-kicker">KRAHILA COLLECTION</span>
                <h2>Browse Products</h2>
            </div>
            <span class="catalog-result-count">
                <?= count($products) ?> result<?= count($products) === 1 ? '' : 's' ?>
            </span>
        </div>

        <?php if ($categoryError !== ''): ?>
            <p class="catalog-message catalog-message-error" role="alert">
                <?= escapeOutput($categoryError) ?>
            </p>
        <?php endif; ?>
        <?php if ($sortError !== ''): ?>
            <p class="catalog-message catalog-message-error" role="alert">
                <?= escapeOutput($sortError) ?>
            </p>
        <?php endif; ?>

        <form class="catalog-controls" method="GET" action="catalog.php">
            <div class="catalog-field catalog-search-field">
                <label for="catalog-search">Search products</label>
                <input
                    id="catalog-search"
                    name="q"
                    type="search"
                    value="<?= escapeOutput($search) ?>"
                    maxlength="100"
                    placeholder="Search by name or category"
                >
            </div>
            <div class="catalog-field">
                <label for="catalog-category">Category</label>
                <select id="catalog-category" name="category">
                    <option value="">All categories</option>
                    <?php foreach ($categories as $category): ?>
                        <option
                            value="<?= escapeOutput($category['id']) ?>"
                            <?= $categoryFilter === $category['id'] ? 'selected' : '' ?>
                        >
                            <?= escapeOutput($category['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="catalog-field">
                <label for="catalog-sort">Sort by</label>
                <select id="catalog-sort" name="sort">
                    <?php foreach ($sortOptions as $value => $label): ?>
                        <option
                            value="<?= escapeOutput($value) ?>"
                            <?= $sort === $value ? 'selected' : '' ?>
                        >
                            <?= escapeOutput($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="catalog-control-actions">
                <button type="submit" class="btn btn-primary">Apply</button>
                <a class="catalog-reset" href="catalog.php">Reset</a>
            </div>
        </form>

        <?php if ($products === []): ?>
            <div class="catalog-empty" role="status">
                <h3>No products found</h3>
                <p>Try another search term or category, or reset the filters.</p>
                <a class="btn btn-secondary" href="catalog.php">Reset filters</a>
            </div>
        <?php else: ?>
            <div class="product-grid">
                <?php foreach ($products as $product): ?>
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
                            <p class="product-category">
                                <?= escapeOutput($product['category_name']) ?>
                            </p>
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
                            <form class="wishlist-inline-form" method="POST" action="wishlist.php">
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
                                <button class="text-link-button" type="submit">
                                    Save to wishlist
                                </button>
                            </form>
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
<script src="assets/product-images.js" defer></script>
</body>
</html>
