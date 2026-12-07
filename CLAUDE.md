# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

A Doctrine DBAL driver middleware (DBAL ^3.10 or ^4.1, PHP >= 8.3, namespace `TacticMedia\AuroraDsqlDbal`) that gives a connection a platform and a schema manager for Amazon Aurora DSQL. It does not log in: `tacticmedia/rds-auth-middleware`, a separate repository, signs the IAM token. Symfony users register `DsqlMiddleware` as a service; no bundle exists.

## Commands

```bash
composer test                 # unit suite (default PHPUnit suite)
composer test:integration     # integration suite; first run: docker compose up -d --wait postgres
composer test:e2e             # e2e suite: creates, tests, and deletes an Aurora DSQL cluster; needs AWS credentials and AWS_REGION
composer stan                 # PHPStan level 8 over src and tests
composer cs                   # php-cs-fixer fix
composer rector               # rector
composer qa                   # rector, cs, stan, test in sequence
```

Single test: `vendor/bin/phpunit tests/DsqlPlatformTest.php` or `vendor/bin/phpunit --filter testName`.

## Documentation

Read the relevant file in `docs/` before working in its area; do not load all of them.

- `docs/architecture.md` - class map, the methods that exist for one DBAL major only, rules for a change
- `docs/limits.md` - what the platform changes, what Aurora DSQL cannot do
- `docs/testing.md` - suites, Docker service, e2e suite and its IAM role, CI matrix
- `docs/getting-started.md` - installation, wiring for plain DBAL and Symfony, ORM and Doctrine Migrations settings
- `docs/known-issues/dbal-index-include-columns.md` - the `INCLUDE` defect of DBAL: cause, reproduction, fix in DBAL, what a fixed DBAL does to `DsqlSchemaManager::listTableIndexes()`

## Constraints

- One class set serves both DBAL majors. Code must work against the lowest and the highest version that composer.json allows for DBAL ^3.10 and ^4.1: run unit, PHPStan and integration on both majors before a change is complete.
- Override public DBAL methods only. Where a parameter type differs between the majors, use `mixed`. Do not add `#[\Override]` to a method that only one major has.
- The methods in `DsqlSchemaManager` that DBAL 4.4 added (`introspectTables()`, `introspectTableByUnquotedName()`, `introspectTableByQuotedName()`) must not call the parent: older DBAL versions do not have them.
- `#[\SensitiveParameter]` is not inherited: repeat it on every method that receives `$params`.
- Only the e2e suite (`tests/E2E`) needs AWS access; keep the unit and integration suites free of it.
- A claim about Aurora DSQL behaviour in `docs/` or in a comment needs a run against a real cluster.
- `docs/` is indexed by Context7 (see `context7.json`): keep every code block preceded by prose that describes it, and keep examples runnable.
