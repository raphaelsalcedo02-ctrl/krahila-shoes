<?php
declare(strict_types=1);

/**
 * Ensures authentication role normalization continues to recognize admin.
 * This is a local helper test; it does not call Supabase or change user roles.
 */
require_once __DIR__ . '/../app/auth.php';

function assertKrahilaRole(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }

    fwrite(STDOUT, 'PASS: ' . $message . "\n");
}

assertKrahilaRole(
    normalizeKrahilaRole('admin') === 'admin' &&
    normalizeKrahilaRole(' ADMIN ') === 'admin',
    'administrator role remains recognized after normalization'
);
assertKrahilaRole(
    normalizeKrahilaRole('manager') === 'manager' &&
    normalizeKrahilaRole('sales') === 'sales' &&
    normalizeKrahilaRole('inventory') === 'inventory' &&
    normalizeKrahilaRole('customer') === 'customer',
    'all existing customer and staff roles remain recognized'
);
assertKrahilaRole(
    normalizeKrahilaRole('unknown') === null &&
    normalizeKrahilaRole(['admin']) === null,
    'unknown and malformed roles continue to fail closed'
);

echo "PASS: KRAHILA administrator role regression checks completed.\n";
