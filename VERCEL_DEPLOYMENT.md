# KRAHILA on Vercel

## Hosting target

KRAHILA's PHP application runs as a Docker container on Vercel. The container uses the repository's `Dockerfile` (PHP 8.2 + Apache + cURL). Apache serves only the `public/` directory; application, configuration, and database source remain outside the document root.

The current preview rollout uses the Vercel project `krahila-shoes-newest` because the original `krahila-shoes` project's container image repository reached its configured image limit. This is a preview/staging path, not a production-domain migration.

## Session persistence

Vercel containers must not rely on local PHP filesystem sessions across requests. KRAHILA uses the private Supabase session bridge:

- `KRAHILA_SESSION_STORE=supabase`
- `SUPABASE_SESSION_STORE_TOKEN` (sensitive, server-only, never committed)
- Supabase project URL is read from `config/supabase.php` unless `SUPABASE_URL` is provided.

The Supabase Edge Function `php-session-store` verifies a SHA-256 hash of the high-entropy token before it uses the platform-provided Supabase secret key to access `public.php_sessions`. The table has RLS enabled and no grants to `anon` or `authenticated`.

During the Vercel preview rollout, the Edge Function accepts the existing token hash and a second preview-only token hash. This preserves the prior token while the new preview environment is tested. Do not remove the existing hash until the old deployment is retired and all consumers have migrated.

## Vercel environment scope

The `krahila-shoes-newest` project currently has the session-store variables configured for **Preview only**. Production variables and production deployment are intentionally not enabled by this rollout.

Vercel SSO protection remains enabled on preview deployments. The preview is intended for authorized team testing, not public customer access.

## Preview acceptance checklist

1. Open the home page and browse the display catalog.
2. Load registration and login pages.
3. Register or sign in only with an authorized test account.
4. Verify CSRF tokens are accepted on valid form submissions and invalid/malformed tokens are rejected.
5. Navigate across multiple PHP pages and refresh; verify the session remains present.
6. Verify session refresh after access-token expiry using an approved test account.
7. Log out; verify the session is cleared and protected routes return to the signed-out state.
8. Confirm there are no `KRAHILA session store` errors in Vercel runtime logs.
9. Exercise role-protected routes only with dedicated customer/staff test accounts. Do not use production orders, payments, stock movements, or real customer records as test fixtures.

## Production release gates

- Complete the preview acceptance checklist with authorized test accounts.
- Verify all required Vercel Production environment variables directly in the Vercel project without exposing their values.
- Resolve the original project's container-registry image limit or explicitly select the Vercel project that will own the production domain.
- Confirm the intended public domain and verify DNS ownership before attaching it.
- Review all pending security PRs and database migrations. Do not apply unreviewed migrations automatically.
- Keep payment processing disabled until the provider, keys, webhook validation, and end-to-end tests are approved.
- Promote only a tested deployment; do not promote this preview automatically.
