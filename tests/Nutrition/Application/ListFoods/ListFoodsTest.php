<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\Application\ListFoods;

use App\Nutrition\Application\ListFoods\ListFoods;
use App\Nutrition\Domain\Food\Unit;
use App\Nutrition\Infrastructure\Persistence\DoctrineFoodRepository;
use App\Platform\Infrastructure\Persistence\DoctrineTransaction;
use App\Tests\Nutrition\Domain\Fixtures;
use App\Tests\Nutrition\Infrastructure\DatabaseTestCase;

final class ListFoodsTest extends DatabaseTestCase
{
    public function testListsTheCatalogByNameWithUnitsAndMeasures(): void
    {
        $egg = self::food('Egg', [143, 13, 0.7, 0.4, 9.5, 0]);
        $eggs = $egg->addMeasure(Fixtures::id(), 'egg', 50.0);
        $milk = self::food('milk', [64, 3.4, 4.8, 4.8, 3.6, 0], Unit::Millilitre);
        $foods = new DoctrineFoodRepository(self::entityManager());
        (new DoctrineTransaction(self::entityManager()))->run(static function () use ($foods, $egg, $milk): void {
            $foods->add($egg);
            $foods->add($milk);
        });
        self::entityManager()->clear();

        $list = (new ListFoods($foods))();

        self::assertEquals([
            ['id' => $egg->id(), 'name' => 'Egg', 'unit' => 'g', 'categories' => ['plant'], 'measures' => [['id' => $eggs->id(), 'name' => 'egg', 'amount' => 50.0]]],
            ['id' => $milk->id(), 'name' => 'milk', 'unit' => 'ml', 'categories' => ['plant'], 'measures' => []],
        ], $list);
    }
}
