<?php
require_once __DIR__ . '/management_analytics.php';
[$year,$demo,$from,$until]=dashboardPeriod();
?>
<section class="dashboard-panel trends" id="trends">
<h2>Sales and stock</h2>
<form action="#trends" method="get">
<select name="period" aria-label="Period">
<?php foreach (['all','2024','2025','2026'] as $option): ?>
<option value="<?= $option ?>" <?= $year === $option ? 'selected' : '' ?>><?= $option === 'all' ? 'Yearly · 2024–2026' : "Monthly · $option" ?></option>
<?php endforeach ?>
</select>
<select name="source" aria-label="Sales type">
<option value="demo">Simulated sales</option>
<option value="paid" <?= !$demo ? 'selected' : '' ?>>Paid and completed</option>
</select>
<label>From<input type="date" name="from" min="2024-01-01" max="2026-12-31" value="<?= $from ?>"></label>
<label>Through<input type="date" name="until" min="2024-01-01" max="2026-12-31" value="<?= $until ?>"></label>
<button>Apply</button><button formaction="export.php">Export CSV</button></form>
<h3><?= $demo ? 'Simulated value · excluded from revenue' : 'Net verified revenue · completed customer sales' ?></h3>
<?php
try {
    [$series,$top,$categories,$statuses]=dashboardSales((string)$accessToken);
    $peak = max(1, max(array_column($series, 'amount')));
    foreach ($series as $label => $row): ?>
    <div class="trend-row">
        <strong><?= $label ?></strong>
        <progress aria-label="Sales value for <?= $label ?>" max="<?= $peak ?>" value="<?= $row['amount'] ?>"></progress>
        <span>₱<?= number_format($row['amount']/100, 2) ?></span>
        <span><?= $row['orders'] ?> orders · <?= count($row['buyers']) ?> customers</span>
    </div>
    <?php endforeach ?>
    <h3>Order status</h3>
    <?php foreach ($statuses as $status=>$number): ?><p><?= escapeOutput((string)$status) ?> · <?= (int)$number ?></p><?php endforeach ?>
    <h3>Units by category</h3>
    <?php foreach ($categories as $category=>$number): ?><p><?= escapeOutput((string)$category) ?> · <?= (int)$number ?></p><?php endforeach ?>
    <h3>Top products by units</h3>
    <?php if (!$top) echo '<p>No visible line items for this selection.</p>';
    foreach ($top as $name => $qty): ?>
        <div><?= escapeOutput((string)$name) ?> · <?= (int)$qty ?></div>
    <?php endforeach;
} catch (Exception $error) {
    echo '<p>Sales data unavailable.</p>';
}
try {
    $stock = $low = $variants = 0;
    foreach (reportRows('product_variants?select=id,stock_quantity,reorder_level,products!inner(is_active)&products.is_active=eq.true', $accessToken) as $variant) {
        $variants++;
        $stock += $variant['stock_quantity'];
        $low += (int)($variant['stock_quantity'] <= $variant['reorder_level']);
    }
    echo "<h3>Current inventory · active products</h3><p>$stock units on hand · $low of $variants variants at or below reorder level</p>";
} catch (Exception $error) {
    echo '<p>Inventory unavailable.</p>';
}
?>
</section>
