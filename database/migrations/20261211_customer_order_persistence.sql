-- KRAHILA customer order persistence — REVIEW DRAFT ONLY.
--
-- This migration has NOT been executed against Supabase.
-- Do not apply it until:
--   1. The schema preflight succeeds against the intended database.
--   2. Existing customers have been explicitly mapped to auth users.
--   3. The shipping-zone matching rule and 100-line request limit are approved.
--   4. The cancellation/restock workflow is separately approved and designed.
--   5. Stock-related trigger/function definitions and relevant indexes are
--      reviewed against the live database.
--   6. customer_addresses column nullability is verified against the live
--      schema; id/user_id types are checked dynamically below.
--   7. The RPC owner and deployment privileges are reviewed.
--   8. The canonical check-constraint comparison below passes against the
--      verified allowed values; any mismatch aborts the migration.
--
-- Genuine orders created by this RPC use database product_variants only.
-- Fictional PHP demo products cannot be submitted because the RPC accepts only
-- active database variant IDs and obtains prices from public.products.

BEGIN;

-- Fail early if the supplied schema contract does not match the live database.
-- This does not replace review of trigger/function definitions or index needs.
DO $preflight$
DECLARE
    v_required RECORD;
    v_check RECORD;
    v_role_name text;
    v_table_name text;
    v_relation regclass;
    v_attnum smallint;
    v_expected_definition text;
    v_actual_definition text;
    v_constraint_count integer;
    v_constraints_valid boolean;
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM pg_roles AS r
        WHERE r.rolname = current_user
          AND r.rolsuper IS TRUE
    ) THEN
        RAISE EXCEPTION
            'Migration preflight failed: apply only through a verified database superuser so the RPC can receive a separate restricted owner.';
    END IF;

    IF EXISTS (
        SELECT 1
        FROM pg_roles AS r
        WHERE r.rolname = 'krahila_order_rpc'
    ) THEN
        RAISE EXCEPTION
            'Migration preflight failed: role krahila_order_rpc already exists; inspect it before proceeding.';
    END IF;

    FOR v_required IN
        SELECT *
        FROM (VALUES
            ('public', 'profiles', 'id', 'uuid'),
            ('public', 'profiles', 'role', 'character varying'),
            ('public', 'customers', 'id', 'bigint'),
            ('public', 'customers', 'full_name', 'character varying'),
            ('public', 'customers', 'email', 'character varying'),
            ('public', 'customers', 'phone', 'character varying'),
            ('public', 'sales', 'id', 'bigint'),
            ('public', 'sales', 'customer_id', 'bigint'),
            ('public', 'sales', 'sale_number', 'character varying'),
            ('public', 'sales', 'sale_date', 'timestamp with time zone'),
            ('public', 'sales', 'subtotal', 'numeric'),
            ('public', 'sales', 'discount', 'numeric'),
            ('public', 'sales', 'total_amount', 'numeric'),
            ('public', 'sales', 'payment_method', 'character varying'),
            ('public', 'sales', 'payment_status', 'character varying'),
            ('public', 'sales', 'sale_status', 'character varying'),
            ('public', 'sales', 'created_at', 'timestamp with time zone'),
            ('public', 'sale_items', 'id', 'bigint'),
            ('public', 'sale_items', 'sale_id', 'bigint'),
            ('public', 'sale_items', 'variant_id', 'bigint'),
            ('public', 'sale_items', 'quantity', 'integer'),
            ('public', 'sale_items', 'unit_price', 'numeric'),
            ('public', 'sale_items', 'discount', 'numeric'),
            ('public', 'sale_items', 'line_total', 'numeric'),
            ('public', 'sale_items', 'created_at', 'timestamp with time zone'),
            ('public', 'payments', 'id', 'bigint'),
            ('public', 'payments', 'sale_id', 'bigint'),
            ('public', 'payments', 'payment_reference', 'character varying'),
            ('public', 'payments', 'payment_method', 'character varying'),
            ('public', 'payments', 'amount', 'numeric'),
            ('public', 'payments', 'status', 'character varying'),
            ('public', 'payments', 'paid_at', 'timestamp with time zone'),
            ('public', 'payments', 'created_at', 'timestamp with time zone'),
            ('public', 'products', 'id', 'bigint'),
            ('public', 'products', 'name', 'character varying'),
            ('public', 'products', 'sku', 'character varying'),
            ('public', 'products', 'price', 'numeric'),
            ('public', 'products', 'is_active', 'boolean'),
            ('public', 'product_variants', 'id', 'bigint'),
            ('public', 'product_variants', 'product_id', 'bigint'),
            ('public', 'product_variants', 'size', 'character varying'),
            ('public', 'product_variants', 'color', 'character varying'),
            ('public', 'product_variants', 'stock_quantity', 'integer'),
            ('public', 'inventory_movements', 'id', 'bigint'),
            ('public', 'inventory_movements', 'variant_id', 'bigint'),
            ('public', 'inventory_movements', 'movement_type', 'character varying'),
            ('public', 'inventory_movements', 'quantity_change', 'integer'),
            ('public', 'inventory_movements', 'reference_number', 'character varying'),
            ('public', 'inventory_movements', 'notes', 'text'),
            ('public', 'inventory_movements', 'created_at', 'timestamp with time zone'),
            ('public', 'shipping_methods', 'id', 'bigint'),
            ('public', 'shipping_methods', 'method_name', 'character varying'),
            ('public', 'shipping_methods', 'description', 'text'),
            ('public', 'shipping_methods', 'shipping_fee', 'numeric'),
            ('public', 'shipping_methods', 'estimated_days', 'character varying'),
            ('public', 'shipping_methods', 'is_active', 'boolean'),
            ('public', 'shipping_methods', 'created_at', 'timestamp with time zone'),
            ('public', 'shipping_zones', 'id', 'bigint'),
            ('public', 'shipping_zones', 'zone_name', 'character varying'),
            ('public', 'shipping_zones', 'province', 'character varying'),
            ('public', 'shipping_zones', 'city_or_municipality', 'character varying'),
            ('public', 'shipping_zones', 'shipping_fee', 'numeric'),
            ('public', 'shipping_zones', 'is_active', 'boolean'),
            ('public', 'shipping_zones', 'created_at', 'timestamp with time zone')
        ) AS required_columns(
            table_schema,
            table_name,
            column_name,
            expected_type
        )
    LOOP
        IF NOT EXISTS (
            SELECT 1
            FROM information_schema.columns AS c
            WHERE c.table_schema = v_required.table_schema
              AND c.table_name = v_required.table_name
              AND c.column_name = v_required.column_name
              AND c.data_type = v_required.expected_type
        ) THEN
            RAISE EXCEPTION
                'Schema preflight failed: %.%.% must have type %.',
                v_required.table_schema,
                v_required.table_name,
                v_required.column_name,
                v_required.expected_type;
        END IF;
    END LOOP;

    -- This is a one-time migration. Refuse pre-existing proposed columns,
    -- even when their types match, so defaults, constraints, and ownership are
    -- never silently accepted from an unknown partial/manual migration.
    FOR v_required IN
        SELECT *
        FROM (VALUES
            ('public', 'customers', 'auth_user_id', 'uuid'),
            ('public', 'sales', 'shipping_method_id', 'bigint'),
            ('public', 'sales', 'shipping_method_name_snapshot', 'text'),
            ('public', 'sales', 'shipping_method_fee', 'numeric'),
            ('public', 'sales', 'shipping_zone_id', 'bigint'),
            ('public', 'sales', 'shipping_zone_name_snapshot', 'text'),
            ('public', 'sales', 'shipping_zone_fee', 'numeric'),
            ('public', 'sales', 'shipping_total', 'numeric'),
            ('public', 'sales', 'ship_to_recipient_name', 'text'),
            ('public', 'sales', 'ship_to_recipient_phone', 'text'),
            ('public', 'sales', 'ship_to_full_address', 'text'),
            ('public', 'sales', 'ship_to_street_address', 'text'),
            ('public', 'sales', 'ship_to_apartment', 'text'),
            ('public', 'sales', 'ship_to_barangay', 'text'),
            ('public', 'sales', 'ship_to_city_or_municipality', 'text'),
            ('public', 'sales', 'ship_to_province', 'text'),
            ('public', 'sales', 'ship_to_postal_code', 'text'),
            ('public', 'sale_items', 'product_name_snapshot', 'text'),
            ('public', 'sale_items', 'sku_snapshot', 'text'),
            ('public', 'sale_items', 'size_snapshot', 'text'),
            ('public', 'sale_items', 'color_snapshot', 'text')
        ) AS proposed_columns(
            table_schema,
            table_name,
            column_name,
            expected_type
        )
    LOOP
        IF EXISTS (
            SELECT 1
            FROM information_schema.columns AS c
            WHERE c.table_schema = v_required.table_schema
              AND c.table_name = v_required.table_name
              AND c.column_name = v_required.column_name
        ) THEN
            RAISE EXCEPTION
                'Schema preflight failed: proposed column %.%.% already exists; inspect it before proceeding.',
                v_required.table_schema,
                v_required.table_name,
                v_required.column_name;
        END IF;
    END LOOP;

    IF to_regclass('auth.users') IS NULL THEN
        RAISE EXCEPTION 'Schema preflight failed: auth.users is unavailable.';
    END IF;

    IF to_regclass('public.customer_addresses') IS NULL THEN
        RAISE EXCEPTION 'Schema preflight failed: public.customer_addresses is unavailable.';
    END IF;

    IF to_regclass('public.inventory_movements') IS NULL THEN
        RAISE EXCEPTION 'Schema preflight failed: public.inventory_movements is unavailable.';
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM information_schema.columns AS c
        WHERE c.table_schema = 'public'
          AND c.table_name = 'customer_addresses'
          AND c.column_name IN (
              'id',
              'user_id',
              'full_name',
              'phone',
              'street_address',
              'apartment',
              'barangay',
              'city_or_municipality',
              'province',
              'postal_code'
          )
        GROUP BY c.table_schema, c.table_name
        HAVING count(DISTINCT c.column_name) = 10
    ) THEN
        RAISE EXCEPTION
            'Schema preflight failed: customer_addresses is missing one or more required address columns.';
    END IF;

    IF EXISTS (
        SELECT 1
        FROM information_schema.columns AS c
        WHERE c.table_schema = 'public'
          AND c.table_name = 'inventory_movements'
          AND c.column_name IN (
              'id',
              'variant_id',
              'movement_type',
              'quantity_change',
              'created_at'
          )
          AND c.is_nullable <> 'NO'
    ) OR EXISTS (
        SELECT 1
        FROM information_schema.columns AS c
        WHERE c.table_schema = 'public'
          AND c.table_name = 'inventory_movements'
          AND c.column_name = 'id'
          AND c.is_identity <> 'YES'
    ) OR EXISTS (
        SELECT 1
        FROM information_schema.columns AS c
        WHERE c.table_schema = 'public'
          AND c.table_name = 'inventory_movements'
          AND c.column_name = 'created_at'
          AND c.column_default IS NULL
    ) THEN
        RAISE EXCEPTION
            'Schema preflight failed: inventory_movements identity, nullability, or timestamp default differs from the verified schema.';
    END IF;

    -- Required address values are rejected when null/blank at checkout;
    -- apartment and barangay are normalized with COALESCE. The exact deployed
    -- nullability metadata must still be reviewed before approval.
    IF EXISTS (
        SELECT 1
        FROM information_schema.columns AS c
        WHERE c.table_schema = 'public'
          AND c.table_name = 'customer_addresses'
          AND c.column_name IN (
              'full_name',
              'phone',
              'street_address',
              'apartment',
              'barangay',
              'city_or_municipality',
              'province',
              'postal_code'
          )
          AND c.data_type NOT IN (
              'character varying',
              'character',
              'text'
          )
    ) THEN
        RAISE EXCEPTION
            'Schema preflight failed: customer_addresses text fields have unsupported types; inspect the actual column definitions.';
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM pg_attribute AS address_id
        JOIN pg_type AS id_type
          ON id_type.oid = address_id.atttypid
        WHERE address_id.attrelid = 'public.customer_addresses'::regclass
          AND address_id.attname = 'id'
          AND address_id.attnum > 0
          AND NOT address_id.attisdropped
          AND address_id.attndims = 0
          AND id_type.typelem = 0
          AND id_type.typtype = 'b'
          AND id_type.typnamespace = 'pg_catalog'::regnamespace
    ) THEN
        RAISE EXCEPTION
            'Schema preflight failed: customer_addresses.id must be a built-in scalar type; inspect its exact type.';
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM pg_attribute AS address_user_id
        JOIN pg_attribute AS auth_user_id
          ON auth_user_id.attrelid = 'auth.users'::regclass
         AND auth_user_id.attname = 'id'
         AND auth_user_id.attnum > 0
         AND NOT auth_user_id.attisdropped
        JOIN pg_proc AS auth_uid_function
          ON auth_uid_function.oid = to_regprocedure('auth.uid()')
        WHERE address_user_id.attrelid = 'public.customer_addresses'::regclass
          AND address_user_id.attname = 'user_id'
          AND address_user_id.attnum > 0
          AND NOT address_user_id.attisdropped
          AND address_user_id.attndims = 0
          AND address_user_id.atttypid = auth_user_id.atttypid
          AND auth_user_id.atttypid = auth_uid_function.prorettype
    ) THEN
        RAISE EXCEPTION
            'Schema preflight failed: customer_addresses.user_id must have the exact type of auth.users.id.';
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM pg_constraint AS c
        JOIN pg_attribute AS a
          ON a.attrelid = c.conrelid
         AND a.attnum = c.conkey[1]
        WHERE c.conrelid = 'public.customer_addresses'::regclass
          AND c.contype IN ('p', 'u')
          AND cardinality(c.conkey) = 1
          AND a.attname = 'id'
    ) THEN
        RAISE EXCEPTION
            'Schema preflight failed: customer_addresses.id must have a single-column primary key or unique constraint.';
    END IF;

    IF EXISTS (
        SELECT 1
        FROM pg_trigger AS t
        WHERE t.tgrelid IN (
            'public.product_variants'::regclass,
            'public.sale_items'::regclass,
            'public.sales'::regclass,
            'public.inventory_movements'::regclass,
            'public.shipping_methods'::regclass,
            'public.shipping_zones'::regclass
        )
          AND NOT t.tgisinternal
    ) THEN
        RAISE EXCEPTION
            'Schema preflight failed: inspect existing triggers and their functions on all stock and shipping tables before proceeding.';
    END IF;

    IF EXISTS (
        SELECT 1
        FROM pg_class AS c
        WHERE c.oid IN (
            'public.profiles'::regclass,
            'public.customers'::regclass,
            'public.sales'::regclass,
            'public.sale_items'::regclass,
            'public.payments'::regclass,
            'public.shipping_methods'::regclass,
            'public.shipping_zones'::regclass,
            'public.customer_addresses'::regclass,
            'public.products'::regclass,
            'public.product_variants'::regclass,
            'public.inventory_movements'::regclass
        )
          AND c.relrowsecurity IS NOT TRUE
    ) THEN
        RAISE EXCEPTION
            'Schema preflight failed: every order, shipping, and RPC source table must already have RLS enabled.';
    END IF;

    IF EXISTS (
        SELECT 1
        FROM pg_policies AS p
        WHERE p.schemaname = 'public'
          AND p.tablename IN (
              'customers',
              'sales',
              'sale_items',
              'payments',
              'shipping_methods',
              'shipping_zones',
              'inventory_movements'
          )
    ) THEN
        RAISE EXCEPTION
            'Schema preflight failed: existing policies on order, shipping, or inventory-movement tables must be reviewed; policies combine permissively.';
    END IF;

    IF EXISTS (
        SELECT 1
        FROM pg_policies AS p
        WHERE p.schemaname = 'public'
          AND p.tablename IN (
              'profiles',
              'customer_addresses',
              'products',
              'product_variants'
          )
          AND 'public' = ANY (p.roles)
    ) THEN
        RAISE EXCEPTION
            'Schema preflight failed: a PUBLIC policy applies to an RPC source table; inspect it before proceeding.';
    END IF;

    FOREACH v_role_name IN ARRAY ARRAY['anon', 'authenticated']
    LOOP
        FOREACH v_table_name IN ARRAY ARRAY[
            'customers',
            'sales',
            'sale_items',
            'payments',
            'shipping_methods',
            'shipping_zones',
            'product_variants',
            'inventory_movements',
            'customer_order_requests'
        ]
        LOOP
            IF to_regclass(format('public.%I', v_table_name)) IS NULL THEN
                CONTINUE;
            END IF;

            IF has_table_privilege(
                v_role_name::name,
                format('public.%I', v_table_name),
                'INSERT'
            )
            OR has_table_privilege(
                v_role_name::name,
                format('public.%I', v_table_name),
                'UPDATE'
            )
            OR has_table_privilege(
                v_role_name::name,
                format('public.%I', v_table_name),
                'DELETE'
            )
            OR (
                v_table_name NOT IN ('product_variants', 'inventory_movements')
                AND has_table_privilege(
                    v_role_name::name,
                    format('public.%I', v_table_name),
                    'TRUNCATE'
                )
            )
            OR has_any_column_privilege(
                v_role_name::name,
                format('public.%I', v_table_name),
                'INSERT'
            )
            OR has_any_column_privilege(
                v_role_name::name,
                format('public.%I', v_table_name),
                'UPDATE'
            ) THEN
                RAISE EXCEPTION
                    'Schema preflight failed: % has direct write privileges on public.%; review grants before proceeding.',
                    v_role_name,
                    v_table_name;
            END IF;
        END LOOP;
    END LOOP;

    FOREACH v_role_name IN ARRAY ARRAY['anon', 'authenticated']
    LOOP
        IF has_column_privilege(
               v_role_name::name,
               'public.profiles',
               'role',
               'INSERT'
           )
           OR has_column_privilege(
               v_role_name::name,
               'public.profiles',
               'role',
               'UPDATE'
           ) THEN
            RAISE EXCEPTION
                'Schema preflight failed: % can assign or change profiles.role; role-based order authorization is unsafe until that access is reviewed.',
                v_role_name;
        END IF;
    END LOOP;

    FOREACH v_role_name IN ARRAY ARRAY['anon', 'authenticated']
    LOOP
        FOREACH v_table_name IN ARRAY ARRAY[
            'customers',
            'sales',
            'sale_items',
            'payments',
            'shipping_methods',
            'shipping_zones',
            'inventory_movements'
        ]
        LOOP
            IF to_regclass(format('public.%I', v_table_name)) IS NOT NULL
               AND (
                   has_table_privilege(
                       v_role_name::name,
                       format('public.%I', v_table_name),
                       'SELECT'
                   )
                   OR has_any_column_privilege(
                       v_role_name::name,
                       format('public.%I', v_table_name),
                       'SELECT'
                   )
               ) THEN
                RAISE EXCEPTION
                    'Schema preflight failed: % has existing SELECT privileges on public.%; review grants before proceeding.',
                    v_role_name,
                    v_table_name;
            END IF;
        END LOOP;
    END LOOP;

    IF pg_get_serial_sequence('public.sales', 'id') IS NULL
       OR pg_get_serial_sequence('public.sale_items', 'id') IS NULL
       OR pg_get_serial_sequence('public.inventory_movements', 'id') IS NULL THEN
        RAISE EXCEPTION
            'Schema preflight failed: sales.id, sale_items.id, and inventory_movements.id must have database-generated identity/serial values.';
    END IF;

    IF EXISTS (
        SELECT 1
        FROM pg_constraint AS c
        WHERE c.conname IN (
            'customers_auth_user_id_fkey',
            'sales_shipping_method_id_fkey',
            'sales_shipping_zone_id_fkey',
            'sales_shipping_snapshot_nonnegative_check',
            'sales_delivery_snapshot_complete_check',
            'sale_items_positive_quantity_check'
        )
    ) THEN
        RAISE EXCEPTION
            'Schema preflight failed: a migration constraint name already exists; verify its definition before proceeding.';
    END IF;

    IF EXISTS (
        SELECT 1
        FROM pg_constraint AS c
        WHERE c.conrelid = 'public.inventory_movements'::regclass
          AND c.contype = 'f'
          AND c.conkey = ARRAY[
              (
                  SELECT a.attnum
                  FROM pg_attribute AS a
                  WHERE a.attrelid = 'public.inventory_movements'::regclass
                    AND a.attname = 'variant_id'
              )
          ]::smallint[]
          AND (
              c.confrelid <> 'public.product_variants'::regclass
              OR c.confdeltype <> 'r'
          )
    ) THEN
        RAISE EXCEPTION
            'Schema preflight failed: inventory_movements.variant_id has an incompatible foreign key.';
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM pg_constraint AS c
        WHERE c.conrelid = 'public.inventory_movements'::regclass
          AND c.contype = 'f'
          AND c.conkey = ARRAY[
              (
                  SELECT a.attnum
                  FROM pg_attribute AS a
                  WHERE a.attrelid = 'public.inventory_movements'::regclass
                    AND a.attname = 'variant_id'
              )
          ]::smallint[]
          AND c.confrelid = 'public.product_variants'::regclass
          AND c.confdeltype = 'r'
    ) THEN
        RAISE EXCEPTION
            'Schema preflight failed: the verified RESTRICT foreign key from inventory_movements.variant_id is missing.';
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM pg_constraint AS c
        JOIN pg_attribute AS a
          ON a.attrelid = c.conrelid
         AND a.attnum = c.conkey[1]
        WHERE c.conrelid = 'public.sales'::regclass
          AND c.contype = 'u'
          AND cardinality(c.conkey) = 1
          AND a.attname = 'sale_number'
    ) THEN
        RAISE EXCEPTION
            'Schema preflight failed: sales.sale_number must have a verified single-column UNIQUE constraint.';
    END IF;

    IF to_regclass('public.customer_order_sale_number_seq') IS NOT NULL
       OR to_regclass('public.customer_order_requests') IS NOT NULL
       OR to_regclass('public.customers_auth_user_id_uidx') IS NOT NULL
       OR to_regprocedure(
           'public.krahila_current_role()'
       ) IS NOT NULL
       OR to_regprocedure(
           'public.krahila_current_customer_id()'
       ) IS NOT NULL
       OR to_regprocedure(
           'public.create_customer_order(uuid,text,bigint,jsonb)'
       ) IS NOT NULL THEN
        RAISE EXCEPTION
            'Schema preflight failed: a migration-owned object already exists; inspect it instead of replacing it.';
    END IF;

    IF EXISTS (
        SELECT 1
        FROM pg_trigger AS t
        WHERE t.tgrelid IN (
            'public.shipping_methods'::regclass,
            'public.shipping_zones'::regclass
        )
          AND t.tgname IN (
              'krahila_shipping_methods_serialization',
              'krahila_shipping_zones_serialization'
          )
          AND NOT t.tgisinternal
    ) THEN
        RAISE EXCEPTION
            'Schema preflight failed: a shipping-configuration serialization trigger name is already in use.';
    END IF;

    -- Compare canonical PostgreSQL definitions, not substrings. The temporary
    -- constraints encode the already-verified allowed values; any difference,
    -- extra check on these columns, or unvalidated deployed check aborts.
    CREATE TEMP TABLE krahila_expected_order_constraints (
        movement_type character varying,
        quantity_change integer,
        sale_status character varying,
        payment_status character varying,
        CONSTRAINT expected_movement_type_check
            CHECK (movement_type IN ('purchase', 'sale', 'return', 'adjustment')),
        CONSTRAINT expected_quantity_change_check
            CHECK (quantity_change <> 0),
        CONSTRAINT expected_sale_status_check
            CHECK (sale_status IN ('pending', 'completed', 'cancelled', 'refunded')),
        CONSTRAINT expected_payment_status_check
            CHECK (
                payment_status IN (
                    'pending',
                    'paid',
                    'partially_paid',
                    'refunded',
                    'cancelled'
                )
            )
    ) ON COMMIT DROP;

    FOR v_check IN
        SELECT *
        FROM (VALUES
            (
                'inventory_movements',
                'movement_type',
                'expected_movement_type_check'
            ),
            (
                'inventory_movements',
                'quantity_change',
                'expected_quantity_change_check'
            ),
            (
                'sales',
                'sale_status',
                'expected_sale_status_check'
            ),
            (
                'sales',
                'payment_status',
                'expected_payment_status_check'
            )
        ) AS checks(table_name, column_name, expected_constraint_name)
    LOOP
        v_relation := to_regclass(format('public.%I', v_check.table_name));

        SELECT a.attnum
        INTO v_attnum
        FROM pg_attribute AS a
        WHERE a.attrelid = v_relation
          AND a.attname = v_check.column_name
          AND a.attnum > 0
          AND NOT a.attisdropped;

        SELECT pg_get_constraintdef(c.oid)
        INTO v_expected_definition
        FROM pg_constraint AS c
        WHERE c.conrelid =
            'pg_temp.krahila_expected_order_constraints'::regclass
          AND c.conname = v_check.expected_constraint_name;

        SELECT
            count(*)::integer,
            min(pg_get_constraintdef(c.oid)),
            bool_and(c.convalidated)
        INTO
            v_constraint_count,
            v_actual_definition,
            v_constraints_valid
        FROM pg_constraint AS c
        WHERE c.conrelid = v_relation
          AND c.contype = 'c'
          AND v_attnum = ANY (c.conkey);

        IF v_attnum IS NULL
           OR v_expected_definition IS NULL
           OR v_constraint_count <> 1
           OR v_actual_definition IS DISTINCT FROM v_expected_definition
           OR v_constraints_valid IS DISTINCT FROM TRUE THEN
            RAISE EXCEPTION
                'Schema preflight failed: public.%.% must have exactly the verified, validated CHECK definition.',
                v_check.table_name,
                v_check.column_name;
        END IF;
    END LOOP;
