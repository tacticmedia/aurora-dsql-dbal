<?php

declare(strict_types=1);

namespace TacticMedia\AuroraDsqlDbal\Tests\E2E;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Pdo\Pgsql;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use TacticMedia\AuroraDsqlDbal\DsqlDriver;
use TacticMedia\AuroraDsqlDbal\DsqlMiddleware;
use TacticMedia\AuroraDsqlDbal\DsqlPlatform;
use TacticMedia\AuroraDsqlDbal\DsqlSchemaManager;
use TacticMedia\RdsAuth\RdsAuthMiddleware;
use TacticMedia\RdsAuth\RdsIamTokenProvider;
use TacticMedia\RdsAuth\RdsSecretPasswordProvider;

/**
 * Runs against a real Aurora DSQL cluster. tests/E2E/run-dsql.sh creates the cluster,
 * sets AURORA_DSQL_DBAL_E2E_ENDPOINT, runs this suite, and deletes the cluster.
 *
 * @internal
 */
#[CoversClass(DsqlDriver::class)]
#[CoversClass(DsqlPlatform::class)]
#[CoversClass(DsqlSchemaManager::class)]
final class DsqlDoctrineTest extends TestCase
{
    // The random parts descend, so only the timestamps give this order.
    private const array UUID_V7_IDS_IN_CREATION_ORDER = [
        '01a24fbb-3a80-7e91-bc5a-17f2b08d44e6',
        '01a24fbb-3a81-77d4-ab19-c0e47a5f6d31',
        '01a254e1-9680-702a-8f6e-3d9a1c7b5e24',
    ];

    private static Schema $schema;

    public static function setUpBeforeClass(): void
    {
        if (false === getenv('AURORA_DSQL_DBAL_E2E_ENDPOINT')) {
            self::markTestSkipped('Run tests/E2E/run-dsql.sh, which creates the cluster.');
        }

        self::$schema = new Schema();
        $parent = self::$schema->createTable('e2e_parent');
        $parent->addColumn('id', Types::BIGINT, ['autoincrement' => true]);
        $parent->addColumn('name', Types::STRING, ['length' => 100]);
        $parent->addColumn('note', Types::TEXT, ['notnull' => false]);
        $parent->setPrimaryKey(['id']);
        $parent->addUniqueIndex(['name'], 'e2e_parent_name_uniq');

        $child = self::$schema->createTable('e2e_child');
        $child->addColumn('id', Types::GUID);
        $child->addColumn('parent_id', Types::BIGINT);
        $child->addColumn('flag', Types::BOOLEAN, ['default' => false]);
        $child->setPrimaryKey(['id']);
        $child->addIndex(['parent_id'], 'e2e_child_parent_idx');
        $child->addIndex(['flag'], 'e2e_child_flag_idx', [], ['where' => 'flag']);
        $child->addForeignKeyConstraint('e2e_parent', ['parent_id'], ['id'], ['onDelete' => 'CASCADE'], 'e2e_child_fk');

        // Aurora DSQL stores this primary key with fewer INCLUDE columns than key columns.
        $pair = self::$schema->createTable('e2e_pair');
        $pair->addColumn('left_id', Types::BIGINT);
        $pair->addColumn('right_id', Types::BIGINT);
        $pair->addColumn('note', Types::TEXT, ['notnull' => false]);
        $pair->setPrimaryKey(['left_id', 'right_id']);

        $event = self::$schema->createTable('e2e_event');
        $event->addColumn('id', Types::GUID);
        $event->setPrimaryKey(['id']);

        self::$schema->createSequence('e2e_seq', 50);

        // Aurora DSQL accepts one DDL statement for each transaction.
        $connection = self::connect();
        foreach ([
            'DROP TABLE IF EXISTS e2e_child',
            'DROP TABLE IF EXISTS e2e_parent',
            'DROP TABLE IF EXISTS e2e_pair',
            'DROP TABLE IF EXISTS e2e_event',
            'DROP SEQUENCE IF EXISTS e2e_seq',
            ...self::$schema->toSql($connection->getDatabasePlatform()),
        ] as $sql) {
            $connection->executeStatement($sql);
        }
    }

    #[TestDox('Reads the schema that Schema::toSql() created with an empty diff')]
    public function testReadsCreatedSchemaWithEmptyDiff(): void
    {
        $connection = self::connect();
        $schemaManager = $connection->createSchemaManager();

        $diff = $schemaManager->createComparator()->compareSchemas($schemaManager->introspectSchema(), self::$schema);

        self::assertSame([], $connection->getDatabasePlatform()->getAlterSchemaSQL($diff));
    }

    #[TestDox('Keeps a row written in a transaction when a driver option switches server-side prepares on')]
    public function testKeepsRowWrittenInTransaction(): void
    {
        $disablePrepares = \PHP_VERSION_ID >= 80400 ? Pgsql::ATTR_DISABLE_PREPARES : \PDO::PGSQL_ATTR_DISABLE_PREPARES;

        $connection = self::connect([$disablePrepares => false]);
        $connection->beginTransaction();
        $connection->insert('e2e_parent', ['name' => 'kept']);

        $id = $connection->lastInsertId();
        $connection->commit();

        self::assertSame('kept', self::connect()->fetchOne('SELECT name FROM e2e_parent WHERE id = ?', [$id]));
    }

    #[TestDox('Returns rows with UUIDv7 primary keys in creation order when the key orders them')]
    public function testOrdersUuidV7PrimaryKeysByCreationTime(): void
    {
        $connection = self::connect();
        foreach (array_reverse(self::UUID_V7_IDS_IN_CREATION_ORDER) as $id) {
            $connection->insert('e2e_event', ['id' => $id]);
        }

        self::assertSame(self::UUID_V7_IDS_IN_CREATION_ORDER, $connection->fetchFirstColumn('SELECT id FROM e2e_event ORDER BY id'));
    }

    #[TestDox('Selects the DSQL platform when RdsAuthMiddleware is registered $_dataName')]
    #[DataProvider('middlewareOrders')]
    public function testWorksWithRdsAuthMiddlewareInBothOrders(bool $dsqlMiddlewareFirst): void
    {
        $connection = self::connect([], $dsqlMiddlewareFirst);

        self::assertInstanceOf(DsqlPlatform::class, $connection->getDatabasePlatform());
        self::assertSame('admin', $connection->fetchOne('SELECT current_user'));
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function middlewareOrders(): iterable
    {
        yield 'after DsqlMiddleware' => [true];
        yield 'before DsqlMiddleware' => [false];
    }

    /**
     * @param array<int, mixed> $driverOptions
     */
    private static function connect(array $driverOptions = [], bool $dsqlMiddlewareFirst = true): Connection
    {
        $region = self::env('AWS_REGION');

        /** @var list<Middleware> $middlewares */
        $middlewares = [
            new DsqlMiddleware(),
            new RdsAuthMiddleware(new RdsIamTokenProvider($region), new RdsSecretPasswordProvider($region), 'admin', null),
        ];

        $configuration = new Configuration();
        $configuration->setMiddlewares($dsqlMiddlewareFirst ? $middlewares : array_reverse($middlewares));

        return DriverManager::getConnection([
            'driver' => 'pdo_pgsql',
            'host' => self::env('AURORA_DSQL_DBAL_E2E_ENDPOINT'),
            'dbname' => 'postgres',
            'driverOptions' => $driverOptions,
        ], $configuration);
    }

    private static function env(string $name): string
    {
        $value = getenv($name);
        if (false === $value || '' === $value) {
            throw new \RuntimeException(sprintf('Set %s.', $name));
        }

        return $value;
    }
}
