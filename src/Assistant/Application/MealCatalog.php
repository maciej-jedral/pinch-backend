<?php

declare(strict_types=1);

namespace App\Assistant\Application;

interface MealCatalog
{
    /** @return list<MealOutline> every Meal */
    public function outlines(): array;

    /** The recipe of one Meal; null when no Meal has this id. */
    public function recipe(string $mealId): ?MealRecipe;
}
