<?php

require_once __DIR__ . '/../../app/authorization.php';
requireManagementAccess(['admin', 'manager']);
require_once __DIR__ . '/../../app/management_layout.php';
require_once __DIR__ . '/../../app/supabase_client.php';
require_once __DIR__ . '/../../app/security.php';

$user = getCurrentUser();
$accessToken = is_array($user) ? ($user['access_token'] ?? null) : null;
if (!is_string($accessToken) || $accessToken === '') {
    http_response_code(403);
    exit('Your authenticated session could not be verified.');
}

$actionMessage = '';
$actionError = '';
$methodRows = [];
$zoneRows = [];

function fulfillmentLoadRows(string $table, string $select, string $accessToken): array
{
    try {
        $response = supabaseRequest(
            'GET',
            $table . '?select=' . rawurlencode($select) . '&order=id.asc&limit=500',
            null,
            $accessToken,
            15
        );
    } catch (RuntimeException $exception) {
        return ['ok' => false, 'rows' => []];
    }
    $rows = $response['data'] ?? null;
    $status = (int) ($response['status'] ?? 0);
    if ($status < 200 || $status >= 300 || !is_array($rows)) {
        return ['ok' => false, 'rows' => []];
    }
    return ['ok' => true, 'rows' => $rows];
}

function fulfillmentValidFee($value): ?string
{
    if ((!is_string($value) && !is_int($value) && !is_float($value)) ||
        !is_numeric($value) || !is_finite((float) $value) || (float) $value < 0 ||
        (float) $value > 10000000) {
        return null;
    }
    return number_format((float) $value, 2, '.', '');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? null;
    if (!is_string($csrfToken) || !verifyCsrfToken($csrfToken)) {
        http_response_code(403);
        $actionError = 'Invalid security token. Refresh and try again.';
    } else {
        $action = $_POST['action'] ?? '';
        $idRaw = $_POST['record_id'] ?? '';
        $recordId = filter_var($idRaw, FILTER_VALIDATE_INT);
        if (in_array($action, ['update_method', 'update_zone', 'set_method_status', 'set_zone_status'], true) &&
            ($recordId === false || $recordId <= 0)) {
            http_response_code(400);
            $actionError = 'A valid fulfillment record ID is required.';
        } else {
            $payload = null;
            $endpoint = '';
            $method = 'POST';

            if ($action === 'create_method' || $action === 'update_method') {
                $name = is_string($_POST['method_name'] ?? null) ? trim($_POST['method_name']) : '';
                $description = is_string($_POST['description'] ?? null) ? trim($_POST['description']) : '';
                $estimatedDays = is_string($_POST['estimated_days'] ?? null) ? trim($_POST['estimated_days']) : '';
                $fee = fulfillmentValidFee($_POST['shipping_fee'] ?? null);
                $isActive = ($_POST['is_active'] ?? '0') === '1';

                if ($name === '' || strlen($name) > 100 || strlen($description) > 2000 ||
                    strlen($estimatedDays) > 100 || $fee === null) {
                    http_response_code(400);
                    $actionError = 'Enter a method name, valid nonnegative fee, and valid delivery estimate.';
                } else {
                    $payload = [
                        'method_name' => $name,
                        'description' => $description !== '' ? $description : null,
                        'shipping_fee' => $fee,
                        'estimated_days' => $estimatedDays !== '' ? $estimatedDays : null,
                        'is_active' => $isActive
                    ];
                    $endpoint = $action === 'create_method'
                        ? 'shipping_methods?select=id'
                        : 'shipping_methods?id=eq.' . (int) $recordId . '&select=id';
                    $method = $action === 'create_method' ? 'POST' : 'PATCH';
                }
            } elseif ($action === 'create_zone' || $action === 'update_zone') {
                $name = is_string($_POST['zone_name'] ?? null) ? trim($_POST['zone_name']) : '';
                $province = is_string($_POST['province'] ?? null) ? trim($_POST['province']) : '';
                $city = is_string($_POST['city_or_municipality'] ?? null)
                    ? trim($_POST['city_or_municipality'])
                    : '';
                $fee = fulfillmentValidFee($_POST['shipping_fee'] ?? null);
                $isActive = ($_POST['is_active'] ?? '0') === '1';

                if ($name === '' || strlen($name) > 100 ||
                    strlen($province) > 100 || strlen($city) > 100 ||
                    ($province === '' && $city === '') || $fee === null) {
                    http_response_code(400);
                    $actionError = 'Enter a zone name, at least one province or city/municipality, and a valid nonnegative fee.';
                } else {
                    $payload = [
                        'zone_name' => $name,
                        'province' => $province !== '' ? $province : null,
                        'city_or_municipality' => $city !== '' ? $city : null,
                        'shipping_fee' => $fee,
                        'is_active' => $isActive
                    ];
                    $endpoint = $action === 'create_zone'
                        ? 'shipping_zones?select=id'
                        : 'shipping_zones?id=eq.' . (int) $recordId . '&select=id';
                    $method = $action === 'create_zone' ? 'POST' : 'PATCH';
                }
            } elseif ($action === 'set_method_status' || $action === 'set_zone_status') {
                $isActive = ($_POST['is_active'] ?? '0') === '1';
                $table = $action === 'set_method_status' ? 'shipping_methods' : 'shipping_zones';
                $endpoint = $table . '?id=eq.' . (int) $recordId . '&select=id';
                $method = 'PATCH';
                $payload = ['is_active' => $isActive];
            } else {
                http_response_code(400);
                $actionError = 'Unsupported fulfillment action.';
            }

            if ($actionError === '' && is_array($payload)) {
                try {
                    $response = supabaseRequest($method, $endpoint, $payload, $accessToken, 15);
                    $status = (int) ($response['status'] ?? 0);
                    $rows = $response['data'] ?? null;
                    if ($status >= 200 && $status < 300 && is_array($rows) &&
                        $rows !== [] && is_array($rows[0]) && isset($rows[0]['id'])) {
                        header('Location: fulfillment.php?updated=1', true, 303);
                        exit;
                    }
                    http_response_code($status >= 400 ? $status : 502);
                    $actionError = 'The fulfillment record could not be confirmed by Supabase.';
                } catch (RuntimeException $exception) {
                    http_response_code(502);
                    $actionError = 'Supabase could not save the fulfillment record.';
                }
            }
        }
    }
}

