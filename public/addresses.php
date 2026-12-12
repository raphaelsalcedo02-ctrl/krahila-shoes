<?php

require_once __DIR__ . '/../app/session.php';
require_once __DIR__ . '/../app/security.php';
require_once __DIR__ . '/../app/authorization.php';
require_once __DIR__ . '/../app/customer_account.php';

requireCustomerAccess();

$user = getCurrentUser();
$accountId = is_array($user) ? getCustomerAccountId($user) : null;
$accessToken = is_array($user) ? ($user['access_token'] ?? '') : '';

if (
    !is_array($user) ||
    $accountId === null ||
    !is_string($accessToken) ||
    $accessToken === ''
) {
    http_response_code(403);
    exit('Your account information could not be verified.');
}

$sessionAddresses = getCustomerAccountAddresses($accountId);
$localAddressMap = [];

foreach ($sessionAddresses as $sessionId => $sessionAddress) {
    if (!is_array($sessionAddress)) {
        continue;
    }

    $rawSessionId = (string) $sessionId;
    $localId = strpos($rawSessionId, 'local-') === 0
        ? $rawSessionId
        : 'local-legacy-' . $rawSessionId;
    $localAddressMap[$localId] = [
        'session_id' => $rawSessionId,
        'address' => normalizeSessionCustomerAddress(
            $rawSessionId,
            $sessionAddress
        )
    ];
}

$addressLoad = loadCustomerAddressesFromSupabase($accountId, $accessToken);

if ($addressLoad['ok']) {
    $remoteAddresses = $addressLoad['addresses'];
    saveCustomerAccountAddressCache($accountId, $remoteAddresses);
} else {
    $remoteAddresses = getCustomerAccountAddressCache($accountId);
}

$readWarning = $addressLoad['ok']
    ? ''
    : 'Your saved addresses could not be refreshed from Supabase. Showing the most recently loaded addresses and any session-only entries.';
