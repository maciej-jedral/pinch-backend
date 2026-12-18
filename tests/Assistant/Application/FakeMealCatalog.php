<?php

declare(strict_types=1);

namespace App\Tests\Assistant\Application;

use App\Assistant\Application\MealCatalog;
use App\Assistant\Application\MealOutline;
use App\Assistant\Application\MealRecipe;

final readonly class FakeMealCatalog implements MealCatalog
{
    /**
     * @param list<MealOutline>         $outlines
     * @param array<string, MealRecipe> $recipes  by Meal id
     */
    public function __construct(
        private array $outlines,
        private array $recipes = [],
    ) {}

    public function outlines(): array
    {
        return $this->outlines;
    }

    public function recipe(string $mealId): ?MealRecipe
    {
        return $this->recipes[$mealId] ?? null;
    }
}
