<?php

declare(strict_types=1);

namespace App\Assistant\Infrastructure\Nutrition;

use App\Assistant\Application\MealCatalog;
use App\Assistant\Application\MealOutline;
use App\Assistant\Application\MealRecipe;
use App\Nutrition\Application\GetMeal\GetMeal;
use App\Nutrition\Application\GetMeal\MealNotFound;
use App\Nutrition\Application\ListMealOutlines\ListMealOutlines;

/** The Meals, read from Nutrition through its use cases: the only place Assistant touches Nutrition (ADR 0008). */
final readonly class NutritionMealCatalog implements MealCatalog
{
    public function __construct(
        private ListMealOutlines $listMealOutlines,
        private GetMeal $getMeal,
    ) {}

    public function outlines(): array
    {
        return array_map(
            static fn(array $meal): MealOutline => new MealOutline($meal['id'], $meal['name'], $meal['foods']),
            ($this->listMealOutlines)(),
        );
    }

    public function recipe(string $mealId): ?MealRecipe
    {
        try {
            $meal = ($this->getMeal)($mealId);
        } catch (MealNotFound) {
            return null;
        }

        return new MealRecipe(
            $meal['name'],
            $meal['yield'],
            array_map(static fn(array $i): string => \sprintf('%s %s %s', self::number($i['amount']), $i['unit'], $i['food']), $meal['ingredients']),
            $meal['preparation'],
            array_map(static fn(array $n): string => \sprintf('%s: %s %s', $n['nutrient'], self::number($n['amount']), $n['unit']), $meal['nutritionPerServing']),
        );
    }

    /** 200.0 → "200", 33.75 → "33.8": what a cook would say. */
    private static function number(float $amount): string
    {
        return rtrim(rtrim(number_format($amount, 1, '.', ''), '0'), '.');
    }
}
