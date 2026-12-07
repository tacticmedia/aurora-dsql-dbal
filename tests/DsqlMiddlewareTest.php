<?php

declare(strict_types=1);

namespace TacticMedia\AuroraDsqlDbal\Tests;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\DefaultSchemaManagerFactory;
use Doctrine\DBAL\Schema\SchemaManagerFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use TacticMedia\AuroraDsqlDbal\DsqlDriver;
use TacticMedia\AuroraDsqlDbal\DsqlMiddleware;
use TacticMedia\AuroraDsqlDbal\DsqlPlatform;
use TacticMedia\AuroraDsqlDbal\DsqlSchemaManager;

/**
 * @internal
 */
#[CoversClass(DsqlMiddleware::class)]
#[CoversClass(DsqlDriver::class)]
final class DsqlMiddlewareTest extends TestCase
{
    #[TestDox('Gives a connection the DSQL platform and schema manager with $_dataName')]
    #[DataProvider('schemaManagerFactories')]
    public function testGivesConnectionDsqlPlatformAndSchemaManager(?SchemaManagerFactory $schemaManagerFactory): void
    {
        $configuration = new Configuration();
        $configuration->setMiddlewares([new DsqlMiddleware()]);
        if ($schemaManagerFactory instanceof SchemaManagerFactory) {
            $configuration->setSchemaManagerFactory($schemaManagerFactory);
        }

        // With serverVersion, DBAL selects the platform without a connection.
        $connection = DriverManager::getConnection(['driver' => 'pdo_pgsql', 'host' => 'unused.invalid', 'serverVersion' => '16'], $configuration);

        self::assertInstanceOf(DsqlPlatform::class, $connection->getDatabasePlatform());
        self::assertInstanceOf(DsqlSchemaManager::class, $connection->createSchemaManager());
    }

    /**
     * @return iterable<string, array{?SchemaManagerFactory}>
     */
    public static function schemaManagerFactories(): iterable
    {
        yield 'the schema manager factory that the installed DBAL uses by default' => [null];
        yield 'DefaultSchemaManagerFactory' => [new DefaultSchemaManagerFactory()];
    }
}
