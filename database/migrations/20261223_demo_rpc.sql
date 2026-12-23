CREATE OR REPLACE FUNCTION public.create_customer_order(p_idempotency_key uuid, p_saved_address_id bigint, p_shipping_method_id bigint, p_items jsonb)
 RETURNS TABLE(sale_id bigint, sale_number text, sale_status text, payment_status text)
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
DECLARE
  v_user_id uuid := auth.uid();
  v_profile_role text;
  v_customer_id bigint;
  v_address record;
  v_method record;
  v_zone record;
  v_item record;
  v_variant record;
  v_product record;
  v_quantity integer;
  v_subtotal numeric(12,2) := 0;
  v_shipping_method_fee numeric(10,2) := 0;
  v_shipping_zone_fee numeric(10,2) := 0;
  v_shipping_total numeric(12,2) := 0;
  v_total numeric(12,2) := 0;
  v_sale_id bigint;
  v_sale_number text;
  v_sale_status text;
  v_payment_status text;
  v_sale_item_id bigint;
BEGIN
  IF v_user_id IS NULL THEN
    RAISE EXCEPTION 'Authentication required';
  END IF;

  SELECT role INTO v_profile_role
  FROM public.profiles
  WHERE id=v_user_id;

  IF v_profile_role IS DISTINCT FROM 'customer' THEN
    RAISE EXCEPTION 'Customer role required';
  END IF;

  IF p_idempotency_key IS NULL
     OR p_saved_address_id IS NULL
     OR p_shipping_method_id IS NULL
     OR p_items IS NULL
     OR jsonb_typeof(p_items) <> 'array'
     OR jsonb_array_length(p_items)=0
  THEN
    RAISE EXCEPTION 'Invalid customer order request';
  END IF;

  IF p_items IS NULL OR jsonb_array_length(p_items)>200 OR
    (SELECT count(distinct variant_id) FROM jsonb_to_recordset(p_items) x(variant_id bigint))<>jsonb_array_length(p_items)
    THEN RAISE EXCEPTION 'Invalid or duplicate options'; END IF;
  PERFORM pg_advisory_xact_lock(hashtextextended(v_user_id::text,0));
  RETURN QUERY
  SELECT s.id,
         s.sale_number::text,
         s.sale_status,
         s.payment_status
  FROM public.sales s
  JOIN public.customers owner ON owner.id=s.customer_id AND owner.auth_user_id=v_user_id
  WHERE s.idempotency_key=p_idempotency_key::text;

  IF FOUND THEN
    RETURN;
  END IF;

  SELECT * INTO v_address
  FROM public.customer_addresses
  WHERE id=p_saved_address_id
    AND user_id=v_user_id;

  IF v_address.id IS NULL THEN
    RAISE EXCEPTION 'Saved address not found';
  END IF;

  SELECT * INTO v_method
  FROM public.shipping_methods
  WHERE id=p_shipping_method_id
    AND is_active=true;

  IF v_method.id IS NULL THEN
    RAISE EXCEPTION 'Shipping method unavailable';
  END IF;

  v_shipping_method_fee := v_method.shipping_fee;

  SELECT * INTO v_zone FROM public.shipping_zones
  WHERE is_active AND lower(trim(v_address.province))=lower(province)
    AND (city_or_municipality IS NULL OR lower(trim(v_address.city_or_municipality)) IN ('bacolod','bacolod city') AND city_or_municipality='Bacolod City')
  ORDER BY city_or_municipality NULLS LAST, id LIMIT 1;
  IF v_zone.id IS NULL THEN RAISE EXCEPTION 'Outside demo shipping zone'; END IF;
  v_shipping_zone_fee := v_zone.shipping_fee;
  v_shipping_total := v_shipping_method_fee + v_shipping_zone_fee;

  SELECT id INTO v_customer_id
  FROM public.customers
  WHERE auth_user_id=v_user_id;

  IF v_customer_id IS NULL THEN
    INSERT INTO public.customers(
      auth_user_id,
      full_name,
      email,
      phone,
      address
    )
    VALUES (
      v_user_id,
      coalesce(v_address.full_name, 'KRAHILA Customer'),
      coalesce(auth.jwt()->>'email', NULL),
      v_address.phone,
      trim(
        concat_ws(', ',
          v_address.street_address,
          v_address.apartment,
          v_address.barangay,
          v_address.city_or_municipality,
          v_address.province,
          v_address.postal_code
        )
      )
    )
    RETURNING id INTO v_customer_id;
  END IF;

  FOR v_item IN
    SELECT variant_id, quantity
    FROM jsonb_to_recordset(p_items)
      AS x(variant_id bigint, quantity integer) ORDER BY variant_id
  LOOP
    IF v_item.variant_id IS NULL
       OR v_item.quantity IS NULL
       OR v_item.quantity<=0
       OR v_item.quantity>99
    THEN
      RAISE EXCEPTION 'Invalid cart item';
    END IF;

    SELECT pv.*, p.name AS product_name, p.sku AS product_sku, p.price AS product_price
    INTO v_variant
    FROM public.product_variants pv
    JOIN public.products p ON p.id=pv.product_id
    WHERE pv.id=v_item.variant_id
      AND p.is_active=true
    FOR UPDATE OF pv FOR SHARE OF p;

    IF v_variant.id IS NULL THEN
      RAISE EXCEPTION 'Verified product variant unavailable';
    END IF;

    IF v_variant.stock_quantity < v_item.quantity THEN
      RAISE EXCEPTION 'Insufficient stock';
    END IF;

    v_subtotal := v_subtotal
      + (v_variant.product_price * v_item.quantity);
  END LOOP;

  v_subtotal := round(v_subtotal, 2);
  v_total := round(v_subtotal + v_shipping_total, 2);
  v_sale_number := 'KRA-DEMO-WEB-' || upper(replace(p_idempotency_key::text,'-',''));

  INSERT INTO public.sales(
    notes, customer_id,
    sale_number,
    sale_date,
    subtotal,
    discount,
    total_amount,
    payment_method,
    payment_status,
    sale_status,
    idempotency_key,
    shipping_method_id,
    shipping_method_name_snapshot,
    shipping_method_fee,
    shipping_zone_id,
    shipping_zone_name_snapshot,
    shipping_zone_fee,
    shipping_total
  )
  VALUES (
    '[DEMO DATA] Web reservation only', v_customer_id,
    v_sale_number,
    now(),
    v_subtotal,
    0,
    v_total,
    'other',
    'pending',
    'pending',
    p_idempotency_key::text,
    v_method.id,
    v_method.method_name,
    v_shipping_method_fee,
    v_zone.id,
    v_zone.zone_name,
    v_shipping_zone_fee,
    v_shipping_total
  )
  RETURNING sales.id, sales.sale_status, sales.payment_status
  INTO v_sale_id, v_sale_status, v_payment_status;

  FOR v_item IN
    SELECT variant_id, quantity
    FROM jsonb_to_recordset(p_items)
      AS x(variant_id bigint, quantity integer) ORDER BY variant_id
  LOOP
    SELECT pv.*, p.name AS product_name, p.sku AS product_sku, p.price AS product_price
    INTO v_variant
    FROM public.product_variants pv
    JOIN public.products p ON p.id=pv.product_id
    WHERE pv.id=v_item.variant_id
      AND p.is_active=true
    FOR UPDATE OF pv FOR SHARE OF p;

    INSERT INTO public.sale_items(
      sale_id,
      variant_id,
      quantity,
      unit_price,
      discount,
      line_total,
      product_name_snapshot,
      sku_snapshot,
      size_snapshot,
      color_snapshot
    )
    VALUES (
      v_sale_id,
      v_variant.id,
      v_item.quantity,
      v_variant.product_price,
      0,
      round(v_variant.product_price * v_item.quantity, 2),
      v_variant.product_name,
      v_variant.product_sku,
      v_variant.size,
      v_variant.color
    )
    RETURNING id INTO v_sale_item_id;

    UPDATE public.product_variants
    SET stock_quantity=stock_quantity-v_item.quantity
    WHERE id=v_variant.id;

    INSERT INTO public.inventory_movements(
      variant_id,
      movement_type,
      quantity_change,
      reference_number,
      notes
    )
    VALUES (
      v_variant.id,
      'sale',
      -v_item.quantity,
      v_sale_number,
      'Customer order reservation'
    );
  END LOOP;

  INSERT INTO public.payments(
    sale_id,
    payment_reference,
    payment_method,
    amount,
    status,
    paid_at,
    notes
  )
  VALUES (
    v_sale_id,
    'PENDING-' || v_sale_number,
    'other',
    v_total,
    'pending',
    NULL,
    'No payment gateway confirmed'
  );

  RETURN QUERY
  SELECT v_sale_id,
         v_sale_number,
         v_sale_status,
         v_payment_status;
