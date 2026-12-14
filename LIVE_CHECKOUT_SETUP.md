# KRAHILA live catalog, cart, and fulfillment setup

## What changed

The public catalog now reads active products from Supabase and only includes products with at least one variant whose current stock is greater than zero. Demo SKUs beginning with `KRA-DEMO-` are excluded even if accidentally activated.

The cart stores database product-variant IDs, not display product names, sizes, or prices. Every cart read/add/update reloads current product and variant records. Checkout checks the cart again and sends only variant IDs and quantities to `public.create_customer_order`.

Checkout now requires:
- a saved delivery address belonging to the signed-in customer;
- a currently active shipping method;
- an active delivery zone matching the address's province or city/municipality;
- live product variants with sufficient current stock.

The database now rejects customer orders that are missing an active shipping method or active delivery zone. Staff can maintain shipping methods/zones through the Fulfillment Setup page.

## Set up real catalog data

Open Management → Category Setup first. The existing five categories are fictional demo records and must remain inactive. Create the real store categories and activate only those that represent the actual assortment.

Then open Management → Catalog Setup.

1. Create each real product with its actual SKU, active category, name, retail price, and optional image URL. SKUs beginning with `KRA-DEMO-` are blocked.
2. Add the actual size/color variants for the product.
3. Enter the physically counted opening quantity. A positive opening quantity is recorded through `adjust_product_variant_stock` with a reference and notes, so the stock movement is audited.
4. Activate the product only after at least one variant has positive stock.

Products are created inactive. Zero-stock products cannot be activated. Demo records cannot be adjusted or sold.

Do not enter supplier estimates as stock. Use the count received and physically verified by the store.

## Set up actual shipping

Open Management → Fulfillment Setup. This page is restricted to admin and manager roles.

1. Add the delivery services the store really uses, with the actual method fee and expected delivery text.
2. Add delivery zones using the province and/or city/municipality that is actually served.
3. Enter the real zone fee and activate only after the coverage and fee have been confirmed.
4. Keep an unavailable method or zone inactive rather than entering an estimated or placeholder fee.

At checkout, the customer must use a saved address that matches an active zone. The order database function calculates method and zone fees again when it creates the order.

## Order and payment behavior

A successful customer checkout creates a **pending** order and a **pending** payment record. It does not charge a card, GCash, Maya, or bank account. A payment gateway is not connected, so staff must not mark an order as paid until payment is separately confirmed through the actual business process.

The application does not generate synthetic sale records, activate fictional SKUs, or invent shipping methods to make checkout appear ready.

## Current live database state

At the time this workflow was added, the Krahila database had:
- 75 demo products and 375 demo variants;
- five fictional demo categories, all inactive;
- zero active categories for public catalog use;
- zero active products;
- zero variants with positive stock;
- zero non-demo product SKUs;
- zero shipping methods;
- zero shipping zones.

No seed products, stock, shipping methods, or shipping fees were inserted by this change. The new setup pages let authorized staff enter the store's genuine operational data.

## Security

- Public catalog reads use the existing active-product / active-variant row policies.
- Product and variant writes continue to use the existing role-based RLS policies.
- Shipping configuration writes are limited to authenticated admin/manager roles.
- Customers can only read active shipping methods/zones.
- The order RPC remains the authority for stock, price, address ownership, method availability, and order creation.
- The sales trigger rejects customer shipping orders with a missing/inactive method or zone.
