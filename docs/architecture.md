# Architecture

Four classes in `src/`, namespace `TacticMedia\AuroraDsqlDbal`. One class set serves DBAL 3.10 and later and DBAL 4.1 and later.

## Class map

| Class | Role |
| --- | --- |
| `DsqlMiddleware` | DBAL driver middleware. `wrap()` returns `DsqlDriver`. No configuration. |
| `DsqlDriver` | Returns `DsqlPlatform` for each connection. `connect()` refuses the `pgsql` driver and keeps server-side prepared statements off. Internal. |
| `DsqlPlatform` | Extends `PostgreSQL120Platform`. Changes the SQL for indexes, identity columns, sequences and foreign keys, and reports that savepoints are not supported. |
| `DsqlSchemaManager` | Extends `PostgreSQLSchemaManager`. Hides the `sys` schema, removes `INCLUDE` columns from indexes, and reads identity columns as autoincrement. |

[Limits](limits.md) lists each change and the reason for it.

## Differences between DBAL 3 and DBAL 4

DBAL 3 and DBAL 4 reach the platform and the schema manager through different methods. Four methods exist for DBAL 3 only:

| Method | Why DBAL 3 needs it |
| --- | --- |
| `DsqlDriver::createDatabasePlatformForVersion()` | DBAL 3 calls it instead of `getDatabasePlatform()` when it knows the server version. |
| `DsqlDriver::getSchemaManager()` | The default schema manager factory of DBAL 3 creates the schema manager through the driver, not through the platform. |
| `DsqlSchemaManager::listNamespaceNames()` | `introspectSchema()` of DBAL 3 reads the schema names through it. |
| The identity query in `DsqlSchemaManager::listTableColumns()` | DBAL 3 does not read an identity column as autoincrement. |

DBAL 4.4 and later read `introspectTables()`, `introspectTableByUnquotedName()` and `introspectTableByQuotedName()` through a second catalog reader, `PostgreSQLMetadataProvider`. The class is final, so the platform cannot replace it. `DsqlSchemaManager` implements the three methods without a call to the parent, so they also work on a DBAL version that does not have them.

## Rules for a change

- **One signature set for both majors.** Where the parameter types differ between DBAL 3 and DBAL 4, the override takes `mixed`. A method that only one major has gets no `#[\Override]` attribute.
- **Public methods only.** The overrides do not depend on protected or private methods of DBAL, which change between minor versions.
- **`DsqlSchemaManager` keeps its own connection property.** The parent's property is `_conn` in DBAL 3 and `connection` in DBAL 4.
- **Run the gates on both majors.** CI tests the lowest and the highest version of each major. See [Testing](testing.md#ci).

## Why `listTables()` reads each table separately

The parent reads all tables with four catalog queries, and its result cannot be corrected through public methods. `DsqlSchemaManager::listTables()` calls `introspectTable()` for each table instead, which reads through `listTableColumns()` and `listTableIndexes()`. The cost is six catalog queries for each table. The `sys` tables are never read, so their `oid` column needs no type mapping.

## Deprecated DBAL API in use

`PostgreSQL120Platform`, `listTableNames()`, `introspectTable()`, `listTableIndexes()` and the `Index` constructor are deprecated in the newest DBAL 4 releases. They are the only API that DBAL 3.10 and DBAL 4.1 share. DBAL 5 needs a new class set.

## The `INCLUDE` defect is a DBAL defect

DBAL reads the columns of an index from `pg_index.indkey` and does not use `pg_index.indnkeyatts`, so it reads `INCLUDE` columns as key columns. PostgreSQL shows the same defect for an index with `INCLUDE` columns. On Aurora DSQL it affects each table, because each primary key includes all other columns. See [the known issue](known-issues/dbal-index-include-columns.md) for the reproduction, the fix in DBAL, and what a fixed DBAL does to `DsqlSchemaManager`.
