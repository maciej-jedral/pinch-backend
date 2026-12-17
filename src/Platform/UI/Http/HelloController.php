<?php

declare(strict_types=1);

namespace App\Platform\UI\Http;

use App\Platform\Application\DatabaseStatus;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api')]
final class HelloController
{
    public function __construct(
        private readonly DatabaseStatus $databaseStatus,
    ) {}

    #[Route('/hello', name: 'app_hello', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        return new JsonResponse([
            'message' => 'Hello from Symfony',
            'database' => $this->databaseStatus->isReachable() ? 'connected' : 'unreachable',
        ]);
    }
}
