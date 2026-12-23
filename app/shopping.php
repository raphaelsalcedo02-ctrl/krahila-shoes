<?php

require_once __DIR__ . '/demo_catalog.php';

require_once __DIR__.'/presentation.php';
function demoQuantityAllowed(string $id,?string $color,?string $size,int $qty): bool {
    if (!presentationEnabled()) return true;
    $p=findDemoCatalogProduct($id);
    return $p && (schoolStock(schoolDb())[$p['sku']][$color][$size] ?? 0)>=$qty;
}

function getDemoProductOptionValues(array $product, string $optionKey): array
{
    $values = $product[$optionKey] ?? [];

    if (!is_array($values)) {
        return [];
    }

    $validValues = [];

    foreach ($values as $value) {
        if (is_string($value) && trim($value) !== '') {
            $validValues[] = trim($value);
        }
    }

    return array_values(array_unique($validValues));
}

function parseDemoCartQuantity($rawQuantity): ?int
{
    if (!is_string($rawQuantity) && !is_int($rawQuantity)) {
        return null;
    }

    $value = (string) $rawQuantity;

    if (!preg_match('/^[1-9][0-9]*$/', $value)) {
        return null;
    }

    $quantity = (int) $value;

    return $quantity <= 99 ? $quantity : null;
}

function validateDemoProductOptions(
    array $product,
    ?string $size,
    ?string $color,
    ?string &$error
): bool {
    $options = [
        'size' => [
            'key' => 'sizes',
            'value' => $size
        ],
        'color' => [
            'key' => 'colors',
            'value' => $color
        ]
    ];

    foreach ($options as $label => $option) {
        $allowedValues = getDemoProductOptionValues($product, $option['key']);
        $value = $option['value'] !== null ? trim($option['value']) : null;

        if ($value === '') {
            $value = null;
        }

        if ($allowedValues === []) {
            if ($value !== null) {
                $error = ucfirst($label) . ' selection is not defined for this product.';
                return false;
            }

            continue;
        }

        if ($value === null) {
            $error = 'Select an available ' . $label . '.';
            return false;
        }

        if (!in_array($value, $allowedValues, true)) {
            $error = 'The selected ' . $label . ' is not available for this product.';
            return false;
        }
    }

    if (isset($product['sizes_by_color']) &&
        !in_array($size, $product['sizes_by_color'][$color] ?? [], true)) {
        $error = 'Select a size listed for this color.';
        return false;
    }
    return true;
}

function demoCartLineKey(
    string $productId,
    ?string $size,
    ?string $color
): string {
    return hash(
        'sha256',
        $productId . "\0" . ($size ?? '') . "\0" . ($color ?? '')
    );
}

function getDemoCartState(): array
{
    $storedCart = $_SESSION['demo_cart'] ?? [];

    if (!is_array($storedCart)) {
        error_log('KRAHILA demo cart session data was invalid.');
        $_SESSION['demo_cart'] = [];
        return [];
    }

    $validCart = [];

    foreach ($storedCart as $lineKey => $line) {
        if (
            !is_string($lineKey) ||
            !preg_match('/^[a-f0-9]{64}$/', $lineKey) ||
            !is_array($line)
        ) {
            error_log('KRAHILA demo cart contained an invalid line.');
            continue;
        }

        $productId = $line['product_id'] ?? null;
        $rawQuantity = $line['quantity'] ?? null;
        $size = $line['size'] ?? null;
        $color = $line['color'] ?? null;

        if (
            !is_string($productId) ||
            ($size !== null && !is_string($size)) ||
            ($color !== null && !is_string($color))
        ) {
            error_log('KRAHILA demo cart contained invalid item fields.');
            continue;
        }

        $product = findDemoCatalogProduct($productId);
        $quantity = parseDemoCartQuantity($rawQuantity);
        $optionError = null;

        if (
            $product === null ||
            $quantity === null ||
            !validateDemoProductOptions($product, $size, $color, $optionError) ||
            demoCartLineKey($productId, $size, $color) !== $lineKey
        ) {
            error_log('KRAHILA demo cart contained an invalid product line.');
            continue;
        }

        $validCart[$lineKey] = [
            'product_id' => $productId,
            'size' => $size,
            'color' => $color,
            'quantity' => $quantity
        ];
    }

    $_SESSION['demo_cart'] = $validCart;

    return $validCart;
}

function addDemoCartItem(
    string $productId,
    $rawQuantity,
    ?string $size,
    ?string $color
): array {
    $product = findDemoCatalogProduct($productId);

    if ($product === null) {
        return ['ok' => false, 'message' => 'This product is no longer available.'];
    }

    $quantity = parseDemoCartQuantity($rawQuantity);

    if ($quantity === null) {
        return [
            'ok' => false,
            'message' => 'Quantity must be a whole number from 1 to 99.'
        ];
    }

    $optionError = null;

    if (!validateDemoProductOptions($product, $size, $color, $optionError)) {
        return ['ok' => false, 'message' => $optionError];
    }

    $cart = getDemoCartState();
    $lineKey = demoCartLineKey($productId, $size, $color);
    $existingQuantity = $cart[$lineKey]['quantity'] ?? 0;

    if ($existingQuantity + $quantity > 99) {
        return [
            'ok' => false,
            'message' => 'A cart item cannot exceed 99 units.'
        ];
    }

    if (!demoQuantityAllowed($productId,$color,$size,$existingQuantity+$quantity)) {
        return ['ok'=>false,'message'=>'Not enough demonstration stock for this selection.'];
    }
    $cart[$lineKey] = [
        'product_id' => $productId,
        'size' => $size,
        'color' => $color,
        'quantity' => $existingQuantity + $quantity
    ];
    $_SESSION['demo_cart'] = $cart;

    return ['ok' => true, 'message' => 'Item added to your cart.'];
}

