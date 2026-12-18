<?php

declare(strict_types=1);

namespace App\Nutrition\Application\Adding;

/** Decides how often a Caller may add to the cookbook. The one place these limits live. */
interface AddingPolicy
{
    /** Whether this Caller may add a Meal now; a yes counts as one use. */
    public function allowMeal(Caller $caller): bool;

    /** Whether this Caller may have a new Food estimated now; a yes counts as one use. */
    public function allowFoodEstimate(Caller $caller): bool;
}
