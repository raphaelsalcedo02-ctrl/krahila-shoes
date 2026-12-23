<?php

require_once __DIR__ . '/../../app/authorization.php';
requireManagementAccess(['admin', 'manager', 'inventory']);

require_once __DIR__ . '/../../app/management_layout.php';
require_once __DIR__ . '/../../app/demo_catalog.php';
$editor=getAuthenticatedUserRole()==='admin';
$archived=$editor && ($_GET['archived']??'')==='1';
require_once __DIR__ . '/../../app/supabase_client.php';

$user = getCurrentUser();
$accessToken = is_array($user) ? ($user['access_token'] ?? null) : null;
$products = [];
$categories = [];
$loadError = '';

if (!is_string($accessToken) || $accessToken === '') {
    http_response_code(403);
    $loadError = 'Your authenticated session could not be verified.';
} else {
    try {
        $productResponse = supabaseRequest(
            'GET',
            'products?select=id,category_id,sku,name,brand,price,is_active'
                . '&is_active=eq.'.($archived?'false':'true').'&order=name.asc&limit=1000',
            null,
            $accessToken,
            15
        );
        $categoryResponse = supabaseRequest(
            'GET',
            'categories?select=id,name&order=name.asc&limit=250',
            null,
            $accessToken,
            15
        );
    } catch (RuntimeException $exception) {
        error_log('KRAHILA management catalog read failed.');
        http_response_code(503);
        $loadError = 'Catalog records could not be loaded from Supabase.';
        $productResponse = null;
        $categoryResponse = null;
    }

    if ($loadError === '') {
        $productRows = $productResponse['data'] ?? null;
        $categoryRows = $categoryResponse['data'] ?? null;
        $productStatus = (int) ($productResponse['status'] ?? 0);
        $categoryStatus = (int) ($categoryResponse['status'] ?? 0);

        if (
            $productStatus < 200 ||
            $productStatus >= 300 ||
            $categoryStatus < 200 ||
            $categoryStatus >= 300 ||
            !is_array($productRows) ||
            !is_array($categoryRows)
        ) {
            error_log(
                'KRAHILA management catalog read returned HTTP '
                . $productStatus
                . '/'
                . $categoryStatus
                . '.'
            );
            http_response_code(503);
            $loadError = 'Catalog records could not be verified. No sample data is shown.';
        } else {
            $categoryNames = [];

            foreach ($categoryRows as $row) {
                if (!is_array($row)) {
                    $loadError = 'A category record could not be verified.';
                    break;
                }

                $id = $row['id'] ?? null;
                $name = $row['name'] ?? null;
                $normalizedId = is_int($id) || is_string($id)
                    ? (string) $id
                    : '';

                if (
                    !preg_match('/^[1-9][0-9]{0,18}$/', $normalizedId) ||
                    !is_string($name) ||
                    trim($name) === ''
                ) {
                    $loadError = 'A category record could not be verified.';
                    break;
                }

                $categoryNames[$normalizedId] = trim($name);
            }

            foreach ($productRows as $row) {
                if ($loadError !== '') {
                    break;
                }

                if (!is_array($row)) {
                    $loadError = 'A product record could not be verified.';
                    break;
                }

                $id = $row['id'] ?? null;
                $categoryId = $row['category_id'] ?? null;
                $sku = $row['sku'] ?? null;
                $name = $row['name'] ?? null;
                $brand = $row['brand'] ?? null;
                $price = $row['price'] ?? null;
                $isActive = $row['is_active'] ?? null;
                $normalizedId = is_int($id) || is_string($id)
                    ? (string) $id
                    : '';
                $normalizedCategoryId = is_int($categoryId) ||
                    is_string($categoryId)
                    ? (string) $categoryId
                    : '';

                if (
                    !preg_match('/^[1-9][0-9]{0,18}$/', $normalizedId) ||
                    !isset($categoryNames[$normalizedCategoryId]) ||
                    !is_string($sku) ||
                    trim($sku) === '' ||
                    !is_string($name) ||
                    trim($name) === '' ||
                    ($brand !== null && !is_string($brand)) ||
                    (!is_int($price) &&
                        !is_float($price) &&
                        !is_string($price)) ||
                    !is_numeric($price) ||
                    !is_finite((float) $price) ||
                    (float) $price < 0 ||
                    !is_bool($isActive)
                ) {
                    $loadError = 'A product record could not be verified.';
                    break;
                }

                $products[] = [
                    'id' => $normalizedId,
                    'category_id' => $normalizedCategoryId,
                    'category_name' => $categoryNames[$normalizedCategoryId],
                    'sku' => trim($sku),
                    'name' => trim($name),
                    'brand' => is_string($brand) ? trim($brand) : '',
                    'price' => (float) $price,
                    'is_active' => $isActive
                ];
            }

            if ($loadError !== '') {
                error_log('KRAHILA management catalog data failed validation.');
                $products = [];
                http_response_code(502);
            } else {
                $categories = $categoryNames;
            }
        }
    }
}

$rawSearch = $_GET['q'] ?? '';
$search = is_string($rawSearch) ? trim(substr($rawSearch, 0, 100)) : '';
$rawCategoryId = $_GET['category_id'] ?? '';
$selectedCategoryId = is_string($rawCategoryId) ? $rawCategoryId : '';
$sortOptions = [
    'name-asc' => 'Name: A to Z',
    'price-asc' => 'Price: low to high',
    'price-desc' => 'Price: high to low'
];
$rawSort = $_GET['sort'] ?? 'name-asc';
$sort = is_string($rawSort) && isset($sortOptions[$rawSort])
    ? $rawSort
    : 'name-asc';
