-- KRAHILA staff operations RLS and grants.
-- EXECUTED 2026-12-12 against the connected Supabase project.
-- Transactional; all operations are scoped by public.profiles.role.

BEGIN;

DO $migration$
DECLARE
  r record;
BEGIN
  FOR r IN
    SELECT table_name
    FROM (VALUES
      ('products'), ('categories'), ('product_variants'),
      ('inventory_movements'), ('suppliers'), ('purchase_orders'),
      ('purchase_order_items'), ('customers'), ('sales'), ('sale_items'),
      ('sales_returns'), ('sales_return_items'), ('payments'),
      ('shipping_methods'), ('shipping_zones'), ('profiles')
    ) required(table_name)
    WHERE to_regclass('public.' || table_name) IS NULL
  LOOP
    RAISE EXCEPTION 'Missing required public table: %', r.table_name;
  END LOOP;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.columns
    WHERE table_schema='public' AND table_name='profiles' AND column_name='role'
  ) THEN
    RAISE EXCEPTION 'profiles.role is missing';
  END IF;
END
$migration$;

GRANT SELECT ON public.categories, public.products, public.product_variants
TO anon, authenticated;

DROP POLICY IF EXISTS "Anyone can view active categories" ON public.categories;
DROP POLICY IF EXISTS "Anyone can view active products" ON public.products;
DROP POLICY IF EXISTS "Anyone can view variants of active products" ON public.product_variants;

CREATE POLICY "Anyone can view active categories"
ON public.categories FOR SELECT TO anon, authenticated
USING (is_active = true);

CREATE POLICY "Anyone can view active products"
ON public.products FOR SELECT TO anon, authenticated
USING (is_active = true);

CREATE POLICY "Anyone can view variants of active products"
ON public.product_variants FOR SELECT TO anon, authenticated
USING (
  EXISTS (
    SELECT 1 FROM public.products p
    WHERE p.id = product_variants.product_id
      AND p.is_active = true
  )
);

GRANT SELECT, INSERT, UPDATE ON public.categories, public.products, public.product_variants
TO authenticated;

DROP POLICY IF EXISTS krahila_admin_categories ON public.categories;
CREATE POLICY krahila_admin_categories ON public.categories
FOR ALL TO authenticated
USING (
  EXISTS (
    SELECT 1 FROM public.profiles p
    WHERE p.id=auth.uid() AND p.role IN ('admin','manager')
  )
)
WITH CHECK (
  EXISTS (
    SELECT 1 FROM public.profiles p
    WHERE p.id=auth.uid() AND p.role IN ('admin','manager')
  )
);

DROP POLICY IF EXISTS krahila_catalog_staff ON public.products;
CREATE POLICY krahila_catalog_staff ON public.products
FOR ALL TO authenticated
USING (
  EXISTS (
    SELECT 1 FROM public.profiles p
    WHERE p.id=auth.uid()
      AND p.role IN ('admin','manager','inventory','sales')
  )
)
WITH CHECK (
  EXISTS (
    SELECT 1 FROM public.profiles p
    WHERE p.id=auth.uid()
      AND p.role IN ('admin','manager','inventory','sales')
  )
);

DROP POLICY IF EXISTS krahila_variant_staff ON public.product_variants;
CREATE POLICY krahila_variant_staff ON public.product_variants
FOR ALL TO authenticated
USING (
  EXISTS (
    SELECT 1 FROM public.profiles p
    WHERE p.id=auth.uid()
      AND p.role IN ('admin','manager','inventory')
  )
)
WITH CHECK (
  EXISTS (
    SELECT 1 FROM public.profiles p
    WHERE p.id=auth.uid()
      AND p.role IN ('admin','manager','inventory')
  )
);

DO $policies$
DECLARE
  item record;
BEGIN
  FOR item IN
    SELECT * FROM (VALUES
      ('inventory_movements', ARRAY['admin','manager','inventory']),
      ('suppliers', ARRAY['admin','manager']),
      ('purchase_orders', ARRAY['admin','manager','inventory']),
      ('purchase_order_items', ARRAY['admin','manager','inventory']),
      ('sales', ARRAY['admin','manager','sales']),
      ('sale_items', ARRAY['admin','manager','sales']),
      ('sales_returns', ARRAY['admin','manager','sales']),
      ('sales_return_items', ARRAY['admin','manager','sales']),
      ('payments', ARRAY['admin','manager','sales'])
    ) AS t(table_name, allowed_roles)
  LOOP
    EXECUTE format(
      'GRANT SELECT, INSERT, UPDATE ON TABLE public.%I TO authenticated',
      item.table_name
    );

    EXECUTE format(
      'DROP POLICY IF EXISTS krahila_%I_staff ON public.%I',
      item.table_name,
      item.table_name
    );

    EXECUTE format(
      'CREATE POLICY krahila_%I_staff ON public.%I FOR ALL TO authenticated
       USING (
         EXISTS (
           SELECT 1 FROM public.profiles p
           WHERE p.id=auth.uid() AND p.role = ANY (%L)
         )
       )
       WITH CHECK (
         EXISTS (
           SELECT 1 FROM public.profiles p
           WHERE p.id=auth.uid() AND p.role = ANY (%L)
         )
       )',
      item.table_name,
      item.table_name,
      item.allowed_roles,
      item.allowed_roles
    );
  END LOOP;
END
$policies$;

GRANT SELECT ON public.shipping_methods, public.shipping_zones TO authenticated;

DROP POLICY IF EXISTS krahila_shipping_methods_read ON public.shipping_methods;
CREATE POLICY krahila_shipping_methods_read
ON public.shipping_methods FOR SELECT TO authenticated
USING (is_active = true);

DROP POLICY IF EXISTS krahila_shipping_zones_read ON public.shipping_zones;
CREATE POLICY krahila_shipping_zones_read
ON public.shipping_zones FOR SELECT TO authenticated
USING (is_active = true);

COMMIT;
