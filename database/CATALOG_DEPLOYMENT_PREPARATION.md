# KRAHILA demo catalog deployment preparation

## Status

Prepared only. The deployment migration has not been executed.

## Migration

- Generator: [generate_supabase_catalog_deployment.php](seed/generate_supabase_catalog_deployment.php)
- Migration: [20261212_deploy_demo_catalog.sql](migrations/20261212_deploy_demo_catalog.sql)

The migration is repeatable and uses:

- category upserts by fixed category ID;
- product upserts by unique SKU;
- variant upserts by `(product_id, size, color)`;
- category and product `is_active = false`;
- variant `stock_quantity = 0`;
- deployment-time counts of 5 categories, 75 demo SKUs, and 375 demo variants.

The migration contains no sales, customers, payments, inventory movements,
shipping methods, or shipping zones.

## Live schema dependencies

The migration matches the live exported definitions for:

- `public.categories`
- `public.products`
- `public.product_variants`
- category/product/variant primary keys and foreign keys
- SKU and variant unique constraints
- stock/reorder and price check constraints

No live schema blocker was found for these three tables.

## Intended database changes when approved

- Add or update category IDs 1-5.
- Add or update products IDs 1001-1075.
- Add or update variant IDs 5001-5375.
- Keep demo categories and products inactive.
- Keep demo variant stock at zero.
- Preserve SKUs, names, brands, descriptions, prices, category relationships,
  sizes, colors, and seed IDs.

## Approval required

Approval is required before:

- executing this migration in Supabase;
- activating any demo category or product;
- changing demo stock from zero;
- inserting real or approved shipping configuration;
- inserting test staff accounts or operational test records;
- enabling checkout with live verified variants.
