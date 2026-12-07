<?php

declare(strict_types=1);

namespace TacticMedia\AuroraDsqlDbal;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware;

final class DsqlMiddleware implements Middleware
{
    public function wrap(Driver $driver): Driver
    {
        return new DsqlDriver($driver);
    }
}
