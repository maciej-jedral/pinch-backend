<?php

declare(strict_types=1);

namespace App\Assistant\Application;

/** A Food of the catalog, as far as matching a Meal Draft's Ingredients needs it. */
final readonly class FoodMatch
{
    /** @param array<string, string> $measures name by id */
    public function __construct(
        public string $id,
        public string $name,
        /** "g" or "ml" */
        public string $unit,
        public array $measures,
    ) {}
}
