<?php

require_once __DIR__ . '/supabase_client.php';

function liveCatalogPositiveId($value): ?string
{
    $id = is_int($value) ? (string) $value : (is_string($value) ? $value : '');
    if (
        !preg_match('/^[1-9][0-9]{0,18}$/', $id) ||
        (strlen($id) === 19 && strcmp($id, '9223372036854775807') > 0)
    ) {
        return null;
    }
    return $id;
}

function liveCatalogLoad(?string $accessToken = null): array
{
    try {
        $productResponse = supabaseRequest(
            'GET',
            'products?is_active=eq.true&select=id,category_id,sku,name,brand,description,price,image_url'
                . '&order=name.asc&limit=1000',
            null,
            $accessToken,
            15
        );
        $variantResponse = supabaseRequest(
            'GET',
            'product_variants?stock_quantity=gt.0&select=id,product_id,size,color,stock_quantity'
                . '&order=id.asc&limit=5000',
            null,
            $accessToken,
            15
        );
        $categoryResponse = supabaseRequest(
            'GET',
            'categories?is_active=eq.true&select=id,name&order=name.asc&limit=250',
            null,
            $accessToken,
            15
        );
    } catch (RuntimeException $exception) {
        error_log('KRAHILA live catalog read failed.');
        return ['ok' => false, 'products' => [], 'categories' => [], 'message' => 'Live product data could not be loaded.'];
    }

    foreach ([
        'products' => $productResponse,
        'variants' => $variantResponse,
        'categories' => $categoryResponse
    ] as $sourceName => $response) {
        $status = (int) ($response['status'] ?? 0);
        $dataIsArray = is_array($response['data'] ?? null);
        if ($status < 200 || $status >= 300 || !$dataIsArray) {
            error_log(
                'KRAHILA live catalog read failed for ' . $sourceName .
                ' with HTTP ' . $status .
                ' and array_response=' . ($dataIsArray ? 'yes' : 'no') . '.'
            );
            return ['ok' => false, 'products' => [], 'categories' => [], 'message' => 'Live product data could not be verified.'];
        }
    }

    $categories = [];
    foreach ($categoryResponse['data'] as $row) {
        if (!is_array($row)) {
            return ['ok' => false, 'products' => [], 'categories' => [], 'message' => 'A category record could not be verified.'];
        }
        $id = liveCatalogPositiveId($row['id'] ?? null);
        $name = $row['name'] ?? null;
        if ($id === null || !is_string($name) || trim($name) === '') {
            return ['ok' => false, 'products' => [], 'categories' => [], 'message' => 'A category record could not be verified.'];
        }
        $categories[$id] = trim($name);
    }

    $variantsByProduct = [];
    foreach ($variantResponse['data'] as $row) {
        if (!is_array($row)) {
            return ['ok' => false, 'products' => [], 'categories' => [], 'message' => 'A product variant could not be verified.'];
        }
        $id = liveCatalogPositiveId($row['id'] ?? null);
        $productId = liveCatalogPositiveId($row['product_id'] ?? null);
        $size = $row['size'] ?? null;
        $color = $row['color'] ?? null;
        $stock = $row['stock_quantity'] ?? null;
        if (
            $id === null || $productId === null ||
            ($size !== null && !is_string($size)) ||
            ($color !== null && !is_string($color)) ||
            !is_int($stock) || $stock <= 0
        ) {
            return ['ok' => false, 'products' => [], 'categories' => [], 'message' => 'A product variant could not be verified.'];
        }
        $variantsByProduct[$productId][] = [
            'id' => $id,
            'product_id' => $productId,
            'size' => is_string($size) ? trim($size) : null,
            'color' => is_string($color) ? trim($color) : null,
            'stock_quantity' => $stock
        ];
    }

    $products = [];
    foreach ($productResponse['data'] as $row) {
        if (!is_array($row)) {
            return ['ok' => false, 'products' => [], 'categories' => [], 'message' => 'A product record could not be verified.'];
        }
        $id = liveCatalogPositiveId($row['id'] ?? null);
        $categoryId = liveCatalogPositiveId($row['category_id'] ?? null);
        $sku = $row['sku'] ?? null;
        $name = $row['name'] ?? null;
        $brand = $row['brand'] ?? null;
        $description = $row['description'] ?? null;
        $price = $row['price'] ?? null;
        $imageUrl = $row['image_url'] ?? null;
        $variants = $id !== null ? ($variantsByProduct[$id] ?? []) : [];

        // Demo SKUs are never sold through the live cart, even if accidentally activated.
        if ($id === null || $categoryId === null || !isset($categories[$categoryId]) ||
            !is_string($sku) || trim($sku) === '' || stripos($sku, 'KRA-DEMO-') === 0 ||
            !is_string($name) || trim($name) === '' ||
            ($brand !== null && !is_string($brand)) ||
            ($description !== null && !is_string($description)) ||
            (!is_int($price) && !is_float($price) && !is_string($price)) ||
            !is_numeric($price) || !is_finite((float) $price) || (float) $price < 0 ||
            ($imageUrl !== null && !is_string($imageUrl))) {
            continue;
        }
        if ($variants === []) {
            continue;
        }

        $safeImage = null;
        if (is_string($imageUrl) && trim($imageUrl) !== '') {
            $candidate = trim($imageUrl);
            if (preg_match('#^(https://|/|assets/)#i', $candidate)) {
                $safeImage = $candidate;
            }
        }

        $products[$id] = [
            'id' => $id,
            'category_id' => $categoryId,
            'category_name' => $categories[$categoryId],
            'sku' => trim($sku),
            'name' => trim($name),
            'brand' => is_string($brand) ? trim($brand) : '',
            'description' => is_string($description) ? trim($description) : '',
            'price' => (float) $price,
            'image' => $safeImage,
            'variants' => $variants,
            'available_stock' => array_sum(array_column($variants, 'stock_quantity'))
        ];
    }

    return [
        'ok' => true,
        'products' => array_values($products),
        'categories' => $categories,
        'message' => ''
    ];
}

