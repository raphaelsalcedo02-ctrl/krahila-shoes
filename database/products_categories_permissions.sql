-- REVIEW BEFORE RUNNING.
-- One-time permission/policy migration for the Products and Categories module.
-- This file has not been run against Supabase.
-- It preserves existing public SELECT policies and does not grant DELETE.

BEGIN;

-- Remove unexpected table privileges, including TRUNCATE and TRIGGER, from
-- client-facing roles before granting only the required operations.
REVOKE ALL PRIVILEGES
ON TABLE public.products, public.categories
FROM anon, authenticated;

-- Remove existing column-level privileges, which are separate from
-- table-level privileges in PostgreSQL.
REVOKE ALL PRIVILEGES (
    id,
    category_id,
    sku,
    name,
    brand,
    description,
    price,
    image_url,
    is_active,
    created_at,
    updated_at
)
ON TABLE public.products
FROM anon, authenticated;

REVOKE ALL PRIVILEGES (
    id,
    name,
    description,
    is_active,
    created_at
)
ON TABLE public.categories
FROM anon, authenticated;

-- Public storefront reads remain subject to the existing SELECT policies.
GRANT SELECT ON TABLE public.products, public.categories
TO anon, authenticated;

-- Staff mutations use authenticated sessions and are further restricted by RLS.
-- Deletion is intentionally not granted; records can be deactivated instead.
GRANT INSERT, UPDATE ON TABLE public.products, public.categories
TO authenticated;

-- Staff must be able to read inactive products for management.
CREATE POLICY products_staff_select
ON public.products
FOR SELECT
TO authenticated
USING (
    EXISTS (
        SELECT 1
        FROM public.profiles AS p
        WHERE p.id = (SELECT auth.uid())
          AND p.role IN ('admin', 'manager', 'inventory')
    )
);

CREATE POLICY products_staff_insert
ON public.products
FOR INSERT
TO authenticated
WITH CHECK (
    EXISTS (
        SELECT 1
        FROM public.profiles AS p
        WHERE p.id = (SELECT auth.uid())
          AND p.role IN ('admin', 'manager', 'inventory')
    )
);

CREATE POLICY products_staff_update
ON public.products
FOR UPDATE
TO authenticated
USING (
    EXISTS (
        SELECT 1
        FROM public.profiles AS p
        WHERE p.id = (SELECT auth.uid())
          AND p.role IN ('admin', 'manager', 'inventory')
    )
)
WITH CHECK (
    EXISTS (
        SELECT 1
        FROM public.profiles AS p
        WHERE p.id = (SELECT auth.uid())
          AND p.role IN ('admin', 'manager', 'inventory')
    )
);

CREATE POLICY categories_staff_insert
ON public.categories
FOR INSERT
TO authenticated
WITH CHECK (
    EXISTS (
        SELECT 1
        FROM public.profiles AS p
        WHERE p.id = (SELECT auth.uid())
          AND p.role IN ('admin', 'manager')
    )
);

CREATE POLICY categories_staff_update
ON public.categories
FOR UPDATE
TO authenticated
USING (
    EXISTS (
        SELECT 1
        FROM public.profiles AS p
        WHERE p.id = (SELECT auth.uid())
          AND p.role IN ('admin', 'manager')
    )
)
WITH CHECK (
    EXISTS (
        SELECT 1
        FROM public.profiles AS p
        WHERE p.id = (SELECT auth.uid())
          AND p.role IN ('admin', 'manager')
    )
);

COMMIT;
