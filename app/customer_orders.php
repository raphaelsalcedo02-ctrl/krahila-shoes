<?php

require_once __DIR__ . '/supabase_client.php';

function normalizePositiveBigintId($value): ?string
{
    $id = is_int($value)
        ? (string) $value
        : (is_string($value) ? $value : '');

    if (
        !preg_match('/^[1-9][0-9]{0,18}$/', $id) ||
        (strlen($id) === 19 && strcmp($id, '9223372036854775807') > 0)
    ) {
        return null;
    }

    return $id;
}

function normalizeActiveShippingMethod(array $record): ?array
{
    $id = normalizePositiveBigintId($record['id'] ?? null);
    $name = $record['method_name'] ?? null;
    $rawFee = $record['shipping_fee'] ?? null;
    $estimatedDays = $record['estimated_days'] ?? null;
    $isActive = $record['is_active'] ?? null;

    if (
        $id === null ||
        !is_string($name) ||
        trim($name) === '' ||
        $isActive !== true ||
        (!is_int($rawFee) && !is_float($rawFee) && !is_string($rawFee)) ||
        !is_numeric($rawFee) ||
        !is_finite((float) $rawFee) ||
        (float) $rawFee < 0 ||
        ($estimatedDays !== null && !is_string($estimatedDays))
    ) {
        return null;
    }

    return [
        'id' => $id,
        'method_name' => trim($name),
        'shipping_fee' => (string) $rawFee,
        'estimated_days' => is_string($estimatedDays)
            ? trim($estimatedDays)
            : null
    ];
}

function normalizeCustomerOrderRecord(array $record): ?array
{
    $id = normalizePositiveBigintId($record['id'] ?? null);
    $saleNumber = $record['sale_number'] ?? null;
    $saleDate = $record['sale_date'] ?? null;
    $subtotal = $record['subtotal'] ?? null;
    $totalAmount = $record['total_amount'] ?? null;
    $saleStatus = $record['sale_status'] ?? null;
    $paymentStatus = $record['payment_status'] ?? null;
    $shippingMethodName = $record['shipping_method_name_snapshot'] ?? null;
    $shippingMethodFee = $record['shipping_method_fee'] ?? null;
    $shippingZoneName = $record['shipping_zone_name_snapshot'] ?? null;
    $shippingZoneFee = $record['shipping_zone_fee'] ?? null;
    $shippingTotal = $record['shipping_total'] ?? null;
    $saleItems = $record['sale_items'] ?? null;

    foreach ([$subtotal, $totalAmount] as $amount) {
        if (
            (!is_int($amount) && !is_float($amount) && !is_string($amount)) ||
            !is_numeric($amount) ||
            !is_finite((float) $amount) ||
            (float) $amount < 0
        ) {
            return null;
        }

        foreach (
            [$shippingMethodFee, $shippingZoneFee, $shippingTotal]
            as $shippingAmount
        ) {
            if (
                $shippingAmount !== null &&
                (
                    (!is_int($shippingAmount) &&
                        !is_float($shippingAmount) &&
                        !is_string($shippingAmount)) ||
                    !is_numeric($shippingAmount) ||
                    !is_finite((float) $shippingAmount) ||
                    (float) $shippingAmount < 0
                )
            ) {
                return null;
            }
        }
    }

    if (
        $id === null ||
        !is_string($saleNumber) ||
        trim($saleNumber) === '' ||
        !is_string($saleDate) ||
        trim($saleDate) === '' ||
        !is_string($saleStatus) ||
        trim($saleStatus) === '' ||
        !is_string($paymentStatus) ||
        trim($paymentStatus) === ''
    ) {
        return null;
    }

    if (
        ($shippingMethodName !== null && !is_string($shippingMethodName)) ||
        ($shippingZoneName !== null && !is_string($shippingZoneName)) ||
        !is_array($saleItems)
    ) {
        return null;
    }

    $normalizedItems = [];

    foreach ($saleItems as $saleItem) {
        if (!is_array($saleItem)) {
            return null;
        }

        $itemId = normalizePositiveBigintId($saleItem['id'] ?? null);
        $quantity = $saleItem['quantity'] ?? null;
        $unitPrice = $saleItem['unit_price'] ?? null;
        $lineTotal = $saleItem['line_total'] ?? null;
        $productName = $saleItem['product_name_snapshot'] ?? null;
        $size = $saleItem['size_snapshot'] ?? null;
        $color = $saleItem['color_snapshot'] ?? null;

        if (
            $itemId === null ||
            !is_int($quantity) ||
            $quantity <= 0 ||
            $quantity > 99 ||
            (!is_int($unitPrice) &&
                !is_float($unitPrice) &&
                !is_string($unitPrice)) ||
            !is_numeric($unitPrice) ||
            (float) $unitPrice < 0 ||
            (!is_int($lineTotal) &&
                !is_float($lineTotal) &&
                !is_string($lineTotal)) ||
            !is_numeric($lineTotal) ||
            (float) $lineTotal < 0 ||
            !is_string($productName) ||
            trim($productName) === '' ||
            ($size !== null && !is_string($size)) ||
            ($color !== null && !is_string($color))
        ) {
            return null;
        }

        $normalizedItems[] = [
            'id' => $itemId,
            'product_name' => trim($productName),
            'size' => is_string($size) ? trim($size) : null,
            'color' => is_string($color) ? trim($color) : null,
            'quantity' => $quantity,
            'unit_price' => (string) $unitPrice,
            'line_total' => (string) $lineTotal
        ];
    }

    return [
        'id' => $id,
        'sale_number' => trim($saleNumber),
        'sale_date' => $saleDate,
        'subtotal' => (string) $subtotal,
        'total_amount' => (string) $totalAmount,
        'sale_status' => trim($saleStatus),
        'payment_status' => trim($paymentStatus),
        'shipping_method_name' => is_string($shippingMethodName)
            ? trim($shippingMethodName)
            : null,
        'shipping_method_fee' => $shippingMethodFee !== null
            ? (string) $shippingMethodFee
            : null,
        'shipping_zone_name' => is_string($shippingZoneName)
            ? trim($shippingZoneName)
            : null,
        'shipping_zone_fee' => $shippingZoneFee !== null
            ? (string) $shippingZoneFee
            : null,
        'shipping_total' => $shippingTotal !== null
            ? (string) $shippingTotal
            : null,
        'items' => $normalizedItems
    ];
}

