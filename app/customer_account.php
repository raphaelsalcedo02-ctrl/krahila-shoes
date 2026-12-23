<?php

require_once __DIR__ . '/supabase_client.php';

function getCustomerAccountId(array $user): ?string
{
    $userId = $user['id'] ?? null;

    return is_string($userId) &&
        preg_match(
            '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i',
            $userId
        )
        ? $userId
        : null;
}

function getCustomerAccountProfile(string $userId, array $user): array
{
    $profiles = $_SESSION['customer_account_profiles'] ?? [];
    $storedProfile = is_array($profiles)
        ? ($profiles[$userId] ?? [])
        : [];
    $storedProfile = is_array($storedProfile) ? $storedProfile : [];
    $authName = $user['full_name'] ?? '';

    return [
        'full_name' => is_string($storedProfile['full_name'] ?? null)
            ? $storedProfile['full_name']
            : (is_string($authName) ? $authName : ''),
        'phone' => is_string($storedProfile['phone'] ?? null)
            ? $storedProfile['phone']
            : '',
        'avatar_url' => is_string($storedProfile['avatar_url'] ?? null)
            ? $storedProfile['avatar_url']
            : ''
    ];
}

function saveCustomerAccountProfile(
    string $userId,
    string $fullName,
    string $phone,
    string $avatarUrl = ''
): void {
    if (!isset($_SESSION['customer_account_profiles']) ||
        !is_array($_SESSION['customer_account_profiles'])) {
        $_SESSION['customer_account_profiles'] = [];
    }

    $_SESSION['customer_account_profiles'][$userId] = [
        'full_name' => $fullName,
        'phone' => $phone,
        'avatar_url' => $avatarUrl
    ];
}

function clearCustomerAccountProfile(string $userId): void
{
    if (isset($_SESSION['customer_account_profiles']) &&
        is_array($_SESSION['customer_account_profiles'])) {
        unset($_SESSION['customer_account_profiles'][$userId]);
    }
}

function getSupabaseCustomerProfileRecord(
    array $response,
    string $userId
): ?array {
    $rows = $response['data'] ?? null;

    if (!is_array($rows) || !isset($rows[0]) || !is_array($rows[0])) {
        return null;
    }

    $record = $rows[0];
    $recordId = $record['id'] ?? null;
    $fullName = $record['full_name'] ?? null;
    $phone = $record['phone'] ?? null;
    $avatarUrl = $record['avatar_url'] ?? null;

    if (
        !is_string($recordId) ||
        !hash_equals($userId, $recordId) ||
        !is_string($fullName) ||
        ($phone !== null && !is_string($phone)) ||
        ($avatarUrl !== null && !is_string($avatarUrl))
    ) {
        return null;
    }

    return [
        'full_name' => $fullName,
        'phone' => $phone ?? '',
        'avatar_url' => $avatarUrl ?? ''
    ];
}

function loadCustomerProfileFromSupabase(
    string $userId,
    string $accessToken
): array {
    if ($userId === '' || $accessToken === '') {
        return ['ok' => false];
    }

    $endpoint = 'profiles?id=eq.' . rawurlencode($userId)
        . '&select=*&limit=1';

    try {
        $response = supabaseRequest(
            'GET',
            $endpoint,
            null,
            $accessToken,
            10
        );
    } catch (RuntimeException $exception) {
        error_log('KRAHILA customer profile read failed.');
        return ['ok' => false];
    }

    $status = (int) ($response['status'] ?? 0);

    if ($status < 200 || $status >= 300) {
        error_log('KRAHILA customer profile read returned HTTP ' . $status . '.');
        return ['ok' => false];
    }

    $profile = getSupabaseCustomerProfileRecord($response, $userId);

    if ($profile === null) {
        error_log('KRAHILA customer profile read returned no matching profile.');
        return ['ok' => false];
    }

    return [
        'ok' => true,
        'profile' => $profile,
        'avatars' => array_key_exists('avatar_url', $response['data'][0])
    ];
}

