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
            static fn(array $meal): MealOutline => new MealOutline($meal['id'], $meal['name'], $meal['foods'], $meal['diet']),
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
            $meal['diet'],
        );
    }

    /**
     * What a cook would say: one decimal from 1 up (200.0 → "200", 33.75 → "33.8"), three significant
     * digits below it, so a trace amount never reads as none (0.04 → "0.04", 0.1234 → "0.123").
     */
    private static function number(float $amount): string
    {
        $decimals = 0.0 === $amount || abs($amount) >= 1 ? 1 : 2 - (int) floor(log10(abs($amount)));

        return rtrim(rtrim(number_format($amount, $decimals, '.', ''), '0'), '.');
    }
}
