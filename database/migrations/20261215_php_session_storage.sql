-- Persistent PHP sessions for stateless application runtimes.
-- Apply only to the approved KRAHILA Supabase project after reviewing this file.
-- The table is accessible through the server-only service_role key, not customer roles.

BEGIN;

CREATE TABLE IF NOT EXISTS public.php_sessions (
    session_id text PRIMARY KEY,
    session_data text NOT NULL,
    expires_at timestamptz NOT NULL,
    updated_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT php_sessions_id_length CHECK (char_length(session_id) BETWEEN 1 AND 128)
);

CREATE INDEX IF NOT EXISTS php_sessions_expires_at_idx
    ON public.php_sessions (expires_at);

ALTER TABLE public.php_sessions ENABLE ROW LEVEL SECURITY;

REVOKE ALL ON TABLE public.php_sessions FROM PUBLIC, anon, authenticated;
GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.php_sessions TO service_role;

COMMENT ON TABLE public.php_sessions IS
    'Server-side PHP session payloads. Access is restricted to the Supabase service_role key.';

COMMIT;
