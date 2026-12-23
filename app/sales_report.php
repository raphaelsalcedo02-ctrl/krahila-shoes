<?php
declare(strict_types=1);
require_once __DIR__.'/management_analytics.php';

const SALES_SOURCES = ['history'=>'Historical simulation','web'=>'Web demonstration','customer'=>'Customer sales'];
const SALES_STATES = ['paid','unpaid','partially_paid','partially_refunded','refunded','cancelled','unverified'];

function salesRecords(string $token): Generator
{
    $query = 'sales?select=id,sale_number,sale_date,customer_id,subtotal,discount,shipping_total,total_amount,'
        .'payment_method,payment_status,sale_status,order_status,delivery_status,notes,customers(full_name),'
        .'payments(id,payment_reference,payment_method,status,amount,paid_at),'
        .'sale_items(id,variant_id,quantity,unit_price,line_total,product_name_snapshot,sku_snapshot,size_snapshot,color_snapshot,'
        .'product_variants(size,color,products(sku,name,categories(name)))),'
        .'sales_returns(return_number,status,sales_return_items(sale_item_id,quantity_returned))';
    $seen = [];
    foreach (reportRows($query, $token) as $sale) {
        if (isset($seen[$sale['id']])) continue;
        $seen[$sale['id']] = true;
        yield normalizeSale($sale);
    }
}

function normalizeSale(array $sale): array
{
    $ledger = salesLedger($sale);
    $date = (new DateTimeImmutable($sale['sale_date']))->setTimezone(new DateTimeZone('Asia/Manila'));
    $customer = $sale['customers']['full_name'] ?? ($sale['customer_id'] ? 'Customer #'.$sale['customer_id'] : 'Walk-in');
    $returned = [];
    foreach ($sale['sales_returns'] ?? [] as $return) {
        if ($return['status'] !== 'completed') continue;
        foreach ($return['sales_return_items'] as $line) {
            $id = $line['sale_item_id'];
            $returned[$id] = ($returned[$id] ?? 0) + (int)$line['quantity_returned'];
        }
    }
    $lines = [];
    foreach ($sale['sale_items'] as $item) {
        $variant = $item['product_variants'] ?? [];
        $product = $variant['products'] ?? [];
        $name = $item['product_name_snapshot'] ?: ($product['name'] ?? 'Archived item');
        $lines[] = [
            'name'=>$name, 'sku'=>$item['sku_snapshot'] ?? $product['sku'] ?? '',
            'option'=>trim(($item['color_snapshot'] ?? $variant['color'] ?? '').' '.($item['size_snapshot'] ?? $variant['size'] ?? '')),
            'category'=>$product['categories']['name'] ?? 'Unclassified',
            'qty'=>(int)$item['quantity'], 'returned'=>$returned[$item['id']] ?? 0,
            'unit'=>salesCents($item['unit_price']), 'amount'=>salesCents($item['line_total'])
        ];
    }
    $value = match ($ledger['source']) {
        'history'=>$ledger['total'],
        'web'=>$ledger['net'],
        default=>$ledger['revenue']
    };
    // Allocate discounts, shipping and refunds proportionally without losing centavos.
    $weight = array_sum(array_column($lines,'amount'));
    $allocated = $running = 0;
    foreach ($lines as $i=>$line) {
        $running += $line['amount'];
        $to = $weight ? (int)round($value * ($running / $weight)) : 0;
        $lines[$i]['share'] = $to - $allocated;
        $allocated = $to;
    }
    $stamp = $date->format('Y-m-d H:i');
    return compact('sale','stamp','customer','ledger','lines','value');
}

function salesChannel(array $s):string {
    if (str_starts_with($s['sale_number'],'POS-')) return 'pos';
    if (salesSource($s)==='history') return 'simulation';
    return 'online';
}

function salesFilters(array $input): array
{
    $out = [];
    foreach (['source','year','month','from','until','category','status','channel','q'] as $key) {
        $out[$key] = is_string($input[$key] ?? null) ? trim(substr($input[$key],0,120)) : '';
    }
    if (!isset(SALES_SOURCES[$out['source']])) $out['source']='history';
    foreach (['from','until'] as $field) {
        $date = $out[$field];
        if ($date !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)
            || !checkdate((int)substr($date,5,2),(int)substr($date,8),(int)substr($date,0,4)))) {
            throw new InvalidArgumentException('Invalid date');
        }
    }
    if (($out['until'] && $out['from'] > $out['until'])
        || ($out['year']!=='' && !preg_match('/^20\d{2}$/D',$out['year']))
        || ($out['month']!=='' && !preg_match('/^(0[1-9]|1[012])$/D',$out['month']))
        || ($out['status']!=='' && !in_array($out['status'], SALES_STATES,true))) {
        throw new InvalidArgumentException('Invalid filters');
    }
    return $out;
}

