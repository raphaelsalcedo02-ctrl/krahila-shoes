# KRAHILA staff testing plan

Use one approved test account for each existing role: admin, manager, sales,
and inventory. Use a customer account for the negative-access cases. No staff
credentials or secrets belong in this repository.

## Live readiness status

- Profiles table role distribution: 2 customer profiles, 0 admin profiles,
  0 manager profiles, 0 sales profiles, 0 inventory profiles.
- Authentication profiles: no auth users are missing a profile row.
- Staff accounts: none currently assigned to a staff role.
- Demo catalog: 75 inactive products and 375 zero-stock variants are live.
- Shipping: 0 methods and 0 zones exist.
- Staff role RLS: verified deployed.

Staff browser tests are therefore blocked until approved test accounts are
created and assigned roles. No credentials should be placed in the project or
documentation.

## Customer

1. Confirm public catalog and account login work.
2. Confirm management routes return HTTP 403.
3. Confirm customer order history is limited to linked customer records.
4. Confirm customer address CRUD remains scoped by `auth.uid()`.

## Inventory

1. Open Products and Inventory.
2. Confirm read access to verified live products and movements.
3. Confirm deny for Suppliers, Purchase Orders, Sales, Returns, and Payments.
4. Test one reversible stock-adjustment transaction only after live demo
   variants and approved test data exist.
5. Verify movement quantity/type/variant constraints and RLS.

## Sales

1. Open Sales, Returns, and Payments.
2. Confirm deny for Inventory adjustments and Suppliers/Purchase Orders.
3. Create no completed sales or payments until approved test fixtures exist.
4. Verify sales, sale-item, return, return-item, and pending-payment status
   values against the exported check constraints.

## Manager

1. Open Dashboard and all read/write areas permitted for manager.
2. Verify access to catalog, inventory, suppliers, purchasing, sales, returns,
   and payments.
3. Confirm no delete operation is assumed; writes must use existing schemas.

## Admin

1. Repeat Manager checks.
2. Confirm staff role assignment remains controlled by the live profile role
   column and cannot be changed by browser-supplied values.
3. Verify the admin-only management areas do not weaken RLS.
