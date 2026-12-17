<?php

declare(strict_types=1);

namespace App\Assistant\Infrastructure\Nutrition;

use App\Assistant\Application\MealCatalog;
use App\Assistant\Application\MealOutline;
use App\Nutrition\Application\ListMealOutlines\ListMealOutlines;

/** The Meals, read from Nutrition through its use case: the only place Assistant touches Nutrition (ADR 0008). */
final readonly class NutritionMealCatalog implements MealCatalog
{
    public function __construct(
        private ListMealOutlines $listMealOutlines,
    ) {}

    public function outlines(): array
    {
        return array_map(
            static fn(array $meal): MealOutline => new MealOutline($meal['id'], $meal['name'], $meal['foods']),
            ($this->listMealOutlines)(),
        );
    }
}
