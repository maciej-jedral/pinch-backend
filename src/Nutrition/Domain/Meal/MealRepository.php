<?php

declare(strict_types=1);

namespace App\Nutrition\Domain\Meal;

interface MealRepository
{
    public function add(Meal $meal): void;

    public function isEmpty(): bool;

    public function get(string $id): ?Meal;

    /** @return list<Meal> by name, ignoring case, then by id */
    public function all(): array;
}