END
$function$
;
REVOKE ALL ON FUNCTION public.create_customer_order(uuid,bigint,bigint,jsonb) FROM public,anon;
GRANT EXECUTE ON FUNCTION public.create_customer_order(uuid,bigint,bigint,jsonb) TO authenticated;
CREATE POLICY own_customer_order_link ON public.customers FOR SELECT TO authenticated USING (auth_user_id=(SELECT auth.uid()));
CREATE FUNCTION public.cancel_demo_reservation(p_number text) RETURNS boolean LANGUAGE plpgsql SECURITY DEFINER SET search_path='' AS $$
DECLARE s public.sales%rowtype; item record;
BEGIN
 SELECT a.* INTO s FROM public.sales a JOIN public.customers c ON c.id=a.customer_id
 WHERE a.sale_number=p_number AND a.sale_number LIKE 'KRA-DEMO-WEB-%' AND a.notes='[DEMO DATA] Web reservation only'
 AND (c.auth_user_id=auth.uid() OR EXISTS(SELECT FROM public.profiles WHERE id=auth.uid() AND role IN ('admin','manager')))
 FOR UPDATE OF a;
 IF NOT FOUND OR s.sale_status<>'pending' OR s.payment_status<>'pending' THEN RETURN false; END IF;
 UPDATE public.payments SET status='failed', notes='Demo reservation cancelled' WHERE sale_id=s.id AND status='pending';
 IF NOT FOUND THEN RAISE EXCEPTION 'Payment state changed'; END IF;
 FOR item IN SELECT variant_id,quantity FROM public.sale_items WHERE sale_id=s.id ORDER BY variant_id LOOP
 UPDATE public.product_variants SET stock_quantity=stock_quantity+item.quantity WHERE id=item.variant_id;
 IF NOT FOUND THEN RAISE EXCEPTION 'Missing variant'; END IF;
 INSERT INTO public.inventory_movements(variant_id,movement_type,quantity_change,reference_number,notes)
 VALUES(item.variant_id,'return',item.quantity,p_number,'Demo cancellation');
 END LOOP;
 UPDATE public.sales SET sale_status='cancelled', payment_status='cancelled' WHERE id=s.id;
 RETURN true;
END $$;
REVOKE ALL ON FUNCTION public.cancel_demo_reservation(text) FROM public,anon;
GRANT EXECUTE ON FUNCTION public.cancel_demo_reservation(text) TO authenticated;
