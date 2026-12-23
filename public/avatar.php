<?php
require_once __DIR__.'/../app/authorization.php';
require_once __DIR__.'/../app/customer_account.php';
requireCustomerAccess();
$user = getCurrentUser();
$id = getCustomerAccountId($user);
$token = $user['access_token'];
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
$profile = $id ? loadCustomerProfileFromSupabase($id, $token) : [];
$file = $profile['profile']['avatar_url'] ?? '';
if (!validAvatarName($file)) {
    http_response_code(404);
    exit;
}
$config = require __DIR__.'/../config/database.php';
$url = rtrim($config['url'], '/') . '/storage/v1/object/authenticated/profile-avatars/'
    . rawurlencode($id) . '/' . $file;
$curl = curl_init($url);
curl_setopt_array($curl, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 12,
    CURLOPT_HTTPHEADER => ['apikey: '.$config['publishable_key'], 'Authorization: Bearer '.$token]
]);
$bytes = curl_exec($curl);
if (curl_getinfo($curl, CURLINFO_HTTP_CODE) !== 200 || !is_string($bytes)
    || strlen($bytes) > 2097152 || !($mime = avatarMime($bytes))) {
    http_response_code(404);
    exit;
}
header('Content-Type: '.$mime);
echo $bytes;