function loadActiveShippingMethodsFromSupabase(string $accessToken): array
{
    if ($accessToken === '') {
        return ['ok' => false, 'methods' => []];
    }

    $endpoint = 'shipping_methods?is_active=eq.true'
        . '&select=id,method_name,shipping_fee,estimated_days,is_active'
        . '&order=method_name.asc';

    try {
        $response = supabaseRequest(
            'GET',
            $endpoint,
            null,
            $accessToken,
            10
        );
    } catch (RuntimeException $exception) {
        error_log('KRAHILA shipping-method read failed.');
        return ['ok' => false, 'methods' => []];
    }

    $status = (int) ($response['status'] ?? 0);
    $rows = $response['data'] ?? null;

    if ($status < 200 || $status >= 300 || !is_array($rows)) {
        error_log('KRAHILA shipping-method read returned an invalid response.');
        return ['ok' => false, 'methods' => []];
    }

    $methods = [];

    foreach ($rows as $row) {
        if (!is_array($row)) {
            error_log('KRAHILA shipping-method read returned an invalid row.');
            return ['ok' => false, 'methods' => []];
        }

        $method = normalizeActiveShippingMethod($row);

        if ($method === null || isset($methods[$method['id']])) {
            error_log('KRAHILA shipping-method read returned invalid data.');
            return ['ok' => false, 'methods' => []];
        }

        $methods[$method['id']] = $method;
    }

    return ['ok' => true, 'methods' => $methods];
}

function loadCustomerOrdersFromSupabase(string $accessToken): array
{
    if ($accessToken === '') {
        return ['ok' => false, 'orders' => []];
    }

    $endpoint = 'sales?select=id,sale_number,sale_date,subtotal,total_amount,'
        . 'sale_status,payment_status,shipping_method_name_snapshot,'
        . 'shipping_method_fee,shipping_zone_name_snapshot,'
        . 'shipping_zone_fee,shipping_total,'
        . 'sale_items(id,quantity,unit_price,line_total,'
        . 'product_name_snapshot,size_snapshot,color_snapshot)'
        . '&order=sale_date.desc&limit=50';

    try {
        $response = supabaseRequest(
            'GET',
            $endpoint,
            null,
            $accessToken,
            10
        );
    } catch (RuntimeException $exception) {
        error_log('KRAHILA customer order-history read failed.');
        return ['ok' => false, 'orders' => []];
    }

    $status = (int) ($response['status'] ?? 0);
    $rows = $response['data'] ?? null;

    if ($status < 200 || $status >= 300 || !is_array($rows)) {
        error_log(
            'KRAHILA customer order-history read returned HTTP '
            . $status
            . '.'
        );
        return ['ok' => false, 'orders' => []];
    }

    $orders = [];

    foreach ($rows as $row) {
        if (!is_array($row)) {
            error_log('KRAHILA order-history read returned an invalid row.');
            return ['ok' => false, 'orders' => []];
        }

        $order = normalizeCustomerOrderRecord($row);

        if ($order === null || isset($orders[$order['id']])) {
            error_log('KRAHILA order-history read returned invalid data.');
            return ['ok' => false, 'orders' => []];
        }

        $orders[$order['id']] = $order;
    }

    return ['ok' => true, 'orders' => array_values($orders)];
}

