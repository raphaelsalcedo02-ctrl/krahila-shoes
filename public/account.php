<?php

require_once __DIR__ . '/../app/session.php';
require_once __DIR__ . '/../app/security.php';
require_once __DIR__ . '/../app/authorization.php';
require_once __DIR__ . '/../app/customer_account.php';

requireCustomerAccess();

$user = getCurrentUser();
$accountId = is_array($user) ? getCustomerAccountId($user) : null;

if (!is_array($user) || $accountId === null) {
    http_response_code(403);
    exit('Your account information could not be verified.');
}

$sessionProfile = getCustomerAccountProfile($accountId, $user);
$accessToken = $user['access_token'] ?? '';
$profileLoad = is_string($accessToken)
    ? loadCustomerProfileFromSupabase($accountId, $accessToken)
    : ['ok' => false];

if ($profileLoad['ok']) {
    clearCustomerAccountProfile($accountId);
    $profile = $profileLoad['profile'];
} else {
    $profile = $sessionProfile;
}

$profileWarning = $profileLoad['ok']
    ? ''
    : 'Your saved profile could not be loaded from Supabase. Showing information available in this browser session.';

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Account | KRAHILA</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<header class="site-header">
    <a href="index.php" class="logo">KRAHILA</a>
    <nav class="main-nav" aria-label="Main navigation">
        <a href="index.php">Home</a>
        <a href="catalog.php">Products</a>
        <a href="cart.php">Cart</a>
        <a href="wishlist.php">Wishlist</a>
        <a href="account.php" aria-current="page">My Account</a>
        <form method="POST" action="logout.php">
            <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
            <button type="submit" class="btn btn-primary">Log Out</button>
        </form>
    </nav>
</header>

<main class="account-main">
    <section class="section account-content">
        <span class="section-kicker">KRAHILA / ACCOUNT</span>
        <div class="account-profile-heading">
            <?php if (!empty($profile['avatar_url'])): ?>
                <img class="profile-avatar-image" src="avatar.php" alt="Your profile picture">
            <?php else: ?>
                <div class="profile-avatar-fallback" aria-label="Default profile avatar">
                    <?= escapeOutput(strtoupper(substr(trim($profile['full_name'] ?: ($user['email'] ?? 'K')), 0, 1))) ?>
                </div>
            <?php endif; ?>
            <div><h1>Welcome<?= $profile['full_name'] !== ''
                ? ', ' . escapeOutput($profile['full_name'])
                : '' ?></h1><p class="account-email"><?= escapeOutput($user['email'] ?? '') ?></p></div>
        </div>
        <aside class="account-notice" role="note">
            Your email is from your authenticated sign-in. Profile details load
            from your saved account when available; unavailable saves fall back
            to this session. Review your delivery addresses and order history below.
        </aside>
        <?php if ($profileWarning !== ''): ?>
            <p class="account-message account-message-error" role="alert">
                <?= escapeOutput($profileWarning) ?>
            </p>
        <?php endif; ?>

        <div class="account-card-grid">
            <a class="account-card" href="profile.php">
                <span class="section-kicker">PERSONAL DETAILS</span>
                <h2>Profile</h2>
                <p>Review and update your name and phone number.</p>
            </a>
            <a class="account-card" href="addresses.php">
                <span class="section-kicker">DELIVERY DETAILS</span>
                <h2>Addresses</h2>
                <p>Manage addresses saved to your account or this session.</p>
            </a>
            <a class="account-card" href="orders.php">
                <span class="section-kicker">ORDER HISTORY</span>
                <h2>Orders</h2>
                <p>Order history is not connected yet.</p>
            </a>
            <a class="account-card" href="wishlist.php">
                <span class="section-kicker">SAVED ITEMS</span>
                <h2>Wishlist</h2>
                <p>View items saved in your current session.</p>
            </a>
            <a class="account-card" href="cart.php">
                <span class="section-kicker">SHOPPING</span>
                <h2>Cart</h2>
                <p>Review your current shopping cart.</p>
            </a>
        </div>
    </section>
</main>

<footer class="site-footer">
    <p>&copy; <?= date('Y') ?> KRAHILA. All rights reserved.</p>
</footer>
</body>
</html>
