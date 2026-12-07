# Doctrine DBAL platform for Aurora DSQL

[![Packagist](https://img.shields.io/packagist/v/tacticmedia/aurora-dsql-dbal)](https://packagist.org/packages/tacticmedia/aurora-dsql-dbal)
[![PHP](https://img.shields.io/packagist/dependency-v/tacticmedia/aurora-dsql-dbal/php)](https://packagist.org/packages/tacticmedia/aurora-dsql-dbal)
[![License](https://img.shields.io/packagist/l/tacticmedia/aurora-dsql-dbal)](LICENSE)

A Doctrine DBAL driver middleware that makes Doctrine DBAL, the ORM, and Doctrine Migrations work on [Amazon Aurora DSQL](https://docs.aws.amazon.com/aurora-dsql/latest/userguide/).

Aurora DSQL speaks the PostgreSQL protocol, but it refuses part of the SQL that DBAL writes for PostgreSQL, and its catalog reads differently. The middleware gives a connection its own platform and schema manager:

- Schema SQL that Aurora DSQL accepts: `CREATE INDEX ASYNC`, `bigint` identity columns, sequences with a `CACHE` size, foreign keys added `NOT VALID`.
- Schema introspection that gives an empty diff when nothing changed.
- A clear error where Aurora DSQL cannot do what Doctrine asks.
- A guard against a silent loss of writes: Aurora DSQL refuses `DEALLOCATE`, and a transaction then rolls back while `commit()` reports success.

The package does not log in. For IAM authentication, add [`tacticmedia/rds-auth-middleware`](https://github.com/tacticmedia/rds-auth-middleware).

Read the [limits](docs/limits.md) before you move an application: Aurora DSQL has no savepoints, builds indexes in the background, and refuses several `ALTER TABLE` statements.

## Requirements

- PHP 8.3 or later
- `doctrine/dbal` `^3.10` or `^4.1`
- The `pdo_pgsql` driver

## Installation

```bash
composer require tacticmedia/aurora-dsql-dbal
```

## Quick start

Register `DsqlMiddleware` on the connection to Aurora DSQL only. The following example reads the endpoint and an authentication token from the environment:

```php
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\DriverManager;
use TacticMedia\AuroraDsqlDbal\DsqlMiddleware;

$configuration = new Configuration();
$configuration->setMiddlewares([new DsqlMiddleware()]);

$connection = DriverManager::getConnection([
    'driver' => 'pdo_pgsql',
    'host' => getenv('DSQL_ENDPOINT'),
    'dbname' => 'postgres',
    'user' => 'admin',
    'password' => getenv('DSQL_TOKEN'),
    'sslmode' => 'require',
], $configuration);
```

A Symfony application registers the class as a service with the `doctrine.middleware` tag. No bundle is necessary. See [Getting started](docs/getting-started.md#symfony).

## Documentation

- [Getting started](docs/getting-started.md) - wiring for plain DBAL and Symfony, IAM authentication, ORM and Doctrine Migrations settings
- [Limits](docs/limits.md) - what the platform changes and what Aurora DSQL cannot do
- [Architecture](docs/architecture.md) - class map, differences between DBAL 3 and DBAL 4
- [Testing](docs/testing.md) - suites, end-to-end suite and its IAM role, CI
- [Known issue: DBAL reads `INCLUDE` columns as key columns](docs/known-issues/dbal-index-include-columns.md) - cause, reproduction on PostgreSQL, fix in DBAL