if (($_GET['updated'] ?? '') === '1') {
    $actionMessage = 'Fulfillment settings saved.';
}

$methodsLoad = fulfillmentLoadRows(
    'shipping_methods',
    'id,method_name,description,shipping_fee,estimated_days,is_active',
    $accessToken
);
$zonesLoad = fulfillmentLoadRows(
    'shipping_zones',
    'id,zone_name,province,city_or_municipality,shipping_fee,is_active',
    $accessToken
);
if (!$methodsLoad['ok'] || !$zonesLoad['ok']) {
    http_response_code(503);
}
$methodRows = $methodsLoad['rows'];
$zoneRows = $zonesLoad['rows'];

renderManagementHeader('Fulfillment Setup', 'fulfillment');

?>
<section class="dashboard-intro" aria-labelledby="fulfillment-heading">
    <div>
        <span class="management-section-kicker">STORE CONFIGURATION</span>
        <h2 id="fulfillment-heading">Fulfillment setup</h2>
        <p>Configure the real shipping methods, fees, and delivery coverage used by customer checkout.</p>
    </div>
</section>

<div class="data-notice" role="note">
    <span class="data-notice-mark" aria-hidden="true">i</span>
    <p>
        Enter only delivery services and rates the store actually offers.
        A method by itself is not enough: a matching active delivery zone is
        also required before the database accepts a customer order.
    </p>
</div>

<?php if ($actionMessage !== ''): ?>
    <p class="shopping-message shopping-message-success" role="status"><?= escapeOutput($actionMessage) ?></p>
<?php endif; ?>
<?php if ($actionError !== ''): ?>
    <p class="management-error" role="alert"><?= escapeOutput($actionError) ?></p>
<?php endif; ?>
<?php if (!$methodsLoad['ok'] || !$zonesLoad['ok']): ?>
    <p class="management-error" role="alert">Shipping records could not be loaded from Supabase.</p>
<?php else: ?>

