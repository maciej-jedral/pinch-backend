<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\Domain\Nutrient;

use App\Nutrition\Domain\Nutrient\Nutrition;
use App\Nutrition\Domain\RuleViolation;
use App\Tests\Nutrition\Domain\Fixtures;
use PHPUnit\Framework\TestCase;

final class NutritionTest extends TestCase
{
    public function testHoldsOneAmountPerNutrient(): void
    {
        $nutrition = Nutrition::none()->with(Fixtures::nutrient('protein'), 13.0);

        self::assertSame(13.0, $nutrition->amountOf('protein'));
        self::assertNull($nutrition->amountOf('fat'));
    }

    public function testRefusesTheSameNutrientTwice(): void
    {
        $this->expectException(RuleViolation::class);

        Nutrition::none()
            ->with(Fixtures::nutrient('protein'), 13.0)
            ->with(Fixtures::nutrient('protein'), 9.0);
    }

    public function testRefusesANegativeAmount(): void
    {
        $this->expectException(RuleViolation::class);

        Nutrition::none()->with(Fixtures::nutrient('protein'), -1.0);
    }

    public function testScalesEveryAmount(): void
    {
        $nutrition = Fixtures::per100([359, 13, 71, 3.5, 1.5, 3])->scale(2.0);

        self::assertSame(718.0, $nutrition->amountOf('energy'));
        self::assertSame(26.0, $nutrition->amountOf('protein'));
        self::assertSame(3.0, $nutrition->amountOf('fat'));
    }

    public function testAddsPerNutrientKeepingNutrientsOnlyOneSideHas(): void
    {
        $a = Nutrition::none()->with(Fixtures::nutrient('protein'), 13.0);
        $b = Nutrition::none()
            ->with(Fixtures::nutrient('protein'), 9.0)
            ->with(Fixtures::nutrient('salt'), 2.0);

        $sum = $a->add($b);

        self::assertSame(22.0, $sum->amountOf('protein'));
        self::assertSame(2.0, $sum->amountOf('salt'));
    }

    public function testListsAmountsInTheNutrientsOrder(): void
    {
        $nutrition = Nutrition::none()
            ->with(Fixtures::nutrient('fibre'), 1.0)
            ->with(Fixtures::nutrient('energy'), 2.0)
            ->with(Fixtures::nutrient('protein'), 3.0);

        self::assertSame(
            ['energy', 'protein', 'fibre'],
            array_map(static fn(array $entry): string => $entry['nutrient']->code(), $nutrition->amounts()),
        );
    }
}
