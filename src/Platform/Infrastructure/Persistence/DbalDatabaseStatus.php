<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Persistence;

use App\Platform\Application\DatabaseStatus;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DBALException;

final readonly class DbalDatabaseStatus implements DatabaseStatus
{
    public function __construct(
        private Connection $connection,
    ) {}

    public function isReachable(): bool
    {
        try {
            return 1 === (int) $this->connection->fetchOne('SELECT 1');
        } catch (DBALException) {
            return false;
        }
    }
}
