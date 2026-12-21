<?php

declare(strict_types=1);

namespace App\Tests\Assistant\Infrastructure\Nutrition;

use App\Assistant\Application\MealOutline;
use App\Assistant\Application\MealRecipe;
use App\Assistant\Infrastructure\Nutrition\NutritionMealCatalog;
use App\Nutrition\Application\GetMeal\GetMeal;
use App\Nutrition\Application\ListMealOutlines\ListMealOutlines;
use App\Nutrition\Domain\Food\FoodCategory;
use App\Nutrition\Domain\Meal\Meal;
use App\Nutrition\Domain\Meal\Preparation;
use App\Nutrition\Infrastructure\Persistence\DoctrineFoodRepository;
use App\Nutrition\Infrastructure\Persistence\DoctrineMealRepository;
use App\Platform\Infrastructure\Persistence\DoctrineTransaction;
use App\Tests\Nutrition\Domain\Fixtures;
use App\Tests\Nutrition\Infrastructure\DatabaseTestCase;

final class NutritionMealCatalogTest extends DatabaseTestCase
{
    private Meal $meal;
    private NutritionMealCatalog $catalog;

    protected function setUp(): void
    {
        parent::setUp();
        $egg = self::food('Egg', [143, 13, 0.7, 0.4, 9.5, 0], categories: [FoodCategory::Egg]);
        $toast = self::food('Toast', [265, 9, 49, 5, 3.2, 2.7]);
        $meal = $this->meal = new Meal(Fixtures::id(), 'Egg on toast', 1, new Preparation(['Fry the egg.']), [
            ['id' => Fixtures::id(), 'food' => $toast, 'amount' => 40.0],
            ['id' => Fixtures::id(), 'food' => $egg, 'amount' => 50.0],
        ]);
        $foods = new DoctrineFoodRepository(self::entityManager());
        $meals = new DoctrineMealRepository(self::entityManager());
        (new DoctrineTransaction(self::entityManager()))->run(static function () use ($foods, $meals, $egg, $toast, $meal): void {
            $foods->add($egg);
            $foods->add($toast);
            $meals->add($meal);
        });
        self::entityManager()->clear();

        $this->catalog = new NutritionMealCatalog(new ListMealOutlines($meals), new GetMeal($meals));
    }

    public function testOutlinesEveryMealFromNutrition(): void
    {
        self::assertEquals([new MealOutline($this->meal->id(), 'Egg on toast', ['Toast', 'Egg'], 'vegetarian')], $this->catalog->outlines());
    }

    public function testGivesOneMealsRecipeAsLines(): void
    {
        $recipe = $this->catalog->recipe($this->meal->id());

        self::assertInstanceOf(MealRecipe::class, $recipe);
        self::assertSame('Egg on toast', $recipe->name);
        self::assertSame(1, $recipe->servings);
        self::assertSame('vegetarian', $recipe->diet);
        self::assertSame(['40 g Toast', '50 g Egg'], $recipe->ingredients);
        self::assertSame(['Fry the egg.'], $recipe->steps);
        self::assertContains('Energy: 177.5 kcal', $recipe->nutrition);
    }

    public function testATraceAmountNeverReadsAsNone(): void
    {
        $salt = self::food('Salt', [0, 0, 0, 0, 0, 0]);
        $meal = new Meal(Fixtures::id(), 'A pinch', 1, new Preparation(['Sprinkle.']), [
            ['id' => Fixtures::id(), 'food' => $salt, 'amount' => 0.04],
        ]);
        $foods = new DoctrineFoodRepository(self::entityManager());
        $meals = new DoctrineMealRepository(self::entityManager());
        (new DoctrineTransaction(self::entityManager()))->run(static function () use ($foods, $meals, $salt, $meal): void {
            $foods->add($salt);
            $meals->add($meal);
        });
        self::entityManager()->clear();

        self::assertSame(['0.04 g Salt'], $this->catalog->recipe($meal->id())?->ingredients);
    }

    public function testNoRecipeForAnUnknownMeal(): void
    {
        self::assertNull($this->catalog->recipe(Fixtures::id()));
        self::assertNull($this->catalog->recipe('not-a-uuid'));
    }
}
