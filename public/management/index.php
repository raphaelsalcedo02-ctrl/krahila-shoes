<?php

require_once __DIR__ . '/../../app/authorization.php';
requireManagementAccess(['admin', 'manager']);

require_once __DIR__ . '/../../app/management_layout.php';
require_once __DIR__ . '/../../app/supabase_client.php';
require_once __DIR__ . '/../../app/management_orders.php';

$user = getCurrentUser();
$accessToken = is_array($user) ? ($user['access_token'] ?? null) : null;

$countTables = [
    'Products' => 'products',
    'Inventory movements' => 'inventory_movements',
    'Suppliers' => 'suppliers',
    'Purchase orders' => 'purchase_orders',
    'Sales' => 'sales',
    'Returns' => 'sales_returns',
    'Payments' => 'payments',

];
$liveCounts = array_fill_keys(array_keys($countTables), null);
$activeStock = null;
$customers = null;
$orderMetrics = null;

if (is_string($accessToken) && $accessToken !== '') {
    require_once __DIR__ . '/../../app/management_analytics.php';
    $ordersResult = loadManagementOrdersFromSupabase($accessToken);
    if ($ordersResult['ok']) {
        $orderMetrics = computeOrderManagementMetrics($ordersResult['orders']);
    }
    try {
        $stats = ['variants'=>0, 'units'=>0, 'low'=>0,'out'=>0];
        foreach (reportRows('product_variants?select=id,stock_quantity,reorder_level,products!inner(is_active)&products.is_active=eq.true', $accessToken) as $option) {
            $stats['variants']++;
            if ((int)$option['stock_quantity']===0) $stats['out']++;
            $stats['units'] += (int)$option['stock_quantity'];
            if ($option['stock_quantity'] <= $option['reorder_level']) $stats['low']++;
        }
        $activeStock = $stats;
        $response = supabaseRequest('GET','customers?select=id&limit=1',null,$accessToken,12,true);
        if (in_array($response['status'], [200,206], true)) $customers = $response['count'] ?? null;
    } catch (RuntimeException $error) {
        error_log('Storefront metrics unavailable.');
    }
    foreach ($countTables as $label => $table) {
        try {
            $response = supabaseRequest(
                'GET',
                $table . '?select=id&limit=1' . ($table === 'products' ? '&is_active=eq.true' : ''),
                null,
                $accessToken,
                15, true
            );
            $status = (int) ($response['status'] ?? 0);
            $rows = $response['data'] ?? null;
            $liveCounts[$label] = (
                $status >= 200 &&
                $status < 300 &&
                is_array($rows)
            )
                ? $response['count']
                : null;
            if ($liveCounts[$label] === null) {
                error_log(
                    'KRAHILA dashboard count query failed for '
                    . $table
                    . ' with HTTP status '
                    . $status
                    . '.'
                );
            }
        } catch (RuntimeException $exception) {
            $liveCounts[$label] = null;
            error_log(
                'KRAHILA dashboard count query failed for '
                . $table
                . ': '
                . $exception->getMessage()
            );
        }
    }
}

$managementAreaCount = count(
    getManagementNavigationItems(getAuthenticatedUserRole())
);

renderManagementHeader('Dashboard', 'dashboard');

?>
<section class="dashboard-intro" aria-labelledby="dashboard-welcome">
    <div>
        <span class="management-section-kicker">OVERVIEW</span>
        <h2 id="dashboard-welcome">Welcome to your workspace</h2>
        <p>Customers including demo records · <?= $customers === null ? 'Unavailable' : (int)$customers ?></p>
        <?php if ($activeStock !== null): ?>
        <p>Active demonstration inventory · <?= $activeStock['variants'] ?> variants ·
            <?= $activeStock['units'] ?> units · <?= $activeStock['low'] ?> at or below reorder level · <?= $activeStock['out'] ?> out of stock</p>
        <?php else: ?><p>Active inventory unavailable.</p><?php endif; ?>
    </div>
    <span class="dashboard-date"><?= escapeOutput(date('F j, Y')) ?></span>
</section>

<section class="data-notice" aria-label="Dashboard data status">
    <span class="data-notice-mark" aria-hidden="true">i</span>
    <p>
        <strong>Live database status.</strong>
        Counts below are returned records from verified Supabase tables.
        Sales counts include simulations. Use the chart below to isolate paid sales.
    </p>
</section>