function liveCartState(): array
{
    $stored = $_SESSION['live_cart'] ?? [];
    if (!is_array($stored)) {
        $_SESSION['live_cart'] = [];
        return [];
    }
    $valid = [];
    foreach ($stored as $variantId => $quantity) {
        $id = liveCatalogPositiveId((string) $variantId);
        if ($id === null || !is_int($quantity) || $quantity < 1 || $quantity > 99) {
            continue;
        }
        $valid[$id] = $quantity;
    }
    $_SESSION['live_cart'] = $valid;
    return $valid;
}

function liveCartAddItem(string $variantId, $rawQuantity, ?string $accessToken = null): array
{
    $id = liveCatalogPositiveId($variantId);
    if ($id === null || (!is_string($rawQuantity) && !is_int($rawQuantity)) ||
        !preg_match('/^[1-9][0-9]*$/', (string) $rawQuantity)) {
        return ['ok' => false, 'message' => 'Choose a valid product option and quantity.'];
    }
    $quantity = (int) $rawQuantity;
    if ($quantity > 99) {
        return ['ok' => false, 'message' => 'Quantity must be between 1 and 99.'];
    }

    $catalog = liveCatalogLoad($accessToken);
    if (!$catalog['ok']) {
        return ['ok' => false, 'message' => $catalog['message']];
    }
    $variant = null;
    foreach ($catalog['products'] as $product) {
        foreach ($product['variants'] as $candidate) {
            if ($candidate['id'] === $id) {
                $variant = $candidate;
                break 2;
            }
        }
    }
    if ($variant === null) {
        return ['ok' => false, 'message' => 'That product option is no longer available.'];
    }

    $cart = liveCartState();
    $newQuantity = ($cart[$id] ?? 0) + $quantity;
    if ($newQuantity > $variant['stock_quantity'] || $newQuantity > 99) {
        return ['ok' => false, 'message' => 'The requested quantity exceeds current stock.'];
    }
    $cart[$id] = $newQuantity;
    $_SESSION['live_cart'] = $cart;
    return ['ok' => true, 'message' => 'Live product added to your cart.'];
}

