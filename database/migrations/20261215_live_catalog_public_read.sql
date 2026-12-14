BEGIN;

-- The existing public SELECT policies already limit rows. Add the missing
-- SQL privileges so PostgREST can evaluate those policies for the anon role.
GRANT SELECT ON TABLE public.products, public.product_variants, public.categories TO anon;

-- Keep public category reads to active categories only.
DROP POLICY IF EXISTS "Anyone can view active categories" ON public.categories;
CREATE POLICY "Anyone can view active categories"
ON public.categories
FOR SELECT
TO anon, authenticated
USING (is_active = true);

-- Public product-option reads should expose only options that can actually
-- be purchased. Staff policies continue to give authorized staff their full
-- catalog and inventory visibility.
DROP POLICY IF EXISTS "Anyone can view variants of active products"
ON public.product_variants;
CREATE POLICY "Anyone can view variants of active products"
ON public.product_variants
FOR SELECT
TO anon, authenticated
USING (
    stock_quantity > 0
    AND EXISTS (
        SELECT 1
        FROM public.products p
        WHERE p.id = product_variants.product_id
          AND p.is_active = true
    )
);

COMMIT;