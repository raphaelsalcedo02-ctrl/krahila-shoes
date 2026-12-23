<?php
[$year,$demo,$from,$until,$month] = dashboardPeriod(true);
try {
    [$series,$top,$categories,$statuses] = dashboardSales((string)$accessToken,true);
} catch (Throwable $error) {
    echo '<p data-trend-error role="alert">Sales data unavailable. Please try again.</p>';
    return;
}
$daily = $month !== 'all';
$title = $daily ? (new DateTimeImmutable($from))->format('F Y') : $year;
$amounts = array_column($series,'amount');
$peak = max($amounts);
$step = max(100,(int)ceil($peak/5));
$scale = 10 ** (int)floor(log10($step));
$step = (int)(ceil($step/$scale)*$scale);
$ceiling = 5*$step;
?>
<div data-trend-chart class="trend-chart <?= $demo?'is-demo':'is-actual' ?>">
    <div class="trend-heading">
        <h3><?= $demo?'Simulated sales':'Actual revenue' ?> · <?= $title ?></h3>
        <strong>₱<?= number_format(array_sum($amounts)/100,2) ?></strong>
    </div>
    <p><?= $demo?'Historical simulations only. Excluded from revenue.':'Verified net payments for completed customer sales. Excludes simulations.' ?> Dates in Manila time.</p>
    <?php if (!$peak): ?><p>No <?= $demo?'simulated sales':'verified revenue' ?> in this period.</p><?php endif ?>
    <div class="trend-plot" role="group" aria-label="<?= $daily?'Daily':'Monthly' ?> amounts in Philippine pesos">
        <div class="trend-scale" aria-hidden="true">
        <?php for ($tick=5;$tick>=0;$tick--): ?>
            <span>₱<?= number_format($step*$tick/100) ?></span>
        <?php endfor ?>
        </div>
        <div class="trend-scroll">
            <div class="trend-bars" style="--periods:<?= count($series) ?>">
                <?php foreach ($series as $label=>$row):
                    $day = new DateTimeImmutable($daily?$label:$label.'-01');
                    $caption = $day->format($daily?'M j, Y':'F Y').' · ₱'.number_format($row['amount']/100,2);
                ?>
                <button type="button" class="trend-column" aria-label="<?= escapeOutput($caption) ?>" data-amount="<?= $row['amount'] ?>">
                    <span class="trend-fill" style="height:<?= round(100*$row['amount']/$ceiling,5) ?>%"></span>
                    <span class="trend-date"><?= $day->format($daily?'j':'M') ?></span>
                </button>
                <?php endforeach ?>
            </div>
        </div>
        <span class="trend-tip" aria-hidden="true" hidden></span>
    </div>
    <p class="trend-caption"><?= $daily?'Day of '.$title:'Month of '.$year ?> · Hover, focus or tap a bar for the exact amount</p>
    <details>
        <summary>Sales breakdown and quantities</summary>
        <div class="trend-table">
        <table><thead><tr><th>Period</th><th>Amount</th><th>Orders</th><th>Customers</th></tr></thead><tbody>
        <?php foreach ($series as $label=>$row): ?>
        <tr><td><?= $label ?></td><td>₱<?= number_format($row['amount']/100,2) ?></td><td><?= $row['orders'] ?></td><td><?= count($row['buyers']) ?></td></tr>
        <?php endforeach ?>
        </tbody></table>
        </div>
        <?php foreach (['Order status'=>$statuses,'Units by category'=>$categories,'Top products by units'=>$top] as $heading=>$items): ?>
            <h3><?= $heading ?></h3>
            <?php foreach ($items as $name=>$qty): ?><div><?= escapeOutput((string)$name) ?> · <?= (int)$qty ?></div><?php endforeach ?>
        <?php endforeach ?>
    </details>
</div>
