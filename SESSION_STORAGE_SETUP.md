# KRAHILA persistent session storage setup

## Why this is required

The application currently stores PHP sessions on the local filesystem. That works on a single persistent PHP server, but Vercel Container Functions are stateless between requests. A login-page GET and its POST can therefore reach different instances and lose the server-side CSRF token and session contents.

This change adds a Supabase-backed PHP session handler. The session payload (including the CSRF token and authenticated Supabase tokens) is stored in a dedicated table that is not accessible to `anon` or `authenticated` users. Only a server-side Supabase secret/service-role key can access it.

## Required setup before enabling on Vercel

1. Confirm the intended Supabase project is **Krahila**, reference `wjcughxfejrlaxelqoqh`.
2. Review and apply `database/migrations/20261215_php_session_storage.sql` to that project. This migration creates only the session-storage table and expiry index; it does not alter customer, product, order, payment, or inventory records.
3. In Supabase → Project Settings → API Keys, create or copy the project's **secret key** (the key beginning with `sb_secret_`). This is the recommended server-side key and has elevated access. Do not use the publishable key.
4. In Vercel → `krahila-shoes` → Settings → Environment Variables, add these server-only variables for the environments being tested:
   - `KRAHILA_SESSION_STORE` = `supabase`
   - `SUPABASE_URL` = `https://wjcughxfejrlaxelqoqh.supabase.co`
   - `SUPABASE_SECRET_KEY` = the Krahila project's `sb_secret_` key
5. For compatibility, the code also accepts the legacy JWT-based `service_role` key in `SUPABASE_SERVICE_ROLE_KEY`. The handler sends the new `sb_secret_` key only in the `apikey` header, and sends a legacy JWT key in both the `apikey` and `Authorization: Bearer` headers.
6. Do not prefix either secret with `NEXT_PUBLIC_`, `PUBLIC_`, or any browser-exposed prefix. Never put a secret key in PHP source, a committed `.env` file, screenshots, or chat.
7. Redeploy a **preview** deployment first. The new environment variables take effect only on a deployment created after they are saved.
8. Test the login-page GET followed by POST in the same browser, then refresh and navigate to another page to confirm the authenticated PHP session survives separate requests.
9. Test logout and confirm the session is invalidated. Check Vercel runtime logs for `KRAHILA session store` errors.
10. Only after preview testing succeeds should the same configuration be applied to Production and a production deployment be approved.

## Local development

Without `KRAHILA_SESSION_STORE=supabase`, the application continues to use PHP's local file session handler. Local XAMPP does not require the Supabase session table. The PHP cURL extension is required for the application's existing Supabase Auth/REST requests and is installed by the Dockerfile.

## Security notes

- The session table has RLS enabled and no customer-facing policies.
- Supabase secret/service-role keys bypass RLS and must remain server-only.
- Session records expire and are removed by PHP's session garbage-collection callback.
- The application uses the Secure cookie attribute when the request is HTTPS, including when HTTPS is indicated by the trusted reverse-proxy header.
- Do not create an RLS policy allowing `anon` or `authenticated` users to read or write `php_sessions`.

## Rollback

If the persistent session handler fails in preview, remove `KRAHILA_SESSION_STORE=supabase` from that preview environment and redeploy to return to file-backed development behavior. Do not use file-backed sessions as the production rollback on Vercel; restore the prior working deployment or correct the persistent-store configuration instead. The migration's table can remain in place during application rollback because it is isolated and contains only expiring session records.
