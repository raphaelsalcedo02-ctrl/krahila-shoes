update public.categories set is_active=true where name in ('Sneakers','Formal Shoes','Casual Shoes','Sports Shoes','Sandals') and not is_active;
create table public.product_costs(
 product_id bigint primary key references public.products(id),
 unit_cost numeric(12,2) not null check(unit_cost>=0 and unit_cost<'Infinity'::numeric)
);
alter table public.product_costs enable row level security;
revoke all on public.product_costs from public,anon,authenticated;
grant select on public.product_costs to authenticated;
create policy cost_read on public.product_costs for select to authenticated using
(exists(select from public.profiles where id=auth.uid() and role in ('admin','manager')));
create function public.capture_unit_cost() returns trigger language plpgsql security definer set search_path='' as $$
begin
 select c.unit_cost into new.unit_cost_snapshot from public.product_costs c join public.product_variants v on v.product_id=c.product_id where v.id=new.variant_id;
 return new;
end $$;
revoke all on function public.capture_unit_cost() from public,anon,authenticated;
create trigger sale_cost before insert on public.sale_items for each row execute function public.capture_unit_cost();

insert into storage.buckets(id,name,public,file_size_limit,allowed_mime_types)
values('catalog-photos','catalog-photos',true,2097152,array['image/jpeg','image/png','image/webp']);
create policy catalog_photo_admin on storage.objects for insert to authenticated with check
(bucket_id='catalog-photos' and name ~ '^[a-f0-9]{32}\.(jpg|png|webp)$' and
 exists(select from public.profiles where id=auth.uid() and role='admin'));
alter table public.product_variants add column photo_key text;
create function public.manage_style(p_id bigint,p_action text,p_data jsonb) returns bigint
language plpgsql security definer set search_path='' as $$
declare
 pid bigint:=p_id; vid bigint; qty integer; photo text:=nullif(p_data->>'photo','');
 v_color text:=trim(p_data->>'color'); v_size text:=trim(p_data->>'size');
begin
 if not exists(select from public.profiles where id=auth.uid() and role='admin') then raise exception 'Admin required'; end if;
 if pid is not null then
  perform 1 from public.products where id=pid for update;
  if not found then raise exception 'Invalid product'; end if;
 end if;
 if photo is not null and (photo !~ '^[a-f0-9]{32}\.(jpg|png|webp)$' or not exists(select from storage.objects where bucket_id='catalog-photos' and name=photo)) then raise exception 'Invalid photo';end if;
 if p_action='save' then
  if coalesce(length(trim(p_data->>'name')),0) not between 1 and 120 or coalesce(p_data->>'price','') !~ '^[0-9]{1,9}(\.[0-9]{1,2})?$' or (p_data->>'price')::numeric<=0 or
  not exists(select from public.categories where id=(p_data->>'category')::bigint and is_active) then raise exception 'Check style details';end if;
  if pid is null then
   if coalesce(p_data->>'sku','') !~ '^[A-Z0-9-]{3,40}$' then raise exception 'Invalid SKU';end if;
   insert into public.products(name,sku,price,is_active) values(trim(p_data->>'name'),p_data->>'sku',(p_data->>'price')::numeric,false) returning id into pid;
  end if;
  update public.products set name=trim(p_data->>'name'),brand=p_data->>'brand',description=p_data->>'description',category_id=(p_data->>'category')::bigint,
  price=(p_data->>'price')::numeric,updated_at=now() where id=pid;
  if nullif(p_data->>'cost','') is not null then
   insert into public.product_costs values(pid,(p_data->>'cost')::numeric) on conflict(product_id) do update set unit_cost=excluded.unit_cost;
  end if;
  if nullif(p_data->>'supplier','') is not null then
   insert into public.supplier_products(supplier_id,product_id) select id,pid from public.suppliers where id=(p_data->>'supplier')::bigint and is_active on conflict do nothing;
  end if;
 elsif pid is null then raise exception 'Missing product';
 elsif p_action in ('archive','restore') then
  if p_action='restore' and not exists(select from public.product_variants where product_id=pid) then raise exception 'Add variants first';end if;
  update public.products set is_active=p_action='restore',updated_at=now() where id=pid;
 elsif p_action='variant' then
  qty:=(p_data->>'stock')::integer;
  if coalesce(length(v_color),0) not between 1 and 40 or coalesce(length(v_size),0) not between 1 and 15 or photo is null then raise exception 'Variant fields required';end if;
  insert into public.product_variants(product_id,size,color,stock_quantity,reorder_level,photo_key)
   values(pid,v_size,v_color,qty,(p_data->>'reorder')::int,photo) returning id into vid;
  if qty>0 then insert into public.inventory_movements(variant_id,movement_type,quantity_change,reference_number,notes)
   values(vid,'adjustment',qty,'OPEN-'||vid,'Opening stock');end if;
  update public.product_variants set photo_key=photo where product_id=pid and color=v_color;
 elsif p_action in ('photo','clear') then
  if p_action='photo' and photo is null then raise exception 'Choose photo';end if;
  update public.product_variants set photo_key=case when p_action='clear' then null else photo end where product_id=pid and color=v_color;
  if not found then raise exception 'Invalid color';end if;
 elsif p_action='remove_variant' then
  delete from public.product_variants where id=(p_data->>'variant')::bigint and product_id=pid and stock_quantity=0
   and not exists(select from public.sale_items where variant_id=(p_data->>'variant')::bigint)
   and not exists(select from public.purchase_order_items where variant_id=(p_data->>'variant')::bigint);
  if not found then raise exception 'Variant in use';end if;
 else raise exception 'Unknown action';end if;
 return pid;
end $$;
revoke all on function public.manage_style(bigint,text,jsonb) from public,anon;
grant execute on function public.manage_style(bigint,text,jsonb) to authenticated;