BEGIN;

-- Only staff managers/admins may create and maintain customer shipping options.
-- Customer-facing roles retain the existing read-only policy for active records.
GRANT SELECT, INSERT, UPDATE, DELETE
ON TABLE public.shipping_methods, public.shipping_zones
TO authenticated;

GRANT USAGE, SELECT
ON SEQUENCE public.shipping_methods_id_seq, public.shipping_zones_id_seq
TO authenticated;

DROP POLICY IF EXISTS krahila_shipping_methods_staff_manage
ON public.shipping_methods;
CREATE POLICY krahila_shipping_methods_staff_manage
ON public.shipping_methods
FOR ALL
TO authenticated
USING (
    EXISTS (
        SELECT 1
        FROM public.profiles p
        WHERE p.id = (SELECT auth.uid())
          AND p.role IN ('admin', 'manager')
    )
)
WITH CHECK (
    EXISTS (
        SELECT 1
        FROM public.profiles p
        WHERE p.id = (SELECT auth.uid())
          AND p.role IN ('admin', 'manager')
    )
);

DROP POLICY IF EXISTS krahila_shipping_zones_staff_manage
ON public.shipping_zones;
CREATE POLICY krahila_shipping_zones_staff_manage
ON public.shipping_zones
FOR ALL
TO authenticated
USING (
    EXISTS (
        SELECT 1
        FROM public.profiles p
        WHERE p.id = (SELECT auth.uid())
          AND p.role IN ('admin', 'manager')
    )
)
WITH CHECK (
    EXISTS (
        SELECT 1
        FROM public.profiles p
        WHERE p.id = (SELECT auth.uid())
          AND p.role IN ('admin', 'manager')
    )
);

-- Customer web orders must always reference an active delivery method and
-- an active delivery zone. This closes the previous fallback where an
-- unmatched address could accidentally proceed without a configured zone.
CREATE OR REPLACE FUNCTION public.require_customer_order_shipping_configuration()
RETURNS trigger
LANGUAGE plpgsql
SET search_path = ''
AS $function$
BEGIN
    IF NEW.shipping_method_id IS NOT NULL THEN
        IF NEW.shipping_zone_id IS NULL THEN
            RAISE EXCEPTION 'No active delivery zone covers this address';
        END IF;

        IF NOT EXISTS (
            SELECT 1
            FROM public.shipping_methods sm
            WHERE sm.id = NEW.shipping_method_id
              AND sm.is_active = true
        ) THEN
            RAISE EXCEPTION 'Shipping method unavailable';
        END IF;

        IF NOT EXISTS (
            SELECT 1
            FROM public.shipping_zones sz
            WHERE sz.id = NEW.shipping_zone_id
              AND sz.is_active = true
              AND (sz.province IS NOT NULL OR sz.city_or_municipality IS NOT NULL)
        ) THEN
            RAISE EXCEPTION 'Delivery zone unavailable';
        END IF;
    END IF;

    RETURN NEW;
END;
$function$;

REVOKE ALL ON FUNCTION public.require_customer_order_shipping_configuration()
FROM PUBLIC, anon, authenticated;

DROP TRIGGER IF EXISTS require_customer_order_shipping_configuration
ON public.sales;
CREATE TRIGGER require_customer_order_shipping_configuration
BEFORE INSERT OR UPDATE OF shipping_method_id, shipping_zone_id
ON public.sales
FOR EACH ROW
EXECUTE FUNCTION public.require_customer_order_shipping_configuration();

COMMIT;
