<?php

require_once __DIR__ . '/../app/session.php';
require_once __DIR__ . '/../app/security.php';
require_once __DIR__ . '/../app/live_catalog.php';

$user = isLoggedIn() ? getCurrentUser() : null;
$accessToken = is_array($user) && is_string($user['access_token'] ?? null)
    ? $user['access_token']
    : null;
$catalogResult = liveCatalogLoad($accessToken);
$allProducts = $catalogResult['ok'] ? $catalogResult['products'] : [];
$categories = [];
foreach ($allProducts as $product) {
    $categories[$product['category_id']] = $product['category_name'];
}

$rawSearch = $_GET['q'] ?? '';
$search = is_string($rawSearch) ? trim(substr($rawSearch, 0, 100)) : '';
$rawCategory = $_GET['category'] ?? '';
$categoryFilter = is_string($rawCategory) ? $rawCategory : '';
if ($categoryFilter !== '' && !isset($categories[$categoryFilter])) {
    $categoryFilter = '';
}

$sortOptions = [
    'name-asc' => 'Name: A to Z',
    'price-asc' => 'Price: low to high',
    'price-desc' => 'Price: high to low'
];
$rawSort = $_GET['sort'] ?? 'name-asc';
$sort = is_string($rawSort) && isset($sortOptions[$rawSort])
    ? $rawSort
    : 'name-asc';

$products = array_values(array_filter(
    $allProducts,
    static function (array $product) use ($search, $categoryFilter): bool {
        if ($categoryFilter !== '' && $product['category_id'] !== $categoryFilter) {
            return false;
        }
        $text = $product['name'] . ' ' . $product['sku'] . ' '
            . $product['brand'] . ' ' . $product['category_name'];
        return $search === '' || stripos($text, $search) !== false;
    }
));

usort($products, static function (array $a, array $b) use ($sort): int {
    if ($sort === 'price-asc') {
        return $a['price'] <=> $b['price'];
    }
    if ($sort === 'price-desc') {
        return $b['price'] <=> $a['price'];
    }
    return strcasecmp($a['name'], $b['name']);
});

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
        <a href="catalog.php" aria-current="page">Products</a>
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
    <section class="section catalog-listing" id="products">
        <div class="section-heading catalog-listing-heading">
            <div>
                <span class="section-kicker">KRAHILA COLLECTION</span>
                <h1>Available products</h1>
                <p>Live products and current stock from the KRAHILA database.</p>
            </div>
            <span class="catalog-result-count">
                <?= count($products) ?> available product<?= count($products) === 1 ? '' : 's' ?>
            </span>
        </div>

        <?php if (!$catalogResult['ok']): ?>
            <p class="shopping-message shopping-message-error" role="alert">
                <?= escapeOutput($catalogResult['message']) ?>
            </p>
        <?php endif; ?>

        <form class="catalog-controls" method="GET" action="catalog.php">
            <div class="catalog-field catalog-search-field">
                <label for="catalog-search">Search products</label>
                <input id="catalog-search" name="q" type="search"
                    value="<?= escapeOutput($search) ?>" maxlength="100"
                    placeholder="Name, SKU, brand, or category">
            </div>
            <div class="catalog-field">
                <label for="catalog-category">Category</label>
                <select id="catalog-category" name="category">
                    <option value="">All categories</option>
                    <?php foreach ($categories as $id => $name): ?>
                        <option value="<?= escapeOutput($id) ?>"
                            <?= $categoryFilter === $id ? 'selected' : '' ?>>
                            <?= escapeOutput($name) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="catalog-field">
                <label for="catalog-sort">Sort by</label>
                <select id="catalog-sort" name="sort">
                    <?php foreach ($sortOptions as $value => $label): ?>
                        <option value="<?= escapeOutput($value) ?>"
                            <?= $sort === $value ? 'selected' : '' ?>>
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

        <?php if ($catalogResult['ok'] && $products === []): ?>
            <div class="catalog-empty" role="status">
                <h2>No live products are available yet</h2>
                <p>
                    Products appear here after the store team creates a real catalog
                    record, adds a size/color variant, records opening stock, and
                    activates the product. Demo display items are not sold.
                </p>
            </div>
        <?php elseif ($products !== []): ?>
            <div class="product-grid">
                <?php foreach ($products as $product): ?>
                    <article class="product-card">
                        <a class="product-image-link"
                            href="product.php?id=<?= rawurlencode($product['id']) ?>">
                            <div class="product-image">
                                <?php if ($product['image'] !== null): ?>
                                    <img src="<?= escapeOutput($product['image']) ?>"
                                        alt="<?= escapeOutput($product['name']) ?>"
                                        loading="lazy">
                                <?php else: ?>
                                    <div class="neutral-product-fallback" role="img"
                                        aria-label="Product photograph pending">
                                        <span>Photography pending</span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </a>
                        <div class="product-info">
                            <p class="product-category"><?= escapeOutput($product['category_name']) ?></p>
                            <h2>
                                <a href="product.php?id=<?= rawurlencode($product['id']) ?>">
                                    <?= escapeOutput($product['name']) ?>
                                </a>
                            </h2>
                            <p class="product-price">₱<?= number_format($product['price'], 2) ?></p>
                            <p class="availability-note">
                                <?= (int) $product['available_stock'] ?> in stock across
                                <?= count($product['variants']) ?> option<?= count($product['variants']) === 1 ? '' : 's' ?>
                            </p>
                            <a class="text-link"
                                href="product.php?id=<?= rawurlencode($product['id']) ?>">
                                Choose size and color
                            </a>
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
