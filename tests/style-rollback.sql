begin;
do $$
declare u uuid;pid bigint; data jsonb;
begin
 select id into strict u from public.profiles where role='admin' limit 1;
 perform set_config('request.jwt.claim.sub',u::text,true);
 insert into storage.objects(bucket_id,name) values('catalog-photos','12345678901234567890123456789012.jpg');
 set local role authenticated;
 data:=jsonb_build_object('sku','TEST-'||upper(replace(gen_random_uuid()::text,'-','')),'name','QA','price','200','cost','100','category',(select id from public.categories where is_active limit 1),'supplier',(select id from public.suppliers where is_active limit 1));
 pid:=public.manage_style(null,'save',data);
 perform public.manage_style(pid,'save',data||'{"name":"Updated"}');
 if not exists(select from public.products where id=pid and name='Updated' and not is_active) then raise exception 'Save failed';end if;
 perform public.manage_style(pid,'variant','{"size":"39","color":"Red","stock":"2","reorder":"1","photo":"12345678901234567890123456789012.jpg"}');
 perform public.manage_style(pid,'restore','{}');
 if not exists(select from public.products where id=pid and is_active) then raise exception 'restore failed'; end if;
 perform public.manage_style(pid,'archive','{}');
 perform set_config('request.jwt.claim.sub',gen_random_uuid()::text,true);
 begin perform public.manage_style(pid,'archive','{}');raise exception 'role leak';exception when others then if sqlerrm<>'Admin required' then raise;end if;end;
end $$;
rollback;