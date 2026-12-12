-- KRAHILA secure staff role assignment template
-- NOT FOR EXECUTION until the exact auth UUID and approved role are supplied.
-- This template does not create Auth users or credentials.
-- It also does not weaken RLS or permit public role assignment.

/*
Example shape only:

UPDATE public.profiles
SET role = 'admin'
WHERE id = '00000000-0000-4000-8000-000000000000';

Approved roles:
  admin
  manager
  sales
  inventory

Before running:
1. Verify the UUID exists in auth.users.
2. Verify exactly one approved profile row exists.
3. Verify the intended role is in the approved role list.
4. Apply through a verified database-administrator session.

Do not use public registration as a staff-role assignment mechanism.
*/