$filterError = '';

if ($loadError === '') {
    if (
        $selectedCategoryId !== '' &&
        !isset($categories[$selectedCategoryId])
    ) {
        http_response_code(400);
        $selectedCategoryId = '';
        $filterError = 'The selected category filter is invalid.';
    }

    if (!is_string($rawSort) || !isset($sortOptions[$rawSort])) {
        http_response_code(400);
        $filterError = 'The selected sort option is invalid.';
    }
}

$visibleProducts = array_values(array_filter(
    $products,
    static function (array $product) use (
        $search,
        $selectedCategoryId
    ): bool {
        if (
            $selectedCategoryId !== '' &&
            $product['category_id'] !== $selectedCategoryId
        ) {
            return false;
        }

        $searchable = $product['name'] . ' ' . $product['sku'] . ' '
            . $product['brand'] . ' ' . $product['category_name'];

        return $search === '' || stripos($searchable, $search) !== false;
    }
));

usort(
    $visibleProducts,
    static function (array $first, array $second) use ($sort): int {
        if ($sort === 'price-asc' || $sort === 'price-desc') {
            $comparison = $first['price'] <=> $second['price'];
        } else {
            $comparison = strcasecmp($first['name'], $second['name']);
        }

        if ($comparison === 0) {
            $comparison = strcasecmp($first['sku'], $second['sku']);
        }

        return $sort === 'price-desc' ? -$comparison : $comparison;
    }
);

renderManagementHeader('Products', 'products');

?>
<section class="dashboard-intro" aria-labelledby="products-heading">
    <div>
        <span class="management-section-kicker">CATALOG</span>
        <h2 id="products-heading">Product records</h2>
        <?php if ($editor): ?><a href="style.php">+ Add Product</a> · <a href="products.php?archived=<?= $archived?'0':'1' ?>"><?= $archived?'Active':'Archived' ?> products</a><?php endif ?>
    </div>
    <?php if ($loadError === ''): ?>
        <span class="dashboard-date">
            <?= count($visibleProducts) ?> record<?= count($visibleProducts) === 1 ? '' : 's' ?> shown
        </span>
    <?php endif; ?>
</section>

<section class="data-notice" aria-label="Catalog data status">
    <span class="data-notice-mark" aria-hidden="true">i</span>
    <p>
        <strong>Live database view.</strong>
        Showing <?= $archived?"archived":"active" ?> products from Supabase.
        Archived products remain available in historical transactions.
    </p>
</section>

<?php if ($loadError !== ''): ?>
    <p class="management-error" role="alert"><?= escapeOutput($loadError) ?></p>
<?php else: ?>
    <?php if ($filterError !== ''): ?>
        <p class="management-error" role="alert"><?= escapeOutput($filterError) ?></p>
    <?php endif; ?>
    <form class="management-filter-form" method="GET" action="products.php">
        <label>
            Search products
            <input
                type="search"
                name="q"
                value="<?= escapeOutput($search) ?>"
                maxlength="100"
                placeholder="Name, SKU, brand, or category"
            >
        </label>
        <label>
            Category
            <select name="category_id">
                <option value="">All categories</option>
                <?php foreach ($categories as $id => $name): ?>
                    <option
                        value="<?= escapeOutput($id) ?>"
                        <?= $selectedCategoryId === $id ? 'selected' : '' ?>
                    >
                        <?= escapeOutput($name) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            Sort by
            <select name="sort">
                <?php foreach ($sortOptions as $value => $label): ?>
                    <option value="<?= escapeOutput($value) ?>"
                        <?= $sort === $value ? 'selected' : '' ?>>
                        <?= escapeOutput($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <button type="submit" class="management-filter-submit">Apply filters</button>
    </form>

    <?php if ($visibleProducts === []): ?>
        <div class="management-empty-state">
            <h3>No matching product records</h3>
            <p>Supabase returned no records matching these filters.</p>
        </div>
    <?php else: ?>
        <div class="management-table-wrap">
            <table class="management-table">
                <thead>
                    <tr>
                        <th scope="col">Product</th>
                        <th scope="col">SKU</th>
                        <th scope="col">Category</th>
                        <th scope="col">Price</th>
                        <th scope="col">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($visibleProducts as $product): ?>
                        <tr>
                            <th scope="row">
                                <?= escapeOutput($product['name']) ?>
                                <?php if ($editor): ?><a href="style.php?id=<?= (int)$product['id'] ?>">View / Edit</a><?php endif ?>
                                <?php if ($product['brand'] !== ''): ?>
                                    <span class="management-product-brand">
                                        <?= escapeOutput($product['brand']) ?>
                                    </span>
                                <?php endif; ?>
                            </th>
                            <td><?= escapeOutput($product['sku']) ?></td>
                            <td><?= escapeOutput($product['category_name']) ?></td>
                            <td>₱<?= number_format($product['price'], 2) ?></td>
                            <td>
                                <span class="management-status-badge<?= $product['is_active'] ? ' is-active' : '' ?>">
                                    <?= $product['is_active'] ? 'Active' : 'Inactive' ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php endif; ?>
<?php

renderManagementFooter();
