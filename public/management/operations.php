<?php

require_once __DIR__ . '/../../app/authorization.php';
require_once __DIR__ . '/../../app/management_operations.php';
require_once __DIR__ . '/../../app/customer_orders.php';

$modules = getManagementOperationsModules();
$moduleId = $_GET['module'] ?? 'inventory';

if (!is_string($moduleId) || !isset($modules[$moduleId])) {
    http_response_code(400);
    $moduleId = 'inventory';
    $invalidModule = true;
} else {
    $invalidModule = false;
}

$module = $modules[$moduleId];
requireManagementAccess($module['allowed_roles']);
require_once __DIR__.'/../../app/presentation.php';
if (presentationEnabled() && $_SERVER['REQUEST_METHOD']==='POST') {
    http_response_code(403);
    exit('Live operations are disabled in school mode. Use School simulation.');
}

require_once __DIR__ . '/../../app/management_layout.php';

$user = getCurrentUser();
$accessToken = is_array($user) ? ($user['access_token'] ?? null) : null;
$load = is_string($accessToken)
    ? loadManagementOperationsRows(
        $module['table'],
        $module['select'],
        $accessToken
    )
    : ['ok' => false, 'rows' => [], 'status' => 403];

$actionMessage = '';
$actionError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once __DIR__ . '/../../app/security.php';
    $csrfToken = $_POST['csrf_token'] ?? null;
    if (!is_string($csrfToken) || !verifyCsrfToken($csrfToken)) {
        http_response_code(403);
        $actionError = 'Invalid security token.';
    } elseif (!is_string($accessToken)) {
        http_response_code(403);
        $actionError = 'Your authenticated session could not be verified.';
    } elseif ($moduleId === 'suppliers') {
        $action = $_POST['action'] ?? 'create';
        $validated = validateManagementSupplierInput($_POST);
        if (!$validated['ok']) {
            http_response_code(400);
            $actionError = implode(' ', $validated['errors']);
        } else {
            $supplierId = (int) ($_POST['supplier_id'] ?? 0);
            if ($action === 'update' && $supplierId <= 0) {
                http_response_code(400);
                $actionError = 'A valid supplier ID is required.';
            } else {
                $result = $action === 'update'
                    ? updateManagementSupplier($accessToken, $supplierId, $validated['payload'])
                    : createManagementSupplier($accessToken, $validated['payload']);
                if ($result['ok']) {
                    header('Location: operations.php?module=suppliers', true, 303);
                    exit;
                }
                http_response_code((int) $result['status'] >= 400 ? (int) $result['status'] : 502);
                $actionError = 'Supplier record could not be confirmed.';
            }
        }
    } elseif ($moduleId === 'inventory') {
        $variantId = filter_var($_POST['variant_id'] ?? null, FILTER_VALIDATE_INT);
        $quantityChange = filter_var($_POST['quantity_change'] ?? null, FILTER_VALIDATE_INT);
        $reference = is_string($_POST['reference_number'] ?? null) ? trim($_POST['reference_number']) : '';
        $notes = is_string($_POST['notes'] ?? null) ? trim($_POST['notes']) : '';
        if (
            $variantId === false || $variantId <= 0 ||
            $quantityChange === false || $quantityChange === 0 ||
            abs($quantityChange) > 100000 ||
            strlen($reference) > 100 || strlen($notes) > 1000
        ) {
            http_response_code(400);
            $actionError = 'Enter a valid variant, nonzero quantity, and notes.';
        } else {
            $result = adjustManagementVariantStock(
                $accessToken,
                (int) $variantId,
                (int) $quantityChange,
                $reference,
                $notes
            );
            if ($result['ok']) {
                header('Location: operations.php?module=inventory', true, 303);
                exit;
            }
            http_response_code((int) $result['status'] >= 400 ? (int) $result['status'] : 502);
            $actionError = 'Stock adjustment could not be confirmed.';
        }
    } elseif ($moduleId === 'sales' && isset($_POST['cancel_number'])) {
        requireManagementAccess(['admin', 'manager']);
        if (cancelDemoReservation($accessToken, $_POST['cancel_number'])) {
            header('Location: operations.php?module=sales', true, 303);
            exit;
        }
        $actionError = 'Cancellation could not be confirmed. Refresh sales.';
    } elseif (in_array($moduleId,['sales','payments'],true)
        && (!is_string($_POST['request_key'] ?? null)
            || !isset($_SESSION['operation_requests'][$moduleId][$_POST['request_key']]))) {
        http_response_code(409);
        $actionError = 'This form was already submitted or expired. Review the records before retrying.';
    } elseif ($moduleId === 'sales') {
        unset($_SESSION['operation_requests'][$moduleId][$_POST['request_key']]);
        $variantId = filter_var($_POST['variant_id'] ?? null, FILTER_VALIDATE_INT);
        $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT);
        $customerIdRaw = $_POST['customer_id'] ?? '';
        $customerId = $customerIdRaw === '' ? null : filter_var($customerIdRaw, FILTER_VALIDATE_INT);
        $paymentMethod = is_string($_POST['payment_method'] ?? null) ? $_POST['payment_method'] : '';
        $notes = is_string($_POST['notes'] ?? null) ? trim($_POST['notes']) : '';
        if (
            $variantId === false || $variantId <= 0 ||
            $quantity === false || $quantity <= 0 || $quantity > 99 ||
            ($customerIdRaw !== '' && ($customerId === false || $customerId <= 0)) ||
            !in_array($paymentMethod, ['cash','gcash','maya','bank_transfer','other'], true)
        ) {
            http_response_code(400);
            $actionError = 'Enter valid sale values.';
        } else {
            $result = createManagementStaffSale(
                $accessToken,
                $customerId === false ? null : $customerId,
                (int) $variantId,
                (int) $quantity,
                $paymentMethod,
                $notes
            );
            if ($result['ok']) {
                header('Location: operations.php?module=sales', true, 303);
                exit;
            }
            http_response_code((int) $result['status'] >= 400 ? (int) $result['status'] : 502);
            $actionError = 'Sale could not be confirmed.';
        }
    } elseif ($moduleId === 'returns') {
        $saleId = filter_var($_POST['sale_id'] ?? null, FILTER_VALIDATE_INT);
        $saleItemId = filter_var($_POST['sale_item_id'] ?? null, FILTER_VALIDATE_INT);
        $quantity = filter_var($_POST['quantity_returned'] ?? null, FILTER_VALIDATE_INT);
        $condition = is_string($_POST['condition'] ?? null) ? $_POST['condition'] : '';
        $reason = is_string($_POST['reason'] ?? null) ? trim($_POST['reason']) : '';
        $notes = is_string($_POST['notes'] ?? null) ? trim($_POST['notes']) : '';
        if (
            $saleId === false || $saleId <= 0 ||
            $saleItemId === false || $saleItemId <= 0 ||
            $quantity === false || $quantity <= 0 ||
            !in_array($condition, ['good','damaged','defective'], true)
        ) {
            http_response_code(400);
            $actionError = 'Enter valid return values.';
        } else {
            $result = createManagementSalesReturn(
                $accessToken,
                (int) $saleId,
                (int) $saleItemId,
                (int) $quantity,
                $condition,
                $reason,
                $notes
            );
            if ($result['ok']) {
                header('Location: operations.php?module=returns', true, 303);
                exit;
            }
            http_response_code((int) $result['status'] >= 400 ? (int) $result['status'] : 502);
            $actionError = 'Return could not be confirmed.';
        }
    } elseif ($moduleId === 'purchase-orders') {
        $purchaseOrderId = filter_var($_POST['purchase_order_id'] ?? null, FILTER_VALIDATE_INT);
        $purchaseOrderItemId = filter_var($_POST['purchase_order_item_id'] ?? null, FILTER_VALIDATE_INT);
        $quantityReceived = filter_var($_POST['quantity_received'] ?? null, FILTER_VALIDATE_INT);
        if (
            $purchaseOrderId === false || $purchaseOrderId <= 0 ||
            $purchaseOrderItemId === false || $purchaseOrderItemId <= 0 ||
            $quantityReceived === false || $quantityReceived <= 0
        ) {
            http_response_code(400);
            $actionError = 'Enter valid purchase receiving values.';
        } else {
            $result = receiveManagementPurchaseOrder(
                $accessToken,
                (int) $purchaseOrderId,
                (int) $purchaseOrderItemId,
                (int) $quantityReceived
            );
            if ($result['ok']) {
                header('Location: operations.php?module=purchase-orders', true, 303);
                exit;
            }
            http_response_code((int) $result['status'] >= 400 ? (int) $result['status'] : 502);
            $actionError = 'Purchase receipt could not be confirmed.';
        }
    } elseif ($moduleId === 'payments') {
        unset($_SESSION['operation_requests'][$moduleId][$_POST['request_key']]);
        $saleId = filter_var($_POST['sale_id'] ?? null, FILTER_VALIDATE_INT);
        $amount = is_string($_POST['amount'] ?? null) ? trim($_POST['amount']) : '';
        $reference = is_string($_POST['payment_reference'] ?? null) ? trim($_POST['payment_reference']) : '';
        $paymentMethod = is_string($_POST['payment_method'] ?? null) ? $_POST['payment_method'] : '';
        $paymentStatus = is_string($_POST['payment_status'] ?? null) ? $_POST['payment_status'] : '';
        $notes = is_string($_POST['notes'] ?? null) ? trim($_POST['notes']) : '';
        if (
            $saleId === false || $saleId <= 0 || $reference === '' ||
            !is_numeric($amount) || (float) $amount <= 0 ||
            !in_array($paymentMethod, ['cash','gcash','maya','bank_transfer','other'], true) ||
            !in_array($paymentStatus, ['pending','completed','failed','refunded'], true)
        ) {
            http_response_code(400);
            $actionError = 'Enter valid payment values.';
        } else {
            $result = recordManagementSalesPayment(
                $accessToken,
                (int) $saleId,
                $reference,
                $paymentMethod,
                $amount,
                $paymentStatus,
                $notes
            );
            if ($result['ok']) {
                header('Location: operations.php?module=payments', true, 303);
                exit;
            }
            http_response_code((int) $result['status'] >= 400 ? (int) $result['status'] : 502);
            $actionError = 'Payment record could not be confirmed.';
        }
    }
}

