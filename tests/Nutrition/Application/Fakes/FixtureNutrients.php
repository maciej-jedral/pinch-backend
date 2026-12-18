<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\Application\Fakes;

use App\Nutrition\Domain\Nutrient\NutrientRepository;
use App\Tests\Nutrition\Domain\Fixtures;

/** The Standard Nutrients and Salt, as the migration seeds them. */
final class FixtureNutrients implements NutrientRepository
{
    public function all(): array
    {
        return array_map(Fixtures::nutrient(...), ['energy', 'protein', 'carbohydrate', 'sugar', 'fat', 'fibre', 'salt']);
    }
}
