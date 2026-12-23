-- Rollback-only Supabase integration checks.
begin;
do $test$
declare u uuid; supplier bigint; variant bigint; product bigint; opening integer; po bigint; item bigint;
key text:=upper(replace(gen_random_uuid()::text,'-','')); payload jsonb;
begin
 select id into strict u from public.profiles where role='admin' limit 1;
 perform set_config('request.jwt.claim.sub',u::text,true);
 set local role authenticated;
 select v.id,p.id,v.stock_quantity into strict variant,product,opening from public.product_variants v join public.products p on p.id=v.product_id
 where p.is_active and p.sku like 'KRA-DEMO-%' order by v.id limit 1;
 supplier:=public.save_supplier_catalog(null,jsonb_build_object('supplier_name','QA '||key),array[product]);
 perform public.save_supplier_catalog(supplier,jsonb_build_object('supplier_name','Edited '||key,'phone','09000000000'),array[product]);
 payload:=jsonb_build_array(jsonb_build_object('variant_id',variant,'qty',4,'cost',999.25));
 po:=public.order_supplier_stock(supplier,key,payload);
 select id into strict item from public.purchase_order_items where purchase_order_id=po;
 begin perform public.order_supplier_stock(supplier,key,payload);raise exception 'Duplicate PO accepted';
 exception when unique_violation then null;end;
 perform public.receive_supplier_stock(po,item,0,2,'QA1');
 begin perform public.receive_supplier_stock(po,item,2,1,'QA1'); raise exception 'Duplicate receipt accepted';
 exception when unique_violation then null;end;
 begin perform public.receive_supplier_stock(po,item,0,1,'QA2');raise exception 'Stale receipt accepted';
 exception when others then if sqlerrm<>'Stale or excessive receipt' then raise; end if;end;
 begin perform public.receive_supplier_stock(po,item,2,3,'QA2');raise exception 'Excess receipt accepted';
 exception when others then if sqlerrm<>'Stale or excessive receipt' then raise; end if;end;
 if (select status from public.purchase_orders where id=po)<>'partially_received' then raise exception 'Bad partial status';end if;
 perform public.receive_supplier_stock(po,item,2,2,'QA2');
 update public.suppliers set is_active=false where id=supplier;
 begin perform public.order_supplier_stock(supplier,'NEW',payload);raise exception 'Archive failed';
 exception when others then if sqlerrm<>'Inactive supplier' then raise; end if;end;
 if (select count(*) from public.purchase_receipts where item_id=item)<>2 or
 (select stock_quantity from public.product_variants where id=variant)<>opening+4 or
 (select count(*) from public.inventory_movements where reference_number like 'DEMO-PO-'||key||'/%')<>2 or
 (select count(*) from public.purchase_orders where supplier_id=supplier and status='received' and total_amount=3997)<>1
 then raise exception 'Receipt inconsistent'; end if;
 perform set_config('request.jwt.claim.sub',gen_random_uuid()::text,true);
 begin perform public.receive_supplier_stock(po,item,4,1,'QA3');raise exception 'Access leak';
 exception when others then if sqlerrm<>'Receiving access required' then raise;end if;end;
end $test$;
rollback;