function salesMatch(array $row, array $f): bool
{
    $s=$row['sale'];
    $day=substr($row['stamp'],0,10);
    if ((!empty($f['channel']) && salesChannel($s)!==$f['channel']) || $row['ledger']['source'] !== $f['source']
        || ($f['year'] && substr($day,0,4)!==$f['year'])
        || ($f['month'] && substr($day,5,2)!==$f['month'])
        || ($f['from'] && $day<$f['from']) || ($f['until'] && $day>$f['until'])
        || ($f['status'] && $row['ledger']['status']!==$f['status'])
        || ($f['category'] && !in_array($f['category'],array_column($row['lines'],'category'),true))) return false;
    $fields=[$s['id'],$s['sale_number'],$row['customer'],$s['payment_method']];
    foreach ($row['lines'] as $line) array_push($fields,$line['name'],$line['sku'],$line['option']);
    return stripos(implode(' ', $fields), $f['q']) !== false;
}

function salesSummary(array $rows, array $filters, int $focus): array
{
    $annual = array_fill_keys(range(2024,max(2026,$focus)),0);
    $monthly = array_fill_keys(range(1,12),0);
    $statuses=$categories=$products=$units=[];
    $total=$count=$recognized=0;
    $records=[];
    foreach ($rows as $row) {
        if (!salesMatch($row,$filters)) continue;
        $value = $row['value'];
        $lines = $row['lines'];
        if ($filters['category']) {
            $lines=array_filter($lines, fn($line)=>$line['category']===$filters['category']);
            $value=array_sum(array_column($lines,'share'));
        }
        $records[]=$row + ['selected'=>$value];
        $year=(int)substr($row['stamp'],0,4);
        $month=(int)substr($row['stamp'],5,2);
        $total+=$value;
        $count++;
        $annual[$year]=($annual[$year]??0)+$value;
        if ($year===$focus) $monthly[$month]+=$value;
        $status=$row['ledger']['status'];
        $statuses[$status]=($statuses[$status]??0)+1;
        if (!$value) continue;
        $recognized++;
        if (!$lines) $categories['Unclassified']=($categories['Unclassified']??0)+$value;
        foreach ($lines as $line) {
            $qty=max(0,$line['qty']-$line['returned']);
            $category=$line['category'];
            $product=$line['name'];
            $categories[$category]=($categories[$category]??0)+$line['share'];
            if ($qty) {
                $products[$product]=($products[$product]??0)+$qty;
                $units[$category]=($units[$category]??0)+$qty;
            }
        }
    }
    arsort($products);
    arsort($categories);
    arsort($units);
    usort($records,fn($a,$b)=>[$b['stamp'],$b['sale']['id']] <=> [$a['stamp'],$a['sale']['id']]);
    $average=$recognized ? (int)round($total/$recognized) : 0;
    return compact('records','count','total','average','recognized','annual','monthly','statuses','categories','products','units');
}

function salesGrowth(int $current, int $previous): ?float
{
    return $previous > 0 ? round(100*($current-$previous)/$previous,1) : null;
}

function salesMoney(int $cents): string
{
    return '₱'.number_format($cents/100,2);
}

function exportSales(array $records): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="krahila-transactions.csv"');
    $out=fopen('php://output','w');
    fwrite($out,"\xEF\xBB\xBF");
    fputcsv($out,['ID','Transaction','Source','Channel','Manila time','Customer','Items (units x PHP unit price)','Units','Total PHP','Filtered value PHP','Verified revenue PHP','Method','Payment','Delivery','Order'],escape:'');
    foreach ($records as $row) {
        $s=$row['sale'];
        $lines=array_map(fn($i)=>$i['name'].' '.$i['option'].' ('.$i['qty'].' x '.number_format($i['unit']/100,2,'.','').')',$row['lines']);
        $fields=[$s['id'],$s['sale_number'],SALES_SOURCES[$row['ledger']['source']],salesChannel($s),$row['stamp'],$row['customer'],
            implode(' | ',$lines),array_sum(array_column($row['lines'],'qty')),
            number_format($row['ledger']['total']/100,2,'.',''),number_format($row['selected']/100,2,'.',''),
            number_format($row['ledger']['revenue']/100,2,'.',''),$s['payment_method'],$row['ledger']['status'],$s['delivery_status'],$s['order_status']];
        foreach ($fields as &$cell) {
            if (preg_match('/^[\s\x00-\x1f]*[=+@-]/',(string)$cell)) $cell="'".$cell;
        }
        unset($cell);
        fputcsv($out,$fields,escape:'');
    }
    fclose($out);
}