$rawSearch = $_GET['q'] ?? '';
$search = is_string($rawSearch) ? trim(substr($rawSearch, 0, 100)) : '';

$visibleRows = $load['ok']
    ? array_values(array_filter(
        $load['rows'],
        static function (array $row) use ($search, $module): bool {
            if ($search === '') {
                return true;
            }

            foreach (array_keys($module['columns']) as $field) {
                $value = $row[$field] ?? null;

                if (
                    is_scalar($value) &&
                    stripos((string) $value, $search) !== false
                ) {
                    return true;
                }
            }

            return false;
        }
    ))
    : [];

$inventoryVariants = [];
if ($moduleId === 'inventory' && is_string($accessToken)) {
    try {
        $variantResponse = supabaseRequest(
            'GET',
            'product_variants?select=id,product_id,size,color,stock_quantity,reorder_level,products!inner(is_active)&products.is_active=eq.true&limit=1000',
            null,
            $accessToken,
            15
        );
        $variantStatus = (int) ($variantResponse['status'] ?? 0);
        $variantRows = $variantResponse['data'] ?? null;
        if ($variantStatus >= 200 && $variantStatus < 300 && is_array($variantRows)) {
            $inventoryVariants = $variantRows;
        }
    } catch (RuntimeException $exception) {
        $inventoryVariants = [];
    }
}

