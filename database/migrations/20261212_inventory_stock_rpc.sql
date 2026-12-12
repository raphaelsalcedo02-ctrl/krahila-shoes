-- KRAHILA inventory stock adjustment RPC.
-- Prepared for deployment after approved staff and test-fixture readiness.
-- Changes no records until explicitly called with verified parameters.

BEGIN;

CREATE OR REPLACE FUNCTION public.adjust_product_variant_stock(
  p_variant_id bigint,
  p_quantity_change integer,
  p_movement_type text,
  p_reference_number text,
  p_notes text
)
RETURNS TABLE (
  movement_id bigint,
  variant_id bigint,
  stock_quantity integer
)
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path=''
AS $function$
DECLARE
  v_role text;
  v_old_stock integer;
  v_new_stock integer;
  v_movement_id bigint;
  v_sku text;
BEGIN
  IF auth.uid() IS NULL THEN
    RAISE EXCEPTION 'Authentication required';
  END IF;

  SELECT role INTO v_role
  FROM public.profiles
  WHERE id=auth.uid();

  IF v_role NOT IN ('admin','manager','inventory') THEN
    RAISE EXCEPTION 'Inventory adjustment role required';
  END IF;

  IF p_variant_id IS NULL
     OR p_quantity_change IS NULL
     OR p_quantity_change=0
     OR p_movement_type IS NULL
     OR p_movement_type NOT IN ('purchase','sale','return','adjustment')
  THEN
    RAISE EXCEPTION 'Invalid stock adjustment';
  END IF;

  SELECT pv.stock_quantity,p.sku
  INTO v_old_stock,v_sku
  FROM public.product_variants pv
  JOIN public.products p ON p.id=pv.product_id
  WHERE pv.id=p_variant_id
  FOR UPDATE;

  IF v_old_stock IS NULL THEN
    RAISE EXCEPTION 'Product variant not found';
  END IF;

  IF v_sku LIKE 'KRA-DEMO-%' THEN
    RAISE EXCEPTION 'Demo catalog stock cannot be modified';
  END IF;

  v_new_stock := v_old_stock + p_quantity_change;
  IF v_new_stock < 0 THEN
    RAISE EXCEPTION 'Stock cannot be negative';
  END IF;

  UPDATE public.product_variants
  SET stock_quantity=v_new_stock
  WHERE id=p_variant_id;

  INSERT INTO public.inventory_movements(
    variant_id,
    movement_type,
    quantity_change,
    reference_number,
    notes
  )
  VALUES (
    p_variant_id,
    p_movement_type,
    p_quantity_change,
    NULLIF(trim(p_reference_number),''),
    NULLIF(trim(p_notes),'')
  )
  RETURNING id INTO v_movement_id;

  RETURN QUERY
  SELECT v_movement_id,p_variant_id,v_new_stock;
END
$function$;

REVOKE ALL ON FUNCTION public.adjust_product_variant_stock(bigint,integer,text,text,text)
FROM PUBLIC, anon;

GRANT EXECUTE ON FUNCTION public.adjust_product_variant_stock(bigint,integer,text,text,text)
TO authenticated;

COMMIT;
