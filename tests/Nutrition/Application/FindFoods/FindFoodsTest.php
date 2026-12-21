<?php

declare(strict_types=1);

namespace App\Tests\Nutrition\Application\FindFoods;

use App\Nutrition\Application\FindFoods\FindFoods;
use App\Nutrition\Domain\Food\Unit;
use App\Tests\Nutrition\Application\Fakes\InMemoryFoodRepository;
use App\Tests\Nutrition\Domain\Fixtures;
use PHPUnit\Framework\TestCase;

final class FindFoodsTest extends TestCase
{
    public function testFindsTheFoodsNamedIgnoringCaseAndSpacesEachOnce(): void
    {
        $foods = new InMemoryFoodRepository();
        $egg = Fixtures::food('Egg', [143, 13, 0.7, 0.4, 9.5, 0]);
        $eggs = $egg->addMeasure(Fixtures::id(), 'egg', 50.0);
        $milk = Fixtures::food('Milk', [64, 3.4, 4.8, 4.8, 3.6, 0], Unit::Millilitre);
        $foods->add($egg);
        $foods->add($milk);
        $foods->add(Fixtures::food('Toast', [265, 9, 49, 5, 3.2, 2.7]));

        $found = (new FindFoods($foods))([' egg ', 'MILK', 'Egg', 'dragon fruit']);

        self::assertEquals([
            ['id' => $egg->id(), 'name' => 'Egg', 'unit' => 'g', 'categories' => ['plant'], 'measures' => [['id' => $eggs->id(), 'name' => 'egg', 'amount' => 50.0]]],
            ['id' => $milk->id(), 'name' => 'Milk', 'unit' => 'ml', 'categories' => ['plant'], 'measures' => []],
        ], $found);
    }

    public function testNoNamesFindNothing(): void
    {
        self::assertSame([], (new FindFoods(new InMemoryFoodRepository()))([]));
    }
}
