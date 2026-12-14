<?php

require_once __DIR__ . '/../../app/authorization.php';
requireManagementAccess(['admin', 'manager', 'inventory']);
require_once __DIR__ . '/../../app/management_layout.php';
require_once __DIR__ . '/../../app/supabase_client.php';
require_once __DIR__ . '/../../app/management_operations.php';
require_once __DIR__ . '/../../app/security.php';

$user = getCurrentUser();
$accessToken = is_array($user) ? ($user['access_token'] ?? null) : null;
if (!is_string($accessToken) || $accessToken === '') {
    http_response_code(403);
    exit('Your authenticated session could not be verified.');
}

$actionMessage = '';
$actionError = '';

function catalogSetupLoadRows(string $endpoint, string $accessToken): array
{
    try {
        $response = supabaseRequest('GET', $endpoint, null, $accessToken, 15);
    } catch (RuntimeException $exception) {
        return ['ok' => false, 'rows' => []];
    }
    $status = (int) ($response['status'] ?? 0);
    $rows = $response['data'] ?? null;
    if ($status < 200 || $status >= 300 || !is_array($rows)) {
        return ['ok' => false, 'rows' => []];
    }
    return ['ok' => true, 'rows' => $rows];
}

function catalogSetupValidText($value, int $maxLength, bool $required = false): ?string
{
    if (!is_string($value)) {
        return null;
    }
    $text = trim($value);
    if (($required && $text === '') || strlen($text) > $maxLength) {
        return null;
    }
    return $text;
}

