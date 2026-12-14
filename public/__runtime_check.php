<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$sessionToken = (string) (getenv('SUPABASE_SESSION_STORE_TOKEN') ?: '');
$configPath = __DIR__ . '/../config/supabase.php';

echo json_encode([
    'php_version' => PHP_VERSION,
    'vercel_runtime' => getenv('VERCEL') === '1',
    'curl_extension_loaded' => function_exists('curl_init'),
    'session_store_mode' => getenv('KRAHILA_SESSION_STORE') ?: null,
    'session_store_token_configured' => preg_match('/^[a-f0-9]{64}$/D', $sessionToken) === 1,
    'supabase_config_exists' => is_file($configPath),
], JSON_PRETTY_PRINT);
