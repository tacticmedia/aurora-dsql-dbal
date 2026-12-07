# Documentation

Doctrine DBAL platform and schema manager for Amazon Aurora DSQL.

- [Getting started](getting-started.md) - requirements, installation, wiring, ORM and Doctrine Migrations settings
- [Limits](limits.md) - what the platform changes, what Aurora DSQL cannot do
- [Architecture](architecture.md) - class map, differences between DBAL 3 and DBAL 4, design decisions
- [Testing](testing.md) - suites, Docker service, end-to-end suite, CI
- [Known issue: DBAL reads `INCLUDE` columns as key columns](known-issues/dbal-index-include-columns.md) - cause, reproduction on PostgreSQL, fix in DBAL
