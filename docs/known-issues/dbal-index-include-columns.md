# DBAL reads `INCLUDE` columns as key columns

`doctrine/dbal` reads the `INCLUDE` columns of a PostgreSQL index as key columns. The defect affects indexes, primary key constraints and unique constraints. `DsqlSchemaManager` corrects the result.

| Item | Value |
| --- | --- |
| Component | `doctrine/dbal`, PostgreSQL schema introspection |
| Reproduced on | DBAL 3.10.7, 4.6.0, 4.7.x-dev at `bfc9b56` and 5.0.x-dev at `acadba7`, with PostgreSQL 18.7 |
| Upstream report | Not filed |

## Cause

`pg_index.indkey` lists the key columns of an index, then its `INCLUDE` columns. `pg_index.indnkeyatts` is the number of key columns. See [`pg_index`](https://www.postgresql.org/docs/current/catalog-pg-index.html). DBAL reads all of `indkey` in these methods:

| DBAL | Methods |
| --- | --- |
| 3.10 | `PostgreSQLSchemaManager::_getPortableTableIndexesList()` |
| 4.6 and 4.7 | `PostgreSQLSchemaManager::selectIndexColumns()`, and in `PostgreSQLMetadataProvider`: `getIndexColumns()`, `getPrimaryKeyConstraintColumns()`, `getUniqueConstraintColumns()` |
| 5.0 | The three `PostgreSQLMetadataProvider` methods |

## Effect on Aurora DSQL

Aurora DSQL stores each primary key as `PRIMARY KEY (id) INCLUDE (all other columns)`. DBAL reads each primary key as a key of all columns, and the diff of an unchanged schema drops and adds each primary key.

## What this package does

`DsqlSchemaManager::listTableIndexes()` removes the last `indnatts - indnkeyatts` columns from each index that DBAL returns. [Limits](../limits.md#introspection) lists the methods that use the corrected result.

The correction depends on the defect. On a DBAL version that returns the key columns only, it removes key columns from an index that has more key columns than `INCLUDE` columns: `PRIMARY KEY (a, b) INCLUDE (c)` reads as `(a)`. `listTableIndexes()` must change when a DBAL release has the fix.

## Reproduction on PostgreSQL

The defect does not need Aurora DSQL. The following script needs `doctrine/dbal` 4.4 or later and a PostgreSQL server on `127.0.0.1:5432`:

```php
<?php

declare(strict_types=1);

use Doctrine\DBAL\DriverManager;

require __DIR__.'/vendor/autoload.php';

$connection = DriverManager::getConnection([
    'driver' => 'pdo_pgsql',
    'host' => '127.0.0.1',
    'port' => 5432,
    'user' => 'postgres',
    'password' => 'postgres',
    'dbname' => 'postgres',
]);

$connection->executeStatement('DROP TABLE IF EXISTS include_demo');
$connection->executeStatement('CREATE TABLE include_demo (id INT NOT NULL, email VARCHAR(255) NOT NULL, name VARCHAR(255) NOT NULL, CONSTRAINT include_demo_pkey PRIMARY KEY (id) INCLUDE (name))');
$connection->executeStatement('CREATE UNIQUE INDEX include_demo_email ON include_demo (email) INCLUDE (name)');

$table = $connection->createSchemaManager()->introspectTableByUnquotedName('include_demo');

foreach ($connection->getDatabasePlatform()->getCreateTableSQL($table) as $sql) {
    echo $sql, PHP_EOL;
}
```

DBAL 4.6.0 prints the `INCLUDE` column `name` as a key column of the primary key and of the unique index:

```sql
CREATE TABLE include_demo ("id" INT NOT NULL, "email" VARCHAR(255) NOT NULL, "name" VARCHAR(255) NOT NULL, PRIMARY KEY ("id", "name"))
CREATE UNIQUE INDEX "include_demo_email" ON include_demo ("email", "name")
```

## Fix in DBAL

The join condition `keys.ord <= i.indnkeyatts` in the four DBAL 4.6.0 queries gives the key columns only, and the diff of an unchanged table is empty. The following diff shows the change to each query:

```diff
-JOIN LATERAL unnest(i.indkey) WITH ORDINALITY AS keys(attnum, ord) ON TRUE
+JOIN LATERAL unnest(i.indkey) WITH ORDINALITY AS keys(attnum, ord) ON keys.ord <= i.indnkeyatts
```

`indnkeyatts` exists from PostgreSQL 11. DBAL 4 supports PostgreSQL 10, so the DBAL 4 queries need a condition on the server version.
