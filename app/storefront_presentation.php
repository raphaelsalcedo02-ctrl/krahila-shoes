<?php

function getStorefrontProductImageAlt(array $product): string
{
    return 'Product image: ' . (string) ($product['name'] ?? 'KRAHILA footwear');
}

function getStorefrontCategoryImageAlt(array $category): string
{
    return (string) ($category['name'] ?? 'KRAHILA footwear') . ' category image';
}

function getStorefrontProductDescription(array $product): string
{
    $description = $product['description'] ?? null;

    return is_string($description) && trim($description) !== ''
        ? trim($description)
        : 'Explore this style from the KRAHILA collection.';
}
