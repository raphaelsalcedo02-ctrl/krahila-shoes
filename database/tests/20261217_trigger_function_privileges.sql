-- Read-only post-migration assertions for trigger function access.
-- Run after applying 20261217_restrict_trigger_function_execution.sql.

DO $test$
DECLARE
  v_handle_new_user_definer boolean;
  v_role_guard_definer boolean;
  v_auth_trigger_exists boolean;
  v_profile_trigger_exists boolean;
BEGIN
  IF has_function_privilege('anon', 'public.handle_new_user()', 'EXECUTE')
     OR has_function_privilege('authenticated', 'public.handle_new_user()', 'EXECUTE') THEN
    RAISE EXCEPTION 'handle_new_user remains executable by an API role';
  END IF;

  IF NOT has_function_privilege('supabase_auth_admin', 'public.handle_new_user()', 'EXECUTE') THEN
    RAISE EXCEPTION 'Supabase Auth trigger role cannot execute handle_new_user';
  END IF;

  IF has_function_privilege('anon', 'public.prevent_profile_role_escalation()', 'EXECUTE')
     OR has_function_privilege('authenticated', 'public.prevent_profile_role_escalation()', 'EXECUTE') THEN
    RAISE EXCEPTION 'Profile role guard remains executable by an API role';
  END IF;

  IF NOT has_function_privilege('service_role', 'public.prevent_profile_role_escalation()', 'EXECUTE') THEN
    RAISE EXCEPTION 'service_role cannot execute the profile role guard';
  END IF;

  SELECT p.prosecdef INTO v_handle_new_user_definer
  FROM pg_proc p
  WHERE p.oid = 'public.handle_new_user()'::regprocedure;

  SELECT p.prosecdef INTO v_role_guard_definer
  FROM pg_proc p
  WHERE p.oid = 'public.prevent_profile_role_escalation()'::regprocedure;

  IF v_handle_new_user_definer IS DISTINCT FROM true THEN
    RAISE EXCEPTION 'handle_new_user must remain SECURITY DEFINER for Auth profile creation';
  END IF;

  IF v_role_guard_definer IS DISTINCT FROM false THEN
    RAISE EXCEPTION 'prevent_profile_role_escalation must run as SECURITY INVOKER';
  END IF;

  SELECT EXISTS (
    SELECT 1
    FROM pg_trigger t
    JOIN pg_class c ON c.oid = t.tgrelid
    JOIN pg_namespace n ON n.oid = c.relnamespace
    WHERE NOT t.tgisinternal
      AND n.nspname = 'auth'
      AND c.relname = 'users'
      AND t.tgname = 'on_auth_user_created'
  ) INTO v_auth_trigger_exists;

  SELECT EXISTS (
    SELECT 1
    FROM pg_trigger t
    JOIN pg_class c ON c.oid = t.tgrelid
    JOIN pg_namespace n ON n.oid = c.relnamespace
    WHERE NOT t.tgisinternal
      AND n.nspname = 'public'
      AND c.relname = 'profiles'
      AND t.tgname = 'krahila_prevent_profile_role_escalation'
  ) INTO v_profile_trigger_exists;

  IF NOT v_auth_trigger_exists OR NOT v_profile_trigger_exists THEN
    RAISE EXCEPTION 'Expected Auth/profile triggers are missing';
  END IF;
END
$test$;

SELECT 'PASS: trigger function privileges and trigger registrations verified' AS result;
