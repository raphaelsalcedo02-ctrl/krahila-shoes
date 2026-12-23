-- KRAHILA optional customer profile photos (Supabase Storage)
-- Run manually in the Supabase SQL Editor after reviewing the policies.

ALTER TABLE public.profiles
    ADD COLUMN IF NOT EXISTS avatar_url text;

INSERT INTO storage.buckets (id, name, public, file_size_limit, allowed_mime_types)
VALUES (
    'profile-avatars',
    'profile-avatars',
    true,
    2097152,
    ARRAY['image/jpeg', 'image/png', 'image/webp']
)
ON CONFLICT (id) DO UPDATE
SET public = EXCLUDED.public,
    file_size_limit = EXCLUDED.file_size_limit,
    allowed_mime_types = EXCLUDED.allowed_mime_types;

DROP POLICY IF EXISTS "KRAHILA customers upload own avatar" ON storage.objects;
CREATE POLICY "KRAHILA customers upload own avatar"
ON storage.objects FOR INSERT TO authenticated
WITH CHECK (
    bucket_id = 'profile-avatars'
    AND (storage.foldername(name))[1] = (SELECT auth.uid())::text
);

DROP POLICY IF EXISTS "KRAHILA customers update own avatar" ON storage.objects;
CREATE POLICY "KRAHILA customers update own avatar"
ON storage.objects FOR UPDATE TO authenticated
USING (
    bucket_id = 'profile-avatars'
    AND (storage.foldername(name))[1] = (SELECT auth.uid())::text
)
WITH CHECK (
    bucket_id = 'profile-avatars'
    AND (storage.foldername(name))[1] = (SELECT auth.uid())::text
);

DROP POLICY IF EXISTS "KRAHILA customers delete own avatar" ON storage.objects;
CREATE POLICY "KRAHILA customers delete own avatar"
ON storage.objects FOR DELETE TO authenticated
USING (
    bucket_id = 'profile-avatars'
    AND (storage.foldername(name))[1] = (SELECT auth.uid())::text
);
