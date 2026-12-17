<?php

declare(strict_types=1);

namespace App\Tests\Assistant\Infrastructure\Nutrition;

use App\Assistant\Application\MealOutline;
use App\Assistant\Infrastructure\Nutrition\NutritionMealCatalog;
use App\Nutrition\Application\ListMealOutlines\ListMealOutlines;
use App\Nutrition\Domain\Meal\Meal;
use App\Nutrition\Domain\Meal\Preparation;
use App\Nutrition\Infrastructure\Persistence\DoctrineFoodRepository;
use App\Nutrition\Infrastructure\Persistence\DoctrineMealRepository;
use App\Platform\Infrastructure\Persistence\DoctrineTransaction;
use App\Tests\Nutrition\Domain\Fixtures;
use App\Tests\Nutrition\Infrastructure\DatabaseTestCase;

final class NutritionMealCatalogTest extends DatabaseTestCase
{
    public function testOutlinesEveryMealFromNutrition(): void
    {
        $egg = self::food('Egg', [143, 13, 0.7, 0.4, 9.5, 0]);
        $toast = self::food('Toast', [265, 9, 49, 5, 3.2, 2.7]);
        $meal = new Meal(Fixtures::id(), 'Egg on toast', 1, new Preparation(['Fry the egg.']), [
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

        $catalog = new NutritionMealCatalog(new ListMealOutlines($meals));

        self::assertEquals([new MealOutline($meal->id(), 'Egg on toast', ['Toast', 'Egg'])], $catalog->outlines());
    }
}
