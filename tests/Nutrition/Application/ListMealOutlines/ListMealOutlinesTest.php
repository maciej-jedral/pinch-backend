<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\Application\ListMealOutlines;

use App\Nutrition\Application\ListMealOutlines\ListMealOutlines;
use App\Nutrition\Domain\Food\Food;
use App\Nutrition\Domain\Food\FoodCategory;
use App\Nutrition\Domain\Meal\Meal;
use App\Nutrition\Domain\Meal\Preparation;
use App\Nutrition\Infrastructure\Persistence\DoctrineFoodRepository;
use App\Nutrition\Infrastructure\Persistence\DoctrineMealRepository;
use App\Platform\Infrastructure\Persistence\DoctrineTransaction;
use App\Tests\Nutrition\Domain\Fixtures;
use App\Tests\Nutrition\Infrastructure\DatabaseTestCase;

final class ListMealOutlinesTest extends DatabaseTestCase
{
    public function testListsEachMealWithItsFoodNamesInIngredientOrder(): void
    {
        $egg = self::food('Egg', [143, 13, 0.7, 0.4, 9.5, 0], categories: [FoodCategory::Egg]);
        $eggs = $egg->addMeasure(Fixtures::id(), 'egg', 50.0);
        $spaghetti = self::food('Spaghetti', [359, 13, 71, 3.5, 1.5, 3]);
        $oats = self::food('Oats', [379, 13, 67, 1, 6.5, 10]);

        $carbonara = $this->meal('Spaghetti carbonara', [
            ['food' => $spaghetti, 'amount' => 200.0],
            ['food' => $egg, 'amount' => 3.0, 'measure' => $eggs],
        ]);
        $porridge = $this->meal('apple porridge', [['food' => $oats, 'amount' => 50.0]]);
        $this->store([$egg, $spaghetti, $oats], [$carbonara, $porridge]);

        $outlines = (new ListMealOutlines(new DoctrineMealRepository(self::entityManager())))();

        self::assertSame([
            ['id' => $porridge->id(), 'name' => 'apple porridge', 'diet' => 'vegan', 'foods' => ['Oats']],
            ['id' => $carbonara->id(), 'name' => 'Spaghetti carbonara', 'diet' => 'vegetarian', 'foods' => ['Spaghetti', 'Egg']],
        ], $outlines);
    }

    public function testNamesAFoodOnceWhenAMealUsesItTwice(): void
    {
        $butter = self::food('Butter', [717, 0.9, 0.1, 0.1, 81, 0]);
        $flour = self::food('Flour', [364, 10, 76, 0.3, 1, 2.7]);
        $roux = $this->meal('Roux', [
            ['food' => $butter, 'amount' => 20.0],
            ['food' => $flour, 'amount' => 20.0],
            ['food' => $butter, 'amount' => 10.0],
        ]);
        $this->store([$butter, $flour], [$roux]);

        $outlines = (new ListMealOutlines(new DoctrineMealRepository(self::entityManager())))();

        self::assertSame([['id' => $roux->id(), 'name' => 'Roux', 'diet' => 'vegan', 'foods' => ['Butter', 'Flour']]], $outlines);
    }

    public function testListsNothingWithoutMeals(): void
    {
        self::assertSame([], (new ListMealOutlines(new DoctrineMealRepository(self::entityManager())))());
    }

    /** @param list<array{food: Food, amount: float, measure?: \App\Nutrition\Domain\Food\Measure}> $ingredients */
    private function meal(string $name, array $ingredients): Meal
    {
        return new Meal(
            Fixtures::id(),
            $name,
            1,
            new Preparation(['Cook it.']),
            array_map(static fn(array $ingredient): array => ['id' => Fixtures::id()] + $ingredient, $ingredients),
        );
    }

    /**
     * @param list<Food> $foods
     * @param list<Meal> $meals
     */
    private function store(array $foods, array $meals): void
    {
        $foodRepository = new DoctrineFoodRepository(self::entityManager());
        $mealRepository = new DoctrineMealRepository(self::entityManager());
        (new DoctrineTransaction(self::entityManager()))->run(static function () use ($foods, $meals, $foodRepository, $mealRepository): void {
            foreach ($foods as $food) {
                $foodRepository->add($food);
            }
            foreach ($meals as $meal) {
                $mealRepository->add($meal);
            }
        });
        self::entityManager()->clear();
    }
}