function catalogSetupValidPrice($value): ?string
{
    if ((!is_string($value) && !is_int($value) && !is_float($value)) ||
        !is_numeric($value) || !is_finite((float) $value) ||
        (float) $value <= 0 || (float) $value > 10000000) {
        return null;
    }
    return number_format((float) $value, 2, '.', '');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? null;
    if (!is_string($csrfToken) || !verifyCsrfToken($csrfToken)) {
        http_response_code(403);
        $actionError = 'Invalid security token. Refresh and try again.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'create_product') {
            $sku = catalogSetupValidText($_POST['sku'] ?? null, 50, true);
            $name = catalogSetupValidText($_POST['name'] ?? null, 150, true);
            $brand = catalogSetupValidText($_POST['brand'] ?? '', 100);
            $description = catalogSetupValidText($_POST['description'] ?? '', 5000);
            $imageUrl = catalogSetupValidText($_POST['image_url'] ?? '', 2000);
            $categoryRaw = $_POST['category_id'] ?? '';
            $categoryId = filter_var($categoryRaw, FILTER_VALIDATE_INT);
            $price = catalogSetupValidPrice($_POST['price'] ?? null);

            if ($sku !== null) {
                $sku = strtoupper($sku);
            }
            if (
                $sku === null ||
                !preg_match('/^[A-Z0-9][A-Z0-9._-]{1,49}$/', $sku) ||
                stripos($sku, 'KRA-DEMO-') === 0 ||
                $name === null || $brand === null || $description === null ||
                $imageUrl === null || $categoryId === false || $categoryId <= 0 ||
                $price === null
            ) {
                http_response_code(400);
                $actionError = 'Enter a valid non-demo SKU, product name, active category, and price greater than zero.';
            } else {
                $categoryCheck = catalogSetupLoadRows(
                    'categories?id=eq.' . (int) $categoryId . '&is_active=eq.true&select=id&limit=1',
                    $accessToken
                );
                if (!$categoryCheck['ok'] || $categoryCheck['rows'] === []) {
                    http_response_code(400);
                    $actionError = 'Choose an active category from the database.';
                } else {
                    $payload = [
                        'category_id' => (int) $categoryId,
                        'sku' => $sku,
                        'name' => $name,
                        'brand' => $brand !== '' ? $brand : null,
                        'description' => $description !== '' ? $description : null,
                        'price' => $price,
                        'image_url' => $imageUrl !== '' ? $imageUrl : null,
                        'is_active' => false
                    ];
                    try {
                        $response = supabaseRequest(
                            'POST',
                            'products?select=id,sku,name',
                            $payload,
                            $accessToken,
                            15
                        );
                        $status = (int) ($response['status'] ?? 0);
                        $rows = $response['data'] ?? null;
                        if ($status >= 200 && $status < 300 && is_array($rows) &&
                            isset($rows[0]['id'])) {
                            header('Location: catalog-setup.php?created=product', true, 303);
                            exit;
                        }
                        http_response_code($status >= 400 ? $status : 502);
                        $actionError = 'Supabase did not confirm product creation. The product remains unchanged.';
                    } catch (RuntimeException $exception) {
                        http_response_code(502);
                        $actionError = 'The product could not be saved to Supabase.';
                    }
                }
            }
        } elseif ($action === 'create_variant') {
            $productIdRaw = $_POST['product_id'] ?? '';
            $productId = filter_var($productIdRaw, FILTER_VALIDATE_INT);
            $size = catalogSetupValidText($_POST['size'] ?? null, 30, true);
            $color = catalogSetupValidText($_POST['color'] ?? null, 50, true);
            $openingStock = filter_var($_POST['opening_stock'] ?? '0', FILTER_VALIDATE_INT);
            $reorderLevel = filter_var($_POST['reorder_level'] ?? '5', FILTER_VALIDATE_INT);
            $reference = catalogSetupValidText($_POST['reference_number'] ?? '', 100);
            $notes = catalogSetupValidText($_POST['notes'] ?? '', 1000);

            if ($productId === false || $productId <= 0 ||
                $size === null || $color === null ||
                $openingStock === false || $openingStock < 0 || $openingStock > 100000 ||
                $reorderLevel === false || $reorderLevel < 0 || $reorderLevel > 100000 ||
                $reference === null || $notes === null ||
                ($openingStock > 0 && $reference === '')) {
                http_response_code(400);
                $actionError = 'Enter a product, size, color, valid opening quantity, reorder level, and reference for a positive opening stock.';
            } else {
                $productCheck = catalogSetupLoadRows(
                    'products?id=eq.' . (int) $productId . '&select=id,sku,name,is_active&limit=1',
                    $accessToken
                );
                $productRow = $productCheck['rows'][0] ?? null;
                if (!$productCheck['ok'] || !is_array($productRow) ||
                    stripos((string) ($productRow['sku'] ?? ''), 'KRA-DEMO-') === 0) {
                    http_response_code(400);
                    $actionError = 'Choose a real database product. Demo catalog records cannot receive inventory.';
                } else {
                    try {
                        $response = supabaseRequest(
                            'POST',
                            'product_variants?select=id,product_id',
                            [
                                'product_id' => (int) $productId,
                                'size' => $size,
                                'color' => $color,
                                'stock_quantity' => 0,
                                'reorder_level' => (int) $reorderLevel
                            ],
                            $accessToken,
                            15
                        );
                        $status = (int) ($response['status'] ?? 0);
                        $rows = $response['data'] ?? null;
                        $variantId = is_array($rows) && isset($rows[0]['id'])
                            ? (int) $rows[0]['id']
                            : 0;
                        if ($status < 200 || $status >= 300 || $variantId <= 0) {
                            http_response_code($status >= 400 ? $status : 502);
                            $actionError = 'Supabase did not confirm the variant creation.';
                        } elseif ($openingStock > 0) {
                            $stockResult = adjustManagementVariantStock(
                                $accessToken,
                                $variantId,
                                (int) $openingStock,
                                $reference,
                                $notes !== '' ? $notes : 'Opening stock recorded by authorized store staff.'
                            );
                            if (!$stockResult['ok']) {
                                http_response_code((int) $stockResult['status'] >= 400
                                    ? (int) $stockResult['status']
                                    : 502);
                                $actionError = 'The variant was created with zero stock, but the opening stock adjustment was not confirmed. Check inventory before activation.';
                            } else {
                                header('Location: catalog-setup.php?created=variant', true, 303);
                                exit;
                            }
                        } else {
                            header('Location: catalog-setup.php?created=variant', true, 303);
                            exit;
                        }
                    } catch (RuntimeException $exception) {
                        http_response_code(502);
                        $actionError = 'The product variant could not be saved.';
                    }
                }
            }
        } elseif ($action === 'set_product_status') {
            $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
            $isActive = ($_POST['is_active'] ?? '0') === '1';
            if ($productId === false || $productId <= 0) {
                http_response_code(400);
                $actionError = 'A valid product ID is required.';
            } else {
                $productCheck = catalogSetupLoadRows(
                    'products?id=eq.' . (int) $productId . '&select=id,sku&limit=1',
                    $accessToken
                );
                $productRow = $productCheck['rows'][0] ?? null;
                if (!$productCheck['ok'] || !is_array($productRow) ||
                    stripos((string) ($productRow['sku'] ?? ''), 'KRA-DEMO-') === 0) {
                    http_response_code(400);
                    $actionError = 'Demo or unverified products cannot be activated.';
                } elseif ($isActive) {
                    $stockCheck = catalogSetupLoadRows(
                        'product_variants?product_id=eq.' . (int) $productId
                            . '&stock_quantity=gt.0&select=id&limit=1',
                        $accessToken
                    );
                    if (!$stockCheck['ok'] || $stockCheck['rows'] === []) {
                        http_response_code(400);
                        $actionError = 'A product can only be activated after at least one variant has positive stock.';
                    }
                }

                if ($actionError === '') {
                    try {
                        $response = supabaseRequest(
                            'PATCH',
                            'products?id=eq.' . (int) $productId . '&select=id',
                            ['is_active' => $isActive],
                            $accessToken,
                            15
                        );
                        $status = (int) ($response['status'] ?? 0);
                        $rows = $response['data'] ?? null;
                        if ($status >= 200 && $status < 300 && is_array($rows) && $rows !== []) {
                            header('Location: catalog-setup.php?updated=1', true, 303);
                            exit;
                        }
                        http_response_code($status >= 400 ? $status : 502);
                        $actionError = 'The product status could not be confirmed.';
                    } catch (RuntimeException $exception) {
                        http_response_code(502);
                        $actionError = 'The product status could not be saved.';
                    }
                }
            }
        } else {
            http_response_code(400);
            $actionError = 'Unsupported catalog setup action.';
        }
    }
}