$error = '';
$status = 200;
$formValues = [
    'full_name' => '',
    'phone' => '',
    'street_address' => '',
    'apartment' => '',
    'barangay' => '',
    'city_or_municipality' => '',
    'province' => '',
    'postal_code' => ''
];
$editingId = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? null;

    if (!is_string($csrfToken) || !verifyCsrfToken($csrfToken)) {
        http_response_code(403);
        $error = 'Your request could not be verified. Refresh the page and try again.';
    } else {
        $action = $_POST['action'] ?? null;

        if (!is_string($action)) {
            $status = 400;
            $error = 'The address request is invalid.';
        } elseif ($action === 'add' || $action === 'update') {
            $validated = validateCustomerAddress($_POST);
            $formValues = $validated['values'] !== []
                ? $validated['values']
                : $formValues;

            if ($action === 'update') {
                $rawAddressId = $_POST['address_id'] ?? null;

                if (
                    !is_string($rawAddressId) ||
                    !isValidCustomerAddressId($rawAddressId)
                ) {
                    $status = 400;
                    $error = 'Choose a valid address to update.';
                } else {
                    $editingId = $rawAddressId;
                }
            }

            if ($status === 200 && $validated['errors'] !== []) {
                $status = 400;
                $error = implode(' ', $validated['errors']);
            } elseif ($status === 200 && $action === 'add') {
                $result = createCustomerAddressInSupabase(
                    $accountId,
                    $accessToken,
                    $validated['values']
                );

                if ($result['ok']) {
                    $remoteAddresses[$result['address']['id']] = $result['address'];
                    saveCustomerAccountAddressCache($accountId, $remoteAddresses);
                    setCustomerAddressFlash(
                        'success',
                        'Your address was saved to your account.'
                    );
                    header('Location: addresses.php', true, 303);
                    exit;
                }

                if ($result['safe_fallback']) {
                    $localId = 'local-' . bin2hex(random_bytes(16));
                    $sessionAddresses[$localId] = $validated['values'] + [
                        'is_default' => false,
                        'storage' => 'session'
                    ];
                    saveCustomerAccountAddresses($accountId, $sessionAddresses);
                    setCustomerAddressFlash(
                        'warning',
                        'Supabase could not save this address. It is saved only in this browser session.'
                    );
                    header('Location: addresses.php', true, 303);
                    exit;
                }

                $refresh = loadCustomerAddressesFromSupabase(
                    $accountId,
                    $accessToken
                );

                if ($refresh['ok']) {
                    $remoteAddresses = $refresh['addresses'];
                    saveCustomerAccountAddressCache($accountId, $remoteAddresses);
                    $readWarning = '';
                    foreach ($remoteAddresses as $savedAddress) {
                        if (customerAddressMatchesValues(
                            $savedAddress,
                            $validated['values']
                        )) {
                            setCustomerAddressFlash(
                                'success',
                                'Your address is saved to your account.'
                            );
                            header('Location: addresses.php', true, 303);
                            exit;
                        }
                    }
                } else {
                    $readWarning = 'Supabase could not confirm whether the address was saved. The previous address list is shown where available; review it before retrying.';
                }

                $status = 502;
                $error = 'The address save could not be confirmed. No session copy was created because the database result is uncertain.';
            } elseif ($status === 200) {
                $addressId = $editingId;

                if (strpos($addressId, 'local-') === 0) {
                    if (!isset($localAddressMap[$addressId])) {
                        $status = 404;
                        $error = 'Address not found.';
                    } else {
                        $sessionId = $localAddressMap[$addressId]['session_id'];
                        $storedAddress = $sessionAddresses[$sessionId] ?? [];
                        $updatedAddress = $validated['values'];

                        if (is_array($storedAddress)) {
                            if (isset($storedAddress['notes'])) {
                                $updatedAddress['notes'] = $storedAddress['notes'];
                            }
                            if (isset($storedAddress['label'])) {
                                $updatedAddress['label'] = $storedAddress['label'];
                            }
                        }

                        $updatedAddress['is_default'] = false;
                        $updatedAddress['storage'] = 'session';
                        $sessionAddresses[$sessionId] = $updatedAddress;
                        saveCustomerAccountAddresses($accountId, $sessionAddresses);
                        setCustomerAddressFlash(
                            'warning',
                            'This address was updated only in this browser session.'
                        );
                        header('Location: addresses.php', true, 303);
                        exit;
                    }
                } elseif (strpos($addressId, 'db-') === 0) {
                    $databaseId = substr($addressId, 3);

                    if (!isValidCustomerAddressId($databaseId)) {
                        $status = 400;
                        $error = 'Choose a valid address to update.';
                    } else {
                        $result = updateCustomerAddressInSupabase(
                            $accountId,
                            $accessToken,
                            $databaseId,
                            $validated['values']
                        );

                        if ($result['ok']) {
                            $remoteAddresses[$databaseId] = $result['address'];
                            saveCustomerAccountAddressCache(
                                $accountId,
                                $remoteAddresses
                            );
                            setCustomerAddressFlash(
                                'success',
                                'Your address was updated in your account.'
                            );
                            header('Location: addresses.php', true, 303);
                            exit;
                        }

                        $refresh = loadCustomerAddressesFromSupabase(
                            $accountId,
                            $accessToken
                        );

                        if ($refresh['ok']) {
                            $remoteAddresses = $refresh['addresses'];
                            saveCustomerAccountAddressCache(
                                $accountId,
                                $remoteAddresses
                            );
                            $readWarning = '';
                            if (isset($remoteAddresses[$databaseId])) {
                                $formValues = $remoteAddresses[$databaseId];
                            }
                        } else {
                            $readWarning = 'The update result could not be confirmed. Showing the most recently loaded address data where available.';
                        }

                        $status = 502;
                        $error = 'The address update could not be confirmed. Review the refreshed address before retrying.';
                    }
                } else {
                    $status = 400;
                    $error = 'Choose a valid address to update.';
                }
            }
        } elseif ($action === 'delete') {
            $rawAddressId = $_POST['address_id'] ?? null;

            if (
                !is_string($rawAddressId) ||
                !isValidCustomerAddressId($rawAddressId)
            ) {
                $status = 400;
                $error = 'Choose a valid address to delete.';
            } elseif (strpos($rawAddressId, 'local-') === 0) {
                if (!isset($localAddressMap[$rawAddressId])) {
                    $status = 404;
                    $error = 'Address not found.';
                } else {
                    $sessionId = $localAddressMap[$rawAddressId]['session_id'];
                    unset($sessionAddresses[$sessionId]);
                    saveCustomerAccountAddresses($accountId, $sessionAddresses);
                    setCustomerAddressFlash(
                        'warning',
                        'The address was removed from this browser session only.'
                    );
                    header('Location: addresses.php', true, 303);
                    exit;
                }
            } elseif (strpos($rawAddressId, 'db-') === 0) {
                $databaseId = substr($rawAddressId, 3);

                if (!isValidCustomerAddressId($databaseId)) {
                    $status = 400;
                    $error = 'Choose a valid address to delete.';
                } else {
                    $result = deleteCustomerAddressFromSupabase(
                        $accountId,
                        $accessToken,
                        $databaseId
                    );

                    if ($result['ok']) {
                        unset($remoteAddresses[$databaseId]);
                        saveCustomerAccountAddressCache(
                            $accountId,
                            $remoteAddresses
                        );
                        setCustomerAddressFlash(
                            'success',
                            'Your address was deleted from your account.'
                        );
                        header('Location: addresses.php', true, 303);
                        exit;
                    }

                    $refresh = loadCustomerAddressesFromSupabase(
                        $accountId,
                        $accessToken
                    );

                    if ($refresh['ok']) {
                        $remoteAddresses = $refresh['addresses'];
                        saveCustomerAccountAddressCache(
                            $accountId,
                            $remoteAddresses
                        );
                        $readWarning = '';
                    } else {
                        $readWarning = 'The deletion result could not be confirmed. Showing the most recently loaded address data where available.';
                    }

                    $status = 502;
                    $error = 'The address deletion could not be confirmed. Review the refreshed address list before retrying.';
                }
            } else {
                $status = 400;
                $error = 'Choose a valid address to delete.';
            }
        } elseif ($action === 'set_default') {
            $status = 409;
            $error = 'Changing the default address is unavailable until the database can guarantee a single default address safely.';
        } else {
            $status = 400;
            $error = 'The address request is invalid.';
        }
    }

    if ($status !== 200) {
        http_response_code($status);
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $requestedEditId = $_GET['edit'] ?? null;

    if ($requestedEditId !== null) {
        if (!is_string($requestedEditId)) {
            http_response_code(404);
            $error = 'Address not found.';
        } elseif (strpos($requestedEditId, 'local-') === 0) {
            if (!isset($localAddressMap[$requestedEditId])) {
                http_response_code(404);
                $error = 'Address not found.';
            } else {
                $editingId = $requestedEditId;
                $formValues = $localAddressMap[$requestedEditId]['address'];
            }
        } elseif (strpos($requestedEditId, 'db-') === 0) {
            $databaseId = substr($requestedEditId, 3);

            if (isset($remoteAddresses[$databaseId])) {
                $editingId = $requestedEditId;
                $formValues = $remoteAddresses[$databaseId];
            } else {
                http_response_code(404);
                $error = 'Address not found.';
            }
        } else {
            http_response_code(404);
            $error = 'Address not found.';
        }
    }
}

