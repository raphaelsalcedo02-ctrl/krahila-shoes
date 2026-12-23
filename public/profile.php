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

$avatars = $profileLoad['avatars'] ?? false;
if ($profileLoad['ok']) {
    clearCustomerAccountProfile($accountId);
    $profile = $profileLoad['profile'];
} else {
    $profile = $sessionProfile;
}

$warning = $profileLoad['ok']
    ? ''
    : 'Your saved profile could not be loaded from Supabase. Showing information available in this browser session.';
$error = '';
$success = '';
$status = 200;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? null;

    if (!is_string($csrfToken) || !verifyCsrfToken($csrfToken)) {
        http_response_code(403);
        $error = 'Your request could not be verified. Refresh the page and try again.';
    } else {
        $rawName = $_POST['full_name'] ?? null;
        $rawPhone = $_POST['phone'] ?? null;

        if (!is_string($rawName) || !is_string($rawPhone)) {
            $status = 400;
            $error = 'Enter a valid name and phone number.';
        } else {
            $fullName = trim($rawName);
            $phone = trim($rawPhone);
            $nameIsValid = preg_match('/^.{1,150}$/us', $fullName) === 1 &&
                !preg_match('/[\x00-\x1F\x7F]/', $fullName);
            $phoneIsValid = $phone === '' ||
                preg_match('/^\+?[0-9][0-9 ()-]{5,28}$/', $phone) === 1;

            if (!$nameIsValid || !$phoneIsValid) {
                $status = 400;
                $error = 'Enter a name of up to 150 characters and a valid phone number.';
                $profile = [
                    'full_name' => $fullName,
                    'phone' => $phone
                ];
            } else {
                $avatarUrl = is_string($profile['avatar_url'] ?? null)
                    ? $profile['avatar_url']
                    : '';
                $oldAvatar = $avatarUrl;
                $avatarError = '';
                $remove = ($_POST['remove_avatar'] ?? '') === '1';
                $upload = ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
                if (($remove || $upload) && !$avatars) {
                    $avatarError = 'Profile photos are unavailable.';
                } elseif ($remove && $upload) {
                    $avatarError = 'Choose either a replacement or removal.';
                } elseif ($remove) {
                    $avatarUrl = '';
                } elseif ($upload) {
                    $avatarUpload = is_string($accessToken)
                        ? uploadCustomerAvatarToSupabase($accountId, $accessToken, $_FILES['avatar'])
                        : ['ok' => false, 'message' => 'Sign in again before uploading a profile photo.'];
                    if ($avatarUpload['ok']) {
                        $avatarUrl = $avatarUpload['url'];
                    } else {
                        $avatarError = $avatarUpload['message'];
                    }
                }
                $saveResult = $avatarError === '' && is_string($accessToken)
                    ? updateCustomerProfileInSupabase(
                        $accountId,
                        $accessToken,
                        $fullName,
                        $phone,
                        $avatarUrl,
                        $avatars
                    )
                    : ['ok' => false];

                if ($saveResult['ok']) {
                    clearCustomerAccountProfile($accountId);
                    $profile = $saveResult['profile'];
                    $warning = '';
                    $success = 'Your profile was updated.';
                } elseif ($avatarError !== '') {
                    $error = $avatarError;
                    $profile = ['full_name' => $fullName, 'phone' => $phone, 'avatar_url' => $avatarUrl];
                } elseif (($saveResult['safe_fallback'] ?? false) && $oldAvatar === $avatarUrl) {
                    saveCustomerAccountProfile($accountId, $fullName, $phone, $avatarUrl);
                    $profile = [
                        'full_name' => $fullName,
                        'phone' => $phone,
                        'avatar_url' => $avatarUrl
                    ];
                    $warning = 'Supabase did not save your profile. These changes are stored only in this browser session and may not be available after you sign out or the session ends.';
                } else {
                    $refresh = is_string($accessToken)
                        ? loadCustomerProfileFromSupabase($accountId, $accessToken)
                        : ['ok' => false];

                    if (
                        $refresh['ok'] &&
                        $refresh['profile']['full_name'] === $fullName &&
                        $refresh['profile']['phone'] === $phone &&
                        ($refresh['profile']['avatar_url'] ?? '') === $avatarUrl
                    ) {
                        clearCustomerAccountProfile($accountId);
                        $profile = $refresh['profile'];
                        $warning = '';
                        $success = 'Your profile details are saved to your account.';
                    } else {
                        $status = 502;
                        $profile = [
                            'full_name' => $fullName,
                            'phone' => $phone,
                            'avatar_url' => $avatarUrl
                        ];
                        $warning = 'Supabase could not confirm whether your changes were saved. No session-only copy was created; refresh your profile before retrying.';
                    }
                }
                if ($success !== '' && $oldAvatar !== '' && $oldAvatar !== $avatarUrl
                    && ($profile['avatar_url'] ?? '') === $avatarUrl
                    && !deleteCustomerAvatarFromSupabase($accountId, $accessToken, $oldAvatar)) {
                    $warning = 'Your profile was saved, but the previous private photo could not be removed.';
                }
            }
        }
    }

    if ($status !== 200) {
        http_response_code($status);
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile | KRAHILA</title>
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
        <a href="account.php">My Account</a>
        <form method="POST" action="logout.php">
            <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
            <button type="submit" class="btn btn-primary">Log Out</button>
        </form>
    </nav>
</header>

<main class="account-main">
    <section class="section account-content">
        <span class="section-kicker">KRAHILA / PROFILE</span>
        <h1>Profile details</h1>
        <p class="account-back-link"><a href="account.php">Back to your account</a></p>
        <aside class="account-notice" role="note">
            Your email comes from your authenticated sign-in and cannot be
            changed here. Profile details are loaded from your saved account
            when available.
        </aside>
        <?php if ($warning !== ''): ?>
            <p class="account-message account-message-error" role="alert">
                <?= escapeOutput($warning) ?>
            </p>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <p class="account-message account-message-error" role="alert">
                <?= escapeOutput($error) ?>
            </p>
        <?php endif; ?>
        <?php if ($success !== ''): ?>
            <p class="account-message account-message-success" role="status">
                <?= escapeOutput($success) ?>
            </p>
        <?php endif; ?>

        <form class="account-form" method="POST" action="profile.php" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
            <div class="profile-avatar-panel">
                <?php if (!empty($profile['avatar_url'])): ?>
                    <img class="profile-avatar-image" src="avatar.php" alt="Your profile picture">
                <?php else: ?>
                    <div class="profile-avatar-fallback" aria-label="Default profile avatar">
                        <?= escapeOutput(strtoupper(substr(trim($profile['full_name'] ?: ($user['email'] ?? 'K')), 0, 1))) ?>
                    </div>
                <?php endif; ?>
                <div class="profile-avatar-copy">
                    <strong>Profile picture <span class="section-kicker" style="display:inline;margin-left:6px">Optional</span></strong>
                    <?php if ($avatars): ?>
                    <p>Choose a private JPG, PNG or WebP up to 2 MB and 4096 pixels per side.</p>
                    <input class="avatar-upload-input" type="file" name="avatar" accept="image/jpeg,image/png,image/webp">
                    <?php if (!empty($profile['avatar_url'])): ?>
                        <label class="avatar-remove-row"><input type="checkbox" name="remove_avatar" value="1"> Remove my current profile picture</label>
                    <?php endif; ?>
                    <?php else: ?>
                    <p>Photo uploads are currently unavailable.</p>
                    <?php endif; ?>
                    <small class="avatar-help">Without a photo, KRAHILA displays your initial.</small>
                </div>
            </div>
            <label class="account-form-field" for="profile-full-name">
                Full name
                <input
                    id="profile-full-name"
                    name="full_name"
                    type="text"
                    value="<?= escapeOutput($profile['full_name']) ?>"
                    maxlength="150"
                    autocomplete="name"
                    required
                >
            </label>
            <label class="account-form-field" for="profile-email">
                Email address
                <input
                    id="profile-email"
                    type="email"
                    value="<?= escapeOutput($user['email'] ?? '') ?>"
                    autocomplete="email"
                    readonly
                >
            </label>
            <label class="account-form-field" for="profile-phone">
                Phone number
                <input
                    id="profile-phone"
                    name="phone"
                    type="tel"
                    value="<?= escapeOutput($profile['phone']) ?>"
                    maxlength="30"
                    autocomplete="tel"
                    placeholder="Optional"
                >
            </label>
            <button class="btn btn-primary" type="submit">Save profile</button>
        </form>
    </section>
</main>

<footer class="site-footer">
    <p>&copy; <?= date('Y') ?> KRAHILA. All rights reserved.</p>
</footer>
</body>
</html>
