# KRAHILA progress · 23 December 2026

- Root krahila-main. Verified 283 original files by SHA-256 in sibling backup-20261223-032837. Local Git baseline e925e96. No remote configured.
- XAMPP PHP 8.5.13 returned HTTP 200 for the configured products REST endpoint. Local dataset validator passed. PHP uses cURL, sessions and JSON. No Composer or npm manifest.
- Read-only Supabase audit found 360 unique synthetic sales for 36 distinct customers without auth links. Ten pending sales per Manila month from January 2024 through December 2026. No database changes. The local December 2026 seed is a separate fixture and must not be imported over live data.
- Reviewed raphaelsalcedo02-ctrl/krahila-shoes PR #9. Its monthly simulation filter uses DEMO-* and a fixed result limit.
- Keep all 75 local products in five categories pending reconciliation with the 40-product target and 49 database products in 10 categories. Local variants number 375 versus 290 in Supabase. Do not infer live stock from storefront options.
- Pending authenticated and browser QA. No production deployment.

## Implementation and verification

- Dashboard now groups Manila dates by month or year for 2024–2026. Simulations are separate from gross paid, completed sales. Customer counts are distinct buyers per period. Top products show units. Inventory shows current stock only. Reports and dashboard request exact role-visible counts. Fixture tests passed. Signed-in chart rendering and nested PostgREST access still need staff QA.
- Read-only checks confirmed 36 demo-marked customers, 360 linked line items and 360 unique pending sales, ten per month. No paid completed sales. Public tables have RLS enabled. Role navigation matched module allowlists for all five roles. RLS enforcement and positive signed-in permissions remain unverified.
- No duplicate nonempty file hashes detected in app, config, public, database or supabase. Generated three AI previews for demo-021 and preserved the original. Color files follow public/assets/images/product-photos/{category}/{product-id}-{color}.png (also jpg or webp). Missing colors use a labeled style preview. Remaining illustration IDs are demo-002–020, 022–035, 037–047, 050–062 and 064–075 (69). See PRODUCT-IMAGE-GENERATION-PROMPTS.md for individual names. The original checklist and manifest predate this change. Genuine photography remains outstanding for these 69 and demo-021. Other styles have no confirmed full color sets.
- HTTP 200 on home, filtered catalog, product, cart, login and registration. Guests received redirects on checkout, profile and six management routes. Logout without CSRF returned 403. Chrome verified size 38 and Black preview for demo-021. Fresh HTTP session confirmed the black image after cart POST and redirect to /login.php at checkout. Temporary sandbox PHP server used a writable session directory. Normal XAMPP settings untouched.
- PHP 8.5 compatibility cleanup, security headers, environment overrides, profile fallback without avatar_url and cart variant matching added. Unverified variants are rejected. Authenticated customer registration, sign-in/out, profile edits, staff writes, order placement, mobile layout and console review remain unverified. No genuine data changed.
- Run C:\xampp\php\php.exe tests/smoke.php and tests/pages.php separately. Passed cart CRUD, exact matching and rejection fixtures, role navigation, analytics, 81 rendered routes and 92 local link/asset targets. Dataset validator passed. All 46 PHP files linted with XAMPP.

## Release blockers

