-- Supplier catalog links are independent of purchase history.
create table public.supplier_products (
 id bigint generated always as identity primary key,
 supplier_id bigint not null references public.suppliers(id),
 product_id bigint not null references public.products(id),
 unique(supplier_id, product_id)
);
alter table public.supplier_products enable row level security;
revoke all on public.supplier_products from anon, authenticated, public;
grant select on public.supplier_products to authenticated;
create policy supplier_product_read on public.supplier_products for select to authenticated
 using (exists(select from public.profiles where id=(select auth.uid()) and role in ('admin','manager')));

create table public.purchase_receipts (
 id bigint generated always as identity primary key,
 item_id bigint not null references public.purchase_order_items(id),
 receipt_ref text not null,
 units integer not null check(units>0),
 prior_units integer not null check(prior_units>=0),
 received_by uuid not null,
 received_at timestamptz not null default now(),
 unique(item_id,receipt_ref), unique(item_id,prior_units)
);
alter table public.purchase_receipts enable row level security;
revoke all on public.purchase_receipts from anon, authenticated, public;
grant select on public.purchase_receipts to authenticated;
create policy receipt_staff_read on public.purchase_receipts for select to authenticated
 using (exists(select from public.profiles where id=(select auth.uid()) and role in ('admin','manager','inventory')));

create function public.save_supplier_catalog(p_id bigint,p_details jsonb,p_products bigint[])
returns bigint language plpgsql security definer set search_path='' as $$
declare v_id bigint; v_name text:=trim(p_details->>'supplier_name');
begin
 if not exists(select from public.profiles where id=auth.uid() and role in ('admin','manager')) then
   raise exception 'Supplier management access required';
 end if;
 if coalesce(v_name,'')='' or length(p_details->>'address')>1000 or p_products is null then
   raise exception 'Invalid supplier';
 end if;
 perform pg_advisory_xact_lock(hashtextextended(lower(v_name),0));
 if exists(select from public.suppliers where lower(trim(supplier_name))=lower(v_name) and id is distinct from p_id)
 then raise exception 'Supplier name already exists'; end if;
 if p_id is null then
    insert into public.suppliers(supplier_name) values(v_name) returning id into v_id;
 else
    select id into strict v_id from public.suppliers where id=p_id for update;
 end if;
 update public.suppliers set supplier_name=v_name,contact_person=p_details->>'contact_person',
 phone=p_details->>'phone',email=p_details->>'email',address=p_details->>'address'
 where id=v_id;
 if cardinality(p_products)<>(select count(*) from public.products where id=any(p_products) and is_active)
 then raise exception 'Invalid product choice'; end if;
 delete from public.supplier_products where supplier_id=v_id and not(product_id=any(p_products));
 insert into public.supplier_products(supplier_id,product_id)
 select v_id,x from unnest(p_products) x on conflict do nothing;
 return v_id;
end $$;

create function public.order_supplier_stock(p_supplier bigint,p_number text,p_items jsonb)
returns bigint language plpgsql security definer set search_path='' as $$
declare po bigint; line record; total numeric:=0; ref text:=upper(trim(p_number));
begin
 if not exists(select from public.profiles where id=auth.uid() and role in ('admin','manager'))
 then raise exception 'Supplier management access required'; end if;
 if ref is null or ref !~ '^[A-Z0-9-]{3,32}$' or jsonb_typeof(p_items) is distinct from 'array'
 or jsonb_array_length(p_items) not between 1 and 100 then raise exception 'Invalid order'; end if;
 perform 1 from public.suppliers where id=p_supplier and is_active for share;
 if not found then raise exception 'Inactive supplier'; end if;
 insert into public.purchase_orders(supplier_id,order_number,order_date,status,notes)
 values(p_supplier,'DEMO-PO-'||ref,(now() at time zone 'Asia/Manila')::date,'ordered','[DEMO DATA] Academic receiving only')
 returning id into po;
 for line in select * from jsonb_to_recordset(p_items) x(variant_id bigint,qty integer,cost numeric) order by variant_id loop
    if line.qty is null or line.qty not between 1 and 10000 or line.cost is null or line.cost not between 0 and 999999
      or round(line.cost,2)<>line.cost or exists(select from public.purchase_order_items where purchase_order_id=po and variant_id=line.variant_id)
    then raise exception 'Invalid or repeated line'; end if;
    perform 1 from public.product_variants v join public.products p on p.id=v.product_id
      join public.supplier_products sp on sp.product_id=p.id
      where v.id=line.variant_id and sp.supplier_id=p_supplier and p.is_active and p.sku like 'KRA-DEMO-%'
      for share of p,sp,v;
    if not found then raise exception 'Variant not supplied'; end if;
    insert into public.purchase_order_items(purchase_order_id,variant_id,quantity_ordered,unit_cost)
      values(po,line.variant_id,line.qty,line.cost);
    total:=total+line.qty*line.cost;
 end loop;
 update public.purchase_orders set total_amount=total where id=po;
 return po;