function generateCustomerOrderIdempotencyKey(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

    $hex = bin2hex($bytes);

    return substr($hex, 0, 8) . '-'
        . substr($hex, 8, 4) . '-'
        . substr($hex, 12, 4) . '-'
        . substr($hex, 16, 4) . '-'
        . substr($hex, 20, 12);
}

function buildVerifiedRpcCartItems(array $cartItems): array
{
    $itemsByVariant = [];

    foreach ($cartItems as $cartItem) {
        if (!is_array($cartItem)) {
            return ['ok' => false, 'items' => [], 'message' => 'The cart contains an invalid item.'];
        }

        $variantId = $cartItem['variant_id'] ?? null;
        $quantity = $cartItem['quantity'] ?? null;

        if (
            (!is_int($variantId) && !is_string($variantId)) ||
            !normalizePositiveBigintId($variantId)
        ) {
            return [
                'ok' => false,
                'items' => [],
                'message' => 'The cart contains items that are not verified Supabase product variants.'
            ];
        }

        if (
            (!is_int($quantity) && !is_string($quantity)) ||
            !preg_match('/^[1-9][0-9]*$/', (string) $quantity)
        ) {
            return ['ok' => false, 'items' => [], 'message' => 'The cart contains an invalid quantity.'];
        }

        $normalizedVariantId = normalizePositiveBigintId($variantId);
        $normalizedQuantity = (int) $quantity;

        if ($normalizedQuantity > 99) {
            return ['ok' => false, 'items' => [], 'message' => 'An item quantity exceeds the allowed maximum.'];
        }

        $itemsByVariant[$normalizedVariantId] =
            ($itemsByVariant[$normalizedVariantId] ?? 0) + $normalizedQuantity;

        if ($itemsByVariant[$normalizedVariantId] > 99) {
            return ['ok' => false, 'items' => [], 'message' => 'An item quantity exceeds the allowed maximum.'];
        }
    }

    if ($itemsByVariant === []) {
        return ['ok' => false, 'items' => [], 'message' => 'The cart is empty.'];
    }

    ksort($itemsByVariant, SORT_NUMERIC);
    $items = [];

    foreach ($itemsByVariant as $variantId => $quantity) {
        $items[] = [
            'variant_id' => (int) $variantId,
            'quantity' => $quantity
        ];
    }

    return ['ok' => true, 'items' => $items, 'message' => ''];
}

function callCreateCustomerOrderRpc(
    string $accessToken,
    string $idempotencyKey,
    string $addressId,
    int $shippingMethodId,
    array $items
): array {
    if (
        $accessToken === '' ||
        !preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $idempotencyKey
        ) ||
        $shippingMethodId <= 0 ||
        $items === []
    ) {
        return ['ok' => false, 'status' => 400, 'message' => 'The checkout request is invalid.'];
    }

    try {
        $response = supabaseRequest(
            'POST',
            'rpc/create_customer_order',
            [
                'p_idempotency_key' => $idempotencyKey,
                'p_saved_address_id' => $addressId,
                'p_shipping_method_id' => $shippingMethodId,
                'p_items' => $items
            ],
            $accessToken,
            30
        );
    } catch (RuntimeException $exception) {
        error_log('KRAHILA create-customer-order RPC request failed.');
        return [
            'ok' => false,
            'status' => 502,
            'message' => 'The order service could not be reached. Your cart was kept.'
        ];
    }

    $status = (int) ($response['status'] ?? 0);
    $data = $response['data'] ?? null;

    if ($status < 200 || $status >= 300) {
        $message = is_array($data)
            ? ($data['message'] ?? $data['error_description'] ?? $data['hint'] ?? null)
            : null;

        if (!is_string($message) || trim($message) === '') {
            $message = 'Supabase could not create the order. Your cart was kept.';
        }

        error_log('KRAHILA create-customer-order RPC returned HTTP ' . $status . '.');

        return [
            'ok' => false,
            'status' => $status,
            'message' => trim($message)
        ];
    }

    $result = is_array($data) && isset($data[0]) && is_array($data[0])
        ? $data[0]
        : $data;

    if (
        !is_array($result) ||
        !normalizePositiveBigintId($result['sale_id'] ?? null) ||
        !is_string($result['sale_number'] ?? null) ||
        trim($result['sale_number']) === '' ||
        ($result['sale_status'] ?? null) !== 'pending' ||
        ($result['payment_status'] ?? null) !== 'pending'
    ) {
        error_log('KRAHILA create-customer-order RPC returned an invalid confirmation.');
        return [
            'ok' => false,
            'status' => 502,
            'message' => 'Supabase did not confirm a valid pending order. Your cart was kept.'
        ];
    }

    return [
        'ok' => true,
        'status' => $status,
        'order' => $result
    ];
}