END
$preflight$;

-- The verified grants include TRUNCATE, TRIGGER, and REFERENCES for client
-- roles on these inventory tables. Remove them while preserving existing
-- SELECT grants/policies for the storefront.
REVOKE TRUNCATE, TRIGGER, REFERENCES
    ON TABLE public.product_variants, public.inventory_movements
    FROM anon, authenticated;

REVOKE REFERENCES (
    id,
    product_id,
    size,
    color,
    stock_quantity,
    reorder_level,
    created_at
)
    ON TABLE public.product_variants
    FROM anon, authenticated;

REVOKE REFERENCES (
    id,
    variant_id,
    movement_type,
    quantity_change,
    reference_number,
    notes,
    created_at
)
    ON TABLE public.inventory_movements
    FROM anon, authenticated;

-- These privilege functions test effective access, including column grants,
-- PUBLIC grants, and inherited role permissions. If a grant survives the
-- targeted revocation through another grant path, abort rather than proceed.
DO $inventory_client_privilege_check$
DECLARE
    v_role_name text;
    v_table_name text;
BEGIN
    FOREACH v_role_name IN ARRAY ARRAY['anon', 'authenticated']
    LOOP
        FOREACH v_table_name IN ARRAY ARRAY[
            'product_variants',
            'inventory_movements'
        ]
        LOOP
            IF has_table_privilege(
                   v_role_name::name,
                   format('public.%I', v_table_name),
                   'INSERT'
               )
               OR has_table_privilege(
                   v_role_name::name,
                   format('public.%I', v_table_name),
                   'UPDATE'
               )
               OR has_table_privilege(
                   v_role_name::name,
                   format('public.%I', v_table_name),
                   'DELETE'
               )
               OR has_table_privilege(
                   v_role_name::name,
                   format('public.%I', v_table_name),
                   'TRUNCATE'
               )
               OR has_table_privilege(
                   v_role_name::name,
                   format('public.%I', v_table_name),
                   'TRIGGER'
               )
               OR has_table_privilege(
                   v_role_name::name,
                   format('public.%I', v_table_name),
                   'REFERENCES'
               )
               OR has_any_column_privilege(
                   v_role_name::name,
                   format('public.%I', v_table_name),
                   'INSERT'
               )
               OR has_any_column_privilege(
                   v_role_name::name,
                   format('public.%I', v_table_name),
                   'UPDATE'
               )
               OR has_any_column_privilege(
                   v_role_name::name,
                   format('public.%I', v_table_name),
                   'REFERENCES'
               ) THEN
                RAISE EXCEPTION
                    'Client role % still has write or trigger/reference privileges on public.%; inspect inherited grants.',
                    v_role_name,
                    v_table_name;
            END IF;
        END LOOP;
    END LOOP;
