-- KRAHILA purchase receiving RPC.
-- Prepared for deployment after approved test staff and test purchase data.
-- No records are changed until the RPC is called.

BEGIN;

CREATE OR REPLACE FUNCTION public.receive_purchase_order(
  p_purchase_order_id bigint,
  p_items jsonb
)
RETURNS TABLE (
  purchase_order_id bigint,
  purchase_order_status text
)
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path=''
AS $function$
DECLARE
  v_role text;
  v_po record;
  v_item record;
  v_po_item record;
  v_variant record;
  v_new_received integer;
  v_remaining integer;
  v_item_count integer;
  v_status text;
BEGIN
  IF auth.uid() IS NULL THEN
    RAISE EXCEPTION 'Authentication required';
  END IF;

  SELECT role INTO v_role
  FROM public.profiles
  WHERE id=auth.uid();

  IF v_role NOT IN ('admin','manager','inventory') THEN
    RAISE EXCEPTION 'Purchasing receiving role required';
  END IF;

  IF p_purchase_order_id IS NULL
     OR p_items IS NULL
     OR jsonb_typeof(p_items) <> 'array'
     OR jsonb_array_length(p_items)=0
  THEN
    RAISE EXCEPTION 'Invalid receiving request';
  END IF;

  SELECT *
  INTO v_po
  FROM public.purchase_orders
  WHERE id=p_purchase_order_id
  FOR UPDATE;

  IF v_po.id IS NULL THEN
    RAISE EXCEPTION 'Purchase order not found';
  END IF;

  IF v_po.status IN ('received','cancelled') THEN
    RAISE EXCEPTION 'Purchase order cannot receive items';
  END IF;

  FOR v_item IN
    SELECT purchase_order_item_id, quantity_received
    FROM jsonb_to_recordset(p_items)
      AS x(purchase_order_item_id bigint, quantity_received integer)
  LOOP
    IF v_item.purchase_order_item_id IS NULL
       OR v_item.quantity_received IS NULL
       OR v_item.quantity_received<=0
    THEN
      RAISE EXCEPTION 'Invalid purchase receiving item';
    END IF;

    SELECT poi.*, p.sku
    INTO v_po_item
    FROM public.purchase_order_items poi
    JOIN public.product_variants pv ON pv.id=poi.variant_id
    JOIN public.products p ON p.id=pv.product_id
    WHERE poi.id=v_item.purchase_order_item_id
      AND poi.purchase_order_id=p_purchase_order_id
    FOR UPDATE OF poi;

    IF v_po_item.id IS NULL THEN
      RAISE EXCEPTION 'Purchase order item not found';
    END IF;

    IF v_po_item.sku LIKE 'KRA-DEMO-%' THEN
      RAISE EXCEPTION 'Demo catalog variants cannot be received';
    END IF;

    v_new_received := v_po_item.quantity_received + v_item.quantity_received;
    IF v_new_received > v_po_item.quantity_ordered THEN
      RAISE EXCEPTION 'Quantity received exceeds quantity ordered';
    END IF;

    UPDATE public.purchase_order_items
    SET quantity_received=v_new_received
    WHERE id=v_po_item.id;

    UPDATE public.product_variants
    SET stock_quantity=stock_quantity+v_item.quantity_received
    WHERE id=v_po_item.variant_id;

    INSERT INTO public.inventory_movements(
      variant_id,
      movement_type,
      quantity_change,
      reference_number,
      notes
    )
    VALUES (
      v_po_item.variant_id,
      'purchase',
      v_item.quantity_received,
      v_po.order_number,
      'Approved purchase order receiving'
    );
  END LOOP;

  SELECT count(*) FILTER (
           WHERE quantity_received=quantity_ordered
         ) INTO v_remaining
  FROM public.purchase_order_items
  WHERE purchase_order_id=p_purchase_order_id;

  SELECT count(*) INTO v_item_count
  FROM public.purchase_order_items
  WHERE purchase_order_id=p_purchase_order_id;

  IF v_remaining=v_item_count THEN
    v_status:='received';
  ELSE
    v_status:='partially_received';
  END IF;

  UPDATE public.purchase_orders
  SET status=v_status
  WHERE id=p_purchase_order_id;

  RETURN QUERY
  SELECT p_purchase_order_id,v_status;
END
$function$;

REVOKE ALL ON FUNCTION public.receive_purchase_order(bigint,jsonb)
FROM PUBLIC, anon;

GRANT EXECUTE ON FUNCTION public.receive_purchase_order(bigint,jsonb)
TO authenticated;

COMMIT;
