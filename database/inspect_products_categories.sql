
WITH targets(table_name) AS (
    VALUES ('products'::text), ('categories'::text)
),
relations AS (
    SELECT
        t.table_name,
        c.oid AS relation_oid,
        c.relkind,
        c.relrowsecurity,
        c.relforcerowsecurity
    FROM targets t
    LEFT JOIN pg_namespace n ON n.nspname = 'public'
    LEFT JOIN pg_class c
        ON c.relnamespace = n.oid
       AND c.relname = t.table_name
)
SELECT
    'SCHEMA AND RLS EXPORT' AS section,
    r.table_name,
    (r.relation_oid IS NOT NULL AND r.relkind IN ('r', 'p')) AS table_exists,
    CASE r.relkind
        WHEN 'r' THEN 'ordinary table'
        WHEN 'p' THEN 'partitioned table'
        WHEN 'v' THEN 'view, not a table'
        WHEN 'm' THEN 'materialized view, not a table'
        WHEN 'f' THEN 'foreign table'
        ELSE CASE
            WHEN r.relation_oid IS NULL THEN 'not found'
            ELSE r.relkind::text
        END
    END AS relation_kind,
    r.relrowsecurity AS rls_enabled,
    r.relforcerowsecurity AS rls_forced,
    COALESCE((
        SELECT jsonb_agg(
            jsonb_build_object(
                'position', a.attnum,
                'name', a.attname,
                'data_type', format_type(a.atttypid, a.atttypmod),
                'nullable', NOT a.attnotnull,
                'default', pg_get_expr(d.adbin, d.adrelid),
                'identity', CASE a.attidentity
                    WHEN 'a' THEN 'ALWAYS'
                    WHEN 'd' THEN 'BY DEFAULT'
                    ELSE NULL
                END,
                'generated_expression', CASE
                    WHEN a.attgenerated <> ''
                        THEN pg_get_expr(d.adbin, d.adrelid)
                    ELSE NULL
                END
            )
            ORDER BY a.attnum
        )
        FROM pg_attribute a
        LEFT JOIN pg_attrdef d
            ON d.adrelid = a.attrelid
           AND d.adnum = a.attnum
        WHERE a.attrelid = r.relation_oid
          AND a.attnum > 0
          AND NOT a.attisdropped
    ), '[]'::jsonb) AS columns,
    COALESCE((
        SELECT jsonb_agg(
            jsonb_build_object(
                'name', con.conname,
                'type', CASE con.contype
                    WHEN 'p' THEN 'PRIMARY KEY'
                    WHEN 'f' THEN 'FOREIGN KEY'
                    WHEN 'u' THEN 'UNIQUE'
                    WHEN 'c' THEN 'CHECK'
                    WHEN 'x' THEN 'EXCLUSION'
                    ELSE con.contype::text
                END,
                'definition', pg_get_constraintdef(con.oid, true),
                'referenced_relation', CASE
                    WHEN con.contype = 'f'
                        THEN con.confrelid::regclass::text
                    ELSE NULL
                END,
                'validated', con.convalidated,
                'deferrable', con.condeferrable,
                'initially_deferred', con.condeferred
            )
            ORDER BY con.conname
        )
        FROM pg_constraint con
        WHERE con.conrelid = r.relation_oid
    ), '[]'::jsonb) AS constraints,
    COALESCE((
        SELECT jsonb_agg(
            jsonb_build_object(
                'name', i.indexname,
                'definition', i.indexdef
            )
            ORDER BY i.indexname
        )
        FROM pg_indexes i
        WHERE i.schemaname = 'public'
          AND i.tablename = r.table_name
    ), '[]'::jsonb) AS indexes,
    COALESCE((
        SELECT jsonb_agg(
            jsonb_build_object(
                'name', p.policyname,
                'permissive', p.permissive,
                'roles', p.roles,
                'command', p.cmd,
                'using', p.qual,
                'with_check', p.with_check
            )
            ORDER BY p.policyname
        )
        FROM pg_policies p
        WHERE p.schemaname = 'public'
          AND p.tablename = r.table_name
    ), '[]'::jsonb) AS policies
FROM relations r
ORDER BY r.table_name;