END
$inventory_client_privilege_check$;

-- A dedicated, non-login function owner avoids running SECURITY DEFINER code as
-- an unknown migration runner or a BYPASSRLS role. The preflight requires a
-- superuser only to create and assign this restricted owner.
CREATE ROLE krahila_order_rpc
    NOLOGIN
    NOINHERIT
    NOSUPERUSER
    NOCREATEDB
    NOCREATEROLE
    NOREPLICATION
    NOBYPASSRLS;

-- A transaction-scoped advisory lock shared by checkout and configuration
-- writers prevents zone/method edits from racing a shipping-fee snapshot.
CREATE FUNCTION public.krahila_serialize_shipping_config()
RETURNS trigger
LANGUAGE plpgsql
SECURITY INVOKER
SET search_path = pg_catalog
AS $shipping_config_lock$
BEGIN
    PERFORM pg_catalog.pg_advisory_xact_lock(20261211, 1);
    RETURN NULL;
END
$shipping_config_lock$;

REVOKE ALL ON FUNCTION public.krahila_serialize_shipping_config()
    FROM PUBLIC, anon, authenticated;

CREATE TRIGGER krahila_shipping_methods_serialization
    BEFORE INSERT OR UPDATE OR DELETE OR TRUNCATE
    ON public.shipping_methods
    FOR EACH STATEMENT
    EXECUTE FUNCTION public.krahila_serialize_shipping_config();

