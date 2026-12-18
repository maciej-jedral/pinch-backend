<?php

declare(strict_types=1);

namespace App\Assistant\Application;

interface FoodCatalog
{
    /**
     * The Foods with these names, ignoring case and surrounding spaces.
     *
     * @param list<string> $names
     *
     * @return array<string, FoodMatch> by the Food's name in lower case; names no Food has are left out
     */
    public function find(array $names): array;
}
