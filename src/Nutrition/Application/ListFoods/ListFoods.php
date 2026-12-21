<?php

declare(strict_types=1);

namespace App\Nutrition\Application\ListFoods;

use App\Nutrition\Application\FoodView;
use App\Nutrition\Domain\Food\FoodRepository;

/** The Food catalog, for picking an Ingredient's Food. */
final class ListFoods
{
    public function __construct(
        private readonly FoodRepository $foods,
    ) {}

    /** @return list<array{id: string, name: string, unit: string, categories: list<string>, measures: list<array{id: string, name: string, amount: float}>}> by name, ignoring case */
    public function __invoke(): array
    {
        return array_map(FoodView::catalog(...), $this->foods->all());
    }
}
