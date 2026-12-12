-- KRAHILA verified customer-order RPC.
-- EXECUTED 2026-12-12 against the connected Supabase project.
-- Creates pending orders only; no payment gateway or fulfilled order behavior.

BEGIN;

DO $preflight$
BEGIN
  IF to_regclass('public.customers') IS NULL
     OR to_regclass('public.customer_addresses') IS NULL
     OR to_regclass('public.sales') IS NULL
     OR to_regclass('public.sale_items') IS NULL
     OR to_regclass('public.payments') IS NULL
     OR to_regclass('public.products') IS NULL
     OR to_regclass('public.product_variants') IS NULL
     OR to_regclass('public.inventory_movements') IS NULL
     OR to_regclass('public.shipping_methods') IS NULL
     OR to_regclass('public.shipping_zones') IS NULL
  THEN
    RAISE EXCEPTION 'Customer order preflight failed: required public tables are missing';
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.columns
    WHERE table_schema='public' AND table_name='customer_addresses'
      AND column_name='user_id'
  ) THEN
    RAISE EXCEPTION 'Customer order preflight failed: customer_addresses.user_id is missing';
  END IF;
END
$preflight$;

ALTER TABLE public.customers
  ADD COLUMN IF NOT EXISTS auth_user_id uuid;

ALTER TABLE public.sales
  ADD COLUMN IF NOT EXISTS idempotency_key text,
  ADD COLUMN IF NOT EXISTS shipping_method_id bigint,
  ADD COLUMN IF NOT EXISTS shipping_method_name_snapshot text,
  ADD COLUMN IF NOT EXISTS shipping_method_fee numeric(10,2),
  ADD COLUMN IF NOT EXISTS shipping_zone_id bigint,
  ADD COLUMN IF NOT EXISTS shipping_zone_name_snapshot text,
  ADD COLUMN IF NOT EXISTS shipping_zone_fee numeric(10,2),
  ADD COLUMN IF NOT EXISTS shipping_total numeric(12,2);

ALTER TABLE public.sale_items
  ADD COLUMN IF NOT EXISTS product_name_snapshot text,
  ADD COLUMN IF NOT EXISTS sku_snapshot text,
  ADD COLUMN IF NOT EXISTS size_snapshot text,
  ADD COLUMN IF NOT EXISTS color_snapshot text;

DO $fk$
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM pg_constraint
    WHERE conname='customers_auth_user_id_fkey'
      AND conrelid='public.customers'::regclass
  ) THEN
    ALTER TABLE public.customers
      ADD CONSTRAINT customers_auth_user_id_fkey
      FOREIGN KEY (auth_user_id) REFERENCES auth.users(id) ON DELETE CASCADE;
  END IF;
END
$fk$;

CREATE UNIQUE INDEX IF NOT EXISTS customers_auth_user_id_key
ON public.customers(auth_user_id)
WHERE auth_user_id IS NOT NULL;

CREATE UNIQUE INDEX IF NOT EXISTS sales_idempotency_key_key
ON public.sales(idempotency_key)
WHERE idempotency_key IS NOT NULL;

CREATE OR REPLACE FUNCTION public.create_customer_order(
  p_idempotency_key uuid,
  p_saved_address_id bigint,
  p_shipping_method_id bigint,
  p_items jsonb
)
RETURNS TABLE (
  sale_id bigint,
  sale_number text,
  sale_status text,
  payment_status text
)
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path=''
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

  RETURN QUERY
  SELECT s.id,
         s.sale_number::text,
         s.sale_status,
         s.payment_status
  FROM public.sales s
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

  SELECT * INTO v_zone
  FROM public.shipping_zones
  WHERE is_active=true
    AND (
      (province IS NOT NULL AND lower(province)=lower(v_address.province))
      OR (city_or_municipality IS NOT NULL
          AND lower(city_or_municipality)=lower(v_address.city_or_municipality))
    )
  ORDER BY
    CASE
      WHEN province IS NOT NULL
       AND lower(province)=lower(v_address.province)
       AND city_or_municipality IS NOT NULL
       AND lower(city_or_municipality)=lower(v_address.city_or_municipality)
      THEN 1
      WHEN province IS NOT NULL
       AND lower(province)=lower(v_address.province)
      THEN 2
      ELSE 3
    END,
    id
  LIMIT 1;

  IF v_zone.id IS NOT NULL THEN
    v_shipping_zone_fee := v_zone.shipping_fee;
  END IF;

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
      AS x(variant_id bigint, quantity integer)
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
    FOR UPDATE OF pv;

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
  v_sale_number := 'KRA-' || upper(replace(p_idempotency_key::text,'-',''));

  INSERT INTO public.sales(
    customer_id,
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
    v_customer_id,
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
  RETURNING id, sale_status, payment_status
  INTO v_sale_id, v_sale_status, v_payment_status;

  FOR v_item IN
    SELECT variant_id, quantity
    FROM jsonb_to_recordset(p_items)
      AS x(variant_id bigint, quantity integer)
  LOOP
    SELECT pv.*, p.name AS product_name, p.sku AS product_sku, p.price AS product_price
    INTO v_variant
    FROM public.product_variants pv
    JOIN public.products p ON p.id=pv.product_id
    WHERE pv.id=v_item.variant_id
      AND p.is_active=true
    FOR UPDATE OF pv;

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
$function$;

REVOKE ALL ON FUNCTION public.create_customer_order(uuid,bigint,bigint,jsonb)
FROM PUBLIC, anon;

GRANT EXECUTE ON FUNCTION public.create_customer_order(uuid,bigint,bigint,jsonb)
TO authenticated;

COMMIT;
