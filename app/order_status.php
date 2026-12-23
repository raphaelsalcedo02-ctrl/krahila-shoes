<?php

declare(strict_types=1);

function krahilaOrderStatuses(): array
{
    return [
        'pending' => 'Pending',
        'confirmed' => 'Confirmed',
        'processing' => 'Processing',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];
}

function krahilaDeliveryStatuses(): array
{
    return [
        'pending' => 'Pending',
        'preparing_for_shipment' => 'Preparing for Shipment',
        'shipped' => 'Shipped',
        'out_for_delivery' => 'Out for Delivery',
        'delivered' => 'Delivered',
        'failed_delivery' => 'Failed Delivery',
        'returned' => 'Returned',
    ];
}

function krahilaPaymentStatuses(): array
{
    return [
        'unpaid' => 'Unpaid',
        'paid' => 'Paid',
        'failed' => 'Failed',
        'refunded' => 'Refunded',
    ];
}

function normalizeOrderStatusValue(?string $orderStatus, ?string $saleStatus = null): string
{
    $candidate = strtolower(trim((string) ($orderStatus ?? '')));
    if (array_key_exists($candidate, krahilaOrderStatuses())) {
        return $candidate;
    }
    $fallback = strtolower(trim((string) ($saleStatus ?? '')));
    if ($fallback === 'completed') {
        return 'completed';
    }
    if ($fallback === 'cancelled' || $fallback === 'refunded') {
        return 'cancelled';
    }
    return 'pending';
}

function normalizeDeliveryStatusValue(?string $deliveryStatus, ?string $saleStatus = null): string
{
    $candidate = strtolower(trim((string) ($deliveryStatus ?? '')));
    if (array_key_exists($candidate, krahilaDeliveryStatuses())) {
        return $candidate;
    }
    if (strtolower(trim((string) ($saleStatus ?? ''))) === 'completed') {
        return 'delivered';
    }
    return 'pending';
}

function normalizePaymentStatusValue(?string $paymentStatus): string
{
    $candidate = strtolower(trim((string) ($paymentStatus ?? '')));
    if ($candidate === 'paid') {
        return 'paid';
    }
    if ($candidate === 'refunded') {
        return 'refunded';
    }
    if ($candidate === 'failed' || $candidate === 'cancelled') {
        return 'failed';
    }
    return 'unpaid';
}

function formatPaymentMethodLabel(?string $method): string
{
    $normalized = strtolower(trim((string) ($method ?? '')));
    return match ($normalized) {
        'cod', 'cash_on_delivery' => 'Cash on Delivery (COD)',
        'cash' => 'Cash',
        'gcash' => 'GCash',
        'maya' => 'Maya',
        'bank_transfer' => 'Bank Transfer',
        'demo_pending' => 'Demo Pending',
        'other', '' => 'Pending / Other',
        default => ucwords(str_replace('_', ' ', $normalized)),
    };
}

function statusBadgeClass(string $status): string
{
    return match (strtolower(trim($status))) {
        'pending', 'unpaid' => 'badge-yellow',
        'confirmed', 'processing', 'preparing_for_shipment', 'shipped' => 'badge-blue',
        'out_for_delivery' => 'badge-purple',
        'delivered', 'completed', 'paid' => 'badge-green',
        'cancelled', 'failed', 'failed_delivery' => 'badge-red',
        'returned', 'refunded' => 'badge-gray',
        default => 'badge-gray',
    };
}

function statusDisplayLabel(string $status, string $type = 'order'): string
{
    $map = match ($type) {
        'delivery' => krahilaDeliveryStatuses(),
        'payment' => krahilaPaymentStatuses(),
        default => krahilaOrderStatuses(),
    };

    return $map[$status] ?? ucwords(str_replace('_', ' ', $status));
}

function customerTrackingSteps(string $orderStatus, string $deliveryStatus): array
{
    $steps = [
        ['key' => 'placed', 'label' => 'Order Placed'],
        ['key' => 'confirmed', 'label' => 'Confirmed'],
        ['key' => 'preparing', 'label' => 'Preparing'],
        ['key' => 'shipped', 'label' => 'Shipped'],
        ['key' => 'out_for_delivery', 'label' => 'Out for Delivery'],
        ['key' => 'delivered', 'label' => 'Delivered'],
    ];

    $halted = in_array($orderStatus, ['cancelled'], true)
        || in_array($deliveryStatus, ['failed_delivery', 'returned'], true);

    $activeIndex = 0;
    if ($deliveryStatus === 'delivered' || $orderStatus === 'completed') {
        $activeIndex = 5;
    } elseif ($deliveryStatus === 'out_for_delivery') {
        $activeIndex = 4;
    } elseif ($deliveryStatus === 'shipped') {
        $activeIndex = 3;
    } elseif ($deliveryStatus === 'preparing_for_shipment' || $orderStatus === 'processing') {
        $activeIndex = 2;
    } elseif ($orderStatus === 'confirmed') {
        $activeIndex = 1;
    }

    foreach ($steps as $index => &$step) {
        if ($halted) {
            $step['state'] = $index === 0 ? 'done' : 'halted';
        } elseif ($index < $activeIndex) {
            $step['state'] = 'done';
        } elseif ($index === $activeIndex) {
            $step['state'] = 'current';
        } else {
            $step['state'] = 'upcoming';
        }
    }
    unset($step);

    return [
        'steps' => $steps,
        'halted' => $halted,
        'halt_label' => $orderStatus === 'cancelled'
            ? 'Cancelled'
            : statusDisplayLabel($deliveryStatus, 'delivery'),
    ];
}