CREATE TRIGGER krahila_shipping_zones_serialization
    BEFORE INSERT OR UPDATE OR DELETE OR TRUNCATE
    ON public.shipping_zones
    FOR EACH STATEMENT
    EXECUTE FUNCTION public.krahila_serialize_shipping_config();

ALTER TABLE public.shipping_methods
    ENABLE ALWAYS TRIGGER krahila_shipping_methods_serialization;
ALTER TABLE public.shipping_zones
    ENABLE ALWAYS TRIGGER krahila_shipping_zones_serialization;

GRANT USAGE ON SCHEMA public, auth TO krahila_order_rpc;
GRANT CREATE ON SCHEMA public TO krahila_order_rpc;
GRANT EXECUTE ON FUNCTION auth.uid() TO krahila_order_rpc;

DO $rpc_sequence_grants$
DECLARE
    v_sequence_name text;
BEGIN
    v_sequence_name := pg_get_serial_sequence('public.sales', 'id');
    EXECUTE format(
        'GRANT USAGE ON SEQUENCE %s TO krahila_order_rpc',
        v_sequence_name
    );

    v_sequence_name := pg_get_serial_sequence('public.sale_items', 'id');
    EXECUTE format(
        'GRANT USAGE ON SEQUENCE %s TO krahila_order_rpc',
        v_sequence_name
    );

    v_sequence_name := pg_get_serial_sequence('public.inventory_movements', 'id');
    EXECUTE format(
        'GRANT USAGE ON SEQUENCE %s TO krahila_order_rpc',
        v_sequence_name
    );
END
$rpc_sequence_grants$;

-- Give each customer row one optional, unique Supabase Auth owner. Existing
-- customer records remain untouched and unmapped until an administrator
-- verifies the correct account; email matching is intentionally not automated.
ALTER TABLE public.customers
    ADD COLUMN auth_user_id uuid;

DO $customer_owner_fk$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM pg_constraint
        WHERE conrelid = 'public.customers'::regclass
          AND conname = 'customers_auth_user_id_fkey'
    ) THEN
        ALTER TABLE public.customers
            ADD CONSTRAINT customers_auth_user_id_fkey
            FOREIGN KEY (auth_user_id)
            REFERENCES auth.users(id)
            ON DELETE RESTRICT
            NOT VALID;
    END IF;
END
$customer_owner_fk$;

ALTER TABLE public.customers
    VALIDATE CONSTRAINT customers_auth_user_id_fkey;

CREATE UNIQUE INDEX IF NOT EXISTS customers_auth_user_id_uidx
    ON public.customers (auth_user_id)
    WHERE auth_user_id IS NOT NULL;

-- Preserve delivery and item details as order-time snapshots. Existing sales
-- receive NULL snapshot values; the order RPC below always supplies them.
ALTER TABLE public.sales
    ADD COLUMN shipping_method_id bigint,
    ADD COLUMN shipping_method_name_snapshot text,
    ADD COLUMN shipping_method_fee numeric,
    ADD COLUMN shipping_zone_id bigint,
    ADD COLUMN shipping_zone_name_snapshot text,
    ADD COLUMN shipping_zone_fee numeric,
    ADD COLUMN shipping_total numeric,
    ADD COLUMN ship_to_recipient_name text,
    ADD COLUMN ship_to_recipient_phone text,
    ADD COLUMN ship_to_full_address text,
    ADD COLUMN ship_to_street_address text,
    ADD COLUMN ship_to_apartment text,
    ADD COLUMN ship_to_barangay text,
    ADD COLUMN ship_to_city_or_municipality text,
    ADD COLUMN ship_to_province text,
    ADD COLUMN ship_to_postal_code text;

DO $sales_shipping_fks$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint
        WHERE conrelid = 'public.sales'::regclass
          AND conname = 'sales_shipping_method_id_fkey'
    ) THEN
        ALTER TABLE public.sales
            ADD CONSTRAINT sales_shipping_method_id_fkey
            FOREIGN KEY (shipping_method_id)
            REFERENCES public.shipping_methods(id)
            ON DELETE RESTRICT
            NOT VALID;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint
        WHERE conrelid = 'public.sales'::regclass
          AND conname = 'sales_shipping_zone_id_fkey'
    ) THEN
        ALTER TABLE public.sales
            ADD CONSTRAINT sales_shipping_zone_id_fkey
            FOREIGN KEY (shipping_zone_id)
            REFERENCES public.shipping_zones(id)
            ON DELETE RESTRICT
            NOT VALID;
    END IF;
END
$sales_shipping_fks$;

ALTER TABLE public.sales
    VALIDATE CONSTRAINT sales_shipping_method_id_fkey;
ALTER TABLE public.sales
    VALIDATE CONSTRAINT sales_shipping_zone_id_fkey;

ALTER TABLE public.sale_items
    ADD COLUMN product_name_snapshot text,
    ADD COLUMN sku_snapshot text,
    ADD COLUMN size_snapshot text,
    ADD COLUMN color_snapshot text;

-- These checks are NOT VALID so historical rows are preserved. PostgreSQL
-- still enforces them for newly inserted or updated rows.
DO $order_checks$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint
        WHERE conrelid = 'public.sales'::regclass
          AND conname = 'sales_shipping_snapshot_nonnegative_check'
    ) THEN
        ALTER TABLE public.sales
            ADD CONSTRAINT sales_shipping_snapshot_nonnegative_check
            CHECK (
                (shipping_method_fee IS NULL OR shipping_method_fee >= 0)
                AND (shipping_zone_fee IS NULL OR shipping_zone_fee >= 0)
                AND (shipping_total IS NULL OR shipping_total >= 0)
                AND (
                    shipping_total IS NULL
                    OR (
                        shipping_method_fee IS NOT NULL
                        AND shipping_zone_fee IS NOT NULL
                        AND shipping_total =
                            shipping_method_fee + shipping_zone_fee
                    )
                )
            )
            NOT VALID;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint
        WHERE conrelid = 'public.sales'::regclass
          AND conname = 'sales_delivery_snapshot_complete_check'
    ) THEN
        ALTER TABLE public.sales
            ADD CONSTRAINT sales_delivery_snapshot_complete_check
            CHECK (
                shipping_method_id IS NULL
                OR (
                    shipping_method_name_snapshot IS NOT NULL
                    AND shipping_zone_id IS NOT NULL
                    AND shipping_zone_name_snapshot IS NOT NULL
                    AND shipping_method_fee IS NOT NULL
                    AND shipping_zone_fee IS NOT NULL
                    AND shipping_total IS NOT NULL
                    AND NULLIF(btrim(ship_to_recipient_name), '') IS NOT NULL
                    AND NULLIF(btrim(ship_to_recipient_phone), '') IS NOT NULL
                    AND NULLIF(btrim(ship_to_full_address), '') IS NOT NULL
                    AND NULLIF(btrim(ship_to_street_address), '') IS NOT NULL
                    AND NULLIF(btrim(ship_to_city_or_municipality), '') IS NOT NULL
                    AND NULLIF(btrim(ship_to_province), '') IS NOT NULL
                    AND NULLIF(btrim(ship_to_postal_code), '') IS NOT NULL
                )
            )
            NOT VALID;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint
        WHERE conrelid = 'public.sale_items'::regclass
          AND conname = 'sale_items_positive_quantity_check'
    ) THEN
        ALTER TABLE public.sale_items
            ADD CONSTRAINT sale_items_positive_quantity_check
            CHECK (quantity > 0)
            NOT VALID;
    END IF;
END
$order_checks$;

-- Sequence-backed references are database-generated. The existing unique
-- constraint on sales.sale_number remains the final collision guard.
CREATE SEQUENCE IF NOT EXISTS public.customer_order_sale_number_seq
    AS bigint
    START WITH 1
    INCREMENT BY 1
    NO CYCLE;

REVOKE ALL ON SEQUENCE public.customer_order_sale_number_seq
    FROM PUBLIC, anon, authenticated;

-- Store an idempotency key and canonical request payload inside the same
-- transaction as the sale. Clients cannot read or write this internal table.
CREATE TABLE IF NOT EXISTS public.customer_order_requests (
    auth_user_id uuid NOT NULL
        REFERENCES auth.users(id) ON DELETE RESTRICT,
    idempotency_key uuid NOT NULL,
    request_payload jsonb NOT NULL,
    sale_id bigint
        REFERENCES public.sales(id) ON DELETE RESTRICT,
    created_at timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (auth_user_id, idempotency_key),
    UNIQUE (sale_id)
);

ALTER TABLE public.customer_order_requests
    ENABLE ROW LEVEL SECURITY;

REVOKE ALL ON TABLE public.customer_order_requests
    FROM PUBLIC, anon, authenticated;

-- These definer helpers reveal only the role/customer ID belonging to the
-- current JWT. Callers cannot supply another user's identity.
CREATE FUNCTION public.krahila_current_role()
RETURNS text
LANGUAGE sql
STABLE
SECURITY DEFINER
SET search_path = pg_catalog
AS $function$
    SELECT p.role
    FROM public.profiles AS p
    WHERE p.id = auth.uid()
$function$;

CREATE FUNCTION public.krahila_current_customer_id()
RETURNS bigint
LANGUAGE sql
STABLE
SECURITY DEFINER
SET search_path = pg_catalog
AS $function$
    SELECT c.id
    FROM public.customers AS c
    WHERE c.auth_user_id = auth.uid()
$function$;

REVOKE ALL ON FUNCTION public.krahila_current_role()
    FROM PUBLIC, anon;
REVOKE ALL ON FUNCTION public.krahila_current_customer_id()
    FROM PUBLIC, anon;