if (($_GET['created'] ?? '') === 'product') {
    $actionMessage = 'Product created as inactive. Add a real size/color variant and record its opening stock before activation.';
} elseif (($_GET['created'] ?? '') === 'variant') {
    $actionMessage = 'Variant saved. Verify its stock record before activating the product.';
} elseif (($_GET['updated'] ?? '') === '1') {
    $actionMessage = 'Product status updated.';
}

$categoryLoad = catalogSetupLoadRows(
    'categories?is_active=eq.true&select=id,name&order=name.asc&limit=250',
    $accessToken
);
$productLoad = catalogSetupLoadRows(
    'products?select=id,sku,name,brand,price,is_active&order=name.asc&limit=1000',
    $accessToken
);
$variantLoad = catalogSetupLoadRows(
    'product_variants?select=id,product_id,stock_quantity&limit=5000',
    $accessToken
);

$categories = $categoryLoad['rows'];
$products = array_values(array_filter($productLoad['rows'], static function ($row): bool {
    return is_array($row) && stripos((string) ($row['sku'] ?? ''), 'KRA-DEMO-') !== 0;
}));
$variants = $variantLoad['rows'];
$stockByProduct = [];
foreach ($variants as $variant) {
    if (!is_array($variant)) {
        continue;
    }
    $productId = (string) ($variant['product_id'] ?? '');
    $stock = (int) ($variant['stock_quantity'] ?? 0);
    if ($productId !== '' && $stock > 0) {
        $stockByProduct[$productId] = ($stockByProduct[$productId] ?? 0) + $stock;
    }
}

renderManagementHeader('Catalog Setup', 'catalog-setup');

?>
<section class="dashboard-intro" aria-labelledby="catalog-setup-heading">
    <div>
        <span class="management-section-kicker">LIVE CATALOG</span>
        <h2 id="catalog-setup-heading">Catalog setup</h2>
        <p>Create real products and variants. Storefront activation requires recorded stock.</p>
    </div>
</section>

<div class="data-notice" role="note">
    <span class="data-notice-mark" aria-hidden="true">i</span>
    <p>
        Demo SKUs are blocked from live sales and stock changes. Enter only
        verified products, real retail prices, actual size/color options, and
        physically confirmed opening quantities.
    </p>
</div>

<?php if ($actionMessage !== ''): ?>
    <p class="shopping-message shopping-message-success" role="status"><?= escapeOutput($actionMessage) ?></p>
<?php endif; ?>
<?php if ($actionError !== ''): ?>
    <p class="management-error" role="alert"><?= escapeOutput($actionError) ?></p>
<?php endif; ?>
<?php if (!$categoryLoad['ok'] || !$productLoad['ok'] || !$variantLoad['ok']): ?>
    <p class="management-error" role="alert">Catalog setup records could not be verified from Supabase.</p>