$flashMessage = consumeCustomerAddressFlash();
$displayAddresses = [];

foreach ($remoteAddresses as $address) {
    if (is_array($address)) {
        $address['id'] = 'db-' . $address['id'];
        $displayAddresses[] = $address;
    }
}

foreach ($localAddressMap as $localId => $entry) {
    $address = $entry['address'];
    $address['id'] = $localId;
    $displayAddresses[] = $address;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Addresses | KRAHILA</title>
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
        <span class="section-kicker">KRAHILA / ADDRESSES</span>
        <h1>Your addresses</h1>
        <p class="account-back-link"><a href="account.php">Back to your account</a></p>
        <aside class="account-notice" role="note">
            Addresses are saved to your account when Supabase is available.
            If it cannot save an address, the session-only copy is clearly marked.
            Changing the default address is temporarily unavailable.
        </aside>
        <?php if ($readWarning !== ''): ?>
            <p class="account-message account-message-error" role="alert">
                <?= escapeOutput($readWarning) ?>
            </p>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <p class="account-message account-message-error" role="alert">
                <?= escapeOutput($error) ?>
            </p>
        <?php endif; ?>
        <?php if ($flashMessage !== null): ?>
            <p class="account-message account-message-<?= escapeOutput($flashMessage['type']) ?>" role="<?= $flashMessage['type'] === 'success' ? 'status' : 'alert' ?>">
                <?= escapeOutput($flashMessage['message']) ?>
            </p>
        <?php endif; ?>

        <div class="address-list">
            <?php foreach ($displayAddresses as $address): ?>
                <?php
                $isSessionAddress = ($address['storage'] ?? '') === 'session';
                $addressId = (string) ($address['id'] ?? '');
                ?>
                <article class="address-card">
                    <div class="address-card-heading">
                        <div>
                            <?php if (!empty($address['is_default'])): ?>
                                <span class="section-kicker">DEFAULT DELIVERY ADDRESS</span>
                            <?php elseif (!empty($address['legacy_label'])): ?>
                                <span class="section-kicker"><?= escapeOutput($address['legacy_label']) ?></span>
                            <?php else: ?>
                                <span class="section-kicker">DELIVERY ADDRESS</span>
                            <?php endif; ?>
                            <h2><?= escapeOutput($address['full_name'] ?? '') ?></h2>
                            <span class="address-storage-tag">
                                <?= $isSessionAddress ? 'This session only' : 'Saved to your account' ?>
                            </span>
                        </div>
                        <div class="address-actions">
                            <a class="text-link" href="addresses.php?edit=<?= rawurlencode($addressId) ?>">Edit</a>
                            <form method="POST" action="addresses.php">
                                <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="address_id" value="<?= escapeOutput($addressId) ?>">
                                <button class="remove-link" type="submit">Delete</button>
                            </form>
                        </div>
                    </div>
                    <p><?= escapeOutput($address['phone'] ?? '') ?></p>
                    <p><?= escapeOutput($address['street_address'] ?? '') ?></p>
                    <?php if (!empty($address['apartment'])): ?>
                        <p><?= escapeOutput($address['apartment']) ?></p>
                    <?php endif; ?>
                    <?php if (!empty($address['barangay'])): ?>
                        <p><?= escapeOutput($address['barangay']) ?></p>
                    <?php endif; ?>
                    <p>
                        <?= escapeOutput($address['city_or_municipality'] ?? '') ?>,
                        <?= escapeOutput($address['province'] ?? '') ?>
                        <?= escapeOutput($address['postal_code'] ?? '') ?>
                    </p>
                    <?php if (!empty($address['legacy_notes'])): ?>
                        <p class="address-notes"><?= escapeOutput($address['legacy_notes']) ?></p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
            <?php if ($displayAddresses === [] && $addressLoad['ok']): ?>
                <div class="shopping-empty">
                    <h2>No saved addresses</h2>
                    <p>Add an address below to save it to your account.</p>
                </div>
            <?php elseif ($displayAddresses === []): ?>
                <div class="shopping-empty">
                    <h2>Addresses could not be loaded</h2>
                    <p>Try again when your account service is available.</p>
                </div>
            <?php endif; ?>
        </div>

        <section class="address-form-panel" aria-labelledby="address-form-heading">
            <h2 id="address-form-heading">
                <?= $editingId !== '' ? 'Edit address' : 'Add an address' ?>
            </h2>
            <form class="account-form account-form-grid" method="POST" action="addresses.php">
                <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
                <input type="hidden" name="action" value="<?= $editingId !== '' ? 'update' : 'add' ?>">
                <?php if ($editingId !== ''): ?>
                    <input type="hidden" name="address_id" value="<?= escapeOutput($editingId) ?>">
                <?php endif; ?>
                <label class="account-form-field" for="address-full-name">
                    Full name
                    <input id="address-full-name" name="full_name" type="text" maxlength="150" value="<?= escapeOutput($formValues['full_name'] ?? '') ?>" required autocomplete="name">
                </label>
                <label class="account-form-field" for="address-phone">
                    Phone number
                    <input id="address-phone" name="phone" type="tel" maxlength="30" value="<?= escapeOutput($formValues['phone'] ?? '') ?>" required autocomplete="tel">
                </label>
                <label class="account-form-field account-form-field-wide" for="address-street">
                    Street address
                    <input id="address-street" name="street_address" type="text" maxlength="200" value="<?= escapeOutput($formValues['street_address'] ?? '') ?>" required autocomplete="address-line1">
                </label>
                <label class="account-form-field account-form-field-wide" for="address-apartment">
                    Apartment, suite, unit (optional)
                    <input id="address-apartment" name="apartment" type="text" maxlength="100" value="<?= escapeOutput($formValues['apartment'] ?? '') ?>" autocomplete="address-line2">
                </label>
                <label class="account-form-field" for="address-barangay">
                    Barangay (optional)
                    <input id="address-barangay" name="barangay" type="text" maxlength="100" value="<?= escapeOutput($formValues['barangay'] ?? '') ?>">
                </label>
                <label class="account-form-field" for="address-city">
                    City or municipality
                    <input id="address-city" name="city_or_municipality" type="text" maxlength="100" value="<?= escapeOutput($formValues['city_or_municipality'] ?? '') ?>" required autocomplete="address-level2">
                </label>
                <label class="account-form-field" for="address-province">
                    Province
                    <input id="address-province" name="province" type="text" maxlength="100" value="<?= escapeOutput($formValues['province'] ?? '') ?>" required autocomplete="address-level1">
                </label>
                <label class="account-form-field" for="address-postal-code">
                    Postal code
                    <input id="address-postal-code" name="postal_code" type="text" maxlength="12" value="<?= escapeOutput($formValues['postal_code'] ?? '') ?>" required autocomplete="postal-code">
                </label>
                <div class="account-form-actions account-form-field-wide">
                    <button class="btn btn-primary" type="submit">
                        <?= $editingId !== '' ? 'Save changes' : 'Save address' ?>
                    </button>
                    <?php if ($editingId !== ''): ?>
                        <a class="text-link" href="addresses.php">Cancel editing</a>
                    <?php endif; ?>
                </div>
            </form>
        </section>
    </section>
</main>

<footer class="site-footer">
    <p>&copy; <?= date('Y') ?> KRAHILA. All rights reserved.</p>
</footer>
</body>
</html>
