<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\Domain\Food;

use App\Nutrition\Domain\Food\Food;
use App\Nutrition\Domain\Food\FoodCategory;
use App\Nutrition\Domain\Food\Unit;
use App\Nutrition\Domain\Nutrient\Nutrition;
use App\Nutrition\Domain\RuleViolation;
use App\Tests\Nutrition\Domain\Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FoodTest extends TestCase
{
    public function testKeepsItsNutritionPer100(): void
    {
        $egg = Fixtures::food('Egg', [143, 13, 0.7, 0.4, 9.5, 0]);

        self::assertSame('Egg', $egg->name());
        self::assertSame(Unit::Gram, $egg->unit());
        self::assertSame(13.0, $egg->nutritionPer100()->amountOf('protein'));
        self::assertSame(0.0, $egg->nutritionPer100()->amountOf('fibre'));
    }

    public function testMayReportNonStandardNutrients(): void
    {
        $per100 = Fixtures::per100([0, 0, 0, 0, 0, 0])->with(Fixtures::nutrient('salt'), 99.0);

        $salt = new Food(Fixtures::id(), 'Salt', Unit::Gram, $per100, [FoodCategory::Plant]);

        self::assertSame(99.0, $salt->nutritionPer100()->amountOf('salt'));
    }

    public function testRefusesNutritionMissingAStandardNutrient(): void
    {
        $this->expectException(RuleViolation::class);

        new Food(Fixtures::id(), 'Egg', Unit::Gram, Nutrition::none()->with(Fixtures::nutrient('protein'), 13.0), [FoodCategory::Egg]);
    }

    public function testRefusesABlankName(): void
    {
        $this->expectException(RuleViolation::class);

        Fixtures::food('  ', [143, 13, 0.7, 0.4, 9.5, 0]);
    }

    public function testCountsInMeasures(): void
    {
        $egg = Fixtures::food('Egg', [143, 13, 0.7, 0.4, 9.5, 0]);

        $measure = $egg->addMeasure(Fixtures::id(), 'egg', 50.0);

        self::assertSame('egg', $measure->name());
        self::assertSame($egg, $measure->food());
        self::assertSame(150.0, $measure->toFoodUnit(3.0));
        self::assertSame([$measure], [...$egg->measures()]);
        self::assertSame($measure, $egg->measureNamed('EGG'));
        self::assertNull($egg->measureNamed('clove'));
    }

    public function testRefusesTwoMeasuresWhoseNamesDifferOnlyInCase(): void
    {
        $egg = Fixtures::food('Egg', [143, 13, 0.7, 0.4, 9.5, 0]);
        $egg->addMeasure(Fixtures::id(), 'egg', 50.0);

        $this->expectException(RuleViolation::class);

        $egg->addMeasure(Fixtures::id(), 'Egg', 60.0);
    }

    #[DataProvider('unitNames')]
    public function testRefusesAMeasureNamedAfterAUnit(string $name): void
    {
        $egg = Fixtures::food('Egg', [143, 13, 0.7, 0.4, 9.5, 0]);

        $this->expectException(RuleViolation::class);

        $egg->addMeasure(Fixtures::id(), $name, 50.0);
    }

    /** @return iterable<array{string}> */
    public static function unitNames(): iterable
    {
        yield ['g'];
        yield ['ml'];
        yield [' ML '];
    }

    #[DataProvider('badMeasureAmounts')]
    public function testRefusesAMeasureWithoutAPositiveAmount(float $amount): void
    {
        $egg = Fixtures::food('Egg', [143, 13, 0.7, 0.4, 9.5, 0]);

        $this->expectException(RuleViolation::class);

        $egg->addMeasure(Fixtures::id(), 'egg', $amount);
    }

    /** @return iterable<array{float}> */
    public static function badMeasureAmounts(): iterable
    {
        yield [0.0];
        yield [-5.0];
    }

    public function testRefusesABlankMeasureName(): void
    {
        $egg = Fixtures::food('Egg', [143, 13, 0.7, 0.4, 9.5, 0]);

        $this->expectException(RuleViolation::class);

        $egg->addMeasure(Fixtures::id(), ' ', 50.0);
    }

    public function testTakesItsMeasuresInTheConstructor(): void
    {
        $garlic = new Food(Fixtures::id(), 'Garlic', Unit::Gram, Fixtures::per100([149, 6.4, 33, 1, 0.5, 2.1]), [FoodCategory::Plant], [
            ['id' => Fixtures::id(), 'name' => 'clove', 'amount' => 5.0],
            ['id' => Fixtures::id(), 'name' => 'head', 'amount' => 50.0],
        ]);

        self::assertSame(['clove', 'head'], array_map(static fn($measure): string => $measure->name(), [...$garlic->measures()]));
        self::assertEqualsWithDelta(15.0, $garlic->measureNamed('clove')?->toFoodUnit(3), 1e-9);
    }

    public function testChecksTheMeasuresGivenToTheConstructor(): void
    {
        $this->expectException(RuleViolation::class);

        new Food(Fixtures::id(), 'Garlic', Unit::Gram, Fixtures::per100([149, 6.4, 33, 1, 0.5, 2.1]), [FoodCategory::Plant], [
            ['id' => Fixtures::id(), 'name' => 'g', 'amount' => 5.0],
        ]);
    }

    public function testKeepsItsCategoriesInCategoryOrder(): void
    {
        $pesto = Fixtures::food('Pesto', [450, 5, 6, 1, 45, 2], categories: [FoodCategory::Dairy, FoodCategory::Plant]);

        self::assertSame([FoodCategory::Plant, FoodCategory::Dairy], $pesto->categories());
    }

    public function testRefusesNoCategories(): void
    {
        $this->expectException(RuleViolation::class);

        Fixtures::food('Pesto', [450, 5, 6, 1, 45, 2], categories: []);
    }

    public function testRefusesACategoryTwice(): void
    {
        $this->expectException(RuleViolation::class);

        Fixtures::food('Pesto', [450, 5, 6, 1, 45, 2], categories: [FoodCategory::Plant, FoodCategory::Plant]);
    }
}