function updateCustomerProfileInSupabase(
    string $userId,
    string $accessToken,
    string $fullName,
    string $phone,
    string $avatarUrl = '',
    bool $avatars = false
): array {
    if ($userId === '' || $accessToken === '') {
        return ['ok' => false, 'safe_fallback' => false];
    }

    $endpoint = 'profiles?id=eq.' . rawurlencode($userId)
        . '&select=id,full_name,phone' . ($avatars ? ',avatar_url' : '');

    try {
        $response = supabaseRequest(
            'PATCH',
            $endpoint,
            [
                'full_name' => $fullName,
                'phone' => $phone !== '' ? $phone : null
            ] + ($avatars ? ['avatar_url' => $avatarUrl !== '' ? $avatarUrl : null] : []),
            $accessToken,
            10
        );
    } catch (RuntimeException $exception) {
        error_log('KRAHILA customer profile update failed.');
        return ['ok' => false, 'safe_fallback' => false];
    }

    $status = (int) ($response['status'] ?? 0);

    if ($status < 200 || $status >= 300) {
        error_log('KRAHILA customer profile update returned HTTP ' . $status . '.');
        return [
            'ok' => false,
            'safe_fallback' => $status >= 400 && $status < 500
        ];
    }

    $profile = getSupabaseCustomerProfileRecord($response, $userId);

    if ($profile === null) {
        error_log('KRAHILA customer profile update returned no matching profile.');
        return ['ok' => false, 'safe_fallback' => false];
    }

    return ['ok' => true, 'profile' => $profile];
}

function customerAddressSelectFields(): string
{
    return 'id,user_id,full_name,phone,street_address,apartment,barangay,'
        . 'city_or_municipality,province,postal_code,is_default,created_at';
}

function isValidCustomerAddressId($addressId): bool
{
    if (!is_string($addressId) && !is_int($addressId)) {
        return false;
    }

    $value = (string) $addressId;

    return strlen($value) <= 128 &&
        preg_match('/^[A-Za-z0-9._~-]+$/', $value) === 1;
}

function parseCustomerAddressDefault($value): ?bool
{
    if (is_bool($value)) {
        return $value;
    }

    if ($value === 1 || $value === '1' || $value === 'true' || $value === 't') {
        return true;
    }

    if (
        $value === null ||
        $value === 0 ||
        $value === '0' ||
        $value === 'false' ||
        $value === 'f'
    ) {
        return false;
    }

    return null;
}

function getSupabaseCustomerAddressRecord(
    array $record,
    string $userId
): ?array {
    $id = $record['id'] ?? null;
    $recordUserId = $record['user_id'] ?? null;
    $isDefault = parseCustomerAddressDefault($record['is_default'] ?? null);

    if (
        !isValidCustomerAddressId($id) ||
        !is_string($recordUserId) ||
        !hash_equals($userId, $recordUserId) ||
        $isDefault === null
    ) {
        return null;
    }

    $requiredFields = [
        'full_name',
        'phone',
        'street_address',
        'city_or_municipality',
        'province',
        'postal_code'
    ];

    foreach ($requiredFields as $field) {
        if (!is_string($record[$field] ?? null)) {
            return null;
        }
    }

    foreach (['apartment', 'barangay'] as $field) {
        if (($record[$field] ?? null) !== null &&
            !is_string($record[$field])) {
            return null;
        }
    }

    return [
        'id' => (string) $id,
        'user_id' => $recordUserId,
        'full_name' => $record['full_name'],
        'phone' => $record['phone'],
        'street_address' => $record['street_address'],
        'apartment' => $record['apartment'] ?? '',
        'barangay' => $record['barangay'] ?? '',
        'city_or_municipality' => $record['city_or_municipality'],
        'province' => $record['province'],
        'postal_code' => $record['postal_code'],
        'is_default' => $isDefault,
        'created_at' => is_string($record['created_at'] ?? null)
            ? $record['created_at']
            : '',
        'storage' => 'supabase'
    ];
}

function loadCustomerAddressesFromSupabase(
    string $userId,
    string $accessToken
): array {
    if ($userId === '' || $accessToken === '') {
        return ['ok' => false];
    }

    $endpoint = 'customer_addresses?user_id=eq.' . rawurlencode($userId)
        . '&select=' . customerAddressSelectFields()
        . '&order=is_default.desc,created_at.asc';

    try {
        $response = supabaseRequest(
            'GET',
            $endpoint,
            null,
            $accessToken,
            10
        );
    } catch (RuntimeException $exception) {
        error_log('KRAHILA customer address read failed.');
        return ['ok' => false];
    }

    $status = (int) ($response['status'] ?? 0);
    $rows = $response['data'] ?? null;

    if ($status < 200 || $status >= 300 || !is_array($rows)) {
        error_log('KRAHILA customer address read returned an invalid response.');
        return ['ok' => false];
    }

    $addresses = [];

    foreach ($rows as $row) {
        if (!is_array($row)) {
            error_log('KRAHILA customer address read returned an invalid row.');
            return ['ok' => false];
        }

        $address = getSupabaseCustomerAddressRecord($row, $userId);

        if ($address === null) {
            error_log('KRAHILA customer address read returned an unverified row.');
            return ['ok' => false];
        }

        $addresses[$address['id']] = $address;
    }

    return ['ok' => true, 'addresses' => $addresses];
}