- Database shows zero active products, zero total stock, zero active shipping methods and zero active zones. Order procedure exists. Checkout stays validation-only. Reconcile the intended catalog, confirm SKU/price/variant mapping, authorize stock and shipping configuration and test an explicit order confirmation flow in staging before enabling writes.
- profiles.avatar_url and profile-avatars bucket absent. Initials remain available. Review PROFILE_PHOTO_SETUP.md including public visibility before applying any migration.
- Vercel prepared with community vercel-php@0.9.0 for PHP 8.5 (https://github.com/vercel-community/php). Node static asset build and JS syntax passed locally. Confirm includeFiles, routing, cURL, PHP sessions and storage on a protected preview. Use KRAHILA_SESSION_STORE=supabase and server-only SUPABASE_SESSION_STORE_TOKEN per SESSION_STORAGE_SETUP.md. Configure SUPABASE_URL and SUPABASE_PUBLISHABLE_KEY together. Preserve existing environment settings. No Vercel deployment or production change.

## Follow-up from d594a09 · 1. Catalog
Verified 40 unique SKU, name, category and price matches in database/catalog-40.csv, eight per category. The other 35 local products and nine extra database products (076–084) remain intact. Snapshot stock is informational only.

### 2. Inventory and checkout
Tested opt-in KRAHILA_CATALOG_SIZE=40. Default stays 75. All 200 mapped size and color pairs match live variant IDs. Zero movements, zero stock, inactive categories and products are consistent with the intentional demo deployment defaults. Never rerun that upsert against real stock. Added inventory-review.csv with blank physical counts and inventory-readiness.sql for read-only preflight. No inventory changes.

### 3. Shipping
Both tables are empty. Reviewed the live order RPC and trigger function. A missing zone blocks shipping. The province OR city lookup can select the wrong fee with city overrides. Prepared database/negros-shipping-review.sql with one Negros Occidental province zone, standard delivery, NULL charges and ETA, inactive flags and rollback. Removed unsupported free-shipping claim. Carrier coverage including Bacolod, both fee components and ETA need confirmation. No SQL executed for configuration.

### 4. Photography in progress
Built the exact file map and primary-color lookup. The first 19 JPEGs passed path, format and uniqueness checks. Generation continues with retries after connection failures. Final results below.

### 5. Private customer photos
Added database/migrations/20261223_private_avatars_review.sql for fresh setup with rollback. It supersedes the old public storage script. No migration applied. Local mock integration passed upload, authenticated byte-for-byte streaming, removal and fallback. Removed leading config whitespace that corrupted binary responses. Cross-account Storage RLS, real uploads and cleanup of possible orphaned objects require staging verification.

### 4. Final photography audit
Generated and integrated 69 unique primary-color JPEGs in the exact prompt folders. IDs 002–020, 022–035, 037–047, 050–062 and 064–075. Verified all files and reviewed thumbnails in PHOTO-REVIEW.html. They are simulated previews. Only 021 already had generated photos for every color. Other colors without a photo retain a labeled style preview. Existing originals and illustrations were preserved.

### 6. Local verification and release status
- XAMPP PHP 8.5.13 lint passed for 52 files. tests/smoke.php, catalog-target.php, photos.php and pages.php passed. The full catalog rendered 81 routes with 92 local file targets. The 40-product mode rendered 46 routes with 57 targets. Target mode restricts cart options to matched pairs and removes simulated stock fields. Product, sale item and movement foreign keys verified in Supabase.
- Node tests/workflows.mjs started a local PHP front controller and isolated mock backend. Registration, login, logout, cart gate, customer profile upload/replacement/removal, admin, manager, inventory and sales access checks, dashboard monthly/yearly rendering and report route permissions passed. Real writes, real sign-in, persistent sessions and live RLS behavior remain untested. No live mutations.
- Chrome ran tests/responsive.html through tests/layout-router.php. After fixes, all six guest pages at 320, 390, 768 and 1440 CSS pixels passed overflow, viewport and loaded image checks. No physical device or full browser console audit.
- Node static build and JS syntax passed. No PHP, SQL or env files in dist. PHP router passed local workflow tests and refused requests under simulated Vercel without persistent sessions. Updated excludes per https://github.com/vercel-community/php . Vercel CLI unavailable locally. Actual serverless build, rewrite behavior, PHP extensions and Edge Function sessions require a protected staging preview. No deployment.
- Approval needed before any live migration, stock or publishing changes, shipping configuration or deployment. Checkout remains validation-only. Do not treat earlier milestone counts as current blockers when superseded above.

## Final mission · 5d07f03 baseline
Verified ../krahila-5d07f03.bundle (full history). Local branch presentation/final-2026. Restore into a new folder with git clone ../krahila-5d07f03.bundle ../krahila-recovery from this repo. Existing master preserved.
- Default storefront now uses 40 mapped SKUs / 200 options. Archived exclusions in database/catalog-archive.csv (35 local, nine DB-only). Original records remain untouched. CLI-only KRAHILA_CATALOG_SIZE=75 retained for historical asset and seed audits. Filtered staff product/category queries to mapped collection, retained full database metrics for comparison. Added price/size/color filtering, gallery and selected thumbnails. Smoke and 46 guest render checks passed.
- Read-only SQL verified 49 DB products, 290 variants, 360 synthetic sales across 36 months with ten per month, 36 customers, 360 linked items. PR #9 still open. Retained existing integrated analytics.

### Presentation commerce and reporting (after fb3aa82)
- Local PHP server on 127.0.0.1:18440 with KRAHILA_DEMO=1, not on Vercel. Synthetic SQLite ledger under ignored var/, separate from Supabase. Use only fictional delivery details. Configurable standard PHP 75 / express PHP 125, Bacolod +0 or other Negros Occidental +35. Five percent off PHP 5000 and up. Transactions use BEGIN IMMEDIATE, unique requests and guarded deductions. Disable KRAHILA_DEMO to return to validation-only checkout. Keep var/ outside the public document root.
- app/presentation.php, presentation_customer.php, config/presentation.php, management/simulation.php and tests/presentation.php cover receipts, adjustments, POS, cancellation, shipping status and returns. Verified inventory consistency, denied oversell, duplicate requests and double refunds. Simulated HTTP role tests passed including checkout, cancellation, admin graphs and CSV permissions, staff receiving and sales. Fixed missing shopping include in history, corrected test redirect 302 to 303, fixed account photo delivery and false-positive image audit. Customer avatar replacement passed against mock storage.
- PHP REST products GET 200. All 200 mapped stock rows match the earlier live snapshot. Only 36 mock customers exist, not 50. All 360 sales and 360 linked lines preserved. Compared dashboard PHP grouping with SQL for 39 periods, counts, buyers and amounts matched. 2024 PHP 626960, 2025 PHP 631960, 2026 PHP 580160, all simulated. Added date filtering, status and category units and CSV export.
- Git main 5258257 compared without overwriting local history. Command line push lacks credentials. Using the authenticated GitHub connector to prepare a branch. No production deployment.

### 23 December 2026, 09:05 Manila | Local handoff after a9a67d8
- 67f6b3f commerce and reporting, 436fc96 through a9a67d8 photos and coverage. See database/catalog-image-changes.csv for 73 generated demo images and three JPEG conversions. Reviewed the 113 color thumbnails and aligned the RunFlex hero with its default blue image. No missing mapped photos. These are illustrative and require merchant review for real sales.
- XAMPP syntax passed for 59 files. All six PHP suites passed including 46 page renders, 128 local targets, 113 distinct style/color images, 200 matching cart selections. Isolated HTTP workflows passed for customer, admin, manager, sales and inventory. Home, yellow filter, yellow detail and blue hero JPEG returned 200 on the running site.
- The current database has 36 of 50 requested mock customers. No additional rows created. Live stock remains inactive at zero. Shipping and transactions are simulations only. No live role sign-ins or fresh responsive browser sweep verified. Private avatar SQL passed a rollback rehearsal. Automatic approval review rejected applying 20261223_private_avatars_review.sql under the earlier live-change restriction. Explicit review and approval required before applying. No persistent live changes.
- Remote branch publication unconfirmed. No Vercel preview or production deployment. Restart from krahila-main in PowerShell if needed using the following commands. Account actions may use Supabase. Use test accounts only.

    $env:KRAHILA_DEMO='1'
    $env:KRAHILA_SESSION_STORE='files'
    & C:\xampp\php\php.exe -S 127.0.0.1:18440 -t public

### 23 December 2026 | Live integration
- Verified full history backup ../krahila-b751738.bundle. Reviewed merge de5cb6b retained the two additional sandals and Copilot responsive CSS. Scoped pre-change snapshots of stock and the order function are outside the repo.
- Added 14 synthetic contacts to 50. No additional historical sales. SQL confirms 360 sales, 360 items and PHP 1839080 simulated over 36 months. Customer count is distinct from buyers.
- With explicit commerce approval, applied krahila_demo_reservations_and_stock and krahila_order_result_types. Live SQL verified eight active products per category, five variants each, 1480 demo units, 20 low, nine legacy products inactive. Two methods and two zones. No payment, real shipment or real stock.
- Added authenticated reservation, history and cancellation controls, sales list sorted newest first, low stock and customer metrics. Live SQL rollback with authenticated role and transaction-local subject verified reservation, stock, pending sale history, duplicate requests, duplicate lines, oversell denial, cross-user denial and one-time restoration. No test sale remained. This is not a browser login test.
- PHP lint passed for 59 project files plus ignored local settings. Six PHP suites and five isolated role workflows passed. Chrome 24 guest layouts passed. Vercel Hobby project krahila-shoes has sensitive URL/key settings and existing session variables in preview and production. Avatar migration still pending separate approval. Do not infer deployment success from these checks.

### Production handoff | 23 December 2026 Manila
- Public URL https://krahila-shoes.vercel.app/ verified from an unauthenticated HTTP client. Vercel Hobby production dpl_AuJM9bmX88WbARvwjoDDDfBsqQCr READY. GitHub https://github.com/raphaelsalcedo02-ctrl/krahila-shoes/tree/presentation/final-2026. Runtime commit 2e1f7ccd8ceea81c3f7baee144859ba434163303 corresponds to local bff42b5. Git CLI lacked credentials. GitHub connector created a clean branch from origin/main with reviewed files, 151 byte-matched JPEGs, no local credentials or redundant source PNGs. No main overwrite.
- Initial preview exposed a session initialization warning. Removed leading output, enforced secure cookies, disabled public error display. Corrected preview dpl_6LCFusMNfpVmZuAsogpiERAK4Too passed route tests. Approved release rebuilt by Vercel from that exact preview ID because direct promotion returned 422. Node 22 build setting, vercel-php 0.9.0.
- Public home, login, catalog, product, JS and hero JPEG returned 200. Guest checkout and management reached login. Config path 403. 113/113 deployed image HEAD checks returned image content types. Cart POST 303, yellow image persisted, separate guest cart isolated, Secure and HttpOnly verified. No error/fatal log entries found at check time. No log drains configured.
- Live projection verified through PHP GET (40 products, 200 options). Admin SQL role check passed for customers, sales, items and opening balances. Expanded isolated tests a0ac012 passed for all roles including suppliers, purchasing, returns, payments and shipping configuration. Shipment dispatch is not implemented. 24 responsive guest cases ran locally.
- Explicitly approved avatar migration applied. Verified private 2 MiB bucket, three image types, four policies and authenticated column update permission. Upload/replace/remove tested with fixtures only. Real credentials unavailable for end-to-end login, storage and checkout UI. No real payments or deliveries. Production uses the live demo reservation flow. Local SQLite remains optional. No persistent QA order.
- The branch additionally contains QA and handoff changes only after the deployed runtime commit. Earlier pending migration and release notes are superseded.
