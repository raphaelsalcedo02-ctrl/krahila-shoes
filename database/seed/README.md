# KRAHILA fictional demonstration datasets

These JSON datasets are for local development and storefront demonstrations only.
They do not represent real customers, purchases, inventory, suppliers, or payments.
They must not be imported into Supabase until the live schemas and constraints are
explicitly reviewed and approved.

No SQL seed file is included and no live database was modified.

## Current management boundary

The staff Products page reads up to 1,000 product and category records from
Supabase and is read-only. It does not display the fictional storefront catalog
or change database records. Other operations pages and write workflows are not
implemented until their live table definitions, constraints, and RLS policies
are verified. The customer-order migration remains an unexecuted review draft.

## Verified catalog fields used directly

- Products: `id`, `category_id`, `sku`, `name`, `brand`, `description`, `price`,
  `image_url`, `is_active`, `created_at`
- Product variants: `id`, `product_id`, `size`, `color`, `stock_quantity`,
  `reorder_level`, `created_at`
- Customers: `id`, `full_name`, `email`, `phone`, `address`, `notes`, `created_at`
- Sales: `id`, `customer_id`, `sale_number`, `sale_date`, `subtotal`,
  `discount`, `total_amount`, `payment_method`, `payment_status`, `sale_status`,
  `notes`, `created_at`
- Sale items: `id`, `sale_id`, `variant_id`, `quantity`, `unit_price`,
  `discount`, `line_total`, `created_at`
- Inventory movements: `id`, `variant_id`, `movement_type`, `quantity_change`,
  `reference_number`, `notes`, `created_at`
- Payments: `id`, `sale_id`, `payment_reference`, `payment_method`, `amount`,
  `status`, `paid_at`, `notes`, `created_at`

## Fields not yet live-verified

Supplier, purchase-order, purchase-order-item, sales-return, and sales-return-item
columns and relationships were not provided in the supplied schema notes. Their JSON
fields are intentionally marked as `local_seed_only` and must not be imported as
verified database records until exact table definitions are obtained.

## Reusable ID ranges

- Categories: `1-5`
- Products: `1001-1075`
- Product variants: `5001-5375`
- Suppliers: `2001-2010`
- Purchase orders: `3001-3012`
- Purchase order items: `4001-4060`
- Customers: `6001-6010`
- Sales: `7001-7020`
- Sale items: `8001-8660`
- Inventory movements: `9001-9440`
- Sales returns: `10001-10010`
- Sales return items: `11001-11010`
- Payments: `12001-12020`
