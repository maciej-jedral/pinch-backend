<?php

declare(strict_types=1);

namespace App\Assistant\Application;

/** What the Chef knows about the Meal it is asked about, as lines ready for a prompt. */
final readonly class MealRecipe
{
    /**
     * @param list<string>              $ingredients e.g. "200 g Spaghetti", in the Meal's order
     * @param list<string>              $steps       the Preparation, in order
     * @param list<string>              $nutrition   per serving, e.g. "Energy: 520 kcal"
     * @param 'vegan'|'vegetarian'|null $diet        as Nutrition decided it
     */
    public function __construct(
        public string $name,
        public int $servings,
        public array $ingredients,
        public array $steps,
        public array $nutrition,
        public ?string $diet,
    ) {}
}
