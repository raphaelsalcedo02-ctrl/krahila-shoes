<?php

function supabaseRequest(
    string $method,
    string $endpoint,
    ?array $data = null,
    ?string $accessToken = null,
    int $timeout = 30
): array {
    $config = require __DIR__ . '/../config/database.php';

    $url = rtrim($config['url'], '/') . '/rest/v1/' . ltrim($endpoint, '/');

    $token = $accessToken ?: $config['publishable_key'];

    $headers = [
        'apikey: ' . $config['publishable_key'],
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json',
        'Prefer: return=representation'
    ];

    $curl = curl_init($url);

    if ($curl === false) {
        throw new RuntimeException('Unable to initialize Supabase request.');
    }

    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => $timeout
    ];

    if ($data !== null) {
        $encodedData = json_encode($data);

        if ($encodedData === false) {
            curl_close($curl);
            throw new RuntimeException('Unable to encode Supabase request.');
        }

        $options[CURLOPT_POSTFIELDS] = $encodedData;
    }

    if (!curl_setopt_array($curl, $options)) {
        curl_close($curl);
        throw new RuntimeException('Unable to configure Supabase request.');
    }

    $response = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);

    if ($response === false) {
        $error = curl_error($curl);
        curl_close($curl);

        throw new RuntimeException(
            'Supabase request failed: ' . $error
        );
    }

    curl_close($curl);

    return [
        'status' => $status,
        'data' => json_decode($response, true)
    ];
}