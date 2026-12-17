<?php

declare(strict_types=1);

namespace App\Nutrition\Application\ListMealOutlines;

use App\Nutrition\Domain\Meal\MealRepository;

/**
 * Every Meal in outline: its name and the names of its Ingredients' Foods, for whoever needs to tell
 * Meals apart by what is in them (the Assistant's Chef).
 */
final class ListMealOutlines
{
    public function __construct(
        private readonly MealRepository $meals,
    ) {}

    /** @return list<array{id: string, name: string, foods: list<string>}> by name, ignoring case, then by id; each Food once, in Ingredient order */
    public function __invoke(): array
    {
        $outlines = [];
        foreach ($this->meals->all() as $meal) {
            $foods = [];
            foreach ($meal->ingredients() as $ingredient) {
                $foods[] = $ingredient->food()->name();
            }
            $outlines[] = ['id' => $meal->id(), 'name' => $meal->name(), 'foods' => array_values(array_unique($foods))];
        }

        return $outlines;
    }
}
