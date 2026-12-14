<?php

function getManagementNavigationItems(?string $role = null): array
{
    $items = [
        ['label' => 'Dashboard', 'page' => 'dashboard', 'href' => 'index.php'],
        ['label' => 'Products', 'page' => 'products', 'href' => 'products.php'],
        ['label' => 'Catalog Setup', 'page' => 'catalog-setup', 'href' => 'catalog-setup.php'],
        ['label' => 'Categories', 'page' => 'categories', 'href' => 'categories.php'],
        ['label' => 'Category Setup', 'page' => 'category-setup', 'href' => 'category-setup.php'],
        ['label' => 'Inventory', 'page' => 'inventory', 'href' => 'operations.php?module=inventory'],
        ['label' => 'Suppliers', 'page' => 'suppliers', 'href' => 'operations.php?module=suppliers'],
        ['label' => 'Purchase Orders', 'page' => 'purchase-orders', 'href' => 'operations.php?module=purchase-orders'],
        ['label' => 'Sales', 'page' => 'sales', 'href' => 'operations.php?module=sales'],
        ['label' => 'Returns', 'page' => 'returns', 'href' => 'operations.php?module=returns'],
        ['label' => 'Payments', 'page' => 'payments', 'href' => 'operations.php?module=payments'],
        ['label' => 'Customers', 'page' => 'customers', 'href' => 'operations.php?module=customers'],
        ['label' => 'Shipments', 'page' => 'shipments', 'href' => 'operations.php?module=shipping'],
        ['label' => 'Fulfillment Setup', 'page' => 'fulfillment', 'href' => 'fulfillment.php'],
        ['label' => 'Reports', 'page' => 'reports', 'href' => 'reports.php'],
        ['label' => 'Staff', 'page' => 'staff', 'href' => 'staff.php'],
    ];

    if ($role === null) {
        return [];
    }

    $allowedPages = [
        'admin' => null,
        'manager' => [
            'dashboard', 'products', 'catalog-setup', 'categories', 'category-setup', 'inventory',
            'suppliers', 'purchase-orders', 'sales', 'returns',
            'payments', 'customers', 'shipments', 'fulfillment', 'reports'
        ],
        'sales' => ['sales', 'returns', 'payments', 'customers'],
        'inventory' => ['products', 'catalog-setup', 'categories', 'inventory', 'purchase-orders'],
        'customer' => []
    ];

    if (!array_key_exists($role, $allowedPages)) {
        return [];
    }

    if ($allowedPages[$role] === null) {
        return $items;
    }

    return array_values(array_filter(
        $items,
        static function (array $item) use ($allowedPages, $role): bool {
            return in_array($item['page'], $allowedPages[$role], true);
        }
    ));
}