function normalizeActiveShippingZone(array $record): ?array
{
    $id = normalizePositiveBigintId($record['id'] ?? null);
    $name = $record['zone_name'] ?? null;
    $province = $record['province'] ?? null;
    $city = $record['city_or_municipality'] ?? null;
    $fee = $record['shipping_fee'] ?? null;
    $active = $record['is_active'] ?? null;

    if (
        $id === null ||
        !is_string($name) || trim($name) === '' ||
        ($province !== null && !is_string($province)) ||
        ($city !== null && !is_string($city)) ||
        (!is_string($province) || trim($province) === '') &&
            (!is_string($city) || trim($city) === '') ||
        (!is_int($fee) && !is_float($fee) && !is_string($fee)) ||
        !is_numeric($fee) || !is_finite((float) $fee) || (float) $fee < 0 ||
        $active !== true
    ) {
        return null;
    }

    return [
        'id' => $id,
        'zone_name' => trim($name),
        'province' => is_string($province) && trim($province) !== '' ? trim($province) : null,
        'city_or_municipality' => is_string($city) && trim($city) !== '' ? trim($city) : null,
        'shipping_fee' => (string) $fee
    ];
}

function loadActiveShippingZonesFromSupabase(string $accessToken): array
{
    if ($accessToken === '') {
        return ['ok' => false, 'zones' => []];
    }

    try {
        $response = supabaseRequest(
            'GET',
            'shipping_zones?is_active=eq.true'
                . '&select=id,zone_name,province,city_or_municipality,shipping_fee,is_active'
                . '&order=zone_name.asc',
            null,
            $accessToken,
            10
        );
    } catch (RuntimeException $exception) {
        error_log('KRAHILA shipping-zone read failed.');
        return ['ok' => false, 'zones' => []];
    }

    $status = (int) ($response['status'] ?? 0);
    $rows = $response['data'] ?? null;
    if ($status < 200 || $status >= 300 || !is_array($rows)) {
        error_log('KRAHILA shipping-zone read returned an invalid response.');
        return ['ok' => false, 'zones' => []];
    }

    $zones = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            return ['ok' => false, 'zones' => []];
        }
        $zone = normalizeActiveShippingZone($row);
        if ($zone === null || isset($zones[$zone['id']])) {
            error_log('KRAHILA shipping-zone read returned invalid data.');
            return ['ok' => false, 'zones' => []];
        }
        $zones[$zone['id']] = $zone;
    }
    return ['ok' => true, 'zones' => $zones];
}

function findActiveShippingZoneForAddress(array $zones, array $address): ?array
{
    $province = is_string($address['province'] ?? null)
        ? mb_strtolower(trim($address['province']))
        : '';
    $city = is_string($address['city_or_municipality'] ?? null)
        ? mb_strtolower(trim($address['city_or_municipality']))
        : '';

    if ($province === '' && $city === '') {
        return null;
    }

    $matches = [];
    foreach ($zones as $zone) {
        if (!is_array($zone)) {
            continue;
        }
        $zoneProvince = is_string($zone['province'] ?? null)
            ? mb_strtolower(trim($zone['province']))
            : '';
        $zoneCity = is_string($zone['city_or_municipality'] ?? null)
            ? mb_strtolower(trim($zone['city_or_municipality']))
            : '';

        $provinceMatch = $province !== '' && $zoneProvince !== '' && $province === $zoneProvince;
        $cityMatch = $city !== '' && $zoneCity !== '' && $city === $zoneCity;
        if (!$provinceMatch && !$cityMatch) {
            continue;
        }

        // Keep the same priority as create_customer_order: exact city + province,
        // then province-wide coverage, then city-only coverage.
        $priority = $provinceMatch && $cityMatch ? 1 : ($provinceMatch ? 2 : 3);
        $matches[] = ['priority' => $priority, 'zone' => $zone];
    }

    if ($matches === []) {
        return null;
    }

    usort($matches, static function (array $a, array $b): int {
        $priority = $a['priority'] <=> $b['priority'];
        if ($priority !== 0) {
            return $priority;
        }
        return (int) $a['zone']['id'] <=> (int) $b['zone']['id'];
    });

    return $matches[0]['zone'];
}
