<?php

declare(strict_types=1);

namespace App\Nutrition\UI\Http;

use App\Nutrition\Application\AddFood\AddFood;
use App\Nutrition\Application\AddFood\EstimateRejected;
use App\Nutrition\Application\AddFood\EstimatorBusy;
use App\Nutrition\Application\AddFood\EstimatorUnavailable;
use App\Nutrition\Application\AddFood\InvalidFoodName;
use App\Nutrition\Application\AddFood\NotAFood;
use App\Nutrition\Application\Adding\AddingLimitReached;
use App\Nutrition\Application\Adding\Caller;
use App\Nutrition\Application\ListFoods\ListFoods;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** The Food catalog: list it, or add a Food by name with nutrition estimated by the chef. */
#[Route('/api')]
final class FoodsController
{
    #[Route('/foods', name: 'app_foods_list', methods: ['GET'])]
    public function list(ListFoods $listFoods): JsonResponse
    {
        return new JsonResponse($listFoods());
    }

    /** `{"name"}`; anything else sent, Nutrient Amounts included, is ignored. */
    #[Route('/foods', name: 'app_foods_add', methods: ['POST'])]
    public function add(Request $request, AddFood $addFood, ?LoggerInterface $logger = null): JsonResponse
    {
        $body = json_decode($request->getContent(), true);
        $name = \is_array($body) ? ($body['name'] ?? null) : null;
        if (!\is_string($name)) {
            return self::badName();
        }

        try {
            $added = $addFood($name, new Caller($request->getClientIp() ?? 'unknown'));

            return new JsonResponse($added->food, $added->created ? Response::HTTP_CREATED : Response::HTTP_OK);
        } catch (InvalidFoodName) {
            return self::badName();
        } catch (NotAFood) {
            return self::error('notFood', Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (AddingLimitReached) {
            return self::error('You have added enough new foods for today. Try again tomorrow.', Response::HTTP_TOO_MANY_REQUESTS);
        } catch (EstimatorBusy) {
            return self::error('Too many requests to the chef. Try again later.', Response::HTTP_TOO_MANY_REQUESTS);
        } catch (EstimateRejected $e) {
            $logger?->warning('The chef estimated an impossible food: {reason}', ['reason' => $e->getMessage()]);

            return self::error('The chef could not estimate this food.', Response::HTTP_SERVICE_UNAVAILABLE);
        } catch (EstimatorUnavailable $e) {
            $logger?->warning('The chef is unavailable: {reason}', ['reason' => $e->getMessage()]);

            return self::error('The chef is unavailable.', Response::HTTP_SERVICE_UNAVAILABLE);
        }
    }

    private static function badName(): JsonResponse
    {
        return self::error(\sprintf('A food name has 1 to %d characters.', AddFood::MAX_NAME_LENGTH), Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private static function error(string $message, int $status): JsonResponse
    {
        return new JsonResponse(['error' => $message], $status);
    }
}