GRANT EXECUTE ON FUNCTION public.krahila_current_role()
    TO authenticated;
GRANT EXECUTE ON FUNCTION public.krahila_current_customer_id()
    TO authenticated;

ALTER FUNCTION public.krahila_current_role()
    OWNER TO krahila_order_rpc;
ALTER FUNCTION public.krahila_current_customer_id()
    OWNER TO krahila_order_rpc;
REVOKE CREATE ON SCHEMA public FROM krahila_order_rpc;

-- Row policies limit customer data to its owner. Staff access is role-based
-- and comes from profiles, never from request parameters.
-- The non-login RPC owner receives only the rows and columns needed to perform
-- an authenticated checkout. It is not granted to anon or authenticated.
CREATE POLICY krahila_order_rpc_profile_self_read
    ON public.profiles
    FOR SELECT
    TO krahila_order_rpc
    USING (id = auth.uid());

CREATE POLICY krahila_order_rpc_customer_self_read
    ON public.customers
    FOR SELECT
    TO krahila_order_rpc
    USING (auth_user_id = auth.uid());

CREATE POLICY krahila_order_rpc_address_self_read
    ON public.customer_addresses
    FOR SELECT
    TO krahila_order_rpc
    USING (user_id = auth.uid());

CREATE POLICY krahila_order_rpc_active_products_read
    ON public.products
    FOR SELECT
    TO krahila_order_rpc
    USING (is_active IS TRUE);

CREATE POLICY krahila_order_rpc_active_variants_read
    ON public.product_variants
    FOR SELECT
    TO krahila_order_rpc
    USING (
        EXISTS (
            SELECT 1
            FROM public.products AS p
            WHERE p.id = product_variants.product_id
              AND p.is_active IS TRUE
        )
    );

CREATE POLICY krahila_order_rpc_active_variants_stock_update
    ON public.product_variants
    FOR UPDATE
    TO krahila_order_rpc
    USING (
        EXISTS (
            SELECT 1
            FROM public.products AS p
            WHERE p.id = product_variants.product_id
              AND p.is_active IS TRUE
        )
    )
    WITH CHECK (
        EXISTS (
            SELECT 1
            FROM public.products AS p
            WHERE p.id = product_variants.product_id
              AND p.is_active IS TRUE
        )
    );

CREATE POLICY krahila_customers_owner_or_admin_read
    ON public.customers
    FOR SELECT
    TO authenticated
    USING (
        auth_user_id = auth.uid()
        OR public.krahila_current_role() IN ('admin', 'manager')
    );

CREATE POLICY krahila_sales_owner_or_staff_read
    ON public.sales
    FOR SELECT
    TO authenticated
    USING (
        customer_id = public.krahila_current_customer_id()
        OR public.krahila_current_role() IN ('admin', 'manager', 'sales')
    );

CREATE POLICY krahila_order_rpc_sales_self_read
    ON public.sales
    FOR SELECT
    TO krahila_order_rpc
    USING (
        customer_id = public.krahila_current_customer_id()
    );

CREATE POLICY krahila_order_rpc_sales_self_insert
    ON public.sales
    FOR INSERT
    TO krahila_order_rpc
    WITH CHECK (
        customer_id = public.krahila_current_customer_id()
    );

CREATE POLICY krahila_sale_items_owner_or_staff_read
    ON public.sale_items
    FOR SELECT
    TO authenticated
    USING (
        EXISTS (
            SELECT 1
            FROM public.sales AS s
            WHERE s.id = sale_items.sale_id
              AND (
                  s.customer_id = public.krahila_current_customer_id()
                  OR public.krahila_current_role()
                      IN ('admin', 'manager', 'sales')
              )
        )
    );

CREATE POLICY krahila_order_rpc_sale_items_self_read
    ON public.sale_items
    FOR SELECT
    TO krahila_order_rpc
    USING (
        EXISTS (
            SELECT 1
            FROM public.sales AS s
            WHERE s.id = sale_items.sale_id
              AND s.customer_id = public.krahila_current_customer_id()
        )
    );

CREATE POLICY krahila_order_rpc_sale_items_self_insert
    ON public.sale_items
    FOR INSERT
    TO krahila_order_rpc
    WITH CHECK (
        EXISTS (
            SELECT 1
            FROM public.sales AS s
            WHERE s.id = sale_items.sale_id
              AND s.customer_id = public.krahila_current_customer_id()
        )
    );

CREATE POLICY krahila_order_rpc_inventory_sale_insert
    ON public.inventory_movements
    FOR INSERT
    TO krahila_order_rpc
    WITH CHECK (
        movement_type = 'sale'
        AND quantity_change < 0
        AND reference_number IS NOT NULL
        AND EXISTS (
            SELECT 1
            FROM public.sales AS s
            JOIN public.sale_items AS si
              ON si.sale_id = s.id
             AND si.variant_id = inventory_movements.variant_id
             AND -si.quantity = inventory_movements.quantity_change
            WHERE s.sale_number = inventory_movements.reference_number
              AND s.customer_id = public.krahila_current_customer_id()
        )
    );

CREATE POLICY krahila_payments_admin_manager_read
    ON public.payments
    FOR SELECT
    TO authenticated
    USING (
        public.krahila_current_role() IN ('admin', 'manager')
    );

CREATE POLICY krahila_active_shipping_methods_read
    ON public.shipping_methods
    FOR SELECT
    TO authenticated
    USING (is_active IS TRUE);

CREATE POLICY krahila_active_shipping_zones_read
    ON public.shipping_zones
    FOR SELECT
    TO authenticated
    USING (is_active IS TRUE);

CREATE POLICY krahila_order_rpc_active_shipping_methods_read
    ON public.shipping_methods
    FOR SELECT
    TO krahila_order_rpc
    USING (is_active IS TRUE);

CREATE POLICY krahila_order_rpc_active_shipping_zones_read
    ON public.shipping_zones
    FOR SELECT
    TO krahila_order_rpc
    USING (is_active IS TRUE);

CREATE POLICY krahila_order_rpc_request_self_read
    ON public.customer_order_requests
    FOR SELECT
    TO krahila_order_rpc
    USING (auth_user_id = auth.uid());

CREATE POLICY krahila_order_rpc_request_self_insert
    ON public.customer_order_requests
    FOR INSERT
    TO krahila_order_rpc
    WITH CHECK (auth_user_id = auth.uid());

CREATE POLICY krahila_order_rpc_request_self_update
    ON public.customer_order_requests
    FOR UPDATE
    TO krahila_order_rpc
    USING (auth_user_id = auth.uid())
    WITH CHECK (auth_user_id = auth.uid());

-- Column-level SELECT grants omit internal notes and the customer-to-auth
-- mapping. No direct customer INSERT/UPDATE/DELETE grant is made on orders,
-- items, payments, shipping rates, or stock.
GRANT SELECT (id, full_name, email, phone)
    ON public.customers TO authenticated;

GRANT SELECT (
    id,
    customer_id,
    sale_number,
    sale_date,
    subtotal,
    discount,
    total_amount,
    payment_method,
    payment_status,
    sale_status,
    created_at,
    shipping_method_id,
    shipping_method_name_snapshot,
    shipping_method_fee,
    shipping_zone_id,
    shipping_zone_name_snapshot,
    shipping_zone_fee,
    shipping_total,
    ship_to_recipient_name,
    ship_to_recipient_phone,
    ship_to_full_address,
    ship_to_street_address,
    ship_to_apartment,
    ship_to_barangay,
    ship_to_city_or_municipality,
    ship_to_province,
    ship_to_postal_code
)
    ON public.sales TO authenticated;

GRANT SELECT (
    id,
    sale_id,
    variant_id,
    quantity,
    unit_price,
    discount,
    line_total,
    created_at,
    product_name_snapshot,
    sku_snapshot,
    size_snapshot,
    color_snapshot
)
    ON public.sale_items TO authenticated;

GRANT SELECT (id, method_name, description, shipping_fee, estimated_days, is_active)
    ON public.shipping_methods TO authenticated;

GRANT SELECT (id, zone_name, province, city_or_municipality, shipping_fee, is_active)
    ON public.shipping_zones TO authenticated;

GRANT SELECT (
    id,
    sale_id,
    payment_reference,
    payment_method,
    amount,
    status,
    paid_at,
    created_at
)
    ON public.payments TO authenticated;

GRANT SELECT (id, role)
    ON public.profiles TO krahila_order_rpc;

GRANT SELECT (id, auth_user_id)
    ON public.customers TO krahila_order_rpc;

GRANT SELECT (
    id,
    user_id,
    full_name,
    phone,
    street_address,
    apartment,
    barangay,
    city_or_municipality,
    province,
    postal_code
)
    ON public.customer_addresses TO krahila_order_rpc;

GRANT SELECT (id, name, sku, price, is_active)
    ON public.products TO krahila_order_rpc;

GRANT SELECT (id, product_id, size, color, stock_quantity),
    UPDATE (stock_quantity)
    ON public.product_variants TO krahila_order_rpc;

GRANT INSERT (
    variant_id,
    movement_type,
    quantity_change,
    reference_number,
    notes
)
    ON public.inventory_movements TO krahila_order_rpc;

GRANT SELECT (id, method_name, shipping_fee, is_active)
    ON public.shipping_methods TO krahila_order_rpc;

GRANT SELECT (id, zone_name, province, city_or_municipality, shipping_fee, is_active)
    ON public.shipping_zones TO krahila_order_rpc;

GRANT SELECT (
    id,
    customer_id,
    sale_number,
    sale_status,
    payment_status,
    subtotal,
    shipping_total,
    total_amount
)
    ON public.sales TO krahila_order_rpc;

GRANT INSERT (
    customer_id,
    sale_number,
    subtotal,
    discount,
    total_amount,
    payment_method,
    payment_status,
    sale_status,
    shipping_method_id,
    shipping_method_name_snapshot,
    shipping_method_fee,
    shipping_zone_id,
    shipping_zone_name_snapshot,
    shipping_zone_fee,
    shipping_total,
    ship_to_recipient_name,
    ship_to_recipient_phone,
    ship_to_full_address,
    ship_to_street_address,
    ship_to_apartment,
    ship_to_barangay,
    ship_to_city_or_municipality,
    ship_to_province,
    ship_to_postal_code
)
    ON public.sales TO krahila_order_rpc;

