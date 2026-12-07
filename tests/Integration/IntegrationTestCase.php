<?php

declare(strict_types=1);

namespace TacticMedia\AuroraDsqlDbal\Tests\Integration;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use TacticMedia\AuroraDsqlDbal\DsqlMiddleware;

/**
 * Connects to the postgres service of compose.yaml through DsqlMiddleware.
 */
abstract class IntegrationTestCase extends TestCase
{
    /**
     * @param 'pdo_pgsql'|'pgsql' $driver
     * @param array<int, mixed>   $driverOptions
     */
    protected static function connect(string $driver = 'pdo_pgsql', array $driverOptions = []): Connection
    {
        $configuration = new Configuration();
        $configuration->setMiddlewares([new DsqlMiddleware()]);

        return DriverManager::getConnection([
            'driver' => $driver,
            'host' => '127.0.0.1',
            'port' => 55442,
            'user' => 'admin',
            'password' => 'admin',
            'dbname' => 'app',
            'driverOptions' => $driverOptions,
        ], $configuration);
    }
}