function createCustomerAddressInSupabase(
    string $userId,
    string $accessToken,
    array $address
): array {
    if ($userId === '' || $accessToken === '') {
        return ['ok' => false, 'safe_fallback' => false];
    }

    $endpoint = 'customer_addresses?select=' . customerAddressSelectFields();
    $payload = $address;
    $payload['user_id'] = $userId;
    $payload['is_default'] = false;

    try {
        $response = supabaseRequest(
            'POST',
            $endpoint,
            $payload,
            $accessToken,
            10
        );
    } catch (RuntimeException $exception) {
        error_log('KRAHILA customer address creation failed.');
        return ['ok' => false, 'safe_fallback' => false];
    }

    $status = (int) ($response['status'] ?? 0);
    $rows = $response['data'] ?? null;
    $record = is_array($rows) && isset($rows[0]) && is_array($rows[0])
        ? getSupabaseCustomerAddressRecord($rows[0], $userId)
        : null;

    if ($status < 200 || $status >= 300 || $record === null) {
        error_log('KRAHILA customer address creation returned an invalid response.');
        return [
            'ok' => false,
            'safe_fallback' => $status >= 400 && $status < 500
        ];
    }

    return ['ok' => true, 'address' => $record];
}

function customerAddressMatchesValues(
    array $address,
    array $values
): bool {
    foreach ([
        'full_name',
        'phone',
        'street_address',
        'apartment',
        'barangay',
        'city_or_municipality',
        'province',
        'postal_code'
    ] as $field) {
        if (($address[$field] ?? '') !== ($values[$field] ?? '')) {
            return false;
        }
    }

    return true;
}

function updateCustomerAddressInSupabase(
    string $userId,
    string $accessToken,
    string $addressId,
    array $address
): array {
    if (
        $userId === '' ||
        $accessToken === '' ||
        !isValidCustomerAddressId($addressId)
    ) {
        return ['ok' => false];
    }

    $endpoint = 'customer_addresses?id=eq.' . rawurlencode($addressId)
        . '&user_id=eq.' . rawurlencode($userId)
        . '&select=' . customerAddressSelectFields();

    try {
        $response = supabaseRequest(
            'PATCH',
            $endpoint,
            $address,
            $accessToken,
            10
        );
    } catch (RuntimeException $exception) {
        error_log('KRAHILA customer address update failed.');
        return ['ok' => false];
    }

    $status = (int) ($response['status'] ?? 0);
    $rows = $response['data'] ?? null;
    $record = is_array($rows) && isset($rows[0]) && is_array($rows[0])
        ? getSupabaseCustomerAddressRecord($rows[0], $userId)
        : null;

    if (
        $status < 200 ||
        $status >= 300 ||
        $record === null ||
        !hash_equals($addressId, $record['id'])
    ) {
        error_log('KRAHILA customer address update returned an invalid response.');
        return ['ok' => false];
    }

    return ['ok' => true, 'address' => $record];
}

function deleteCustomerAddressFromSupabase(
    string $userId,
    string $accessToken,
    string $addressId
): array {
    if (
        $userId === '' ||
        $accessToken === '' ||
        !isValidCustomerAddressId($addressId)
    ) {
        return ['ok' => false];
    }

    $endpoint = 'customer_addresses?id=eq.' . rawurlencode($addressId)
        . '&user_id=eq.' . rawurlencode($userId)
        . '&select=id,user_id';

    try {
        $response = supabaseRequest(
            'DELETE',
            $endpoint,
            null,
            $accessToken,
            10
        );
    } catch (RuntimeException $exception) {
        error_log('KRAHILA customer address deletion failed.');
        return ['ok' => false];
    }

    $status = (int) ($response['status'] ?? 0);
    $rows = $response['data'] ?? null;
    $record = is_array($rows) && isset($rows[0]) && is_array($rows[0])
        ? $rows[0]
        : null;

    if (
        $status < 200 ||
        $status >= 300 ||
        !is_array($record) ||
        !isValidCustomerAddressId($record['id'] ?? null) ||
        !hash_equals($addressId, (string) $record['id']) ||
        !is_string($record['user_id'] ?? null) ||
        !hash_equals($userId, $record['user_id'])
    ) {
        error_log('KRAHILA customer address deletion returned an invalid response.');
        return ['ok' => false];
    }

    return ['ok' => true];
}

