-- KRAHILA staff POS, return, and payment RPCs.
-- Prepared for execution after staff accounts exist.
-- No records are changed until an RPC is called by an authorized staff role.

BEGIN;

CREATE OR REPLACE FUNCTION public.create_staff_sale(
  p_customer_id bigint,
  p_items jsonb,
  p_payment_method text,
  p_notes text
)
RETURNS TABLE(sale_id bigint,sale_number text,sale_status text,payment_status text)
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path=''
AS $function$
DECLARE
  v_role text;
  v_item record;
  v_variant record;
  v_subtotal numeric(12,2):=0;
  v_sale_id bigint;
  v_sale_number text;
  v_sale_item_id bigint;
BEGIN
  IF auth.uid() IS NULL THEN RAISE EXCEPTION 'Authentication required'; END IF;
  SELECT role INTO v_role FROM public.profiles WHERE id=auth.uid();
  IF v_role NOT IN ('admin','manager','sales') THEN
    RAISE EXCEPTION 'Sales role required';
  END IF;
  IF p_items IS NULL OR jsonb_typeof(p_items)<>'array' OR jsonb_array_length(p_items)=0 THEN
    RAISE EXCEPTION 'Invalid sale items';
  END IF;
  IF p_payment_method IS NULL OR p_payment_method NOT IN ('cash','gcash','maya','bank_transfer','other') THEN
    RAISE EXCEPTION 'Invalid payment method';
  END IF;
  IF p_customer_id IS NOT NULL AND NOT EXISTS (
    SELECT 1 FROM public.customers WHERE id=p_customer_id
  ) THEN
    RAISE EXCEPTION 'Customer not found';
  END IF;

  FOR v_item IN
    SELECT variant_id,quantity
    FROM jsonb_to_recordset(p_items) AS x(variant_id bigint,quantity integer)
  LOOP
    IF v_item.variant_id IS NULL OR v_item.quantity IS NULL OR v_item.quantity<=0 OR v_item.quantity>99 THEN
      RAISE EXCEPTION 'Invalid sale item';
    END IF;
    SELECT pv.*,p.sku,p.price
    INTO v_variant
    FROM public.product_variants pv
    JOIN public.products p ON p.id=pv.product_id
    WHERE pv.id=v_item.variant_id AND p.is_active=true
    FOR UPDATE OF pv;
    IF v_variant.id IS NULL THEN RAISE EXCEPTION 'Active variant not found'; END IF;
    IF v_variant.sku LIKE 'KRA-DEMO-%' THEN RAISE EXCEPTION 'Demo catalog cannot be sold'; END IF;
    IF v_variant.stock_quantity<v_item.quantity THEN RAISE EXCEPTION 'Insufficient stock'; END IF;
    v_subtotal:=v_subtotal+(v_variant.price*v_item.quantity);
  END LOOP;

  v_subtotal:=round(v_subtotal,2);
  v_sale_number:='POS-'||replace(gen_random_uuid()::text,'-','');

  INSERT INTO public.sales(
    customer_id,sale_number,sale_date,subtotal,discount,total_amount,
    payment_method,payment_status,sale_status,notes
  )
  VALUES (
    p_customer_id,v_sale_number,now(),v_subtotal,0,v_subtotal,
    p_payment_method,'pending','completed',NULLIF(trim(p_notes),'')
  )
  RETURNING id INTO v_sale_id;

  FOR v_item IN
    SELECT variant_id,quantity
    FROM jsonb_to_recordset(p_items) AS x(variant_id bigint,quantity integer)
  LOOP
    SELECT pv.*,p.sku,p.price
    INTO v_variant
    FROM public.product_variants pv
    JOIN public.products p ON p.id=pv.product_id
    WHERE pv.id=v_item.variant_id
    FOR UPDATE OF pv;
    INSERT INTO public.sale_items(
      sale_id,variant_id,quantity,unit_price,discount,line_total
    )
    VALUES (
      v_sale_id,v_variant.id,v_item.quantity,v_variant.price,0,
      round(v_variant.price*v_item.quantity,2)
    );
    UPDATE public.product_variants
    SET stock_quantity=stock_quantity-v_item.quantity
    WHERE id=v_variant.id;
    INSERT INTO public.inventory_movements(
      variant_id,movement_type,quantity_change,reference_number,notes
    )
    VALUES (
      v_variant.id,'sale',-v_item.quantity,v_sale_number,'Staff POS sale'
    );
  END LOOP;

  RETURN QUERY
  SELECT v_sale_id,v_sale_number,'completed'::text,'pending'::text;
END
$function$;

CREATE OR REPLACE FUNCTION public.create_sales_return(
  p_sale_id bigint,
  p_reason text,
  p_notes text,
  p_items jsonb
)
RETURNS TABLE(return_id bigint,return_number text,return_status text)
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path=''
AS $function$
DECLARE
  v_role text;
  v_item record;
  v_sale_item record;
  v_return_id bigint;
  v_return_number text;
  v_already_returned integer;
