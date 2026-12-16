<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api')]
final class GreetController
{
    #[Route('/greet', name: 'app_greet', methods: ['GET'])]
    public function __invoke(Request $request): JsonResponse
    {
        $name = trim((string) $request->query->get('name', ''));

        if ('' === $name) {
            return new JsonResponse(['error' => 'name is required'], 400);
        }

        return new JsonResponse(['message' => sprintf('Hello, %s!', $name)]);
    }
}