function getCustomerAccountAddressCache(string $userId): array
{
    $cache = $_SESSION['customer_account_address_cache'] ?? [];
    $addresses = is_array($cache) ? ($cache[$userId] ?? []) : [];

    return is_array($addresses) ? $addresses : [];
}

function saveCustomerAccountAddressCache(
    string $userId,
    array $addresses
): void {
    if (!isset($_SESSION['customer_account_address_cache']) ||
        !is_array($_SESSION['customer_account_address_cache'])) {
        $_SESSION['customer_account_address_cache'] = [];
    }

    $_SESSION['customer_account_address_cache'][$userId] = $addresses;
}

function setCustomerAddressFlash(string $type, string $message): void
{
    $_SESSION['customer_address_flash'] = [
        'type' => $type,
        'message' => $message
    ];
}

function consumeCustomerAddressFlash(): ?array
{
    $flash = $_SESSION['customer_address_flash'] ?? null;
    unset($_SESSION['customer_address_flash']);

    if (
        !is_array($flash) ||
        !in_array($flash['type'] ?? null, ['success', 'warning'], true) ||
        !is_string($flash['message'] ?? null)
    ) {
        return null;
    }

    return $flash;
}

function getCustomerAccountAddresses(string $userId): array
{
    $addressBook = $_SESSION['customer_account_addresses'] ?? [];
    $addresses = is_array($addressBook)
        ? ($addressBook[$userId] ?? [])
        : [];

    return is_array($addresses) ? $addresses : [];
}

function saveCustomerAccountAddresses(
    string $userId,
    array $addresses
): void {
    if (!isset($_SESSION['customer_account_addresses']) ||
        !is_array($_SESSION['customer_account_addresses'])) {
        $_SESSION['customer_account_addresses'] = [];
    }

    $_SESSION['customer_account_addresses'][$userId] = $addresses;
}

function normalizeSessionCustomerAddress(
    string $id,
    array $address
): array {
    return [
        'id' => $id,
        'full_name' => is_string($address['full_name'] ?? null)
            ? $address['full_name']
            : (is_string($address['recipient_name'] ?? null)
                ? $address['recipient_name']
                : ''),
        'phone' => is_string($address['phone'] ?? null)
            ? $address['phone']
            : '',
        'street_address' => is_string($address['street_address'] ?? null)
            ? $address['street_address']
            : (is_string($address['address_line'] ?? null)
                ? $address['address_line']
                : ''),
        'apartment' => is_string($address['apartment'] ?? null)
            ? $address['apartment']
            : '',
        'barangay' => is_string($address['barangay'] ?? null)
            ? $address['barangay']
            : '',
        'city_or_municipality' => is_string(
            $address['city_or_municipality'] ?? null
        )
            ? $address['city_or_municipality']
            : (is_string($address['city'] ?? null) ? $address['city'] : ''),
        'province' => is_string($address['province'] ?? null)
            ? $address['province']
            : '',
        'postal_code' => is_string($address['postal_code'] ?? null)
            ? $address['postal_code']
            : '',
        'is_default' => false,
        'legacy_label' => is_string($address['label'] ?? null)
            ? $address['label']
            : '',
        'legacy_notes' => is_string($address['notes'] ?? null)
            ? $address['notes']
            : '',
        'storage' => 'session'
    ];
}

function validateCustomerAddress(array $input): array
{
    $fields = [
        'full_name' => 150,
        'phone' => 30,
        'street_address' => 200,
        'apartment' => 100,
        'barangay' => 100,
        'city_or_municipality' => 100,
        'province' => 100,
        'postal_code' => 12
    ];
    $values = [];
    $errors = [];

    foreach ($fields as $field => $maxLength) {
        $rawValue = $input[$field] ?? '';

        if (!is_string($rawValue)) {
            $errors[] = 'One or more address fields are invalid.';
            continue;
        }

        $value = trim($rawValue);

        $characterCount = preg_match_all('/./us', $value);

        if ($characterCount === false || $characterCount > $maxLength) {
            $errors[] = 'One or more address fields are too long or invalid.';
            continue;
        }

        $values[$field] = $value;
    }

    if ($errors !== []) {
        return ['values' => [], 'errors' => array_values(array_unique($errors))];
    }

    foreach ([
        'full_name' => 'Full name',
        'phone' => 'Phone number',
        'street_address' => 'Street address',
        'city_or_municipality' => 'City or municipality',
        'province' => 'Province or region',
        'postal_code' => 'Postal code'
    ] as $field => $label) {
        if ($values[$field] === '') {
            $errors[] = $label . ' is required.';
        }
    }

    if (
        $values['phone'] !== '' &&
        !preg_match('/^\+?[0-9][0-9 ()-]{5,28}$/', $values['phone'])
    ) {
        $errors[] = 'Enter a valid phone number.';
    }

    if (
        $values['postal_code'] !== '' &&
        !preg_match('/^[a-zA-Z0-9 -]{3,12}$/', $values['postal_code'])
    ) {
        $errors[] = 'Enter a valid postal code.';
    }

    return ['values' => $values, 'errors' => $errors];
}


