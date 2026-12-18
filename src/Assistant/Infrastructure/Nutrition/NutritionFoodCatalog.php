<?php

declare(strict_types=1);

namespace App\Assistant\Infrastructure\Nutrition;

use App\Assistant\Application\FoodCatalog;
use App\Assistant\Application\FoodMatch;
use App\Nutrition\Application\FindFoods\FindFoods;

/** Food names, read from Nutrition through its use case (ADR 0008): Assistant never changes Foods. */
final readonly class NutritionFoodCatalog implements FoodCatalog
{
    public function __construct(
        private FindFoods $findFoods,
    ) {}

    public function find(array $names): array
    {
        $found = [];
        foreach (($this->findFoods)($names) as $food) {
            $found[mb_strtolower($food['name'])] = new FoodMatch(
                $food['id'],
                $food['name'],
                $food['unit'],
                array_column($food['measures'], 'name', 'id'),
            );
        }

        return $found;
    }
}
