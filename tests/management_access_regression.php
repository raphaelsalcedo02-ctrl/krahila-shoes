<?php
declare(strict_types=1);

/**
 * Regression checks for KRAHILA management access.
 *
 * Run from the repository root:
 *   php tests/management_access_regression.php
 *
 * This test checks the application's declared role/navigation policy. It
 * does not contact Supabase or modify staff accounts or business records.
 */

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/management_navigation.php';
require_once __DIR__ . '/../app/management_operations.php';

function assertManagementPolicy(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }

    fwrite(STDOUT, 'PASS: ' . $message . "\n");
}

$expectedAdminPages = [
    'dashboard',
    'products',
    'categories',
    'inventory',
    'suppliers',
    'purchase-orders',
    'sales',
    'returns',
    'payments',
    'customers',
    'shipments',
    'reports',
    'staff'
];

$adminPages = array_column(getManagementNavigationItems('admin'), 'page');
assertManagementPolicy(
    $adminPages === $expectedAdminPages,
    'admin retains navigation access to all 13 management areas'
);

$managerPages = array_column(getManagementNavigationItems('manager'), 'page');
assertManagementPolicy(
    in_array('reports', $managerPages, true) &&
    !in_array('staff', $managerPages, true),
    'manager can access operational reports but not staff administration'
);

$salesPages = array_column(getManagementNavigationItems('sales'), 'page');
assertManagementPolicy(
    $salesPages === ['sales', 'returns', 'payments', 'customers'],
    'sales role remains limited to its four assigned work areas'
);

$inventoryPages = array_column(getManagementNavigationItems('inventory'), 'page');
assertManagementPolicy(
    $inventoryPages === ['products', 'categories', 'inventory', 'purchase-orders'],
    'inventory role remains limited to catalog and stock work areas'
);

assertManagementPolicy(
    getManagementNavigationItems('customer') === [],
    'customer accounts receive no staff management navigation'
);

assertManagementPolicy(
    normalizeKrahilaRole(' ADMIN ') === 'admin',
    'admin role normalization preserves the administrator role'
);

assertManagementPolicy(
    normalizeKrahilaRole('manager') === 'manager' &&
    normalizeKrahilaRole('sales') === 'sales' &&
    normalizeKrahilaRole('inventory') === 'inventory' &&
    normalizeKrahilaRole('customer') === 'customer',
    'all supported KRAHILA roles remain recognized'
);

assertManagementPolicy(
    normalizeKrahilaRole('owner') === null &&
    normalizeKrahilaRole(['admin']) === null,
    'unknown and malformed roles fail closed'
);

$supplierCreate = validateManagementSupplierAction(['action' => 'create']);
$supplierUpdate = validateManagementSupplierAction([
    'action' => 'update',
    'supplier_id' => '42'
]);
$supplierInvalidId = validateManagementSupplierAction([
    'action' => 'update',
    'supplier_id' => ['42']
]);
$supplierInvalidAction = validateManagementSupplierAction([
    'action' => ['update']
]);
assertManagementPolicy(
    $supplierCreate['ok'] === true &&
    $supplierCreate['action'] === 'create' &&
    $supplierCreate['supplier_id'] === null,
    'supplier creation accepts only the explicit create action'
);
assertManagementPolicy(
    $supplierUpdate['ok'] === true &&
    $supplierUpdate['action'] === 'update' &&
    $supplierUpdate['supplier_id'] === 42,
    'supplier update accepts a validated positive integer ID'
);
assertManagementPolicy(
    $supplierInvalidId['ok'] === false &&
    $supplierInvalidAction['ok'] === false,
    'supplier update rejects malformed IDs and non-string actions'
);

$modules = getManagementOperationsModules();
assertManagementPolicy(
    count($modules) === 8,
    'all eight configured operations modules remain registered'
);

foreach ($modules as $moduleId => $module) {
    $roles = $module['allowed_roles'] ?? [];
    assertManagementPolicy(
        is_array($roles) && in_array('admin', $roles, true),
        'admin retains access to the ' . $moduleId . ' operations module'
    );
    assertManagementPolicy(
        !in_array('customer', $roles, true),
        'customer role cannot access the ' . $moduleId . ' operations module'
    );
}

$directRoutePolicies = [
    'index.php' => ['admin', 'manager'],
    'products.php' => ['admin', 'manager', 'inventory'],
    'categories.php' => ['admin', 'manager', 'inventory'],
    'reports.php' => ['admin', 'manager'],
    'staff.php' => ['admin']
];

