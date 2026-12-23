<?php
require_once __DIR__ . '/supabase_client.php';
require_once __DIR__ . '/sales_ledger.php';

// Read every visible page, including when PostgREST imposes a smaller page size.
function reportRows(string $query, string $token): Generator
{
    for ($offset = 0; ; $offset += count($rows)) {
        $response = supabaseRequest('GET', $query . "&order=id.asc&limit=500&offset=$offset", null, $token, 12, true);
        $rows = $response['data'];
        if (!in_array($response['status'], [200,206], true) || !is_array($rows) || $response['count'] === null) {
            throw new RuntimeException('Report unavailable');
        }
        yield from $rows;
        if ($offset + count($rows) >= $response['count']) return;
        if (!$rows) throw new RuntimeException('Incomplete page');
    }
}

function salesSeries(iterable $sales, string $year, bool $demo, string $from='2024-01-01', string $until='2026-12-31', string $month='all'): array
{
    $zone = new DateTimeZone('Asia/Manila');
    $periods = $year === 'all' ? range(2024, 2026) : array_map(
        fn($month) => sprintf('%s-%02d', $year, $month), range(1, 12)
    );
    $daily = $year !== 'all' && $month !== 'all';
    if ($daily) {
        $start = new DateTimeImmutable("$year-$month-01", $zone);
        $periods = array_map(fn($day) => sprintf('%s-%s-%02d',$year,$month,$day), range(1,(int)$start->format('t')));
    }
    $series = array_fill_keys($periods, ['amount'=>0, 'orders'=>0, 'buyers'=>[]]);
    $units = $categories = $statuses = [];
    foreach ($sales as $sale) {
        $ledger = salesLedger($sale);
        $simulated = $ledger['source'] !== 'customer';
        if ($simulated !== $demo) continue;
        if (!$demo && !$ledger['revenue']) continue;
        if (empty($sale['sale_date'])) continue;
        $date = (new DateTimeImmutable($sale['sale_date'], $zone))->setTimezone($zone);
        $day=$date->format('Y-m-d');
        if ($day<$from || $day>$until) continue;
        $key = $daily ? $day : $date->format($year === 'all' ? 'Y' : 'Y-m');
        if (!isset($series[$key])) continue;
        $status=$sale['sale_status'] ?? 'Unknown';
        $statuses[$status]=($statuses[$status] ?? 0)+1;
        // Web reservations have no captured payment. Keep them out of historical totals.
        if (str_starts_with($sale['sale_number'], 'KRA-DEMO-WEB-')) continue;
        $series[$key]['orders']++;
        $series[$key]['amount'] += $demo ? $ledger['total'] : $ledger['revenue'];
        if ($sale['customer_id'] !== null) $series[$key]['buyers'][$sale['customer_id']] = true;
        foreach ($sale['sale_items'] as $item) {
            $name = $item['product_name_snapshot'] ?: ($item['product_variants']['products']['name'] ?? 'Unidentified');
            $category=$item['product_variants']['products']['categories']['name'] ?? 'Unclassified';
            $categories[$category]=($categories[$category] ?? 0)+$item['quantity'];
            $units[$name] = ($units[$name] ?? 0) + $item['quantity'];
        }
    }
    arsort($units);
    arsort($categories);
    return [$series, array_slice($units, 0, 5, true),$categories,$statuses];
}

function dashboardPeriod(bool $chart = false): array
{
    $year=is_string($_GET['period']??null) && preg_match('/^20(2[4-9]|[3-9][0-9])$/D',$_GET['period']) ? $_GET['period'] : 'all';
    if ($chart && $year === 'all') $year='2026';
    $month = $_GET['month'] ?? 'all';
    if ($year==='all' || !is_string($month) || !preg_match('/^(0[1-9]|1[0-2])$/D',$month)) $month='all';
    $demo=($_GET['source'] ?? '') !== 'paid';
    if ($chart || ($year!=='all' && isset($_GET['month']))) {
        $first = new DateTimeImmutable($year.'-'.($month==='all'?'01':$month).'-01',new DateTimeZone('Asia/Manila'));
        return [$year,$demo,$first->format('Y-m-d'),$month==='all' ? "$year-12-31" : $first->format('Y-m-t'),$month];
    }
    $dates=[];
    foreach (['from'=>'2024-01-01','until'=>'2026-12-31'] as $field=>$default) {
        $raw=$_GET[$field] ?? '';
        if (!is_string($raw) || !preg_match('/^202[456]-\d{2}-\d{2}$/D',$raw)
            || !checkdate((int)substr($raw,5,2),(int)substr($raw,8,2),(int)substr($raw,0,4))) $raw=$default;
        $dates[]=$raw;
    }
    sort($dates);
    return [$year,$demo,...$dates,$month];
}

function dashboardSales(string $token, bool $chart = false): array
{
    $period = dashboardPeriod($chart);
    $zone = new DateTimeZone('Asia/Manila');
    $utc = new DateTimeZone('UTC');
    $start = (new DateTimeImmutable($period[2],$zone))->setTimezone($utc);
    $end = (new DateTimeImmutable($period[3],$zone))->modify('+1 day')->setTimezone($utc);
    return salesSeries(reportRows(
        'sales?select=id,sale_number,sale_date,total_amount,payment_method,payment_status,sale_status,order_status,customer_id,notes,payments(id,payment_reference,status,amount,paid_at),sale_items(quantity,product_name_snapshot,product_variants(products(name,categories(name))))'
        . '&sale_date=gte.'.$start->format('Y-m-d\TH:i:s\Z').'&sale_date=lt.'.$end->format('Y-m-d\TH:i:s\Z'),$token
    ),...$period);
}
