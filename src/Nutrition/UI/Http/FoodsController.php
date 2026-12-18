<?php

declare(strict_types=1);

namespace App\Nutrition\UI\Http;

use App\Nutrition\Application\ListFoods\ListFoods;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api')]
final class FoodsController
{
    #[Route('/foods', name: 'app_foods_list', methods: ['GET'])]
    public function list(ListFoods $listFoods): JsonResponse
    {
        return new JsonResponse($listFoods());
    }
}