BEGIN
  IF auth.uid() IS NULL THEN RAISE EXCEPTION 'Authentication required'; END IF;
  SELECT role INTO v_role FROM public.profiles WHERE id=auth.uid();
  IF v_role NOT IN ('admin','manager','sales') THEN RAISE EXCEPTION 'Returns role required'; END IF;
  IF NOT EXISTS (SELECT 1 FROM public.sales WHERE id=p_sale_id) THEN
    RAISE EXCEPTION 'Sale not found';
  END IF;
  IF p_items IS NULL OR jsonb_typeof(p_items)<>'array' OR jsonb_array_length(p_items)=0 THEN
    RAISE EXCEPTION 'Invalid return items';
  END IF;

  v_return_number:='RET-'||replace(gen_random_uuid()::text,'-','');
  INSERT INTO public.sales_returns(sale_id,return_number,reason,status,notes)
  VALUES(p_sale_id,v_return_number,NULLIF(trim(p_reason),''),'pending',NULLIF(trim(p_notes),''))
  RETURNING id INTO v_return_id;

  FOR v_item IN
    SELECT sale_item_id,quantity_returned,condition,notes
    FROM jsonb_to_recordset(p_items)
      AS x(sale_item_id bigint,quantity_returned integer,condition text,notes text)
  LOOP
    IF v_item.quantity_returned IS NULL OR v_item.quantity_returned<=0 THEN
      RAISE EXCEPTION 'Invalid return quantity';
    END IF;
    IF v_item.condition IS NULL OR v_item.condition NOT IN ('good','damaged','defective') THEN
      RAISE EXCEPTION 'Invalid return condition';
    END IF;
    SELECT *
    INTO v_sale_item
    FROM public.sale_items
    WHERE id=v_item.sale_item_id AND sale_id=p_sale_id
    FOR UPDATE;
    IF v_sale_item.id IS NULL THEN RAISE EXCEPTION 'Sale item not found'; END IF;
    SELECT coalesce(sum(sri.quantity_returned),0)
    INTO v_already_returned
    FROM public.sales_return_items sri
    JOIN public.sales_returns sr ON sr.id=sri.return_id
    WHERE sri.sale_item_id=v_item.sale_item_id
      AND sr.status<> 'rejected';
    IF v_already_returned+v_item.quantity_returned>v_sale_item.quantity THEN
      RAISE EXCEPTION 'Returned quantity exceeds sold quantity';
    END IF;
    INSERT INTO public.sales_return_items(
      return_id,sale_item_id,quantity_returned,condition,notes
    )
    VALUES(
      v_return_id,v_item.sale_item_id,v_item.quantity_returned,
      v_item.condition,NULLIF(trim(v_item.notes),'')
    );
  END LOOP;

  RETURN QUERY SELECT v_return_id,v_return_number,'pending'::text;
END
$function$;

CREATE OR REPLACE FUNCTION public.record_sales_payment(
  p_sale_id bigint,
  p_payment_reference text,
  p_payment_method text,
  p_amount numeric,
  p_status text,
  p_notes text
)
RETURNS TABLE(payment_id bigint,payment_status text,sale_payment_status text)
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path=''
AS $function$
DECLARE
  v_role text;
  v_sale record;
  v_payment_id bigint;
  v_paid_total numeric(12,2);
  v_sale_status text;
BEGIN
  IF auth.uid() IS NULL THEN RAISE EXCEPTION 'Authentication required'; END IF;
  SELECT role INTO v_role FROM public.profiles WHERE id=auth.uid();
  IF v_role NOT IN ('admin','manager','sales') THEN RAISE EXCEPTION 'Payment role required'; END IF;
  IF p_sale_id IS NULL OR p_amount IS NULL OR p_amount<=0 THEN RAISE EXCEPTION 'Invalid payment'; END IF;
  IF p_payment_method IS NULL OR p_payment_method NOT IN ('cash','gcash','maya','bank_transfer','other') THEN
    RAISE EXCEPTION 'Invalid payment method';
  END IF;
  IF p_status IS NULL OR p_status NOT IN ('pending','completed','failed','refunded') THEN
    RAISE EXCEPTION 'Invalid payment status';
  END IF;
  SELECT * INTO v_sale FROM public.sales WHERE id=p_sale_id;
  IF v_sale.id IS NULL THEN RAISE EXCEPTION 'Sale not found'; END IF;

  INSERT INTO public.payments(
    sale_id,payment_reference,payment_method,amount,status,paid_at,notes
  )
  VALUES(
    p_sale_id,NULLIF(trim(p_payment_reference),''),p_payment_method,p_amount,p_status,
    CASE WHEN p_status='completed' THEN now() ELSE NULL END,NULLIF(trim(p_notes),'')
  )
  RETURNING id INTO v_payment_id;

  IF p_status='completed' THEN
    SELECT coalesce(sum(amount),0)
    INTO v_paid_total
    FROM public.payments
    WHERE sale_id=p_sale_id AND status='completed';
    IF v_paid_total>=v_sale.total_amount THEN v_sale_status:='paid';
    ELSE v_sale_status:='partially_paid'; END IF;
  ELSIF p_status='failed' THEN
    v_sale_status:='cancelled';
  ELSE
    v_sale_status:='pending';
  END IF;

  UPDATE public.sales
  SET payment_status=v_sale_status
  WHERE id=p_sale_id;

  RETURN QUERY SELECT v_payment_id,p_status,v_sale_status;
END
$function$;

REVOKE ALL ON FUNCTION public.create_staff_sale(bigint,jsonb,text,text) FROM PUBLIC, anon;
REVOKE ALL ON FUNCTION public.create_sales_return(bigint,text,text,jsonb) FROM PUBLIC, anon;
REVOKE ALL ON FUNCTION public.record_sales_payment(bigint,text,text,numeric,text,text) FROM PUBLIC, anon;

GRANT EXECUTE ON FUNCTION public.create_staff_sale(bigint,jsonb,text,text) TO authenticated;
GRANT EXECUTE ON FUNCTION public.create_sales_return(bigint,text,text,jsonb) TO authenticated;
GRANT EXECUTE ON FUNCTION public.record_sales_payment(bigint,text,text,numeric,text,text) TO authenticated;

COMMIT;