GRANT SELECT (
    id,
    sale_id,
    variant_id,
    product_name_snapshot,
    size_snapshot,
    color_snapshot,
    quantity,
    unit_price,
    line_total
)
    ON public.sale_items TO krahila_order_rpc;

GRANT INSERT (
    sale_id,
    variant_id,
    quantity,
    unit_price,
    discount,
    line_total,
    product_name_snapshot,
    sku_snapshot,
    size_snapshot,
    color_snapshot
)
    ON public.sale_items TO krahila_order_rpc;

GRANT SELECT (
    auth_user_id,
    idempotency_key,
    request_payload,
    sale_id
)
    ON public.customer_order_requests TO krahila_order_rpc;

GRANT INSERT (
    auth_user_id,
    idempotency_key,
    request_payload
)
    ON public.customer_order_requests TO krahila_order_rpc;

GRANT UPDATE (sale_id)
    ON public.customer_order_requests TO krahila_order_rpc;

GRANT USAGE
    ON SEQUENCE public.customer_order_sale_number_seq
    TO krahila_order_rpc;


-- This RPC creates a genuine pending order only from active database variants.
-- It never accepts a price, discount, total, stock count, or customer ID.
-- Any exception rolls back the sale, sale items, idempotency record, stock
-- decrements, and inventory ledger rows as one PostgreSQL transaction.
CREATE FUNCTION public.create_customer_order(
    p_idempotency_key uuid,
    p_saved_address_id text,
    p_shipping_method_id bigint,
    p_items jsonb
)
RETURNS jsonb
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = pg_catalog
AS $function$
DECLARE
    v_user_id uuid;
    v_customer_id bigint;
    v_role text;
    v_address_id_type text;
    v_address_name text;
    v_address_phone text;
    v_street_address text;
    v_apartment text;
    v_barangay text;
    v_city text;
    v_province text;
    v_postal_code text;
    v_full_address text;
    v_method_name text;
    v_method_fee numeric;
    v_zone_id bigint;
    v_zone_name text;
    v_zone_fee numeric;
    v_zone_match_count integer;
    v_variant_id bigint;
    v_quantity integer;
    v_stock integer;
    v_unit_price numeric;
    v_product_name text;
    v_sku text;
    v_size text;
    v_color text;
    v_subtotal numeric := 0;
    v_shipping_total numeric;
    v_total numeric;
    v_sale_id bigint;
    v_sale_number text;
    v_sale_number_constraint text;
    v_failed_constraint text;
    v_request_payload jsonb;
    v_existing_payload jsonb;
    v_existing_sale_id bigint;
    v_rows_inserted integer;
    v_item jsonb;
    v_items jsonb;
    v_calculated_items jsonb;
    v_result jsonb;