if (in_array($moduleId,['sales','payments'],true)) {
    $requestKey = bin2hex(random_bytes(24));
    $requests = $_SESSION['operation_requests'][$moduleId] ?? [];
    $requests[$requestKey] = true;
    $_SESSION['operation_requests'][$moduleId] = array_slice($requests,-8,null,true);
}
renderManagementHeader($module['title'], $moduleId);

?>
<section class="dashboard-intro" aria-labelledby="operations-heading">
    <div>
        <span class="management-section-kicker">OPERATIONS</span>
        <h2 id="operations-heading"><?= escapeOutput($module['title']) ?></h2>
        <p>Live records and actions available to your role.</p>
    </div>
    <?php if ($load['ok']): ?>
        <span class="dashboard-date">
            <?= count($visibleRows) ?> record<?= count($visibleRows) === 1 ? '' : 's' ?> shown
        </span>
    <?php endif; ?>
</section>

<?php if ($invalidModule): ?>
    <p class="management-error" role="alert">The requested operations module is invalid.</p>
<?php endif; ?>

<?php if ($actionError !== ''): ?>
    <p class="management-error" role="alert"><?= escapeOutput($actionError) ?></p>
<?php endif; ?>

<section class="data-notice" aria-label="Operations data status">
    <span class="data-notice-mark" aria-hidden="true">i</span>
    <p>
        <strong>Live operations.</strong>
        Confirm the transaction details before submitting. If a request times out, check the records before retrying.
    </p>
</section>

<?php if (!$load['ok']): ?>
    <p class="management-error" role="alert">
        Records could not be loaded or are not visible to this authenticated role.
        HTTP status: <?= (int) $load['status'] ?>.
    </p>
