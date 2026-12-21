<?php

declare(strict_types=1);

namespace App\Nutrition\Application\ListMeals;

use App\Nutrition\Domain\Meal\MealRepository;

final class ListMeals
{
    public function __construct(
        private readonly MealRepository $meals,
    ) {}

    /** @return list<array{id: string, name: string, diet: 'vegan'|'vegetarian'|null}> by name, ignoring case, then by id */
    public function __invoke(): array
    {
        $list = [];
        foreach ($this->meals->all() as $meal) {
            $list[] = ['id' => $meal->id(), 'name' => $meal->name(), 'diet' => $meal->diet()?->value];
        }

        return $list;
    }
}
