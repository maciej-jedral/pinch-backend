<?php

declare(strict_types=1);

namespace App\Tests\Assistant\Infrastructure\Nutrition;

use App\Assistant\Application\FoodMatch;
use App\Assistant\Infrastructure\Nutrition\NutritionFoodCatalog;
use App\Nutrition\Application\FindFoods\FindFoods;
use App\Nutrition\Domain\Food\Unit;
use App\Nutrition\Infrastructure\Persistence\DoctrineFoodRepository;
use App\Platform\Infrastructure\Persistence\DoctrineTransaction;
use App\Tests\Nutrition\Domain\Fixtures;
use App\Tests\Nutrition\Infrastructure\DatabaseTestCase;

final class NutritionFoodCatalogTest extends DatabaseTestCase
{
    public function testFindsFoodsByNameFromNutritionKeyedInLowerCase(): void
    {
        $egg = self::food('Egg', [143, 13, 0.7, 0.4, 9.5, 0]);
        $yolk = $egg->addMeasure(Fixtures::id(), 'yolk', 17.0);
        $milk = self::food('Milk', [64, 3.4, 4.8, 4.8, 3.6, 0], Unit::Millilitre);
        $foods = new DoctrineFoodRepository(self::entityManager());
        (new DoctrineTransaction(self::entityManager()))->run(static function () use ($foods, $egg, $milk): void {
            $foods->add($egg);
            $foods->add($milk);
        });
        self::entityManager()->clear();

        $found = (new NutritionFoodCatalog(new FindFoods($foods)))->find(['eGG ', 'milk', 'Dragon fruit']);

        self::assertEquals([
            'egg' => new FoodMatch($egg->id(), 'Egg', 'g', [$yolk->id() => 'yolk']),
            'milk' => new FoodMatch($milk->id(), 'Milk', 'ml', []),
        ], $found);
    }
}
