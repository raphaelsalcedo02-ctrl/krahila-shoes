-- KRAHILA profile role-assignment guard.
-- Prevents ordinary authenticated users from changing their own or another
-- user's staff role. Trusted admin users and database-level administrators
-- remain able to assign the supported role values.

BEGIN;

CREATE OR REPLACE FUNCTION public.prevent_profile_role_escalation()
RETURNS trigger
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path=''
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

DROP TRIGGER IF EXISTS krahila_prevent_profile_role_escalation
ON public.profiles;

CREATE TRIGGER krahila_prevent_profile_role_escalation
BEFORE UPDATE OF role ON public.profiles
FOR EACH ROW
EXECUTE FUNCTION public.prevent_profile_role_escalation();

DROP POLICY IF EXISTS "Users can update their own basic profile"
ON public.profiles;

CREATE POLICY "Users can update their own basic profile"
ON public.profiles
FOR UPDATE
TO authenticated
USING (auth.uid() = id)
WITH CHECK (
  auth.uid() = id
  AND role = (SELECT role FROM public.profiles WHERE id = auth.uid())
);

COMMIT;
