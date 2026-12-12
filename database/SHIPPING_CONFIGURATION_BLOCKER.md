# KRAHILA shipping configuration blocker

Live schema inspection found both `shipping_methods` and `shipping_zones`
tables with `is_active` fields and role-scoped authenticated read policies.
The live record counts are currently:

- Shipping methods: 0
- Active shipping methods: 0
- Shipping zones: 0
- Active shipping zones: 0

The live catalog is also empty:

- Products: 0
- Product variants: 0

Therefore, checkout cannot proceed through verified data. The current absence
of shipping records is not an RLS or application parsing issue; there are no
rows for the application to read.

Do not insert invented prices or delivery promises. A live-data configuration
change requires approved business values for:

- Method name
- Shipping fee
- Estimated delivery period
- Zone name
- Province/city matches
- Zone shipping fee
- Whether each row is active

No shipping test rows or real customer records were inserted. No migration was
executed for shipping data.
