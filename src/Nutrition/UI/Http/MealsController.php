<?php

declare(strict_types=1);

namespace App\Nutrition\UI\Http;

use App\Nutrition\Application\AddMeal\AddMeal;
use App\Nutrition\Application\AddMeal\InvalidMeal;
use App\Nutrition\Application\AddMeal\NewIngredient;
use App\Nutrition\Application\AddMeal\NewMeal;
use App\Nutrition\Application\Adding\AddingLimitReached;
use App\Nutrition\Application\Adding\Caller;
use App\Nutrition\Application\GetMeal\GetMeal;
use App\Nutrition\Application\GetMeal\MealNotFound;
use App\Nutrition\Application\ListMeals\ListMeals;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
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

    /** `{ name, servings, ingredients: [{ foodId, amount, measureId }], steps }` → `201 { id }`. */
    #[Route('/meals', name: 'app_meals_add', methods: ['POST'])]
    public function add(Request $request, AddMeal $addMeal): JsonResponse
    {
        $meal = self::newMeal(json_decode($request->getContent(), true));
        if (null === $meal) {
            return self::error('Send a meal as { name, servings, ingredients: [{ foodId, amount, measureId }], steps }.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            return new JsonResponse(['id' => $addMeal($meal, new Caller($request->getClientIp() ?? 'unknown'))], Response::HTTP_CREATED);
        } catch (InvalidMeal $e) {
            return self::error($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (AddingLimitReached) {
            return self::error('You have added enough meals for today. Try again tomorrow.', Response::HTTP_TOO_MANY_REQUESTS);
        }
    }

    /** The request body as a NewMeal; null when a field is missing or of the wrong type. */
    private static function newMeal(mixed $body): ?NewMeal
    {
        if (!\is_array($body)) {
            return null;
        }
        $name = $body['name'] ?? null;
        $servings = $body['servings'] ?? null;
        $ingredients = $body['ingredients'] ?? null;
        $steps = $body['steps'] ?? null;
        if (!\is_string($name) || !\is_int($servings) || !\is_array($ingredients) || !array_is_list($ingredients)
            || !\is_array($steps) || !array_is_list($steps) || array_filter($steps, 'is_string') !== $steps) {
            return null;
        }

        $list = [];
        foreach ($ingredients as $ingredient) {
            $foodId = \is_array($ingredient) ? ($ingredient['foodId'] ?? null) : null;
            $amount = \is_array($ingredient) ? ($ingredient['amount'] ?? null) : null;
            $measureId = \is_array($ingredient) ? ($ingredient['measureId'] ?? null) : null;
            if (!\is_string($foodId) || (!\is_int($amount) && !\is_float($amount)) || (null !== $measureId && !\is_string($measureId))) {
                return null;
            }
            $list[] = new NewIngredient($foodId, (float) $amount, $measureId);
        }

        return new NewMeal($name, $servings, $list, $steps);
    }

    private static function error(string $message, int $status): JsonResponse
    {
        return new JsonResponse(['error' => $message], $status);
    }
}
