<?php

function getManagementNavigationItems(?string $role = null): array
{
    $items = [
        ['label' => 'Dashboard', 'page' => 'dashboard', 'href' => 'index.php'],
        ['label' => 'Orders', 'page' => 'orders', 'href' => 'orders.php'],
        ['label' => 'Products', 'page' => 'products', 'href' => 'products.php'],
        ['label' => 'Categories', 'page' => 'categories', 'href' => 'categories.php'],
        ['label' => 'Inventory', 'page' => 'inventory', 'href' => 'operations.php?module=inventory'],
        ['label' => 'Suppliers', 'page' => 'suppliers', 'href' => 'operations.php?module=suppliers'],
        ['label' => 'Purchase Orders', 'page' => 'purchase-orders', 'href' => 'operations.php?module=purchase-orders'],
        ['label' => 'Sales', 'page' => 'sales', 'href' => 'sales.php'],
        ['label' => 'Returns', 'page' => 'returns', 'href' => 'operations.php?module=returns'],
        ['label' => 'Payments', 'page' => 'payments', 'href' => 'operations.php?module=payments'],
        ['label' => 'Customers', 'page' => 'customers', 'href' => 'operations.php?module=customers'],
        ['label' => 'Shipments', 'page' => 'shipments', 'href' => 'operations.php?module=shipping'],
        ['label' => 'Reports', 'page' => 'reports', 'href' => 'reports.php'],
        ['label' => 'Staff', 'page' => 'staff', 'href' => 'staff.php'],
    ];

    require_once __DIR__.'/presentation.php';
    if (presentationEnabled()) $items[]=['label'=>'School simulation','page'=>'simulation','href'=>'simulation.php'];
    foreach (['expenses'=>'Expenses','profit'=>'Profit and Loss','notifications'=>'Notifications','audit'=>'Audit Logs'] as $key=>$label) {
        $items[]=['page'=>$key,'label'=>$label,'href'=>'office.php?area='.$key];
    }
    $items[]=['page'=>'pos','label'=>'Point of Sale','href'=>'pos.php'];
    $groups=[
        'Overview'=>['dashboard'],
        'Sales and Operations'=>['orders','sales','pos','payments','returns','shipments','simulation'],
        'Products and Inventory'=>['products','categories','inventory','suppliers','purchase-orders'],
        'Financial Management'=>['expenses','profit','reports'],
        'Administration'=>['customers','staff','notifications','audit']
    ];
    $lookup=array_column($items,null,'page');
    $items=[];
    foreach ($groups as $group=>$pages) foreach ($pages as $key) {
        if (isset($lookup[$key])) $items[]=$lookup[$key]+['section'=>$group];
    }
    if ($role === null) {
        return [];
    }

    $allowedPages = [
        'admin' => null,
        'manager' => ['simulation','pos','expenses','profit','notifications',
            'dashboard', 'orders', 'products', 'categories', 'inventory',
            'suppliers', 'purchase-orders', 'sales', 'returns',
            'payments', 'customers', 'shipments', 'reports'
        ],
        'sales' => ['simulation','pos','orders', 'sales', 'returns', 'payments', 'customers'],
        'inventory' => ['simulation','products', 'categories', 'inventory', 'purchase-orders'],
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
