<?php

declare(strict_types=1);

namespace TacticMedia\AuroraDsqlDbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PostgreSQLSchemaManager;
use Doctrine\DBAL\Schema\Table;

/**
 * Corrects what the parent reads from an Aurora DSQL catalog:
 * the sys schema, the INCLUDE columns of each index, and identity columns on DBAL 3.
 */
final class DsqlSchemaManager extends PostgreSQLSchemaManager
{
    // The parent keeps the connection in a property whose name differs between DBAL 3 and 4.
    public function __construct(private readonly Connection $catalog, PostgreSQLPlatform $platform)
    {
        parent::__construct($catalog, $platform);
    }

    public function listSchemaNames(): array
    {
        return array_values(array_diff(parent::listSchemaNames(), ['sys']));
    }

    /**
     * DBAL 3 introspectSchema() reads the schema names through this method. DBAL 4 does not have it.
     *
     * @return list<string>
     */
    public function listNamespaceNames(): array
    {
        return $this->listSchemaNames();
    }

    /**
     * @return list<string>
     */
    public function listTableNames(): array
    {
        return array_values(array_filter(parent::listTableNames(), static fn (string $name): bool => !str_starts_with($name, 'sys.')));
    }

    // shortcut: six catalog queries for each table, because the parent's bulk reader cannot be corrected through public methods; read in bulk when introspection time matters.
    public function listTables(): array
    {
        return array_map($this->introspectTable(...), $this->listTableNames());
    }

    // DBAL 4.4 and later read the three methods below through a second catalog reader with the same defects.
    // Doctrine Migrations calls them when they exist.

    /**
     * @return list<Table>
     */
    public function introspectTables(): array
    {
        return $this->listTables();
    }

    public function introspectTableByUnquotedName(string $tableName, ?string $schemaName = null): Table
    {
        return $this->introspectTableByQuotedName(strtolower($tableName), null === $schemaName ? null : strtolower($schemaName));
    }

    public function introspectTableByQuotedName(string $tableName, ?string $schemaName = null): Table
    {
        return $this->introspectTable(null === $schemaName ? $tableName : $schemaName.'.'.$tableName);
    }

    // The parent can read the INCLUDE columns of an index as key columns. They follow the key columns.
    // The parent does not read a key column that is an expression.
    public function listTableIndexes(mixed $table): array
    {
        $indexes = parent::listTableIndexes($table);
        $keyColumnCounts = $this->catalog->fetchAllKeyValue(
            <<<'SQL'
                SELECT c.relname, (SELECT count(*) FROM unnest(i.indkey) WITH ORDINALITY AS keys(attnum, ordinal) WHERE keys.ordinal <= i.indnkeyatts AND keys.attnum <> 0)
                FROM pg_index i JOIN pg_class c ON c.oid = i.indexrelid
                WHERE i.indrelid = to_regclass(?) AND i.indnatts > i.indnkeyatts
                SQL,
            [$this->regclass($table)],
        );

        foreach ($indexes as $key => $index) {
            $keyColumnCount = $keyColumnCounts[$index->getName()] ?? null;
            if (null === $keyColumnCount) {
                continue;
            }

            $columns = $index->getColumns();
            $keyColumns = array_slice($columns, 0, (int) $keyColumnCount);
            if ($keyColumns === $columns) {
                continue;
            }

            // The parent does not return an index of expressions only when the index has no INCLUDE columns.
            if ([] === $keyColumns) {
                unset($indexes[$key]);

                continue;
            }

            $indexes[$key] = new Index($index->getName(), $keyColumns, $index->isUnique(), $index->isPrimary(), $index->getFlags(), $index->getOptions());
        }

        return $indexes;
    }

    // DBAL 3 does not read an identity column as autoincrement. $database exists for the DBAL 3 signature.
    public function listTableColumns(mixed $table, mixed $database = null): array
    {
        $columns = parent::listTableColumns($table);
        $identityColumns = $this->catalog->fetchFirstColumn(
            "SELECT attname FROM pg_attribute WHERE attrelid = to_regclass(?) AND attidentity <> '' AND NOT attisdropped",
            [$this->regclass($table)],
        );

        foreach ($columns as $column) {
            if (in_array($column->getName(), $identityColumns, true)) {
                $column->setAutoincrement(true);
            }
        }

        return $columns;
    }

    // DBAL matches each name part case-sensitively with the quotes removed.
    private function regclass(string $table): string
    {
        return implode('.', array_map(static fn (string $part): string => '"'.trim($part, '"').'"', explode('.', $table)));
    }
}
