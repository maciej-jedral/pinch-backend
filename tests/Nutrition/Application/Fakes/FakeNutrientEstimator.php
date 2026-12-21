<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\Application\Fakes;

use App\Nutrition\Application\AddFood\FoodEstimate;
use App\Nutrition\Application\AddFood\NutrientEstimator;
use App\Nutrition\Domain\Food\Unit;

/** Steered by tests; bound in place of Groq in the test environment. */
final class FakeNutrientEstimator implements NutrientEstimator
{
    /** @var \Closure(string): ?FoodEstimate */
    public \Closure $estimate;
    /** @var list<string> */
    public array $asked = [];

    public function __construct()
    {
        $this->estimate = static fn(string $name): FoodEstimate => self::estimateNamed();
    }

    public static function estimateNamed(string $name = 'Garlic'): FoodEstimate
    {
        return new FoodEstimate(
            $name,
            Unit::Gram,
            ['energy' => 149.0, 'protein' => 6.4, 'carbohydrate' => 33.0, 'sugar' => 1.0, 'fat' => 0.5, 'fibre' => 2.1],
            [['name' => 'clove', 'amount' => 5.0], ['name' => 'head', 'amount' => 50.0]],
            ['plant'],
        );
    }

    public function estimate(string $name): ?FoodEstimate
    {
        $this->asked[] = $name;

        return ($this->estimate)($name);
    }
}
