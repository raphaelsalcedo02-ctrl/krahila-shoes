<?php

require_once __DIR__ . '/../../app/authorization.php';
requireManagementAccess(['admin', 'manager']);

require_once __DIR__ . '/../../app/management_layout.php';
require_once __DIR__ . '/../../app/supabase_client.php';
require_once __DIR__ . '/../../app/management_analytics.php';

$user = getCurrentUser();
$accessToken = is_array($user) ? ($user['access_token'] ?? null) : null;
$managementDemoAnalytics = getManagementDemoAnalytics($accessToken);

$countTables = [
    'Products' => 'products',
    'Inventory movements' => 'inventory_movements',
    'Suppliers' => 'suppliers',
    'Purchase orders' => 'purchase_orders',
    'Sales' => 'sales',
    'Returns' => 'sales_returns',
    'Payments' => 'payments',
    'Product variants' => 'product_variants'
];
$liveCounts = array_fill_keys(array_keys($countTables), null);

if (is_string($accessToken) && $accessToken !== '') {
    foreach ($countTables as $label => $table) {
        try {
            $response = supabaseRequest(
                'GET',
                $table . '?select=id&limit=1001',
                null,
                $accessToken,
                15
            );
            $status = (int) ($response['status'] ?? 0);
            $rows = $response['data'] ?? null;
            $liveCounts[$label] = (
                $status >= 200 &&
                $status < 300 &&
                is_array($rows)
            )
                ? count($rows)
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
        <p>Manage your retail operations from one place.</p>
    </div>
    <span class="dashboard-date"><?= escapeOutput(date('F j, Y')) ?></span>
</section>

<section class="data-notice" aria-label="Dashboard data status">
    <span class="data-notice-mark" aria-hidden="true">i</span>
    <p>
        <strong>Live database status.</strong>
        Counts below are returned records from verified Supabase tables.
        The separate 2024–2026 chart is simulated demo data, not actual completed sales or payments.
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
                : 'Live returned record count; zero means no visible records' ?>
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
        <span class="metric-label">Products</span>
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
        <span class="metric-label">Demo low-stock variants</span>
        <strong class="metric-value">
            <?php
            $variantCount = $liveCounts['Product variants'] ?? null;
            echo $variantCount === null ? 'Unavailable' : (string) $variantCount . ' demo';
            ?>
        </strong>
        <span class="metric-detail">Live stock zero; not available for sale</span>
    </article>
</section>

<?php require __DIR__ . '/../../app/management_analytics_view.php'; ?>

<section class="dashboard-lower">
    <article class="dashboard-panel activity-panel">
        <div class="panel-heading">
            <div>
                <span class="management-section-kicker">RECENT UPDATES</span>
                <h2>Activity</h2>
            </div>
            <span class="panel-tag">Unavailable</span>
        </div>
        <div class="empty-state">
            <span class="empty-state-icon" aria-hidden="true">—</span>
            <h3>Activity unavailable</h3>
            <p>No authorized activity-log read source is available. This is not a zero-activity assertion.</p>
        </div>
    </article>

    <article class="dashboard-panel quick-links-panel">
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
