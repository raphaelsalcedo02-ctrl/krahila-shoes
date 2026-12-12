-- KRAHILA SHIPPING CONFIGURATION TEMPLATE
-- NOT FOR EXECUTION. EXAMPLE VALUES ONLY.
-- This file must not be run until approved real or explicitly fictional values
-- replace every example row and the caller confirms the intended scope.

/*
Shipping methods example shape:

INSERT INTO public.shipping_methods (
  method_name,
  description,
  shipping_fee,
  estimated_days,
  is_active
) VALUES
  (
    'EXAMPLE Standard',
    'Example-only display method; not a real KRAHILA shipping offer.',
    0.00,
    'Example only',
    false
  );

Shipping zones example shape:

INSERT INTO public.shipping_zones (
  zone_name,
  province,
  city_or_municipality,
  shipping_fee,
  is_active
) VALUES (
  'EXAMPLE Zone',
  NULL,
  NULL,
  0.00,
  false
);

The live tables currently contain 0 rows. Do not infer a real delivery area,
fee, or estimated period from this template. Keep rows inactive until
business-approved configuration is available.
*/
