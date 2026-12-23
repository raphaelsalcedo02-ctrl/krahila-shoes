create function public.checkout_counter(p_items jsonb,p_method text,p_reference text,p_tender numeric,p_discount numeric,p_due numeric,p_confirmed boolean)
returns bigint language plpgsql security definer set search_path='' as $$
declare sid bigint; subtotal_value numeric; due numeric; actor_role text;
begin
 select role into actor_role from public.profiles where id=auth.uid();
 if actor_role is null or actor_role not in ('admin','manager','sales') or p_confirmed is not true then raise exception 'Confirmation required';end if;
 if p_reference is null or p_reference !~ '^[A-Za-z0-9_-]{6,60}$' or p_tender is null or p_due is null or p_discount is null
 or p_discount<0 or p_tender<=0 or p_tender>=1000000000 or p_discount<>round(p_discount,2) or p_tender<>round(p_tender,2)
 or (p_discount>0 and actor_role='sales') then raise exception 'Invalid tender';end if;
 perform pg_advisory_xact_lock(hashtextextended(upper(p_reference),0));
 if exists(select from public.payments where upper(payment_reference)=upper(p_reference)) then raise exception 'Duplicate payment';end if;
 if jsonb_array_length(p_items)>100 or jsonb_array_length(p_items)<>(select count(distinct variant_id) from jsonb_to_recordset(p_items) as x(variant_id bigint)) then raise exception 'Check items';end if;
 select sale_id into strict sid from public.create_staff_sale(null,p_items,p_method,'Walk-in POS');
 select subtotal into strict subtotal_value from public.sales where id=sid;
 due:=subtotal_value-p_discount;
 if due<=0 or due<>p_due or p_tender<due or (p_method<>'cash' and p_tender<>due) then raise exception 'Check total';end if;
 update public.sales set discount=p_discount,total_amount=due where id=sid;
 perform public.record_sales_payment(sid,p_reference,p_method,due,'completed','Staff confirmed receipt');
 return sid;
end $$;
revoke all on function public.checkout_counter(jsonb,text,text,numeric,numeric,numeric,boolean) from public,anon;
grant execute on function public.checkout_counter(jsonb,text,text,numeric,numeric,numeric,boolean) to authenticated;