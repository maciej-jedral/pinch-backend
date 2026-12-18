<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\Application\Fakes;

use App\Nutrition\Application\Adding\AddingPolicy;
use App\Nutrition\Application\Adding\Caller;

final class FakeAddingPolicy implements AddingPolicy
{
    public bool $allowMeals = true;
    public bool $allowEstimates = true;
    /** @var list<string> what was asked: "meal" or "estimate" */
    public array $asked = [];

    public function allowMeal(Caller $caller): bool
    {
        $this->asked[] = 'meal';

        return $this->allowMeals;
    }

    public function allowFoodEstimate(Caller $caller): bool
    {
        $this->asked[] = 'estimate';

        return $this->allowEstimates;
    }
}
