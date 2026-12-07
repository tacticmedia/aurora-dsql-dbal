<?php

declare(strict_types=1);

namespace TacticMedia\AuroraDsqlDbal\Tests\Integration;

use Pdo\Pgsql;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\TestDox;
use TacticMedia\AuroraDsqlDbal\DsqlDriver;

/**
 * @internal
 */
#[CoversClass(DsqlDriver::class)]
final class DsqlDriverTest extends IntegrationTestCase
{
    #[TestDox('Keeps server-side prepared statements off when a driver option switches them on')]
    public function testKeepsServerSidePreparesOff(): void
    {
        $disablePrepares = \PHP_VERSION_ID >= 80400 ? Pgsql::ATTR_DISABLE_PREPARES : \PDO::PGSQL_ATTR_DISABLE_PREPARES;

        $pdo = self::connect('pdo_pgsql', [$disablePrepares => false])->getNativeConnection();

        self::assertInstanceOf(\PDO::class, $pdo);
        self::assertTrue($pdo->getAttribute($disablePrepares));
    }

    #[TestDox('Refuses the pgsql driver, which loses writes inside a transaction on Aurora DSQL')]
    #[RequiresPhpExtension('pgsql')]
    public function testRefusesPgsqlDriver(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Use the pdo_pgsql driver');

        self::connect('pgsql')->getNativeConnection();
    }
}
