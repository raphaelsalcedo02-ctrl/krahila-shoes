<?php
/**
 * Loads KRAHILA 2024–2026 demo analytics for the admin dashboard.
 * Requires app/supabase_client.php to be loaded by the caller.
 */
function getManagementDemoAnalytics(?string $accessToken): array
{
    $monthlySales = [];
    $start = new DateTimeImmutable('2024-01-01');

    for ($month = 0; $month < 36; $month++) {
        $date = $start->modify('+' . $month . ' months');
        $key = $date->format('Y-m');
        $monthlySales[$key] = [
            'label' => $date->format('M y'),
            'revenue' => 0.0,
            'orders' => 0,
        ];
    }

    $customerCount = null;
    $salesCount = null;
    $totalProjected = 0.0;

    if (is_string($accessToken) && $accessToken !== '') {
        try {
            $salesResponse = supabaseRequest(
                'GET',
                'sales?select=sale_number,sale_date,total_amount,notes&sale_number=like.DEMO-*'
                    . '&order=sale_date.asc&limit=2000',
                null,
                $accessToken,
                20
            );

            $salesRows = $salesResponse['data'] ?? null;
            if (
                (int) ($salesResponse['status'] ?? 0) >= 200 &&
                (int) ($salesResponse['status'] ?? 0) < 300 &&
                is_array($salesRows)
            ) {
                $salesCount = 0;
                foreach ($salesRows as $sale) {
                    if (!is_array($sale) || !is_string($sale['sale_date'] ?? null)) {
                        continue;
                    }

                    try {
                        $saleDate = new DateTimeImmutable($sale['sale_date']);
                    } catch (Throwable $exception) {
                        continue;
                    }

                    $key = $saleDate->format('Y-m');
                    if (!isset($monthlySales[$key])) {
                        continue;
                    }

                    $amount = is_numeric($sale['total_amount'] ?? null)
                        ? (float) $sale['total_amount']
                        : 0.0;
                    $monthlySales[$key]['revenue'] += $amount;
                    $monthlySales[$key]['orders']++;
                    $totalProjected += $amount;
                    $salesCount++;
                }
            }

            // Read customer rows only after the admin/manager RLS policy is installed.
            $customersResponse = supabaseRequest(
                'GET',
                'customers?select=id,email,created_at&order=created_at.asc&limit=2000',
                null,
                $accessToken,
                20
            );
            $customerRows = $customersResponse['data'] ?? null;
            if (
                (int) ($customersResponse['status'] ?? 0) >= 200 &&
                (int) ($customersResponse['status'] ?? 0) < 300 &&
                is_array($customerRows)
            ) {
                $customerCount = 0;
                foreach ($customerRows as $customer) {
                    $email = is_array($customer) ? ($customer['email'] ?? '') : '';
                    if (is_string($email) && preg_match('/^demo\.customer\d+@example\.test$/', $email)) {
                        $customerCount++;
                    }
                }
            }
        } catch (Throwable $exception) {
            error_log('KRAHILA demo analytics read failed: ' . $exception->getMessage());
        }
    }

    return [
        'monthly' => $monthlySales,
        'customer_count' => $customerCount,
        'sales_count' => $salesCount,
        'projected_total' => $totalProjected,
    ];
}
