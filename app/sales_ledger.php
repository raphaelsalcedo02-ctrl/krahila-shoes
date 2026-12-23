<?php
declare(strict_types=1);

function salesCents($amount): int
{
    return (int)round((float)$amount * 100);
}

function salesSource(array $sale): string
{
    $number = $sale['sale_number'] ?? '';
    if (str_starts_with($number, 'KRA-DEMO-WEB-')) return 'web';
    if (preg_match('/^(KRA-)?DEMO-/i', $number)
        || preg_match('/^(?:synthetic\b|\[DEMO DATA\])/i', trim($sale['notes'] ?? ''))
        || str_starts_with($sale['payment_method'] ?? '', 'demo')) return 'history';
    return 'customer';
}

// A payment status alone is not evidence that money changed hands.
function salesLedger(array $sale): array
{
    $source = salesSource($sale);
    $total = max(0, salesCents($sale['total_amount']));
    $received = $refund = 0;
    $seen = [];
    foreach ($sale['payments'] ?? [] as $payment) {
        $key = trim((string)($payment['payment_reference'] ?? ''));
        $key = $key === '' ? 'id:'.$payment['id'] : 'ref:'.$key;
        if (isset($seen[$key])) continue;
        $seen[$key] = true;
        $amount = max(0, salesCents($payment['amount']));
        if ($payment['status'] === 'completed' && !empty($payment['paid_at'])) $received += $amount;
        if ($payment['status'] === 'refunded') $refund += $amount;
    }
    $cancelled = ($sale['sale_status'] ?? '') === 'cancelled' || ($sale['order_status'] ?? '') === 'cancelled';
    $refunded = ($sale['sale_status'] ?? '') === 'refunded' || ($sale['payment_status'] ?? '') === 'refunded';
    if (($sale['payment_status'] ?? '') === 'cancelled' && !$refund) $cancelled = true;
    $net = $cancelled || $refunded ? 0 : max(0, min($total, $received) - $refund);
    $completed = ($sale['sale_status'] ?? '') === 'completed' || ($sale['order_status'] ?? '') === 'completed';
    if ($cancelled) $status = 'cancelled';
    elseif ($refunded || ($refund && !$net)) $status = 'refunded';
    elseif ($refund) $status = 'partially_refunded';
    elseif ($net && $net === $total) $status = 'paid';
    elseif ($net) $status = 'partially_paid';
    elseif (($sale['payment_status'] ?? '') === 'paid') $status = 'unverified';
    else $status = 'unpaid';
    $collected = $source === 'customer' ? $net : 0;
    $revenue = $completed ? $collected : 0;
    $outstanding = $source === 'customer' && !$cancelled && !$refunded && !$refund
        ? max(0, $total - $received) : 0;
    return compact('source','status','total','received','refund','net','collected','revenue','outstanding','completed');
}
