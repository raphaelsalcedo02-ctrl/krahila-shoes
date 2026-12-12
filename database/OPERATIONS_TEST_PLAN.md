# KRAHILA operations test plan

Execute only after live demo catalog records and explicitly approved test data
are available. Do not treat JSON demonstration records or local PHP prices as
verified live inventory.

## Current live state

- 5 inactive demo categories.
- 75 inactive demo products.
- 375 zero-stock variants.
- 0 shipping methods.
- 0 shipping zones.
- 0 sales.
- 0 customers.
- 0 payments.
- 0 inventory movements.

All operational write testing is blocked for the demo catalog until a separate
approved test fixture, staff account, and test transaction scope exist.

## Inventory

- Verify active demo product count and 375 variant relationships.
- Verify variant IDs, size/color uniqueness, reorder levels, and stock constraints.
- Create an approved reversible stock adjustment.
- Verify exactly one movement row and exact quantity-change sign.
- Verify low-stock calculation excludes real availability unless live data is
  actually verified.

## Suppliers

- Add one clearly marked test supplier.
- Verify required fields and constraints.
- Update and deactivate it; do not delete real supplier data.

## Purchasing

- Create one test purchase order and two test items.
- Verify supplier, variant, quantity, cost, and status constraints.
- Perform receiving only if quantity-received workflow is implemented and
  inventory movement accounting is transaction-safe.
- Verify total and partial receiving statuses.

## Sales and POS

- Do not execute real transactions.
- Use approved demo variants with an explicitly test-only customer.
- Verify server-calculated price, discount, line total, sale subtotal, and total.
- Verify sale status/payment status check values.

## Returns

- Create a test return only from an existing test sale.
- Verify return item belongs to a sale item and quantity does not exceed sold
  quantity.
- Verify condition/status constraints and no stock change unless explicitly
  approved and transactionally implemented.

## Payments

- No gateway confirmation is available.
- Verify pending/failure/payment-record calculations only.
- Never label a pending or failed payment as completed.

## Reporting

- Verify dashboard and report totals against direct, role-authorized SQL counts.
- Distinguish unavailable data from zero.
- Test date/category filters and export counts.
- Confirm no demo or non-active records are presented as live operations.
