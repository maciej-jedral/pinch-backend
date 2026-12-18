<?php

declare(strict_types=1);

namespace App\Nutrition\Application\AddFood;

/** Estimates a new Food's nutrition from its name, so Nutrient Amounts never come from the person adding it. */
interface NutrientEstimator
{
    /**
     * @return ?FoodEstimate null when the name is not a food
     *
     * @throws EstimatorUnavailable when the estimator can't answer
     * @throws EstimatorBusy        when the estimator refuses for its own rate limit
     */
    public function estimate(string $name): ?FoodEstimate;
}