function validAvatarName(string $file): bool
{
    return preg_match('/^avatar-[0-9a-f]{32}[.](jpg|png|webp)$/D', $file) === 1;
}

function avatarMime(string $bytes): ?string
{
    $info = @getimagesizefromstring($bytes);
    if (!$info || min($info[0],$info[1]) < 1 || max($info[0],$info[1]) > 4096) return null;
    return in_array($info['mime'], ['image/jpeg','image/png','image/webp'], true) ? $info['mime'] : null;
}

/** Upload a customer's optional avatar to their own Supabase Storage folder. */
function uploadCustomerAvatarToSupabase(
    string $userId,
    string $accessToken,
    array $uploadedFile
): array {
    if (
        $userId === '' || $accessToken === '' ||
        !isset($uploadedFile['error'], $uploadedFile['tmp_name'], $uploadedFile['size']) ||
        $uploadedFile['error'] !== UPLOAD_ERR_OK ||
        !is_string($uploadedFile['tmp_name']) ||
        !is_uploaded_file($uploadedFile['tmp_name']) ||
        (int) $uploadedFile['size'] < 1 || (int) $uploadedFile['size'] > 2 * 1024 * 1024
    ) {
        return ['ok' => false, 'message' => 'Choose an image under 2 MB and try again.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($uploadedFile['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];
    if (!is_string($mime) || !isset($allowed[$mime])) {
        return ['ok' => false, 'message' => 'Use a JPG, PNG, or WebP image.'];
    }

    $config = require __DIR__ . '/../config/database.php';
    $bucket = 'profile-avatars';
    $file = 'avatar-' . bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    $url = rtrim($config['url'], '/') . '/storage/v1/object/' . rawurlencode($bucket)
        . '/' . rawurlencode($userId) . '/' . $file;
    $contents = file_get_contents($uploadedFile['tmp_name']);
    if (!is_string($contents) || strlen($contents) > 2097152 || avatarMime($contents) !== $mime) {
        return ['ok' => false, 'message' => 'The selected image could not be read.'];
    }

    $curl = curl_init($url);
    if ($curl === false) {
        return ['ok' => false, 'message' => 'Image storage is temporarily unavailable.'];
    }
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => $contents,
        CURLOPT_HTTPHEADER => [
            'apikey: ' . $config['publishable_key'],
            'Authorization: Bearer ' . $accessToken,
            'Content-Type: ' . $mime,
            'x-upsert: false'
        ],
        CURLOPT_TIMEOUT => 20
    ]);
    $response = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    unset($curl);
    if (!is_string($response) || $status < 200 || $status >= 300) {
        error_log('KRAHILA avatar upload returned HTTP ' . $status . '.');
        return ['ok' => false, 'message' => 'The photo could not be saved. Check that the profile-avatars storage setup has been applied.'];
    }

    return ['ok' => true, 'url' => $file];
}


/** Remove the current avatar object after confirming it belongs to this user. */
function deleteCustomerAvatarFromSupabase(
    string $userId,
    string $accessToken,
    string $avatarUrl
): bool {
    if ($userId === '' || $accessToken === '' || $avatarUrl === '') {
        return true;
    }
    $config = require __DIR__ . '/../config/database.php';
    $bucket = 'profile-avatars';
    if (!validAvatarName($avatarUrl)) {
        return false;
    }
    $url = rtrim($config['url'], '/') . '/storage/v1/object/' . rawurlencode($bucket)
        . '/' . rawurlencode($userId) . '/' . $avatarUrl;
    $curl = curl_init($url);
    if ($curl === false) {
        return false;
    }
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => 'DELETE',
        CURLOPT_HTTPHEADER => [
            'apikey: ' . $config['publishable_key'],
            'Authorization: Bearer ' . $accessToken
        ],
        CURLOPT_TIMEOUT => 15
    ]);
    $response = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    unset($curl);
    return is_string($response) && $status >= 200 && $status < 300;
}
