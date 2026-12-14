<?php

function getStorefrontProductImageAlt(array $product): string
{
    $name = (string) ($product['name'] ?? 'KRAHILA footwear');

    return match ($product['image_status'] ?? 'product_photo') {
        'preview_illustration' => 'Illustration preview of ' . $name . '; actual product photography is not yet available',
        'representative_photo' => 'Representative footwear photo for ' . $name . '; exact product photography is not yet available',
        'missing' => 'Product image unavailable for ' . $name,
        default => 'Product photograph of ' . $name
    };
}

function getStorefrontProductImageNotice(array $product): string
{
    return match ($product['image_status'] ?? 'product_photo') {
        'preview_illustration' => 'Illustration preview — actual product photo not yet supplied',
        'representative_photo' => 'Representative photo — exact product photo not yet supplied',
        'missing' => 'Product image unavailable — photo pending',
        default => ''
    };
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
