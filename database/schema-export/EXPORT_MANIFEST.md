# KRAHILA public-schema export manifest

## Export source

The schema metadata was obtained through the Supabase SQL Editor for project
`wjcughxfejrlaxelqoqh` using read-only metadata queries. No table row data was
selected or exported. No migration, DDL, permission change, RLS change, or
database write was executed.

## Export files

- `public_objects.csv` - public relations, views, materialized views, foreign
  tables, and sequences with RLS status.
- `public_columns.csv` - public table columns and default/identity/generated
  definitions from the initial metadata export.
- `public_relevant_columns.csv` - complete columns for the relevant catalog,
  operational, customer, shipping, and profile tables.
- `public_relevant_columns_part2.csv` - remaining relevant columns for
  returns, suppliers, and shipping objects.
- `public_constraints.csv` - primary, foreign, unique, and check constraints.
- `public_indexes.csv` - public index definitions.
- `public_rls_policies.csv` - existing RLS policies and role expressions.
- `public_table_grants.csv` - public table role grants.
- `public_relevant_table_grants.csv` - role grants for the relevant operational
  tables.
- `public_function_grants.csv` - public function/routine grants.
- `public_functions.csv` - public function and trigger-function definitions.
- `public_types.csv` - public custom/composite/domain/enum type metadata.
- `public_sequences.csv` - public sequence configuration metadata.
- `20261212_krahila_staff_operations_rls.sql` - executed staff RLS/grant migration.
- `20261212_customer_order_rpc.sql` - executed customer-order RPC migration.

## Security verification

The export files contain metadata only. The SQL editor queries selected
from PostgreSQL catalogs and `information_schema` rather than application
table rows. The review scan found no API keys, passwords, access tokens,
refresh tokens, database URLs with embedded passwords, or service-role key
values in the exports. The literal role name `service_role` appears only as
an ordinary database grant grantee where returned by PostgreSQL metadata.
