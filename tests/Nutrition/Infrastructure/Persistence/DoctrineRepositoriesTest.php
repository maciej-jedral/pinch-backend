<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\Infrastructure\Persistence;

use App\Nutrition\Domain\Food\FoodRepository;
use App\Nutrition\Domain\Meal\Meal;
use App\Nutrition\Domain\Meal\MealRepository;
use App\Nutrition\Domain\Meal\Preparation;
use App\Nutrition\Infrastructure\Persistence\DoctrineFoodRepository;
use App\Nutrition\Infrastructure\Persistence\DoctrineMealRepository;
use App\Nutrition\Infrastructure\Persistence\DoctrineNutrientRepository;
use App\Platform\Infrastructure\Persistence\DoctrineTransaction;
use App\Tests\Nutrition\Domain\Fixtures;
use App\Tests\Nutrition\Infrastructure\DatabaseTestCase;

final class DoctrineRepositoriesTest extends DatabaseTestCase
{
    private FoodRepository $foods;
    private MealRepository $meals;

    protected function setUp(): void
    {
        parent::setUp();
        $this->foods = new DoctrineFoodRepository(self::entityManager());
        $this->meals = new DoctrineMealRepository(self::entityManager());
    }

    /** Stores the carbonara and returns its id. */
    private function storeCarbonara(string $name = 'Spaghetti carbonara'): string
    {
        $tag = Fixtures::id(); // Food names are unique, ignoring case
        $spaghetti = self::food('Spaghetti ' . $tag, [359, 13, 71, 3.5, 1.5, 3]);
        $guanciale = self::food('Guanciale ' . $tag, [655, 9, 0, 0, 69, 0]);
        $egg = self::food('Egg ' . $tag, [143, 13, 0.7, 0.4, 9.5, 0]);
        $eggs = $egg->addMeasure(Fixtures::id(), 'egg', 50.0);
        $pecorino = self::food('Pecorino ' . $tag, [387, 26, 3.6, 0, 32, 0]);
        $tbsp = $pecorino->addMeasure(Fixtures::id(), 'tbsp', 5.0);
        $meal = new Meal(Fixtures::id(), $name, 2, new Preparation(['Crisp the guanciale.', 'Boil the spaghetti.']), [
            ['id' => Fixtures::id(), 'food' => $spaghetti, 'amount' => 200.0],
            ['id' => Fixtures::id(), 'food' => $guanciale, 'amount' => 100.0],
            ['id' => Fixtures::id(), 'food' => $egg, 'amount' => 3.0, 'measure' => $eggs],
            ['id' => Fixtures::id(), 'food' => $pecorino, 'amount' => 10.0, 'measure' => $tbsp],
        ]);

        (new DoctrineTransaction(self::entityManager()))->run(function () use ($spaghetti, $guanciale, $egg, $pecorino, $meal): void {
            foreach ([$spaghetti, $guanciale, $egg, $pecorino] as $food) {
                $this->foods->add($food);
            }
            $this->meals->add($meal);
        });
        self::entityManager()->clear();

        return $meal->id();
    }

    public function testListsTheSixStandardNutrientsInOrder(): void
    {
        $nutrients = new DoctrineNutrientRepository(self::entityManager());

        self::assertSame(
            ['Energy', 'Protein', 'Carbohydrate', 'Sugar', 'Fat', 'Fibre'],
            array_map(static fn($nutrient): string => $nutrient->name(), $nutrients->all()),
        );
    }

    public function testStoresAMealAndLoadsItBackWhole(): void
    {
        self::assertTrue($this->foods->isEmpty());
        self::assertTrue($this->meals->isEmpty());

        $id = $this->storeCarbonara();

        self::assertFalse($this->foods->isEmpty());
        self::assertFalse($this->meals->isEmpty());
        $meal = $this->meals->get($id);
        self::assertNotNull($meal);
        self::assertSame('Spaghetti carbonara', $meal->name());
        self::assertSame(['Crisp the guanciale.', 'Boil the spaghetti.'], $meal->preparation()->steps());
        $ingredients = $meal->ingredients();
        self::assertSame([1, 2, 3, 4], array_map(static fn($ingredient): int => $ingredient->position(), $ingredients));
        self::assertSame('egg', $ingredients[2]->measure()?->name());
        self::assertEqualsWithDelta(33.75, $meal->nutritionPerServing()->amountOf('protein'), 1e-9);
        self::assertEqualsWithDelta(75.0, $meal->breakdownPerServing()[2]['amountPerServing'], 1e-9);
    }

    public function testAnUnknownMealIsNull(): void
    {
        self::assertNull($this->meals->get('01930000-0000-7000-8000-ffffffffffff'));
    }

    public function testListsMealsByNameIgnoringCaseThenById(): void
    {
        $this->storeCarbonara('banana');
        $this->storeCarbonara('Apple');
        $first = $this->storeCarbonara('cherry');
        $second = $this->storeCarbonara('Cherry');

        $meals = $this->meals->all();

        self::assertSame(['Apple', 'banana'], [$meals[0]->name(), $meals[1]->name()]);
        self::assertSame([$first, $second], [$meals[2]->id(), $meals[3]->id()]);
    }

    public function testListsFoodsByNameIgnoringCaseWithTheirMeasures(): void
    {
        $egg = self::food('egg', [143, 13, 0.7, 0.4, 9.5, 0]);
        $egg->addMeasure(Fixtures::id(), 'egg', 50.0);
        $apple = self::food('Apple', [52, 0.3, 14, 10, 0.2, 2.4]);
        $milk = self::food('Milk', [64, 3.4, 4.8, 4.8, 3.6, 0], \App\Nutrition\Domain\Food\Unit::Millilitre);
        (new DoctrineTransaction(self::entityManager()))->run(function () use ($egg, $apple, $milk): void {
            foreach ([$egg, $apple, $milk] as $food) {
                $this->foods->add($food);
            }
        });
        self::entityManager()->clear();

        $foods = $this->foods->all();

        self::assertSame(['Apple', 'egg', 'Milk'], array_map(static fn($food): string => $food->name(), $foods));
        self::assertSame(['egg'], array_map(static fn($measure): string => $measure->name(), [...$foods[1]->measures()]));
    }

    public function testFindsAFoodByNameIgnoringCaseAndSurroundingSpaces(): void
    {
        $garlic = self::food('Garlic', [149, 6.4, 33, 1, 0.5, 2.1]);
        (new DoctrineTransaction(self::entityManager()))->run(fn() => $this->foods->add($garlic));
        self::entityManager()->clear();

        self::assertSame($garlic->id(), $this->foods->byName('  gARLIC ')?->id());
        self::assertNull($this->foods->byName('Garlic clove'));
    }

    public function testGetsAFoodById(): void
    {
        $garlic = self::food('Garlic', [149, 6.4, 33, 1, 0.5, 2.1]);
        (new DoctrineTransaction(self::entityManager()))->run(fn() => $this->foods->add($garlic));
        self::entityManager()->clear();

        self::assertSame('Garlic', $this->foods->get($garlic->id())?->name());
        self::assertNull($this->foods->get('01930000-0000-7000-8000-ffffffffffff'));
    }
}