<?php else: ?>

<section class="management-panel">
    <h3>Create a real product</h3>
    <?php if ($categories === []): ?>
        <p class="account-notice">
            No active real categories are available. The existing categories are
            fictional demo records and remain inactive. An admin or manager must
            <a href="category-setup.php">create and activate a real category</a>
            before adding products.
        </p>
    <?php endif; ?>
    <form class="management-filter-form" method="POST" action="catalog-setup.php">
        <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
        <input type="hidden" name="action" value="create_product">
        <label>SKU (not a demo SKU)<input name="sku" maxlength="50" required></label>
        <label>Product name<input name="name" maxlength="150" required></label>
        <label>Brand<input name="brand" maxlength="100"></label>
        <label>Category
            <select name="category_id" required>
                <option value="">Choose a category</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= (int) $category['id'] ?>"><?= escapeOutput((string) $category['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Retail price (PHP)<input name="price" type="number" min="0.01" step="0.01" required></label>
        <label>Image URL<input name="image_url" type="url" maxlength="2000" placeholder="Optional HTTPS image address"></label>
        <label>Description<textarea name="description" maxlength="5000" rows="3"></textarea></label>
        <button class="management-filter-submit" type="submit" <?= $categories === [] ? "disabled" : "" ?>>Create inactive product</button>
    </form>
    <p class="account-notice">New products start inactive. The product will not appear in the storefront until a stock-bearing variant is added and the product is activated.</p>
</section>

<section class="management-panel">
    <h3>Add size/color variant and opening stock</h3>
    <form class="management-filter-form" method="POST" action="catalog-setup.php">
        <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
        <input type="hidden" name="action" value="create_variant">
        <label>Product
            <select name="product_id" required>
                <option value="">Choose a real product</option>
                <?php foreach ($products as $product): ?>
                    <option value="<?= (int) $product['id'] ?>">
                        <?= escapeOutput((string) $product['sku']) ?> — <?= escapeOutput((string) $product['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Size<input name="size" maxlength="30" placeholder="e.g. 39, 40, 41" required></label>
        <label>Color<input name="color" maxlength="50" required></label>
        <label>Physically counted opening quantity<input name="opening_stock" type="number" min="0" max="100000" step="1" value="0" required></label>
        <label>Reorder level<input name="reorder_level" type="number" min="0" max="100000" step="1" value="5" required></label>
        <label>Stock reference (required for positive quantity)<input name="reference_number" maxlength="100" placeholder="e.g. Stock count sheet or receiving reference"></label>
        <label>Notes<input name="notes" maxlength="1000" placeholder="Optional receiving or count notes"></label>
        <button class="management-filter-submit" type="submit">Add variant and record stock</button>
    </form>
    <p class="account-notice">Positive opening stock is recorded through the existing inventory adjustment RPC, including its audit trail. A demo product is rejected by the database.</p>
</section>

<section class="management-panel">
    <h3>Real product activation</h3>
    <?php if ($products === []): ?>
        <p class="account-notice">No non-demo product records have been created yet.</p>
    <?php else: ?>
        <div class="management-table-wrap">
            <table class="management-table">
                <thead><tr><th>Product</th><th>SKU</th><th>Price</th><th>Available stock</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach ($products as $product): ?>
                    <?php $stock = $stockByProduct[(string) $product['id']] ?? 0; ?>
                    <tr>
                        <th scope="row"><?= escapeOutput((string) $product['name']) ?></th>
                        <td><?= escapeOutput((string) $product['sku']) ?></td>
                        <td>₱<?= number_format((float) $product['price'], 2) ?></td>
                        <td><?= (int) $stock ?></td>
                        <td><?= ($product['is_active'] ?? false) ? 'Active' : 'Inactive' ?></td>
                        <td>
                            <form method="POST" action="catalog-setup.php">
                                <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
                                <input type="hidden" name="action" value="set_product_status">
                                <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                                <input type="hidden" name="is_active" value="<?= ($product['is_active'] ?? false) ? '0' : '1' ?>">
                                <button class="btn btn-secondary" type="submit"
                                    <?= !($product['is_active'] ?? false) && $stock <= 0 ? 'disabled' : '' ?>>
                                    <?= ($product['is_active'] ?? false) ? 'Deactivate' : 'Activate' ?>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php renderManagementFooter(); ?>
