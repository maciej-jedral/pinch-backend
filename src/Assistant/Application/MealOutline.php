<?php

declare(strict_types=1);

namespace App\Assistant\Application;

/** What the Chef knows about a Meal: its name, the names of its Foods and its Diet as Nutrition decided it. */
final readonly class MealOutline
{
    /**
     * @param list<string>              $foods
     * @param 'vegan'|'vegetarian'|null $diet
     */
    public function __construct(
        public string $id,
        public string $name,
        public array $foods,
        public ?string $diet,
    ) {}
}
