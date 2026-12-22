<?php
$analyticsMonthly = $managementDemoAnalytics['monthly'] ?? [];
$analyticsValues = array_map(
    static fn (array $month): float => (float) ($month['revenue'] ?? 0),
    $analyticsMonthly
);
$analyticsMax = max(1.0, ...$analyticsValues);
$chartWidth = 1080;
$chartHeight = 330;
$chartLeft = 58;
$chartRight = 20;
$chartTop = 22;
$chartBottom = 62;
$plotWidth = $chartWidth - $chartLeft - $chartRight;
$plotHeight = $chartHeight - $chartTop - $chartBottom;
$barCount = max(1, count($analyticsMonthly));
$slotWidth = $plotWidth / $barCount;
$barWidth = max(5, $slotWidth * 0.62);
?>
<style>
    .demo-analytics-panel {
        margin: 28px 0;
        padding: 24px;
        border: 1px solid #e5e7eb;
        border-radius: 14px;
        background: #fff;
        color: #171717;
    }
    .demo-analytics-heading {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
        margin-bottom: 18px;
    }
    .demo-analytics-heading h2 { margin: 4px 0 6px; font-size: 1.2rem; }
    .demo-analytics-heading p { margin: 0; color: #666; font-size: .9rem; }
    .demo-analytics-tag {
        display: inline-block;
        padding: 6px 10px;
        border-radius: 999px;
        background: #f3f4f6;
        color: #333;
        font-size: .75rem;
        font-weight: 700;
        letter-spacing: .04em;
    }
    .demo-analytics-kpis {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 12px;
        margin: 16px 0 20px;
    }
    .demo-analytics-kpi { padding: 14px; border: 1px solid #e5e7eb; border-radius: 10px; }
    .demo-analytics-kpi span { display: block; color: #666; font-size: .8rem; }
    .demo-analytics-kpi strong { display: block; margin-top: 5px; font-size: 1.35rem; }
    .demo-analytics-chart { width: 100%; overflow-x: auto; }
    .demo-analytics-chart svg { display: block; width: 100%; min-width: 720px; height: auto; }
    .demo-analytics-note { margin: 12px 0 0; color: #666; font-size: .8rem; }
    @media (max-width: 680px) {
        .demo-analytics-panel { padding: 16px; }
        .demo-analytics-kpis { grid-template-columns: 1fr; }
    }
</style>
<section class="demo-analytics-panel" aria-labelledby="demo-analytics-title">
    <div class="demo-analytics-heading">
        <div>
            <span class="management-section-kicker">DEMO REPORTING</span>
            <h2 id="demo-analytics-title">36-month demo sales overview</h2>
            <p>January 2024 – December 2026 · monthly synthetic sales values</p>
        </div>
        <span class="demo-analytics-tag">SIMULATED DATA</span>
    </div>

    <div class="demo-analytics-kpis">
        <div class="demo-analytics-kpi">
            <span>Demo customers in database</span>
            <strong><?= $managementDemoAnalytics['customer_count'] === null
                ? 'Unavailable'
                : number_format((int) $managementDemoAnalytics['customer_count']) ?></strong>
        </div>
        <div class="demo-analytics-kpi">
            <span>Demo sales records</span>
            <strong><?= $managementDemoAnalytics['sales_count'] === null
                ? 'Unavailable'
                : number_format((int) $managementDemoAnalytics['sales_count']) ?></strong>
        </div>
        <div class="demo-analytics-kpi">
            <span>Simulated demo value (not actual revenue)</span>
            <strong>₱<?= number_format((float) $managementDemoAnalytics['projected_total'], 2) ?></strong>
        </div>
    </div>

    <div class="demo-analytics-chart">
        <svg viewBox="0 0 <?= $chartWidth ?> <?= $chartHeight ?>" role="img"
             aria-labelledby="demo-sales-chart-title demo-sales-chart-desc">
            <title id="demo-sales-chart-title">Monthly simulated sales value from 2024 through 2026</title>
            <desc id="demo-sales-chart-desc">Thirty-six bars show historical-dated synthetic pending demo sales. These are not actual sales.</desc>
            <?php for ($tick = 0; $tick <= 4; $tick++):
                $y = $chartTop + ($plotHeight * $tick / 4);
                $value = $analyticsMax * (1 - $tick / 4);
            ?>
                <line x1="<?= $chartLeft ?>" y1="<?= round($y, 2) ?>"
                      x2="<?= $chartWidth - $chartRight ?>" y2="<?= round($y, 2) ?>"
                      stroke="#e5e7eb" stroke-width="1" />
                <text x="<?= $chartLeft - 9 ?>" y="<?= round($y + 4, 2) ?>"
                      text-anchor="end" font-size="11" fill="#666">
                    <?= number_format($value / 1000, 0) ?>k
                </text>
            <?php endfor; ?>
            <?php $index = 0; foreach ($analyticsMonthly as $monthKey => $month):
                $value = (float) ($month['revenue'] ?? 0);
                $barHeight = $plotHeight * $value / $analyticsMax;
                $x = $chartLeft + ($index * $slotWidth) + (($slotWidth - $barWidth) / 2);
                $y = $chartTop + $plotHeight - $barHeight;
            ?>
                <rect x="<?= round($x, 2) ?>" y="<?= round($y, 2) ?>"
                      width="<?= round($barWidth, 2) ?>" height="<?= round(max(0, $barHeight), 2) ?>"
                      rx="2" fill="#252525">
                    <title><?= escapeOutput($month['label']) ?>: ₱<?= number_format($value, 2) ?> · <?= (int) ($month['orders'] ?? 0) ?> demo orders</title>
                </rect>
                <?php if ($index % 3 === 0): ?>
                    <text x="<?= round($x + ($barWidth / 2), 2) ?>" y="<?= $chartHeight - 24 ?>"
                          text-anchor="middle" font-size="10" fill="#666">
                        <?= escapeOutput($month['label']) ?>
                    </text>
                <?php endif; ?>
            <?php $index++; endforeach; ?>
            <line x1="<?= $chartLeft ?>" y1="<?= $chartTop + $plotHeight ?>"
                  x2="<?= $chartWidth - $chartRight ?>" y2="<?= $chartTop + $plotHeight ?>"
                  stroke="#9ca3af" stroke-width="1" />
        </svg>
    </div>
    <p class="demo-analytics-note">
        All plotted records use DEMO-prefixed sale numbers, 2024–2026 dates, and pending statuses.
        They are excluded from any claim of actual completed sales or payments.
    </p>
</section>
