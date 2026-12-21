<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\Domain;

use App\Nutrition\Domain\Food\Food;
use App\Nutrition\Domain\Food\FoodCategory;
use App\Nutrition\Domain\Food\Unit;
use App\Nutrition\Domain\Nutrient\Nutrient;
use App\Nutrition\Domain\Nutrient\NutrientUnit;
use App\Nutrition\Domain\Nutrient\Nutrition;

/** Builds domain objects for tests: the six Standard Nutrients and the carbonara Foods. */
final class Fixtures
{
    /** @var array<string, Nutrient> */
    private static array $nutrients = [];

    private static int $ids = 0;

    public static function id(): string
    {
        return \sprintf('01930000-0000-7000-8000-%012d', ++self::$ids);
    }

    public static function nutrient(string $code): Nutrient
    {
        if ([] === self::$nutrients) {
            foreach ([
                ['energy', 'Energy', NutrientUnit::Kcal],
                ['protein', 'Protein', NutrientUnit::Gram],
                ['carbohydrate', 'Carbohydrate', NutrientUnit::Gram],
                ['sugar', 'Sugar', NutrientUnit::Gram],
                ['fat', 'Fat', NutrientUnit::Gram],
                ['fibre', 'Fibre', NutrientUnit::Gram],
                ['salt', 'Salt', NutrientUnit::Gram],
            ] as $position => [$nutrientCode, $name, $unit]) {
                self::$nutrients[$nutrientCode] = new Nutrient($nutrientCode, $name, $unit, $position + 1);
            }
        }

        return self::$nutrients[$code];
    }

    /** @param array{float, float, float, float, float, float} $per100 energy, protein, carbohydrate, sugar, fat, fibre */
    public static function per100(array $per100): Nutrition
    {
        $nutrition = Nutrition::none();
        foreach (['energy', 'protein', 'carbohydrate', 'sugar', 'fat', 'fibre'] as $i => $code) {
            $nutrition = $nutrition->with(self::nutrient($code), $per100[$i]);
        }

        return $nutrition;
    }

    /**
     * @param array{float, float, float, float, float, float} $per100
     * @param list<FoodCategory>                               $categories
     */
    public static function food(string $name, array $per100, Unit $unit = Unit::Gram, array $categories = [FoodCategory::Plant]): Food
    {
        return new Food(self::id(), $name, $unit, self::per100($per100), $categories);
    }
}
