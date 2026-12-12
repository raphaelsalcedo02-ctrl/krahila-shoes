# KRAHILA staff and operations readiness report

## Live staff account status

- Customer profiles: 2
- Admin profiles: 0
- Manager profiles: 0
- Sales profiles: 0
- Inventory profiles: 0
- Auth users without profile rows: 0

No staff account exists for role testing.

## Authorization implementation

Server-side management routes read the role from `public.profiles` using the
authenticated Supabase access token. Browser-submitted role values are not
trusted.

Database staff policies are live for:

- categories
- products
- product_variants
- inventory_movements
- suppliers
- purchase_orders
- purchase_order_items
- sales
- sale_items
- sales_returns
- sales_return_items
- payments
- shipping_methods
- shipping_zones

The existing public read policies for active categories/products/variants
remain separate from staff write policies.

## Actual access tests completed

PASSED:

- Customer account access to management dashboard returned HTTP 403.
- Customer account access to management products returned HTTP 403.
- Customer account access to supplier operations previously returned HTTP 403.
- Customer account access to management dashboard returned HTTP 403.
- Customer account access to management products returned HTTP 403.
- Customer account access to inventory operations returned HTTP 403.
- PHP syntax checks passed for application and seed files.
- Live staff policy/grant metadata was inspected.
- Demo catalog counts, inactive states, zero stock, relationships, and
  operational-table counts were verified.

BLOCKED:

- Admin role browser test: no admin profile/account.
- Manager role browser test: no manager profile/account.
- Sales role browser test: no sales profile/account.
- Inventory role browser test: no inventory profile/account.
- Staff write operations: no approved staff test credentials or test fixtures.
- Inventory receiving/adjustment: demo variants have zero stock and no live
  approved test transaction scope exists.
- Supplier/purchasing writes: no approved test supplier or purchase fixture.
- Sales/returns/payment tests: no approved test customer/sale and no payment
  gateway.
- Reporting live totals: only record-count views are safe with current data.

## Shipping status

The live `shipping_methods` and `shipping_zones` tables contain 0 rows.
The active shipping policy exists, but no method or zone can be selected.
Example-only template values remain in
`database/shipping-example-template.sql`.

Do not deploy shipping rows until business-approved names, fees, zones, and
estimated periods are supplied.

## Exact next actions

1. Create approved test staff accounts externally through Supabase Auth.
2. Assign exactly one profile role for each test account:
   admin, manager, sales, and inventory.
3. Supply test account credentials only through secure local sign-in, never
   in repository files or chat.
4. Approve a clearly marked test supplier and test transaction scope.
5. Supply shipping method, zone, fee, and estimated-period values.
6. Approve an order test only after live verified variants and shipping records
   exist.