<?php else: ?>
    <?php if ($moduleId === 'purchase-orders'): ?>
        <form class="management-filter-form" method="POST" action="operations.php?module=purchase-orders">
            <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
            <label>Purchase order ID<input name="purchase_order_id" type="number" min="1" required></label>
            <label>Purchase order item ID<input name="purchase_order_item_id" type="number" min="1" required></label>
            <label>Quantity received<input name="quantity_received" type="number" min="1" required></label>
            <button type="submit" class="management-filter-submit">Receive purchase items</button>
        </form>
        <p class="account-notice">Demo catalog variants are rejected. Receiving changes live stock only when an approved purchase fixture exists.</p>
    <?php endif; ?>
    <?php if ($moduleId === 'sales'): ?>
        <p><a href="sales.php">Sales analytics, receipts and reports</a></p>
        <form class="management-filter-form" method="POST" action="operations.php?module=sales">
            <input type="hidden" name="request_key" value="<?= $requestKey ?>">
            <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
            <label>Customer ID (optional)<input name="customer_id" type="number" min="1"></label>
            <label>Live variant ID<input name="variant_id" type="number" min="1" required></label>
            <label>Quantity<input name="quantity" type="number" min="1" max="99" required></label>
            <label>Payment method
                <select name="payment_method">
                    <option value="cash">Cash</option><option value="gcash">GCash</option>
                    <option value="maya">Maya</option><option value="bank_transfer">Bank transfer</option>
                    <option value="other">Other</option>
                </select>
            </label>
            <label>Notes<input name="notes" maxlength="1000"></label>
            <button type="submit" class="management-filter-submit">Create staff sale</button>
        </form>
        <p class="account-notice">Demo SKUs are rejected by the RPC. Create no live transaction unless verified staff test data is approved.</p>
    <?php endif; ?>
    <?php if ($moduleId === 'returns'): ?>
        <form class="management-filter-form" method="POST" action="operations.php?module=returns">
            <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
            <label>Sale ID<input name="sale_id" type="number" min="1" required></label>
            <label>Sale item ID<input name="sale_item_id" type="number" min="1" required></label>
            <label>Quantity<input name="quantity_returned" type="number" min="1" required></label>
            <label>Condition
                <select name="condition"><option value="good">Good</option><option value="damaged">Damaged</option><option value="defective">Defective</option></select>
            </label>
            <label>Reason<input name="reason" maxlength="1000"></label>
            <label>Notes<input name="notes" maxlength="1000"></label>
            <button type="submit" class="management-filter-submit">Create pending return</button>
        </form>
    <?php endif; ?>
    <?php if ($moduleId === 'payments'): ?>
        <form class="management-filter-form" method="POST" action="operations.php?module=payments">
            <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
            <label>Sale ID<input name="sale_id" type="number" min="1" required></label>
            <input type="hidden" name="request_key" value="<?= $requestKey ?>">
            <label>Unique payment reference<input name="payment_reference" maxlength="100" required></label>
            <label>Payment method
                <select name="payment_method">
                    <option value="cash">Cash</option><option value="gcash">GCash</option>
                    <option value="maya">Maya</option><option value="bank_transfer">Bank transfer</option>
                    <option value="other">Other</option>
                </select>
            </label>
            <label>Amount<input name="amount" type="number" min="0.01" step="0.01" required></label>
            <label>Status
                <select name="payment_status"><option value="pending">Pending</option><option value="completed">Completed</option><option value="failed">Failed</option><option value="refunded">Refunded</option></select>
            </label>
            <label>Notes<input name="notes" maxlength="1000"></label>
            <button type="submit" class="management-filter-submit">Record payment</button>
        </form>
        <p class="account-notice">No payment gateway is connected. Do not treat a pending or failed record as confirmation.</p>
    <?php endif; ?>
    <?php if ($moduleId === 'inventory'): ?>
        <form class="management-filter-form" method="POST" action="operations.php?module=inventory">
            <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
            <label>Product variant
                <select name="variant_id" required>
                    <option value="">Choose a live variant</option>
                    <?php foreach ($inventoryVariants as $variant): ?>
                        <option value="<?= escapeOutput((string) ($variant['id'] ?? '')) ?>">
                            Variant <?= escapeOutput((string) ($variant['id'] ?? '')) ?>
                            — size <?= escapeOutput((string) ($variant['size'] ?? '')) ?>
                            / <?= escapeOutput((string) ($variant['color'] ?? '')) ?>
                            (stock <?= escapeOutput((string) ($variant['stock_quantity'] ?? '0')) ?>)
                            <?= ($variant['stock_quantity'] ?? 0) <= ($variant['reorder_level'] ?? 0) ? ' · Low stock' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Quantity change
                <input name="quantity_change" type="number" min="-100000" max="100000" step="1" required>
            </label>
            <label>Reference<input name="reference_number" maxlength="100"></label>
            <label>Notes<input name="notes" maxlength="1000"></label>
            <button type="submit" class="management-filter-submit">Apply stock adjustment</button>
        </form>
        <p class="account-notice">Demo catalog variants are rejected by the database RPC. No test fixture should be used for live inventory changes.</p>
    <?php endif; ?>
    <?php if ($moduleId === 'suppliers'): ?>
        <form class="management-filter-form" method="POST" action="operations.php?module=suppliers">
            <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
            <input type="hidden" name="action" value="create">
            <label>Supplier name<input name="supplier_name" maxlength="150" required></label>
            <label>Contact person<input name="contact_person" maxlength="100"></label>
            <label>Email<input name="email" type="email" maxlength="150"></label>
            <label>Phone<input name="phone" maxlength="30"></label>
            <label>Address<input name="address" maxlength="1000"></label>
            <input type="hidden" name="is_active" value="1">
            <button type="submit" class="management-filter-submit">Add supplier</button>
        </form>

        <?php foreach ($visibleRows as $row): ?>
            <details class="management-edit-panel">
                <summary>Edit <?= escapeOutput((string) ($row['supplier_name'] ?? 'supplier')) ?></summary>
                <form class="management-filter-form" method="POST" action="operations.php?module=suppliers">
                    <input type="hidden" name="csrf_token" value="<?= escapeOutput(generateCsrfToken()) ?>">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="supplier_id" value="<?= escapeOutput((string) ($row['id'] ?? '')) ?>">
                    <label>Supplier name<input name="supplier_name" maxlength="150" value="<?= escapeOutput((string) ($row['supplier_name'] ?? '')) ?>" required></label>
                    <label>Contact person<input name="contact_person" maxlength="100" value="<?= escapeOutput((string) ($row['contact_person'] ?? '')) ?>"></label>
                    <label>Email<input name="email" type="email" maxlength="150" value="<?= escapeOutput((string) ($row['email'] ?? '')) ?>"></label>
                    <label>Phone<input name="phone" maxlength="30" value="<?= escapeOutput((string) ($row['phone'] ?? '')) ?>"></label>
                    <label>Address<input name="address" maxlength="1000" value="<?= escapeOutput((string) ($row['address'] ?? '')) ?>"></label>
                    <input type="hidden" name="is_active" value="<?= ($row['is_active'] ?? false) ? '1' : '0' ?>">
                    <button type="submit" class="management-filter-submit">Save supplier</button>
                </form>
            </details>
        <?php endforeach; ?>
    <?php endif; ?>
    <form class="management-filter-form" method="GET" action="operations.php">
        <input type="hidden" name="module" value="<?= escapeOutput($moduleId) ?>">
        <label>
            Search records
            <input
                type="search"
                name="q"
                value="<?= escapeOutput($search) ?>"
                maxlength="100"
                placeholder="Search visible values"
            >
        </label>
        <button type="submit" class="management-filter-submit">Apply search</button>
    </form>

    <?php if ($visibleRows === []): ?>
        <div class="management-empty-state">
            <h3>No visible records</h3>
            <p>
                Supabase returned no rows for this table and role, or no rows match
                the current search.
            </p>
        </div>
    <?php else: ?>
        <div class="management-table-wrap">
            <table class="management-table">
                <thead>
                    <tr>
                        <?php foreach ($module['columns'] as $columnLabel): ?>
                            <th scope="col"><?= escapeOutput($columnLabel) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($visibleRows as $row): ?>
                        <tr>
                            <?php foreach (array_keys($module['columns']) as $field): ?>
                                <?php
                                $value = $row[$field] ?? null;

                                if (is_bool($value)) {
                                    $display = $value ? 'Active' : 'Inactive';
                                } elseif (is_scalar($value)) {
                                    $display = (string) $value;
                                } else {
                                    $display = '';
                                }

                                if (
                                    in_array($field, ['total_amount', 'amount', 'subtotal', 'discount', 'shipping_fee'], true) &&
                                    is_numeric($display)
                                ) {
                                    $display = '₱' . number_format((float) $display, 2);
                                }
                                ?>
                                <td><?= escapeOutput($display) ?>
                                    <?php if ($moduleId === 'sales' && $field === 'sale_number'
                                        && ($row['sale_status'] ?? '') === 'pending'
                                        && canAccessManagementArea(['admin','manager'])) renderCancellationForm($display); ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php

renderManagementFooter();
