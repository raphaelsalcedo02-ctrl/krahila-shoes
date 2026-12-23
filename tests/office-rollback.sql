begin;
do $$
declare u uuid; eid bigint; nid bigint;
begin
 select id into strict u from public.profiles where role='admin' limit 1;
 perform set_config('request.jwt.claim.sub',u::text,true);
 update public.product_variants set stock_quantity=0 where id=(select id from public.product_variants where stock_quantity>0 limit 1);
 set local role authenticated;
 select id into strict nid from public.notifications where user_id=u and title='Out of stock' order by id desc limit 1;
 update public.notifications set is_read=true where id=nid;
 if not found then raise exception 'read failed'; end if;
 insert into public.expenses(category,description,amount,expense_date,payment_method,reference) values('Rent','QA',30,current_date,'Cash',gen_random_uuid()) returning id into eid;
 update public.expenses set archived=true where id=eid;
 if (select count(*) from public.activity_logs where entity_type='expenses' and entity_id=eid::text)<>2 then raise exception 'audit failed';end if;
 perform set_config('request.jwt.claim.sub',gen_random_uuid()::text,true);
 if exists(select from public.expenses) or exists(select from public.activity_logs) or exists(select from public.notifications) then raise exception 'role leak';end if;
end $$;
rollback;