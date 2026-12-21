<?php

declare(strict_types=1);

namespace App\Nutrition\Application;

use App\Nutrition\Domain\Food\Food;
use App\Nutrition\Domain\Food\FoodCategory;
use App\Nutrition\Domain\Nutrient\StandardNutrients;

/** A Food as the catalog shows it. */
final class FoodView
{
    /** @return array{id: string, name: string, unit: string, categories: list<string>, measures: list<array{id: string, name: string, amount: float}>} */
    public static function catalog(Food $food): array
    {
        $measures = [];
        foreach ($food->measures() as $measure) {
            $measures[] = ['id' => $measure->id(), 'name' => $measure->name(), 'amount' => $measure->amount()];
        }

        return [
            'id' => $food->id(),
            'name' => $food->name(),
            'unit' => $food->unit()->value,
            'categories' => array_map(static fn(FoodCategory $category): string => $category->value, $food->categories()),
            'measures' => $measures,
        ];
    }

    /** @return array{id: string, name: string, unit: string, categories: list<string>, measures: list<array{id: string, name: string, amount: float}>, per100: array<string, float>} the catalog view and the Standard Nutrient Amounts per 100 of its unit, by code */
    public static function withNutrition(Food $food): array
    {
        $per100 = [];
        $nutrition = $food->nutritionPer100();
        foreach (StandardNutrients::CODES as $code) {
            $per100[$code] = (float) $nutrition->amountOf($code);
        }

        return self::catalog($food) + ['per100' => $per100];
    }
}
