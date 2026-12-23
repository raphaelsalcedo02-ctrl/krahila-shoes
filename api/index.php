<?php
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ob_start();
// Keep PHP source outside the static output. Only dispatch public page names.
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($path === '/') $path = '/index.php';
if (!is_string($path) || !preg_match('~^/(management/)?[a-z]+\.php$~D', $path)
    || !is_file(__DIR__ . '/../public' . $path)) {
    http_response_code(404);
    exit;
}
if (getenv('VERCEL') === '1' && (getenv('KRAHILA_SESSION_STORE') !== 'supabase'
    || !getenv('SUPABASE_SESSION_STORE_TOKEN'))) {
    http_response_code(503);
    exit('Session service unavailable.');
}
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
$_SERVER['SCRIPT_NAME'] = $path;
require __DIR__ . '/../public' . $path;
