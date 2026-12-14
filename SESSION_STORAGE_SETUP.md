# KRAHILA persistent PHP session storage

## What this fixes

PHP file sessions are not reliable between requests on Vercel's stateless runtime. This project stores PHP session payloads in the private `public.php_sessions` table and accesses that table through a server-to-server Supabase Edge Function.

## Database

The migration `database/migrations/20261215_php_session_storage.sql` has been applied to the **Krahila** Supabase project (`wjcughxfejrlaxelqoqh`). The table has RLS enabled, no customer-facing policies, and no table privileges granted to `anon` or `authenticated`. The `service_role` has the required table privileges.

## Edge Function

Function: `php-session-store`

Path in this repository: `supabase/functions/php-session-store/index.ts`

The function uses the platform-provided Supabase secret key inside the Edge Function runtime. The key is never copied to Vercel or the browser.

The function verifies an application-specific 256-bit token using its SHA-256 hash before performing a session operation. The raw token is stored only as an encrypted/sensitive Vercel environment variable and is not committed to Git.

## Vercel environment variables

Set these values for the deployment environment:
- `KRAHILA_SESSION_STORE=supabase`
- `SUPABASE_SESSION_STORE_TOKEN`: the 64-character random hex token generated for this application.

The session bootstrap reads the Supabase project URL from `SUPABASE_URL` when present, otherwise from `config/supabase.php`.

Do not expose the session token to browser JavaScript, add a public prefix, commit it to source control, or place it in client-side configuration. The token grants access to the private session-storage bridge and must remain server-only.

## Verification

Test a fresh login page GET, submit the form POST, navigate to another PHP page, refresh, and log out. Confirm the CSRF check succeeds on POST and the authenticated user remains signed in between requests. Verify there are no `KRAHILA session store` errors in Vercel runtime logs.

## Rollback

Remove `KRAHILA_SESSION_STORE=supabase` from the target Vercel environment and redeploy only if you are returning to a persistent PHP server. Do not switch Vercel production back to filesystem sessions. The edge function and isolated session table can remain during rollback; they contain no product, order, payment, or inventory data.