BEGIN
    v_user_id := auth.uid();

    IF v_user_id IS NULL THEN
        RAISE EXCEPTION 'Authentication is required.'
            USING ERRCODE = '28000';
    END IF;

    v_role := public.krahila_current_role();

    IF v_role IS DISTINCT FROM 'customer' THEN
        RAISE EXCEPTION 'A customer account is required.'
            USING ERRCODE = '42501';
    END IF;

    SELECT c.id
    INTO v_customer_id
    FROM public.customers AS c
    WHERE c.auth_user_id = v_user_id;

    IF v_customer_id IS NULL THEN
        RAISE EXCEPTION
            'This customer account is not linked to a customer record.';
    END IF;

    IF p_idempotency_key IS NULL
       OR p_saved_address_id IS NULL
       OR btrim(p_saved_address_id) = ''
       OR p_shipping_method_id IS NULL
       OR p_shipping_method_id <= 0
       OR p_items IS NULL
       OR jsonb_typeof(p_items) IS DISTINCT FROM 'array' THEN
        RAISE EXCEPTION 'The checkout request is invalid.';
    END IF;

    IF jsonb_array_length(p_items) = 0
       OR jsonb_array_length(p_items) > 100 THEN
        RAISE EXCEPTION 'The checkout request is invalid.';
    END IF;

    -- Require objects with exactly the two supported fields. Extra browser
    -- fields such as price, discount, or stock are rejected, not trusted.
    IF EXISTS (
        SELECT 1
        FROM jsonb_array_elements(p_items) AS e(item)
        WHERE jsonb_typeof(e.item) IS DISTINCT FROM 'object'
    ) THEN
        RAISE EXCEPTION 'Each order item must be an object.';
    END IF;

    IF EXISTS (
        SELECT 1
        FROM jsonb_array_elements(p_items) AS e(item)
        WHERE jsonb_object_length(e.item) <> 2
           OR NOT (e.item ? 'variant_id')
           OR NOT (e.item ? 'quantity')
    ) THEN
        RAISE EXCEPTION
            'Each order item must contain only variant_id and quantity.';
    END IF;

    IF EXISTS (
        SELECT 1
        FROM jsonb_array_elements(p_items) AS e(item)
        WHERE jsonb_typeof(e.item -> 'variant_id') IS DISTINCT FROM 'number'
           OR jsonb_typeof(e.item -> 'quantity') IS DISTINCT FROM 'number'
    ) THEN
        RAISE EXCEPTION 'Variant IDs and quantities must be integers.';
    END IF;

    IF EXISTS (
        SELECT 1
        FROM jsonb_array_elements(p_items) AS e(item)
        WHERE (e.item ->> 'variant_id') !~ '^[1-9][0-9]*$'
           OR (e.item ->> 'quantity') !~ '^[1-9][0-9]*$'
    ) THEN
        RAISE EXCEPTION 'Variant IDs and quantities must be positive integers.';
    END IF;

    IF EXISTS (
        SELECT 1
        FROM jsonb_array_elements(p_items) AS e(item)
        WHERE (e.item ->> 'variant_id')::numeric > 9223372036854775807
           OR (e.item ->> 'quantity')::numeric > 99
    ) THEN
        RAISE EXCEPTION 'An order item exceeds the supported range.';
    END IF;

    IF EXISTS (
        SELECT e.item ->> 'variant_id'
        FROM jsonb_array_elements(p_items) AS e(item)
        GROUP BY e.item ->> 'variant_id'
        HAVING count(*) > 1
    ) THEN
        RAISE EXCEPTION
            'Duplicate variants must be combined into one order item.';
    END IF;

    SELECT jsonb_agg(
        jsonb_build_object(
            'variant_id', (e.item ->> 'variant_id')::bigint,
            'quantity', (e.item ->> 'quantity')::integer
        )
        ORDER BY (e.item ->> 'variant_id')::bigint
    )
    INTO v_items
    FROM jsonb_array_elements(p_items) AS e(item);

    v_request_payload := jsonb_build_object(
        'saved_address_id', btrim(p_saved_address_id),
        'shipping_method_id', p_shipping_method_id,
        'items', v_items
    );

    INSERT INTO public.customer_order_requests (
        auth_user_id,
        idempotency_key,
        request_payload
    )
    VALUES (
        v_user_id,
        p_idempotency_key,
        v_request_payload
    )
    ON CONFLICT (auth_user_id, idempotency_key) DO NOTHING;

    GET DIAGNOSTICS v_rows_inserted = ROW_COUNT;

    IF v_rows_inserted = 0 THEN
        SELECT r.request_payload, r.sale_id
        INTO v_existing_payload, v_existing_sale_id
        FROM public.customer_order_requests AS r
        WHERE r.auth_user_id = v_user_id
          AND r.idempotency_key = p_idempotency_key
        FOR UPDATE;

        IF v_existing_payload IS DISTINCT FROM v_request_payload THEN
            RAISE EXCEPTION
                'This checkout key was already used for a different request.';
        END IF;

        IF v_existing_sale_id IS NULL THEN
            RAISE EXCEPTION
                'The previous checkout request is incomplete; contact support before retrying.';
        END IF;

        SELECT jsonb_build_object(
            'sale_id', s.id,
            'sale_number', s.sale_number,
            'sale_status', s.sale_status,
            'payment_status', s.payment_status,
            'subtotal', s.subtotal,
            'shipping_total', s.shipping_total,
            'total_amount', s.total_amount,
            'items', COALESCE((
                SELECT jsonb_agg(
                    jsonb_build_object(
                        'product_name', si.product_name_snapshot,
                        'size', si.size_snapshot,
                        'color', si.color_snapshot,
                        'quantity', si.quantity,
                        'unit_price', si.unit_price,
                        'line_total', si.line_total
                    )
                    ORDER BY si.id
                )
                FROM public.sale_items AS si
                WHERE si.sale_id = s.id
            ), '[]'::jsonb),
            'idempotent_replay', true
        )
        INTO v_result
        FROM public.sales AS s
        WHERE s.id = v_existing_sale_id;

        IF v_result IS NULL THEN
            RAISE EXCEPTION
                'The previous order record could not be loaded.';
        END IF;

        RETURN v_result;
    END IF;

    -- Bind the supplied address ID using the exact database type rather than
    -- casting indexed columns to text. user_id is preflight-checked against
    -- auth.users.id and compared directly to the authenticated UUID.
    SELECT format_type(a.atttypid, a.atttypmod)
    INTO v_address_id_type
    FROM pg_attribute AS a
    WHERE a.attrelid = 'public.customer_addresses'::regclass
      AND a.attname = 'id'
      AND a.attnum > 0
      AND NOT a.attisdropped;

    IF v_address_id_type IS NULL THEN
        RAISE EXCEPTION
            'The delivery-address identifier type could not be verified.';
    END IF;

    BEGIN
        EXECUTE format(
            $query$
                SELECT
                    a.full_name,
                    a.phone,
                    a.street_address,
                    COALESCE(a.apartment, ''),
                    COALESCE(a.barangay, ''),
                    a.city_or_municipality,
                    a.province,
                    a.postal_code
                FROM public.customer_addresses AS a
                WHERE a.id = $1::%s
                  AND a.user_id = $2
            $query$,
            v_address_id_type
        )
        INTO
            v_address_name,
            v_address_phone,
            v_street_address,
            v_apartment,
            v_barangay,
            v_city,
            v_province,
            v_postal_code
        USING btrim(p_saved_address_id), v_user_id;
    EXCEPTION
        WHEN invalid_text_representation OR numeric_value_out_of_range THEN
            RAISE EXCEPTION
                'The selected delivery address identifier is invalid.';
    END;

    GET DIAGNOSTICS v_rows_inserted = ROW_COUNT;

    IF v_rows_inserted = 0 THEN
        RAISE EXCEPTION
            'The selected delivery address does not belong to this account.';
    END IF;

    IF NULLIF(btrim(v_address_name), '') IS NULL
       OR NULLIF(btrim(v_address_phone), '') IS NULL
       OR NULLIF(btrim(v_street_address), '') IS NULL
       OR NULLIF(btrim(v_city), '') IS NULL
       OR NULLIF(btrim(v_province), '') IS NULL
       OR NULLIF(btrim(v_postal_code), '') IS NULL THEN
        RAISE EXCEPTION
            'The selected delivery address is incomplete; update it before checkout.';
    END IF;

    v_full_address := concat_ws(
        ', ',
        NULLIF(btrim(v_street_address), ''),
        NULLIF(btrim(v_apartment), ''),
        NULLIF(btrim(v_barangay), ''),
        NULLIF(btrim(v_city), ''),
        NULLIF(btrim(v_province), ''),
        NULLIF(btrim(v_postal_code), '')
    );

    IF current_setting('transaction_isolation') <> 'read committed' THEN
        RAISE EXCEPTION
            'Checkout requires READ COMMITTED isolation for serialized shipping configuration.';
    END IF;

    -- This lock is also acquired by statement triggers on both shipping tables.
    -- At READ COMMITTED, the following statement sees committed edits that
    -- completed before this lock was acquired; later edits wait until commit.
    PERFORM pg_catalog.pg_advisory_xact_lock(20261211, 1);

    -- Resolve the active method and unique best zone in one statement, so the
    -- ranking and tie detection use one consistent snapshot.
    WITH matching_zones AS (
        SELECT
            z.id,
            z.zone_name,
            z.shipping_fee,
            (
                (CASE WHEN z.province IS NOT NULL THEN 1 ELSE 0 END)
                + (CASE WHEN z.city_or_municipality IS NOT NULL THEN 1 ELSE 0 END)
            ) AS specificity
        FROM public.shipping_zones AS z
        WHERE z.is_active IS TRUE
          AND (
              z.province IS NULL
              OR lower(btrim(z.province)) = lower(btrim(v_province))
          )
          AND (
              z.city_or_municipality IS NULL
              OR lower(btrim(z.city_or_municipality)) = lower(btrim(v_city))
          )
    ),
    best_zones AS (
        SELECT mz.id, mz.zone_name, mz.shipping_fee
        FROM matching_zones AS mz
        WHERE mz.specificity = (
            SELECT max(mz2.specificity)
            FROM matching_zones AS mz2
        )
    )
    SELECT
        m.method_name,
        m.shipping_fee,
        (SELECT count(*)::integer FROM best_zones),
        bz.id,
        bz.zone_name,
        bz.shipping_fee
    INTO
        v_method_name,
        v_method_fee,
        v_zone_match_count,
        v_zone_id,
        v_zone_name,
        v_zone_fee
    FROM public.shipping_methods AS m
    LEFT JOIN LATERAL (
        SELECT z.id, z.zone_name, z.shipping_fee
        FROM best_zones AS z
        WHERE (SELECT count(*) FROM best_zones) = 1
    ) AS bz ON true
    WHERE m.id = p_shipping_method_id
      AND m.is_active IS TRUE;

    IF NOT FOUND
       OR v_method_name IS NULL
       OR v_method_fee IS NULL
       OR v_method_fee < 0 THEN
        RAISE EXCEPTION
            'The selected shipping method is unavailable.';
    END IF;

    IF v_zone_match_count = 0 THEN
        RAISE EXCEPTION
            'No active shipping zone covers the selected address.';
    END IF;

    IF v_zone_match_count <> 1 THEN
        RAISE EXCEPTION
            'Shipping-zone configuration is ambiguous for this address.';
    END IF;

    IF v_zone_id IS NULL
       OR v_zone_name IS NULL
       OR v_zone_fee IS NULL
       OR v_zone_fee < 0 THEN
        RAISE EXCEPTION
            'The shipping-zone fee is invalid.';
    END IF;

    v_shipping_total := v_method_fee + v_zone_fee;

    -- Lock stock rows in stable variant-ID order. The selected product and
    -- price snapshot for every item is then read in one statement, while stock
    -- remains protected by these row locks.
    PERFORM pv.id
    FROM public.product_variants AS pv
    WHERE pv.id IN (
        SELECT (e.item ->> 'variant_id')::bigint
        FROM jsonb_array_elements(v_items) AS e(item)
    )
    ORDER BY pv.id
    FOR UPDATE OF pv;

    SELECT jsonb_agg(
        jsonb_build_object(
            'variant_id', pv.id,
            'quantity', (e.item ->> 'quantity')::integer,
            'unit_price', p.price,
            'product_name', p.name,
            'sku', p.sku,
            'size', pv.size,
            'color', pv.color,
            'stock', pv.stock_quantity
        )
        ORDER BY pv.id
    )
    INTO v_calculated_items
    FROM jsonb_array_elements(v_items) AS e(item)
    JOIN public.product_variants AS pv
      ON pv.id = (e.item ->> 'variant_id')::bigint
    JOIN public.products AS p
      ON p.id = pv.product_id
    WHERE p.is_active IS TRUE;

    IF v_calculated_items IS NULL
       OR jsonb_array_length(v_calculated_items) <> jsonb_array_length(v_items) THEN
        RAISE EXCEPTION
            'A selected product variant is unavailable.';
    END IF;

    FOR v_item IN
        SELECT e.item
        FROM jsonb_array_elements(v_calculated_items) AS e(item)
    LOOP
        v_variant_id := (v_item ->> 'variant_id')::bigint;
        v_quantity := (v_item ->> 'quantity')::integer;
        v_unit_price := (v_item ->> 'unit_price')::numeric;
        v_product_name := v_item ->> 'product_name';
        v_sku := v_item ->> 'sku';
        v_size := v_item ->> 'size';
        v_color := v_item ->> 'color';
        v_stock := (v_item ->> 'stock')::integer;

        IF v_unit_price IS NULL OR v_unit_price <= 0 THEN
            RAISE EXCEPTION
                'A selected product does not have a valid price.';
        END IF;

        IF v_stock IS NULL OR v_stock < v_quantity THEN
            RAISE EXCEPTION
                'A selected product variant does not have enough stock.';
        END IF;

        v_subtotal := v_subtotal + (v_unit_price * v_quantity);
    END LOOP;

    v_total := v_subtotal + v_shipping_total;

    SELECT c.conname
    INTO v_sale_number_constraint
    FROM pg_constraint AS c
    JOIN pg_attribute AS a
      ON a.attrelid = c.conrelid
     AND a.attnum = c.conkey[1]
    WHERE c.conrelid = 'public.sales'::regclass
      AND c.contype = 'u'
      AND cardinality(c.conkey) = 1
      AND a.attname = 'sale_number'
    ORDER BY c.conname
    LIMIT 1;

    IF v_sale_number_constraint IS NULL THEN
        RAISE EXCEPTION
            'The unique sale-number constraint could not be verified.';
    END IF;

    <<sale_insert_retry>>
    LOOP
        v_sale_number :=
            'KHR-' ||
            to_char(clock_timestamp(), 'YYYYMMDD') ||
            '-' ||
            lpad(
                nextval('public.customer_order_sale_number_seq')::text,
                10,
                '0'
            );

        v_sale_id := NULL;
        BEGIN
            INSERT INTO public.sales (
                customer_id,
                sale_number,
                subtotal,
                discount,
                total_amount,
                payment_method,
                payment_status,
                sale_status,
                shipping_method_id,
                shipping_method_name_snapshot,
                shipping_method_fee,
                shipping_zone_id,
                shipping_zone_name_snapshot,
                shipping_zone_fee,
                shipping_total,
                ship_to_recipient_name,
                ship_to_recipient_phone,
                ship_to_full_address,
                ship_to_street_address,
                ship_to_apartment,
                ship_to_barangay,
                ship_to_city_or_municipality,
                ship_to_province,
                ship_to_postal_code
            )
            VALUES (
                v_customer_id,
                v_sale_number,
                v_subtotal,
                0,
                v_total,
                NULL,
                'pending',
                'pending',
                p_shipping_method_id,
                v_method_name,
                v_method_fee,
                v_zone_id,
                v_zone_name,
                v_zone_fee,
                v_shipping_total,
                btrim(v_address_name),
                btrim(v_address_phone),
                v_full_address,
                btrim(v_street_address),
                NULLIF(btrim(v_apartment), ''),
                NULLIF(btrim(v_barangay), ''),
                btrim(v_city),
                btrim(v_province),
                btrim(v_postal_code)
            )
            RETURNING id INTO v_sale_id;
        EXCEPTION
            WHEN unique_violation THEN
                GET STACKED DIAGNOSTICS
                    v_failed_constraint = CONSTRAINT_NAME;

                IF v_failed_constraint IS DISTINCT FROM
                    v_sale_number_constraint THEN
                    RAISE;
                END IF;
        END;

        EXIT sale_insert_retry WHEN v_sale_id IS NOT NULL;
    END LOOP sale_insert_retry;

    FOR v_item IN
        SELECT e.item
        FROM jsonb_array_elements(v_calculated_items) AS e(item)
    LOOP
        v_variant_id := (v_item ->> 'variant_id')::bigint;
        v_quantity := (v_item ->> 'quantity')::integer;
        v_unit_price := (v_item ->> 'unit_price')::numeric;
        v_product_name := v_item ->> 'product_name';
        v_sku := v_item ->> 'sku';
        v_size := v_item ->> 'size';
        v_color := v_item ->> 'color';

        UPDATE public.product_variants AS pv
        SET stock_quantity = pv.stock_quantity - v_quantity
        WHERE pv.id = v_variant_id
          AND pv.stock_quantity >= v_quantity;

        IF NOT FOUND THEN
            RAISE EXCEPTION
                'Stock changed during checkout; the order was not saved.';
        END IF;

        INSERT INTO public.sale_items (
            sale_id,
            variant_id,
            quantity,
            unit_price,
            discount,
            line_total,
            product_name_snapshot,
            sku_snapshot,
            size_snapshot,
            color_snapshot
        )
        VALUES (
            v_sale_id,
            v_variant_id,
            v_quantity,
            v_unit_price,
            0,
            v_unit_price * v_quantity,
            v_product_name,
            v_sku,
            v_size,
            v_color
        );

        INSERT INTO public.inventory_movements (
            variant_id,
            movement_type,
            quantity_change,
            reference_number,
            notes
        )
        VALUES (
            v_variant_id,
            'sale',
            -v_quantity,
            v_sale_number,
            'Customer order stock deduction'
        );
    END LOOP;

    UPDATE public.customer_order_requests
    SET sale_id = v_sale_id
    WHERE auth_user_id = v_user_id
      AND idempotency_key = p_idempotency_key;

    SELECT jsonb_build_object(
        'sale_id', s.id,
        'sale_number', s.sale_number,
        'sale_status', s.sale_status,
        'payment_status', s.payment_status,
        'subtotal', s.subtotal,
        'shipping_total', s.shipping_total,
        'total_amount', s.total_amount,
        'items', COALESCE((
            SELECT jsonb_agg(
                jsonb_build_object(
                    'product_name', si.product_name_snapshot,
                    'size', si.size_snapshot,
                    'color', si.color_snapshot,
                    'quantity', si.quantity,
                    'unit_price', si.unit_price,
                    'line_total', si.line_total
                )
                ORDER BY si.id
            )
            FROM public.sale_items AS si
            WHERE si.sale_id = s.id
        ), '[]'::jsonb),
        'idempotent_replay', false
    )
    INTO v_result
    FROM public.sales AS s
    WHERE s.id = v_sale_id;

    RETURN v_result;
