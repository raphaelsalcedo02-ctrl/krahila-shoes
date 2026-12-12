# KRAHILA secure staff provisioning procedure

## Initial administrator

No public registration flow may create an admin or staff role. The only
customer-facing signup behavior remains customer registration.

1. Create the intended administrator externally in Supabase Auth.
2. Confirm Supabase created a `public.profiles` row with the `handle_new_user`
   trigger.
3. Confirm the new profile role is initially `customer`.
4. From a verified database-administrator session, update only that user's
   profile role to `admin` by exact auth UUID.
5. Do not expose the auth UUID or password in project files or chat.
6. Sign in and verify dashboard/staff access.
7. Do not use an email, password, or auth token from browser input for role
   assignment.

## Subsequent staff accounts

1. Create manager, sales, or inventory users in Supabase Auth.
2. Confirm their profile rows exist.
3. Assign one supported role in `public.profiles`:
   `manager`, `sales`, or `inventory`.
4. Provide credentials only through secure account handoff.
5. Test the exact denied and allowed management routes.
6. Keep public registration customer-only.

## Role matrix

- Admin: dashboard, catalog, inventory, suppliers, purchasing, sales,
  returns, payments, staff, reports.
- Manager: dashboard, catalog, inventory, suppliers, purchasing, sales,
  returns, payments, reports.
- Inventory: products, variants, inventory, purchase orders, purchase items.
- Sales: products, sales, sale items, returns, payments.
- Customer: storefront, profile, addresses, own orders only.

No staff role is browser-trusted. PHP reads `public.profiles` using the
authenticated access token, and Supabase RLS additionally verifies role.
