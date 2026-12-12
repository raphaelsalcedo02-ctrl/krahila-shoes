# KRAHILA catalog live deployment report

## Execution status

Successfully deployed against the connected Supabase KRAHILA project.

## Migration

Executed:

- `database/migrations/20261212_deploy_demo_catalog.sql`

The file was regenerated locally to use `OVERRIDING SYSTEM VALUE` for
`GENERATED ALWAYS` identity columns and to avoid updating identity IDs in
`ON CONFLICT` clauses.

The first execution attempt was rejected before changes due to identity syntax.
The transaction rolled back. The corrected migration completed successfully.

## Live verification

- Categories: 5
- Products: 75
- Product variants: 375
- Category distribution:
  - Sneakers: 20
  - Casual Shoes: 15
  - Formal Shoes: 12
  - Sports Shoes: 15
  - Sandals: 13
- Fixed product IDs 1001-1075: 75
- Fixed variant IDs 5001-5375: 375
- Duplicate SKUs: 0
- Duplicate variant size/color keys: 0
- Linked variants: 375
- Orphan products: 0
- Orphan variants: 0
- Active categories: 0
- Active products: 0
- Nonzero variant stock: 0

The live operational tables queried after deployment remain at zero:

- Sales
- Customers
- Payments
- Inventory movements
- Shipping methods
- Shipping zones

## RLS

Existing public category/product/variant read policies remain intact.
Staff RLS policies for catalog and variant management remain intact.
No RLS policy or grant was weakened or disabled.

## Not enabled

No demo category or product was activated.
No stock was added.
No sales, orders, customers, payments, inventory movements, shipping records,
checkout, payment processing, or fulfillment was enabled.
