# Public schema export

Live metadata was obtained from the Supabase SQL editor using read-only
`pg_catalog`, `information_schema`, `pg_indexes`, `pg_policies`, and
`pg_sequences` queries. The exported files contain table and column
definitions, constraints, indexes, RLS policies, grants, sequences, types,
and public function definitions. They contain no table-row exports.

`export-public-schema.ps1` creates `public-schema.sql` with `pg_dump
--schema-only --schema=public`. It does not export table rows, does not execute
SQL against the database, and does not change database objects. Grants and
RLS definitions are retained; object ownership is omitted.

The script requires `pg_dump`, `PGHOST`, `PGDATABASE`, `PGUSER`, and
`PGSSLMODE` set to `require`, `verify-ca`, or `verify-full`. Configure database
authentication outside this repository with `PGPASSFILE` or the standard
PostgreSQL `pgpass.conf` file. Do not store credentials in the project, the
export, or this script.

The output is first written to a temporary file, rejected if a table-data
`COPY` section or common credential pattern is detected, and moved into place
only after those checks pass. The pattern scan is a safety check, not a
substitute for reviewing function definitions before sharing the export.

No schema export has been obtained yet: `pg_dump` is not available in the
current environment and no PostgreSQL connection configuration is present.
