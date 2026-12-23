<?php
require_once __DIR__.'/management_analytics.php';
$years=['2024','2025','2026'];
try {
    if (!empty($accessToken)) {
        $latest=supabaseRequest('GET','sales?select=sale_date&sale_date=not.is.null&order=sale_date.desc&limit=1',null,$accessToken,6);
        if (!empty($latest['data'][0]['sale_date'])) {
            $last=(new DateTimeImmutable($latest['data'][0]['sale_date']))->setTimezone(new DateTimeZone('Asia/Manila'));
            $years=array_map('strval',range(2024,min(2099,max(2026,(int)$last->format('Y')))));
        }
    }
} catch (Throwable $e) {error_log('Latest sale date unavailable');}
[$year,$demo,,,$month] = dashboardPeriod(true);
?>
<section class="dashboard-panel trends" id="trends">
<h2>Sales and stock</h2>
<form action="index.php#trends" method="get" id="trend-controls">
    <label>Year
        <select name="period">
        <?php foreach ($years as $option): ?>
            <option <?= $year===$option?'selected':'' ?>><?= $option ?></option>
        <?php endforeach ?>
        </select>
    </label>
    <label>Month
        <select name="month">
            <option value="all">All Months</option>
            <?php for ($i=1; $i<=12; $i++): $code=sprintf('%02d',$i); ?>
            <option value="<?= $code ?>" <?= $code===$month?'selected':'' ?>><?= DateTimeImmutable::createFromFormat('!m',$code)->format('F') ?></option>
            <?php endfor ?>
        </select>
    </label>
    <div class="trend-source" role="radiogroup" aria-label="Sales source">
        <label><input type="radio" name="source" value="demo" <?= $demo?'checked':'' ?>><span>Simulated sales</span></label>
        <label><input type="radio" name="source" value="paid" <?= !$demo?'checked':'' ?>><span>Actual revenue</span></label>
    </div>
    <button type="submit" class="trend-apply">Apply</button>
    <button type="submit" formaction="export.php">Export CSV</button>
</form>
<div id="trend-result" aria-live="polite">
<?php require __DIR__.'/dashboard_chart.php'; ?>
</div>
<?php if (isset($activeStock)): ?>
<h3>Current inventory · active products</h3>
<p><?= (int)$activeStock['units'] ?> units on hand · <?= (int)$activeStock['low'] ?> of <?= (int)$activeStock['variants'] ?> variants at or below reorder level</p>
<?php else: ?><p>Inventory unavailable.</p><?php endif ?>
</section>
<script src="../assets/trends.js" defer></script>
