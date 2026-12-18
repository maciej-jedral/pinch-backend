<?php

declare(strict_types=1);

namespace App\Nutrition\Application\AddMeal;

/** A Meal as a person sends it: unchecked until AddMeal checks it. */
final readonly class NewMeal
{
    /**
     * @param list<NewIngredient> $ingredients in order
     * @param list<string>        $steps       in order
     */
    public function __construct(
        public string $name,
        public int $servings,
        public array $ingredients,
        public array $steps,
    ) {}
}
