-- Restrict trigger-only SECURITY DEFINER functions from PostgREST roles.
-- The profile role guard now runs as invoker so current_user reflects the
-- calling database role rather than the function owner.
-- Existing triggers are retained; only trusted trigger callers receive EXECUTE.

BEGIN;

CREATE OR REPLACE FUNCTION public.prevent_profile_role_escalation()
RETURNS trigger
LANGUAGE plpgsql
SECURITY INVOKER
SET search_path = ''
AS $function$
DECLARE
  v_current_role text;
BEGIN
  IF OLD.role IS NOT DISTINCT FROM NEW.role THEN
    RETURN NEW;
  END IF;

  IF current_user IN ('postgres', 'service_role') THEN
    RETURN NEW;
  END IF;

  IF auth.uid() IS NOT NULL THEN
    SELECT role INTO v_current_role
    FROM public.profiles
    WHERE id = auth.uid();

    IF v_current_role = 'admin' THEN
      RETURN NEW;
    END IF;
  END IF;

  RAISE EXCEPTION 'Staff role changes require an authenticated admin or database administrator';
END
$function$;

REVOKE EXECUTE ON FUNCTION public.handle_new_user()
  FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.handle_new_user()
  TO supabase_auth_admin;

REVOKE EXECUTE ON FUNCTION public.prevent_profile_role_escalation()
  FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.prevent_profile_role_escalation()
  TO service_role;

COMMIT;
