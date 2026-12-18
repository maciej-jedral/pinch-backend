<?php

declare(strict_types=1);

namespace App\Tests\Assistant\Domain;

use App\Assistant\Domain\DraftIngredient;
use App\Assistant\Domain\Metric;
use PHPUnit\Framework\TestCase;

final class DraftIngredientTest extends TestCase
{
    private const string EGG = 'f-egg';

    private static function egg(DraftIngredient $ingredient): DraftIngredient
    {
        return $ingredient->matchedTo(self::EGG, 'Egg', 'g', ['m-egg' => 'egg', 'm-yolk' => 'Yolk']);
    }

    public function testUnmatchedUntilMatched(): void
    {
        $ingredient = new DraftIngredient('Dragon fruit', 1.0, 'piece', new Metric(300.0, 'g'));

        self::assertNull($ingredient->foodId);
        self::assertNull($ingredient->measureId);
        self::assertEquals(new Metric(300.0, 'g'), $ingredient->metric);
    }

    public function testTheFoodsUnitKeepsTheAmountAndTakesTheFoodsName(): void
    {
        $matched = self::egg(new DraftIngredient('eggs', 120.0, 'G', new Metric(120.0, 'g')));

        self::assertSame(self::EGG, $matched->foodId);
        self::assertSame('Egg', $matched->food);
        self::assertSame(120.0, $matched->amount);
        self::assertSame('g', $matched->unit);
        self::assertNull($matched->measureId);
        self::assertNull($matched->metric);
    }

    public function testAMeasuresNameIgnoringCaseGivesTheMeasure(): void
    {
        $matched = self::egg(new DraftIngredient('Egg', 2.0, 'yolk', new Metric(34.0, 'g')));

        self::assertSame('m-yolk', $matched->measureId);
        self::assertSame('Yolk', $matched->unit);
        self::assertSame(2.0, $matched->amount);
        self::assertNull($matched->metric);
    }

    public function testAnyOtherUnitUsesTheMetricInTheFoodsUnit(): void
    {
        $matched = self::egg(new DraftIngredient('Egg', 1.0, 'cup', new Metric(240.0, 'G')));

        self::assertSame(240.0, $matched->amount);
        self::assertSame('g', $matched->unit);
        self::assertNull($matched->measureId);
        self::assertNull($matched->metric);
    }

    public function testAMetricInTheOtherUnitLeavesTheAmountBlank(): void
    {
        $matched = self::egg(new DraftIngredient('Egg', 1.0, 'cup', new Metric(240.0, 'ml')));

        self::assertNull($matched->amount);
        self::assertSame('g', $matched->unit);
        self::assertNull($matched->metric);
    }

    public function testNoMetricLeavesTheAmountBlank(): void
    {
        $matched = self::egg(new DraftIngredient('Egg', 3.0, 'handful'));

        self::assertNull($matched->amount);
        self::assertSame('g', $matched->unit);
    }

    public function testNoQuantityStaysBlankInTheFoodsUnit(): void
    {
        $matched = self::egg(new DraftIngredient('Egg'));

        self::assertNull($matched->amount);
        self::assertSame('g', $matched->unit);
        self::assertNull($matched->measureId);
    }
}
