<?php

declare(strict_types=1);

namespace TacticMedia\AuroraDsqlDbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Pdo\Pgsql;

/**
 * @internal
 */
final class DsqlDriver extends AbstractDriverMiddleware
{
    /**
     * Aurora DSQL refuses DEALLOCATE. Inside a transaction the refusal rolls the transaction back, and commit() still reports success.
     */
    public function connect(#[\SensitiveParameter] array $params): DriverConnection
    {
        $connection = parent::connect($params);
        $nativeConnection = $connection->getNativeConnection();
        if (!$nativeConnection instanceof \PDO) {
            throw new \LogicException('Use the pdo_pgsql driver for Aurora DSQL. The pgsql driver frees each prepared statement with DEALLOCATE, which Aurora DSQL refuses: a transaction then rolls back while commit() reports success.');
        }

        // PDO frees a server-side prepared statement with DEALLOCATE unless PHP is 8.4 or later and libpq is 17 or later.
        $nativeConnection->setAttribute(\PHP_VERSION_ID >= 80400 ? Pgsql::ATTR_DISABLE_PREPARES : \PDO::PGSQL_ATTR_DISABLE_PREPARES, true);

        return $connection;
    }

    public function getDatabasePlatform(mixed $versionProvider = null): AbstractPlatform
    {
        return new DsqlPlatform();
    }

    // DBAL 3 calls this method instead of getDatabasePlatform() when it knows the server version.
    public function createDatabasePlatformForVersion(mixed $version): AbstractPlatform
    {
        return new DsqlPlatform();
    }

    /**
     * DBAL 3 creates the schema manager through the driver unless a schema manager factory is configured.
     *
     * @return AbstractSchemaManager<AbstractPlatform>
     */
    public function getSchemaManager(Connection $conn, AbstractPlatform $platform): AbstractSchemaManager
    {
        return $platform->createSchemaManager($conn);
    }
}
