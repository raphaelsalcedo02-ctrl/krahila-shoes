<?php

require_once __DIR__ . '/supabase_client.php';

function krahilaRoleNames(): array
{
    return ['admin', 'manager', 'sales', 'inventory', 'customer'];
}

function normalizeKrahilaRole($role): ?string
{
    if (!is_string($role)) {
        return null;
    }

    $normalized = strtolower(trim($role));

    return in_array($normalized, krahilaRoleNames(), true)
        ? $normalized
        : null;
}

function fetchSupabaseProfileRole(
    string $userId,
    string $accessToken
): ?string {
    if ($userId === '' || $accessToken === '') {
        return null;
    }

    $endpoint = 'profiles?id=eq.' . rawurlencode($userId)
        . '&select=role&limit=1';

    try {
        $result = supabaseRequest('GET', $endpoint, null, $accessToken, 10);
    } catch (RuntimeException $exception) {
        error_log('KRAHILA profile role lookup failed.');
        return null;
    }

    $status = (int) ($result['status'] ?? 0);

    if ($status < 200 || $status >= 300) {
        error_log('KRAHILA profile role lookup returned HTTP ' . $status . '.');
        return null;
    }

    $profiles = $result['data'] ?? null;
    $role = is_array($profiles) && isset($profiles[0]) && is_array($profiles[0])
        ? ($profiles[0]['role'] ?? null)
        : null;

    return normalizeKrahilaRole($role);
}

function supabaseAuthRequest(
    string $endpoint,
    ?array $payload = null,
    ?string $accessToken = null,
    int $timeout = 30
): array {
    $config = require __DIR__ . '/../config/database.php';
    $url = rtrim($config['url'], '/') . '/' . ltrim($endpoint, '/');

    $headers = [
        'apikey: ' . $config['publishable_key'],
        'Content-Type: application/json'
    ];

    if ($accessToken !== null && $accessToken !== '') {
        $headers[] = 'Authorization: Bearer ' . $accessToken;
    }

    $curl = curl_init($url);

    if ($curl === false) {
        throw new RuntimeException('Unable to initialize Supabase request.');
    }

    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => $timeout
    ];

    if ($payload !== null) {
        $encodedPayload = json_encode($payload);

        if ($encodedPayload === false) {
            curl_close($curl);
            throw new RuntimeException('Unable to encode Supabase request.');
        }

        $options[CURLOPT_POSTFIELDS] = $encodedPayload;
    }

    if (!curl_setopt_array($curl, $options)) {
        curl_close($curl);
        throw new RuntimeException(
            'Unable to configure Supabase authentication request.'
        );
    }

    $response = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);

    if ($response === false) {
        curl_close($curl);
        throw new RuntimeException('Supabase authentication request failed.');
    }

    curl_close($curl);

    return [
        'status' => $status,
        'data' => json_decode($response, true)
    ];
}

function registerUser(
    string $email,
    string $password,
    string $fullName
): array {
    return supabaseAuthRequest('/auth/v1/signup', [
        'email' => $email,
        'password' => $password,
        'data' => [
            'full_name' => $fullName
        ]
    ]);
}

function loginUser(
    string $email,
    string $password
): array {
    return supabaseAuthRequest('/auth/v1/token?grant_type=password', [
        'email' => $email,
        'password' => $password
    ]);
}

function refreshSupabaseSession(string $refreshToken): array
{
    return supabaseAuthRequest(
        '/auth/v1/token?grant_type=refresh_token',
        ['refresh_token' => $refreshToken],
        null,
        10
    );
}

function revokeSupabaseSession(string $accessToken): array
{
    return supabaseAuthRequest(
        '/auth/v1/logout',
        null,
        $accessToken,
        10
    );
}
