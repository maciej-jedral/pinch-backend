<?php

declare(strict_types=1);

namespace App\Nutrition\Application\FindFoods;

use App\Nutrition\Application\FoodView;
use App\Nutrition\Domain\Food\FoodRepository;

/** The Foods with these names, ignoring case and surrounding spaces: for matching names to the catalog. */
final class FindFoods
{
    public function __construct(
        private readonly FoodRepository $foods,
    ) {}

    /**
     * @param list<string> $names
     *
     * @return list<array{id: string, name: string, unit: string, categories: list<string>, measures: list<array{id: string, name: string, amount: float}>}> each Food once, in the order first named; names no Food has are left out
     */
    public function __invoke(array $names): array
    {
        $found = [];
        foreach ($names as $name) {
            $food = $this->foods->byName($name);
            if (null !== $food && !isset($found[$food->id()])) {
                $found[$food->id()] = FoodView::catalog($food);
            }
        }

        return array_values($found);
    }
}
