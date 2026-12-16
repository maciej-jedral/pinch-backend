<?php

declare(strict_types=1);

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Liveness probe: proves the app answers HTTP, nothing more. Deliberately
 * touches no database or other backing service, so it stays cheap and is
 * safe to poll at any interval.
 */
#[Route('/api')]
final class HealthController
{
    public function __construct(
        private readonly Connection $connection,
    ) {}

    #[Route('/health', name: 'app_health', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        $this->connection->fetchOne('SELECT 1');

        return new JsonResponse(['status' => 'ok']);
    }
}