END
$function$;

GRANT CREATE ON SCHEMA public TO krahila_order_rpc;
ALTER FUNCTION public.create_customer_order(uuid, text, bigint, jsonb)
    OWNER TO krahila_order_rpc;
REVOKE CREATE ON SCHEMA public FROM krahila_order_rpc;
REVOKE ALL ON FUNCTION public.create_customer_order(uuid, text, bigint, jsonb)
    FROM PUBLIC, anon;
GRANT EXECUTE
    ON FUNCTION public.create_customer_order(uuid, text, bigint, jsonb)
    TO authenticated;

DO $rpc_owner_final_check$
DECLARE
    v_rpc_role oid;
BEGIN
    SELECT r.oid
    INTO v_rpc_role
    FROM pg_roles AS r
    WHERE r.rolname = 'krahila_order_rpc'
      AND r.rolcanlogin IS FALSE
      AND r.rolsuper IS FALSE
      AND r.rolbypassrls IS FALSE
      AND r.rolinherit IS FALSE
      AND r.rolcreatedb IS FALSE
      AND r.rolcreaterole IS FALSE
      AND r.rolreplication IS FALSE;

    IF v_rpc_role IS NULL THEN
        RAISE EXCEPTION
            'RPC owner verification failed: krahila_order_rpc has unexpected login, privilege, or inheritance attributes.';
    END IF;

    IF EXISTS (
        SELECT 1
        FROM pg_auth_members AS m
        WHERE m.roleid = v_rpc_role
           OR m.member = v_rpc_role
    ) THEN
        RAISE EXCEPTION
            'RPC owner verification failed: krahila_order_rpc must not have or receive role memberships.';
    END IF;

    IF has_schema_privilege('krahila_order_rpc', 'public', 'CREATE')
       OR has_schema_privilege('krahila_order_rpc', 'auth', 'CREATE') THEN
        RAISE EXCEPTION
            'RPC owner verification failed: temporary schema CREATE privileges were not fully revoked.';
    END IF;

    IF (
        SELECT count(*)
        FROM pg_proc AS p
        WHERE p.oid IN (
            to_regprocedure('public.krahila_current_role()'),
            to_regprocedure('public.krahila_current_customer_id()'),
            to_regprocedure(
                'public.create_customer_order(uuid,text,bigint,jsonb)'
            )
        )
          AND p.proowner = v_rpc_role
          AND p.prosecdef IS TRUE
          AND COALESCE(p.proconfig, ARRAY[]::text[])
              @> ARRAY['search_path=pg_catalog']::text[]
    ) <> 3 THEN
        RAISE EXCEPTION
            'RPC owner verification failed: all three SECURITY DEFINER functions must use krahila_order_rpc and search_path=pg_catalog.';
    END IF;

    IF NOT has_sequence_privilege(
           'krahila_order_rpc',
           'public.customer_order_sale_number_seq',
           'USAGE'
       )
       OR has_sequence_privilege(
           'krahila_order_rpc',
           'public.customer_order_sale_number_seq',
           'UPDATE'
       )
       OR NOT has_sequence_privilege(
           'krahila_order_rpc',
           pg_get_serial_sequence('public.sales', 'id'),
           'USAGE'
       )
       OR has_sequence_privilege(
           'krahila_order_rpc',
           pg_get_serial_sequence('public.sales', 'id'),
           'UPDATE'
       )
       OR NOT has_sequence_privilege(
           'krahila_order_rpc',
           pg_get_serial_sequence('public.sale_items', 'id'),
           'USAGE'
       )
       OR has_sequence_privilege(
           'krahila_order_rpc',
           pg_get_serial_sequence('public.sale_items', 'id'),
           'UPDATE'
       )
       OR NOT has_sequence_privilege(
           'krahila_order_rpc',
           pg_get_serial_sequence('public.inventory_movements', 'id'),
           'USAGE'
       )
       OR has_sequence_privilege(
           'krahila_order_rpc',
           pg_get_serial_sequence('public.inventory_movements', 'id'),
           'UPDATE'
       ) THEN
        RAISE EXCEPTION
           'RPC owner verification failed: required sequence USAGE is missing or sequence UPDATE is broader than needed.';
    END IF;

    IF has_function_privilege(
           'anon',
           'public.create_customer_order(uuid,text,bigint,jsonb)',
           'EXECUTE'
       )
       OR NOT has_function_privilege(
           'authenticated',
           'public.create_customer_order(uuid,text,bigint,jsonb)',
           'EXECUTE'
       )
       OR has_function_privilege(
           'anon',
           'public.krahila_current_role()',
           'EXECUTE'
       )
       OR NOT has_function_privilege(
           'authenticated',
           'public.krahila_current_role()',
           'EXECUTE'
       )
       OR has_function_privilege(
           'anon',
           'public.krahila_current_customer_id()',
           'EXECUTE'
       )
       OR NOT has_function_privilege(
           'authenticated',
           'public.krahila_current_customer_id()',
           'EXECUTE'
       ) THEN
        RAISE EXCEPTION
            'RPC permission verification failed: function execution grants are broader or narrower than intended.';
    END IF;

    IF has_function_privilege(
           'anon',
           'public.krahila_serialize_shipping_config()',
           'EXECUTE'
       )
       OR has_function_privilege(
           'authenticated',
           'public.krahila_serialize_shipping_config()',
           'EXECUTE'
       )
       OR (
           SELECT count(*)
           FROM pg_trigger AS t
           WHERE t.tgrelid IN (
               'public.shipping_methods'::regclass,
               'public.shipping_zones'::regclass
           )
             AND t.tgname IN (
                 'krahila_shipping_methods_serialization',
                 'krahila_shipping_zones_serialization'
             )
             AND t.tgfoid = to_regprocedure(
                 'public.krahila_serialize_shipping_config()'
             )
             AND t.tgenabled = 'A'
             AND NOT t.tgisinternal
       ) <> 2 THEN
        RAISE EXCEPTION
            'Shipping configuration serialization verification failed: triggers must be enabled ALWAYS and the lock helper must not be directly executable by client roles.';
    END IF;
END
$rpc_owner_final_check$;

-- No payment row is created. The sale is explicitly pending, with no payment
-- method or paid timestamp. A future authorized gateway must use a separate
-- verified payment workflow and must never treat this pending state as paid.
--
-- No direct UPDATE policy is added for sales, sale_items, payments, or stock.
-- The approved staff status-transition values and cancellation/restock policy
-- must be defined before management update RPCs are added.
--
-- Each successful stock decrement also writes one inventory_movements row:
-- movement_type = 'sale', quantity_change = -quantity, and
-- reference_number = the generated sale_number. The RPC does not rely on
-- triggers to create movements.
--
-- The migration revokes client TRUNCATE, TRIGGER, and REFERENCES privileges
-- from product_variants and inventory_movements while preserving storefront
-- SELECT grants/policies on active variants.
--
-- No sales.customer_id, sale_items.sale_id, inventory_movements.variant_id,
-- or inventory_movements.reference_number index is added here because their
-- live definitions were not supplied; compare the catalog before adding any.
--
-- The shipping total implemented above is:
--   shipping_methods.shipping_fee + matching shipping_zones.shipping_fee
-- The most-specific, unique active zone match wins; ties and no-match cases
-- fail closed. Checkout and all shipping-method/zone writes serialize on a
-- transaction advisory lock; checkout also requires READ COMMITTED isolation.
-- This business rule requires owner approval.

COMMIT;
