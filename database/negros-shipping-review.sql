-- Review only. No orders, activation or charges. Defaults produce NO inserts.
-- One province-wide zone avoids the current order RPC's province OR city ambiguity.
-- Confirm whole-province coverage, Bacolod handling, remote islands, rate and ETA.
-- Do not use for city-specific fees. The order RPC adds BOTH amounts.
-- Requires confirmed PHP amounts even if one component is explicitly free.
BEGIN;
DO $review$
DECLARE
  method_fee numeric(10,2) := NULL;
  zone_fee numeric(10,2) := NULL;
  eta text := NULL;
BEGIN
  IF method_fee IS NULL OR zone_fee IS NULL OR nullif(trim(eta),'') IS NULL THEN
    RAISE NOTICE 'Review pending. Supply both approved charges and carrier delivery window.';
    RETURN;
  END IF;
  IF method_fee < 0 OR zone_fee < 0 OR method_fee + zone_fee > 99999999.99 THEN
    RAISE EXCEPTION 'Invalid combined delivery charge';
  END IF;
  IF EXISTS(SELECT FROM public.shipping_methods)
     OR EXISTS(SELECT FROM public.shipping_zones) THEN
    RAISE EXCEPTION 'Shipping setup changed. Reconcile existing rows before proceeding.';
  END IF;
  INSERT INTO public.shipping_methods(method_name,description,shipping_fee,estimated_days,is_active)
    VALUES ('Standard delivery','Negros Occidental service pending carrier confirmation',method_fee,eta,false);
  INSERT INTO public.shipping_zones(zone_name,province,city_or_municipality,shipping_fee,is_active)
    VALUES ('Negros Occidental provincial delivery','Negros Occidental',NULL,zone_fee,false);
END $review$;
SELECT m.method_name,z.zone_name,m.shipping_fee+z.shipping_fee AS combined_php,
       m.is_active AS method_enabled,z.is_active AS zone_enabled
FROM public.shipping_methods m CROSS JOIN public.shipping_zones z
WHERE z.province='Negros Occidental';
ROLLBACK;