end $$;
create function public.receive_supplier_stock(p_order bigint,p_item bigint,p_prior integer,p_units integer,p_reference text)
returns bigint language plpgsql security definer set search_path='' as $$
declare po public.purchase_orders%rowtype; item public.purchase_order_items%rowtype;
 ref text:=upper(trim(p_reference)); receipt bigint;
begin
 if not exists(select from public.profiles where id=auth.uid() and role in ('admin','manager','inventory'))
 then raise exception 'Receiving access required'; end if;
 select * into strict po from public.purchase_orders where id=p_order for update;
 if po.status is null or po.status not in ('ordered','partially_received') or po.order_number not like 'DEMO-PO-%'
    or po.notes is distinct from '[DEMO DATA] Academic receiving only' or ref is null or ref !~ '^[A-Z0-9-]{3,32}$'
 then raise exception 'Invalid academic receipt'; end if;
 select * into strict item from public.purchase_order_items
 where id=p_item and purchase_order_id=po.id for update;
 if item.quantity_received is distinct from p_prior or p_prior is null or p_units is null
    or p_units not between 1 and item.quantity_ordered-p_prior then raise exception 'Stale or excessive receipt'; end if;
 perform 1 from public.product_variants v join public.products p on p.id=v.product_id
 where v.id=item.variant_id and p.is_active and p.sku like 'KRA-DEMO-%' for share of p;
 if not found then raise exception 'Inactive or non-demo product'; end if;
 insert into public.purchase_receipts(item_id,receipt_ref,units,prior_units,received_by)
 values(item.id,ref,p_units,p_prior,auth.uid()) returning id into receipt;
 update public.product_variants set stock_quantity=stock_quantity+p_units where id=item.variant_id;
 update public.purchase_order_items set quantity_received=p_prior+p_units where id=item.id;
 insert into public.inventory_movements(variant_id,movement_type,quantity_change,reference_number,notes)
 values(item.variant_id,'purchase',p_units,po.order_number||'/'||ref,'[DEMO DATA] Receipt '||receipt);
 update public.purchase_orders set status=case when exists(
    select from public.purchase_order_items where purchase_order_id=po.id and quantity_received<quantity_ordered
 ) then 'partially_received' else 'received' end where id=po.id;
 return receipt;
end $$;

revoke all on function public.save_supplier_catalog(bigint,jsonb,bigint[]), public.order_supplier_stock(bigint,text,jsonb),
 public.receive_supplier_stock(bigint,bigint,integer,integer,text) from public,anon,authenticated;
grant execute on function public.save_supplier_catalog(bigint,jsonb,bigint[]), public.order_supplier_stock(bigint,text,jsonb),
 public.receive_supplier_stock(bigint,bigint,integer,integer,text) to authenticated;

-- No existing suppliers at inspection. Never assign sample links to real records.
with samples as (
 insert into public.suppliers(supplier_name,contact_person,phone,email,address)
 select * from (values
 ('[DEMO] North Court Footwear','Ana Reyes','09000009801','court@example.invalid','Sample Street 1, Bacolod City'),
 ('[DEMO] Negros Leather Works','Luis Ramos','09000009802','leather@example.invalid','Sample Street 2, Silay City'),
 ('[DEMO] Coastline Sandals','Mila Cruz','09000009803','coast@example.invalid','Sample Street 3, Talisay City')
 ) x where not exists(select from public.suppliers)
 returning id,email
)
insert into public.supplier_products(supplier_id,product_id)
 select s.id,p.id from samples s cross join public.products p join public.categories c on c.id=p.category_id
 where p.is_active and p.sku like 'KRA-DEMO-%' and s.email=case
 when c.name in ('Sports Shoes','Sneakers') then 'court@example.invalid'
 when c.name in ('Formal Shoes','Casual Shoes') then 'leather@example.invalid'
 when c.name='Sandals' then 'coast@example.invalid' end;