foreach ($directRoutePolicies as $route => $expectedRoles) {
    $path = __DIR__ . '/../public/management/' . $route;
    $source = file_get_contents($path);
    assertManagementPolicy(
        is_string($source) &&
        preg_match('/requireManagementAccess\s*\(\s*\[([^\]]+)\]\s*\)\s*;/', $source, $matches) === 1,
        $route . ' enforces a route-level authorization guard'
    );

    preg_match_all('/[\'"]([a-z_]+)[\'"]/', $matches[1], $roleMatches);
    $guardPosition = strpos($source, 'requireManagementAccess');
    $outputPosition = strpos($source, '<!DOCTYPE html>');
    assertManagementPolicy(
        $guardPosition !== false &&
        ($outputPosition === false || $guardPosition < $outputPosition),
        $route . ' checks authorization before rendering a response'
    );
    assertManagementPolicy(
        ($roleMatches[1] ?? []) === $expectedRoles,
        $route . ' preserves its explicit role access policy'
    );
}

$dashboardSource = file_get_contents(
    __DIR__ . '/../public/management/index.php'
);
assertManagementPolicy(
    is_string($dashboardSource) &&
    strpos($dashboardSource, 'Product variants') !== false &&
    strpos($dashboardSource, 'stock quantities are not calculated') !== false &&
    strpos($dashboardSource, 'Demo low-stock variants') === false,
    'dashboard labels variant totals accurately without claiming to calculate low stock'
);
assertManagementPolicy(
    is_string($dashboardSource) &&
    strpos($dashboardSource, "1,000+ means the cap was reached") !== false,
    'dashboard count cards disclose the 1,001-row result cap'
);

$operationsRoute = file_get_contents(
    __DIR__ . '/../public/management/operations.php'
);
assertManagementPolicy(
    is_string($operationsRoute) &&
    strpos($operationsRoute, "requireManagementAccess(\$module['allowed_roles']);") !== false &&
    strpos($operationsRoute, 'requireManagementAccess') <
        strpos($operationsRoute, 'loadManagementOperationsRows'),
    'operations route checks the selected module role before loading its workspace'
);

assertManagementPolicy(
    is_string($operationsRoute) &&
    strpos($operationsRoute, 'OPERATIONS / CONTROLLED WORKFLOWS') !== false &&
    strpos($operationsRoute, 'Protected operations workspace') !== false &&
    strpos($operationsRoute, 'Changes are not available from this page.') === false,
    'operations page copy accurately distinguishes guarded actions from read-only views'
);
$csrfCheckPosition = strpos($operationsRoute, 'verifyCsrfToken($csrfToken)');
$invalidModulePosition = strpos($operationsRoute, 'elseif ($invalidModule)');
assertManagementPolicy(
    strpos($operationsRoute, '$load = !$invalidModule') !== false &&
    $invalidModulePosition !== false &&
    $csrfCheckPosition !== false &&
    $invalidModulePosition > $csrfCheckPosition,
    'invalid operations modules cannot load inventory data or reach write handlers'
);
$mutationCalls = [
    'updateManagementSupplier(',
    'createManagementSupplier(',
    'adjustManagementVariantStock(',
    'createManagementStaffSale(',
    'createManagementSalesReturn(',
    'receiveManagementPurchaseOrder(',
    'recordManagementSalesPayment('
];
assertManagementPolicy(
    $csrfCheckPosition !== false,
    'operations POST requests validate a CSRF token'
);
foreach ($mutationCalls as $mutationCall) {
    $mutationPosition = strpos($operationsRoute, $mutationCall);
    assertManagementPolicy(
        $mutationPosition !== false && $mutationPosition > $csrfCheckPosition,
        'CSRF validation precedes ' . $mutationCall . ' mutations'
    );
}

$managementLayout = file_get_contents(
    __DIR__ . '/../app/management_layout.php'
);
$logoutRoute = file_get_contents(
    __DIR__ . '/../public/logout.php'
);
assertManagementPolicy(
    is_string($managementLayout) &&
    strpos($managementLayout, 'name="csrf_token"') !== false &&
    is_string($logoutRoute) &&
    strpos($logoutRoute, 'verifyCsrfToken($_POST[\'csrf_token\'] ?? null)') !== false,
    'management logout form and logout endpoint both enforce CSRF protection'
);

echo "PASS: KRAHILA management access regression checks completed.\n";
