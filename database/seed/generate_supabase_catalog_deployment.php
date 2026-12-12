<?php

$categories = json_decode(
    file_get_contents(__DIR__ . '/categories.json'),
    true,
    512,
    JSON_THROW_ON_ERROR
);
$products = json_decode(
    file_get_contents(__DIR__ . '/products.json'),
    true,
    512,
    JSON_THROW_ON_ERROR
);
$variants = json_decode(
    file_get_contents(__DIR__ . '/product_variants.json'),
    true,
    512,
    JSON_THROW_ON_ERROR
);

function sqlString(string $value): string
{
    return "'" . str_replace(
        ["'", "\\"],
        ["''", "\\\\"],
        $value
    ) . "'";
}

$lines = [
    '-- KRAHILA fictional catalog deployment',
    '-- Prepared only. DO NOT execute until explicitly approved.',
    '-- Inserts/updates 5 demo categories, 75 demo products, and 375 demo variants.',
    '-- Demo products and categories are inactive. Demo variant stock is 0.',
    '-- No live sales, customers, payments, inventory movements, or shipping records are included.',
    '',
    'BEGIN;',
    '',
    'DO $krahila_catalog_preflight$',
    'BEGIN',
    '  IF to_regclass(\'public.categories\') IS NULL',
    '     OR to_regclass(\'public.products\') IS NULL',
    '     OR to_regclass(\'public.product_variants\') IS NULL',
    '  THEN',
    '    RAISE EXCEPTION \'KRAHILA catalog deployment preflight failed: required tables are missing\';',
    '  END IF;',
    '',
    '  IF NOT EXISTS (',
    '    SELECT 1 FROM information_schema.columns',
    '    WHERE table_schema=\'public\' AND table_name=\'categories\'',
    '      AND column_name IN (\'id\',\'name\',\'description\',\'is_active\',\'created_at\')',
    '    GROUP BY table_name',
    '    HAVING count(DISTINCT column_name)=5',
    '  ) THEN',
    '    RAISE EXCEPTION \'KRAHILA catalog deployment preflight failed: categories schema mismatch\';',
    '  END IF;',
    '',
    '  IF NOT EXISTS (',
    '    SELECT 1 FROM information_schema.columns',
    '    WHERE table_schema=\'public\' AND table_name=\'products\'',
    '      AND column_name IN (',
    '        \'id\',\'category_id\',\'sku\',\'name\',\'brand\',\'description\',',
    '        \'price\',\'image_url\',\'is_active\',\'created_at\',\'updated_at\'',
    '      )',
    '    GROUP BY table_name',
    '    HAVING count(DISTINCT column_name)=11',
    '  ) THEN',
    '    RAISE EXCEPTION \'KRAHILA catalog deployment preflight failed: products schema mismatch\';',
    '  END IF;',
    '',
    '  IF NOT EXISTS (',
    '    SELECT 1 FROM information_schema.columns',
    '    WHERE table_schema=\'public\' AND table_name=\'product_variants\'',
    '      AND column_name IN (',
    '        \'id\',\'product_id\',\'size\',\'color\',\'stock_quantity\',',
    '        \'reorder_level\',\'created_at\'',
    '      )',
    '    GROUP BY table_name',
    '    HAVING count(DISTINCT column_name)=7',
    '  ) THEN',
    '    RAISE EXCEPTION \'KRAHILA catalog deployment preflight failed: product_variants schema mismatch\';',
    '  END IF;',
    'END',
    '$krahila_catalog_preflight$;',
    '',
    '-- Fictional/demo categories',
];

foreach ($categories as $category) {
    $lines[] = sprintf(
        'INSERT INTO public.categories (id, name, description, is_active, created_at)'
        . ' OVERRIDING SYSTEM VALUE VALUES (%d, %s, %s, false, now())'
        . ' ON CONFLICT (id) DO UPDATE SET'
        . ' name = EXCLUDED.name,'
        . ' description = EXCLUDED.description,'
        . ' is_active = false;',
        $category['id'],
        sqlString($category['name']),
        sqlString('Fictional demonstration category. ' . $category['description'])
    );
}

$lines[] = '';
$lines[] = '-- Fictional/demo products';