<section class="dashboard-metrics" aria-label="Operational metrics">
    <article class="metric-card">
        <span class="metric-label">Sales records</span>
        <strong class="metric-value">
            <?= $liveCounts['Sales'] === null ? 'Unavailable' : (int) $liveCounts['Sales'] ?>
        </strong>
        <span class="metric-detail">
            <?= $liveCounts['Sales'] === null
                ? 'Sales records could not be read'
                : 'Visible sales including simulations' ?>
        </span>
    </article>
    <article class="metric-card">
        <span class="metric-label">Purchase orders</span>
        <strong class="metric-value">
            <?= $liveCounts['Purchase orders'] === null ? 'Unavailable' : (int) $liveCounts['Purchase orders'] ?>
        </strong>
        <span class="metric-detail">Live returned record count</span>
    </article>
    <article class="metric-card">
        <span class="metric-label">Active products</span>
        <strong class="metric-value">
            <?= $liveCounts['Products'] === null ? 'Unavailable' : (int) $liveCounts['Products'] ?>
        </strong>
        <span class="metric-detail">Live returned record count</span>
    </article>
    <article class="metric-card">
        <span class="metric-label">Inventory movements</span>
        <strong class="metric-value">
            <?= $liveCounts['Inventory movements'] === null ? 'Unavailable' : (int) $liveCounts['Inventory movements'] ?>
        </strong>
        <span class="metric-detail">Live returned record count</span>
    </article>
    <article class="metric-card">
        <span class="metric-label">Active product variants</span>
        <strong class="metric-value">
            <?php
            $variantCount = $activeStock['variants'] ?? null;
            echo $variantCount === null ? 'Unavailable' : (string) $variantCount;
            ?>
        </strong>
        <span class="metric-detail">Variants belonging to active products</span>
    </article>
</section>

<?php if ($orderMetrics !== null): ?>
<section class="dashboard-panel" aria-label="Order and payment summary">
    <div class="panel-heading">
        <div>
            <span class="management-section-kicker">ORDER &amp; PAYMENT STATUS</span>
            <h2>Order fulfillment overview</h2>
        </div>
        <a class="management-store-link" href="orders.php">Manage orders →</a>
    </div>
    <section class="dashboard-metrics order-kpi-grid">
        <article class="metric-card"><span class="metric-label">Total Orders</span><strong class="metric-value"><?= $orderMetrics['total_orders'] ?></strong></article>
        <article class="metric-card"><span class="metric-label">Pending Orders</span><strong class="metric-value"><?= $orderMetrics['pending_orders'] ?></strong></article>
        <article class="metric-card"><span class="metric-label">Processing Orders</span><strong class="metric-value"><?= $orderMetrics['processing_orders'] ?></strong></article>
        <article class="metric-card"><span class="metric-label">Shipped Orders</span><strong class="metric-value"><?= $orderMetrics['shipped_orders'] ?></strong></article>
        <article class="metric-card"><span class="metric-label">Delivered Orders</span><strong class="metric-value"><?= $orderMetrics['delivered_orders'] ?></strong></article>
        <article class="metric-card"><span class="metric-label">Cancelled Orders</span><strong class="metric-value"><?= $orderMetrics['cancelled_orders'] ?></strong></article>
        <article class="metric-card"><span class="metric-label">Paid Orders</span><strong class="metric-value"><?= $orderMetrics['paid_orders'] ?></strong></article>
        <article class="metric-card"><span class="metric-label">Unpaid Orders</span><strong class="metric-value"><?= $orderMetrics['unpaid_orders'] ?></strong></article>
        <article class="metric-card"><span class="metric-label">Total Collected Revenue</span><strong class="metric-value">₱<?= number_format($orderMetrics['collected_revenue_cents'] / 100, 2) ?></strong><span class="metric-detail">Verified customer payments less refunds</span></article>
        <article class="metric-card"><span class="metric-label">Outstanding Payments</span><strong class="metric-value">₱<?= number_format($orderMetrics['outstanding_payments_cents'] / 100, 2) ?></strong><span class="metric-detail">Customer balances excluding cancelled orders</span></article>
    </section>
</section>
<?php endif; ?>

<?php require __DIR__ . '/../../app/management_analytics_view.php'; ?>
<section class="dashboard-panel">
<h2>Actual business results</h2>
<?php
require_once __DIR__.'/../../app/finance.php';
try {
    statementCards(liveStatement($accessToken));
    $inbox=supabaseRequest('GET','notifications?select=id&is_read=eq.false&limit=1',null,$accessToken,6,true);
    if (isset($inbox['count'])) echo '<a href="office.php?page=notifications">'.(int)$inbox['count'].' unread notifications</a>';
} catch (Throwable $e) {echo '<p>Financial results unavailable.</p>';}
?>
</section>
<section class="dashboard-lower"><article class="dashboard-panel quick-links-panel">
        <div class="panel-heading">
            <div>
                <span class="management-section-kicker">WORKSPACE</span>
                <h2>Management areas</h2>
            </div>
        </div>
        <p class="quick-links-copy">
            Verified operations tables now have role-scoped management views.
            Write workflows remain subject to the deployed RLS policies.
        </p>
        <div class="workspace-summary">
            <span class="workspace-summary-number"><?= $managementAreaCount ?></span>
            <span class="workspace-summary-label">management areas available</span>
        </div>
    </article>
</section>
<?php

renderManagementFooter();
