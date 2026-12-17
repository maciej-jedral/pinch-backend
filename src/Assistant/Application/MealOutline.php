<?php

declare(strict_types=1);

namespace App\Assistant\Application;

/** What the Chef knows about a Meal: its name and the names of its Foods. */
final readonly class MealOutline
{
    /** @param list<string> $foods */
    public function __construct(
        public string $id,
        public string $name,
        public array $foods,
    ) {}
}
