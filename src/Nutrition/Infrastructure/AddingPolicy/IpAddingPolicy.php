<?php

declare(strict_types=1);

namespace App\Nutrition\Infrastructure\AddingPolicy;

use App\Nutrition\Application\Adding\AddingPolicy;
use App\Nutrition\Application\Adding\Caller;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Per-IP day limits from config/packages/rate_limiter.yaml, one for Meals and one for Food estimates,
 * counted in the app cache (so they reset on deploy).
 */
final readonly class IpAddingPolicy implements AddingPolicy
{
    public function __construct(
        #[Autowire(service: 'limiter.meal_add_per_day')]
        private RateLimiterFactoryInterface $mealsPerDay,
        #[Autowire(service: 'limiter.food_estimate_per_day')]
        private RateLimiterFactoryInterface $foodEstimatesPerDay,
    ) {}

    public function allowMeal(Caller $caller): bool
    {
        return $this->mealsPerDay->create($caller->key)->consume()->isAccepted();
    }

    public function allowFoodEstimate(Caller $caller): bool
    {
        return $this->foodEstimatesPerDay->create($caller->key)->consume()->isAccepted();
    }
}