foreach ($products as $product) {
    $description = trim((string) $product['description']);

    if (!str_contains(strtolower($description), 'demonstration')) {
        $description .= ' Demonstration item only.';
    }

    $imageUrl = '/' . ltrim((string) $product['image_url'], '/');
    $lines[] = sprintf(
        'INSERT INTO public.products ('
        . 'id, category_id, sku, name, brand, description, price,'
        . ' image_url, is_active, created_at, updated_at'
        . ') OVERRIDING SYSTEM VALUE VALUES ('
        . '%d, %d, %s, %s, %s, %s, %s::numeric, %s, false,'
        . ' %s::timestamptz, %s::timestamptz'
        . ') ON CONFLICT (sku) DO UPDATE SET'
        . ' category_id = EXCLUDED.category_id,'
        . ' name = EXCLUDED.name,'
        . ' brand = EXCLUDED.brand,'
        . ' description = EXCLUDED.description,'
        . ' price = EXCLUDED.price,'
        . ' image_url = EXCLUDED.image_url,'
        . ' is_active = false,'
        . ' updated_at = now();',
        $product['id'],
        $product['category_id'],
        sqlString($product['sku']),
        sqlString($product['name']),
        sqlString((string) $product['brand']),
        sqlString($description),
        sqlString((string) $product['price']),
        sqlString($imageUrl),
        sqlString((string) $product['created_at']),
        sqlString((string) $product['created_at'])
    );
}

$lines[] = '';
$lines[] = '-- Fictional/demo variants';
$lines[] = '-- Stock is deliberately zero: these are not available inventory.';

foreach ($variants as $variant) {
    $lines[] = sprintf(
        'INSERT INTO public.product_variants ('
        . 'id, product_id, size, color, stock_quantity, reorder_level, created_at'
        . ') OVERRIDING SYSTEM VALUE VALUES ('
        . '%d, %d, %s, %s, 0, %d, %s::timestamptz'
        . ') ON CONFLICT (product_id, size, color) DO UPDATE SET'
        . ' stock_quantity = 0,'
        . ' reorder_level = EXCLUDED.reorder_level;',
        $variant['id'],
        $variant['product_id'],
        sqlString($variant['size']),
        sqlString($variant['color']),
        (int) $variant['reorder_level'],
        sqlString((string) $variant['created_at'])
    );
}

$lines[] = '';
$lines[] = '-- Deployment verification';
$lines[] = 'DO $krahila_catalog_validation$';
$lines[] = 'DECLARE';
$lines[] = '  v_demo_categories integer;';
$lines[] = '  v_demo_products integer;';
$lines[] = '  v_demo_variants integer;';
$lines[] = '  v_active_demo_products integer;';
$lines[] = '  v_nonzero_demo_stock integer;';
$lines[] = 'BEGIN';
$lines[] = '  SELECT count(*) INTO v_demo_categories';
$lines[] = '  FROM public.categories';
$lines[] = '  WHERE id BETWEEN 1 AND 5;';
$lines[] = '';
$lines[] = '  SELECT count(*) INTO v_demo_products';
$lines[] = '  FROM public.products';
$lines[] = '  WHERE sku LIKE \'KRA-DEMO-%\';';
$lines[] = '';
$lines[] = '  SELECT count(*) INTO v_demo_variants';
$lines[] = '  FROM public.product_variants pv';
$lines[] = '  JOIN public.products p ON p.id=pv.product_id';
$lines[] = '  WHERE p.sku LIKE \'KRA-DEMO-%\';';
$lines[] = '';
$lines[] = '  SELECT count(*) INTO v_active_demo_products';
$lines[] = '  FROM public.products';
$lines[] = '  WHERE sku LIKE \'KRA-DEMO-%\' AND is_active=true;';
$lines[] = '';
$lines[] = '  SELECT count(*) INTO v_nonzero_demo_stock';
$lines[] = '  FROM public.product_variants pv';
$lines[] = '  JOIN public.products p ON p.id=pv.product_id';
$lines[] = '  WHERE p.sku LIKE \'KRA-DEMO-%\' AND pv.stock_quantity<>0;';
$lines[] = '';
$lines[] = '  IF v_demo_categories<>5 OR v_demo_products<>75';
$lines[] = '     OR v_demo_variants<>375 OR v_active_demo_products<>0';
$lines[] = '     OR v_nonzero_demo_stock<>0';
$lines[] = '  THEN';
$lines[] = '    RAISE EXCEPTION';
$lines[] = '      \'KRAHILA catalog deployment validation failed: categories=%, products=%, variants=%, active_demo=%, nonzero_stock=%\',';
$lines[] = '      v_demo_categories, v_demo_products, v_demo_variants,';
$lines[] = '      v_active_demo_products, v_nonzero_demo_stock;';
$lines[] = '  END IF;';
$lines[] = 'END';
$lines[] = '$krahila_catalog_validation$;';
$lines[] = '';
$lines[] = 'COMMIT;';

$migrationPath = __DIR__ . '/../migrations/20261212_deploy_demo_catalog.sql';
file_put_contents(
    $migrationPath,
    implode(PHP_EOL, $lines) . PHP_EOL,
    LOCK_EX
);

echo 'Prepared ' . $migrationPath . PHP_EOL;
