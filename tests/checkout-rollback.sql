-- Isolated database regression. Run as project operator in a single transaction.
-- JWT subject is set only for the transaction, with no session tokens or login.
-- No customer or order data persists. Identity sequences can advance.
BEGIN;
DO $check$
DECLARE u uuid; a bigint; m bigint; v bigint; n int; r record; k uuid:=gen_random_uuid(); items jsonb;
BEGIN
 SELECT id INTO STRICT u FROM public.profiles WHERE role='customer' ORDER BY created_at LIMIT 1;
 PERFORM set_config('request.jwt.claim.sub',u::text,true);
 INSERT INTO public.customer_addresses(user_id,full_name,phone,street_address,barangay,city_or_municipality,province,postal_code)
 VALUES(u,'Demo QA','09000009999','QA Street','Demo','Bacolod City','Negros Occidental','6100') RETURNING id INTO a;
 SELECT id INTO STRICT m FROM public.shipping_methods WHERE method_name='Demo Standard';
 SELECT pv.id,pv.stock_quantity INTO STRICT v,n FROM public.product_variants pv JOIN public.products p ON pv.product_id=p.id WHERE p.is_active AND pv.stock_quantity>0 ORDER BY pv.id LIMIT 1;
 items:=jsonb_build_array(jsonb_build_object('variant_id',v,'quantity',1));
 SET LOCAL ROLE authenticated;
 IF NOT EXISTS (SELECT FROM public.products p JOIN public.product_variants pv ON pv.product_id=p.id WHERE pv.id=v) THEN RAISE EXCEPTION 'Catalog unavailable'; END IF;
 BEGIN
 PERFORM public.create_customer_order(gen_random_uuid(),a,m,items||items);
 RAISE EXCEPTION 'Duplicate accepted';
 EXCEPTION WHEN OTHERS THEN IF SQLERRM <> 'Invalid or duplicate options' THEN RAISE; END IF; END;
 BEGIN
 PERFORM public.create_customer_order(gen_random_uuid(),a,m,jsonb_build_array(jsonb_build_object('variant_id',v,'quantity',99)));
 RAISE EXCEPTION 'Oversell accepted';
 EXCEPTION WHEN OTHERS THEN IF SQLERRM <> 'Insufficient stock' THEN RAISE; END IF; END;
 SELECT * INTO STRICT r FROM public.create_customer_order(k,a,m,items);
 IF (SELECT sale_id FROM public.create_customer_order(k,a,m,items)) IS DISTINCT FROM r.sale_id OR
 (SELECT stock_quantity FROM public.product_variants WHERE id=v)<>n-1 OR
 (SELECT shipping_total FROM public.sales WHERE id=r.sale_id)<>75 THEN RAISE EXCEPTION 'Reservation failed'; END IF;
 IF NOT EXISTS(SELECT FROM public.sales WHERE id=r.sale_id) OR NOT EXISTS(SELECT FROM public.sale_items WHERE sale_id=r.sale_id) THEN RAISE EXCEPTION 'History hidden'; END IF;
 PERFORM set_config('request.jwt.claim.sub',gen_random_uuid()::text,true);
 IF EXISTS(SELECT FROM public.sales WHERE id=r.sale_id) OR public.cancel_demo_reservation(r.sale_number) THEN RAISE EXCEPTION 'Access leak'; END IF;
 PERFORM set_config('request.jwt.claim.sub',u::text,true);
 IF NOT public.cancel_demo_reservation(r.sale_number) THEN RAISE EXCEPTION 'Cancel failed'; END IF;
 IF public.cancel_demo_reservation(r.sale_number) OR (SELECT stock_quantity FROM public.product_variants WHERE id=v)<>n THEN RAISE EXCEPTION 'Stock failed'; END IF;
END $check$;
ROLLBACK;