<section class="management-panel">
    <h3>Add shipping method</h3>
    <form class="management-filter-form" method="POST" action="fulfillment.php">
        <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
        <input type="hidden" name="action" value="create_method">
        <label>Method name<input name="method_name" maxlength="100" placeholder="Your actual courier or delivery service" required></label>
        <label>Description<input name="description" maxlength="2000"></label>
        <label>Shipping fee (PHP)<input name="shipping_fee" type="number" min="0" max="10000000" step="0.01" required></label>
        <label>Estimated delivery<input name="estimated_days" maxlength="100" placeholder="e.g. 2–4 business days"></label>
        <label>Status
            <select name="is_active"><option value="0" selected>Inactive until verified</option><option value="1">Active</option></select>
        </label>
        <button class="management-filter-submit" type="submit">Add shipping method</button>
    </form>

    <h3>Existing shipping methods</h3>
    <?php if ($methodRows === []): ?>
        <p class="account-notice">No shipping methods have been configured.</p>
    <?php else: ?>
        <div class="management-table-wrap">
            <table class="management-table">
                <thead><tr><th>Method</th><th>Fee</th><th>Estimate</th><th>Status</th><th>Update</th></tr></thead>
                <tbody>
                <?php foreach ($methodRows as $row): ?>
                    <tr>
                        <td>
                            <strong><?= escapeOutput((string) $row['method_name']) ?></strong>
                            <details><summary>Edit details</summary>
                                <form class="management-filter-form" method="POST" action="fulfillment.php">
                                    <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
                                    <input type="hidden" name="action" value="update_method">
                                    <input type="hidden" name="record_id" value="<?= (int) $row['id'] ?>">
                                    <label>Method name<input name="method_name" maxlength="100" value="<?= escapeOutput((string) $row['method_name']) ?>" required></label>
                                    <label>Description<input name="description" maxlength="2000" value="<?= escapeOutput((string) ($row['description'] ?? '')) ?>"></label>
                                    <label>Shipping fee (PHP)<input name="shipping_fee" type="number" min="0" step="0.01" value="<?= escapeOutput((string) $row['shipping_fee']) ?>" required></label>
                                    <label>Estimated delivery<input name="estimated_days" maxlength="100" value="<?= escapeOutput((string) ($row['estimated_days'] ?? '')) ?>"></label>
                                    <label>Status<select name="is_active">
                                        <option value="0" <?= !$row['is_active'] ? 'selected' : '' ?>>Inactive</option>
                                        <option value="1" <?= $row['is_active'] ? 'selected' : '' ?>>Active</option>
                                    </select></label>
                                    <button class="management-filter-submit" type="submit">Save changes</button>
                                </form>
                            </details>
                        </td>
                        <td>₱<?= number_format((float) $row['shipping_fee'], 2) ?></td>
                        <td><?= escapeOutput((string) ($row['estimated_days'] ?? 'Not specified')) ?></td>
                        <td><?= $row['is_active'] ? 'Active' : 'Inactive' ?></td>
                        <td>
                            <form method="POST" action="fulfillment.php">
                                <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
                                <input type="hidden" name="action" value="set_method_status">
                                <input type="hidden" name="record_id" value="<?= (int) $row['id'] ?>">
                                <input type="hidden" name="is_active" value="<?= $row['is_active'] ? '0' : '1' ?>">
                                <button class="btn btn-secondary" type="submit"><?= $row['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="management-panel">
    <h3>Add delivery zone</h3>
    <form class="management-filter-form" method="POST" action="fulfillment.php">
        <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
        <input type="hidden" name="action" value="create_zone">
        <label>Zone name<input name="zone_name" maxlength="100" placeholder="A real service area name" required></label>
        <label>Province<input name="province" maxlength="100" placeholder="e.g. Negros Occidental"></label>
        <label>City / municipality<input name="city_or_municipality" maxlength="100" placeholder="Optional for province-wide coverage"></label>
        <label>Zone fee (PHP)<input name="shipping_fee" type="number" min="0" max="10000000" step="0.01" required></label>
        <label>Status
            <select name="is_active"><option value="0" selected>Inactive until verified</option><option value="1">Active</option></select>
        </label>
        <button class="management-filter-submit" type="submit">Add delivery zone</button>
    </form>

    <h3>Existing delivery zones</h3>
    <?php if ($zoneRows === []): ?>
        <p class="account-notice">No delivery zones have been configured.</p>
    <?php else: ?>
        <div class="management-table-wrap">
            <table class="management-table">
                <thead><tr><th>Zone</th><th>Coverage</th><th>Fee</th><th>Status</th><th>Update</th></tr></thead>
                <tbody>
                <?php foreach ($zoneRows as $row): ?>
                    <tr>
                        <td>
                            <strong><?= escapeOutput((string) $row['zone_name']) ?></strong>
                            <details><summary>Edit details</summary>
                                <form class="management-filter-form" method="POST" action="fulfillment.php">
                                    <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
                                    <input type="hidden" name="action" value="update_zone">
                                    <input type="hidden" name="record_id" value="<?= (int) $row['id'] ?>">
                                    <label>Zone name<input name="zone_name" maxlength="100" value="<?= escapeOutput((string) $row['zone_name']) ?>" required></label>
                                    <label>Province<input name="province" maxlength="100" value="<?= escapeOutput((string) ($row['province'] ?? '')) ?>"></label>
                                    <label>City / municipality<input name="city_or_municipality" maxlength="100" value="<?= escapeOutput((string) ($row['city_or_municipality'] ?? '')) ?>"></label>
                                    <label>Zone fee (PHP)<input name="shipping_fee" type="number" min="0" step="0.01" value="<?= escapeOutput((string) $row['shipping_fee']) ?>" required></label>
                                    <label>Status<select name="is_active">
                                        <option value="0" <?= !$row['is_active'] ? 'selected' : '' ?>>Inactive</option>
                                        <option value="1" <?= $row['is_active'] ? 'selected' : '' ?>>Active</option>
                                    </select></label>
                                    <button class="management-filter-submit" type="submit">Save changes</button>
                                </form>
                            </details>
                        </td>
                        <td><?= escapeOutput((string) ($row['province'] ?? '')) ?>
                            <?= ($row['province'] ?? '') !== '' && ($row['city_or_municipality'] ?? '') !== '' ? ' / ' : '' ?>
                            <?= escapeOutput((string) ($row['city_or_municipality'] ?? '')) ?>
                        </td>
                        <td>₱<?= number_format((float) $row['shipping_fee'], 2) ?></td>
                        <td><?= $row['is_active'] ? 'Active' : 'Inactive' ?></td>
                        <td>
                            <form method="POST" action="fulfillment.php">
                                <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
                                <input type="hidden" name="action" value="set_zone_status">
                                <input type="hidden" name="record_id" value="<?= (int) $row['id'] ?>">
                                <input type="hidden" name="is_active" value="<?= $row['is_active'] ? '0' : '1' ?>">
                                <button class="btn btn-secondary" type="submit"><?= $row['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php renderManagementFooter(); ?>
