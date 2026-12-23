DO $launch$
BEGIN
 LOCK TABLE public.products,public.product_variants,public.shipping_methods,public.shipping_zones IN SHARE ROW EXCLUSIVE MODE;
 IF EXISTS(SELECT FROM public.products WHERE is_active) OR EXISTS(SELECT FROM public.shipping_methods)
 OR EXISTS(SELECT FROM public.shipping_zones) THEN RAISE EXCEPTION 'Configuration changed'; END IF;
 UPDATE public.products SET is_active=true WHERE sku IN ('KRA-DEMO-001','KRA-DEMO-002','KRA-DEMO-003','KRA-DEMO-004','KRA-DEMO-005','KRA-DEMO-006','KRA-DEMO-007','KRA-DEMO-008','KRA-DEMO-021','KRA-DEMO-022','KRA-DEMO-023','KRA-DEMO-024','KRA-DEMO-025','KRA-DEMO-026','KRA-DEMO-027','KRA-DEMO-028','KRA-DEMO-036','KRA-DEMO-037','KRA-DEMO-038','KRA-DEMO-039','KRA-DEMO-040','KRA-DEMO-041','KRA-DEMO-042','KRA-DEMO-043','KRA-DEMO-048','KRA-DEMO-049','KRA-DEMO-050','KRA-DEMO-051','KRA-DEMO-052','KRA-DEMO-053','KRA-DEMO-054','KRA-DEMO-055','KRA-DEMO-063','KRA-DEMO-064','KRA-DEMO-065','KRA-DEMO-066','KRA-DEMO-067','KRA-DEMO-068','KRA-DEMO-069','KRA-DEMO-070');
 IF (SELECT count(*) FROM public.products WHERE is_active)<>40 THEN RAISE EXCEPTION 'Catalog changed'; END IF;
 WITH initial AS (
 UPDATE public.product_variants v SET stock_quantity=CASE WHEN v.id%10=0 THEN 2 ELSE 8 END,reorder_level=3
 FROM public.products p WHERE p.id=v.product_id AND p.is_active AND v.stock_quantity=0
 RETURNING v.id,v.stock_quantity)
 INSERT INTO public.inventory_movements(variant_id,movement_type,quantity_change,reference_number,notes)
 SELECT id,'adjustment',stock_quantity,'DEMO-LAUNCH-2026','[DEMO DATA] Synthetic opening balance' FROM initial;
 IF (SELECT count(*) FROM public.inventory_movements WHERE reference_number='DEMO-LAUNCH-2026')<>200
 OR EXISTS(SELECT FROM public.products p JOIN public.product_variants v ON v.product_id=p.id WHERE p.is_active GROUP BY p.id HAVING count(*)<>5)
 THEN RAISE EXCEPTION 'Stock changed'; END IF;
 INSERT INTO public.shipping_methods(method_name,description,shipping_fee,estimated_days,is_active) VALUES
 ('Demo Standard','Simulation only',75,'3-5',true),('Demo Express','Simulation only',125,'1-2',true);
 INSERT INTO public.shipping_zones(zone_name,province,city_or_municipality,shipping_fee,is_active) VALUES
 ('Demo Bacolod','Negros Occidental','Bacolod City',0,true),('Demo Negros Occidental','Negros Occidental',null,35,true);
END $launch$;
