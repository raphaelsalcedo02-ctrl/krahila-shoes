<?php
if (PHP_SAPI !== 'cli') exit;
putenv('KRAHILA_CATALOG_SIZE=75');

require_once __DIR__ . '/../../app/demo_catalog.php';

$products = getDemoCatalogProducts();
$imagesDirectory = __DIR__ . '/../../public/assets/images';
$manifest = [];
$countsByCurrentImage = [];
$imageDescriptions = [
    'assets/images/ivory-leather-sneakers.jpg' =>
        'Existing 1000x750 ivory/neutral low-top sneaker photograph',
    'assets/images/urban-running-shoes.jpg' =>
        'Existing 1000x750 urban athletic/running shoe photograph',
    'assets/images/casual-slip-ons.jpg' =>
        'Existing 1000x750 blue casual loafer/slip-on photograph',
    'assets/images/sport-trainers.jpg' =>
        'Existing 1000x750 sport trainer photograph',
    'assets/images/Krahila Ivory Leather Sneaker.png' =>
        'Existing 1536x1024 ivory sneaker photograph'
];

foreach ($products as $product) {
    $image = $product['image'];

    if ($image !== null) {
        $countsByCurrentImage[$image] =
            ($countsByCurrentImage[$image] ?? 0) + 1;
    }
}

foreach ($products as $index => $product) {
    $image = $product['image'];
    $requiredDescription = '';

    if ($product['category_id'] === 'sneakers') {
        $requiredDescription =
            'Distinct square photograph of ' . $product['name']
            . ', a sneaker appropriate to its listed name and color options';
    } elseif ($product['category_id'] === 'casual-shoes') {
        $requiredDescription =
            'Distinct square photograph of ' . $product['name']
            . ', casual footwear appropriate to its listed style';
    } elseif ($product['category_id'] === 'formal-shoes') {
        $requiredDescription =
            'Distinct square photograph of ' . $product['name']
            . ', an appropriate formal dress shoe, loafer, Oxford, Derby, monk strap, or wholecut';
    } elseif ($product['category_id'] === 'sports-shoes') {
        $requiredDescription =
            'Distinct square photograph of ' . $product['name']
            . ', athletic footwear appropriate to its listed use';
    } else {
        $requiredDescription =
            'Distinct square photograph of ' . $product['name']
            . ', an appropriate sandal style';
    }

    if ($image === null) {
        $currentStatus = 'missing_actual_product_image';
        $currentAssetDescription = 'No existing suitable photograph assigned';
    } elseif (!is_file(__DIR__ . '/../../public/' . $image)) {
        $currentStatus = 'missing_file';
        $currentAssetDescription = 'Assigned path does not exist';
    } else {
        $reuseCount = $countsByCurrentImage[$image] ?? 0;
        if (isset($imageDescriptions[$image])) {
            $currentStatus = $reuseCount > 1
                ? 'existing_shared_photograph'
                : 'existing_real_photograph';
            $currentAssetDescription = $imageDescriptions[$image];
        } elseif (
            (str_ends_with(strtolower($image), '.svg') ||
                str_ends_with(strtolower($image), '.png')) &&
            str_contains($image, '/products/')
        ) {
            $currentStatus = 'existing_distinct_preview_asset';
            $currentAssetDescription =
                'Distinct 1000x1000 labeled neutral product preview PNG';
        } else {
            $currentStatus = $reuseCount > 1
                ? 'existing_shared_image'
                : 'existing_single_use_image';
            $currentAssetDescription =
                $imageDescriptions[$image] ?? 'Existing photograph';
        }
    }

    $manifest[] = [
        'product_id' => $product['id'],
        'sku' => $product['sku'],
        'product_name' => $product['name'],
        'brand' => $product['brand'],
        'category_id' => $product['category_id'],
        'category_name' => $product['category_name'],
        'current_image_path' => $image,
        'current_asset_description' => $currentAssetDescription,
        'current_asset_status' => $currentStatus,
        'shared_by_product_count' =>
            $image === null ? 0 : ($countsByCurrentImage[$image] ?? 0),
        'required_distinct_image_description' => $requiredDescription,
        'recommended_image_filename' =>
            in_array($currentStatus, [
                'existing_real_photograph',
                'existing_shared_photograph'
            ], true)
                ? basename($image)
                : 'NEW_DISTINCT_ASSET_REQUIRED',
        'image_asset_ready' => in_array($currentStatus, [
            'existing_real_photograph',
            'existing_shared_photograph',
            'existing_distinct_preview_asset'
        ], true)
    ];
}

$json = json_encode(
    $manifest,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
);

if ($json === false) {
    throw new RuntimeException('Could not encode product image manifest.');
}

file_put_contents(
    $imagesDirectory . '/product-image-manifest.json',
    $json . PHP_EOL
);

$csv = fopen(
    $imagesDirectory . '/product-image-manifest.csv',
    'wb'
);

if ($csv === false) {
    throw new RuntimeException('Could not create product image manifest CSV.');
}

