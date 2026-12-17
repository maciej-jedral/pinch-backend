<?php

declare(strict_types=1);

namespace App\Nutrition\UI\Http;

use App\Nutrition\Application\GetMeal\GetMeal;
use App\Nutrition\Application\GetMeal\MealNotFound;
use App\Nutrition\Application\ListMeals\ListMeals;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api')]
final class MealsController
{
    #[Route('/meals', name: 'app_meals_list', methods: ['GET'])]
    public function list(ListMeals $listMeals): JsonResponse
    {
        return new JsonResponse($listMeals());
    }

    #[Route('/meals/{id}', name: 'app_meals_get', methods: ['GET'])]
    public function get(string $id, GetMeal $getMeal): JsonResponse
    {
        try {
            return new JsonResponse($getMeal($id));
        } catch (MealNotFound) {
            return new JsonResponse(['error' => 'Meal not found'], Response::HTTP_NOT_FOUND);
        }
    }
}
