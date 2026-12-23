<?php

require_once __DIR__ . '/../../app/authorization.php';
requireManagementAccess(['admin', 'manager']);

require_once __DIR__ . '/../../app/management_layout.php';
require_once __DIR__ . '/../../app/supabase_client.php';

$user = getCurrentUser();
$accessToken = is_array($user) ? ($user['access_token'] ?? null) : null;
$reportRows = [
    ['Sales', 'sales'],
    ['Sale items', 'sale_items'],
    ['Inventory movements', 'inventory_movements'],
    ['Purchase orders', 'purchase_orders'],
    ['Purchase order items', 'purchase_order_items'],
    ['Suppliers', 'suppliers'],
    ['Returns', 'sales_returns'],
    ['Return items', 'sales_return_items'],
    ['Payments', 'payments'],
    ['Products', 'products'],
    ['Variants', 'product_variants']
];
$reports = [];

foreach ($reportRows as [$label, $table]) {
    $count = null;
    if (is_string($accessToken) && $accessToken !== '') {
        try {
            $response = supabaseRequest(
                'GET',
                $table . '?select=id&limit=1',
                null,
                $accessToken,
                15, true
            );
            $status = (int) ($response['status'] ?? 0);
            $rows = $response['data'] ?? null;
            if ($status >= 200 && $status < 300 && is_array($rows)) {
                $count = $response['count'];
            }
        } catch (RuntimeException $exception) {
            $count = null;
        }
    }
    $reports[] = ['label' => $label, 'count' => $count];
}

renderManagementHeader('Reports', 'reports');

?>
<section class="dashboard-intro" aria-labelledby="reports-heading">
    <div><span class="management-section-kicker">REPORTING</span><h2 id="reports-heading">Operational record report</h2><p>Counts from role-visible Supabase records.</p></div>
</section>

<section class="data-notice" aria-label="Report status">
    <span class="data-notice-mark" aria-hidden="true">i</span>
    <p><strong>Unavailable is different from zero.</strong> Counts include all records visible to your role. See the dashboard for sales trends.</p>
</section>

<div class="management-table-wrap">
    <table class="management-table">
        <thead><tr><th>Module</th><th>Visible records</th><th>Meaning</th></tr></thead>
        <tbody>
        <?php foreach ($reports as $report): ?>
            <tr>
                <th scope="row"><?= escapeOutput($report['label']) ?></th>
                <td><?= $report['count'] === null ? 'Unavailable' : (int) $report['count'] ?></td>
                <td><?= $report['count'] === null ? 'Not visible or not readable' : 'Verified returned row count' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php renderManagementFooter(); ?>