fputcsv(
    $csv,
    array_keys($manifest[0]),
    ',',
    '"',
    ''
);

foreach ($manifest as $row) {
    fputcsv(
        $csv,
        [
            $row['product_id'],
            $row['sku'],
            $row['product_name'],
            $row['brand'],
            $row['category_id'],
            $row['category_name'],
            $row['current_image_path'] ?? '',
            $row['current_asset_description'],
            $row['current_asset_status'],
            $row['shared_by_product_count'],
            $row['required_distinct_image_description'],
            $row['recommended_image_filename'],
            $row['image_asset_ready'] ? 'true' : 'false'
        ],
        ',',
        '"',
        ''
    );
}

fclose($csv);

$existingImageFiles = array_values(array_filter(
    array_map(
        static function (string $path): string {
            return basename($path);
        },
        glob($imagesDirectory . '/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: []
    ),
    static function (string $filename): bool {
        return strcasecmp($filename, 'asset-reference-plan.md') !== 0;
    }
));

$productsWithRealPhotographs = array_values(array_filter(
    $manifest,
    static function (array $row): bool {
        return in_array($row['current_asset_status'], [
            'existing_real_photograph',
            'existing_shared_photograph'
        ], true);
    }
));
$productsWithPreviewAssets = array_values(array_filter(
    $manifest,
    static function (array $row): bool {
        return $row['current_asset_status'] === 'existing_distinct_preview_asset';
    }
));

$audit = [
    'audit_type' => 'actual_existing_asset_diversity',
    'products_audited' => count($products),
    'existing_product_photograph_files' => [
        'ivory-leather-sneakers.jpg',
        'urban-running-shoes.jpg',
        'casual-slip-ons.jpg',
        'sport-trainers.jpg',
        'Krahila Ivory Leather Sneaker.png'
    ],
    'distinct_real_product_photographs_required' => count($products),
    'actual_ready_distinct_product_assets' =>
        count($productsWithRealPhotographs) + count($productsWithPreviewAssets),
    'actual_ready_asset_type' =>
        'existing photographs and distinct labeled neutral preview PNGs',
    'real_product_photographs_ready' => count($productsWithRealPhotographs),
    'remaining_real_photographs_required' =>
        count($products) - count($productsWithRealPhotographs),
    'products_using_existing_shared_images' =>
        count(array_filter(
            $manifest,
            static function (array $row): bool {
                return in_array($row['current_asset_status'], [
                    'existing_shared_image',
                    'existing_shared_photograph'
                ], true);
            }
        )),
    'products_with_distinct_preview_assets' =>
        count($productsWithPreviewAssets),
    'products_with_missing_actual_images' =>
        count(array_filter(
            $manifest,
            static function (array $row): bool {
                return $row['current_asset_status'] === 'missing_actual_product_image';
            }
        )),
    'shared_image_groups' => array_map(
        static function (string $path) use ($manifest): array {
            $matches = array_values(array_filter(
                $manifest,
                static function (array $row) use ($path): bool {
                    return $row['current_image_path'] === $path;
                }
            ));

            return [
                'current_image_path' => $path,
                'product_count' => count($matches),
                'product_ids' => array_column($matches, 'product_id'),
                'skus' => array_column($matches, 'sku')
            ];
        },
        array_keys($countsByCurrentImage)
    ),
    'image_generation_tool_available' => false,
    'catalog_records_changed' => false,
    'variants_changed' => false,
    'seed_datasets_changed' => false,
    'conclusion' =>
        count($productsWithRealPhotographs) . ' product(s) use existing photographs; '
        . (count($products) - count($productsWithRealPhotographs))
        . ' products still need real product photographs. Distinct preview assets '
        . 'are not photographs.'
];

file_put_contents(
    $imagesDirectory . '/product-image-diversity-audit.json',
    json_encode(
        $audit,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
    ) . PHP_EOL
);

$missingCsv = fopen(
    $imagesDirectory . '/real-product-photography-required.csv',
    'wb'
);

if ($missingCsv === false) {
    throw new RuntimeException(
        'Could not create real-photography requirements CSV.'
    );
}

fputcsv(
    $missingCsv,
    [
        'product_id',
        'sku',
        'product_name',
        'category',
        'required_photograph',
        'preview_asset_present',
        'real_photograph_present'
    ],
    ',',
    '"',
    ''
);

foreach ($manifest as $row) {
    $hasRealPhotograph = in_array($row['current_asset_status'], [
        'existing_real_photograph',
        'existing_shared_photograph'
    ], true);
    fputcsv(
        $missingCsv,
        [
            $row['product_id'],
            $row['sku'],
            $row['product_name'],
            $row['category_name'],
            'One distinct real, category-appropriate product photograph',
            $row['current_asset_status'] === 'existing_distinct_preview_asset'
                ? 'true'
                : 'false',
            $hasRealPhotograph ? 'true' : 'false'
        ],
        ',',
        '"',
        ''
    );
}

fclose($missingCsv);
