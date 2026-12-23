<?php
require_once __DIR__ . '/supabase_client.php';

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

function salesSeries(iterable $sales, string $year, bool $demo, string $from='2024-01-01', string $until='2026-12-31'): array
{
    $zone = new DateTimeZone('Asia/Manila');
    $periods = $year === 'all' ? range(2024, 2026) : array_map(
        fn($month) => sprintf('%s-%02d', $year, $month), range(1, 12)
    );
    $series = array_fill_keys($periods, ['amount'=>0, 'orders'=>0, 'buyers'=>[]]);
    $units = $categories = $statuses = [];
    foreach ($sales as $sale) {
        $simulated = preg_match('/^(KRA-)?DEMO-/i', $sale['sale_number'])
            || preg_match('/^synthetic\b/i', $sale['notes'] ?? '')
            || str_starts_with($sale['payment_method'] ?? '', 'demo');
        if ($simulated !== $demo) continue;
        if (!$demo && (empty($sale['sale_number']) || $sale['sale_status'] !== 'completed' || $sale['payment_status'] !== 'paid')) continue;
        if (empty($sale['sale_date'])) continue;
        $date = (new DateTimeImmutable($sale['sale_date'], $zone))->setTimezone($zone);
        $day=$date->format('Y-m-d');
        if ($day<$from || $day>$until) continue;
        $key = $date->format($year === 'all' ? 'Y' : 'Y-m');
        if (!isset($series[$key])) continue;
        $status=$sale['sale_status'] ?? 'Unknown';
        $statuses[$status]=($statuses[$status] ?? 0)+1;
        // Web reservations have no captured payment. Keep them out of historical totals.
        if (str_starts_with($sale['sale_number'], 'KRA-DEMO-WEB-')) continue;
        $series[$key]['orders']++;
        $series[$key]['amount'] += (int) round(100 * $sale['total_amount']);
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

function dashboardPeriod(): array
{
    $year=in_array($_GET['period'] ?? '', ['2024','2025','2026'],true) ? $_GET['period'] : 'all';
    $demo=($_GET['source'] ?? '') !== 'paid';
    $dates=[];
    foreach (['from'=>'2024-01-01','until'=>'2026-12-31'] as $field=>$default) {
        $raw=$_GET[$field] ?? '';
        if (!is_string($raw) || !preg_match('/^202[456]-\d{2}-\d{2}$/D',$raw)
            || !checkdate((int)substr($raw,5,2),(int)substr($raw,8,2),(int)substr($raw,0,4))) $raw=$default;
        $dates[]=$raw;
    }
    sort($dates);
    return [$year,$demo,...$dates];
}

function dashboardSales(string $token): array
{
    return salesSeries(reportRows(
        'sales?select=id,sale_number,sale_date,total_amount,payment_method,payment_status,sale_status,customer_id,notes,sale_items(quantity,product_name_snapshot,product_variants(products(name,categories(name))))'
        . '&sale_date=gte.2023-12-31T16:00:00Z&sale_date=lt.2026-12-31T16:00:00Z',$token
    ),...dashboardPeriod());
}