function liveCartUpdateItem(string $variantId, $rawQuantity, ?string $accessToken = null): array
{
    $id = liveCatalogPositiveId($variantId);
    if ($id === null || (!is_string($rawQuantity) && !is_int($rawQuantity)) ||
        !preg_match('/^[1-9][0-9]*$/', (string) $rawQuantity)) {
        return ['ok' => false, 'message' => 'Enter a valid quantity.'];
    }
    $quantity = (int) $rawQuantity;
    if ($quantity > 99) {
        return ['ok' => false, 'message' => 'Quantity must be between 1 and 99.'];
    }

    $catalog = liveCatalogLoad($accessToken);
    if (!$catalog['ok']) {
        return ['ok' => false, 'message' => $catalog['message']];
    }
    $available = null;
    foreach ($catalog['products'] as $product) {
        foreach ($product['variants'] as $variant) {
            if ($variant['id'] === $id) {
                $available = $variant['stock_quantity'];
                break 2;
            }
        }
    }
    if ($available === null) {
        return ['ok' => false, 'message' => 'That product option is no longer in stock. Remove it from your cart.'];
    }
    if ($quantity > $available) {
        return ['ok' => false, 'message' => 'The requested quantity exceeds current stock.'];
    }

    $cart = liveCartState();
    if (!isset($cart[$id])) {
        return ['ok' => false, 'message' => 'That cart item was not found.'];
    }
    $cart[$id] = $quantity;
    $_SESSION['live_cart'] = $cart;
    return ['ok' => true, 'message' => 'Cart quantity updated.'];
}

function liveCartRemoveItem(string $variantId): array
{
    $id = liveCatalogPositiveId($variantId);
    if ($id === null) {
        return ['ok' => false, 'message' => 'That cart item is invalid.'];
    }
    $cart = liveCartState();
    if (!isset($cart[$id])) {
        return ['ok' => false, 'message' => 'That cart item was not found.'];
    }
    unset($cart[$id]);
    $_SESSION['live_cart'] = $cart;
    return ['ok' => true, 'message' => 'Item removed from your cart.'];
}

function getLiveCartItems(?string $accessToken = null): array
{
    $cart = liveCartState();
    if ($cart === []) {
        return ['ok' => true, 'items' => [], 'has_unavailable' => false, 'message' => ''];
    }
    $catalog = liveCatalogLoad($accessToken);
    if (!$catalog['ok']) {
        return ['ok' => false, 'items' => [], 'has_unavailable' => false, 'message' => $catalog['message']];
    }

    $variantIndex = [];
    foreach ($catalog['products'] as $product) {
        foreach ($product['variants'] as $variant) {
            $variantIndex[$variant['id']] = ['product' => $product, 'variant' => $variant];
        }
    }

    $items = [];
    $hasUnavailable = false;
    foreach ($cart as $variantId => $quantity) {
        if (!isset($variantIndex[$variantId])) {
            $hasUnavailable = true;
            $items[] = [
                'variant_id' => $variantId,
                'product_name' => 'Unavailable product option',
                'size' => null,
                'color' => null,
                'quantity' => $quantity,
                'unit_price' => 0,
                'subtotal' => 0,
                'stock_quantity' => 0,
                'available' => false
            ];
            continue;
        }
        $product = $variantIndex[$variantId]['product'];
        $variant = $variantIndex[$variantId]['variant'];
        $available = $quantity <= $variant['stock_quantity'];
        $hasUnavailable = $hasUnavailable || !$available;
        $items[] = [
            'variant_id' => $variantId,
            'product' => $product,
            'product_name' => $product['name'],
            'size' => $variant['size'],
            'color' => $variant['color'],
            'quantity' => $quantity,
            'unit_price' => $product['price'],
            'subtotal' => $product['price'] * $quantity,
            'stock_quantity' => $variant['stock_quantity'],
            'available' => $available
        ];
    }
    return ['ok' => true, 'items' => $items, 'has_unavailable' => $hasUnavailable, 'message' => ''];
}

function clearLiveCartAfterConfirmedOrder(): void
{
    unset($_SESSION['live_cart']);
}
