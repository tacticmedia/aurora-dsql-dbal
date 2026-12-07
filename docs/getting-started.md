# Getting started

## Requirements

- PHP 8.3 or later
- `doctrine/dbal` `^3.10` or `^4.1`
- The `pdo_pgsql` driver. The middleware refuses the `pgsql` driver, see [Limits](limits.md#driver).

## Installation

Install the package with Composer:

```bash
composer require tacticmedia/aurora-dsql-dbal
```

## Plain DBAL

Register `DsqlMiddleware` on each connection to Aurora DSQL, and on no other connection: it changes the SQL that DBAL writes. The following example reads the endpoint and an authentication token from the environment:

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

## IAM authentication

Aurora DSQL accepts only IAM authentication tokens. [`tacticmedia/rds-auth-middleware`](https://github.com/tacticmedia/rds-auth-middleware) signs a token for each connection. The two middlewares work in either order. The following example logs in as `admin`:

```php
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\DriverManager;
use TacticMedia\AuroraDsqlDbal\DsqlMiddleware;
use TacticMedia\RdsAuth\RdsAuthMiddleware;
use TacticMedia\RdsAuth\RdsIamTokenProvider;
use TacticMedia\RdsAuth\RdsSecretPasswordProvider;

$region = 'ap-southeast-2';

$configuration = new Configuration();
$configuration->setMiddlewares([
    new DsqlMiddleware(),
    new RdsAuthMiddleware(new RdsIamTokenProvider($region), new RdsSecretPasswordProvider($region), 'admin', null),
]);

$connection = DriverManager::getConnection([
    'driver' => 'pdo_pgsql',
    'host' => getenv('DSQL_ENDPOINT'),
    'dbname' => 'postgres',
], $configuration);
```

## Symfony

No bundle is necessary. DoctrineBundle applies each service with the `doctrine.middleware` tag to the DBAL connections. Always write the tag: a `when@` block does not inherit the `_defaults` of the file, so a service without the tag is not applied there and Doctrine then uses the PostgreSQL platform without an error.

When Aurora DSQL is the only connection, register the service with the tag:

```yaml
# config/services.yaml
services:
    TacticMedia\AuroraDsqlDbal\DsqlMiddleware:
        tags: [doctrine.middleware]
```

When the application has more connections, name each Aurora DSQL connection in the `connection` attribute of a tag. The attribute name is singular. The following example applies the middleware to the connection `dsql` only:

```yaml
# config/services.yaml
services:
    TacticMedia\AuroraDsqlDbal\DsqlMiddleware:
        tags:
            - { name: doctrine.middleware, connection: dsql }
```

When only one environment connects to Aurora DSQL, register the service for that environment:

```yaml
# config/services.yaml
when@prod:
    services:
        TacticMedia\AuroraDsqlDbal\DsqlMiddleware:
            tags: [doctrine.middleware]
```

The service container fixes the tags when it compiles. One compiled container cannot use Aurora DSQL in one deployment and PostgreSQL in another.

To check the wiring, read the platform class of the connection. It must be `TacticMedia\AuroraDsqlDbal\DsqlPlatform`:

```php
use Doctrine\DBAL\Connection;

/** @var Connection $connection */
echo $connection->getDatabasePlatform()::class;
```

## Doctrine ORM

Aurora DSQL supports identity columns of type `bigint` only, and the platform refuses an `integer` or `smallint` autoincrement column. Declare a generated identifier as `bigint`, or use a UUID. A UUIDv7 that the application generates works as a key: see [Limits](limits.md#identifiers-and-sequences). DBAL 3 returns a `bigint` value as a string, and DBAL 4 as an integer when it fits. The following entity uses a `bigint` identifier:

```php
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Product
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::BIGINT)]
    public int|string|null $id = null;
}
```

On DBAL 4 do not open a transaction around `flush()`, and do not use `EntityManager::wrapInTransaction()`: `flush()` opens its own transaction, the second one needs a savepoint, and Aurora DSQL has no savepoints. See [Limits](limits.md#transactions).

## Doctrine Migrations

Aurora DSQL accepts one DDL statement for each transaction, and no DDL statement together with a data change. Switch the transaction around each migration off. The following setting makes each new migration class non-transactional:

```yaml
# config/packages/doctrine_migrations.yaml
doctrine_migrations:
    transactional: false
```

An existing migration class needs the method itself:

```php
public function isTransactional(): bool
{
    return false;
}
```

A generated migration that changes a column type, changes `NOT NULL`, or adds a primary key contains SQL that Aurora DSQL refuses. See [Limits](limits.md#statements-that-aurora-dsql-refuses).
