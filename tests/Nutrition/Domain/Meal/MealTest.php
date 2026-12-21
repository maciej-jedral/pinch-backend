<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\Domain\Meal;

use App\Nutrition\Domain\Food\Food;
use App\Nutrition\Domain\Food\FoodCategory;
use App\Nutrition\Domain\Food\Measure;
use App\Nutrition\Domain\Meal\Diet;
use App\Nutrition\Domain\Meal\Meal;
use App\Nutrition\Domain\Meal\Preparation;
use App\Nutrition\Domain\RuleViolation;
use App\Tests\Nutrition\Domain\Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MealTest extends TestCase
{
    private const float DELTA = 1e-9;

    private Food $spaghetti;
    private Food $guanciale;
    private Food $egg;
    private Food $pecorino;
    private Measure $eggs;
    private Measure $tbsp;

    protected function setUp(): void
    {
        $this->spaghetti = Fixtures::food('Spaghetti', [359, 13, 71, 3.5, 1.5, 3]);
        $this->guanciale = Fixtures::food('Guanciale', [655, 9, 0, 0, 69, 0]);
        $this->egg = Fixtures::food('Egg', [143, 13, 0.7, 0.4, 9.5, 0]);
        $this->eggs = $this->egg->addMeasure(Fixtures::id(), 'egg', 50.0);
        $this->pecorino = Fixtures::food('Pecorino', [387, 26, 3.6, 0, 32, 0]);
        $this->tbsp = $this->pecorino->addMeasure(Fixtures::id(), 'tbsp', 5.0);
    }

    private function carbonara(): Meal
    {
        return new Meal(Fixtures::id(), 'Spaghetti carbonara', 2, new Preparation(['Cook.']), [
            ['id' => Fixtures::id(), 'food' => $this->spaghetti, 'amount' => 200.0],
            ['id' => Fixtures::id(), 'food' => $this->guanciale, 'amount' => 100.0],
            ['id' => Fixtures::id(), 'food' => $this->egg, 'amount' => 3.0, 'measure' => $this->eggs],
            ['id' => Fixtures::id(), 'food' => $this->pecorino, 'amount' => 10.0, 'measure' => $this->tbsp],
        ]);
    }

    public function testKeepsItsIngredientsInOrder(): void
    {
        $meal = $this->carbonara();

        self::assertSame('Spaghetti carbonara', $meal->name());
        self::assertSame(2, $meal->yield());
        self::assertSame(['Cook.'], $meal->preparation()->steps());
        $ingredients = $meal->ingredients();
        self::assertSame(['Spaghetti', 'Guanciale', 'Egg', 'Pecorino'], array_map(
            static fn($ingredient): string => $ingredient->food()->name(),
            $ingredients,
        ));
        self::assertSame([1, 2, 3, 4], array_map(static fn($ingredient): int => $ingredient->position(), $ingredients));
        self::assertSame($this->eggs, $ingredients[2]->measure());
        self::assertSame(3.0, $ingredients[2]->amount());
        self::assertNull($ingredients[0]->measure());
    }

    public function testConvertsAQuantityInAMeasureToTheFoodsUnit(): void
    {
        $ingredients = $this->carbonara()->ingredients();

        self::assertSame(200.0, $ingredients[0]->amountInFoodUnit());
        self::assertSame(150.0, $ingredients[2]->amountInFoodUnit());
        self::assertSame(50.0, $ingredients[3]->amountInFoodUnit());
    }

    public function testScalesTheFoodsNutritionByTheIngredientsQuantity(): void
    {
        $ingredients = $this->carbonara()->ingredients();

        self::assertEqualsWithDelta(26.0, $ingredients[0]->nutrition()->amountOf('protein'), self::DELTA);
        self::assertEqualsWithDelta(19.5, $ingredients[2]->nutrition()->amountOf('protein'), self::DELTA);
        self::assertEqualsWithDelta(13.0, $ingredients[3]->nutrition()->amountOf('protein'), self::DELTA);
    }

    public function testSumsTheIngredientsAndDividesByTheYield(): void
    {
        $perServing = $this->carbonara()->nutritionPerServing();

        self::assertEqualsWithDelta(33.75, $perServing->amountOf('protein'), self::DELTA);
        // (718 + 655 + 214.5 + 193.5) / 2
        self::assertEqualsWithDelta(890.5, $perServing->amountOf('energy'), self::DELTA);
    }

    public function testBreaksTheNutritionPerServingDownByIngredient(): void
    {
        $meal = $this->carbonara();

        $breakdown = $meal->breakdownPerServing();

        self::assertCount(4, $breakdown);
        self::assertSame('Egg', $breakdown[2]['ingredient']->food()->name());
        self::assertEqualsWithDelta(75.0, $breakdown[2]['amountPerServing'], self::DELTA);
        self::assertEqualsWithDelta(9.75, $breakdown[2]['nutrition']->amountOf('protein'), self::DELTA);
        self::assertEqualsWithDelta(107.25, $breakdown[2]['nutrition']->amountOf('energy'), self::DELTA);
    }

    public function testTheBreakdownSumsToTheNutritionPerServing(): void
    {
        $meal = $this->carbonara();
        $perServing = $meal->nutritionPerServing();

        foreach ($perServing->amounts() as ['nutrient' => $nutrient, 'amount' => $amount]) {
            $sum = 0.0;
            foreach ($meal->breakdownPerServing() as $share) {
                $sum += $share['nutrition']->amountOf($nutrient->code()) ?? 0.0;
            }
            self::assertEqualsWithDelta($amount, $sum, self::DELTA, $nutrient->code());
        }
    }

    public function testRefusesAnIngredientInAnotherFoodsMeasure(): void
    {
        $this->expectException(RuleViolation::class);

        new Meal(Fixtures::id(), 'Odd', 1, new Preparation(['Cook.']), [
            ['id' => Fixtures::id(), 'food' => $this->spaghetti, 'amount' => 3.0, 'measure' => $this->eggs],
        ]);
    }

    public function testRefusesNoIngredients(): void
    {
        $this->expectException(RuleViolation::class);

        new Meal(Fixtures::id(), 'Nothing', 1, new Preparation(['Cook.']), []);
    }

    public function testRefusesAYieldBelowOne(): void
    {
        $this->expectException(RuleViolation::class);

        new Meal(Fixtures::id(), 'Spaghetti', 0, new Preparation(['Cook.']), [
            ['id' => Fixtures::id(), 'food' => $this->spaghetti, 'amount' => 200.0],
        ]);
    }

    public function testRefusesAnIngredientWithoutAPositiveAmount(): void
    {
        $this->expectException(RuleViolation::class);

        new Meal(Fixtures::id(), 'Spaghetti', 1, new Preparation(['Cook.']), [
            ['id' => Fixtures::id(), 'food' => $this->spaghetti, 'amount' => 0.0],
        ]);
    }

    public function testRefusesABlankName(): void
    {
        $this->expectException(RuleViolation::class);

        new Meal(Fixtures::id(), ' ', 1, new Preparation(['Cook.']), [
            ['id' => Fixtures::id(), 'food' => $this->spaghetti, 'amount' => 200.0],
        ]);
    }

    /** @param list<list<FoodCategory>> $foods each Food's Categories */
    #[DataProvider('diets')]
    public function testWorksOutItsDietFromItsFoodsCategories(array $foods, ?Diet $diet): void
    {
        $ingredients = array_map(static fn(array $categories): array => [
            'id' => Fixtures::id(),
            'food' => Fixtures::food('Food', [100, 1, 1, 1, 1, 1], categories: $categories),
            'amount' => 100.0,
        ], $foods);

        $meal = new Meal(Fixtures::id(), 'Meal', 1, new Preparation(['Cook.']), $ingredients);

        self::assertSame($diet, $meal->diet());
    }

    /** @return iterable<string, array{list<list<FoodCategory>>, ?Diet}> */
    public static function diets(): iterable
    {
        $plant = [FoodCategory::Plant];
        yield 'only plants' => [[$plant, $plant], Diet::Vegan];
        yield 'with dairy' => [[$plant, [FoodCategory::Dairy]], Diet::Vegetarian];
        yield 'with egg' => [[$plant, [FoodCategory::Egg]], Diet::Vegetarian];
        yield 'with honey' => [[$plant, [FoodCategory::Honey]], Diet::Vegetarian];
        yield 'with fish' => [[$plant, [FoodCategory::Fish]], null];
        yield 'with meat' => [[$plant, [FoodCategory::Meat]], null];
        yield 'a plant and dairy mixture' => [[$plant, [FoodCategory::Plant, FoodCategory::Dairy]], Diet::Vegetarian];
        yield 'a plant and fish mixture' => [[$plant, [FoodCategory::Plant, FoodCategory::Fish]], null];
    }

    public function testCarbonaraHasNoDiet(): void
    {
        $this->guanciale = Fixtures::food('Guanciale', [655, 9, 0, 0, 69, 0], categories: [FoodCategory::Meat]);

        self::assertNull($this->carbonara()->diet());
    }
}
