# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.0.1] - 2026-12-07

### Added

- Composer suggests [`tacticmedia/rds-auth-middleware`](https://github.com/tacticmedia/rds-auth-middleware), which signs the IAM authentication token that Aurora DSQL needs for each connection.

## [1.0.0] - 2026-12-07

### Added

- `DsqlMiddleware`, a Doctrine DBAL driver middleware that gives a connection the Aurora DSQL platform and schema manager. It works on DBAL `^3.10` and `^4.1`.
- `DsqlPlatform`: `CREATE INDEX ASYNC`, `bigint` identity columns with `CACHE 1`, `CACHE 1` for a sequence without a cache size, foreign keys added `NOT VALID`, and no savepoints. An `integer` or `smallint` autoincrement column throws a `LogicException`.
- `DsqlSchemaManager`: hides the `sys` schema, removes `INCLUDE` columns from the columns of an index, and reads identity columns as autoincrement on DBAL 3. The schema diff of an unchanged database is empty.
- A guard against lost writes. Aurora DSQL refuses `DEALLOCATE`, and a transaction then rolls back while `commit()` reports success. The driver refuses the `pgsql` driver and keeps server-side prepared statements off.
- An end-to-end suite that runs against a real Aurora DSQL cluster. `composer test:e2e` creates the cluster, runs the suite, and deletes the cluster. [docs/testing.md](docs/testing.md#end-to-end-suite) lists the minimum IAM policy.