function updateDemoCartItem(string $lineKey, $rawQuantity): array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $lineKey)) {
        return ['ok' => false, 'message' => 'That cart item is invalid.'];
    }

    $quantity = parseDemoCartQuantity($rawQuantity);

    if ($quantity === null) {
        return [
            'ok' => false,
            'message' => 'Quantity must be a whole number from 1 to 99.'
        ];
    }

    $cart = getDemoCartState();

    if (!isset($cart[$lineKey])) {
        return ['ok' => false, 'message' => 'That cart item was not found.'];
    }

    $line=$cart[$lineKey];
    if (!demoQuantityAllowed($line['product_id'],$line['color'],$line['size'],$quantity)) {
        return ['ok'=>false,'message'=>'Quantity exceeds available demonstration stock.'];
    }
    $cart[$lineKey]['quantity'] = $quantity;
    $_SESSION['demo_cart'] = $cart;

    return ['ok' => true, 'message' => 'Cart quantity updated.'];
}

function removeDemoCartItem(string $lineKey): array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $lineKey)) {
        return ['ok' => false, 'message' => 'That cart item is invalid.'];
    }

    $cart = getDemoCartState();

    if (!isset($cart[$lineKey])) {
        return ['ok' => false, 'message' => 'That cart item was not found.'];
    }

    unset($cart[$lineKey]);
    $_SESSION['demo_cart'] = $cart;

    return ['ok' => true, 'message' => 'Item removed from your cart.'];
}

function getDemoCartItems(): array
{
    $items = [];

    foreach (getDemoCartState() as $lineKey => $line) {
        $product = findDemoCatalogProduct($line['product_id']);

        if ($product === null) {
            continue;
        }

        $product['image'] = $product['color_images'][$line['color']] ?? $product['image'];
        $items[] = [
            'line_key' => $lineKey,
            'product' => $product,
            'size' => $line['size'],
            'color' => $line['color'],
            'quantity' => $line['quantity'],
            'subtotal' => $product['price'] * $line['quantity']
        ];
    }

    return $items;
}

function getDemoWishlistProducts(): array
{
    $storedWishlist = $_SESSION['demo_wishlist'] ?? [];

    if (!is_array($storedWishlist)) {
        error_log('KRAHILA demo wishlist session data was invalid.');
        $_SESSION['demo_wishlist'] = [];
        return [];
    }

    $products = [];
    $validIds = [];

    foreach ($storedWishlist as $productId) {
        if (!is_string($productId)) {
            error_log('KRAHILA demo wishlist contained an invalid product ID.');
            continue;
        }

        $product = findDemoCatalogProduct($productId);

        if ($product === null) {
            error_log('KRAHILA demo wishlist contained an unknown product.');
            continue;
        }

        if (in_array($productId, $validIds, true)) {
            continue;
        }

        $validIds[] = $productId;
        $products[] = $product;
    }

    $_SESSION['demo_wishlist'] = $validIds;

    return $products;
}

function addDemoWishlistProduct(string $productId): array
{
    $product = findDemoCatalogProduct($productId);

    if ($product === null) {
        return ['ok' => false, 'message' => 'This product is no longer available.'];
    }

    $products = getDemoWishlistProducts();
    $ids = array_column($products, 'id');

    if (!in_array($productId, $ids, true)) {
        $ids[] = $productId;
        $_SESSION['demo_wishlist'] = $ids;
    }

    return ['ok' => true, 'message' => 'Product saved to your wishlist.'];
}

function removeDemoWishlistProduct(string $productId): array
{
    if (findDemoCatalogProduct($productId) === null) {
        return ['ok' => false, 'message' => 'This product is no longer available.'];
    }

    $products = getDemoWishlistProducts();
    $ids = array_column($products, 'id');
    $_SESSION['demo_wishlist'] = array_values(
        array_filter(
            $ids,
            function (string $savedId) use ($productId): bool {
                return $savedId !== $productId;
            }
        )
    );

    return ['ok' => true, 'message' => 'Product removed from your wishlist.'];
}

function setShoppingFlashMessage(string $message): void
{
    $_SESSION['shopping_flash_message'] = $message;
}

function consumeShoppingFlashMessage(): ?string
{
    $message = $_SESSION['shopping_flash_message'] ?? null;
    unset($_SESSION['shopping_flash_message']);

    return is_string($message) ? $message : null;
}

function clearVerifiedCartAfterConfirmedOrder(): void
{
    if (isset($_SESSION['verified_cart'])) {
        unset($_SESSION['verified_cart']);
    }
}
