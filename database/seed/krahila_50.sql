DO $seed$
DECLARE marker constant text := '[DEMO DATA] Synthetic customer for dashboard preview only; not a real person or account.';
BEGIN
 LOCK TABLE public.customers IN SHARE ROW EXCLUSIVE MODE;
 IF (SELECT count(*) FROM public.customers WHERE notes like '[DEMO DATA]%' AND auth_user_id is null)=36 THEN
 INSERT INTO public.customers(full_name,email,phone,address,notes,created_at)
 SELECT n,'krahila.mock.'||(i+36)||'@example.invalid','090000099'||lpad(i::text,2,'0'),
 (100+i)||' Demo Street, Barangay '||i||', Bacolod City, Negros Occidental',marker,
 make_timestamptz(2024+((i-1)%3)::int,1+((i-1)%12)::int,10,9,0,0,'Asia/Manila')
 FROM unnest(array['Amihan Lacson','Paolo Villarin','Jessa Abad','Dario Yulo','Leah Magbanua','Ramil Dizon','Carla Javellana','Nico Alonzo','Mara Ledesma','Jonas Villaflor','Liza Gamboa','Rey Montelibano','Ana Solis','Miguel Tiongson']) WITH ORDINALITY a(n,i)
 WHERE NOT EXISTS (SELECT 1 FROM public.customers WHERE lower(full_name)=lower(n) OR lower(email)='krahila.mock.'||(i+36)||'@example.invalid' OR phone='090000099'||lpad(i::text,2,'0'));
 END IF;
 IF (SELECT count(*) FROM public.customers WHERE notes like '[DEMO DATA]%' AND auth_user_id is null)<>50 THEN RAISE EXCEPTION 'Unexpected customer count'; END IF;
END $seed$;


