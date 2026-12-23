begin;
do $$
declare u uuid; pid bigint; vid bigint; sid bigint; items jsonb; ref text:=replace(gen_random_uuid()::text,'-','');
begin
 select id into strict u from public.profiles where role='admin' limit 1;
 perform set_config('request.jwt.claim.sub',u::text,true);
 insert into public.products(sku,name,price,is_active,category_id) values(ref,'QA',150,true,1) returning id into pid;
 insert into public.product_costs values(pid,80);
 insert into public.product_variants(product_id,size,color,stock_quantity,reorder_level) values(pid,'39','Blue',4,1) returning id into vid;
 items:=jsonb_build_array(jsonb_build_object('variant_id',vid,'quantity',2));
 set local role authenticated;
 sid:=public.checkout_counter(items,'cash',ref,300,10,290,true);
 if not exists(select from public.sales where id=sid and total_amount=290 and payment_status='paid')
 or not exists(select from public.sale_items where sale_id=sid and unit_cost_snapshot=80)
 or not exists(select from public.product_variants where id=vid and stock_quantity=2) then raise exception 'Counter failed';end if;
 begin perform public.checkout_counter(items,'cash',ref,300,10,290,true);raise exception 'duplicate accepted';
 exception when others then if sqlerrm<>'Duplicate payment' then raise;end if;end;
 begin perform public.checkout_counter(items,'cash',ref||'2',100,10,290,true);raise exception 'underpaid';
 exception when others then if sqlerrm<>'Check total' then raise;end if;end;
 if not exists(select from public.product_variants where id=vid and stock_quantity=2) then raise exception 'Incorrect stock';end if;
end $$;
rollback;