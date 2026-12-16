<?php

declare(strict_types=1);

namespace App\Tests\Platform\Infrastructure\Persistence;

use App\Platform\Infrastructure\Persistence\DbalDatabaseStatus;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalDatabaseStatusTest extends KernelTestCase
{
    public function testReachableWhenTheDatabaseAnswers(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        self::assertTrue((new DbalDatabaseStatus($connection))->isReachable());
    }

    public function testUnreachableWhenTheConnectionFails(): void
    {
        // Nothing listens on port 1, so connecting fails immediately.
        $connection = DriverManager::getConnection([
            'driver' => 'pdo_pgsql',
            'host' => '127.0.0.1',
            'port' => 1,
            'user' => 'nobody',
            'dbname' => 'nothing',
        ]);

        self::assertFalse((new DbalDatabaseStatus($connection))->isReachable());
    }
}
