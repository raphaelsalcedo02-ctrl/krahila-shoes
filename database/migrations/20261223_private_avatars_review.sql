-- Review instead of 20261222_customer_profile_avatars.sql. Fresh setup only.
-- No automatic deployments. Review all existing storage and profile policies first.
BEGIN;
DO $guard$
BEGIN
  IF EXISTS (SELECT FROM storage.buckets WHERE id='profile-avatars' OR name='profile-avatars')
     OR EXISTS (SELECT FROM information_schema.columns WHERE table_schema='public'
       AND table_name='profiles' AND column_name='avatar_url') THEN
    RAISE EXCEPTION 'Existing photo setup detected. Reconcile manually.';
  END IF;
END $guard$;
ALTER TABLE public.profiles ADD COLUMN avatar_url text
  CHECK (avatar_url IS NULL OR avatar_url ~ '^avatar-[0-9a-f]{32}[.](jpg|png|webp)$');
-- A relative basename only. No third-party URL, owner ID or access token.
INSERT INTO storage.buckets(id,name,public,file_size_limit,allowed_mime_types)
VALUES ('profile-avatars','profile-avatars',false,2097152,ARRAY['image/jpeg','image/png','image/webp']);

CREATE POLICY krahila_private_avatar_read ON storage.objects FOR SELECT TO authenticated
USING (bucket_id='profile-avatars' AND (storage.foldername(name))[1]=(SELECT auth.uid())::text);
CREATE POLICY krahila_private_avatar_insert ON storage.objects FOR INSERT TO authenticated
WITH CHECK (bucket_id='profile-avatars' AND name ~ ('^'||(SELECT auth.uid())::text||'/avatar-[0-9a-f]{32}[.](jpg|png|webp)$'));
CREATE POLICY krahila_private_avatar_delete ON storage.objects FOR DELETE TO authenticated
USING (bucket_id='profile-avatars' AND (storage.foldername(name))[1]=(SELECT auth.uid())::text);
-- Restrict other permissive policies for this bucket without changing access elsewhere.
CREATE POLICY krahila_avatar_owner_boundary ON storage.objects AS RESTRICTIVE FOR ALL TO public
USING (bucket_id <> 'profile-avatars' OR (storage.foldername(name))[1]=(SELECT auth.uid())::text)
WITH CHECK (bucket_id <> 'profile-avatars' OR name ~ ('^'||(SELECT auth.uid())::text||'/avatar-[0-9a-f]{32}[.](jpg|png|webp)$'));
GRANT SELECT (avatar_url), UPDATE (avatar_url) ON public.profiles TO authenticated;
-- No new profile row policy. Existing own-row policies and role guard remain required.
ROLLBACK; -- Change only after explicit review and staging tests.
