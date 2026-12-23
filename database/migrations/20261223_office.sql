create table public.expenses(
 id bigint generated always as identity primary key,
 category text not null check(length(trim(category)) between 1 and 60),
 description text not null check(length(trim(description)) between 1 and 250),
 amount numeric(12,2) not null check(amount>0 and amount<'Infinity'::numeric),
 expense_date date not null,
 payment_method text not null check(length(trim(payment_method)) between 1 and 60),
 reference text unique not null check(length(trim(reference)) between 1 and 80),
 inventory_purchase boolean not null default false,
 archived boolean not null default false,
 staff uuid not null default auth.uid(),
 created_at timestamptz not null default now()
);
alter table public.expenses enable row level security;
revoke all on public.expenses,public.activity_logs,public.notifications from public,anon,authenticated;
grant select on public.expenses,public.activity_logs,public.notifications to authenticated;
grant insert(category,description,amount,expense_date,payment_method,reference,inventory_purchase), update(category,description,amount,expense_date,payment_method,reference,inventory_purchase,archived) on public.expenses to authenticated;
grant update(is_read) on public.notifications to authenticated;
create policy expense_staff on public.expenses for all to authenticated using
(exists(select from public.profiles where id=auth.uid() and role in ('admin','manager')));
create policy audit_admin on public.activity_logs for select to authenticated using
(exists(select from public.profiles where id=auth.uid() and role='admin'));
create policy inbox_staff on public.notifications for all to authenticated using
(user_id=auth.uid() and exists(select from public.profiles where id=auth.uid() and role in ('admin','manager')));
alter table public.sale_items add column unit_cost_snapshot numeric(12,2) check(unit_cost_snapshot>=0);

create function public.log_store_event() returns trigger language plpgsql security definer set search_path='' as $$
declare
 a jsonb:=to_jsonb(old); b jsonb:=to_jsonb(new); r jsonb:=coalesce(b,a);
 fields text[]:=array['role','status','order_status','payment_status','delivery_status','stock_quantity','quantity_change','quantity_received','price','amount','archived','is_active','reorder_level'];
 msg text; path text; level text:='system';
begin
 if tg_op='UPDATE' and a=b then return null; end if;
 insert into public.activity_logs(user_id,action,entity_type,entity_id,description)
 values(auth.uid(),tg_op,tg_table_name,r->>'id',
 (select coalesce(jsonb_object_agg(k,jsonb_build_array(a->k,b->k)),'{}')::text from unnest(fields) k where a->k is distinct from b->k));
 if tg_op='DELETE' then return null; end if;
 if tg_table_name='sales' then
  level:='orders'; path:='orders.php';
  if tg_op='INSERT' then msg:='New order'; end if;
  if b->>'payment_status' in ('pending','unpaid','pending_verification','partially_paid') and a->>'payment_status' is distinct from b->>'payment_status' then
    msg:=concat_ws(' · ',msg,'Pending payment');
  end if;
 elsif tg_table_name='product_variants' then
  level:='inventory'; path:='operations.php?module=inventory';
  if new.stock_quantity=0 and (tg_op='INSERT' or old.stock_quantity<>0) then msg:='Out of stock';
  elsif new.stock_quantity between 1 and new.reorder_level and (tg_op='INSERT' or old.stock_quantity=0 or old.stock_quantity>old.reorder_level) then msg:='Low stock'; end if;
 elsif tg_table_name='purchase_orders' and a->>'status' is distinct from b->>'status' then
  path:='operations.php?module=purchase-orders#po-'||(b->>'id'); msg:='Purchase order · '||(b->>'status');
 elsif tg_table_name='purchase_receipts' then
  path:='operations.php?module=purchase-orders'; msg:='Delivery received';
 elsif tg_table_name='sales_returns' and a->>'status' is distinct from b->>'status' then
  path:='operations.php?module=returns'; msg:='Return / refund · '||(b->>'status');
 end if;
 if msg is not null then
  insert into public.notifications(user_id,title,message,category,action_url)
  select id,msg,tg_table_name||' #'||(b->>'id'),level,path from public.profiles where role in ('admin','manager');
 end if;
 return null;
end $$;
revoke all on function public.log_store_event() from public,anon,authenticated;
do $$
declare t text;
begin
 foreach t in array array['products','categories','product_variants','inventory_movements','payments','sales','sales_returns','suppliers','supplier_products','purchase_orders','purchase_receipts','profiles','expenses'] loop
 execute format('create trigger store_event after insert or update or delete on public.%I for each row execute function public.log_store_event()',t);
 end loop;
end $$;